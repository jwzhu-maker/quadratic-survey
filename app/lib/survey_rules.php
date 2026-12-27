<?php
/** The same availability rules apply to emailed links, public links and signed-in responses. */
function survey_unavailable(array $survey): string
{
  $now = date('Y-m-d H:i:s');
  if (in_array($survey['status'], ['Ended', 'Archived'], true) || $now > $survey['end_date']) {
    return 'This survey has closed. Thank you for your interest.';
  }
  if ($survey['status'] === 'Suspended') {
    return 'This survey is paused. Please check back later.';
  }
  if ($survey['status'] !== 'Active') {
    return 'This survey is not open for responses. Please contact the survey organiser.';
  }
  if ($now < $survey['start_date']) {
    return 'This survey opens on ' . date('M j, Y · g:i A T', strtotime($survey['start_date'])) . '. Please come back then.';
  }
  return '';
}

function link_unavailable(array $link): string
{
  if ((int)$link['is_expired'] === 1 || $link['link_status'] === 'expired' || $link['expired_date'] < date('Y-m-d H:i:s')) {
    return 'This link has expired. Ask the survey organiser for a new link.';
  }
  if ($link['link_status'] === 'completed') {
    return is_dev_mode() ? '' : 'A response has already been submitted with this link.';
  }
  if ($link['link_status'] !== 'active') {
    return 'This link is inactive. Please contact the survey organiser.';
  }
  return '';
}

/** For surveys limited to one response per person: has this account answered, signed in or by invitation? */
function already_responded(mysqli $db, array $survey, int $user_id): bool
{
  if ($user_id === 0 || empty($survey['one_response']) || (is_dev_mode() && !$survey['verify_email'] && $survey['audience'] !== 'invite')) {
    return false;
  }
  $stmt = $db->prepare('SELECT 1 FROM answers WHERE survey_id = ? AND user_id = ? LIMIT 1');
  $stmt->bind_param('ii', $survey['id'], $user_id);
  $stmt->execute();
  return $stmt->get_result()->fetch_row() !== null;
}

/** A failed email delivery does not grant access to an invitation-only survey. */
function link_in_audience(array $survey, array $link): bool
{
  return match ($survey['audience']) {
    'public' => true,
    'invite' => (int)$link['user_id'] > 0 && $link['date_sent'] !== null,
    default => false,
  };
}

function member_invitation(mysqli $db, int $survey, int $user, bool $lock = false): ?array
{
  $stmt = $db->prepare("SELECT * FROM survey_link WHERE survey_id=? AND user_id=? AND date_sent IS NOT NULL
    AND link_status='active' AND is_expired=0 AND expired_date>=NOW() ORDER BY id DESC LIMIT 1" .
    ($lock ? ' FOR UPDATE' : ''));
  $stmt->bind_param('ii', $survey, $user);
  $stmt->execute();
  return $stmt->get_result()->fetch_assoc();
}
