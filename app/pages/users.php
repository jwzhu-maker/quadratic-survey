<?php
require_once __DIR__ . '/../lib/security.php';
require_admin();
require_once __DIR__ . '/../lib/database.php';
require_once __DIR__ . '/../lib/ui.php';
$people = $conn->query('SELECT id,firstname,middlename,lastname,contact,type,email FROM users ORDER BY lastname,firstname');
?>
<div class="card members">
  <div class="card-body">
    <div class="member-tools">
      <div class="field"><?= icon('search') ?><input type="search" id="member-search" class="form-control" placeholder="Search users…" aria-label="Search users"></div>
      <select class="custom-select" id="member-role" aria-label="Filter users by role">
        <option value="">All roles</option>
        <?php foreach (USER_ROLES as $role): ?><option><?= $role ?></option><?php endforeach ?>
      </select>
    </div>
    <table class="table" id="list">
      <thead><tr><th>Name</th><th>Contact</th><th>Role</th><th>Email</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($people as $person):
          $name = implode(' ',array_filter([$person['firstname'],$person['middlename'],$person['lastname']]));
          $uid=(int)$person['id'];
        ?>
          <tr data-id="<?= $uid ?>">
            <td><button class="view-user"><?= e($name) ?></button></td>
            <td><?= e($person['contact']) ?></td>
            <td><span class="role"><?= e(USER_ROLES[$person['type']]??'') ?></span></td>
            <td><?= e($person['email']) ?></td>
            <td>
              <div class="actions">
                <a class="quiet" href="index.php?page=user_edit&amp;id=<?= $uid ?>" title="Edit" aria-label="Edit <?= e($name) ?>"><?= icon('pencil') ?></a>
                <?php if ($uid!==(int)$_SESSION['login_id']): ?>
                  <button class="quiet delete-user" title="Delete" aria-label="Delete <?= e($name) ?>"><?= icon('trash-2') ?></button>
                <?php endif ?>
              </div>
            </td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
</div>
