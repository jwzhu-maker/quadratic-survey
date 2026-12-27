<?php require_once __DIR__ . '/../lib/security.php'; require_admin(); ?>
<?php
require_once __DIR__ . '/../lib/database.php';
$qry = $conn->query("SELECT * FROM users where id = " . int_param('id'))->fetch_assoc();
if (!$qry) {
	echo '<div class="empty">User not found.</div>';
	return;
}
foreach ($qry as $k => $v) {
	if ($k !== 'password') {
		$$k = $v;
	}
}
include __DIR__ . '/../partials/user_form.php';
?>