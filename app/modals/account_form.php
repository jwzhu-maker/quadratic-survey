<?php
require_once __DIR__ . '/../lib/security.php';
require_login();
require_once __DIR__ . '/../lib/database.php';
// Personal account settings are always scoped to the signed-in user.
$meta = $conn->query('SELECT firstname, middlename, lastname, email FROM users WHERE id = ' . (int)$_SESSION['login_id'])->fetch_assoc();
if (!$meta) {
  exit('User not found.');
}
?>
<form id="manage-user" method="post">
  <label for="profile-firstname">First name</label>
  <input name="firstname" id="profile-firstname" class="form-control" required maxlength="200" autocomplete="given-name" value="<?= e($meta['firstname']) ?>">
  <label for="profile-middlename">Middle name (optional)</label>
  <input name="middlename" id="profile-middlename" class="form-control" maxlength="200" autocomplete="additional-name" value="<?= e($meta['middlename']) ?>">
  <label for="profile-lastname">Last name</label>
  <input name="lastname" id="profile-lastname" class="form-control" required maxlength="200" autocomplete="family-name" value="<?= e($meta['lastname']) ?>">
  <label for="profile-email">Email address</label>
  <input type="email" name="email" id="profile-email" class="form-control" required maxlength="200" autocomplete="email" value="<?= e($meta['email']) ?>">
  <label for="profile-password">New password</label>
  <input type="password" name="password" id="profile-password" class="form-control" autocomplete="new-password" minlength="8" aria-describedby="profile-hint">
  <p class="hint" id="profile-hint">Use at least 8 characters. Leave blank to keep your current password.</p>
  <div id="confirm-identity" hidden>
    <label for="profile-current" class="mt-3">Current password</label>
    <input type="password" name="current_password" id="profile-current" class="form-control" autocomplete="current-password" required disabled aria-describedby="current-hint">
    <p class="hint" id="current-hint">Needed to change your password or email address. Changing your password signs you out everywhere else.</p>
  </div>
  <div role="alert" class="text-danger mt-2"></div>
</form>
