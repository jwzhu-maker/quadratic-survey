<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../partials/questionnaire.php';
$survey = $conn->query('SELECT * FROM survey_set WHERE id='.int_param('id'))->fetch_assoc();
if (!$survey) {
    echo '<div class="empty">Survey not found.</div>';
    return;
}
questionnaire($conn,$survey,'preview');
