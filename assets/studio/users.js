// The Users table.

$(function(){
  const table = $('#list').DataTable({
    dom:'tip',language:{emptyTable:'No users yet',zeroRecords:'No matching users'},
    columnDefs:[{targets:4,orderable:false,searchable:false}]
  });
  $('#member-search').on('input',function(){table.search(this.value).draw();});
  $('#member-role').on('change',function(){table.column(2).search(this.value).draw();});
  $('#list').on('click','.view-user',function(){
    uni_modal('User details','modal.php?name=user&id='+this.closest('tr').dataset.id);
  }).on('click','.delete-user',async function(){
    const email = this.closest('tr').cells[3].textContent;
    const decision = await Swal.fire({title:'Delete this user?',text:'Deleting '+email+' cannot be undone.',
      confirmButtonText:'Delete',confirmButtonColor:'#c43451',showCancelButton:true});
    if(!decision.value) return;
    try {
      if(await $.post('ajax.php?action=delete_user',{id:this.closest('tr').dataset.id})!=1) throw Error();
      location.reload();
    } catch {alert_toast('Could not delete this user.', 'error');}
  });
});
