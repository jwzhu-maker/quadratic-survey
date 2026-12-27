<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php
  require_once __DIR__ . '/../lib/security.php';
  $title = [
    'overview'=>'Overview', 'survey_create'=>'Create survey', 'survey_settings'=>'Survey settings',
    'survey_builder'=>'Survey builder', 'survey_preview'=>'Preview', 'surveys'=>'Surveys',
    'reports'=>'Reports', 'survey_results'=>'Survey report', 'users'=>'Users',
    'user_create'=>'Add user', 'user_edit'=>'Edit user',
    'my_surveys'=>'My surveys', 'survey_respond'=>'Take survey'
  ][$page ?? ''] ?? ucfirst(str_replace('_',' ', $page ?? 'Home'));
  ?>
  <title><?= e($title) ?> · Quadratic</title>
  <?php include __DIR__ . '/head_assets.php' ?>
</head>
