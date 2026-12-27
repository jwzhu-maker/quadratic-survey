<?php
require_once __DIR__ . '/app/lib/load_survey_link.php';
if ($error_message !== '' || !$is_public) {
  header('Location: survey.php?view=' . $view);
  exit;
}
$form = $_SESSION['survey_form'][$survey_uuid] ?? [];
unset($_SESSION['survey_form'][$survey_uuid]);
public_header('Your details');
?>
<section class="card welcome paper narrow">
  <?= cover((int)($survey_row['cover_id'] ?? $survey_id)) ?>
  <form class="card-body" method="post" action="survey_start.php?view=<?= e($view) ?>" id="survey-form">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <h1>Your details</h1>
    <p class="hint">Enter your name and email to take <?= plain_title($survey_title) ?>.</p>
    <?php if (isset($form['error'])): ?><p class="text-danger" role="alert"><?= e($form['error']) ?></p><?php endif ?>
    <label for="user_name">Full name</label>
    <input class="form-control" name="user_name" id="user_name" autocomplete="name" maxlength="200" placeholder="Your name" value="<?= e($form['name'] ?? '') ?>" required>
    <label for="user_email">Email address</label>
    <input type="email" class="form-control" name="user_email" id="user_email" autocomplete="email" maxlength="200" placeholder="you@<?= e(PUBLIC_SURVEY_EMAIL_DOMAIN ?: 'example.com') ?>" value="<?= e($form['email'] ?? '') ?>" required aria-describedby="email-hint">
    <p class="hint" id="email-hint"><?= PUBLIC_SURVEY_EMAIL_DOMAIN ? 'Use your @' . e(PUBLIC_SURVEY_EMAIL_DOMAIN) . ' email. ' : '' ?>We use your email to check for duplicate responses. <?= $survey_row['verify_email'] ? 'You’ll need a code sent to this address.' : 'This poll does not verify email ownership.' ?></p>
    <button class="btn btn-primary">Continue <?= icon('arrow-right') ?></button>
  </form>
</section>
<?php public_footer();
