const questionnaire = document.querySelector('#manage-survey');
const prompts = [...document.querySelectorAll('#manage-survey .prompt')];

// The hidden inputs hold what is submitted: support first, then opposition. Everything a respondent
// sees is drawn from them, including after the browser or a saved draft restores them.
function votesFor(row) {
  const [support, oppose] = row.querySelectorAll('input');
  return Number(support.value) - Number(oppose.value);
}

function drawVotes(group) {
  const budget = Number(group.dataset.budget);
  const rows = [...group.querySelectorAll('.vote')];
  const left = rows.reduce((credits, row) => credits - votesFor(row) ** 2, budget);
  for (const row of rows) {
    const votes = votesFor(row);
    row.querySelector('output').value = votes > 0 ? '+' + votes : votes;
    row.querySelector('small').textContent = votes ** 2 + (Math.abs(votes) === 1 ? ' credit' : ' credits');
    for (const button of row.querySelectorAll('button')) {
      const cost = (votes + Number(button.dataset.step)) ** 2 - votes ** 2;
      // Keep keyboard focus when a vote uses the last available credit.
      button.setAttribute('aria-disabled', String(cost > left));
    }
  }
  group.querySelector('.balance progress').value = left;
  const label = left + ' of ' + budget + ' credits left';
  const balance = group.querySelector('.balance strong');
  if (balance.textContent !== label) balance.textContent = label;
}

function isAnswered(prompt) {
  return Boolean(
    prompt.querySelector(':checked') ||
      prompt.querySelector('textarea')?.value.trim() ||
      [...prompt.querySelectorAll('.vote')].some((row) => votesFor(row) !== 0)
  );
}

function updateProgress() {
  const answered = prompts.filter(isAnswered).length;
  const label = answered + ' of ' + prompts.length + ' answered';
  if ($('#answered').text() !== label) {
    $('#answered').text(label).siblings('progress').val(answered);
  }
  $('#review-progress').text(label);
  $('#review-answers').prop('hidden', answered === prompts.length);
  for (const prompt of prompts) {
    if (isAnswered(prompt)) prompt.classList.remove('needs-answer');
  }
}

function goTo(prompt) {
  prompt?.scrollIntoView({ block: 'center' });
  prompt?.querySelector('input:not([type=hidden]), textarea, button')?.focus({ preventScroll: true });
}

// Unsent answers stay in this browser tab, so a reload or an expired session does not lose them.
const draftKey = questionnaire?.dataset.draft ? 'quadratic-draft-' + questionnaire.dataset.draft : null;
const answerFields = () => $(questionnaire).find('[name^="answer["]');
function saveDraft() {
  if (!draftKey) return;
  try {
    sessionStorage.setItem(draftKey, JSON.stringify(answerFields().serializeArray()));
  } catch {
    // Storage is blocked or full: answers are still kept on the page.
  }
}
function clearDraft() {
  try {
    if (draftKey) sessionStorage.removeItem(draftKey);
  } catch {}
}
function restoreDraft() {
  let saved = null;
  try {
    saved = draftKey && JSON.parse(sessionStorage.getItem(draftKey));
  } catch {}
  if (!Array.isArray(saved)) return;
  const values = new Map();
  for (const { name, value } of saved) values.set(name, [...(values.get(name) || []), String(value)]);
  answerFields().each(function () {
    const entries = values.get(this.name) || [];
    if (this.type === 'radio' || this.type === 'checkbox') this.checked = entries.includes(this.value);
    else if (this.type !== 'hidden') this.value = entries[0] ?? '';
  });
  for (const group of questionnaire.querySelectorAll('.voting')) {
    const inputs = [...group.querySelectorAll('input')];
    const votes = (values.get(inputs[0]?.name) || []).map(Number);
    const cost = votes.reduce((sum, vote) => sum + vote ** 2, 0);
    if (votes.length !== inputs.length || !votes.every((vote) => Number.isInteger(vote) && vote >= 0)) continue;
    if (cost <= Number(group.dataset.budget)) inputs.forEach((input, i) => (input.value = votes[i]));
  }
  $('#draft-restored').prop('hidden', !prompts.some(isAnswered));
}

$('.vote button').on('click', function () {
  if (this.getAttribute('aria-disabled') === 'true') return;
  const row = this.closest('.vote');
  const votes = votesFor(row) + Number(this.dataset.step);
  const [support, oppose] = row.querySelectorAll('input');
  support.value = Math.max(votes, 0);
  oppose.value = Math.max(-votes, 0);
  drawVotes(row.closest('.voting'));
  updateProgress();
  saveDraft();
});

$('#review-answers').on('click', () => goTo(prompts.find((prompt) => !isAnswered(prompt))));

$('#cancel-response').on('click', async function (event) {
  event.preventDefault();
  if (prompts.some(isAnswered)) {
    const decision = await Swal.fire({
      title: 'Discard your answers?',
      text: 'Your answers will be lost if you leave this survey.',
      showCancelButton: true,
      cancelButtonText: 'Keep answering',
      confirmButtonText: 'Discard answers',
      confirmButtonColor: '#bf3654',
    });
    if (!decision.value) return;
  }
  clearDraft();
  location.replace(this.href);
});

function showMissing(missing) {
  for (const prompt of missing) prompt.classList.add('needs-answer');
  $('#submission-error').text(
    missing.length === 1
      ? 'Answer the highlighted required question to submit your response.'
      : 'Answer the ' + missing.length + ' highlighted required questions to submit your response.'
  );
  goTo(missing[0]);
}

$('#manage-survey')
  .on('input', () => {
    updateProgress();
    saveDraft();
  })
  .on('submit', async function (event) {
    event.preventDefault();
    if (this.dataset.mode === 'preview') return;
    const error = $('#submission-error').empty();
    const missing = prompts.filter((prompt) => prompt.dataset.required && !isAnswered(prompt));
    if (missing.length) return showMissing(missing);
    if (!prompts.some(isAnswered)) {
      const decision = await Swal.fire({
        title: 'Submit an empty response?',
        text: 'You haven’t answered any questions yet.',
        showCancelButton: true,
        cancelButtonText: 'Go back',
        confirmButtonText: 'Submit anyway',
        confirmButtonColor: '#484feb',
      });
      if (!decision.value) return;
    }

    const submit = $(this).find(':submit').prop('disabled', true);
    try {
      // One JSON field avoids PHP's input-variable limit. Include skipped prompts
      // explicitly so a partial response cannot be mistaken for a complete survey.
      const answers = {};
      const data = new FormData(this);
      for (const prompt of prompts) {
        const id = prompt.dataset.question;
        const name = 'answer[' + id + ']';
        const values = data.getAll(name + '[]');
        answers[id] = values.length ? values : data.get(name);
        data.delete(name);
        data.delete(name + '[]');
      }
      data.set('answers_json', JSON.stringify(answers));
      const request = $.ajax({
        url: 'ajax.php?action=save_answer', method: 'POST', data, processData: false, contentType: false,
      });
      const result = Number(await request);
      if (result === 4) {
        error.text('Reload this page and verify your email before submitting. Your draft is kept in this browser.');
        submit.prop('disabled', false);
        return;
      }
      if (result === 3) {
        clearDraft();
        error.text('You have already responded to this survey, so this response was not saved.');
        return;
      }
      if (result !== 1) throw Error();
      clearDraft();
      if (this.dataset.mode === 'public') {
        location.replace(
          'survey_confirmation.php?receipt=' + encodeURIComponent(request.getResponseHeader('X-Survey-Receipt'))
        );
      } else {
        await Swal.fire({
          title: 'Response submitted',
          text: 'Thank you for your feedback.',
          icon: 'success',
        });
        location.replace('index.php?page=my_surveys');
      }
    } catch {
      error.text(
        'Unable to save your answers. Check your connection and that the survey is still open, then try again.'
      );
      submit.prop('disabled', false);
    }
  });

restoreDraft();
window.addEventListener('pageshow', () => {
  document.querySelectorAll('#manage-survey .voting').forEach(drawVotes);
  updateProgress();
});
