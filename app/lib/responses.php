<?php
/** A quadratic answer "[3],[0],[0],[2]" holds support and opposition votes for each option in turn. */
function answer_list(string $answer): array
{
  return $answer === '' ? array() : explode(',', str_replace(array('[', ']'), '', $answer));
}

/** @return array<int, array{support:int, oppose:int}> one entry per option, in option order */
function vote_pairs(string $answer, int $options): array
{
  $votes = answer_list($answer);
  $pairs = array();
  for ($i = 0; $i < $options; $i++) {
    $pairs[] = array('support' => (int)($votes[2 * $i] ?? 0), 'oppose' => (int)($votes[2 * $i + 1] ?? 0));
  }
  return $pairs;
}

/**
 * Stream one complete response at a time, keeping stable IDs only for explicit owner exports.
 * Callers must finish reading before issuing another query on this connection.
 */
function survey_responses(mysqli $db, int $survey_id, bool $identified): Generator
{
  // Do not fetch personal fields or text answers for de-identified exports.
  $columns = $identified ? "s.submitted_at, p.date_created AS started,
            COALESCE(p.user_name, CONCAT(u.firstname, ' ', u.lastname), '') AS name,
            COALESCE(p.user_email, u.email, '') AS email" : "NULL AS submitted_at, NULL AS started, NULL AS name, NULL AS email";
  $join = $identified ? "LEFT JOIN public_survey_users p ON p.id=s.public_survey_user_id AND p.survey_id=s.survey_id
       LEFT JOIN users u ON u.id=s.user_id" :
       "JOIN questions q ON q.id=a.question_id AND q.survey_id=s.survey_id AND q.type!='textfield_s'";
  $order = $identified ? 's.id' : "SHA2(CONCAT(s.id,'" . bin2hex(random_bytes(16)) . "'),256),s.id";
  $result = $db->query(
    "SELECT s.id, a.question_id, a.answer, $columns
       FROM survey_submissions s
       JOIN answers a ON a.submission_id=s.id AND a.survey_id=s.survey_id
       $join
      WHERE s.survey_id=$survey_id ORDER BY $order,a.id", MYSQLI_USE_RESULT);
  if (!$result) {
    throw new RuntimeException('Could not read survey responses.');
  }
  $response = null;
  $number = 0;
  $lastId = null;
  foreach ($result as $row) {
    if (!$response || $lastId !== $row['id']) {
      $lastId = $row['id'];
      if ($response) yield $response;
      $response = [
        'id' => $identified ? $row['id'] : ++$number, 'name' => $row['name'], 'email' => $row['email'],
        'started' => (string)$row['started'], 'completed' => $row['submitted_at'], 'answers' => [],
      ];
    }
    $response['answers'][(int)$row['question_id']] = $row['answer'];
  }
  if ($response) yield $response;
}

const COMMENTS_PER_PAGE = 50;

function survey_summary(mysqli $db, int $id, array $sections, int $commentQuestion, int $page, bool $showComments): array
{
  $types = $summary = [];
  foreach ($sections as $section) {
    foreach ($section['questions'] as $q) {
      $qid = (int)$q['id'];
      $options = (array)json_decode($q['frm_option'] ?? '');
      $types[$qid] = $q['type'];
      $summary[$qid] = match ($q['type']) {
        'textfield_s' => ['comments' => [], 'total' => 0],
        'quadratic_voting' => array_fill(0, count($options), ['support' => 0, 'oppose' => 0]),
        default => array_fill_keys(array_keys($options), 0),
      };
    }
  }
  $rows = $db->query("SELECT question_id,answer FROM answers WHERE survey_id=$id ORDER BY id DESC", MYSQLI_USE_RESULT);
  foreach ($rows as $row) {
    $qid = (int)$row['question_id'];
    if (!isset($types[$qid])) continue;
    $answer = $row['answer'];
    $type = $types[$qid];
    if ($type === 'textfield_s') {
      if (trim($answer) === '') continue;
      $offset = $qid === $commentQuestion ? ($page-1)*COMMENTS_PER_PAGE : 0;
      $index = $summary[$qid]['total']++;
      if ($showComments && $index >= $offset && $index < $offset + COMMENTS_PER_PAGE) {
        $summary[$qid]['comments'][] = $answer;
      }
    } elseif ($type === 'quadratic_voting') {
      foreach (vote_pairs($answer, count($summary[$qid])) as $i => $votes) {
        $summary[$qid][$i]['support'] += $votes['support'];
        $summary[$qid][$i]['oppose'] += $votes['oppose'];
      }
    } else {
      foreach ($type === 'check_opt' ? answer_list($answer) : [$answer] as $key) {
        if (isset($summary[$qid][$key])) $summary[$qid][$key]++;
      }
    }
  }
  return $summary;
}
