<?php
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/ui.php';

function public_header(string $title): void {
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<?php // Personal links leave the address bar. A public link stays, so that people can copy it from there.
if (isset($GLOBALS['view']) && isset($_GET['surveyuuid']) && empty($GLOBALS['is_public'])): ?>
<meta name="private-query" content="view=<?= e($GLOBALS['view']) ?>">
<?php endif ?>
<title><?= plain_title($title) ?> · Quadratic</title>
<?php include __DIR__ . '/head_assets.php' ?>
</head>
<body class="public-survey">
<header><?= brand() ?></header>
<main>
<?php }

function public_footer(): void { ?>
</main>
<?php include __DIR__ . '/footer_scripts.php' ?>
</body>
</html>
<?php }

function survey_notice(string $title, string $message): void {
  public_header($title);
?>
<section class="card paper narrow result">
  <div class="card-body">
    <?= icon('circle-help') ?>
    <h1><?= e($title) ?></h1>
    <p class="hint"><?= e($message) ?></p>
  </div>
</section>
<?php
  public_footer();
}
