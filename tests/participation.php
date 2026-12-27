<?php
// Included by mail_test.php with its own local mailbox and application workers.
if (PHP_SAPI !== 'cli' || !isset($mailbox)) exit;

require_once __DIR__ . '/../app/lib/verification.php';
check('expired code rejected', false, pending_code_valid(['expires'=>time()-1,'tries'=>5]));
check('valid code window', true, pending_code_valid(['expires'=>time()+600,'tries'=>1]));
check('exhausted code rejected', false, pending_code_valid(['expires'=>time()+600,'tries'=>0]));

function latest_code(string $email): string
{
    $messages = mail_to($email);
    if (!preg_match('~<strong>([0-9]{6})</strong>~', end($messages) ?: '', $match)) {
        throw new RuntimeException('Expected a verification email');
    }
    return $match[1];
}

function register_attempt(Visitor $visitor, string $link, string $email): string
{
    $token = $visitor->token("survey_public.php?surveyuuid=$link");
    $request = $visitor->handle("survey_start.php?surveyuuid=$link", ['user_name'=>'Private Name', 'user_email'=>$email], $token);
    curl_setopt($request, CURLOPT_HEADER, true);
    preg_match('/attempt=([a-f0-9]{32})/', curl_exec($request), $match);
    return $match[1] ?? '';
}

echo "# Audience, delivery, revocation and verification\n";
$account = ['firstname'=>'Veri','lastname'=>'Fied', 'email'=>"verify-$run@example.com", 'contact'=>'1',
    'address'=>'x', 'type'=>3, 'password'=>'original-password'];
$manage = fn($action, $fields) => $admin->action($action, $fields, 'index.php');
$manage('save_user', $account);
$email = $account['email'];
$uid = (int)value("SELECT id FROM users WHERE email='$email'");
$voter = new Visitor();
$voter->action('login', $account);
$fields = ['title'=>"Restricted $run", 'start_date'=>date('Y-m-d\TH:i', strtotime('-1 hour')),
    'end_date'=>date('Y-m-d\TH:i', strtotime('+1 day')), 'verify_email'=>1, 'private_results'=>1, 'one_response'=>0];
check('invalid audience refused', '0', $manage('save_survey', $fields + ['audience'=>'other']));
$sid = (int)$manage('save_survey', $fields);
if (!$sid) throw new RuntimeException('Survey creation failed');
$manage('save_question', ['sid'=>$sid,'type'=>'textfield_s','question'=>'Secret question']);
$manage('save_question', ['sid'=>$sid,'type'=>'quadratic_voting','question'=>'Select','options'=>['Trains','Buses']]);
$questions = array_column($conn->query("SELECT id FROM questions WHERE survey_id=$sid ORDER BY id")->fetch_all(), 0);
$payload = ['answer'=>[$questions[0]=>"Hidden-$run", $questions[1]=>[2,0,0,1]]];
$memberData = $payload + ['survey_id'=>$sid];
$invite = ['id'=>$sid,'users'=>[$uid]];
$manage('activate_survey', ['id'=>$sid]);
check('members only blocks sharing', '0', $manage('generate_public_survey_link', ['id'=>$sid]));
check('members only blocks invitations', '0', $manage('send_invitations', $invite));
check('verification stays required after activation', '0', $manage('save_survey', ['id'=>$sid,'verify_email'=>0] + $fields));
check('privacy stays locked after activation', '0', $manage('save_survey', ['id'=>$sid,'private_results'=>0] + $fields));
$change = fn($audience) => $manage('save_survey', ['id'=>$sid, 'audience'=>$audience] + $fields);
$change('public');
$old = $manage('generate_public_survey_link', ['id'=>$sid]);
$change('invite');
check('old link hides title', false, str_contains($voter->get("survey.php?surveyuuid=$old"), $fields['title']));
check('invite only blocks sharing', '0', $manage('replace_public_survey_link', ['id'=>$sid]));
check('invite only enforces one response', '1', value("SELECT one_response FROM survey_set WHERE id=$sid"));
$page = "index.php?page=survey_respond&id=$sid";
foreach (['index.php', 'index.php?page=my_surveys', $page] as $url) {
    check("non-invitee cannot see survey on $url", false, str_contains($voter->get($url), $fields['title']));
}
check('uninvited member cannot access verification', false, str_contains($voter->get($page), 'Send code'));
check('uninvited member cannot respond', '0', $voter->action('save_answer', $memberData, 'index.php'));
$bounce = $people['bounce']['id'];
$manage('send_invitations', ['id'=>$sid, 'users'=>[$bounce]]);
$failedLink = value("SELECT survey_uuid FROM survey_link WHERE survey_id=$sid AND user_id=$bounce");
check('failed delivery grants no access', false, str_contains($voter->get("survey.php?surveyuuid=$failedLink"), $fields['title']));
$manage('send_invitations', $invite);
check('successful recipient sees survey', true, str_contains($voter->get('index.php?page=my_surveys'), $fields['title']));
check('invited member still needs a code', '4', $voter->action('save_answer', $memberData, 'index.php'));
$revoke = ['id'=>$sid,'user_id'=>$uid];
$first = value("SELECT survey_uuid FROM survey_link WHERE survey_id=$sid AND user_id=$uid");
$voter->action('revoke_invitation', $revoke, 'index.php');
check('only admins revoke', 403, $voter->status);
$admin->get('ajax.php?action=revoke_invitation', $revoke);
check('revocation requires CSRF', 403, $admin->status);
check('revoke', '1', $manage('revoke_invitation', $revoke));
check('revoked member cannot submit', '0', $voter->action('save_answer', $memberData, 'index.php'));
check('revoked invitation cannot submit', '0', $voter->action('save_answer', ['surveyuuid'=>$first] + $payload, 'index.php'));
$manage('send_invitations', $invite);
$uuid = value("SELECT survey_uuid FROM survey_link WHERE survey_id=$sid AND user_id=$uid AND link_status='active'");
check('resend issues new link after revoke', true, $uuid !== '' && $first !== $uuid);
$guest = new Visitor();
$url = "survey_start.php?surveyuuid=$uuid";
$csrf = $guest->token($url);
$linkData = ['surveyuuid'=>$uuid] + $payload;
check('personal link cannot skip verification', '4', $guest->get('ajax.php?action=save_answer', $linkData, $csrf));
$send = ['verification'=>'send'];
$verify = fn($code) => ['verification'=>'check','code'=>$code];
$guest->get($url, $send);
check('GET and missing CSRF send no codes', 2, count(mail_to($email)));
check('code sent on request', true, str_contains($guest->get($url, $send, $csrf), 'Verification code'));
$otp = latest_code($email);
$otherBrowser = new Visitor();
check('code is session bound', false, str_contains($otherBrowser->get($url, $verify($otp), $otherBrowser->token($url)), 'Secret question'));
$wrong = $otp === '000000' ? '111111' : '000000';
for ($n=0; $n<5; $n++) $guest->get($url, $verify($wrong), $csrf);
check('five guesses invalidate a code', false, str_contains($guest->get($url, $verify($otp), $csrf), 'Secret question'));
$guest->get($url, $send, $csrf);
$code = latest_code($email);
check('verification reveals questions', true, str_contains($guest->get($url, $verify($code), $csrf), 'Secret question'));
check('link proof does not transfer to another session', '4', $otherBrowser->action('save_answer', $linkData, $url));
check('verified voter submits', '1', $guest->get('ajax.php?action=save_answer', $linkData, $csrf));
check('no replay', '3', $guest->get('ajax.php?action=save_answer', $linkData, $csrf));

echo "# Private reports and audit history\n";
$report = $admin->get("index.php?page=survey_results&id=$sid");
check('private report keeps net votes', true, str_contains($report, '+2 net') && str_contains($report, '-1 net'));
check('no private comment in report', false, str_contains($report, "Hidden-$run"));
$export = "survey_export.php?id=$sid&layout=responses";
$csv = $admin->get($export);
check('private CSV contains aggregate net votes', true, str_contains($csv, 'Trains,,2,0,2') && str_contains($csv, 'Buses,,0,1,-1'));
check('private CSV has no respondent fields', false, str_contains($csv, "Hidden-$run") || str_contains($csv, $email) || str_contains($csv, 'Response'));
$admin->get($export, ['identified'=>1], $admin->token('index.php'));
check('even owner cannot identify private results', 403, $admin->status);
$log = $admin->get("index.php?page=audit_log&survey=$sid");
check('audit history covers lifecycle and exports', true, str_contains($log, 'Activate survey') && str_contains($log, 'Export totals')
    && str_contains($log, 'Revoke invitation') && str_contains($log, 'Send invitation') && str_contains($log, 'Invitation failed'));
check('audit excludes secrets and responses', false, str_contains($log, $uuid) || str_contains($log, "Hidden-$run") || str_contains($log, $email));
check('audit records actor, subject and timestamp', '1', value("SELECT COUNT(*) FROM admin_audit a JOIN survey_set s ON s.user_id=a.actor_id AND s.id=a.survey_id
    WHERE a.survey_id=$sid AND a.subject_id=$uid AND a.occurred_at IS NOT NULL AND a.event='revoke_invitation'"));
check('member cannot read audit', false, str_contains($voter->get('index.php?page=audit_log'), 'Administrative activity'));

echo "# Verified public and member channels\n";
$publicId = (int)$manage('clone_survey', ['id'=>$sid]);
check('duplicate preserves policies', 'invite11', value("SELECT CONCAT(audience,verify_email,private_results) FROM survey_set WHERE id=$publicId"));
$manage('save_survey', ['id'=>$publicId, 'audience'=>'public','private_results'=>0] + $fields);
$manage('activate_survey', ['id'=>$publicId]);
$public = $manage('generate_public_survey_link', ['id'=>$publicId]);
$questions = array_column($conn->query("SELECT id FROM questions WHERE survey_id=$publicId ORDER BY id")->fetch_all(), 0);
$payload = ['answer'=>[$questions[0]=>"Comment-$run", $questions[1]=>[2,0,0,1]]];
$memberPage = "index.php?page=survey_respond&id=$publicId";
$memberToken = $voter->token($memberPage);
$voter->get($memberPage, $send, $memberToken);
$memberCode = latest_code($email);
check('member verification works', true, str_contains($voter->get($memberPage, $verify($memberCode), $memberToken), 'Secret question'));
$browser = new Visitor();
$attempt = register_attempt($browser, $public, strtoupper($email));
$startUrl = "survey_start.php?attempt=$attempt";
$publicToken = $browser->token($startUrl);
$publicData = $payload + ['surveyuuid'=>$public,'attempt'=>$attempt];
check('unverified public registration cannot vote', '4', $browser->get('ajax.php?action=save_answer', $publicData, $publicToken));
check('send limit applies across channels', true, str_contains($browser->get($startUrl, $send, $publicToken), 'Too many requests'));
$conn->query("UPDATE auth_attempts SET ip='198.51.100.1' WHERE action='survey_code'");
$sends = value("SELECT COUNT(*) FROM auth_attempts WHERE action='survey_code'");
check('send limit applies across networks', true, str_contains($browser->get($startUrl, $send, $publicToken), 'Too many requests'));
check('refused requests do not prolong the wait', $sends, value("SELECT COUNT(*) FROM auth_attempts WHERE action='survey_code'"));
$conn->query("UPDATE auth_attempts SET date_created=NOW()-INTERVAL 16 MINUTE WHERE action='survey_code'");
$browser->get($startUrl, $send, $publicToken);
$publicCode = latest_code($email);
$secondAttempt = register_attempt($browser, $public, $email);
check('public code only works with own attempt', false, str_contains($browser->get("survey_start.php?attempt=$secondAttempt", $verify($publicCode), $publicToken), 'Secret question'));
check('verified public registration sees questions', true, str_contains($browser->get($startUrl, $verify($publicCode), $publicToken), 'Secret question'));
$answers = together([
    $browser->handle('ajax.php?action=save_answer', $publicData, $publicToken),
    $voter->handle('ajax.php?action=save_answer', $payload + ['survey_id'=>$publicId], $memberToken),
]);
sort($answers);
check('normalized address wins only once across channels', ['1','3'], $answers);
check('one verified submission committed', '1', value("SELECT COUNT(*) FROM survey_submissions WHERE survey_id=$publicId AND verified_key IS NOT NULL"));
check('no partial response committed', '2', value("SELECT COUNT(*) FROM answers WHERE survey_id=$publicId"));
$again = json_decode($manage('send_invitations', ['id'=>$publicId, 'users'=>[$uid]]), true);
check('verified respondent excluded from reminders', [$uid], $again['skipped']);
check('already answered verified member sees completion', true, str_contains($voter->get($memberPage), 'already responded'));
foreach (['responses','answers'] as $layout) {
    $url = "survey_export.php?id=$publicId&layout=$layout";
    $csv = $admin->get($url . '&identified=1');
    check("$layout omits personal fields and comments", 0, preg_match("/Name|Email|Datetime|Response ID|$run|Private Name|Secret question/", $csv));
    check("$layout still includes choice data", true, str_contains($csv, 'Trains'));
    $admin->get($url, ['identified'=>1]);
    check('identified export requires CSRF', 403, $admin->status);
    $raw = $admin->get($url, ['identified'=>1], $admin->token('index.php'));
    check("owner can explicitly request $layout", true, str_contains($raw, $email) && str_contains($raw, "Comment-$run"));
    check("identified $layout audited once", '1', value("SELECT COUNT(*) FROM admin_audit WHERE event='export_identified_$layout' AND survey_id=$publicId"));
}
$signed = (int)$manage('clone_survey', ['id'=>$sid]);
$manage('save_survey', ['id'=>$signed,'audience'=>'invite','verify_email'=>0] + $fields);
$manage('activate_survey', ['id'=>$signed]);
$manage('send_invitations', ['id'=>$signed,'users'=>[$uid]]);
$questions = array_column($conn->query("SELECT id FROM questions WHERE survey_id=$signed ORDER BY id")->fetch_all(), 0);
$data = ['survey_id'=>$signed, 'answer'=>[$questions[0]=>'Test', $questions[1]=>null]];
check('invited signed-in member submits', '1', $voter->action('save_answer', $data, 'index.php'));
check('signed-in submission consumes personal invitation', 'completed',
    value("SELECT link_status FROM survey_link WHERE survey_id=$signed AND user_id=$uid"));
$manage('save_user', ['type'=>1, 'id'=>$uid, 'password'=>''] + $account);
$voter->get($url, ['identified'=>1], $voter->token('index.php'));
check('another administrator cannot export identities', 403, $voter->status);
check('other administrators see withheld comments', false, str_contains($voter->get("index.php?page=survey_results&id=$publicId"), "Comment-$run"));
check('role change audited', '1', value("SELECT COUNT(*) FROM admin_audit WHERE subject_id=$uid AND event='change_role'"));
$manage('delete_user', ['id'=>$uid]);
check('audit survives account deletion', '1', value("SELECT COUNT(*) FROM admin_audit WHERE subject_id=$uid AND event='delete_user'"));
