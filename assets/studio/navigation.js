// Sidebar, mobile navigation and the search shortcut.

$(function(){
  const mobile = matchMedia('(max-width: 960px)');
  const toggle = document.querySelector('#toggle-nav');
  const close = document.querySelector('#close-nav');
  function setNavigation(open, moveFocus = true) {
    document.body.classList.toggle('toggle-rail', mobile.matches ? open : !open);
    toggle.setAttribute('aria-expanded', String(open));
    document.querySelectorAll('.desk,.top,.skip').forEach(el => el.inert = open && mobile.matches);
    if (moveFocus) (open && mobile.matches ? close : toggle).focus();
  }
  setNavigation(!mobile.matches, false);
  mobile.addEventListener('change', () => setNavigation(!mobile.matches, false));
  toggle.onclick = () => setNavigation(toggle.getAttribute('aria-expanded') !== 'true');
  $('#close-nav,.veil').click(() => setNavigation(false));
  $(document).on('show.bs.modal', () => {
    if (mobile.matches && document.body.classList.contains('toggle-rail')) setNavigation(false);
  });
  document.addEventListener('keydown', event => {
    if (document.querySelector('.modal.show,.swal2-container')) return;
    if (event.key === 'Escape' && mobile.matches && document.body.classList.contains('toggle-rail')) {
      setNavigation(false);
    }
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
      event.preventDefault();
      if (mobile.matches) setNavigation(false, false);
      $('.finder input[name=q]').trigger('focus');
    }
  });
});
