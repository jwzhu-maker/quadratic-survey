<?php
require_once __DIR__ . '/app/lib/security.php';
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
<title>Sign in · Quadratic</title>
<?php include __DIR__ . '/app/partials/head_assets.php' ?>
</head>
<body class="signin">
<aside class="intro">
  <?= brand() ?>
  <p class="slogan">Make every<br>voice count.</p>
</aside>
<main>
  <form id="login-form" method="post" action="javascript_required.php">
    <h1>Welcome back</h1>
    <p>Sign in to your Quadratic workspace.</p>
    <label for="email">Email address</label>
    <div class="field"><?= icon('mail') ?><input class="form-control" type="email" id="email" name="email" placeholder="you@company.com" autocomplete="username" required></div>
    <div class="actions"><label for="password">Password</label><a class="password-help" href="forgot.php">Forgot password?</a></div>
    <div class="field"><?= icon('lock-keyhole') ?><input class="form-control" type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password">
      <button class="quiet" type="button" aria-label="Show password" aria-pressed="false"><?= icon('eye') ?></button>
    </div>
    <div role="alert" class="text-danger"></div>
    <button type="submit" class="btn btn-primary">Sign in <?= icon('arrow-right') ?></button>
  </form>
</main>
<script src="assets/studio/signin.js"></script>
</body></html>
