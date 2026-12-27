<?php
// Creates the first administrator from ADMIN_EMAIL / ADMIN_PASSWORD (environment variables).
// Command line only. An existing account with that email is left unchanged.
//   ADMIN_EMAIL=you@example.com ADMIN_PASSWORD='a-long-password' php scripts/create_admin.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/lib/config.php';
require __DIR__ . '/../app/lib/database.php';

$email = trim((string)getenv('ADMIN_EMAIL'));
$password = (string)getenv('ADMIN_PASSWORD');
if ($email === '' && $password === '') {
    fwrite(STDERR, "ADMIN_EMAIL and ADMIN_PASSWORD are not set; no admin account created.\n");
    exit(0);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
    fwrite(STDERR, "ADMIN_EMAIL must be a valid email and ADMIN_PASSWORD at least 8 characters.\n");
    exit(1);
}

$stmt = $conn->prepare('SELECT id FROM users WHERE email = ?');
$stmt->bind_param('s', $email);
$stmt->execute();
if ($stmt->get_result()->fetch_row()) {
    echo "Admin account $email already exists; left unchanged.\n";
    exit(0);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare(
    "INSERT INTO users (firstname, lastname, middlename, contact, address, email, password, type)
     VALUES ('Admin', 'User', '', '', '', ?, ?, 1)"
);
$stmt->bind_param('ss', $email, $hash);
if (!$stmt->execute()) {
    fwrite(STDERR, "Could not create administrator.\n");
    exit(1);
}
echo "Created admin account $email.\n";
