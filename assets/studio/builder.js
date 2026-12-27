// Survey builder: add, edit, order and remove questions and sections.

const surveyId = $('.builder').data('survey');
async function changeSurvey(action,data,anchor=''){
  start_load();
  try {
    const result = Number(await $.post('ajax.php?action='+action,data));
    if(!result) throw Error();
    if(action==='get_new_section_id') anchor='section-'+result;
    if(anchor) location.hash=anchor;
    location.reload();
  } catch {
    end_load();
    alert_toast('Change could not be saved. Please try again.', 'error');
    if(action==='action_update_qsort') location.reload();
  }
}
$('#add-section').click(()=>changeSurvey('get_new_section_id',{survey_id:surveyId}));
function saveOrder(section){
  const qid = $('.prompt').map((_,item)=>item.dataset.question).get();
  changeSurvey('action_update_qsort',{qid},section.id);
}
$('.prompts').sortable({
  handle:'.question-label',
  update(){saveOrder(this.closest('section'));}
});
$('[data-move]').click(function(){
  const row = $(this).closest('.prompt');
  if(this.dataset.move==='up') row.prev().before(row);
  else row.next().after(row);
  saveOrder(this.closest('section'));
});
$('[data-tool]').click(async function(){
  const section = this.closest('section');
  const sectionId = section?.dataset.section || 0;
  const questionId = this.closest('.prompt')?.dataset.question || 0;
  const query = '?sid='+surveyId+'&section_id='+sectionId;
  const tool = this.dataset.tool;
  if(tool==='add'||tool==='edit'){
    if(section) history.replaceState(null,'','#'+section.id);
    uni_modal(tool==='add'?'Add question':'Edit question','modal.php'+query+'&name=question&id='+questionId);
  } else if(tool==='copy'){
    uni_modal('Copy to section','modal.php'+query+'&name=copy_question&question_id='+questionId);
  } else if(tool==='rename'){
    const title = await Swal.fire({title:'Section name',input:'text',inputValue:section.querySelector('h3').dataset.title,
      inputAttributes:{maxlength:200},showCancelButton:true,confirmButtonText:'Save',confirmButtonColor:'#484feb'});
    if(title.value?.trim()) changeSurvey('update_section_title',{section_id:sectionId,section_title:title.value},section.id);
  } else {
    const remove = tool==='remove';
    const confirm = await Swal.fire({title:remove?'Delete section and all its questions?':'Delete question?',
      text:'This cannot be undone.',showCancelButton:true,confirmButtonText:'Delete',confirmButtonColor:'#c43451'});
    if(!confirm.value) return;
    if(remove) changeSurvey('delete_section',{section_id:sectionId});
    else changeSurvey('delete_question',{id:questionId},section.id);
  }
});
