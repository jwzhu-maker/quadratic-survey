<?php
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/throttle.php';

// Derive both keys from server-side records. Different channels have different
// challenges but share the unique submission key for the same survey and address.
function verified_key(int $survey, string $email): string
{
    return hash('sha256', $survey . ':' . strtolower(trim($email)), true);
}

function verified_response_exists(mysqli $db, int $survey, string $email): bool
{
    $key = verified_key($survey, $email);
    $stmt = $db->prepare('SELECT 1 FROM survey_submissions WHERE survey_id=? AND verified_key=?');
    $stmt->bind_param('is', $survey, $key);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

function pending_code_valid(array $pending): bool
{
    return ($pending['expires'] ?? 0) > time() && ($pending['tries'] ?? 0) > 0;
}

function verification_scope(int $survey, string $email, string $channel): string
{
    return hash('sha256', verified_key($survey, $email) . $channel);
}

function survey_verified(string $scope): bool
{
    return ($_SESSION['survey_codes'][$scope]['verified_until'] ?? 0) > time();
}

function send_survey_code(mysqli $db, string $scope, string $email): string
{
    $identifier = hash('sha256', strtolower(trim($email)));
    if (!mail_configured() || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Email verification is unavailable. Please contact the organiser.';
    }
    if (too_many_attempts($db, 'survey_code', $identifier, 3, 30)) {
        return 'Too many requests. Try again in 15 minutes.';
    }
    $stmt = $db->prepare("SELECT COUNT(*) FROM auth_attempts WHERE action='survey_code' AND identifier=?
                           AND date_created > NOW() - INTERVAL 15 MINUTE");
    $stmt->bind_param('s', $identifier);
    $stmt->execute();
    if ($stmt->get_result()->fetch_row()[0] > 3) {
        // As in too_many_attempts(), a refused request must not prolong the wait.
        $stmt = $db->prepare("DELETE FROM auth_attempts WHERE action='survey_code' AND identifier=? ORDER BY id DESC LIMIT 1");
        $stmt->bind_param('s', $identifier);
        $stmt->execute();
        return 'Too many requests. Try again in 15 minutes.';
    }

    $code = sprintf('%06d', random_int(0, 999999));
    $sent = (new Mailer())->send($email, 'Your Quadratic Survey verification code', [
        'Your verification code is <strong>' . $code . '</strong>. It expires in 10 minutes.',
        'Use it only on the survey page where you requested it. If you did not request a code, ignore this email.',
    ]);
    if (!$sent) return 'Could not send a code. Please try again later.';
    $_SESSION['survey_codes'][$scope] = [
        'hash' => password_hash($code, PASSWORD_DEFAULT), 'expires' => time() + 600, 'tries' => 5,
    ];
    $_SESSION['survey_codes'] = array_slice($_SESSION['survey_codes'], -50, null, true);
    return '';
}

/** Shared native POST form for the member page, personal links and public attempts. */
function verification_gate(mysqli $db, string $scope, string $email, string $url): bool
{
    if (survey_verified($scope)) return true;
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_valid()) {
            $error = 'This form expired. Reload the page and try again.';
        } elseif (($_POST['verification'] ?? '') === 'send') {
            $error = send_survey_code($db, $scope, $email);
        } elseif (($_POST['verification'] ?? '') === 'check') {
            $pending = $_SESSION['survey_codes'][$scope] ?? [];
            $code = $_POST['code'] ?? '';
            if (!pending_code_valid($pending)) {
                $error = 'Request a new code to continue.';
            } elseif (is_string($code) && preg_match('/^[0-9]{6}$/D', $code) && password_verify($code, $pending['hash'])) {
                $_SESSION['survey_codes'][$scope] = ['verified_until' => time() + 7200];
                return true;
            } else {
                $left = --$_SESSION['survey_codes'][$scope]['tries'];
                $error = $left ? "Incorrect code. Attempts left: $left." : 'Request a new code to continue.';
            }
        }
    }
    $pending = $_SESSION['survey_codes'][$scope] ?? [];
    $sent = pending_code_valid($pending);
?>
  <section class="card welcome paper narrow">
    <div class="card-body">
      <h2>Verify your email</h2>
      <p class="hint"><?= $sent ? 'Enter the six-digit code we emailed you. It expires in 10 minutes.' :
        'Confirm your email address to answer this survey. We’ll email you a six-digit code.' ?></p>
      <?php if ($error): ?><p role="alert" class="text-danger"><?= e($error) ?></p><?php endif ?>
      <form method="post" action="<?= e($url) ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php if ($sent): ?>
          <label for="code">Verification code</label>
          <input class="form-control" id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
          <button class="btn btn-primary mt-3" name="verification" value="check">Verify and continue</button>
        <?php endif ?>
        <button class="btn btn-secondary mt-3" name="verification" value="send" formnovalidate><?= $sent ? 'Send a new code' : 'Send code' ?></button>
      </form>
    </div>
  </section>
<?php
    return false;
}
