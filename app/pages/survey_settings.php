<?php require_once __DIR__ . '/../lib/security.php'; require_admin(); ?>
<?php
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../lib/survey_maintenance.php';
global $conn;
update_all_survey_status(); // so a survey that has just closed offers "Reopen"

$qry = $conn->query("SELECT * FROM survey_set where id = " . int_param('id'))->fetch_assoc();
if (!$qry) {
  echo '<div class="alert alert-warning">Survey not found. <a href="index.php?page=surveys">Back to the survey list</a></div>';
  return;
}
foreach($qry as $k => $v){
	if($k == 'title')
		$k = 'stitle';
	$$k = $v;
}

$start_date = date("Y-m-d",strtotime($start_date))."T".date("H:i:s",strtotime($start_date));
$end_date = date("Y-m-d",strtotime($end_date))."T".date("H:i:s",strtotime($end_date));

// get the questions number for this survey
$question_number = $conn->query("SELECT * FROM questions where survey_id = ".$id)->num_rows;

include __DIR__ . '/../partials/survey_form.php';
?>