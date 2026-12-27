<?php
require_once __DIR__ . '/app/lib/load_survey_link.php';

// Any link/survey problem: show it on the landing page.
if ($error_message != '') {
  header('Location: survey.php?view=' . $view);
  exit;
}

if ($is_public) {
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_valid()) {
    http_response_code(403);
    survey_notice('Registration expired', 'Reload the details form and try again.');
    exit;
  }
  if (isset($_POST['user_name'], $_POST['user_email']) && is_string($_POST['user_name']) && is_string($_POST['user_email'])) {
    $user_name = mb_substr(trim($_POST['user_name']), 0, 200);
    $user_email = mb_substr(strtolower(trim($_POST['user_email'])), 0, 200);
    $domain = strtolower(PUBLIC_SURVEY_EMAIL_DOMAIN);
    $form_error = '';
    if ($user_name === '' || !filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
      $form_error = 'Please enter your name and a valid email address.';
    } elseif ($domain !== '' && !str_ends_with($user_email, '@' . $domain)) {
      $form_error = 'Please use your @' . $domain . ' email address.';
    }
    if ($form_error !== '') {
      $_SESSION['survey_form'][$survey_uuid] = ['name' => $user_name, 'email' => $user_email, 'error' => $form_error];
      header('Location: survey_public.php?view=' . $view);
      exit;
    }

    // Serialize registrations by survey. Never overwrite a completed row or
    // another tab's name. The winning submission sets the confirmed details.
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
      $conn->begin_transaction();
      $current = $conn->query("SELECT * FROM survey_set WHERE id=$survey_id FOR UPDATE")->fetch_assoc();
      $link_id = (int)$survey_link['id'];
      $link = $conn->query("SELECT * FROM survey_link WHERE id=$link_id FOR UPDATE")->fetch_assoc();
      if (!$current || !$link || !link_in_audience($current, $link) || survey_unavailable($current) || link_unavailable($link)) {
        $conn->rollback();
        survey_notice('Registration closed', 'This survey link is no longer available.');
        exit;
      }
      $stmt = $conn->prepare('SELECT id, date_completed FROM public_survey_users WHERE survey_id=? AND user_email=?
                              ORDER BY date_completed IS NULL, id DESC LIMIT 1 FOR UPDATE');
      $stmt->bind_param('is', $survey_id, $user_email);
      $stmt->execute();
      $existing = $stmt->get_result()->fetch_assoc();
      if (!$existing) {
        $stmt = $conn->prepare('INSERT INTO public_survey_users (survey_id,user_name,user_email,date_created) VALUES (?,?,?,now())');
        $stmt->bind_param('iss', $survey_id, $user_name, $user_email);
        $stmt->execute();
        $respondent = $conn->insert_id;
      } elseif ($existing['date_completed'] !== null && !$current['verify_email'] && !is_dev_mode()) {
        $error_message = 'A response has already been submitted with this email address.';
      } else {
        $respondent = (int)$existing['id'];
      }
      $conn->commit();
    } catch (Throwable $e) {
      $conn->rollback();
      http_response_code(503);
      survey_notice('Please try again', 'Unable to register your details. Go back and try again.');
      exit;
    }
    if ($error_message === '') {
      $attempt = bin2hex(random_bytes(16));
      $_SESSION['attempts'][$attempt] = ['uuid' => $survey_uuid, 'id' => $respondent, 'name' => $user_name];
      $_SESSION['attempts'] = array_slice($_SESSION['attempts'], -50, null, true);
      unset($_SESSION['last_receipt'][$survey_uuid]);
      header('Location: survey_start.php?attempt=' . $attempt, true, 303);
      exit;
    }
  } elseif (!isset($_SESSION['attempts'][$attempt])) {
    if ($receipt && !is_dev_mode()) {
      header('Location: survey_confirmation.php?receipt=' . rawurlencode($receipt['id']));
    } else {
      header('Location: survey_public.php?view=' . $view);
    }
    exit;
  }
}
if ($error_message) {
  survey_notice('Response already received', $error_message);
  exit;
}
require_once __DIR__ . '/app/partials/questionnaire.php';
public_header($survey_title);
if ($survey_row['verify_email']) {
  require_once __DIR__ . '/app/lib/verification.php';
  if ($is_public) {
    $stmt = $conn->prepare('SELECT user_email FROM public_survey_users WHERE id=? AND survey_id=?');
    $stmt->bind_param('ii', $_SESSION['attempts'][$attempt]['id'], $survey_id);
    $channel = 'attempt:' . $attempt;
    $url = 'survey_start.php?attempt=' . $attempt;
  } else {
    $stmt = $conn->prepare('SELECT email FROM users WHERE id=?');
    $stmt->bind_param('i', $survey_link['user_id']);
    $channel = 'link:' . $survey_link['id'];
    $url = 'survey_start.php?view=' . $view;
  }
  $stmt->execute();
  $email = $stmt->get_result()->fetch_row()[0] ?? '';
  if (!$email || !verification_gate($conn, verification_scope($survey_id, $email, $channel), $email, $url)) {
    if (!$email) echo '<p>Registration expired. Start again from your survey link.</p>';
    public_footer();
    exit;
  }
  if (verified_response_exists($conn, $survey_id, $email)) {
    echo '<p class="notice">You have already responded to this survey.</p>';
    public_footer();
    exit;
  }
}
questionnaire($conn, $survey_row, 'public', $view, $is_public ? $attempt : '');
public_footer();
