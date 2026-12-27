<?php
/**
 * Shared security helpers: session bootstrap, authentication / authorisation guards,
 * CSRF protection and output escaping.
 *
 * Include with require_once at the top of every entry point, before any output.
 */

require_once __DIR__ . '/config.php';

const USER_TYPE_ADMIN = 1;
const USER_TYPE_STAFF = 2;
const USER_TYPE_SUBSCRIBER = 3;

function app_session_start(): void
{
  if (session_status() === PHP_SESSION_ACTIVE) {
    return;
  }
  if (headers_sent()) {
    // Cannot change cookie params any more; fall back to a best-effort start.
    @session_start();
    return;
  }
  $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (str_starts_with(APP_BASE_URL, 'https://'));
  session_set_cookie_params(array(
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
  ));
  ini_set('session.use_strict_mode', '1');
  session_start();
}

app_session_start();

function is_logged_in(): bool
{
  global $conn;
  static $checked_id = null;
  $id = (int)($_SESSION['login_id'] ?? 0);
  if ($id <= 0) {
    return false;
  }
  if ($id === $checked_id) {
    return true;
  }

  // Reflect role changes and account deletion on the very next request, even
  // in sessions that were already open when an administrator made the change.
  require_once __DIR__ . '/database.php';
  $user = $conn->query("SELECT type, firstname, middlename, lastname, email, password FROM users WHERE id = $id")->fetch_assoc();
  if (!$user || !hash_equals(password_fingerprint($user['password'], $user['email']), (string)($_SESSION['login_key'] ?? ''))) {
    $_SESSION = [];
    session_regenerate_id(true);
    return false;
  }
  unset($user['password']);
  foreach ($user as $field => $value) {
    $_SESSION['login_' . $field] = $value;
  }
  $checked_id = $id;
  return true;
}

/**
 * Ties a session to the password it was opened with, so changing or resetting a password signs out
 * every other session. The session stores this digest, never the password hash itself.
 */
function password_fingerprint(string $password_hash, string $email): string
{
  return hash('sha256', 'session' . $email . "\0" . $password_hash);
}

function is_admin(): bool
{
  return is_logged_in() && (int)($_SESSION['login_type'] ?? 0) === USER_TYPE_ADMIN;
}

function is_ajax_request(): bool
{
  return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
}

/** Page guard: any authenticated user. */
function require_login(): void
{
  if (is_logged_in()) {
    return;
  }
  if (is_ajax_request() || headers_sent()) {
    http_response_code(401);
    exit('Your session has expired. Please <a href="login.php">log in</a> again.');
  }
  header('Location: login.php');
  exit;
}

/** Page guard: administrators only. */
function require_admin(): void
{
  require_login();
  if (!is_admin()) {
    http_response_code(403);
    exit('You do not have permission to access this page.');
  }
}

/** Escape a value for HTML text or attribute context. */
function e(mixed $value): string
{
  return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Read a positive integer request parameter (GET by default); 0 when missing/invalid. */
function int_param(string $key, ?array $source = null): int
{
  $source = $source ?? $_GET;
  $value = $source[$key] ?? null;
  if (is_array($value) || $value === null) {
    return 0;
  }
  $int = filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
  return $int === false ? 0 : $int;
}

/** Survey links are UUID-shaped; anything else is rejected. */
function valid_uuid(?string $value): bool
{
  return is_string($value) && preg_match('/\A[0-9a-zA-Z]{8}-[0-9a-zA-Z]{4}-[0-9a-zA-Z]{4}-[0-9a-zA-Z]{4}-[0-9a-zA-Z]{12}\z/', $value) === 1;
}

/** Development behaviour (e.g. allowing respondents to retake surveys) is opt-in via APP_DEBUG. */
function is_dev_mode(): bool
{
  return APP_DEBUG;
}

function csrf_token(): string
{
  if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf_token'];
}

function csrf_valid(): bool
{
  $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
  return is_string($sent) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $sent);
}

/**
 * Send baseline security headers. Scripts may only come from this site's own files, so markup that
 * slipped past escaping still could not run any: keep scripts in assets/ and avoid onclick="".
 * Inline styles stay allowed because the report charts and SweetAlert set them.
 */
function send_security_headers(): void
{
  if (headers_sent()) {
    return;
  }
  header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
    . "img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
  header('X-Content-Type-Options: nosniff');
  header('X-Frame-Options: SAMEORIGIN');
  header('Referrer-Policy: no-referrer');
}

send_security_headers();
