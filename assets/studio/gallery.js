// Survey cards: grid or list view, search and status filter.

$('.views button').on('click',function(){
  $('.views button').attr('aria-pressed','false');
  $(this).attr('aria-pressed','true');
  $('#gallery').toggleClass('rows',$(this).index()===1);
});
function filterSurveys(){
  const query = ($('#query').val() || '').trim().toLowerCase();
  const status = $('#status-filter').val();
  let count = 0;
  $('.tile').each(function(){
    this.hidden = (status && this.dataset.status !== status) ||
      !(this.querySelector('.summary :is(h2,h3)').textContent+' '+this.dataset.search).toLowerCase().includes(query);
    if(!this.hidden) count++;
  });
  $('.empty').prop('hidden',count>0);
}
$('#query,#status-filter').on('input change',filterSurveys);
filterSurveys();
