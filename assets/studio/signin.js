// Sign-in and password reset forms.
$('.quiet').on('click', function () {
  const field = $(this).siblings('input');
  const show = field.attr('type') === 'password';
  field.attr('type', show ? 'text' : 'password');
  $(this)
    .attr('aria-pressed', show)
    .find('use')
    .attr('href', 'assets/studio/icons.svg#' + (show ? 'eye-off' : 'eye'));
});

const tooMany = 'Too many attempts. Wait 15 minutes and try again.';

// Post a form; `outcome` receives the numeric result and returns an error message, or nothing.
function onSubmit(id, action, outcome) {
  $(id).on('submit', async function (event) {
    event.preventDefault();
    const submit = $(this).find(':submit').prop('disabled', true);
    const error = $(this).find('[role=alert]').empty();
    try {
      const result = await $.post('ajax.php?action=' + action, $(this).serialize());
      error.text(outcome(Number(result)) || '');
    } catch {
      error.text('Something went wrong. Reload the page and try again.');
    }
    submit.prop('disabled', false);
  });
}

onSubmit('#login-form', 'login', (result) => {
  if (result === 1) location.href = 'index.php?page=overview';
  else return result === 4 ? tooMany : 'Check your email address and password and try again.';
});

onSubmit('#forgot-form', 'request_password_reset', (result) => {
  if (result !== 1) return result === 4 ? tooMany : 'Enter a valid email address.';
  $('#forgot-form').prop('hidden', true);
  $('#forgot-sent').prop('hidden', false).trigger('focus');
});

onSubmit('#reset-form', 'reset_password', (result) => {
  if (result === 0) return 'Use at least 8 characters and enter the same password in both fields.';
  if (result !== 1) return 'This link has expired or was already used. Request a new one.';
  $('#reset-form').prop('hidden', true);
  $('#reset-done').prop('hidden', false).trigger('focus');
});
