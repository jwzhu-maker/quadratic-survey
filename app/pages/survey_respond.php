<?php
require_once __DIR__ . '/../lib/security.php';
require_login();
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../partials/questionnaire.php';
$survey = $conn->query('SELECT * FROM survey_set WHERE id='.int_param('id'))->fetch_assoc();
require_once __DIR__ . '/../lib/survey_rules.php';
require_once __DIR__ . '/../lib/verification.php';
$member = (int)$_SESSION['login_id'];
$invitation = $survey && $survey['audience'] === 'invite' ? member_invitation($conn, $survey['id'], $member) : null;
if (!$survey || ($survey['audience'] === 'invite' && !$invitation)) {
    echo '<div class="empty">Survey not found.</div>';
    return;
}
$message = survey_unavailable($survey);
if ($message === '' && already_responded($conn, $survey, (int)$_SESSION['login_id'])) {
    $message = 'You have already responded to this survey. Thank you!';
}
if ($message) {
    echo '<div class="empty">'.e($message).'<p class="mt-3"><a href="index.php?page=my_surveys">Back to my surveys</a></p></div>';
    return;
}
if ($survey['verify_email']) {
    $scope = verification_scope($survey['id'], $_SESSION['login_email'], 'member:' . $member . ':' . ($invitation['id'] ?? 0));
    if (!verification_gate($conn, $scope, $_SESSION['login_email'], 'index.php?page=survey_respond&id=' . $survey['id'])) return;
    if (verified_response_exists($conn, $survey['id'], $_SESSION['login_email'])) {
        echo '<div class="empty">You have already responded to this survey.</div>';
        return;
    }
}
questionnaire($conn,$survey,'member');
