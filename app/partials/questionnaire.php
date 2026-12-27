<?php
require_once __DIR__ . '/../lib/ui.php';
// All three survey surfaces use the same section order, options and voting controls.
function sections_for(mysqli $db, int $survey): array {
    $sections = [];
    foreach ($db->query("SELECT * FROM section WHERE survey_id=$survey ORDER BY section_order,id") as $section) {
        $sections[$section['id']] = $section + ['questions'=>[]];
    }
    foreach ($db->query("SELECT * FROM questions WHERE survey_id=$survey ORDER BY ABS(order_by),id") as $question) {
        $key = $question['section_id'];
        if (!isset($sections[$key])) {
            $sections[$key] = ['id'=>0,'section_title'=>'Section 1','questions'=>[]];
        }
        $sections[$key]['questions'][] = $question;
    }
    return array_values($sections);
}
function draw_question(array $q, int $number, bool $edit=false): void {
    $id = (int)$q['id'];
    $type = $q['type'];
    $required = !empty($q['is_required']);
    $labels = ['radio_opt'=>'Single choice','likert_opt'=>'Likert scale','check_opt'=>'Multiple choice',
               'textfield_s'=>'Long text','quadratic_voting'=>'Quadratic voting'];
    $options = (array)json_decode($q['frm_option']??'');
?>
<div class="prompt" data-question="<?= $id ?>"<?= $required?' data-required="1"':'' ?>>
  <div class="actions">
    <span class="question-label"><?= $edit?icon('grip-vertical'):'' ?> Q<?= $number ?> · <?= $labels[$type] ?><?= $required?' <span class="required">Required</span>':'' ?></span>
    <?php if ($edit): ?>
      <div class="actions">
        <button type="button" class="quiet move-up" data-move="up" aria-label="Move question up" title="Move up"><?= icon('chevron-right') ?></button>
        <button type="button" class="quiet move-down" data-move="down" aria-label="Move question down" title="Move down"><?= icon('chevron-right') ?></button>
        <button type="button" class="quiet" data-tool="edit" aria-label="Edit question" title="Edit"><?= icon('pencil') ?></button>
        <button type="button" class="quiet" data-tool="copy" aria-label="Copy question" title="Copy to section"><?= icon('copy') ?></button>
        <button type="button" class="quiet" data-tool="delete" aria-label="Delete question" title="Delete"><?= icon('trash-2') ?></button>
      </div>
    <?php endif ?>
  </div>
  <div class="question-text" id="question-<?= $id ?>"><?= survey_text($q['question']) ?></div>
  <div role="group" aria-labelledby="question-<?= $id ?>">
    <?php if ($type==='textfield_s'): ?>
      <textarea class="form-control" aria-labelledby="question-<?= $id ?>" name="answer[<?= $id ?>]" rows="4" maxlength="5000" placeholder="Write your answer…"></textarea>
    <?php elseif ($type==='quadratic_voting'): $budget=(int)($q['total_credits']??100); ?>
      <div class="voting" data-budget="<?= $budget ?>">
        <p class="hint">Use + to support or − to oppose. Two votes cost 4 credits, three cost 9. Reverse a vote to recover credits.</p>
        <div class="balance"><strong aria-live="polite"><?= $budget ?> of <?= $budget ?> credits left</strong><progress aria-label="Credits remaining" value="<?= $budget ?>" max="<?= $budget ?>"></progress></div>
        <?php foreach ($options as $label): ?>
          <div class="vote">
            <div><?= survey_text($label) ?><small>0 credits</small></div>
            <button type="button" aria-label="Oppose <?= plain_title($label) ?>" data-step="-1"><?= icon('minus') ?></button>
            <output aria-label="Votes for <?= plain_title($label) ?>">0</output>
            <button type="button" aria-label="Support <?= plain_title($label) ?>" data-step="1"><?= icon('plus') ?></button>
            <input type="hidden" name="answer[<?= $id ?>][]" value="0">
            <input type="hidden" name="answer[<?= $id ?>][]" value="0">
          </div>
        <?php endforeach ?>
      </div>
    <?php else: $multi = $type==='check_opt'; ?>
      <?php foreach ($options as $key=>$label): ?>
        <label class="choice">
          <input type="<?= $multi?'checkbox':'radio' ?>" name="answer[<?= $id ?>]<?= $multi?'[]':'' ?>" value="<?= e($key) ?>">
          <span><?= survey_text($label) ?></span>
        </label>
      <?php endforeach ?>
    <?php endif ?>
  </div>
</div>
<?php }

function questionnaire(mysqli $db, array $survey, string $mode, string $view='', string $attempt=''): void {
    $id=(int)$survey['id'];
    $sections=sections_for($db,$id);
    $total=array_sum(array_map(fn($s)=>count($s['questions']),$sections));
    $index=0;
    // Names the browser's copy of unsent answers. It differs per respondent, so nobody is shown another person's.
    $respondent = $mode==='public' ? ($_SESSION['survey_views'][$view] ?? '') . ($_SESSION['attempts'][$attempt]['id'] ?? '') : ($_SESSION['login_id'] ?? '');
    $draft = $mode==='preview' ? '' : substr(hash('sha256', "$id $mode $respondent"), 0, 32);
?>
<div class="paper">
  <?php if($mode==='preview'): ?>
    <div class="actions preview-bar">Preview only · Answers won’t be saved
      <a class="btn btn-secondary" href="index.php?page=survey_builder&amp;id=<?= $id ?>">Back to builder</a>
    </div>
  <?php endif ?>
  <div class="card welcome">
    <?= cover((int)($survey['cover_id']??$id)) ?>
    <div class="card-body">
      <?php if ($mode === 'public'): ?><h1><?= plain_title($survey['title']) ?></h1>
      <?php else: ?><h2><?= plain_title($survey['title']) ?></h2><?php endif ?>
      <div class="hint"><?= survey_text($survey['description']) ?></div>
      <?= participation_notice($survey) ?>
      <div class="actions progress-label"><span aria-live="polite" id="answered">0 of <?= $total ?> answered</span><progress aria-label="Questions answered" max="<?= max(1,$total) ?>" value="0"></progress></div>
    </div>
  </div>
  <form id="manage-survey" method="post" action="javascript_required.php" data-mode="<?= $mode ?>" data-draft="<?= $draft ?>">
    <?php if ($draft): ?><p class="notice mb-3" id="draft-restored" role="status" hidden><?= icon('clock-3') ?> We kept the answers you had not submitted yet.</p><?php endif ?>
    <?php if ($mode==='public'): ?>
      <input type="hidden" name="view" value="<?= e($view) ?>">
      <input type="hidden" name="attempt" value="<?= e($attempt) ?>">
    <?php elseif ($mode==='member'): ?>
      <input type="hidden" name="survey_id" value="<?= $id ?>">
    <?php endif ?>
    <?php foreach ($sections as $section): if(!$section['questions']) continue; ?>
      <section class="sheet card">
        <?php if ($mode === 'public'): ?><h2><?= survey_text($section['section_title']) ?></h2>
        <?php else: ?><h3><?= survey_text($section['section_title']) ?></h3><?php endif ?>
        <?php foreach($section['questions'] as $q) draw_question($q,++$index); ?>
      </section>
    <?php endforeach ?>
    <?php if(!$total): ?>
      <div class="empty">This survey has no questions yet.</div>
    <?php elseif($mode!=='preview'): ?>
      <div class="review-line">
        <span id="review-progress"></span>
        <button type="button" id="review-answers">Review unanswered</button>
      </div>
      <div class="text-danger mb-2" id="submission-error" role="alert"></div>
      <div class="actions submit-actions">
        <a class="btn btn-secondary" id="cancel-response" href="<?= $mode==='public'?'survey_cancel.php?view='.e($view):'index.php?page=my_surveys' ?>">Cancel</a>
        <button class="btn btn-primary" type="submit">Submit response <?= icon('send') ?></button>
      </div>
    <?php endif ?>
  </form>
</div>
<script src="assets/studio/answers.js"></script>
<?php }
