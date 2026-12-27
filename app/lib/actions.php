<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/survey_rules.php';
require_once __DIR__ . '/throttle.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/verification.php';

/**
 * Back-end actions dispatched by ajax.php. Every method reads its own input, validates it and
 * uses prepared statements. Authorisation is enforced by ajax.php before a method is called.
 */
class Action
{
  private mysqli $db;
  private ?int $editedSurvey = null;

  private const QUESTION_TYPES = array('radio_opt', 'check_opt', 'likert_opt', 'textfield_s', 'quadratic_voting');
  private const MAX_TEXT_ANSWER = 5000;
  private const MAX_ANSWER_BYTES = 4000000;

  public function __construct()
  {
    global $conn;
    require_once __DIR__ . '/database.php';
    $this->db = $conn;
  }

  // ---------------------------------------------------------------- helpers

  /** Commit only a successful operation. A failed statement must abort the whole change. */
  private function transaction(callable $work, int $duplicateCode = 0): mixed
  {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
      // An initial lookup (e.g. question -> survey) must not pin an old snapshot while waiting for a lock.
      $this->db->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
      $this->db->begin_transaction();
      $result = $work();
      if ($result && !(is_int($result) && $result < 0)) {
        $this->db->commit();
      } else {
        $this->db->rollback();
      }
      return $result;
    } catch (Throwable $e) {
      $this->db->rollback();
      if ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) {
        return $duplicateCode;
      }
      error_log('Transaction failed: ' . get_class($e) . ' ' . $e->getCode());
      return 0;
    } finally {
      mysqli_report(MYSQLI_REPORT_OFF);
    }
  }

  /** These actions lock their parent survey before checking status, through the last write. */
  public function dispatch(string $action): mixed
  {
    // Account edits and outbound email have their own transaction boundaries.
    if (AJAX_ACTIONS[$action] !== 'admin' || in_array($action, ['save_user','send_invitations'], true)) {
      return $this->$action();
    }
    return $this->transaction(function () use ($action) {
      $result = $this->$action();
      if (!$result || (is_int($result) && $result < 0)) return $result;
      $id = $this->post_int('id');
      $survey = match ($action) {
        'delete_user', 'save_page_img' => null,
        'save_survey', 'clone_survey' => $result,
        default => $this->editedSurvey ?? $id,
      };
      $subject = match ($action) {
        'delete_user' => $id,
        'revoke_invitation' => $this->post_int('user_id'),
        default => null,
      };
      audit_event($this->db, $action, $survey, $subject);
      return $result;
    });
  }

  /** Run a prepared statement and return the mysqli_stmt (or false). */
  private function run(string $sql, string $types = '', array $params = array()): mysqli_stmt|false
  {
    $stmt = $this->db->prepare($sql);
    if (!$stmt) {
      error_log('SQL prepare failed: ' . $this->db->error . ' -- ' . $sql);
      return false;
    }
    if ($types !== '') {
      $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
      error_log('SQL execute failed: ' . $stmt->error . ' -- ' . $sql);
      return false;
    }
    return $stmt;
  }

  private function fetch_one(string $sql, string $types = '', array $params = array()): ?array
  {
    $stmt = $this->run($sql, $types, $params);
    if (!$stmt) {
      return null;
    }
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    return $row ?: null;
  }

  private function fetch_all(string $sql, string $types = '', array $params = array()): array
  {
    $stmt = $this->run($sql, $types, $params);
    if (!$stmt) {
      return array();
    }
    $result = $stmt->get_result();
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : array();
  }

  private function post_int(string $key): int
  {
    return int_param($key, $_POST);
  }

  private function post_str(string $key, int $max_length = 0): string
  {
    $value = $_POST[$key] ?? '';
    if (is_array($value)) {
      return '';
    }
    $value = trim((string)$value);
    return $max_length > 0 ? mb_substr($value, 0, $max_length) : $value;
  }

  private function post_array(string $key): array
  {
    $value = $_POST[$key] ?? array();
    return is_array($value) ? $value : array();
  }

  private function normalise_datetime(string $value): ?string
  {
    $ts = strtotime($value);
    return $ts === false ? null : date('Y-m-d H:i:s', $ts);
  }

  // ---------------------------------------------------------------- authentication

  /** @return int 1 = ok, 3 = invalid credentials, 4 = too many attempts */
  public function login(): int
  {
    $email = $this->post_str('email', 200);
    $password = (string)($_POST['password'] ?? '');
    if ($email === '' || $password === '' || is_array($_POST['password'] ?? null)) {
      return 3;
    }

    if (too_many_attempts($this->db, 'login', $email, 5, 50)) {
      error_log('Too many login attempts for ' . $email . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? '?'));
      return 4;
    }

    $user = $this->fetch_one(
      "SELECT *, concat(lastname,', ',firstname,' ',middlename) AS name FROM users WHERE email = ? LIMIT 1",
      's', array($email)
    );
    if (!$user) {
      password_hash($password, PASSWORD_DEFAULT); // take as long as for a real account
    }
    if (!$user || !$this->verify_password($password, $user['password'], (int)$user['id'])) {
      error_log('Failed login attempt for ' . $email . ' from ' . ($_SERVER['REMOTE_ADDR'] ?? '?'));
      return 3;
    }

    clear_attempts($this->db, 'login', $email);
    session_regenerate_id(true);
    $_SESSION = array();
    foreach ($user as $key => $value) {
      if ($key !== 'password') {
        $_SESSION['login_' . $key] = $value;
      }
    }
    $_SESSION['login_key'] = password_fingerprint($user['password'], $user['email']);
    csrf_token();
    return 1;
  }

  /**
   * Verify a password. Legacy unsalted MD5 hashes are accepted once and transparently upgraded
   * to password_hash() so existing accounts keep working.
   */
  private function verify_password(string $password, string &$stored, int $user_id): bool
  {
    $legacy = preg_match('/^[a-f0-9]{32}$/i', $stored);
    if ($legacy ? !hash_equals(strtolower($stored), md5($password)) : !password_verify($password, $stored)) {
      return false;
    }
    if ($legacy || password_needs_rehash($stored, PASSWORD_DEFAULT)) {
      $hash = password_hash($password, PASSWORD_DEFAULT);
      $changed = $this->run('UPDATE users SET password = ? WHERE id = ? AND BINARY password = ?',
        'sis', [$hash, $user_id, $stored]);
      if (!$changed || $changed->affected_rows !== 1) return false;
      $stored = $hash;
    }
    return true;
  }

  public function logout(): int
  {
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
      $params = session_get_cookie_params();
      setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: login.php');
    return 1;
  }

  // ---------------------------------------------------------------- users

  /**
   * Validate and collect user profile fields from POST.
   * @return array|int field map, or 2 (duplicate email) / 0 (invalid input)
   */
  private function collect_user_fields(int $id, bool $allow_type, bool $require_contact): array|int
  {
    $fields = array(
      'firstname' => $this->post_str('firstname', 200),
      'middlename' => $this->post_str('middlename', 200),
      'lastname' => $this->post_str('lastname', 200),
      'email' => $this->post_str('email', 200),
    );
    if ($require_contact || isset($_POST['contact'])) {
      $fields['contact'] = $this->post_str('contact', 100);
    }
    if ($require_contact || isset($_POST['address'])) {
      $fields['address'] = $this->post_str('address', 2000);
    }
    if ($fields['firstname'] === '' || $fields['lastname'] === '' || !filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
      return 0;
    }
    if ($allow_type) {
      $type = $this->post_int('type');
      $fields['type'] = in_array($type, array(USER_TYPE_ADMIN, USER_TYPE_STAFF, USER_TYPE_SUBSCRIBER), true) ? $type : USER_TYPE_SUBSCRIBER;
    }

    $password = (string)($_POST['password'] ?? '');
    if ($password !== '') {
      if (mb_strlen($password) < 8) {
        return 0;
      }
      if (isset($_POST['cpass']) && $_POST['cpass'] !== $password) {
        return 0;
      }
      $fields['password'] = password_hash($password, PASSWORD_DEFAULT);
    } elseif ($id === 0) {
      return 0; // a new account must have a password
    }

    return $fields;
  }

  private function write_user(int $id, array $fields): bool
  {
    $columns = array_keys($fields);
    $types = '';
    foreach ($fields as $value) {
      $types .= is_int($value) ? 'i' : 's';
    }
    $values = array_values($fields);
    if ($id === 0) {
      $sql = 'INSERT INTO users (' . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0, count($columns), '?')) . ')';
      return (bool)$this->run($sql, $types, $values);
    }
    $sql = 'UPDATE users SET ' . implode(', ', array_map(fn($c) => "$c = ?", $columns)) . ' WHERE id = ?';
    return (bool)$this->run($sql, $types . 'i', array_merge($values, array($id)));
  }

  public function save_user(): int
  {
    $id = $this->post_int('id');
    return $this->save_account($id, true);
  }

  public function update_user(): int
  {
    return $this->save_account((int)$_SESSION['login_id'], false);
  }

  /** Both profile screens must apply exactly the same checks for changes to one's own credentials. */
  private function save_account(int $id, bool $admin): int
  {
    $self = $id === (int)$_SESSION['login_id'];
    $fields = $this->collect_user_fields($id, $admin, $admin);
    if (!is_array($fields)) return $fields;
    if ($self && $admin && $fields['type'] !== USER_TYPE_ADMIN) return 0;

    $saved = $this->transaction(function () use ($id, $self, $fields) {
      if (!$id) {
        if (!$this->write_user(0, $fields)) return false;
        audit_event($this->db, 'create_user', null, $this->db->insert_id);
        return true;
      }
      $current = $this->fetch_one('SELECT email, password, type FROM users WHERE id = ? FOR UPDATE', 'i', [$id]);
      if (!$current) return false;
      if ($self && !hash_equals(password_fingerprint($current['password'], $current['email']), $_SESSION['login_key'])) {
        return false; // a reset or address change won the lock while this request was waiting
      }
      $moved = $fields['email'] !== $current['email'];
      $changed = $moved || isset($fields['password']);
      if ($self && $changed) {
        $password = $_POST['current_password'] ?? '';
        if (too_many_attempts($this->db, 'confirm', (string)$id, 5, 50)) return 4;
        if (!is_string($password) || !password_verify($password, $current['password'])) {
          return 3; // commit the failed attempt only
        }
        clear_attempts($this->db, 'confirm', (string)$id);
      }
      if (!$this->write_user($id, $fields)) return false;
      if ($changed) $this->discard_password_resets($id);
      if ($moved) {
        $this->run("UPDATE survey_link SET link_status='inactive' WHERE user_id=? AND link_status='active'", 'i', [$id]);
      }
      if ((int)$_SESSION['login_type'] === USER_TYPE_ADMIN) {
        $event = isset($fields['type']) && (int)$current['type'] !== $fields['type'] ? 'change_role' : 'edit_user';
        audit_event($this->db, $event, null, $id);
      }
      return $self ? password_fingerprint($fields['password'] ?? $current['password'], $fields['email']) : true;
    }, 2);
    if (is_int($saved)) return $saved;
    if (!$saved) return 0;
    if ($self) $_SESSION['login_key'] = $saved;
    return 1;
  }

  // ---------------------------------------------------------------- password reset

  /** Needed whenever the password or the address changes: a link sent to the old mailbox must stop working. */
  private function discard_password_resets(int $user_id): void
  {
    if (schema_has('password_resets.id')) {
      $this->run('DELETE FROM password_resets WHERE user_id = ?', 'i', array($user_id));
    }
  }

  /**
   * Email a single-use reset link. The answer is the same, and arrives before the message is sent,
   * whether or not the address has an account.
   * @return int 1 = accepted, 4 = too many attempts, 0 = unavailable or invalid
   */
  public function request_password_reset(): int
  {
    $email = $this->post_str('email', 200);
    if (!password_reset_available() || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      return 0;
    }
    if (too_many_attempts($this->db, 'reset', $email, 3, 20)) {
      return 4;
    }
    session_write_close();
    respond_early('1');

    $token = bin2hex(random_bytes(32));
    $this->run('DELETE FROM password_resets WHERE expires_at < now() LIMIT 100');
    $user = $this->transaction(function () use ($email, $token) {
      $user = $this->fetch_one('SELECT id, firstname, email FROM users WHERE email = ? FOR UPDATE', 's', [$email]);
      if (!$user) return null;
      $this->discard_password_resets((int)$user['id']);
      $this->run('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, now() + INTERVAL 1 HOUR)',
        'is', [$user['id'], hash('sha256', $token)]);
      return $user;
    });
    if ($user) {
      $url = APP_BASE_URL . '/reset_password.php?token=' . $token;
      (new Mailer())->send($user['email'], 'Reset your Quadratic password', [
        'Hello ' . e($user['firstname']) . ',',
        'Use this link within one hour to choose a new password:',
        '<a href="' . e($url) . '">' . e($url) . '</a>',
        'If you did not ask for this, you can ignore this email. Your password has not changed.',
      ]);
    }
    exit;
  }

  /** @return int 1 = password changed, 3 = link invalid or expired, 0 = invalid password */
  public function reset_password(): int
  {
    $password = $_POST['password'] ?? '';
    if (!is_string($password) || mb_strlen($password) < 8 || $password !== ($_POST['cpass'] ?? null)) {
      return 0;
    }
    if (!schema_has('password_resets.id')) {
      return 3;
    }
    $hash = hash('sha256', $this->post_str('token', 100));
    $reset = $this->transaction(function () use ($hash, $password) {
      $candidate = $this->fetch_one('SELECT user_id FROM password_resets WHERE token_hash=?', 's', [$hash]);
      if (!$candidate) return null;
      // Same lock order as issuance and email changes. Recheck the token after acquiring the user.
      $id = (int)$candidate['user_id'];
      $user = $this->fetch_one('SELECT email FROM users WHERE id=? FOR UPDATE', 'i', [$id]);
      if (!$user || !$this->fetch_one('SELECT id FROM password_resets WHERE user_id=? AND token_hash=? AND expires_at>now() FOR UPDATE',
        'is', [$id, $hash])) return null;
      $this->run('UPDATE users SET password=? WHERE id=?', 'si', [password_hash($password, PASSWORD_DEFAULT), $id]);
      $this->discard_password_resets($id);
      return $user;
    });
    if (!$reset) return 3;
    clear_attempts($this->db, 'login', $reset['email']);
    return 1;
  }

  // ---------------------------------------------------------------- administration

  public function delete_user(): int
  {
    $id = $this->post_int('id');
    if ($id === 0 || $id === (int)$_SESSION['login_id']) {
      return 0; // cannot delete yourself
    }
    // Invitations are bearer links, so they must stop working together with the account.
    if (!$this->fetch_one('SELECT id FROM users WHERE id=? FOR UPDATE', 'i', [$id])) return 0;
    $ok = $this->run("UPDATE survey_link SET link_status = 'inactive' WHERE user_id = ? AND link_status = 'active'", 'i', array($id))
      && $this->run('DELETE FROM users WHERE id = ?', 'i', array($id))
      && (!schema_has('password_resets.id') || $this->run('DELETE FROM password_resets WHERE user_id = ?', 'i', array($id)));
    return $ok ? 1 : 0;
  }

  public function save_page_img(): string|false
  {
    if (empty($_FILES['img']['tmp_name']) || !is_uploaded_file($_FILES['img']['tmp_name'])) {
      return false;
    }
    if ($_FILES['img']['size'] > 5 * 1024 * 1024) {
      return false;
    }
    $allowed = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp');
    $info = @getimagesize($_FILES['img']['tmp_name']);
    $mime = $info['mime'] ?? '';
    if (!isset($allowed[$mime])) {
      return false;
    }
    $dir = APP_ROOT . '/assets/uploads';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
      return false;
    }
    $fname = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($_FILES['img']['tmp_name'], $dir . '/' . $fname)) {
      return false;
    }
    return json_encode(array('link' => $this->base_url() . '/assets/uploads/' . $fname));
  }

  // ---------------------------------------------------------------- surveys

  /** @return int new/updated survey id, or 0 */
  public function save_survey(): int
  {
    $id = $this->post_int('id');
    $title = $this->post_str('title', 200);
    $description = $this->post_str('description', 65000);
    $start = $this->normalise_datetime($this->post_str('start_date'));
    $end = $this->normalise_datetime($this->post_str('end_date'));
    if ($title === '' || !$start || !$end || $start >= $end) {
      return 0;
    }

    $existing = $id ? $this->fetch_one('SELECT * FROM survey_set WHERE id=? FOR UPDATE', 'i', [$id]) : null;
    if ($id && (!$existing || $existing['status'] === 'Archived')) return 0;
    $audience = $_POST['audience'] ?? $existing['audience'] ?? 'members';
    if (!in_array($audience, ['members','invite','public'], true)) return 0;
    $flags = [];
    foreach (['verify_email','private_results','one_response'] as $key) {
      $value = $_POST[$key] ?? $existing[$key] ?? ($key === 'private_results' ? 1 : 0);
      if (!in_array($value, [0,1,'0','1'], true)) return 0;
      $flags[$key] = (int)$value;
    }
    $verify = $flags['verify_email'];
    $private = $flags['private_results'];
    $once = $verify || $audience === 'invite' ? 1 : $flags['one_response'];
    $cover = isset($_POST['cover_id']) ? filter_var($_POST['cover_id'], FILTER_VALIDATE_INT,
      ['options' => ['min_range' => 0, 'max_range' => 5]]) : ($existing['cover_id'] ?? null);
    if ($cover === false) return 0;
    $params = [$title, $description, $start, $end, $audience, $verify, $private, $once, $cover];
    if (!$id) {
      $this->run('INSERT INTO survey_set (title,description,start_date,end_date,audience,verify_email,
        private_results,one_response,cover_id,user_id) VALUES (?,?,?,?,?,?,?,?,?,?)',
        'sssssiiiii', [...$params, (int)$_SESSION['login_id']]);
      return $this->db->insert_id;
    }
    // Preserve verification and disclosure promises made before launch.
    if ($existing['status'] !== 'Draft' &&
        ($verify !== (int)$existing['verify_email'] || $private !== (int)$existing['private_results'])) return 0;
    if ($private !== (int)$existing['private_results']) {
      audit_event($this->db, $private ? 'enable_private_results' : 'disable_private_results', $id);
    }
    if ($verify !== (int)$existing['verify_email']) {
      audit_event($this->db, $verify ? 'require_email_verification' : 'disable_email_verification', $id);
    }
    if ($audience !== $existing['audience']) {
      $this->run("UPDATE survey_link SET link_status='inactive' WHERE survey_id=? AND link_status='active'",
        'i', [$id]);
      audit_event($this->db, 'audience_' . $audience, $id);
    }
    $this->run('UPDATE survey_set SET title=?,description=?,start_date=?,end_date=?,audience=?,
      verify_email=?,private_results=?,one_response=?,cover_id=? WHERE id=?', 'sssssiiiii', [...$params, $id]);
    return $id;
  }

  /** Delete a draft survey together with its sections, questions, answers and links. */
  public function delete_survey(): int
  {
    $id = $this->post_int('id');
    $survey = $this->fetch_one('SELECT status FROM survey_set WHERE id = ? FOR UPDATE', 'i', array($id));
    if (!$survey || $survey['status'] !== 'Draft') {
      return 0;
    }
    $ok = $this->run('DELETE FROM answers WHERE survey_id = ?', 'i', array($id))
      && $this->run('DELETE FROM survey_submissions WHERE survey_id = ?', 'i', [$id])
      && $this->run('DELETE FROM questions WHERE survey_id = ?', 'i', array($id))
      && $this->run('DELETE FROM section WHERE survey_id = ?', 'i', array($id))
      && $this->run('DELETE FROM survey_link WHERE survey_id = ?', 'i', array($id))
      && $this->run('DELETE FROM public_survey_users WHERE survey_id = ?', 'i', array($id))
      && $this->run('DELETE FROM survey_set WHERE id = ?', 'i', array($id));
    return $ok ? 1 : 0;
  }

  public function archive_survey(): int
  {
    $id = $this->post_int('id');
    $stmt = $this->run("UPDATE survey_set SET status = 'Archived' WHERE id = ? AND status = 'Ended'", 'i', array($id));
    return ($stmt && $stmt->affected_rows > 0) ? 1 : 0;
  }

  /** Open a draft, resume a suspended survey, or reopen an ended one after its closing time was extended. */
  public function activate_survey(): int
  {
    $id = $this->post_int('id');
    $survey = $this->fetch_one('SELECT audience,verify_email FROM survey_set WHERE id=? FOR UPDATE', 'i', [$id]);
    if (!$survey) return 0;
    if (($survey['verify_email'] || $survey['audience'] === 'invite') && !mail_configured()) return -2;
    $questions = $this->fetch_all('SELECT type,frm_option FROM questions WHERE survey_id=?', 'i', [$id]);
    if (!$questions) return 0;
    // The browser posts one JSON field. Reserve room for JSON escaping and UTF-8.
    $bytes = 0;
    foreach ($questions as $q) {
      $bytes += 32 + ($q['type'] === 'textfield_s' ? 6 * self::MAX_TEXT_ANSWER : strlen($q['frm_option']));
    }
    if ($bytes > self::MAX_ANSWER_BYTES) return -1;
    $stmt = $this->run("UPDATE survey_set SET status = 'Active' WHERE id = ? AND status IN ('Draft', 'Suspended', 'Ended') AND end_date > NOW()", 'i', array($id));
    return ($stmt && $stmt->affected_rows > 0) ? 1 : 0;
  }

  public function suspend_survey(): int
  {
    $id = $this->post_int('id');
    $stmt = $this->run("UPDATE survey_set SET status = 'Suspended' WHERE id = ? AND status = 'Active'", 'i', array($id));
    return ($stmt && $stmt->affected_rows > 0) ? 1 : 0;
  }

  /** Surveys whose questions may still be changed. */
  private function survey_is_editable(int $survey_id): bool
  {
    $this->editedSurvey = $survey_id;
    $survey = $this->fetch_one('SELECT status FROM survey_set WHERE id = ? FOR UPDATE', 'i', array($survey_id));
    if (!$survey) {
      return false;
    }
    return $survey['status'] === 'Draft' || is_dev_mode();
  }

  public function clone_survey(): int
  {
    $id = $this->post_int('id');
    $survey = $this->fetch_one('SELECT * FROM survey_set WHERE id = ?', 'i', array($id));
    if (!$survey) {
      return 0;
    }

    $now = date('Y-m-d H:i');
    $end = date('Y-m-d H:i', strtotime('+100 days'));
    $title = mb_substr($survey['title'] . ' (Clone)', 0, 200);
    if (!$this->run(
      "INSERT INTO survey_set (title, description, user_id, start_date, end_date, status) VALUES (?, ?, ?, ?, ?, 'Draft')",
      'ssiss', array($title, $survey['description'], (int)$_SESSION['login_id'], $now, $end)
    )) {
      throw new RuntimeException('survey insert failed');
    }
    $new_survey_id = $this->db->insert_id;

    if (array_key_exists('cover_id', $survey) && !$this->run(
      'UPDATE survey_set SET cover_id = ? WHERE id = ?', 'ii', [$survey['cover_id'] ?? ($id % 6), $new_survey_id]
    )) {
      throw new RuntimeException('survey cover copy failed');
    }
    $this->run('UPDATE survey_set SET one_response=?,audience=?,verify_email=?,private_results=? WHERE id=?',
      'isiii', [$survey['one_response'], $survey['audience'], $survey['verify_email'], $survey['private_results'], $new_survey_id]);

    // Clone every section (including empty ones) and keep an old -> new id map.
    $section_map = array();
    foreach ($this->fetch_all('SELECT * FROM section WHERE survey_id = ? ORDER BY section_order, id', 'i', array($id)) as $section) {
      if (!$this->run(
        'INSERT INTO section (survey_id, section_title, section_description, section_order) VALUES (?, ?, ?, ?)',
        'issi', array($new_survey_id, $section['section_title'], $section['section_description'], (int)$section['section_order'])
      )) {
        throw new RuntimeException('section insert failed');
      }
      $section_map[(int)$section['id']] = $this->db->insert_id;
    }

    foreach ($this->fetch_all('SELECT * FROM questions WHERE survey_id = ?', 'i', array($id)) as $question) {
      $old_section = (int)$question['section_id'];
      if (!isset($section_map[$old_section])) {
        if (!$this->run("INSERT INTO section (survey_id, section_title, section_order) VALUES (?, 'Section 1', 0)", 'i', array($new_survey_id))) {
          throw new RuntimeException('section insert failed');
        }
        $section_map[$old_section] = $this->db->insert_id;
      }
      if (!$this->insert_question(array(
        'survey_id' => $new_survey_id, 'section_id' => $section_map[$old_section], 'order_by' => (int)$question['order_by'],
        'question' => $question['question'], 'type' => $question['type'], 'frm_option' => $question['frm_option'],
        'total_credits' => (int)($question['total_credits'] ?? 100), 'is_required' => (int)($question['is_required'] ?? 0),
      ))) {
        throw new RuntimeException('question insert failed');
      }
    }
    return $new_survey_id;
  }

  // ---------------------------------------------------------------- sections

  public function update_section_title(): int
  {
    $section_id = $this->post_int('section_id');
    $title = $this->post_str('section_title', 200);
    $section = $this->fetch_one('SELECT survey_id FROM section WHERE id = ?', 'i', array($section_id));
    if (!$section || $title === '' || !$this->survey_is_editable((int)$section['survey_id'])) {
      return 0;
    }
    return $this->run('UPDATE section SET section_title = ? WHERE id = ?', 'si', array($title, $section_id)) ? 1 : 0;
  }

  public function get_new_section_id(): int
  {
    $survey_id = $this->post_int('survey_id');
    if (!$this->survey_is_editable($survey_id)) {
      return 0;
    }
    $max = $this->fetch_one('SELECT COALESCE(max(section_order), 0) AS max_order FROM section WHERE survey_id = ?', 'i', array($survey_id));
    $order = (int)($max['max_order'] ?? 0) + 1;
    $ok = $this->run("INSERT INTO section (survey_id, section_title, section_order) VALUES (?, 'New Section', ?)", 'ii', array($survey_id, $order));
    return $ok ? $this->db->insert_id : 0;
  }

  public function delete_section(): int
  {
    $section_id = $this->post_int('section_id');
    $section = $this->fetch_one('SELECT survey_id FROM section WHERE id = ?', 'i', array($section_id));
    if (!$section || !$this->survey_is_editable((int)$section['survey_id'])) {
      return 0;
    }
    $ok = $this->run('DELETE FROM answers WHERE question_id IN (SELECT id FROM questions WHERE section_id = ?)', 'i', array($section_id))
      && $this->run('DELETE FROM questions WHERE section_id = ?', 'i', array($section_id))
      && $this->run('DELETE FROM section WHERE id = ?', 'i', array($section_id));
    return $ok ? 1 : 0;
  }

  // ---------------------------------------------------------------- questions

  private function insert_question(array $fields): bool
  {
    if (!schema_has('questions.is_required')) {
      unset($fields['is_required']);
    }
    $types = implode('', array_map(fn($value) => is_int($value) ? 'i' : 's', $fields));
    return (bool)$this->run(
      'INSERT INTO questions (' . implode(', ', array_keys($fields)) . ') VALUES (' . implode(', ', array_fill(0, count($fields), '?')) . ')',
      $types, array_values($fields)
    );
  }

  public function save_question(): int
  {
    $id = $this->post_int('id');
    $survey_id = $this->post_int('sid');
    $section_id = $this->post_int('section_id');
    $question = $this->post_str('question', 65000);
    $type = $this->post_str('type', 50);

    if ($id > 0) {
      $existing = $this->fetch_one('SELECT survey_id, section_id FROM questions WHERE id = ?', 'i', array($id));
      if (!$existing) {
        return 0;
      }
      $survey_id = (int)$existing['survey_id'];
      $section_id = $section_id ?: (int)$existing['section_id'];
    }
    if ($survey_id === 0 || $question === '' || !in_array($type, self::QUESTION_TYPES, true) || !$this->survey_is_editable($survey_id)) {
      return 0;
    }

    // Legacy surveys may have no section yet: create one and move existing questions into it.
    $sections = $this->fetch_all('SELECT id FROM section WHERE survey_id = ? ORDER BY section_order, id', 'i', array($survey_id));
    if (!$sections) {
      $this->run("INSERT INTO section (survey_id, section_title) VALUES (?, 'Section 1')", 'i', array($survey_id));
      $section_id = $this->db->insert_id;
      $this->run('UPDATE questions SET section_id = ? WHERE survey_id = ?', 'ii', array($section_id, $survey_id));
    } elseif (!in_array($section_id, array_map('intval', array_column($sections, 'id')), true)) {
      $section_id = (int)$sections[0]['id'];
    }

    $frm_option = '';
    $total_credits = 100;
    if (in_array($type, array('radio_opt', 'check_opt', 'likert_opt'), true)) {
      $frm_option = $this->encode_options($this->post_array('label'));
    } elseif ($type === 'quadratic_voting') {
      $total_credits = max(1, min(10000, $this->post_int('total_credits') ?: 100));
      $frm_option = $this->encode_options($this->post_array('options'));
    }
    if ($type !== 'textfield_s' && $frm_option === '') {
      return 0; // option-based questions need at least one option
    }

    $required = $this->post_int('is_required') ? 1 : 0;
    if ($id === 0) {
      $ok = $this->insert_question(array(
        'survey_id' => $survey_id, 'section_id' => $section_id, 'order_by' => $this->next_order($section_id),
        'question' => $question, 'type' => $type, 'frm_option' => $frm_option,
        'total_credits' => $total_credits, 'is_required' => $required,
      ));
    } else {
      $ok = $this->run(
        'UPDATE questions SET question = ?, type = ?, section_id = ?, frm_option = ?, total_credits = ? WHERE id = ?',
        'ssisii', array($question, $type, $section_id, $frm_option, $total_credits, $id)
      );
      if ($ok && isset($_POST['is_required']) && schema_has('questions.is_required')) {
        $ok = $this->run('UPDATE questions SET is_required = ? WHERE id = ?', 'ii', array($required, $id));
      }
    }
    return $ok ? 1 : 0;
  }

  /** Give each option a fresh random key and JSON-encode the map ('' when there are no options). */
  private function encode_options(array $options): string
  {
    $opt = $this->prepare_new_key($options);
    return $opt ? json_encode($opt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
  }

  public function prepare_new_key(array $options): array
  {
    $opt = array();
    $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    foreach ($options as $value) {
      if (is_array($value)) {
        continue;
      }
      $value = trim((string)$value);
      if ($value === '') {
        continue;
      }
      do {
        $key = '';
        for ($i = 0; $i < 5; $i++) {
          $key .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
      } while (isset($opt[$key]));
      $opt[$key] = $value;
    }
    return $opt;
  }

  public function delete_question(): int
  {
    $id = $this->post_int('id');
    $question = $this->fetch_one('SELECT survey_id FROM questions WHERE id = ?', 'i', array($id));
    if (!$question || !$this->survey_is_editable((int)$question['survey_id'])) {
      return 0;
    }
    $ok = $this->run('DELETE FROM answers WHERE question_id = ?', 'i', array($id))
      && $this->run('DELETE FROM questions WHERE id = ?', 'i', array($id));
    return $ok ? 1 : 0;
  }

  private function next_order(int $section_id): int
  {
    $row = $this->fetch_one('SELECT MAX(ABS(order_by)) AS last_pos FROM questions WHERE section_id = ?', 'i', [$section_id]);
    return (int)($row['last_pos'] ?? 0) + 1;
  }

  public function action_update_qsort(): int
  {
    $ids = array_values($this->post_array('qid'));
    if (!$ids) return 0;
    $first = $this->fetch_one('SELECT survey_id FROM questions WHERE id = ?', 'i', [int_param('0', $ids)]);
    if (!$first || !$this->survey_is_editable((int)$first['survey_id'])) return 0;

    // Accept only a permutation of this survey's questions. This also rejects
    // stale order changes if another editor added or removed a question.
    $expected = $this->fetch_all('SELECT id FROM questions WHERE survey_id = ?', 'i', [(int)$first['survey_id']]);
    $pending = array_column($expected, 'id', 'id');
    if (count($pending) !== count($ids)) return 0;
    foreach ($ids as $i => $id) {
      $qid = int_param((string)$i, $ids);
      if (!isset($pending[$qid])) return 0;
      unset($pending[$qid]);
    }
    foreach ($ids as $i => $qid) {
      if (!$this->run('UPDATE questions SET order_by = ? WHERE id = ?', 'ii', [$i + 1, $qid])) {
        return 0;
      }
    }
    return 1;
  }

  public function copy_question(): int
  {
    $question_id = $this->post_int('question_id');
    $section_id = $this->post_int('section_id');
    $question = $this->fetch_one('SELECT * FROM questions WHERE id = ?', 'i', array($question_id));
    $section = $this->fetch_one('SELECT survey_id FROM section WHERE id = ?', 'i', array($section_id));
    if (!$question || !$section) {
      return 0;
    }
    $this->editedSurvey = $survey_id = (int)$section['survey_id']; // derive from the section, never trust the client
    $target = $this->fetch_one('SELECT status FROM survey_set WHERE id = ? FOR UPDATE', 'i', array($survey_id));
    if (!$target || $target['status'] !== 'Draft') {
      return 0;
    }

    $frm_option = '';
    if ($question['type'] !== 'textfield_s') {
      $frm_option = $this->encode_options((array)json_decode((string)$question['frm_option'], true));
    }
    $ok = $this->insert_question(array(
      'survey_id' => $survey_id, 'section_id' => $section_id, 'order_by' => $this->next_order($section_id),
      'question' => $question['question'], 'type' => $question['type'], 'frm_option' => $frm_option,
      'total_credits' => (int)($question['total_credits'] ?? 100), 'is_required' => (int)($question['is_required'] ?? 0),
    ));
    return $ok ? $this->db->insert_id : 0;
  }

  // ---------------------------------------------------------------- respondents

  /** 1 saved, 2 required answer missing, 3 already responded, 0 invalid or unavailable. */
  public function save_answer(): int
  {
    $payload = $_POST['answers_json'] ?? null;
    if (!is_string($payload) || strlen($payload) > self::MAX_ANSWER_BYTES) return 0;
    $answers = json_decode($payload, true, 4);
    if (!is_array($answers) || !$answers) return 0;

    $attempt = $this->post_str('attempt');
    $registration = $_SESSION['attempts'][$attempt] ?? null;
    $uuid = $_SESSION['survey_views'][$this->post_str('view')] ?? $this->post_str('surveyuuid');
    $link = null;
    if ($uuid !== '') {
      if (!valid_uuid($uuid)) return 0;
      $link = $this->fetch_one('SELECT * FROM survey_link WHERE survey_uuid=?', 's', [$uuid]);
      if (!$link) return 0;
      $uuid = $link['survey_uuid'];
      $survey_id = (int)$link['survey_id'];
      $user_id = (int)$link['user_id'];
      if (!$user_id && (!$registration || $registration['uuid'] !== $uuid)) return 0;
      if ($user_id && $attempt !== '') return 0;
    } else {
      if ($attempt !== '' || isset($_POST['view']) || !is_logged_in()) return 0;
      $survey_id = $this->post_int('survey_id');
      $user_id = (int)$_SESSION['login_id'];
    }

    $public_id = (int)($registration['id'] ?? 0);
    $receipt = bin2hex(random_bytes(16));
    $result = $this->transaction(function () use ($survey_id, $user_id, $link, $registration, $public_id, $answers, $attempt) {
      // Shared survey lock permits different people to answer concurrently but blocks edits,
      // suspension and public link rotation. Lock the account before its invitation.
      $survey = $this->fetch_one('SELECT * FROM survey_set WHERE id=? FOR SHARE', 'i', [$survey_id]);
      if (!$survey || survey_unavailable($survey)) return 0;
      if ($user_id) {
        $user = $this->fetch_one('SELECT id,email,password FROM users WHERE id=? FOR UPDATE', 'i', [$user_id]);
        if (!$user || (!$link && !hash_equals(password_fingerprint($user['password'], $user['email']), $_SESSION['login_key']))) return 0;
        if (already_responded($this->db, $survey, $user_id)) return 3;
      }
      $current = null;
      if ($link) {
        $current = $this->fetch_one('SELECT * FROM survey_link WHERE id=? AND survey_id=? AND user_id=? FOR SHARE',
          'iii', [$link['id'], $survey_id, $user_id]);
        if (!$current || !link_in_audience($survey, $current) || link_unavailable($current)) return 0;
      } elseif ($survey['audience'] === 'invite') {
        $current = member_invitation($this->db, $survey_id, $user_id, true);
        if (!$current) return 0;
      }
      $key = null;
      if ($survey['verify_email']) {
        if ($public_id) {
          $person = $this->fetch_one('SELECT user_email FROM public_survey_users WHERE id=? AND survey_id=? FOR UPDATE',
            'ii', [$public_id, $survey_id]);
          if (!$person) return 0;
          $email = $person['user_email'];
          $channel = 'attempt:' . $attempt;
        } else {
          $email = $user['email'];
          $channel = $link ? 'link:' . $link['id'] : 'member:' . $user_id . ':' . ($current['id'] ?? 0);
        }
        if (!survey_verified(verification_scope($survey_id, $email, $channel))) return 4;
        $key = verified_key($survey_id, $email);
        if (verified_response_exists($this->db, $survey_id, $email)) return 3;
      }

      $questions = $this->fetch_all('SELECT * FROM questions WHERE survey_id=?', 'i', [$survey_id]);
      if (count($questions) !== count($answers)) return 0;
      $rows = [];
      foreach ($questions as $q) {
        $qid = (int)$q['id'];
        // A skipped question must still appear with an explicit null.
        if (!array_key_exists($qid, $answers)) return 0;
        $value = $this->validate_answer($q, $answers[$qid]);
        if ($value === null) return 0;
        if ($q['is_required'] && !preg_match($q['type'] === 'quadratic_voting' ? '/[1-9]/' : '/\S/u', $value)) return 2;
        $rows[$qid] = $value;
      }
      if (survey_unavailable($survey) || ($current && link_unavailable($current))) return 0;
      if ($current && $user_id) {
        $claim = $this->run("UPDATE survey_link SET link_status='completed',date_completed=now() WHERE id=?", 'i', [$current['id']]);
      } elseif ($public_id) {
        $sql = 'UPDATE public_survey_users SET date_completed=now(),user_name=? WHERE id=? AND survey_id=?';
        $claim = $this->run($sql . (is_dev_mode() ? '' : ' AND date_completed IS NULL'),
          'sii', [$registration['name'], $public_id, $survey_id]);
      }
      if ($current && (!is_dev_mode() || $key !== null || $survey['audience'] === 'invite') && $claim->affected_rows !== 1) return 0;

      $this->run('INSERT INTO survey_submissions (survey_id,user_id,public_survey_user_id,verified_key) VALUES (?,?,?,?)',
        'iiis', [$survey_id, $user_id, $public_id, $key]);
      $submission = $this->db->insert_id;
      foreach ($rows as $qid => $value) {
        $this->run('INSERT INTO answers (submission_id,survey_id,question_id,user_id,public_survey_user_id,answer)
                    VALUES (?,?,?,?,?,?)', 'iiiiis', [$submission, $survey_id, $qid, $user_id, $public_id, $value]);
      }
      return $survey;
    }, 3);
    if (!is_array($result)) return (int)$result;
    if ($link) {
      unset($_SESSION['attempts'][$attempt]);
      $_SESSION['last_receipt'][$uuid] = $receipt;
      $_SESSION['survey_receipts'][$receipt] = ['id' => $receipt, 'time' => time(), 'title' => $result['title']];
      header('X-Survey-Receipt: ' . $receipt);
    }
    return 1;
  }

  /** @return string|null the stored answer string, or null when the submitted value is invalid */
  private function validate_answer(array $question, mixed $value): ?string
  {
    $options = (array)json_decode((string)$question['frm_option'], true);
    switch ($question['type']) {
      case 'radio_opt':
      case 'likert_opt':
        if ($value === null || $value === '') {
          return '';
        }
        return (is_string($value) && array_key_exists($value, $options)) ? $value : null;

      case 'check_opt':
        if ($value === null) {
          return '';
        }
        if (!is_array($value)) {
          return null;
        }
        $keys = array();
        foreach ($value as $key) {
          if (!is_string($key) || !array_key_exists($key, $options)) {
            return null;
          }
          $keys[$key] = true;
        }
        return $keys ? '[' . implode('],[', array_keys($keys)) . ']' : '';

      case 'textfield_s':
        if ($value === null) {
          return '';
        }
        // Forms send line breaks as CRLF but browsers count them as one character in maxlength.
        if (!is_string($value)) return null;
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        return mb_strlen($value) <= self::MAX_TEXT_ANSWER ? $value : null;

      case 'quadratic_voting':
        if ($value === null) {
          return '';
        }
        if (!is_array($value) || array_values($value) !== $value || count($value) !== 2 * count($options)) {
          return null;
        }
        $votes = array();
        $credits = 0;
        foreach ($value as $vote) {
          if ((!is_int($vote) && !is_string($vote)) || filter_var($vote, FILTER_VALIDATE_INT, array('options' => array('min_range' => 0))) === false) {
            return null;
          }
          // One signed vote per option. Never count support and opposition together.
          if (count($votes) % 2 && end($votes) && (int)$vote) return null;
          $votes[] = (int)$vote;
          $credits += (int)$vote * (int)$vote;
        }
        if ($credits > (int)($question['total_credits'] ?? 100)) {
          return null;
        }
        return '[' . implode('],[', $votes) . ']';
    }
    return null;
  }

  // ---------------------------------------------------------------- survey links / email

  public function base_url(): string
  {
    if (APP_BASE_URL !== '') {
      return APP_BASE_URL;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['SERVER_NAME'] ?? 'localhost') . (in_array((int)($_SERVER['SERVER_PORT'] ?? 80), array(80, 443), true) ? '' : ':' . (int)$_SERVER['SERVER_PORT']);
  }

  /** RFC 4122 version 4 UUID from a CSPRNG (survey links are bearer tokens). */
  public function generate_uuid(): string
  {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
  }

  private function unique_uuid(): string
  {
    do {
      $uuid = $this->generate_uuid();
    } while ($this->fetch_one('SELECT id FROM survey_link WHERE survey_uuid = ?', 's', array($uuid)));
    return $uuid;
  }

  /** The survey's public link. Sharing again returns the same link. */
  public function generate_public_survey_link(): string|int
  {
    $id = $this->post_int('id');
    if (!$this->public_sharing_available($id)) {
      return 0;
    }
    $link = $this->fetch_one(
      "SELECT id, survey_uuid FROM survey_link WHERE survey_id = ? AND user_id = 0 AND link_status = 'active' AND is_expired = 0 AND expired_date >= now() ORDER BY id DESC LIMIT 1",
      'i', array($id)
    );
    if (!$link) {
      return $this->new_public_link($id);
    }
    $this->renew_link((int)$link['id']);
    return $link['survey_uuid'];
  }

  /** A link that is shared or sent again lasts until the survey's current closing time. */
  private function renew_link(int $id): void
  {
    $this->run('UPDATE survey_link l JOIN survey_set s ON s.id = l.survey_id SET l.expired_date = s.end_date WHERE l.id = ?', 'i', array($id));
  }

  /** Switch off every public link of the survey and return a new one. */
  public function replace_public_survey_link(): string|int
  {
    $id = $this->post_int('id');
    if (!$this->public_sharing_available($id)) {
      return 0;
    }
    $ok = $this->run("UPDATE survey_link SET link_status = 'inactive' WHERE survey_id = ? AND user_id = 0 AND link_status = 'active'", 'i', array($id));
    $uuid = $ok ? $this->new_public_link($id) : 0;
    return $uuid;
  }

  private function public_sharing_available(int $id): bool
  {
    return (bool)$this->fetch_one("SELECT id FROM survey_set WHERE id = ? AND audience='public' AND status = 'Active' AND end_date >= now() FOR UPDATE", 'i', array($id));
  }

  private function new_public_link(int $id): string|int
  {
    $uuid = $this->unique_uuid();
    $ok = $this->run(
      "INSERT INTO survey_link (survey_id, user_id, survey_uuid, is_expired, expired_date, is_retake_allowed, link_status)
       SELECT id, 0, ?, 0, end_date, 1, 'active' FROM survey_set WHERE id=?",
      'si', array($uuid, $id)
    );
    return $ok ? $uuid : 0;
  }

  /**
   * Email personal links to the chosen people. The invitation form calls this repeatedly with a few
   * people at a time, so a long list cannot run into the web server's time limit.
   * @return string|int JSON lists of user ids by outcome, or 0
   */
  public function send_invitations(): string|int
  {
    $survey = $this->fetch_one('SELECT * FROM survey_set WHERE id = ?', 'i', array($this->post_int('id')));
    $ids = array_values($this->post_array('users'));
    $ids = array_filter(array_map(fn($i) => int_param((string)$i, $ids), array_keys($ids)));
    if (!$survey || $survey['audience'] === 'members' || !in_array(survey_state($survey), array('Active', 'Scheduled'), true) || !$ids || count($ids) > 20 || !mail_configured()) {
      return 0;
    }
    session_write_close(); // do not block the administrator's other tabs while sending
    set_time_limit(300);

    $mailer = new Mailer();
    $outcome = array('sent' => array(), 'failed' => array(), 'skipped' => array());
    foreach (array_unique($ids) as $user_id) {
      $link = $this->personal_link($survey, $user_id);
      if (!$link) {
        $outcome['skipped'][] = $user_id;
        continue;
      }
      $sent = (count($outcome['failed']) < 2 || $outcome['sent'])
        && $this->email_invitation($mailer, $link['survey'], $link['user'], $link['survey_uuid']);
      $recorded = $this->transaction(function () use ($sent, $link, $user_id) {
        if ($sent) {
          $this->run("UPDATE survey_link SET date_sent=now() WHERE id=? AND link_status='active'", 'i', [$link['id']]);
        }
        audit_event($this->db, $sent ? 'send_invitation' : 'invitation_failed', $link['survey']['id'], $user_id);
        return true;
      });
      $outcome[$sent && $recorded ? 'sent' : 'failed'][] = $user_id;
    }
    header('Content-Type: application/json');
    return json_encode($outcome);
  }

  /** This person's usable link for the survey, created if needed; null when they have already responded. */
  private function personal_link(array $survey, int $user_id): ?array
  {
    $result = $this->transaction(function () use ($survey, $user_id) {
      $survey_id = (int)$survey['id'];
      $current = $this->fetch_one('SELECT * FROM survey_set WHERE id=? FOR SHARE', 'i', [$survey_id]);
      if (!$current || $current['audience'] === 'members' || !in_array(survey_state($current), ['Active','Scheduled'], true)) return null;
      $user = $this->fetch_one('SELECT id,firstname,email FROM users WHERE id=? AND type!=? FOR UPDATE',
        'ii', [$user_id, USER_TYPE_ADMIN]);
      if (!$user || $this->fetch_one('SELECT id FROM survey_submissions WHERE survey_id=? AND user_id=? LIMIT 1',
          'ii', [$survey_id, $user_id])) return null;
      if ($current['verify_email'] && verified_response_exists($this->db, $survey_id, $user['email'])) return null;
      $link = $this->fetch_one('SELECT * FROM survey_link WHERE survey_id=? AND user_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE',
        'ii', [$survey_id, $user_id]);
      if (($link['link_status'] ?? '') === 'completed') return null;
      if (!$link || link_unavailable($link) !== '') {
        $uuid = $this->unique_uuid();
        $this->run('INSERT INTO survey_link (survey_id,user_id,survey_uuid,expired_date) VALUES (?,?,?,?)',
          'iiss', [$survey_id, $user_id, $uuid, $current['end_date']]);
        $link = ['id' => $this->db->insert_id, 'survey_uuid' => $uuid];
      } else {
        $this->renew_link((int)$link['id']);
      }
      return $link + ['user' => $user, 'survey' => $current];
    });
    return $result ?: null;
  }

  public function revoke_invitation(): int
  {
    $survey = $this->post_int('id');
    $user = $this->post_int('user_id');
    if (!$survey || !$user || !$this->fetch_one('SELECT id FROM survey_set WHERE id=? FOR UPDATE','i',[$survey])) return 0;
    $stmt = $this->run("UPDATE survey_link SET link_status='inactive'
      WHERE survey_id=? AND user_id=? AND link_status='active'", 'ii', [$survey,$user]);
    return $stmt->affected_rows ? 1 : 0;
  }

  private function email_invitation(Mailer $mailer, array $survey, array $user, string $uuid): bool
  {
    $url = e($this->base_url() . '/survey.php?surveyuuid=' . rawurlencode($uuid));
    $dates = 'open until ' . date('M j, Y, g:i A T', strtotime($survey['end_date']));
    if (survey_state($survey) === 'Scheduled') {
      $dates = 'open from ' . date('M j, Y, g:i A T', strtotime($survey['start_date'])) . ' ' . substr($dates, 5);
    }
    $sent = $mailer->send($user['email'], 'Survey invitation: ' . strip_markup($survey['title']), array(
      'Hello ' . e($user['firstname']) . ',',
      'You are invited to take part in <strong>' . plain_title($survey['title']) . '</strong>. The survey is ' . e($dates) . '.',
      'Your personal link:',
      '<a href="' . $url . '">' . $url . '</a>',
      'Please do not forward this email. The link is only for you and can be used once.',
    ));
    error_log('Invitation to survey ' . (int)$survey['id'] . ' for user ' . (int)$user['id'] . ': ' . ($sent ? 'sent' : 'FAILED'));
    return $sent;
  }
}
