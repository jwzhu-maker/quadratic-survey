<?php
// Router for PHP's built-in development server, which ignores .htaccess.
// Mirrors the .htaccess deny rules so .env, dumps, scripts, app/ code and uploads are not served,
// and its redirects for renamed pages.
//   php -S 0.0.0.0:8080 -t . scripts/dev-router.php
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$denied = '#(^|/)\.'                                                           // dotfiles: .env, .git, ...
        . '|^/(app|database|docs|docker|scripts|tests|PHPMailer|PHPMailer-master)(/|$)'
        . '|\.(sql|md|phar|example|ini|yml|yaml|lock|sh)$'
        . '|^/(Dockerfile|config\.local\.php)$#i';
$upload_script = '#^/assets/uploads/.*\.(php\d?|phtml|phar|pht|phps)$#i';
if (preg_match($denied, $path) || preg_match($upload_script, $path)) {
    http_response_code(404);
    echo 'Not found';
    return true;
}
$renamed = array(
    '/surveystart.php' => 'survey_start.php',
    '/surveycancel.php' => 'survey_cancel.php',
    '/surveyend.php' => 'survey_confirmation.php',
    '/download_survey_result.php' => 'survey_export.php',
);
if (isset($renamed[$path])) {
    $query = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
    header('Location: /' . $renamed[$path] . ($query === '' ? '' : '?' . $query), true, 308);
    return true;
}
return false;
