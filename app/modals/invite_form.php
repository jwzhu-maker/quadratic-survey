<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../lib/ui.php';
require_once __DIR__ . '/../lib/mailer.php';
$id = int_param('id');
$survey = $conn->query("SELECT * FROM survey_set WHERE id=$id")->fetch_assoc();
if ($survey && $survey['audience']==='members') exit('Only signed-in members can take this survey.');
if (!$survey || !in_array(survey_state($survey), ['Active','Scheduled'], true)) {
  exit('Activate the survey before inviting people.');
}
$canSend = mail_configured();
if (!$canSend) { ?>
  <p>Email is not set up on this server yet. Add the <code>SMTP_*</code> settings described in the README, then invite people here.</p>
  <?php if ($survey['audience']==='public'): ?><p class="mb-0">Use <b>Share link</b> to copy the public link.</p><?php endif ?>
<?php
}
$sent = schema_has('survey_link.date_sent') ? "CASE WHEN l.link_status='active' AND l.is_expired=0 AND l.expired_date>=now() THEN l.date_sent END" : 'NULL';
$people = $conn->query("SELECT u.id, u.firstname, u.lastname, u.email, l.link_status, $sent AS date_sent,
    (EXISTS(SELECT 1 FROM survey_submissions a WHERE a.survey_id=$id AND a.user_id=u.id)
      OR EXISTS(SELECT 1 FROM survey_submissions a WHERE a.survey_id=$id
        AND a.verified_key=UNHEX(SHA2(CONCAT($id,':',LOWER(TRIM(u.email))),256)))) AS answered
  FROM users u
  LEFT JOIN survey_link l ON l.id=(SELECT MAX(id) FROM survey_link WHERE survey_id=$id AND user_id=u.id)
  WHERE u.type != " . USER_TYPE_ADMIN . " ORDER BY u.firstname, u.lastname, u.id")->fetch_all(MYSQLI_ASSOC);
if (!$people) { ?>
  <p class="mb-0">There is nobody to invite yet. Add staff or subscribers under Users.</p>
<?php
  return;
}
?>
<form id="invite-people" data-survey="<?= $id ?>" data-submit="Send invitations" data-close="Close">
  <p class="hint mt-0 mb-3">Each person gets a personal link. Select someone again to send a reminder.</p>
  <div class="field"><?= icon('search') ?><input type="search" class="form-control" id="invite-search" placeholder="Search people…" aria-label="Search people"></div>
  <label class="check"><input type="checkbox" id="invite-all"> Select everyone shown</label>
  <div class="people" role="group" aria-label="People" tabindex="0">
    <?php foreach ($people as $person): $responded = $person['answered'] || $person['link_status']==='completed'; ?>
      <div class="person">
        <input type="checkbox" name="users[]" aria-label="Invite <?= e($person['email']) ?>" value="<?= (int)$person['id'] ?>" <?= $responded || !$canSend ? 'disabled' : '' ?>>
        <span><?= e($person['firstname'].' '.$person['lastname']) ?><br><span class="hint"><?= e($person['email']) ?></span></span>
        <small><?= $responded ? 'Responded' : ($person['date_sent'] ? 'Invited '.date('M j',strtotime($person['date_sent'])) : 'Not invited') ?></small>
        <button type="button" class="btn btn-secondary btn-sm" data-revoke="<?= (int)$person['id'] ?>" <?= !$person['date_sent'] || $responded ? 'hidden' : '' ?>>Revoke</button>
      </div>
    <?php endforeach ?>
  </div>
  <p class="hint" role="status"></p>
  <div role="alert" class="text-danger"></div>
</form>
