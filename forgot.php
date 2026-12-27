<?php
require_once __DIR__ . '/app/lib/security.php';
require_once __DIR__ . '/app/lib/database.php';
require_once __DIR__ . '/app/lib/mailer.php';
if (is_logged_in()) {
    header('Location: index.php?page=overview');
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Password help · Quadratic</title>
<?php include __DIR__ . '/app/partials/head_assets.php' ?>
</head>
<body class="public-survey">
<header><?= brand() ?></header>
<main class="card paper narrow">
<?php if (password_reset_available()): ?>
  <form class="card-body" id="forgot-form" method="post" action="javascript_required.php">
    <h1>Reset your password</h1>
    <p class="hint">Enter the email address you sign in with. We will email you a link to choose a new password.</p>
    <label for="email" class="mt-3">Email address</label>
    <input class="form-control" type="email" id="email" name="email" autocomplete="username" maxlength="200" required>
    <div role="alert" class="text-danger mt-2"></div>
    <button class="btn btn-primary">Email me a link <?= icon('send') ?></button>
    <a class="another" href="login.php">Back to sign in</a>
  </form>
  <div class="card-body result" id="forgot-sent" tabindex="-1" hidden>
    <?= icon('mail') ?>
    <h1>Check your email</h1>
    <p class="hint">If that address has an account, a reset link is on its way. It works once, for one hour. If nothing arrives, check your spam folder or contact your survey administrator.</p>
    <a class="btn btn-secondary" href="login.php">Back to sign in</a>
  </div>
<?php else: ?>
  <div class="card-body result">
    <?= icon('lock-keyhole') ?>
    <h1>Password help</h1>
    <p class="hint">Contact your survey administrator to reset your password.</p>
    <a class="btn btn-primary" href="login.php">Back to sign in</a>
  </div>
<?php endif ?>
</main>
<script src="assets/studio/signin.js"></script>
</body></html>
