<?php
/** The caller's address. IPv6 callers usually control a whole /64, so it counts as one address. */
function client_network(): string
{
  $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
  $packed = @inet_pton($ip);
  $mapped_ipv4 = str_repeat("\0", 10) . "\xff\xff";
  if ($packed !== false && strlen($packed) === 16 && !str_starts_with($packed, $mapped_ipv4)) {
    return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8));
  }
  return $ip;
}

/**
 * Record an attempt and report whether this address has made too many in the last 15 minutes, either
 * for one account ($limit) or in total ($total_limit). The attempt is recorded before the password is
 * checked, so parallel guesses count too. Refused attempts are not kept, so waiting always helps.
 */
function too_many_attempts(mysqli $db, string $action, string $identifier, int $limit, int $total_limit): bool
{
  if (!schema_has('auth_attempts.id')) {
    return true; // never disable throttling on an outdated database
  }
  $ip = client_network();
  $db->query('DELETE FROM auth_attempts WHERE date_created < now() - INTERVAL 1 DAY');
  $stmt = $db->prepare('INSERT INTO auth_attempts (action, identifier, ip, date_created) VALUES (?, ?, ?, now())');
  $stmt->bind_param('sss', $action, $identifier, $ip);
  $stmt->execute();
  $id = $db->insert_id;

  $stmt = $db->prepare('SELECT COALESCE(SUM(identifier = ?), 0), COUNT(*) FROM auth_attempts
                        WHERE action = ? AND ip = ? AND date_created > now() - INTERVAL 15 MINUTE');
  $stmt->bind_param('sss', $identifier, $action, $ip);
  $stmt->execute();
  [$same, $total] = $stmt->get_result()->fetch_row();
  if ($same <= $limit && $total <= $total_limit) {
    return false;
  }
  $db->query('DELETE FROM auth_attempts WHERE id = ' . (int)$id);
  return true;
}

/** Forget the failed attempts for one account after a success. */
function clear_attempts(mysqli $db, string $action, string $identifier): void
{
  if (!schema_has('auth_attempts.id')) {
    return;
  }
  $ip = client_network();
  $stmt = $db->prepare('DELETE FROM auth_attempts WHERE action = ? AND identifier = ? AND ip = ?');
  $stmt->bind_param('sss', $action, $identifier, $ip);
  $stmt->execute();
}
