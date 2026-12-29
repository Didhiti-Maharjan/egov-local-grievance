<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('admin');

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';
    $uid = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

    if ($action === 'toggle' || $action === 'role') {
        if ($uid === (int)$user['user_id']) {
            flash_set('error', 'You cannot change your own account.');
        } else {
            $st = $pdo->prepare('SELECT user_id, is_active, role FROM users WHERE user_id = ?');
            $st->execute([$uid]);
            $t = $st->fetch();
            if (!$t) {
                flash_set('error', 'User not found.');
            } elseif ($action === 'toggle') {
                $pdo->prepare('UPDATE users SET is_active = ? WHERE user_id = ?')->execute([$t['is_active'] ? 0 : 1, $uid]);
                flash_set('success', $t['is_active'] ? 'Account deactivated.' : 'Account activated.');
            } else {
                $newRole = $t['role'] === 'admin' ? 'citizen' : 'admin';
                $pdo->prepare('UPDATE users SET role = ? WHERE user_id = ?')->execute([$newRole, $uid]);
                flash_set('success', $newRole === 'admin' ? 'Administrative access granted.' : 'Administrative access removed.');
            }
        }
        redirect('admin/users.php');
    }

    if ($action === 'create_admin') {
        $name  = trim(isset($_POST['full_name']) ? (string)$_POST['full_name'] : '');
        $email = strtolower(trim(isset($_POST['email']) ? (string)$_POST['email'] : ''));
        $pass  = isset($_POST['password']) ? (string)$_POST['password'] : '';
        if ($name === '' || strlen($name) > 100) $errors[] = 'Enter the staff member\'s full name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) $errors[] = 'Enter a valid email address.';
        if (strlen($pass) < 8) $errors[] = 'Password must be at least 8 characters.';
        if (!$errors) {
            $st = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
            $st->execute([$email]);
            if ($st->fetch()) $errors[] = 'An account with this email already exists.';
        }
        if (!$errors) {
            $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, 'admin')")
                ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
            flash_set('success', 'Administrator account created.');
            redirect('admin/users.php');
        }
    }
}

$q = trim(isset($_GET['q']) ? (string)$_GET['q'] : '');
$role = isset($_GET['role']) ? (string)$_GET['role'] : '';
$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(full_name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($role === 'citizen' || $role === 'admin') { $where[] = 'role = ?'; $params[] = $role; } else { $role = ''; }
$sql = 'SELECT user_id, full_name, email, phone, role, is_active, created_at FROM users'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY user_id DESC LIMIT 200';
$st = $pdo->prepare($sql);
$st->execute($params);
$users = $st->fetchAll();

$pageTitle = 'Users';
$area = 'admin';
$active = 'users';
include __DIR__ . '/../includes/header.php';
?>
<?php if ($errors): ?><div class="alert alert-error"><ul><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div><?php endif; ?>
<form method="get" class="card filters">
  <div><label for="q">Search</label><input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, email or phone"></div>
  <div><label for="role">Role</label>
    <select id="role" name="role"><option value="">All</option>
      <option value="citizen" <?= $role === 'citizen' ? 'selected' : '' ?>>Citizens</option>
      <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Administrators</option></select></div>
  <div style="flex:0"><button class="btn btn-primary" type="submit">Search</button></div>
</form>

<div class="card">
  <div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th><th>Registered</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): $self = ((int)$u['user_id'] === (int)$user['user_id']); ?>
      <tr>
        <td><?= e($u['full_name']) ?><?= $self ? ' <span class="muted">(you)</span>' : '' ?></td>
        <td><?= e($u['email']) ?></td>
        <td><?= e($u['phone']) ?></td>
        <td><?= e(ucfirst($u['role'])) ?></td>
        <td><span class="badge <?= $u['is_active'] ? 'badge-active' : 'badge-inactive' ?>"><?= $u['is_active'] ? 'Active' : 'Inactive' ?></span></td>
        <td><?= e(fmt_date($u['created_at'])) ?></td>
        <td>
          <?php if ($self): ?><span class="muted">-</span><?php else: ?>
          <div class="actions">
            <form method="post" class="inline" data-confirm="<?= $u['is_active'] ? 'Deactivate this account? The user will no longer be able to log in.' : 'Activate this account?' ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
              <button class="btn btn-sm <?= $u['is_active'] ? 'btn-danger' : 'btn-secondary' ?>" type="submit"><?= $u['is_active'] ? 'Deactivate' : 'Activate' ?></button>
            </form>
            <form method="post" class="inline" data-confirm="<?= $u['role'] === 'admin' ? 'Remove administrative access from this user?' : 'Give this user full administrative access?' ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
              <button class="btn btn-sm btn-light" type="submit"><?= $u['role'] === 'admin' ? 'Remove admin' : 'Make admin' ?></button>
            </form>
          </div>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="7" class="muted">No users found.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>

<div class="card" style="max-width:640px">
  <h3>Add a ward office administrator</h3>
  <form method="post" action="">
    <?= csrf_field() ?><input type="hidden" name="action" value="create_admin">
    <div class="form-group"><label for="full_name">Full name</label><input type="text" id="full_name" name="full_name" maxlength="100" required></div>
    <div class="form-row">
      <div class="form-group"><label for="a_email">Email</label><input type="email" id="a_email" name="email" maxlength="150" required></div>
      <div class="form-group"><label for="a_pass">Temporary password</label><input type="password" id="a_pass" name="password" minlength="8" required></div>
    </div>
    <button class="btn btn-primary" type="submit">Create Administrator</button>
  </form>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
