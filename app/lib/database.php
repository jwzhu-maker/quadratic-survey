<?php
require_once __DIR__ . '/config.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
  mysqli_report(MYSQLI_REPORT_OFF);
  $conn = @new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, DB_PORT);
  if ($conn->connect_errno) {
    error_log('Database connection failed: ' . $conn->connect_error);
    http_response_code(500);
    die('Database connection failed.');
  }
  $conn->set_charset('utf8mb4');
  // Keep MySQL now() in the same timezone as PHP (survey dates are entered as local time).
  $conn->query("SET time_zone = '" . date('P') . "'");
}

/**
 * Cache the columns for schema validation and command-line tools.
 */
function schema_has(string $column): bool
{
  global $conn;
  static $columns = null;
  if ($columns === null) {
    $columns = array();
    $result = $conn->query('SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = DATABASE()');
    foreach ($result ? $result->fetch_all() : array() as [$table, $name]) {
      $columns[strtolower($table . '.' . $name)] = true;
    }
  }
  return isset($columns[$column]);
}

/** False until every script in database/ has been applied (see scripts/migrate.php). */
function schema_is_current(): bool
{
  foreach (array('survey_set.cover_id', 'survey_set.one_response', 'questions.is_required', 'survey_link.date_sent',
    'auth_attempts.id', 'password_resets.id', 'answers.submission_id', 'survey_submissions.id',
    'survey_set.audience', 'survey_set.verify_email', 'survey_set.private_results',
    'survey_submissions.verified_key', 'admin_audit.event') as $column) {
    if (!schema_has($column)) {
      return false;
    }
  }
  static $ready = null;
  if ($ready === null) {
    global $conn;
    $result = $conn->query("SELECT 1 FROM information_schema.columns
      WHERE table_schema=DATABASE() AND table_name='answers' AND column_name='submission_id' AND is_nullable='NO'
        AND (SELECT GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics
          WHERE table_schema=DATABASE() AND table_name='survey_submissions'
            AND index_name='verified_once' AND non_unique=0)='survey_id,verified_key'
        AND EXISTS (SELECT 1 FROM information_schema.statistics
          WHERE table_schema=DATABASE() AND table_name='users' AND index_name='users_email_unique'
          AND column_name='email' AND non_unique=0)");
    $ready = $result && $result->num_rows === 1;
  }
  return $ready;
}

// Do not accept traffic on a partially upgraded database.
if (PHP_SAPI !== 'cli' && !schema_is_current()) {
  http_response_code(503);
  exit('Database update required. Please contact the administrator.');
}
