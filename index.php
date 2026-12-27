<?php
require_once __DIR__ . '/app/lib/security.php';
require_login();

// Only these pages may be shown; each ?page= value is the name of a file in app/pages/.
const ADMIN_PAGES = array(
  'surveys', 'survey_create', 'survey_settings', 'survey_builder', 'survey_preview',
  'reports', 'audit_log', 'survey_results', 'archive', 'users', 'user_create', 'user_edit',
);
const USER_PAGES = array('overview', 'my_surveys', 'survey_respond');

// Earlier page names. Old bookmarks and links redirect to the current name.
const RENAMED_PAGES = array(
  'home' => 'overview', 'survey_list' => 'surveys', 'new_survey' => 'survey_create',
  'edit_survey' => 'survey_settings', 'view_survey' => 'survey_builder', 'preview_survey' => 'survey_preview',
  'survey_report' => 'reports', 'view_survey_report' => 'survey_results', 'user_list' => 'users',
  'new_user' => 'user_create', 'edit_user' => 'user_edit', 'survey_widget' => 'my_surveys',
  'answer_survey' => 'survey_respond',
);

// Scripts in assets/studio/ that only some pages use.
const PAGE_SCRIPTS = array(
  'overview' => array('gallery'), 'surveys' => array('gallery'), 'reports' => array('gallery'),
  'archive' => array('gallery'), 'my_surveys' => array('gallery'),
  'survey_create' => array('survey_form'), 'survey_settings' => array('survey_form'),
  'survey_builder' => array('builder'), 'users' => array('users'),
  'user_create' => array('user_form'), 'user_edit' => array('user_form'),
);

$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'overview';
if (isset(RENAMED_PAGES[$page])) {
  header('Location: index.php?' . http_build_query(array('page' => RENAMED_PAGES[$page]) + $_GET), true, 301);
  exit;
}
if (!in_array($page, USER_PAGES, true) && !(in_array($page, ADMIN_PAGES, true) && is_admin())) {
  $page = 'overview';
}
?>

<!DOCTYPE html>
<html lang="en">

<?php include __DIR__ . '/app/partials/head.php' ?>

<body class="workspace page-<?= e($page) ?>">
    <a class="sr-only sr-only-focusable skip" href="#main">Skip to main content</a>
    <?php include __DIR__ . '/app/partials/sidebar.php' ?>
    <?php include __DIR__ . '/app/partials/topbar.php' ?>
    <main class="desk" id="main">
      <div class="page-heading">
        <h1><?= e($title) ?></h1>
        <?php if (is_admin() && in_array($page,['overview','surveys'],true)): ?>
          <a class="btn btn-primary" href="index.php?page=survey_create"><?= icon('plus') ?> Create survey</a>
        <?php elseif ($page==='users'): ?>
          <a class="btn btn-primary" href="index.php?page=user_create"><?= icon('plus') ?> Add New User</a>
        <?php endif ?>
      </div>
      <?php include __DIR__ . '/app/pages/' . $page . '.php'; ?>
    </main>
      <div class="modal fade" id="survey_link_modal" role="dialog" aria-labelledby="share-heading" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered" role="document">
          <div class="modal-content">
            <div class="modal-header">
              <h2 class="modal-title" id="share-heading">Share survey</h2>
            </div>
            <div class="modal-body">
              <p>Share this link with respondents.</p>
              <div id="survey_link" tabindex="0"></div>
              <a class="another" id="open-link" target="_blank" rel="noopener noreferrer">Open survey in a new tab <?= icon('arrow-right') ?></a>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary mr-auto" id="replace-link">Replace link</button>
              <button type="button" class="btn btn-primary" id="copy" hidden>Copy link</button>
              <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
            </div>
          </div>
        </div>
      </div>
      <div class="modal" id="uni_modal" role="dialog" aria-labelledby="form-heading" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered" role="document">
          <div class="modal-content">
            <div class="modal-header">
              <h2 class="modal-title" id="form-heading"></h2>
            </div>
            <div class="modal-body">
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-primary" id="submit">Save</button>
              <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
            </div>
          </div>
        </div>
      </div>
  <?php include __DIR__ . '/app/partials/footer_scripts.php' ?>
  <script src="assets/studio/navigation.js"></script>
  <script src="assets/studio/forms.js"></script>
  <?php foreach (PAGE_SCRIPTS[$page] ?? array() as $script): ?>
  <script src="assets/studio/<?= $script ?>.js"></script>
  <?php endforeach ?>
  <?php if (is_admin()): ?><script src="assets/studio/surveys.js"></script><?php endif ?>
</body>
</html>
