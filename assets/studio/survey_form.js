// Create survey and Settings.
function syncResponseLimit() {
  const required = $('#audience').val() === 'invite' || $('#verify-email').is(':checked');
  const limit = $('#manage_survey input:checkbox[name=one_response]');
  if (required) limit.prop('checked', true);
  limit.prop('disabled', required);
}
$('#audience, #verify-email').on('change', syncResponseLimit);
syncResponseLimit();

$('#manage_survey').submit(async function(event){
  event.preventDefault();
  if(new Date(this.end_date.value) <= new Date(this.start_date.value)){
    return alert_toast('Choose a closing time after the opening time.', 'error');
  }
  if (Number(this.elements.namedItem('id').value) && this.audience.value !== this.audience.dataset.original &&
      !window.confirm('Retire all existing links and change who can respond?')) return;
  start_load();
  try {
    const id = Number(await $.post('ajax.php?action=save_survey',$(this).serialize()));
    if(!id) throw Error();
    location.href = 'index.php?page=survey_builder&id='+id;
  } catch {end_load();alert_toast('Unable to save this survey. Check the details and try again.', 'error');}
});
$('#manage_survey').on('input change', () => {
  $('#change-state').prop('disabled', true);
  $('#state-hint').prop('hidden', false);
});
