<?php
const USER_ROLES = [1=>'Administrator',2=>'Staff',3=>'Subscriber'];

function icon(string $name): string {
  return '<svg class="ico" aria-hidden="true"><use href="assets/studio/icons.svg#'.e($name).'"></use></svg>';
}
function brand(): string {
  return '<span class="wordmark"><img width="34" height="34" src="assets/studio/q.svg" alt="">Quadratic</span>';
}

// A complete HTML tag, such as <b> or </p>. "<18" and "I <3 this" are ordinary text;
// strip_tags() would delete everything after the "<".
const HTML_TAG = '</?[a-z][^<>]*>';

function strip_markup(?string $text): string {
  $text = preg_replace('~<!--.*?-->|' . HTML_TAG . '~is', '', (string)$text) ?? '';
  return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}
function plain_title(string $title): string {
  return e(strip_markup($title));
}
function cover(int $id): string {
  return '<div aria-hidden="true" class="cover art-'.($id % 6).'"></div>';
}
function participation_notice(array $survey): string {
  $audience = ['invite'=>'Invitation only', 'members'=>'Members only', 'public'=>'Public survey'][$survey['audience']];
  $verification = $survey['verify_email'] ? 'Email verification required' : 'Email unverified';
  $privacy = $survey['private_results'] ? 'Only totals are reported. Individual responses are stored.' :
      'The survey owner can download your identity and answers. Free text may identify you.';
  return '<p class="hint">' . e("$audience · $verification. $privacy") . '</p>';
}

function stage(string $status): string {
  return '<span class="stage '.e($status).'">'.e($status).'</span>';
}


/**
 * Preserve the simple formatting used in legacy surveys. Rebuild a small set
 * of elements without copying attributes or embedding raw survey markup.
 */
function survey_text(?string $value): string {
  $value = (string)$value;
  if (!preg_match('~' . HTML_TAG . '~i', $value) || !class_exists(DOMDocument::class)) {
    return nl2br(plain_title($value));
  }
  // Keep a "<" that does not start a tag from swallowing the text after it.
  $value = preg_replace('~<(?!' . substr(HTML_TAG, 1) . '|!--)~i', '&lt;', $value);

  $html = new DOMDocument();
  $html->loadHTML('<meta charset="UTF-8"><body>' . $value . '</body>',
    LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
  return formatted_children($html->getElementsByTagName('body')->item(0));
}

function formatted_children(?DOMNode $parent): string {
  $out = '';
  foreach ($parent?->childNodes ?? [] as $node) {
    if ($node instanceof DOMText) {
      $out .= e($node->nodeValue);
      continue;
    }
    if (!($node instanceof DOMElement)) continue;
    $name = strtolower($node->tagName);
    if (in_array($name, ['script','style','iframe','object','template'], true)) continue;
    if ($name === 'br') {
      $out .= '<br>';
      continue;
    }
    $text = formatted_children($node);
    if (in_array($name, ['p','strong','em','b','i','u','s','sup','sub','ul','ol','li'], true)) {
      $out .= "<$name>$text</$name>";
    } else {
      $out .= $text;
    }
  }
  return $out;
}

/** Active is the stored workflow state; the opening date controls availability. */
function survey_state(array $survey): string {
  if (!in_array($survey['status'], ['Active', 'Suspended'], true)) return $survey['status'];
  $now = date('Y-m-d H:i:s');
  if ($now > $survey['end_date']) return 'Ended';
  if ($survey['status'] === 'Active' && $now < $survey['start_date']) return 'Scheduled';
  return $survey['status'];
}

function status_button(array $survey, int $questions, bool $inBuilder = false): void {
  $active = $survey['status'] === 'Active';
  $label = $active ? 'Suspend survey' : ($survey['status'] === 'Ended' ? 'Reopen survey' : 'Activate survey');
  $scheduled = strtotime($survey['start_date']) > time();
  $message = $scheduled
    ? 'Responses open on ' . date('M j, Y · g:i A T', strtotime($survey['start_date'])) . '.'
    : 'Respondents can answer immediately.';
?>
  <button type="button" id="change-state" class="btn <?= $inBuilder ? 'btn-primary' : 'btn-secondary' ?>"
    data-id="<?= (int)$survey['id'] ?>" data-action="<?= $active ? 'suspend_survey' : 'activate_survey' ?>"
    data-questions="<?= $questions ?>" data-ends="<?= strtotime($survey['end_date']) ?>"
    data-message="<?= e($active ? 'People will be unable to submit responses until you activate this survey again.' : $message . ($survey['status'] === 'Draft' ? ' Activating locks the questions.' : '')) ?>">
    <?= $label ?>
  </button>
<?php }
