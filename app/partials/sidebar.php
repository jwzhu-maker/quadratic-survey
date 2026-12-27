<?php
$first = $_SESSION['login_firstname'] ?? '';
$last = $_SESSION['login_lastname'] ?? '';
$nav = is_admin() ? [
  'Overview' => ['layout-dashboard','overview'],
  'Surveys' => ['panels-top-left','surveys','survey_builder','survey_create','survey_settings','survey_preview'],
  'Reports' => ['chart-no-axes-column','reports','survey_results'],
  'Archive' => ['archive','archive'],
  'Users' => ['users','users','user_create','user_edit'],
  'Audit log' => ['list','audit_log']
] : ['Overview'=>['layout-dashboard','overview'], 'My surveys'=>['panels-top-left','my_surveys','survey_respond']];
?>
<aside id="rail">
  <div class="rail-heading">
    <a href="./" class="logo"><?= brand() ?></a>
    <button class="quiet" id="close-nav" aria-label="Close navigation"><?= icon('x') ?></button>
  </div>
  <nav aria-label="Main">
    <small>Workspace</small>
    <?php foreach ($nav as $label => [$symbol,$route]):
      if ($route === 'users') echo '<small>Administration</small>'; ?>
      <a href="index.php?page=<?= $route ?>" <?= in_array($page, array_slice($nav[$label],1),true) ? 'aria-current="page"' : '' ?>><?= icon($symbol).$label ?></a>
    <?php endforeach ?>
  </nav>
  <div class="dropup">
    <button class="profile" data-toggle="dropdown" aria-expanded="false">
      <span class="initials"><?= e(mb_strtoupper(mb_substr($first,0,1).mb_substr($last,0,1))) ?></span>
      <span><?= e(trim("$first $last")) ?><small><?= e(USER_ROLES[$_SESSION['login_type']] ?? 'Respondent') ?></small></span><?= icon('chevrons-up-down') ?>
    </button>
    <div class="dropdown-menu">
      <button type="button" class="dropdown-item" data-modal="modal.php?name=account" data-title="My account"><?= icon('settings') ?> My account</button>
      <form method="post" action="ajax.php?action=logout">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button class="dropdown-item"><?= icon('log-out') ?> Sign out</button>
      </form>
    </div>
  </div>
</aside>
<div class="veil" aria-hidden="true"></div>
