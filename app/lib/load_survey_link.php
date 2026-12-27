<?php
require_once __DIR__ . '/../partials/public_layout.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/survey_rules.php';

$attempt = is_string($_GET['attempt'] ?? null) ? $_GET['attempt'] : '';
$view = is_string($_GET['view'] ?? null) ? $_GET['view'] : '';
$survey_uuid = $_SESSION['attempts'][$attempt]['uuid'] ?? $_SESSION['survey_views'][$view] ?? $_GET['surveyuuid'] ?? ($_POST['surveyuuid'] ?? null);
$survey_link = null;
if (is_string($survey_uuid) && valid_uuid($survey_uuid)) {
  $stmt = $conn->prepare('SELECT * FROM survey_link WHERE survey_uuid = ?');
  $stmt->bind_param('s', $survey_uuid);
  $stmt->execute();
  $survey_link = $stmt->get_result()->fetch_assoc();
}
if (!$survey_link) {
  http_response_code(404);
  survey_notice('Survey link unavailable', isset($_GET['surveyuuid'])
    ? 'Check that you copied the entire link or ask the survey organiser for a new one.'
    : 'This page only works in the browser session that opened it. Open the survey again from your original link.');
  exit;
}

$survey_uuid = $survey_link['survey_uuid'];
// Exchange a shareable link for a session-only reference for subsequent navigation.
$view = substr(hash_hmac('sha256', $survey_uuid, csrf_token()), 0, 32);
$_SESSION['survey_views'][$view] = $survey_uuid;
$_SESSION['survey_views'] = array_slice($_SESSION['survey_views'], -100, null, true);
$survey_id = (int)$survey_link['survey_id'];
$is_public = (int)$survey_link['user_id'] === 0;
$stmt = $conn->prepare('SELECT * FROM survey_set WHERE id = ?');
$stmt->bind_param('i', $survey_id);
$stmt->execute();
$survey_row = $stmt->get_result()->fetch_assoc();
if (!$survey_row) {
  http_response_code(404);
  survey_notice('Survey unavailable', 'This survey is no longer available. Please contact the survey organiser.');
  exit;
}

if (!link_in_audience($survey_row, $survey_link)) {
  http_response_code(404);
  survey_notice('Survey link unavailable', 'Please contact the organiser for access.');
  exit;
}
if ($problem = link_unavailable($survey_link)) {
  survey_notice('Survey link unavailable', $problem);
  exit;
}
$survey_title = $survey_row['title'];
$error_message = survey_unavailable($survey_row);
if ($error_message === '' && already_responded($conn, $survey_row, (int)$survey_link['user_id'])) {
  $error_message = 'You have already responded to this survey.';
}
$receipt = $_SESSION['survey_receipts'][$_SESSION['last_receipt'][$survey_uuid] ?? ''] ?? null;
