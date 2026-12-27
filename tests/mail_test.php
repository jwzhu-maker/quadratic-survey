<?php
// Tests the parts that send email, and simultaneous submissions. Starts its own copy of the app and a
// mail server that keeps messages in a temporary folder, so nothing is really sent.
//   Local MySQL:  php tests/mail_test.php
//   Docker:       docker compose exec -T web php tests/mail_test.php
// Creates test data in the database configured in .env / the environment.
if (PHP_SAPI !== 'cli') {
    exit;
}
const APP = '127.0.0.1:8091';
const SMTP = '127.0.0.1:2526';

// ---- a minimal mail server: php tests/mail_test.php --mail-server <folder>
if (($argv[1] ?? '') === '--mail-server') {
    $server = stream_socket_server('tcp://' . SMTP) ?: exit(1);
    while ($client = @stream_socket_accept($server, -1)) {
        fwrite($client, "220 test\r\n");
        $to = '';
        while (($line = fgets($client)) !== false) {
            $command = strtoupper(substr($line, 0, 4));
            if ($command === 'RCPT') {
                $to = trim($line);
                fwrite($client, str_contains($line, 'bounce') ? "550 no such user\r\n" : "250 ok\r\n");
            } elseif ($command === 'DATA') {
                fwrite($client, "354 go ahead\r\n");
                $message = $to . "\n";
                while (($line = fgets($client)) !== false && $line !== ".\r\n") {
                    $message .= $line;
                }
                file_put_contents($argv[2] . '/' . hrtime(true) . '.eml', $message);
                fwrite($client, "250 ok\r\n");
            } elseif ($command === 'QUIT') {
                fwrite($client, "221 bye\r\n");
                break;
            } else {
                fwrite($client, "250 ok\r\n");
            }
        }
        fclose($client);
    }
    exit;
}

// ---- set up
$root = dirname(__DIR__);
$env = getenv();
foreach (is_file("$root/.env") ? file("$root/.env", FILE_IGNORE_NEW_LINES) : array() as $line) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', $line, $m)) {
        $env += array($m[1] => $m[2]);
    }
}
$env += array('DB_HOST' => '127.0.0.1');
foreach ($env as $key => $value) {
    putenv("$key=$value");
}
require "$root/app/lib/config.php";
require "$root/app/lib/database.php";

$mailbox = sys_get_temp_dir() . '/quadratic-mail-' . bin2hex(random_bytes(6));
mkdir($mailbox, 0700);
$quiet = array(1 => array('file', '/dev/null', 'w'), 2 => array('file', "$mailbox/app.log", 'a'));
$mail_settings = array('SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => '2526', 'SMTP_ENCRYPTION' => 'none', 'SMTP_USERNAME' => '',
    'SMTP_PASSWORD' => '', 'APP_BASE_URL' => 'http://' . APP, 'APP_DEBUG' => '0', 'PHP_CLI_SERVER_WORKERS' => '8');
$processes = array(
    proc_open(array(PHP_BINARY, __FILE__, '--mail-server', $mailbox), $quiet, $pipes),
    proc_open(array(PHP_BINARY, '-S', APP, '-t', $root, "$root/scripts/dev-router.php"), $quiet, $pipes, $root, $mail_settings + $env),
);
register_shutdown_function(function () use ($processes, $mailbox) {
    foreach ($processes as $process) {
        // Stop the server's workers as well as the server itself.
        $pid = proc_get_status($process)['pid'];
        exec('pkill -TERM -P ' . (int)$pid . ' 2>/dev/null');
        proc_terminate($process);
    }
    array_map('unlink', glob("$mailbox/*"));
    rmdir($mailbox);
});
foreach (array(APP, SMTP) as $address) {
    for ($i = 0; !($socket = @stream_socket_client("tcp://$address")); $i++) {
        $i < 50 ?: exit("Could not start $address\n");
        usleep(100000);
    }
    fclose($socket);
}

$failed = 0;
function check(string $name, mixed $expected, mixed $actual): void
{
    global $failed;
    $ok = $expected === $actual;
    $failed += $ok ? 0 : 1;
    echo $ok ? "  ok   - $name\n" : "  FAIL - $name (expected " . json_encode($expected) . ', got ' . json_encode($actual) . ")\n";
}

/** One visitor: keeps cookies and sends the CSRF token. */
class Visitor
{
    private string $jar;
    public int $status = 0;

    public function __construct()
    {
        $this->jar = tempnam($GLOBALS['mailbox'], 'jar');
    }

    public function handle(string $url, ?array $data = null, string $token = ''): CurlHandle
    {
        $curl = curl_init(str_starts_with($url, 'http') ? $url : 'http://' . APP . '/' . $url);
        curl_setopt_array($curl, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_PROXY => '', CURLOPT_HTTPHEADER => $token === '' ? array() : array("X-CSRF-Token: $token")));
        if ($data !== null) {
            if (isset($data['answer'])) {
                $data['answers_json'] = json_encode($data['answer']);
                unset($data['answer']);
            }
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
        }
        return $curl;
    }

    public function get(string $url, ?array $data = null, string $token = ''): string
    {
        $curl = $this->handle($url, $data, $token);
        $body = (string)curl_exec($curl);
        $this->status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        return $body;
    }

    public function token(string $page): string
    {
        return preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $this->get($page), $m) ? $m[1] : '';
    }

    public function action(string $action, array $data, string $page = 'login.php'): string
    {
        return $this->get("ajax.php?action=$action", $data, $this->token($page));
    }
}

/** Run requests at the same moment and return their bodies. */
function together(array $handles): array
{
    $multi = curl_multi_init();
    array_map(fn($curl) => curl_multi_add_handle($multi, $curl), $handles);
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.05);
    } while ($running);
    return array_map('curl_multi_getcontent', $handles);
}

/**
 * Start a request while this connection owns an uncommitted row change.
 * A plain read sees the old value. A locking read waits, then sees the commit.
 */
function during_change(string $sql, CurlHandle $handle): string
{
    global $conn;
    $conn->begin_transaction();
    if (!$conn->query($sql) || !$conn->affected_rows) throw new RuntimeException('Invalid race fixture');
    $multi = curl_multi_init();
    curl_multi_add_handle($multi, $handle);
    $deadline = microtime(true) + 0.25;
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.01);
    } while ($running && microtime(true) < $deadline);
    $conn->commit();
    while ($running) {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.05);
    }
    return curl_multi_getcontent($handle);
}

/** Messages to one address, decoded. Waits for a message that is sent after the response. */
function mail_to(string $email, int $expected = 1): array
{
    for ($i = 0; $i < 30; $i++) {
        $found = array();
        foreach (glob($GLOBALS['mailbox'] . '/*.eml') as $file) {
            $message = file_get_contents($file);
            if (str_contains(strtok($message, "\n"), "<$email>")) {
                // Plain ASCII messages are not encoded, and decoding them would damage the links.
                $encoded = stripos($message, 'Content-Transfer-Encoding: quoted-printable') !== false;
                $found[] = $encoded ? quoted_printable_decode($message) : $message;
            }
        }
        if (count($found) >= $expected) {
            break;
        }
        usleep(100000);
    }
    return $found;
}

function value(string $sql): string
{
    return (string)($GLOBALS['conn']->query($sql)->fetch_row()[0] ?? '');
}

// ---- tests
$run = bin2hex(random_bytes(4));
$conn->query('DELETE FROM auth_attempts');
$admin = new Visitor();
check('admin signs in', '1', $admin->action('login', array('email' => $env['ADMIN_EMAIL'], 'password' => $env['ADMIN_PASSWORD'])));

$people = array();
foreach (array('ann', 'ben', 'bounce') as $name) {
    $email = "$name-$run@example.com";
    $admin->action('save_user', array('firstname' => ucfirst($name), 'lastname' => 'Test', 'email' => $email, 'contact' => '1',
        'address' => 'x', 'password' => 'original-password', 'type' => 3), 'index.php');
    $people[$name] = array('id' => (int)value("SELECT id FROM users WHERE email='$email'"), 'email' => $email);
}

$start = date('Y-m-d\TH:i', strtotime('+1 day'));
$survey = (int)$admin->action('save_survey', array('audience'=>'public', 'private_results'=>0, 'title' => "Tea & cake <3 $run", 'description' => 'x', 'start_date' => $start,
    'end_date' => date('Y-m-d\TH:i', strtotime('+3 days')), 'one_response' => 1), 'index.php');
$admin->action('save_question', array('sid' => $survey, 'type' => 'textfield_s', 'question' => 'Comment'), 'index.php');
$question = (int)value("SELECT id FROM questions WHERE survey_id=$survey");
$ids = array_column($people, 'id');
check('drafts cannot be sent', '0', $admin->action('send_invitations', array('id' => $survey, 'users' => $ids), 'index.php'));
check('activate', '1', $admin->action('activate_survey', array('id' => $survey), 'index.php'));

echo "# Invitations\n";
$form = $admin->get("modal.php?name=invite&id=$survey");
check('form lists people', true, str_contains($form, $people['ann']['email']) && str_contains($form, 'Not invited'));
check('form leaves administrators out', false, str_contains($form, $env['ADMIN_EMAIL']));
$result = json_decode($admin->action('send_invitations', array('id' => $survey, 'users' => $ids), 'index.php'), true);
check('delivered and refused addresses reported', array(array($people['ann']['id'], $people['ben']['id']), array($people['bounce']['id'])),
    array($result['sent'] ?? null, $result['failed'] ?? null));
check('scheduled survey stays scheduled', str_replace('T', ' ', $start) . ':00', value("SELECT start_date FROM survey_set WHERE id=$survey"));
$message = mail_to($people['ann']['email'])[0] ?? '';
check('subject is plain text', true, str_contains(iconv_mime_decode_headers(substr($message, strpos($message, "\n") + 1))['Subject'] ?? '', "Tea & cake <3 $run"));
check('body is escaped HTML', true, str_contains($message, "<strong>Tea &amp; cake &lt;3 $run</strong>"));
check('body mentions the opening time', true, str_contains($message, 'open from'));
preg_match('~http://\S+?survey\.php\?surveyuuid=([0-9a-f-]{36})~', $message, $m);
$link = $m[1] ?? '';
check('link works', true, str_contains($admin->get("survey.php?surveyuuid=$link"), 'opens on'));
$admin->action('send_invitations', array('id' => $survey, 'users' => array($people['ann']['id'])), 'index.php');
$reminder = mail_to($people['ann']['email'], 2);
check('reminder uses the same link', 2, count(array_filter($reminder, fn($mail) => str_contains($mail, $link))));
check('form shows who was invited', true, str_contains($admin->get("modal.php?name=invite&id=$survey"), 'Invited ' . date('M j')));

echo "# One response per person\n";
$conn->query("UPDATE survey_set SET start_date = now() - INTERVAL 1 HOUR WHERE id=$survey");
$member = new Visitor();
$member->action('login', array('email' => $people['ann']['email'], 'password' => 'original-password'));
$guest = new Visitor();
$guest_token = $guest->token("survey_start.php?surveyuuid=$link");
$member_token = $member->token("index.php?page=survey_respond&id=$survey");
$answers = together(array(
    $guest->handle('ajax.php?action=save_answer', array('surveyuuid' => $link, 'answer' => array($question => 'by link')), $guest_token),
    $member->handle('ajax.php?action=save_answer', array('survey_id' => $survey, 'answer' => array($question => 'signed in')), $member_token),
));
sort($answers);
check('link and account together count once', array('1', '3'), $answers);
check('one answer stored', '1', value("SELECT COUNT(*) FROM answers WHERE survey_id=$survey"));
$result = json_decode($admin->action('send_invitations', array('id' => $survey, 'users' => array($people['ann']['id'])), 'index.php'), true);
check('respondents are not invited again', array($people['ann']['id']), $result['skipped'] ?? null);

echo "# Simultaneous public registrations\n";
$public = $admin->action('generate_public_survey_link', array('id' => $survey), 'index.php');
$visitors = array_map(fn() => new Visitor(), range(1, 8));
$handles = [];
foreach ($visitors as $visitor) {
    $token = $visitor->token("survey_public.php?surveyuuid=$public");
    $handle = $visitor->handle("survey_start.php?surveyuuid=$public", ['user_name'=>'A', 'user_email'=>"same-$run@example.com"], $token);
    curl_setopt($handle, CURLOPT_HEADER, true);
    $handles[] = $handle;
}
$registrations = together($handles);
check('one registration per address', '1', value("SELECT COUNT(*) FROM public_survey_users WHERE survey_id=$survey"));
$handles = [];
foreach ($visitors as $i => $visitor) {
    preg_match('/attempt=([a-f0-9]{32})/', $registrations[$i], $m);
    $attempt = $m[1] ?? '';
    $token = $visitor->token("survey_start.php?attempt=$attempt");
    $handles[] = $visitor->handle('ajax.php?action=save_answer', ['surveyuuid'=>$public, 'attempt'=>$attempt, 'answer'=>[$question=>'x']], $token);
}
$answers = together($handles);
check('one response per address', 1, count(array_keys($answers, '1', true)));

$late = new Visitor();
$late->get("survey_start.php?surveyuuid=$public", ['user_name'=>'Later', 'user_email'=>"same-$run@example.com"],
    $late->token("survey_public.php?surveyuuid=$public"));
// An overlapping submission owns the row. A waiting registration cannot clear its completion.
$another = new Visitor();
$token = $another->token("survey_public.php?surveyuuid=$public");
$details = ['user_name'=>'Pending', 'user_email'=>"waiting-$run@example.com"];
$another->get("survey_start.php?surveyuuid=$public", $details, $token);
$retry = $another->handle("survey_start.php?surveyuuid=$public", $details, $token);
$reply = during_change("UPDATE public_survey_users SET date_completed=now() WHERE survey_id=$survey AND user_email='waiting-$run@example.com'", $retry);
check('registration sees concurrent completion', true, str_contains($reply, 'already been submitted'));
check('repeat registration preserves name and completion', '1', value("SELECT COUNT(*) FROM public_survey_users WHERE survey_id=$survey AND user_name='A' AND date_completed IS NOT NULL"));

echo "# Simultaneous responses from one account, when several are allowed\n";
$repeat = (int)$admin->action('save_survey', array('audience'=>'public', 'private_results'=>0, 'title' => "Repeat $run", 'description' => '', 'start_date' => date('Y-m-d\TH:i', strtotime('-1 hour')),
    'end_date' => date('Y-m-d\TH:i', strtotime('+3 days')), 'one_response' => 0), 'index.php');
foreach (range(1, 8) as $i) {
    $admin->action('save_question', array('sid' => $repeat, 'type' => 'textfield_s', 'question' => "Q$i"), 'index.php');
}
$admin->action('activate_survey', array('id' => $repeat), 'index.php');
$questions = array_column($conn->query("SELECT id FROM questions WHERE survey_id=$repeat")->fetch_all(), 0);
$sessions = array_map(fn() => new Visitor(), range(1, 6));
$handles = array();
foreach ($sessions as $i => $session) {
    $session->action('login', array('email' => $people['ben']['email'], 'password' => 'original-password'));
    $token = $session->token('index.php');
    $handles[] = $session->handle('ajax.php?action=save_answer', array('survey_id' => $repeat, 'answer' => array_fill_keys($questions, "session $i")), $token);
}
check('all saved', array_fill(0, 6, '1'), together($handles));
$rows = array_map(fn($line) => str_getcsv($line, ',', '"', ''), array_slice(explode("\n", trim($admin->get("survey_export.php?id=$repeat&layout=responses", ['identified'=>1], $admin->token('index.php')))), 1));
check('one CSV row per response', 6, count($rows));
check('no row mixes two responses', array(), array_values(array_filter($rows, fn($row) => count(array_unique(array_slice($row, 5))) !== 1)));

$report = $admin->get("index.php?page=survey_results&id=$repeat");
check('report counts responses and people separately', true, str_contains($report, '6 responses') && str_contains($report, '1 respondent'));
$gallery = $admin->get('index.php?page=surveys');
check('gallery counts all six responses', true, preg_match('~data-id="' . $repeat . '"[^>]*>(?:(?!</article>).)*6 responses.*?1 respondent~s', $gallery) === 1);
$stable = array_column($rows, 0);
$db_ids = array_column($conn->query("SELECT id FROM survey_submissions WHERE survey_id=$repeat ORDER BY id")->fetch_all(), 0);
check('CSV uses persistent submission IDs', $db_ids, $stable);
$long = array_slice(explode("\n", trim($admin->get("survey_export.php?id=$repeat", ['identified'=>1], $admin->token('index.php')))), 1);
check('both CSV layouts agree on IDs', $stable, array_values(array_unique(array_map(fn($line) => strtok($line, ','), $long))));

echo "# Survey changes while a request is in progress\n";
$member_token = $member->token('index.php');
$ballot = ['survey_id'=>$repeat, 'answer'=>array_fill_keys($questions, 'late')];
check('pause wins over an in-flight response', '0', during_change("UPDATE survey_set SET status='Suspended' WHERE id=$repeat",
    $member->handle('ajax.php?action=save_answer', $ballot, $member_token)));
check('paused response rolled back', '6', value("SELECT count(*) FROM survey_submissions WHERE survey_id=$repeat"));
$draft = (int)$admin->action('clone_survey', ['id'=>$repeat], 'index.php');
$draftQuestion = (int)value("SELECT MIN(id) FROM questions WHERE survey_id=$draft");
check('activation prevents a waiting delete', '0', during_change("UPDATE survey_set SET status='Active' WHERE id=$draft",
    $admin->handle('ajax.php?action=delete_question', ['id'=>$draftQuestion], $admin->token('index.php'))));
check('all questions preserved', '8', value("SELECT count(*) FROM questions WHERE survey_id=$draft"));

echo "# Large questionnaire\n";
$large = (int)$admin->action('clone_survey', ['id'=>$repeat], 'index.php');
$section = (int)value("SELECT MIN(id) FROM section WHERE survey_id=$large");
$opts = json_encode(array_fill(0, 501, 'Choice'));
$stmt = $conn->prepare("INSERT INTO questions (survey_id,section_id,question,type,frm_option) VALUES (?,?,'Large','quadratic_voting',?)");
$stmt->bind_param('iis', $large, $section, $opts);
$stmt->execute();
$voteId = $conn->insert_id;
check('activate a survey with over 1000 controls', '1', $admin->action('activate_survey', ['id'=>$large], 'index.php'));
$ids = array_column($conn->query("SELECT id FROM questions WHERE survey_id=$large")->fetch_all(), 0);
$largeAnswers = array_fill_keys($ids, 'preserved');
$largeAnswers[$voteId] = array_fill(0, 1002, '0');
$largeAnswers[$voteId][1001] = '2';
check('reject oversized JSON', '0', $member->action('save_answer', ['survey_id'=>$large, 'answers_json'=>str_repeat(' ', 4000001)], 'index.php'));
check('no partial submission', '0', value("SELECT count(*) FROM survey_submissions WHERE survey_id=$large"));
check('submit over 1000 controls', '1', $member->action('save_answer', ['survey_id'=>$large,'answer'=>$largeAnswers], 'index.php'));
check('last vote preserved', '[2]', value("SELECT RIGHT(answer,3) FROM answers WHERE question_id=$voteId"));
check('all other answers preserved', '8', value("SELECT count(*) FROM answers WHERE survey_id=$large AND answer='preserved'"));

$form = $member->get("index.php?page=survey_respond&id=$large");
check('answer form native fallback uses POST', true, str_contains($form, 'id="manage-survey" method="post"'));
$publicLarge = $admin->action('generate_public_survey_link', ['id'=>$large], 'index.php');
$token = $another->token("survey_public.php?surveyuuid=$publicLarge");
$reg = $another->handle("survey_start.php?surveyuuid=$publicLarge", $details, $token);
curl_setopt($reg, CURLOPT_HEADER, true);
preg_match('/attempt=([a-f0-9]{32})/', curl_exec($reg), $matches);
$lateAnswer = $another->handle('ajax.php?action=save_answer',
    ['attempt'=>$matches[1] ?? '', 'surveyuuid'=>$publicLarge, 'answer'=>$largeAnswers], $token);
check('public attempt issued before rotation', true, isset($matches[1]));
check('link replacement blocks a waiting submission', '0', during_change(
    "UPDATE survey_link SET link_status='inactive' WHERE survey_id=$large AND user_id=0", $lateAnswer));
check('revoked link did not claim a response', '0', value("SELECT COUNT(*) FROM public_survey_users WHERE survey_id=$large AND date_completed IS NOT NULL"));

echo "# Written answer pagination\n";
$commentId = (int)$ids[0];
for ($i = 1; $i <= 50; $i++) {
    $conn->query("INSERT INTO survey_submissions (survey_id,user_id) VALUES ($large, 0)");
    $conn->query("INSERT INTO answers (submission_id,survey_id,user_id,question_id,answer)
                  VALUES (LAST_INSERT_ID(),$large,0,$commentId,'Written response $i')");
}
$report = $admin->get("index.php?page=survey_results&id=$large");
check('long comment thread has another page', true, str_contains($report, 'Older comments') && str_contains($report, 'Written response 50'));
$next = $admin->get("index.php?page=survey_results&id=$large&comments=$commentId&p=2");
check('older comments reachable', true, str_contains($next, 'Newer comments') && !str_contains($next, 'Written response 50'));

echo "# Long answers\n";
$lines = implode("\r\n", array_fill(0, 100, str_repeat('x', 49))) . "\r\n"; // 5000 characters as a browser counts them
$ben_link = preg_match('~surveyuuid=([0-9a-f-]{36})~', mail_to($people['ben']['email'])[0] ?? '', $m) ? $m[1] : '';
$ben = new Visitor();
check('5000 characters with line breaks', '1', $ben->action('save_answer', array('surveyuuid' => $ben_link, 'answer' => array($question => $lines)), "survey_start.php?surveyuuid=$ben_link"));
check('nothing cut off', '5000', value("SELECT CHAR_LENGTH(answer) FROM answers WHERE survey_id=$survey AND user_id={$people['ben']['id']}"));

echo "# Password reset\n";
$visitor = new Visitor();
$ben_session = new Visitor();
$ben_session->action('login', array('email' => $people['ben']['email'], 'password' => 'original-password'));
foreach (range(1, 6) as $guess) {
    $guesses[] = $visitor->action('login', array('email' => $people['ben']['email'], 'password' => "guess$guess"));
}
check('sign-in is blocked after wrong guesses', '4', end($guesses));
check('unknown address gets the same answer', '1', $visitor->action('request_password_reset', array('email' => "nobody-$run@example.com"), 'forgot.php'));
check('request a reset', '1', $visitor->action('request_password_reset', array('email' => $people['ben']['email']), 'forgot.php'));
$message = mail_to($people['ben']['email'], 2);
preg_match('~reset_password\.php\?token=([0-9a-f]{64})~', end($message) ?: '', $m);
$token = $m[1] ?? '';
check('nothing sent to an unknown address', 0, count(array_filter(glob("$mailbox/*.eml"), fn($file) => str_contains(file_get_contents($file), "nobody-$run"))));
check('token is not stored', '0', value("SELECT COUNT(*) FROM password_resets WHERE token_hash='$token'"));
check('reset form requires native POST', true, str_contains($visitor->get("reset_password.php?token=$token"), 'id="reset-form" method="post"'));
check('password request form requires native POST', true, str_contains($visitor->get("forgot.php"), 'id="forgot-form" method="post"'));
check('link opens the form', true, str_contains($visitor->get("reset_password.php?token=$token"), 'id="reset-form"'));
$new = array('token' => $token, 'password' => 'chosen-password', 'cpass' => 'chosen-password');
check('short password refused', '0', $visitor->action('reset_password', array('password' => 'short', 'cpass' => 'short') + $new));
check('password changed', '1', $visitor->action('reset_password', $new));
check('link works once', '3', $visitor->action('reset_password', $new));
$ben_session->get('index.php');
check('open sessions are signed out', 302, $ben_session->status);
check('a reset lifts the block; old password refused', '3', (new Visitor())->action('login', array('email' => $people['ben']['email'], 'password' => 'original-password')));
check('new password works', '1', (new Visitor())->action('login', array('email' => $people['ben']['email'], 'password' => 'chosen-password')));
$visitor->action('request_password_reset', array('email' => $people['ann']['email']), 'forgot.php');
preg_match('~token=([0-9a-f]{64})~', implode(array_slice(mail_to($people['ann']['email'], 3), 2)), $m);
$conn->query('UPDATE password_resets SET expires_at = now() - INTERVAL 1 MINUTE');
check('expired link refused', '3', $visitor->action('reset_password', array('token' => $m[1] ?? '') + $new));

$conn->query('DELETE FROM auth_attempts');
$old_link = function (array $person, callable $change) use ($visitor, $new): string {
    $before = count(mail_to($person['email'], 0));
    $visitor->action('request_password_reset', array('email' => $person['email']), 'forgot.php');
    preg_match('~token=([0-9a-f]{64})~', implode(array_slice(mail_to($person['email'], $before + 1), $before)), $m);
    $change();
    return ($m[1] ?? '') === '' ? 'no email' : $visitor->action('reset_password', array('token' => $m[1]) + $new);
};
$moved = array('firstname' => 'Ann', 'lastname' => 'Test', 'contact' => '1', 'address' => 'x', 'type' => 3);
check('admin changes the address: earlier link refused', '3', $old_link($people['ann'], fn() => $admin->action('save_user',
    array('id' => $people['ann']['id'], 'email' => "ann2-$run@example.com") + $moved, 'index.php')));
$ben_session = new Visitor();
$ben_session->action('login', array('email' => $people['ben']['email'], 'password' => 'chosen-password'));
check('owner changes the address: earlier link refused', '3', $old_link($people['ben'], fn() => $ben_session->action('update_user',
    array('email' => "ben2-$run@example.com", 'current_password' => 'chosen-password') + $moved, 'index.php')));

$conn->query("DELETE FROM auth_attempts");
$codes = array_map(fn() => $visitor->action('request_password_reset', array('email' => "nobody-$run@example.com"), 'forgot.php'), range(1, 4));
check('requests are limited', array('1', '1', '1', '4'), $codes);

echo "# Email changes and link expiry\n";
$changed = ['firstname'=>'Account','lastname'=>'Test','contact'=>'1','address'=>'x','type'=>3];
foreach (['owner','admin'] as $role) {
    $address = "$role-$run@example.com";
    $admin->action('save_user', ['email'=>$address, 'password'=>'local-test-01'] + $changed, 'index.php');
    $uid = (int)value("SELECT id FROM users WHERE email='$address'");
    $invite = fn() => $admin->action('send_invitations', ['id'=>$survey,'users'=>[$uid]], 'index.php');
    $invite();
    $old = value("SELECT survey_uuid FROM survey_link WHERE survey_id=$survey AND user_id=$uid");
    $newAddress = "updated-$address";
    if ($role === 'owner') {
        $owner = new Visitor();
        $owner->action('login', ['email'=>$address,'password'=>'local-test-01']);
        $ok = $owner->action('update_user', ['email'=>$newAddress, 'current_password'=>'local-test-01'] + $changed, 'index.php');
    } else {
        $ok = $admin->action('save_user', ['id'=>$uid, 'email'=>$newAddress] + $changed, 'index.php');
    }
    check("$role changed email", '1', $ok);
    $page = $visitor->get("survey.php?surveyuuid=$old");
    check("$role edit revokes link and hides survey", true, $old !== '' && str_contains($page, 'inactive') && !str_contains($page, $run));
    check('old invitation cannot submit', '0', $visitor->action('save_answer', ['surveyuuid'=>$old,'answer'=>[$question=>'old']]));
    $invite();
    $replacement = value("SELECT survey_uuid FROM survey_link WHERE survey_id=$survey AND user_id=$uid AND link_status='active'");
    check('resend uses fresh link and new mailbox', true, $replacement !== '' && $replacement !== $old &&
        str_contains(mail_to($newAddress)[0] ?? '', $replacement));
    $conn->query("UPDATE survey_link SET expired_date=now()-interval 1 minute WHERE user_id=$uid");
    check('timestamp expiry hides invitation', true, str_contains($visitor->get("survey.php?surveyuuid=$replacement"), 'expired'));
    check('timestamp expiry blocks submission', '0', $visitor->action('save_answer', ['surveyuuid'=>$replacement,'answer'=>[$question=>'expired']]));
    $admin->action('delete_user', ['id'=>$uid], 'index.php');
}

echo "# Sharing or inviting again after the closing time moved\n";
$moving = ['title'=>"Moving $run",'description'=>'','audience'=>'public','private_results'=>'0','one_response'=>'1',
    'start_date'=>date('Y-m-d H:i:s', time() - 60),'end_date'=>date('Y-m-d H:i:s', time() + 86400)];
$moved = (int)$admin->action('save_survey', $moving, 'index.php');
$admin->action('save_question', ['sid'=>$moved,'question'=>'Q','type'=>'textfield_s'], 'index.php');
$admin->action('activate_survey', ['id'=>$moved], 'index.php');
$shared = $admin->action('generate_public_survey_link', ['id'=>$moved], 'index.php');
$ann = $people['ann']['id'];
$admin->action('send_invitations', ['id'=>$moved,'users'=>[$ann]], 'index.php');
$personal = value("SELECT survey_uuid FROM survey_link WHERE survey_id=$moved AND user_id=$ann");
$later = date('Y-m-d H:i:s', time() + 864000);
check('closing time extended', (string)$moved, $admin->action('save_survey', ['id'=>$moved,'end_date'=>$later] + $moving, 'index.php'));
check('sharing again keeps the link', $shared, $admin->action('generate_public_survey_link', ['id'=>$moved], 'index.php'));
check('shared link lasts until the new closing time', $later, value("SELECT expired_date FROM survey_link WHERE survey_uuid='$shared'"));
$admin->action('send_invitations', ['id'=>$moved,'users'=>[$ann]], 'index.php');
check('reminder keeps the personal link', '1', value("SELECT COUNT(*) FROM survey_link WHERE survey_id=$moved AND user_id=$ann"));
check('reminded link lasts until the new closing time', $later, value("SELECT expired_date FROM survey_link WHERE survey_uuid='$personal'"));

echo "# Links in the address bar\n";
$reader = new Visitor();
$private_view = '/name="private-query" content="view=([a-f0-9]{32})"/';
check('a public link stays shareable', 0, preg_match($private_view, $reader->get("survey.php?surveyuuid=$shared")));
check('a personal link is hidden', 1, preg_match($private_view, $reader->get("survey.php?surveyuuid=$personal"), $m));
check('session reference works in its own browser', true, str_contains($reader->get('survey.php?view=' . ($m[1] ?? '')), 'Start survey'));
$elsewhere = (new Visitor())->get('survey.php?view=' . ($m[1] ?? ''));
check('elsewhere it says how to get back', true, str_contains($elsewhere, 'original link'));

echo "# Concurrent credential updates\n";
$oldAddress = "previous-$run@example.com";
$admin->action('save_user', ['email'=>$oldAddress, 'password'=>'local-test-01'] + $changed, 'index.php');
$uid = (int)value("SELECT id FROM users WHERE email='$oldAddress'");
$resetVisitor = new Visitor();
$resetRequest = $resetVisitor->handle('ajax.php?action=request_password_reset', ['email'=>$oldAddress], $resetVisitor->token('forgot.php'));
check('same response during an address change', '1', during_change("UPDATE users SET email='current-$run@example.com' WHERE id=$uid", $resetRequest));
// Wait for the worker which sent its HTTP response before the token write.
usleep(250000);
check('no stale reset issued', '0', value("SELECT count(*) FROM password_resets WHERE user_id=$uid"));
check('no message to old address', 0, count(mail_to($oldAddress, 0)));
$session = new Visitor();
$session->action('login', ['email'=>"current-$run@example.com", 'password'=>'local-test-01']);
$profile = $session->handle('ajax.php?action=update_user', ['email'=>"current-$run@example.com"] + $changed, $session->token('index.php'));
$hash = password_hash('local-test-02', PASSWORD_DEFAULT);
check('stale profile cannot rebind after password reset', '0', during_change("UPDATE users SET password='$hash' WHERE id=$uid", $profile));
$session->get('index.php');
check('stale session is gone', 302, $session->status);

echo "# Unique email constraint\n";
$writer = new Visitor();
$writer->action('login', ['email'=>$env['ADMIN_EMAIL'], 'password'=>$env['ADMIN_PASSWORD']]);
$writes = [];
foreach ([$admin, $writer] as $a) {
    $writes[] = $a->handle('ajax.php?action=save_user', ['email'=>"unique-$run@example.com", 'password'=>'local-test-01'] + $changed, $a->token('index.php'));
}
$results = together($writes);
sort($results);
check('one account wins concurrent writes', ['1','2'], $results);
check('only one email stored', '1', value("SELECT count(*) FROM users WHERE email='unique-$run@example.com'"));

require __DIR__ . "/participation.php";
echo "# Removing an account\n";
$cat = "cat-$run@example.com";
$admin->action('save_user', array('firstname' => 'Cat', 'lastname' => 'Test', 'email' => $cat, 'contact' => '1', 'address' => 'x', 'password' => 'original-password', 'type' => 3), 'index.php');
$cat_id = (int)value("SELECT id FROM users WHERE email='$cat'");
$admin->action('send_invitations', array('id' => $survey, 'users' => array($cat_id)), 'index.php');
preg_match('~surveyuuid=([0-9a-f-]{36})~', mail_to($cat)[0] ?? '', $m);
$admin->action('delete_user', array('id' => $cat_id), 'index.php');
check('their invitation stops working', true, str_contains($visitor->get('survey.php?surveyuuid=' . ($m[1] ?? '')), 'This link is inactive'));

foreach ($people as $person) {
    $admin->action('delete_user', array('id' => $person['id']), 'index.php');
}
$log = preg_grep('/PHP (Warning|Fatal|Deprecated|Notice)|SQL (prepare|execute) failed/', file("$mailbox/app.log"));
check('no PHP or SQL errors', array(), array_values($log));
echo "\n", $failed ? "failed: $failed\n" : "all passed\n";
exit($failed ? 1 : 0);
