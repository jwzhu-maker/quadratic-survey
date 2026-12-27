<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../lib/ui.php';
$person = $conn->query('SELECT firstname, middlename, lastname, email, contact, address, type FROM users WHERE id = ' . int_param('id'))->fetch_assoc();
if (!$person) {
  exit('User not found.');
}
$name = implode(' ', array_filter([$person['firstname'], $person['middlename'], $person['lastname']]));
?>
<dl class="user-details">
  <dt>Name</dt><dd><?= e($name) ?></dd>
  <dt>Email</dt><dd><?= e($person['email']) ?></dd>
  <dt>Contact</dt><dd><?= e($person['contact'] ?: '—') ?></dd>
  <dt>Address</dt><dd><?= e($person['address'] ?: '—') ?></dd>
  <dt>Role</dt><dd><?= e(USER_ROLES[$person['type']] ?? '—') ?></dd>
</dl>
