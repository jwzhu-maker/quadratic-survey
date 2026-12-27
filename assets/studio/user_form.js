// Add and edit users.

$('#type').on('change',function(){
  $('#permissions').text(this.disabled ? 'You cannot change your own administrator role.' :
    this.value === '1' ? 'Can manage users, build surveys and access all reports.' :
    'Can take surveys and manage their own profile.');
}).trigger('change');

$('#manage_user').on('submit',async function(event){
  event.preventDefault();
  const error = $('#user-error').empty();
  if (this.password.value !== this.cpass.value) {
    error.text('The passwords do not match. Please enter the same password in both fields.');
    this.cpass.focus();
    return;
  }
  const submit = $(this).find(':submit').prop('disabled',true);
  try {
    const result = await $.post('ajax.php?action=save_user',$(this).serialize());
    if (result == 1) {
      location.replace('index.php?page=users');
      return;
    }
    error.text({
      2: 'This email address is already in use.',
      3: 'Enter your current password to change your email or password.',
      4: 'Too many attempts. Wait 15 minutes and try again.',
    }[result] || 'Check the account details and try again.');
  } catch {
    error.text('Could not save the account. Please try again.');
  }
  submit.prop('disabled',false);
});
