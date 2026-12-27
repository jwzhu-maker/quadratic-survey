<?php
require_once __DIR__ . '/../lib/security.php';
require_login();
$collection = 'overview';
require __DIR__ . '/../partials/survey_gallery.php';
