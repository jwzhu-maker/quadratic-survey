<?php
// Opened from the link in a password reset email. The token is checked again, and used up, by ajax.php.
require_once __DIR__ . '/app/lib/security.php';
require_once __DIR__ . '/app/lib/database.php';

$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$ref = is_string($_GET['reset'] ?? null) ? $_GET['reset'] : '';
$token = $_SESSION['reset_views'][$ref] ?? $token;
$valid = false;
if ($token !== '' && schema_has('password_resets.id')) {
  $hash = hash('sha256', $token);
  $stmt = $conn->prepare('SELECT 1 FROM password_resets WHERE token_hash = ? AND expires_at > now()');
  $stmt->bind_param('s', $hash);
  $stmt->execute();
  $valid = $stmt->get_result()->fetch_row() !== null;
  if ($valid) {
    $ref = substr(hash_hmac('sha256', $token, csrf_token()), 0, 32);
    $_SESSION['reset_views'][$ref] = $token;
    $_SESSION['reset_views'] = array_slice($_SESSION['reset_views'], -5, null, true);
  }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<?php if ($valid): ?><meta name="private-query" content="reset=<?= e($ref) ?>"><?php endif ?>
<title>Choose a new password · Quadratic</title>
<?php include __DIR__ . '/app/partials/head_assets.php' ?>
</head>
<body class="public-survey">
<header><?= brand() ?></header>
<main class="card paper narrow">
<?php if ($valid): ?>
  <form class="card-body" id="reset-form" method="post" action="javascript_required.php">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <h1>Choose a new password</h1>
    <label for="password" class="mt-3">New password</label>
    <input class="form-control" type="password" id="password" name="password" minlength="8" autocomplete="new-password" required aria-describedby="password-hint">
    <p class="hint" id="password-hint">Use at least 8 characters.</p>
    <label for="cpass">Confirm password</label>
    <input class="form-control" type="password" id="cpass" name="cpass" autocomplete="new-password" required>
    <div role="alert" class="text-danger mt-2"></div>
    <button class="btn btn-primary">Save password</button>
  </form>
  <div class="card-body result" id="reset-done" tabindex="-1" hidden>
    <?= icon('circle-check') ?>
    <h1>Password changed</h1>
    <p class="hint">Any other open sessions have been signed out.</p>
    <a class="btn btn-primary" href="login.php">Sign in</a>
  </div>
<?php else: ?>
  <div class="card-body result">
    <?= icon('clock-3') ?>
    <h1>This link no longer works</h1>
    <p class="hint">Reset links work once and expire after one hour.</p>
    <a class="btn btn-primary" href="forgot.php">Request a new link</a>
  </div>
<?php endif ?>
</main>
<script src="assets/studio/signin.js"></script>
</body></html>
