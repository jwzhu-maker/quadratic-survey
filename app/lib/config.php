<?php
/**
 * Application configuration.
 *
 * Values come from environment variables. For a non-Docker install, copy
 * config.local.php.example to config.local.php (git-ignored) in the project root
 * and set them there. Never commit real credentials.
 */

if (defined('APP_CONFIG_LOADED')) {
  return;
}
define('APP_CONFIG_LOADED', true);

// The project root: the folder that holds index.php, app/ and PHPMailer-master/.
define('APP_ROOT', dirname(__DIR__, 2));

$local_config = APP_ROOT . '/config.local.php';
$GLOBALS['__app_local_config'] = is_file($local_config) ? (array)(include $local_config) : array();

function app_config(string $key, ?string $default = null): ?string
{
  $local = $GLOBALS['__app_local_config'] ?? array();
  if (array_key_exists($key, $local)) {
    return (string)$local[$key];
  }
  $value = getenv($key);
  return ($value === false || $value === '') ? $default : $value;
}

define('DB_HOST', app_config('DB_HOST', 'localhost'));
define('DB_USER', app_config('DB_USER', 'survey'));
define('DB_PASSWORD', app_config('DB_PASSWORD', ''));
define('DB_NAME', app_config('DB_NAME', 'survey_db'));
define('DB_PORT', (int)app_config('DB_PORT', '3306'));

// Public base URL used in emailed survey links, e.g. https://survey.example.com
define('APP_BASE_URL', rtrim(app_config('APP_BASE_URL', ''), '/'));
define('APP_DEBUG', app_config('APP_DEBUG', '0') === '1');
define('APP_TIMEZONE', app_config('APP_TIMEZONE', 'Asia/Singapore'));

// Optional: restrict public-survey respondents to one email domain, e.g. "example.org"
define('PUBLIC_SURVEY_EMAIL_DOMAIN', app_config('PUBLIC_SURVEY_EMAIL_DOMAIN', ''));

define('SMTP_HOST', app_config('SMTP_HOST', 'smtp.gmail.com'));
define('SMTP_PORT', (int)app_config('SMTP_PORT', '587'));
// tls = STARTTLS (usually port 587), ssl = TLS from the start (port 465), none = unencrypted local relay
define('SMTP_ENCRYPTION', strtolower(app_config('SMTP_ENCRYPTION', SMTP_PORT === 465 ? 'ssl' : 'tls')));
define('SMTP_USERNAME', app_config('SMTP_USERNAME', ''));
define('SMTP_PASSWORD', app_config('SMTP_PASSWORD', ''));
define('SMTP_FROM', app_config('SMTP_FROM', 'no-reply@example.com'));

date_default_timezone_set(APP_TIMEZONE);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
