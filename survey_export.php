<?php
require_once __DIR__ . '/app/lib/security.php';
require_admin();
require_once __DIR__ . '/app/lib/audit.php';
require_once __DIR__ . '/app/lib/database.php';
require_once __DIR__ . '/app/lib/responses.php';
require_once __DIR__ . '/app/partials/questionnaire.php';

/*
 * CSV export in three layouts. Only explicit owner POST requests can include personal data.
 *   layout=totals      aggregate results, mandatory for private surveys
 *   (default)          one row per answer
 *   layout=responses   one row per response, with a column per question. Quadratic questions get a
 *                      column per option holding the net votes, ready for a spreadsheet or statistics tool.
 */
$survey_id = int_param('id');
$stmt = $conn->prepare('SELECT title,private_results,user_id FROM survey_set WHERE id = ?');
$stmt->bind_param('i', $survey_id);
$stmt->execute();
$survey = $stmt->get_result()->fetch_assoc();
if (!$survey) {
  http_response_code(404);
  exit('Survey not found.');
}

/** One line of text, with spreadsheet formula injection neutralised (=, +, -, @ at the start of a cell). */
function csv_safe(string $value): string
{
  $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
  return ($value !== '' && in_array($value[0], array('=', '+', '-', '@'), true)) ? "'" . $value : $value;
}

/** Turn a stored answer into readable text using the question's option labels. Respondents' own text is kept as typed. */
function readable_answer(array $question, string $answer): string
{
  $options = array_map(fn($label) => strip_markup((string)$label), (array)json_decode((string)$question['frm_option'], true));
  switch ($question['type']) {
    case 'radio_opt':
    case 'likert_opt':
      return $options[$answer] ?? $answer;
    case 'check_opt':
      return implode(' | ', array_map(fn($key) => $options[$key] ?? $key, answer_list($answer)));
    case 'quadratic_voting':
      if ($answer === '') {
        return '';
      }
      $labels = array_values($options);
      $parts = array();
      foreach (vote_pairs($answer, count($labels)) as $i => $votes) {
        $parts[] = $labels[$i] . ': +' . $votes['support'] . ' / -' . $votes['oppose'];
      }
      return implode(' | ', $parts);
  }
  return $answer;
}

$identified = ($_POST['identified'] ?? '') === '1';
$aggregate = (bool)$survey['private_results'] || ($_GET['layout'] ?? '') === 'totals';
if ($identified && ($aggregate || (int)$survey['user_id'] !== (int)$_SESSION['login_id']
    || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid())) {
  http_response_code(403);
  exit('Identifiable exports are unavailable.');
}
$by_response = ($_GET['layout'] ?? '') === 'responses';
$sections = sections_for($conn, $survey_id);
$questions = array_merge(...array_column($sections, 'questions'));
if (!$identified && !$aggregate) {
  $safeQuestions = array_values(array_filter($questions, fn($q) => $q['type'] !== 'textfield_s'));
  // Text-only surveys still have a useful, non-identifying export: comment counts.
  $aggregate = !$safeQuestions;
  if (!$aggregate) $questions = $safeQuestions;
}
$layout = $aggregate ? 'totals' : ($by_response ? 'responses' : 'answers');
audit_event($conn, 'export_' . ($identified ? 'identified_' : '') . $layout, $survey_id);
$responses = survey_responses($conn, $survey_id, $identified);

header('Cache-Control: private, no-store');
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="survey_' . $survey_id . ($identified ? '_identified_' : '_') . $layout . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows non-Latin text correctly
$write = fn(array $row) => fputcsv($out, $row, ',', '"', ''); // RFC 4180 quoting, without PHP's backslash escape

if ($aggregate) {
  $summary = survey_summary($conn, $survey_id, $sections, 0, 1, false);
  $write(['Question','Option','Count','In favour','Opposed','Net']);
  foreach ($questions as $q) {
    $label = csv_safe(strip_markup($q['question']));
    $totals = $summary[$q['id']];
    if ($q['type'] === 'textfield_s') {
      $write([$label,'Comments received',$totals['total'],'','','']);
      continue;
    }
    $options = (array)json_decode($q['frm_option']);
    $quadratic = $q['type'] === 'quadratic_voting';
    foreach ($quadratic ? array_values($options) : $options as $key => $option) {
      $prefix = [$label, csv_safe(strip_markup($option))];
      $n = $totals[$key];
      $write([...$prefix, ...($quadratic
        ? ['', $n['support'], $n['oppose'], $n['support'] - $n['oppose']]
        : [$n,'','',''])]);
    }
  }
} elseif ($by_response) {
  $header = $identified ? array('Response ID', 'Name', 'Email', 'Start Datetime', 'End Datetime') : ['Response number'];
  foreach ($questions as $i => $question) {
    $label = 'Q' . ($i + 1) . '. ' . strip_markup($question['question']);
    if ($question['type'] === 'quadratic_voting') {
      foreach ((array)json_decode((string)$question['frm_option'], true) as $option) {
        $header[] = csv_safe($label . ' [' . strip_markup((string)$option) . ']');
      }
    } else {
      $header[] = csv_safe($label);
    }
  }
  $write($header);
  foreach ($responses as $response) {
    $row = $identified ? array($response['id'], csv_safe($response['name']), csv_safe($response['email']), $response['started'], $response['completed']) : [$response['id']];
    foreach ($questions as $question) {
      $answer = $response['answers'][(int)$question['id']] ?? '';
      if ($question['type'] === 'quadratic_voting') {
        foreach (vote_pairs($answer, count((array)json_decode((string)$question['frm_option'], true))) as $votes) {
          $row[] = $answer === '' ? '' : $votes['support'] - $votes['oppose'];
        }
      } else {
        $row[] = csv_safe(readable_answer($question, $answer));
      }
    }
    $write($row);
  }
} else {
  $write($identified ? array('Response ID', 'Survey ID', 'Survey Title', 'Start Datetime', 'End Datetime', 'Name', 'Email', 'Question', 'Answer') : ['Response number','Question','Answer']);
  foreach ($responses as $response) {
    foreach ($questions as $question) {
      if (!isset($response['answers'][(int)$question['id']])) {
        continue;
      }
      $prefix = $identified ? [
        $response['id'],
        $survey_id,
        csv_safe(strip_markup($survey['title'])),
        $response['started'],
        $response['completed'],
        csv_safe($response['name']),
        csv_safe($response['email']),
      ] : [$response['id']];
      $write(array(
        ...$prefix,
        csv_safe(strip_markup($question['question'])),
        csv_safe(readable_answer($question, $response['answers'][(int)$question['id']])),
      ));
    }
  }
}
fclose($out);
