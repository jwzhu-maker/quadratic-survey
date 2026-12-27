<?php
require_once __DIR__ . '/app/lib/security.php';

// Pop-up forms and details loaded into the workspace's modal by uni_modal().
// Only these may be loaded; each file in app/modals/ checks its own access.
const MODALS = array(
  'question' => 'question_form',
  'copy_question' => 'question_copy_form',
  'invite' => 'invite_form',
  'account' => 'account_form',
  'user' => 'user_details',
);

$name = is_string($_GET['name'] ?? null) ? $_GET['name'] : '';
if (!isset(MODALS[$name])) {
  http_response_code(404);
  exit('Not found.');
}
require __DIR__ . '/app/modals/' . MODALS[$name] . '.php';
