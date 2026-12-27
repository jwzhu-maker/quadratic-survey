<?php
if (!isset($collection)) exit;
require_once __DIR__ . '/../lib/ui.php';
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../lib/survey_maintenance.php';
$overview = $collection === 'overview';
$reports = $collection === 'reports';
$admin = is_admin() && $collection !== 'my_surveys';
$user = (int)$_SESSION['login_id'];
if ($admin) {
    update_all_survey_status();
    $where = match ($collection) {
        'archive' => "status='Archived'",
        'reports' => '1',
        default => "status!='Archived'"
    };
    $counts = 'COUNT(*)';
} else {
    $where = "status='Active' AND NOW() BETWEEN start_date AND end_date
      AND (s.audience IN ('public','members') OR (s.audience='invite' AND EXISTS (
        SELECT 1 FROM survey_link l WHERE l.survey_id=s.id AND l.user_id=$user AND l.date_sent IS NOT NULL
        AND l.link_status='active' AND l.is_expired=0 AND l.expired_date>=NOW())))";
    $counts = "MAX(user_id=$user)";
}
$surveys = $conn->query("SELECT s.*, COALESCE(a.people,0) AS respondents, COALESCE(q.total,0) AS questions, COALESCE(a.total,0) AS responses
    FROM survey_set s
    LEFT JOIN (SELECT survey_id, COUNT(*) total FROM questions GROUP BY survey_id) q ON q.survey_id=s.id
    LEFT JOIN (SELECT survey_id, $counts total, COUNT(DISTINCT user_id,public_survey_user_id) people FROM survey_submissions GROUP BY survey_id) a ON a.survey_id=s.id
    WHERE $where ORDER BY s.date_modified DESC,s.id DESC")->fetch_all(MYSQLI_ASSOC);

foreach ($surveys as $key => $survey) {
    $surveys[$key]['status'] = survey_state($survey);
}
if ($overview):
    $metrics = $admin ? [
        ['layers','Total surveys',count($surveys)],
        ['radio','Active surveys',count(array_filter($surveys,fn($s)=>$s['status']==='Active'))],
        ['message-square-text','Total responses',array_sum(array_column($surveys,'responses'))]
    ] : [
        ['radio','Open surveys',count($surveys)],
        ['circle-check','Surveys taken',$conn->query("SELECT COUNT(DISTINCT survey_id) FROM answers WHERE user_id=$user")->fetch_row()[0]]
    ];
?>
<div class="metrics<?= $admin?'':' member-metrics' ?>">
  <?php foreach ($metrics as [$symbol,$label,$value]): ?>
    <div class="metric">
      <span><?= icon($symbol) ?></span><?= $label ?>
      <strong><?= number_format($value) ?></strong>
    </div>
  <?php endforeach ?>
</div>
<?php endif ?>
<div class="bar">
  <?php if ($overview): ?>
    <h2><?= $admin?'Recent surveys':'Open surveys' ?></h2>
    <a class="all" href="index.php?page=<?= $admin?'surveys':'my_surveys' ?>">View all <?= icon('arrow-right') ?></a>
  <?php else: ?>
    <div class="field"><?= icon('search') ?><input class="form-control" id="query" aria-label="Filter surveys" placeholder="Filter surveys…" type="search" value="<?= e(is_string($_GET['q']??null)?$_GET['q']:'') ?>"></div>
    <?php if ($admin && $collection!=='archive'): ?>
      <select class="custom-select" id="status-filter" aria-label="Status">
        <option value="">All statuses</option>
        <?php foreach (array_unique(array_column($surveys,'status')) as $state): ?><option><?= e($state) ?></option><?php endforeach ?>
      </select>
    <?php endif ?>
  <?php endif ?>
  <div class="views">
    <button class="quiet" aria-label="Grid view" aria-pressed="true"><?= icon('layout-grid') ?></button>
    <button class="quiet" aria-label="List view" aria-pressed="false"><?= icon('list') ?></button>
  </div>
</div>
<div id="gallery">
<?php foreach ($overview ? array_slice($surveys,0,6) : $surveys as $s):
  $sid = (int)$s['id'];
  $status = $s['status'];
  $target = $reports?'survey_results':($admin?'survey_builder':'survey_respond');
  $name = plain_title($s['title']);
?>
  <article class="tile" data-status="<?= e($status) ?>" data-id="<?= $sid ?>" data-search="<?= e(strip_markup($s['description'])) ?> S<?= sprintf('%06d',$sid) ?>">
    <a href="index.php?page=<?= $target ?>&amp;id=<?= $sid ?>">
      <?= cover((int)($s['cover_id']??$sid)) ?>
      <?= stage(!$admin && $s['responses']?'Completed':$status) ?>
      <div class="summary">
        <?php if ($overview): ?><h3><?= $name ?></h3><?php else: ?><h2><?= $name ?></h2><?php endif ?>
        <small><?= ['members'=>'Members only','invite'=>'Invitation only','public'=>'Public'][$s['audience']] ?> · <?= $s['verify_email']?'Email verification required':'Email unverified' ?></small>
        <div class="meta">
          <span><?= icon('file-text').' '.$s['questions'].' question'.($s['questions']==1?'':'s') ?></span>
          <?php if ($admin): ?>
            <span><?= icon('message-square-text').' '.$s['responses'].' response'.($s['responses']==1?'':'s') ?></span>
            <span><?= $s['respondents'].' respondent'.($s['respondents']==1?'':'s') ?></span>
          <?php else: ?>
            <span>Closes <?= date('M j',strtotime($s['end_date'])) ?></span>
          <?php endif ?>
        </div>
        <?php if (!$overview): ?>
          <small><?= $admin?'S'.sprintf('%06d',$sid).' · ':'' ?><?= date('M j, Y',strtotime($s['start_date'])) ?> – <?= date('M j, Y',strtotime($s['end_date'])) ?></small>
        <?php endif ?>
      </div>
    </a>
    <?php if ($admin): ?>
      <div class="dropdown">
        <button class="quiet" data-toggle="dropdown" aria-label="Actions for <?= $name ?>" aria-expanded="false"><?= icon('ellipsis') ?></button>
        <div class="dropdown-menu dropdown-menu-right">
          <?php foreach (['survey_builder'=>['pencil','Questions'],'survey_settings'=>['settings','Settings'],'survey_preview'=>['eye','Preview'],'survey_results'=>['chart-no-axes-column','View report']] as $route=>[$symbol,$label]): ?>
            <a class="dropdown-item" href="index.php?page=<?= $route ?>&amp;id=<?= $sid ?>"><?= icon($symbol).$label ?></a>
          <?php endforeach ?>
          <?php if (in_array($status, ['Active','Scheduled'], true) && $s['audience'] !== 'members'): ?>
            <?php if ($s['audience']==='public'): ?>
              <button class="dropdown-item" data-action="generate_public_survey_link"><?= icon('link') ?>Share link</button>
            <?php endif ?>
            <button type="button" class="dropdown-item" data-modal="modal.php?name=invite&amp;id=<?= $sid ?>" data-title="Invite by email"><?= icon('mail') ?>Invite by email</button>
          <?php endif ?>
          <a class="dropdown-item" href="survey_export.php?id=<?= $sid ?>"><?= icon('download') ?>Export CSV</a>
          <button class="dropdown-item" data-action="clone_survey"><?= icon('copy') ?>Duplicate</button>
          <?php if ($status==='Ended'): ?><button class="dropdown-item" data-action="archive_survey"><?= icon('archive') ?>Archive</button><?php endif ?>
          <?php if ($status==='Draft'): ?><button class="dropdown-item text-danger" data-action="delete_survey"><?= icon('trash-2') ?>Delete</button><?php endif ?>
        </div>
      </div>
    <?php endif ?>
  </article>
<?php endforeach ?>
</div>
<div class="empty" hidden><?= icon('inbox') ?><h2><?= $surveys?'No matching surveys':'No surveys here yet' ?></h2>
  <?= $surveys?'Try another search or filter.':'' ?>
</div>
