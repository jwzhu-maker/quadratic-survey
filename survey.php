<?php
require_once __DIR__ . '/app/lib/load_survey_link.php';
public_header($survey_title);
?>
<section class="card welcome paper narrow">
  <?= cover((int)($survey_row['cover_id'] ?? $survey_id)) ?>
  <div class="card-body">
    <h1><?= plain_title($survey_title) ?></h1>
    <div class="hint"><?= survey_text($survey_row['description']) ?></div>
    <?= participation_notice($survey_row) ?>
    <?php if ($receipt && !is_dev_mode()): ?>
      <p class="notice"><?= icon('circle-check') ?> Your response has been submitted.</p>
      <a class="btn btn-secondary" href="survey_confirmation.php?receipt=<?= e($receipt['id']) ?>">View confirmation</a>
      <?php if ($is_public && !$error_message): ?>
        <a class="another" href="survey_public.php?view=<?= e($view) ?>">Start for a different respondent</a>
      <?php endif ?>
    <?php elseif ($error_message): ?>
      <p class="notice"><?= icon('clock-3') ?> <?= e($error_message) ?></p>
    <?php else: ?>
      <div class="meta">
        <span><?= icon('calendar-days') ?> Closes <?= date('M j, Y · g:i A T',strtotime($survey_row['end_date'])) ?></span>
      </div>
      <a class="btn btn-primary" href="survey_start.php?view=<?= e($view) ?>">Start survey <?= icon('arrow-right') ?></a>
    <?php endif ?>
  </div>
</section>
<?php public_footer();
