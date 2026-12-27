<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../lib/responses.php';
require_once __DIR__ . '/../partials/questionnaire.php';
$id = int_param('id');
$survey = $conn->query("SELECT * FROM survey_set WHERE id=$id")->fetch_assoc();
if (!$survey) {
    echo '<div class="empty">Survey not found.</div>';
    return;
}
require_once __DIR__ . '/../lib/audit.php';
audit_event($conn, 'view_report', $id);
$ownerAccess = !$survey['private_results'] && (int)$survey['user_id'] === (int)$_SESSION['login_id'];
// Use one snapshot so newly committed answers cannot appear under older totals.
$conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
$sections = sections_for($conn,$id);
[$participants, $submissions] = $conn->query("SELECT COUNT(DISTINCT user_id,public_survey_user_id), COUNT(*)
    FROM survey_submissions WHERE survey_id=$id")->fetch_row();
// Read all tallies in one pass without buffering an entire survey in PHP.
$commentQuestion = int_param('comments');
$commentPage = max(1, min(100000000, int_param('p')));
$summary = survey_summary($conn, $id, $sections, $commentQuestion, $commentPage, $ownerAccess);
$conn->commit();
$index = 0;
$colors = ['#565ced','#13ab96','#fa9960','#985ee9','#f06894','#439edc'];

function result_bar(string $label,int $count,int $total,string $color): void {
    $percent = $total ? round(100*$count/$total,2) : 0;
?>
  <div class="result-line" style="--tone:<?= $color ?>">
    <div class="actions"><span><?= survey_text($label) ?></span><span><?= $count ?> · <strong><?= $percent ?>%</strong></span></div>
    <div class="track"><div style="width:<?= $percent ?>%"></div></div>
  </div>
<?php } ?>
<div class="report">
  <div class="card report-header">
    <div class="card-body">
      <div class="actions build-title">
        <h2><?= plain_title($survey['title']) ?></h2>
        <?= stage(survey_state($survey)) ?>
        <button type="button" class="btn btn-secondary" data-print>Print</button>
        <div class="dropdown">
          <button type="button" class="btn btn-primary" id="export" data-toggle="dropdown" aria-expanded="false"><?= icon('download') ?> Export CSV</button>
          <div class="dropdown-menu dropdown-menu-right" aria-labelledby="export">
            <a class="dropdown-item" href="survey_export.php?id=<?= $id ?>&amp;layout=totals">Totals only</a>
            <?php if (!$survey['private_results']): ?>
            <a class="dropdown-item" href="survey_export.php?id=<?= $id ?>&amp;layout=responses">One row per response</a>
            <a class="dropdown-item" href="survey_export.php?id=<?= $id ?>">One row per answer</a>
            <?php endif ?>
            <?php if ($ownerAccess): ?>
              <div class="dropdown-divider"></div>
              <?php foreach (['responses','answers'] as $layout): ?>
                <form method="post" action="survey_export.php?id=<?= $id ?>&amp;layout=<?= $layout ?>">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="identified" value="1">
                  <button class="dropdown-item">Identifiable <?= $layout ?></button>
                </form>
              <?php endforeach ?>
            <?php endif ?>
          </div>
        </div>
      </div>
      <div class="hint"><?= survey_text($survey['description']) ?></div>
      <p class="hint"><?= $survey['private_results'] ? 'Private results · Only totals are available. Small groups may still be identifiable.' :
        'Standard CSVs omit names, emails, dates and free text. Only the survey owner can view comments and export identities. Comments may identify people.' ?></p>
      <a class="another" href="index.php?page=audit_log&amp;survey=<?= $id ?>">View audit log</a>
      <div class="meta">
        <span><?= icon('users') ?> <?= $participants ?> respondent<?= $participants==1?'':'s' ?></span>
        <span><?= $submissions ?> response<?= $submissions==1?'':'s' ?></span>
        <span><?= icon('calendar-days') ?> <?= date('M j, Y · g:i A',strtotime($survey['start_date'])) ?> – <?= date('M j, Y · g:i A',strtotime($survey['end_date'])) ?></span>
      </div>
    </div>
  </div>
  <?php if (!$participants): ?><div class="empty"><?= icon('inbox') ?><h3>No responses yet</h3>Results will appear here after the first submission.</div><?php endif ?>
  <?php foreach ($sections as $section): if (!$section['questions']) continue; ?>
    <h3><?= survey_text($section['section_title']) ?></h3>
    <?php foreach ($section['questions'] as $q):
      $qid = (int)$q['id'];
      $result = $summary[$qid];
      $options = (array)json_decode($q['frm_option']??'');
      $type = $q['type'];
    ?>
    <article class="card" id="question-<?= $qid ?>">
      <div class="card-body">
        <span class="question-label">Q<?= ++$index ?></span>
        <div class="question-text"><?= survey_text($q['question']) ?></div>
        <?php if ($type==='textfield_s' && !$ownerAccess): ?>
          <p class="hint">Comments received · <?= $result['total'] ?>. Text withheld.</p>
        <?php elseif ($type==='textfield_s'): ?>
          <?php
            $comments = $result['comments'];
            $current = $commentQuestion === $qid ? $commentPage : 1;
            $url = "index.php?page=survey_results&amp;id=$id&amp;comments=$qid&amp;p=";
          ?>
          <div class="comments">
          <?php if (!$comments): ?><p class="hint">No comments yet</p><?php endif ?>
          <?php foreach ($comments as $value): ?>
            <blockquote><?= nl2br(e($value)) ?></blockquote>
          <?php endforeach ?>
          <?php if ($current > 1): ?>
            <a href="<?= $url . ($current-1) ?>#question-<?= $qid ?>">Newer comments</a>
          <?php endif ?>
          <?php if ($result['total'] > $current * COMMENTS_PER_PAGE): ?>
            <a href="<?= $url . ($current+1) ?>#question-<?= $qid ?>">Older comments</a>
          <?php endif ?>
          </div>
        <?php elseif ($type==='quadratic_voting'):
          $labels = array_values($options);
          $tally = $result;
          $total=array_sum(array_column($tally,'support'))+array_sum(array_column($tally,'oppose'));
          // The outcome of a quadratic vote is each option's net total. Ties keep the question's order.
          $net=array_map(fn($votes)=>$votes['support']-$votes['oppose'],$tally);
          arsort($net);
        ?>
          <p class="hint"><?= $total ?> vote<?= $total===1?'':'s' ?> · Ranked by net votes (in favour minus opposed). Percentages are shares of all votes on this question.</p>
          <?php foreach($net as $i=>$score): ?>
            <div class="vote-report">
              <div class="actions"><b><?= survey_text($labels[$i]) ?></b><span class="net"><?= ($score>0?'+':'').$score ?> net</span></div>
              <?php result_bar('In favour',$tally[$i]['support'],$total,'#0da891');
                    result_bar('Opposed',$tally[$i]['oppose'],$total,'#ef6984'); ?>
            </div>
          <?php endforeach ?>
        <?php else:
          $counts = $result;
          $total = array_sum($counts);
          $stops = [];
          $running = 0;
        ?>
          <div class="distribution">
            <div>
              <?php foreach($options as $key=>$option):
                $color=$colors[count($stops)%count($colors)];
                result_bar($option,$counts[$key],$total,$color);
                $start=100*$running/max(1,$total);
                $running+=$counts[$key];
                $end=100*$running/max(1,$total);
                $stops[]="$color $start% $end%";
              endforeach ?>
            </div>
            <div class="donut" style="background:<?= $total?'conic-gradient('.implode(',',$stops).')':'var(--line)' ?>">
              <span><b><?= $total ?></b><?= $type==='check_opt'?'selections':'answers' ?></span>
            </div>
          </div>
        <?php endif ?>
      </div>
    </article>
    <?php endforeach ?>
  <?php endforeach ?>
</div>
