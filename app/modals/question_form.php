<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/database.php';
$id = int_param('id');
$q = $id ? $conn->query("SELECT * FROM questions WHERE id=$id")->fetch_assoc() : [];
if ($id && !$q) exit('Question not found.');
?>
<form id="manage-question" data-type="<?= e($q['type']??'radio_opt') ?>" data-options="<?= e(json_encode(array_values((array)json_decode($q['frm_option']??'{}')))) ?>">
  <input type="hidden" name="id" value="<?= $id ?>">
  <input type="hidden" name="sid" value="<?= int_param('sid') ?>">
  <input type="hidden" name="section_id" value="<?= int_param('section_id') ?>">
  <label for="prompt">Question</label>
  <textarea id="prompt" name="question" class="form-control" rows="3" placeholder="What would you like to ask?" required><?= e($q['question']??'') ?></textarea>
  <label for="type">Answer type</label>
  <select id="type" name="type" class="custom-select">
    <option value="radio_opt">Single choice</option>
    <option value="check_opt">Multiple choice</option>
    <option value="textfield_s">Long text</option>
    <option value="likert_opt">Likert scale</option>
    <option value="quadratic_voting">Quadratic voting</option>
  </select>
  <div id="credits">
    <label for="budget">Credit budget per person</label>
    <input class="form-control" type="number" min="1" max="10000" id="budget" name="total_credits" required value="<?= (int)($q['total_credits']??100) ?>">
    <p class="hint">Votes cost their square. Three votes on one option cost nine credits.</p>
  </div>
  <div id="choices">
    <label>Answer options</label>
    <div id="option-list"></div>
    <button id="add-option" class="btn btn-secondary btn-sm" type="button">+ Add option</button>
  </div>
  <?php if (schema_has('questions.is_required')): ?>
    <input type="hidden" name="is_required" value="0">
    <label class="check"><input type="checkbox" name="is_required" value="1" <?= !empty($q['is_required'])?'checked':'' ?>> Respondents must answer this question</label>
  <?php endif ?>
  <div role="alert" class="text-danger"></div>
</form>
<template id="option-template">
  <div class="option-editor">
    <input class="form-control" required>
    <button class="quiet" type="button" aria-label="Remove option">×</button>
  </div>
</template>
