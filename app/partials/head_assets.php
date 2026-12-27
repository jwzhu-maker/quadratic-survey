<?php
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/ui.php';
?>
<link rel="icon" href="assets/studio/q.svg">
<link rel="preload" href="assets/studio/inter.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/plugins/sweetalert2-theme-bootstrap-4/bootstrap-4.min.css">
<link rel="stylesheet" href="assets/dist/css/adminlte.min.css">
<?php if (($page??'')==='users'): ?>
<link rel="stylesheet" href="assets/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<?php endif ?>
<link rel="stylesheet" href="assets/studio/studio.css">
<script src="assets/plugins/jquery/jquery.min.js"></script>
<?php if (($page??'')==='survey_builder'): ?>
<script src="assets/plugins/jquery-ui/jquery-ui.min.js"></script>
<?php endif ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<script src="assets/studio/csrf.js"></script>
