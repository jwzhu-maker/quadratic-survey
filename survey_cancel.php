<?php
require_once __DIR__ . '/app/lib/load_survey_link.php';
if ($receipt) {
  header('Location: survey_confirmation.php?receipt=' . rawurlencode($receipt['id']));
  exit;
}
public_header('Survey cancelled');
?>
<section class="card paper narrow result">
  <div class="card-body">
    <?= icon('clock-3') ?>
    <h1>Survey cancelled</h1>
    <p class="hint">Your answers were not submitted. You can start again while the survey is open.</p>
    <a class="btn btn-primary" href="survey.php?view=<?= e($view) ?>">Start again <?= icon('arrow-right') ?></a>
  </div>
</section>
<?php public_footer();
