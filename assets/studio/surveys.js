// Shared actions for the survey gallery, builder and settings page.
async function confirmSurveyAction(button) {
  const action = button.dataset.action;
  if (action === 'generate_public_survey_link') return true;
  if (action === 'activate_survey') {
    if (Number(button.dataset.questions) === 0) {
      alert_toast('Add a question before activating.', 'error');
      return false;
    }
    if (Number(button.dataset.ends) * 1000 <= Date.now()) {
      alert_toast('Choose a future closing date in Settings and save your changes.', 'error');
      return false;
    }
  }
  const label = button.textContent.trim();
  const changingState = button.id === 'change-state';
  const deleting = action === 'delete_survey';
  const decision = await Swal.fire({
    title: changingState ? label + '?' : label + ' this survey?',
    text: button.dataset.message || (deleting ? 'This cannot be undone.' : ''),
    showCancelButton: true,
    confirmButtonText: label,
    confirmButtonColor: deleting ? '#bf3654' : '#484feb',
  });
  return Boolean(decision.value);
}

const isSurveyLink = (result) => /^[a-f0-9-]{36}$/i.test(result);

function showSurveyLink(uuid) {
  const url = new URL('survey.php?surveyuuid=' + uuid, location.href);
  $('#survey_link').text(url.href);
  $('#open-link').attr('href', url.href);
  $('#copy').text('Copy link').prop('hidden', !navigator.clipboard);
}

$('#replace-link').on('click', async function () {
  const decision = await Swal.fire({
    title: 'Replace this link?',
    text: 'The current link stops working straight away, also for people who are still answering.',
    showCancelButton: true,
    confirmButtonText: 'Replace link',
    confirmButtonColor: '#bf3654',
  });
  if (!decision.value) return;
  try {
    const uuid = await $.post('ajax.php?action=replace_public_survey_link', { id: this.dataset.id });
    if (!isSurveyLink(uuid)) throw Error();
    showSurveyLink(uuid);
    alert_toast('The old link no longer works. Share the new one.');
  } catch {
    alert_toast('Could not replace the link. Try again.', 'error');
  }
});

$('#copy').on('click', async function () {
  try {
    await navigator.clipboard.writeText($('#survey_link').text());
    $(this).text('Copied');
  } catch {
    alert_toast('Select and copy the link manually.', 'error');
  }
});

$('[data-action]').on('click', async function () {
  const action = this.dataset.action;
  const id = this.dataset.id || this.closest('article').dataset.id;
  if (!(await confirmSurveyAction(this))) return;
  start_load();
  try {
    const result = await $.post('ajax.php?action=' + action, { id });
    if (action === 'activate_survey' && Number(result) === -2) {
      alert_toast('Configure outgoing email before activating invitations or verification.', 'error');
    } else if (action === 'activate_survey' && Number(result) === -1) {
      alert_toast('This survey is too large. Split it into smaller surveys before activating.', 'error');
    } else if (action === 'generate_public_survey_link' && isSurveyLink(result)) {
      showSurveyLink(result);
      $('#replace-link').attr('data-id', id);
      $('#survey_link_modal').modal('show');
    } else if (Number(result) > 0) {
      if (action === 'clone_survey') location.href = 'index.php?page=survey_builder&id=' + Number(result);
      else if (this.closest('#manage_survey')) location.href = 'index.php?page=surveys';
      else location.reload();
    } else {
      throw Error();
    }
  } catch {
    alert_toast('Could not complete this action. Try again.', 'error');
  } finally {
    end_load();
  }
});
