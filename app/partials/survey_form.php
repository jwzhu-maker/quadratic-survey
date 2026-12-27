<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
$status = $status ?? 'Draft';
$locked = $status === 'Archived';
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../lib/ui.php';
$hasCover = schema_has('survey_set.cover_id');
$selected = (int)($cover_id ?? (($id??0)%6));
?>
<form id="manage_survey">
  <input type="hidden" name="id" value="<?= (int)($id??0) ?>">
  <div class="split">
    <section class="card">
      <div class="card-header"><h2><?= icon('file-text') ?> Survey details</h2></div>
      <fieldset class="card-body" <?= $locked?'disabled':'' ?>>
        <label for="survey-name">Survey title</label>
        <input id="survey-name" class="form-control" name="title" required maxlength="200" placeholder="Give your survey a name" value="<?= e($stitle??'') ?>">
        <label for="intro">Welcome message</label>
        <textarea id="intro" class="form-control" name="description" rows="5" placeholder="What is this survey about? Tell people how their feedback will be used."><?= e($description??'') ?></textarea>
        <p class="hint">Respondents see this message before the first question.</p>
        <?php if ($hasCover): ?>
          <div class="picker">
            <label>Survey cover</label>
            <div role="radiogroup" aria-label="Survey cover">
              <?php foreach (['Iris','Rose','Sunrise','Ocean','Coral','Lagoon'] as $key=>$name): ?>
                <label title="<?= $name ?>">
                  <input type="radio" name="cover_id" value="<?= $key ?>" aria-label="<?= $name ?>" <?= $selected===$key?'checked':'' ?>>
                  <?= cover($key) ?>
                </label>
              <?php endforeach ?>
            </div>
          </div>
        <?php endif ?>
      </fieldset>
    </section>
    <section class="card">
      <div class="card-header actions"><h2><?= icon('calendar-days') ?> Schedule</h2><?= stage(isset($qry) ? survey_state($qry) : $status) ?></div>
      <fieldset class="card-body" <?= $locked?'disabled':'' ?>>
        <label for="opens">Opens</label>
        <input type="datetime-local" step="1" id="opens" class="form-control" name="start_date" required value="<?= e($start_date??date('Y-m-d\TH:i')) ?>">
        <label for="closes">Closes</label>
        <input type="datetime-local" step="1" id="closes" class="form-control" name="end_date" required value="<?= e($end_date??date('Y-m-d\TH:i',strtotime('+2 weeks'))) ?>">
        <p class="hint">Times are in <?= e(date_default_timezone_get()) ?>.<?php if (isset($id) && $status !== 'Draft' && ($audience ?? '') !== 'members'): ?>
          Links keep the closing time they were sent with. If you extend it, choose Share link or Invite again to extend them.<?php endif ?></p>
        <hr>
        <label for="audience">Who can respond?</label>
        <select id="audience" name="audience" class="custom-select" data-original="<?= e($audience ?? 'members') ?>">
          <?php foreach (['members'=>'Signed-in members','invite'=>'Invitees only','public'=>'Public link and members'] as $key=>$label): ?>
            <option value="<?= $key ?>" <?= ($audience ?? 'members')===$key?'selected':'' ?>><?= $label ?></option>
          <?php endforeach ?>
        </select>
        <p class="hint">Changing the audience retires all existing links. Send fresh invitations after saving.</p>
        <fieldset <?= $status!=='Draft'?'disabled':'' ?>>
          <input type="hidden" name="verify_email" value="0">
          <label class="check"><input id="verify-email" type="checkbox" name="verify_email" value="1" <?= !empty($verify_email)?'checked':'' ?>> Verify email with a one-time code</label>
          <p class="hint">Invitations and verification require email delivery. Without verification, anyone with a personal link can use it.</p>
          <input type="hidden" name="private_results" value="0">
          <label class="check"><input type="checkbox" name="private_results" value="1" <?= ($private_results??1)?'checked':'' ?>> Private results</label>
          <p class="hint">Only totals appear in reports and downloads. Free text is counted but hidden. Turn this off to allow the owner to read comments and download identities. Verification and privacy lock at activation.</p>
        </fieldset>
        <?php if (schema_has('survey_set.one_response')): ?>
          <input type="hidden" name="one_response" value="0">
          <label class="check"><input type="checkbox" name="one_response" value="1" aria-describedby="limit-hint" <?= ($one_response??1)?'checked':'' ?>> One response per person</label>
          <p class="hint" id="limit-hint">Required for invitation-only and verified surveys. Public links always accept one response per email address.</p>
        <?php endif ?>
        <?php if (isset($id) && in_array($status,['Draft','Active','Suspended','Ended'],true)): ?>
          <hr>
          <?php if ($status==='Ended'): ?><p class="hint">To collect more responses, save a later closing time and then reopen the survey.</p><?php endif ?>
          <?php status_button($qry, $question_number); ?>
          <p class="hint" id="state-hint" hidden>Save your changes before updating the status.</p>
        <?php elseif (!isset($id)): ?>
          <p class="hint">Your survey stays in draft until you activate it.</p>
        <?php endif ?>
      </fieldset>
    </section>
  </div>
  <div class="actions">
    <a class="btn btn-secondary" href="index.php?page=surveys">Back to surveys</a>
    <?php if (!$locked): ?><button class="btn btn-primary"><?= isset($id)?'Save changes':'Continue to builder' ?> <?= icon('arrow-right') ?></button><?php endif ?>
  </div>
</form>
