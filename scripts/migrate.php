<?php
// Brings an existing database up to date. Safe to run again: changes already in place are skipped.
//   php scripts/migrate.php
// The app's own database account usually cannot alter tables. Use one that can with:
//   MIGRATE_DB_USER=root MIGRATE_DB_PASSWORD='...' php scripts/migrate.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/lib/config.php';

// db_change_01.sql and 02 are for much older installs. 02 also deletes data, so neither runs here.
const CHANGES = array('db_change_03.sql', 'db_change_04.sql', 'db_change_05.sql', 'db_change_06.sql');
// Table exists, column exists, index exists.
const ALREADY_APPLIED = array(1050, 1060, 1061);

$own_account = getenv('MIGRATE_DB_USER') ?: '';
mysqli_report(MYSQLI_REPORT_OFF);
$db = @new mysqli(
    DB_HOST,
    $own_account !== '' ? $own_account : DB_USER,
    $own_account !== '' ? (string)getenv('MIGRATE_DB_PASSWORD') : DB_PASSWORD,
    DB_NAME,
    DB_PORT
);
if ($db->connect_errno) {
    fwrite(STDERR, 'Database connection failed: ' . $db->connect_error . "\n");
    exit(1);
}

$db->set_charset('utf8mb4');
$db->query("SET time_zone = '" . date('P') . "'");
$duplicates = $db->query('SELECT 1 FROM users GROUP BY LOWER(TRIM(email)) HAVING COUNT(*) > 1 LIMIT 1');
if (!$duplicates || $duplicates->num_rows) {
    fwrite(STDERR, "Cannot ensure unique account emails. Resolve duplicate addresses in users and retry.\n");
    exit(1);
}
if (!$db->query('UPDATE users SET email = TRIM(email) WHERE BINARY email <> BINARY TRIM(email)')) {
    exit(1);
}
$applied = 0;
foreach (CHANGES as $file) {
    $sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/../database/' . $file));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        if ($db->query($statement)) {
            $applied++;
            echo "$file: " . strtok($statement, "\n") . "\n";
        } elseif (!in_array($db->errno, ALREADY_APPLIED, true)) {
            fwrite(STDERR, "$file failed: {$db->error}\n");
            if ($db->errno === 1142) {
                fwrite(STDERR, "This account cannot change tables. Set MIGRATE_DB_USER and MIGRATE_DB_PASSWORD to one that can.\n");
            }
            exit(1);
        }
    }
}
// The old export began a response at the first repeated question per person.
// Apply that rule once, preserving all existing answers, before making the key mandatory.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if ($db->query("SHOW COLUMNS FROM answers LIKE 'submission_id'")->fetch_assoc()['Null'] === 'YES') {
    $db->begin_transaction();
    $insert = $db->prepare('INSERT INTO survey_submissions (survey_id,user_id,public_survey_user_id,submitted_at)
                            VALUES (?,?,?,?)');
    $update = $db->prepare('UPDATE answers SET submission_id=? WHERE id=?');
    $cursor = 0;
    $latest = [];
    do {
        $batch = $db->query("SELECT id,survey_id,user_id,COALESCE(public_survey_user_id,0) AS public_id,
                                    question_id,date_created FROM answers
                             WHERE submission_id IS NULL AND id > $cursor ORDER BY id LIMIT 500");
        foreach ($batch as $row) {
            $cursor = (int)$row['id'];
            $who = implode(':', [$row['survey_id'], $row['user_id'], $row['public_id']]);
            if (!isset($latest[$who]) || isset($latest[$who]['seen'][$row['question_id']])) {
                $insert->bind_param('iiis', $row['survey_id'], $row['user_id'], $row['public_id'], $row['date_created']);
                $insert->execute();
                $latest[$who] = ['id' => $db->insert_id, 'seen' => []];
            }
            $latest[$who]['seen'][$row['question_id']] = true;
            $update->bind_param('ii', $latest[$who]['id'], $cursor);
            $update->execute();
        }
    } while ($batch->num_rows === 500);
    // Links used to store an arbitrary expiry date that was never checked. Now that it is,
    // let the links already sent out work until their survey closes.
    $db->query("UPDATE survey_link l JOIN survey_set s ON s.id=l.survey_id SET l.expired_date=s.end_date
                WHERE l.link_status='active' AND l.is_expired=0");
    $db->commit();
    $db->query('ALTER TABLE answers MODIFY submission_id BIGINT NOT NULL');
    $applied++;
}
require_once __DIR__ . '/../app/lib/survey_maintenance.php';
migrate_all_questions_to_sections($db);
echo $applied ? "Database updated ($applied changes).\n" : "Database is already up to date.\n";
