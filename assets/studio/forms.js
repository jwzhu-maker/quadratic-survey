// Forms that open in the workspace pop-up. uni_modal() runs the one that matches the form's id.
const popupForms = {
  // Edit your own account
  'manage-user'(form) {
    const confirmation = form.find('#confirm-identity');
    const email = form.find('#profile-email');
    const original = email.val();
    // The current password is only needed to change the password or the email address.
    function updateConfirmation() {
      const needed = form.find('#profile-password').val() !== '' || email.val() !== original;
      confirmation.prop('hidden', !needed).find('input').prop('disabled', !needed);
    }
    form.on('input', updateConfirmation);
    updateConfirmation();
    form.on('submit', async function (event) {
      event.preventDefault();
      const error = form.find('[role=alert]').empty();
      const button = $('#uni_modal #submit').prop('disabled', true);
      try {
        const result = Number(await $.post('ajax.php?action=update_user', form.serialize()));
        if (result === 1) {
          location.reload();
          return;
        }
        error.text(
          {
            2: 'This email address is already in use.',
            3: 'The current password is not correct.',
            4: 'Too many attempts. Wait 15 minutes and try again.',
          }[result] || 'Check the account details and try again.'
        );
      } catch {
        error.text('Could not save your account. Please try again.');
      }
      button.prop('disabled', false);
    });
  },

  'copy-question'(form) {
    form.on('submit', async function (event) {
      event.preventDefault();
      const submit = $('#uni_modal #submit').prop('disabled', true);
      try {
        if (!(Number(await $.post('ajax.php?action=copy_question', form.serialize())) > 0)) throw Error();
        location.reload();
      } catch {
        submit.prop('disabled', false);
        alert_toast('Could not copy this question.', 'error');
      }
    });
  },

  // Add or edit a question
  'manage-question'(form) {
    const list = form.find('#option-list');
    const type = form.find('#type').val(form.data('type'));
    const saved = form.data('options');
    let choices = ['', ''];
    let likert = ['Strongly agree', 'Agree', 'Neutral', 'Disagree', 'Strongly disagree'];
    let previous = type.val();
    if (saved.length) {
      if (previous === 'likert_opt') likert = saved;
      else choices = saved;
    }
    function renumber() {
      list.find('input').each(function (i) {
        const label = 'Option ' + (i + 1);
        $(this).attr({ 'aria-label': label, placeholder: label });
      });
      list.find('button').prop('disabled', list.children().length === 1);
    }
    function add(value) {
      const row = $($('#option-template').html()).appendTo(list);
      row
        .find('input')
        .val(value)
        .attr('name', type.val() === 'quadratic_voting' ? 'options[]' : 'label[]');
      row.find('button').on('click', () => {
        row.remove();
        renumber();
      });
      renumber();
    }
    function render() {
      const quadratic = type.val() === 'quadratic_voting';
      form.find('#credits').prop('hidden', !quadratic).find('input').prop('disabled', !quadratic);
      list.empty();
      const text = type.val() === 'textfield_s';
      form.find('#choices').prop('hidden', text);
      if (!text) (type.val() === 'likert_opt' ? likert : choices).forEach((value) => add(value));
      previous = type.val();
    }
    render();
    type.on('change', () => {
      const options = list
        .find('input')
        .map((_, item) => item.value)
        .get();
      if (previous === 'likert_opt') likert = options;
      else if (previous !== 'textfield_s') choices = options;
      render();
    });
    form.find('#add-option').on('click', () => {
      add('');
      list.find('input').last().trigger('focus');
    });
    form.on('submit', async function (event) {
      event.preventDefault();
      if (!this.reportValidity()) return;
      const submit = $('#uni_modal #submit').prop('disabled', true);
      try {
        if ((await $.post('ajax.php?action=save_question', form.serialize())) != 1) throw Error();
        location.reload();
      } catch {
        form.find('[role=alert]').text('Unable to save. Check the question and options.');
        submit.prop('disabled', false);
      }
    });
  },

  // Email personal invitations, a few people per request so that a long list cannot time out.
  'invite-people'(form) {
    const batchSize = 10;
    const submit = $('#uni_modal #submit');
    const status = form.find('[role=status]');
    const error = form.find('[role=alert]');
    const everyone = form.find('#invite-all');
    const visible = () => form.find('.person:not([hidden]) [name="users[]"]:not(:disabled)');

    function updateSelection() {
      const boxes = visible();
      const chosen = form.find('[name="users[]"]:checked').length;
      const shown = boxes.filter(':checked').length;
      everyone.prop({
        checked: shown > 0 && shown === boxes.length,
        indeterminate: shown > 0 && shown < boxes.length,
        disabled: boxes.length === 0,
      });
      submit.prop('disabled', chosen === 0);
      status.text(chosen + ' selected');
    }
    form.find('#invite-search').on('input', function () {
      const query = this.value.trim().toLowerCase();
      form.find('.person').each(function () {
        this.hidden = !this.textContent.toLowerCase().includes(query);
      });
      updateSelection();
    });
    form.on('click', '[data-revoke]', async function () {
      if (!window.confirm('Cancel this personal invitation?')) return;
      this.disabled = true;
      try {
        const result = await $.post('ajax.php?action=revoke_invitation', { id: form.data('survey'), user_id: this.dataset.revoke });
        if (Number(result) !== 1) throw Error();
        this.hidden = true;
        $(this).closest('.person').find('small').text('Revoked');
        $(this).closest('.person').find('input').prop('checked', false);
        updateSelection();
      } catch {
        error.text('Could not cancel the invitation. Reopen this window and try again.');
      }
      this.disabled = false;
    });
    everyone.on('change', function () {
      visible().prop('checked', this.checked);
      updateSelection();
    });
    form.on('change', '[name="users[]"]', updateSelection);
    updateSelection();

    form.on('submit', async function (event) {
      event.preventDefault();
      const users = form
        .find('[name="users[]"]:checked')
        .map((_, box) => box.value)
        .get();
      if (!users.length || (users.length > 1 && !window.confirm('Send invitations to ' + users.length + ' people?'))) return;
      error.empty();
      submit.prop('disabled', true);
      const total = { sent: 0, failed: 0, skipped: 0 };
      try {
        for (let i = 0; i < users.length; i += batchSize) {
          status.text('Sending… ' + i + ' of ' + users.length);
          const result = await $.post('ajax.php?action=send_invitations', {
            id: form.data('survey'),
            users: users.slice(i, i + batchSize),
          });
          if (!result.sent) throw Error();
          for (const [outcome, ids] of Object.entries(result)) {
            total[outcome] += ids.length;
            for (const id of ids) {
              const box = form.find('[name="users[]"][value="' + id + '"]');
              box
                .closest('.person')
                .find('small')
                .text({ sent: 'Invited just now', failed: 'Not sent', skipped: 'Already responded' }[outcome]);
              if (outcome === 'sent') box.closest('.person').find('[data-revoke]').prop('hidden', false);
              if (outcome === 'skipped') box.prop('disabled', true);
              if (outcome !== 'failed') box.prop('checked', false);
            }
          }
          // A batch in which nothing was accepted means the mail server is unavailable.
          if (result.failed.length && !result.sent.length) break;
        }
      } catch {
        error.text('Sending stopped. Check that the survey is still open and try again.');
      }
      updateSelection();
      status.text(total.sent + (total.sent === 1 ? ' invitation sent' : ' invitations sent'));
      if (total.failed) {
        error.text(
          'Some invitations could not be sent, and those people are still selected. ' +
            'Check their addresses and the email settings, then try again.'
        );
      }
    });
  },
};
