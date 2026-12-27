<?php
require_once __DIR__ . '/app/lib/security.php';
require_once __DIR__ . '/app/lib/actions.php';

/*
 * Action dispatcher. Every action declares who may call it:
 *   public - anyone (login, respondents submitting answers)
 *   user   - any logged-in user
 *   admin  - administrators only
 * All actions must be POST requests carrying the CSRF token.
 */
const AJAX_ACTIONS = array(
  'login' => 'public',
  'save_answer' => 'public',
  'logout' => 'public',
  'request_password_reset' => 'public',
  'reset_password' => 'public',
  'update_user' => 'user',
  'save_user' => 'admin',
  'delete_user' => 'admin',
  'save_page_img' => 'admin',
  'save_survey' => 'admin',
  'delete_survey' => 'admin',
  'archive_survey' => 'admin',
  'activate_survey' => 'admin',
  'suspend_survey' => 'admin',
  'clone_survey' => 'admin',
  'send_invitations' => 'admin',
  'revoke_invitation' => 'admin',
  'generate_public_survey_link' => 'admin',
  'replace_public_survey_link' => 'admin',
  'save_question' => 'admin',
  'delete_question' => 'admin',
  'action_update_qsort' => 'admin',
  'copy_question' => 'admin',
  'update_section_title' => 'admin',
  'get_new_section_id' => 'admin',
  'delete_section' => 'admin',
);

$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';

if (!array_key_exists($action, AJAX_ACTIONS)) {
  http_response_code(404);
  exit('0');
}

// Signing out is a plain form, so it answers with redirects. Without a valid token nothing happens:
// other sites cannot sign people out, and an expired session ends up on the sign-in page.
if ($action === 'logout') {
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid()) {
    (new Action())->logout();
  } else {
    header('Location: index.php');
  }
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('0');
}

if (!csrf_valid()) {
  http_response_code(403);
  exit('0');
}

$access = AJAX_ACTIONS[$action];
if (($access === 'user' && !is_logged_in()) || ($access === 'admin' && !is_admin())) {
  http_response_code(403);
  exit('0');
}

$result = (new Action())->dispatch($action);
if ($result !== false && $result !== null) {
  echo $result;
}
