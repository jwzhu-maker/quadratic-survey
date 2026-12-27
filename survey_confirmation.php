<?php
require_once __DIR__ . '/app/partials/public_layout.php';
// Only a committed response in this session can produce a confirmation.
// The invitation URL is never used as a printable receipt.
$receipt = null;
foreach ($_SESSION['survey_receipts'] ?? [] as $item) {
  if ($item['id'] === ($_GET['receipt'] ?? null)) {
    $receipt = $item;
    break;
  }
}
if (!$receipt) {
  http_response_code(404);
  survey_notice('Confirmation unavailable', 'This browser session has no matching confirmation. If you are unsure whether your response was saved, contact the survey organiser.');
  exit;
}
public_header('Response submitted');
?>
<section class="card paper narrow result">
  <div class="card-body">
    <?= icon('circle-check') ?>
    <h1>Thank you!</h1>
    <p class="hint">Your response to <strong><?= plain_title($receipt['title']) ?></strong> has been submitted. You can close this page.</p>
    <small>Submitted <?= date('M j, Y · g:i A T', $receipt['time']) ?></small>
    <button class="btn btn-secondary" type="button" data-print>Print confirmation</button>
  </div>
</section>
<?php public_footer();
