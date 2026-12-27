<?php
// Only application-defined event names and numeric IDs. Keep history after deletion.
// Throw on failure so a mutation rolls back or a download stops before sending data.
function audit_event(mysqli $db, string $event, ?int $survey = null, ?int $subject = null): void
{
    $actor = (int)$_SESSION['login_id'];
    $stmt = $db->prepare('INSERT INTO admin_audit (actor_id,event,survey_id,subject_id) VALUES (?,?,?,?)');
    if (!$actor || !$stmt || !$stmt->bind_param('isii', $actor, $event, $survey, $subject) || !$stmt->execute()) {
        throw new RuntimeException('Could not record administrative event.');
    }
}
