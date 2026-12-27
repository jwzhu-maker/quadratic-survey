<?php
require_once __DIR__ . '/config.php';
require_once APP_ROOT . '/PHPMailer-master/src/PHPMailer.php';
require_once APP_ROOT . '/PHPMailer-master/src/SMTP.php';
require_once APP_ROOT . '/PHPMailer-master/src/Exception.php';

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;

/** Email needs either an SMTP login, or an SMTP_HOST that accepts mail without one. */
function mail_configured(): bool
{
  return SMTP_USERNAME !== '' ? SMTP_PASSWORD !== '' : (string)app_config('SMTP_HOST') !== '';
}

/** Reset links are only emailed with a fixed APP_BASE_URL: the Host header is chosen by the visitor. */
function password_reset_available(): bool
{
  return mail_configured() && APP_BASE_URL !== '' && schema_has('password_resets.id') && schema_has('auth_attempts.id');
}

/** Finish the response now and carry on working, where the web server allows it. */
function respond_early(string $body): void
{
  ignore_user_abort(true);
  header('Connection: close');
  header('Content-Length: ' . strlen($body));
  echo $body;
  while (ob_get_level() > 0) {
    ob_end_flush();
  }
  flush();
  if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
  }
}

/**
 * Thin wrapper around PHPMailer. SMTP settings come from app/lib/config.php. One instance can send
 * several messages over the same connection.
 */
class Mailer
{
  private PHPMailer $mail;

  public function __construct()
  {
    $this->mail = new PHPMailer(true);
    $this->mail->isSMTP();
    $this->mail->Host = SMTP_HOST;
    $this->mail->Port = SMTP_PORT;
    $this->mail->Timeout = 15;
    $this->mail->SMTPKeepAlive = true;
    $this->mail->SMTPAuth = SMTP_USERNAME !== '';
    $this->mail->Username = SMTP_USERNAME;
    $this->mail->Password = SMTP_PASSWORD;
    $this->mail->SMTPSecure = match (SMTP_ENCRYPTION) {
      'ssl' => PHPMailer::ENCRYPTION_SMTPS,
      'none' => '',
      default => PHPMailer::ENCRYPTION_STARTTLS,
    };
    $this->mail->SMTPAutoTLS = SMTP_ENCRYPTION !== 'none';
    $this->mail->CharSet = PHPMailer::CHARSET_UTF8;
    $this->mail->isHTML(true);
  }

  /** @param string[] $paragraphs HTML, already escaped */
  public function send(string $email, string $subject, array $paragraphs): bool
  {
    if (!mail_configured()) {
      error_log('Mail not sent: SMTP_USERNAME / SMTP_PASSWORD are not configured.');
      return false;
    }
    try {
      $this->mail->clearAllRecipients();
      $this->mail->setFrom(SMTP_FROM, 'Quadratic Survey');
      $this->mail->addAddress($email);
      $this->mail->Subject = $subject;
      $this->mail->Body = '<p>' . implode('</p><p>', $paragraphs) . '</p>';
      $this->mail->AltBody = html_entity_decode(strip_tags(implode("\n\n", $paragraphs)), ENT_QUOTES, 'UTF-8');
      return $this->mail->send();
    } catch (MailerException $e) {
      error_log('Mailer error: ' . $e->getMessage());
      return false;
    }
  }

  public function __destruct()
  {
    $this->mail->smtpClose();
  }
}
