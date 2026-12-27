<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../lib/ui.php';
$questionId = int_param('question_id');
$question = $conn->query("SELECT question FROM questions WHERE id=$questionId")->fetch_assoc();
if (!$question) exit('Question not found.');
$sections = $conn->query("SELECT s.title, sec.id, sec.section_title
  FROM survey_set s JOIN section sec ON sec.survey_id=s.id
  WHERE s.status='Draft' ORDER BY s.id DESC, sec.section_order, sec.id");
?>
<form id="copy-question">
  <input type="hidden" name="question_id" value="<?= $questionId ?>">
  <h3><?= plain_title($question['question']) ?></h3>
  <p class="hint mb-3">Choose a section in a draft survey.</p>
  <label for="destination">Destination</label>
  <select class="custom-select" id="destination" name="section_id" required>
    <option value="">Select a section</option>
    <?php foreach ($sections as $section): ?>
      <option value="<?= (int)$section['id'] ?>"><?= plain_title($section['title']) ?> · <?= plain_title($section['section_title']) ?></option>
    <?php endforeach ?>
  </select>
</form>
