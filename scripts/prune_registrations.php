<?php
// Schedule daily. Never remove a completed registration or one with historic responses.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/lib/database.php';
if (!schema_is_current()) exit(1);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$total = 0;
do {
    $conn->query("DELETE FROM public_survey_users
        WHERE date_completed IS NULL AND date_created < NOW() - INTERVAL 30 DAY
          AND NOT EXISTS (SELECT 1 FROM survey_submissions s
            WHERE s.survey_id=public_survey_users.survey_id AND s.public_survey_user_id=public_survey_users.id)
        LIMIT 500");
    $deleted = $conn->affected_rows;
    $total += $deleted;
} while ($deleted === 500);
echo "Removed $total abandoned registrations.\n";
