<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/ui.php';
$editing = isset($id);
$self = $editing && (int)$id === (int)$_SESSION['login_id'];
?>
<form id="manage_user" method="post">
  <input type="hidden" name="id" value="<?= (int)($id??0) ?>">
  <div class="split">
    <section class="card">
      <div class="card-header"><h2><?= icon('users') ?> Personal details</h2></div>
      <div class="card-body">
        <label for="firstname">First name</label>
        <input class="form-control" name="firstname" id="firstname" required maxlength="200" value="<?= e($firstname??'') ?>">
        <label for="middlename">Middle name (optional)</label>
        <input class="form-control" name="middlename" id="middlename" maxlength="200" value="<?= e($middlename??'') ?>">
        <label for="lastname">Last name</label>
        <input class="form-control" name="lastname" id="lastname" required maxlength="200" value="<?= e($lastname??'') ?>">
        <label for="contact">Contact number</label>
        <input class="form-control" name="contact" id="contact" type="tel" required maxlength="100" value="<?= e($contact??'') ?>">
        <label for="address">Address</label>
        <textarea class="form-control" name="address" id="address" rows="3" required maxlength="2000"><?= e($address??'') ?></textarea>
      </div>
    </section>
    <section class="card">
      <div class="card-header"><h2><?= icon('lock-keyhole') ?> Account access</h2></div>
      <div class="card-body">
        <label for="type">Role</label>
        <?php if ($self): ?><input type="hidden" name="type" value="<?= USER_TYPE_ADMIN ?>"><?php endif ?>
        <select name="type" id="type" class="custom-select" aria-describedby="permissions" <?= $self?'disabled':'' ?>>
          <?php foreach (USER_ROLES as $key=>$label): ?>
            <option value="<?= $key ?>" <?= (int)($type??USER_TYPE_SUBSCRIBER)===$key?'selected':'' ?>><?= $label ?></option>
          <?php endforeach ?>
        </select>
        <p id="permissions" class="hint" aria-live="polite"></p>
        <label for="email">Email address</label>
        <input class="form-control" name="email" id="email" type="email" required maxlength="200" value="<?= e($email??'') ?>">
        <label for="password"><?= $editing?'New password':'Password' ?></label>
        <input class="form-control" name="password" id="password" type="password" minlength="8" autocomplete="new-password" aria-describedby="password-hint" <?= $editing?'':'required' ?>>
        <?php if ($self): ?>
          <label for="current_password">Current password</label>
          <input class="form-control" type="password" name="current_password" id="current_password" autocomplete="current-password">
          <p class="hint">Required to change your own email address or password.</p>
        <?php endif ?>
        <p id="password-hint" class="hint">Use at least 8 characters. <?= $editing?'Leave both fields blank to keep the current password.':'' ?></p>
        <label for="cpass">Confirm password</label>
        <input class="form-control" type="password" name="cpass" id="cpass" autocomplete="new-password" <?= $editing?'':'required' ?>>
      </div>
    </section>
  </div>
  <p id="user-error" class="text-danger" role="alert"></p>
  <div class="actions">
    <a class="btn btn-secondary" href="index.php?page=users">Cancel</a>
    <button class="btn btn-primary" type="submit"><?= $editing?'Save changes':'Create user' ?></button>
  </div>
</form>
