<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../partials/questionnaire.php';
$id = int_param('id');
$survey = $conn->query("SELECT * FROM survey_set WHERE id=$id")->fetch_assoc();
if (!$survey) {
    echo '<div class="empty">Survey not found.</div>';
    return;
}
$edit = $survey['status']==='Draft' || is_dev_mode();
$sections = sections_for($conn,$id);
$count = array_sum(array_map(fn($section) => count($section['questions']), $sections));
$state = survey_state($survey);
$index=0;
?>
<div class="builder" data-survey="<?= $id ?>">
  <div class="actions build-title">
    <h2><?= plain_title($survey['title']) ?></h2>
    <?= stage($state) ?>
    <a class="btn btn-secondary" href="index.php?page=survey_settings&amp;id=<?= $id ?>"><?= icon('settings') ?> Settings</a>
    <a class="btn btn-secondary" href="index.php?page=survey_preview&amp;id=<?= $id ?>"><?= icon('eye') ?> Preview</a>
    <?php $reopen = $survey['status']==='Ended' && $survey['end_date'] > date('Y-m-d H:i:s'); ?>
    <?php if ((in_array($state, ['Draft','Suspended'], true) || $reopen) && $count): ?>
      <?php status_button($survey, $count, true); ?>
    <?php elseif (in_array($state, ['Active','Scheduled'], true)): ?>
      <?php if ($survey['audience']!=='members'): ?>
      <button type="button" class="btn btn-secondary" data-modal="modal.php?name=invite&amp;id=<?= $id ?>" data-title="Invite by email"><?= icon('mail') ?> Invite</button>
      <?php endif ?>
      <?php if ($survey['audience']==='public'): ?>
      <button class="btn btn-primary" data-action="generate_public_survey_link" data-id="<?= $id ?>"><?= icon('link') ?> Share link</button>
      <?php endif ?>
    <?php elseif (in_array($state, ['Ended','Archived'], true)): ?>
      <a class="btn btn-primary" href="index.php?page=survey_results&amp;id=<?= $id ?>"><?= icon('chart-no-axes-column') ?> View report</a>
    <?php endif ?>
  </div>
  <div class="split">
    <div class="outline card">
      <h3>Sections</h3>
      <?php foreach ($sections as $n=>$section): ?>
        <a href="#section-<?= $section['id'] ?>"><span><?= $n+1 ?></span><?= plain_title($section['section_title']) ?><small><?= count($section['questions']) ?></small></a>
      <?php endforeach ?>
      <?php if($edit): ?>
        <button class="btn btn-secondary" id="add-section"><?= icon('plus') ?> Add section</button>
      <?php else: ?>
        <?php if ($state === 'Scheduled'): ?>
          <p class="hint">Opens <?= date('M j, Y · g:i A T',strtotime($survey['start_date'])) ?></p>
        <?php endif ?>
        <p class="hint">Questions are locked. Duplicate this survey to edit a draft.</p>
        <button class="btn btn-secondary" data-action="clone_survey" data-id="<?= $id ?>"><?= icon('copy') ?> Duplicate</button>
      <?php endif ?>
    </div>
    <div>
      <?php if(!$sections): ?>
        <div class="empty">
          <?= icon('layers') ?><h3>Start with a question</h3>
          <?php if ($edit): ?>
            <p>We’ll create the first section for you.</p>
            <button class="btn btn-primary" data-tool="add"><?= icon('plus') ?> Add question</button>
          <?php endif ?>
        </div>
      <?php endif ?>
      <?php foreach ($sections as $section): $sectionId=(int)$section['id']; ?>
        <section class="sheet card" id="section-<?= $sectionId ?>" data-section="<?= $sectionId ?>">
          <div class="actions sheet-top">
            <h3 data-title="<?= e($section['section_title']) ?>"><?= survey_text($section['section_title']) ?></h3>
            <?php if($edit): ?>
              <button class="quiet" data-tool="rename" aria-label="Rename section" title="Rename section"><?= icon('pencil') ?></button>
              <button class="quiet" data-tool="remove" aria-label="Delete section" title="Delete section"><?= icon('trash-2') ?></button>
            <?php endif ?>
          </div>
          <div class="prompts">
            <?php foreach ($section['questions'] as $q) draw_question($q,++$index,$edit); ?>
          </div>
          <?php if ($edit): ?>
            <button class="btn add-question" data-tool="add"><?= icon('plus') ?> Add question</button>
          <?php endif ?>
        </section>
      <?php endforeach ?>
    </div>
  </div>
</div>
<script src="assets/studio/answers.js"></script>
