// Shared by every page: loading indicator, messages and pop-up forms.

function start_load() {
  if (!$('#preloader2').length) $('body').prepend('<div id="preloader2" role="status" aria-label="Loading"></div>');
}
function end_load() {
  $('#preloader2').remove();
}
function alert_toast(message,icon='success') {
  Swal.fire({toast:true,position:'top-end',showConfirmButton:false,timer:5000,icon,titleText:message});
}
// Programmatically opened Bootstrap modals need their own focus restoration.
$('#uni_modal,#survey_link_modal').on('show.bs.modal', function(){
  const opener = document.activeElement;
  $(this).one('hidden.bs.modal', () => {
    if (opener && $(opener).is(':visible')) opener.focus();
    else if ($(opener).closest('.dropdown,.dropup').length) {
      const menu = $(opener).closest('.dropdown,.dropup').find('[data-toggle]');
      (menu.is(':visible') ? menu : $('#toggle-nav')).trigger('focus');
    }
  });
}).on('shown.bs.modal', function(){
  if (this.contains(document.activeElement) && this !== document.activeElement) return;
  $(this).find('input:visible,textarea:visible,select:visible,button:visible').first().trigger('focus');
});
// <button data-modal="modal.php?name=…" data-title="…"> opens a pop-up form.
$(document).on('click', '[data-modal]', function(){
  uni_modal(this.dataset.title, this.dataset.modal);
}).on('click', '[data-print]', () => window.print());
$('#uni_modal #submit').on('click', () => document.querySelector('#uni_modal form')?.requestSubmit());

async function uni_modal(title,url) {
  start_load();
  try {
    const content = await $.get(url);
    $('#uni_modal .modal-title').text(title);
    $('#uni_modal .modal-body').html(content);
    const form = $('#uni_modal form');
    const editable = form.length > 0;
    $('#uni_modal #submit').text(form.data('submit') || 'Save').prop('hidden', !editable).prop('disabled', false);
    $('#uni_modal [data-dismiss]').text(editable ? form.data('close') || 'Cancel' : 'Close');
    if (editable) popupForms[form.attr('id')]?.(form);
    $('#uni_modal').modal({show:true,backdrop:'static'});
  } catch {
    alert_toast('Unable to open this form. Please try again.','error');
  } finally { end_load(); }
}
