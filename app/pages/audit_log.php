<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/database.php';
$surveyFilter = int_param('survey');
$before = int_param('before');
$stmt = $conn->prepare('SELECT a.*, u.firstname, u.lastname FROM admin_audit a LEFT JOIN users u ON u.id=a.actor_id
    WHERE (?=0 OR a.survey_id=?) AND (?=0 OR a.id<?) ORDER BY a.id DESC LIMIT 51');
$stmt->bind_param('iiii', $surveyFilter, $surveyFilter, $before, $before);
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$more = count($events) > 50;
if ($more) array_pop($events);
?>
<section class="card">
  <div class="card-body">
    <h2>Administrative activity<?= $surveyFilter ? " · Survey #$surveyFilter" : '' ?></h2>
    <p class="hint">Times in <?= e(date_default_timezone_get()) ?>. Downloads record when access was granted.</p>
    <?php if ($surveyFilter || $before): ?><a href="index.php?page=audit_log">All recent events</a><?php endif ?>
    <div class="table-responsive">
      <table class="table">
        <thead><tr><th>When</th><th>Administrator</th><th>Action</th><th>Survey</th><th>Affected user</th></tr></thead>
        <tbody>
        <?php foreach ($events as $entry): ?>
          <tr>
            <td><?= e($entry['occurred_at']) ?></td>
            <td><?= e(trim($entry['firstname'].' '.$entry['lastname'])) ?> #<?= (int)$entry['actor_id'] ?></td>
            <td><?= e(ucfirst(str_replace('_',' ', $entry['event']))) ?></td>
            <td><?php if ($entry['survey_id']): ?><a href="index.php?page=audit_log&amp;survey=<?= (int)$entry['survey_id'] ?>">#<?= (int)$entry['survey_id'] ?></a><?php endif ?></td>
            <td><?= $entry['subject_id'] ? '#'.(int)$entry['subject_id'] : '—' ?></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table>
    </div>
    <?php if (!$events): ?><p>No events recorded.</p><?php endif ?>
    <?php if ($more): ?><a href="index.php?page=audit_log&amp;survey=<?= $surveyFilter ?>&amp;before=<?= (int)end($events)['id'] ?>">Older events</a><?php endif ?>
  </div>
</section>
