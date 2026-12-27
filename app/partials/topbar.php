<header class="top">
 <button class="quiet" id="toggle-nav" aria-controls="rail" aria-label="Toggle sidebar"><?= icon('panel-left') ?></button>
 <span class="crumb">Workspace <?= icon('chevron-right') ?></span>
 <strong><?= e($title) ?></strong>
 <form class="finder" action="index.php">
   <input type="hidden" name="page" value="<?= is_admin()?'surveys':'my_surveys' ?>">
   <?= icon('search') ?><input aria-label="Search surveys" name="q" placeholder="Search surveys…"><kbd>Ctrl K</kbd>
 </form>
 <button class="quiet" aria-label="Help" data-toggle="modal" data-target="#guide"><?= icon('circle-help') ?></button>
</header>
<div class="modal fade" id="guide" tabindex="-1" role="dialog" aria-label="Workspace guide">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h2 class="modal-title">Workspace guide</h2><button class="quiet" data-dismiss="modal" aria-label="Close"><?= icon('x') ?></button></div>
  <div class="modal-body">
  <?php if(is_admin()): ?>
    <p><b>Design</b> · Create a survey, set its dates and add sections. Add questions to each section and preview the experience.</p>
    <p><b>Collect</b> · Activate the survey in the builder or its settings. Members see open surveys when signed in. For invitees only, use Invite to email personal links. Public surveys also offer Share link. Responses are accepted during the scheduled dates.</p>
    <p><b>Review</b> · Open Reports to explore responses or export them as CSV. Private surveys show totals only. See Audit log for administrative changes and downloads.</p>
  <?php else: ?>
    <p>Open My surveys to see surveys accepting responses. Select a survey and submit your answers before the closing date.</p>
  <?php endif ?>
  <b>Quadratic voting</b> · A vote costs one credit. Two votes on the same option cost four credits, and three cost nine. Use the opposite button to undo a vote.
  </div>
 </div></div>
</div>
