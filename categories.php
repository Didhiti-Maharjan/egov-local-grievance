<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('admin');

$errors = [];
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';
    $cid = isset($_POST['category_id']) ? (int)$_POST['category_id'] : 0;
    $name = trim(isset($_POST['category_name']) ? (string)$_POST['category_name'] : '');
    $desc = trim(isset($_POST['description']) ? (string)$_POST['description'] : '');

    if ($action === 'add' || $action === 'edit') {
        if ($name === '' || strlen($name) > 100) $errors[] = 'Enter a category name (up to 100 characters).';
        if (strlen($desc) > 255) $errors[] = 'Description is too long.';
        if (!$errors) {
            $st = $pdo->prepare('SELECT category_id FROM categories WHERE category_name = ? AND category_id <> ?');
            $st->execute([$name, $action === 'edit' ? $cid : 0]);
            if ($st->fetch()) $errors[] = 'A category with this name already exists.';
        }
        if (!$errors) {
            if ($action === 'add') {
                $pdo->prepare('INSERT INTO categories (category_name, description) VALUES (?, ?)')
                    ->execute([$name, $desc !== '' ? $desc : null]);
                flash_set('success', 'Category added.');
            } else {
                $pdo->prepare('UPDATE categories SET category_name = ?, description = ? WHERE category_id = ?')
                    ->execute([$name, $desc !== '' ? $desc : null, $cid]);
                flash_set('success', 'Category updated.');
            }
            redirect('admin/categories.php');
        }
        if ($action === 'edit') $editId = $cid;
    } elseif ($action === 'toggle') {
        $st = $pdo->prepare('SELECT is_active FROM categories WHERE category_id = ?');
        $st->execute([$cid]);
        $row = $st->fetch();
        if ($row) {
            $pdo->prepare('UPDATE categories SET is_active = ? WHERE category_id = ?')->execute([$row['is_active'] ? 0 : 1, $cid]);
            flash_set('success', $row['is_active'] ? 'Category disabled. Existing complaints keep it.' : 'Category enabled.');
        }
        redirect('admin/categories.php');
    }
}

$cats = $pdo->query(
    'SELECT c.*, (SELECT COUNT(*) FROM grievances g WHERE g.category_id = c.category_id) AS n
     FROM categories c ORDER BY c.category_name'
)->fetchAll();

$pageTitle = 'Categories';
$area = 'admin';
$active = 'categories';
include __DIR__ . '/../includes/header.php';
?>
<?php if ($errors): ?><div class="alert alert-error"><ul><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div><?php endif; ?>

<div class="card">
  <h3>Add a category</h3>
  <form method="post" action="" class="filters">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div><label for="new_name">Name</label><input type="text" id="new_name" name="category_name" maxlength="100" required></div>
    <div style="flex:2"><label for="new_desc">Description</label><input type="text" id="new_desc" name="description" maxlength="255"></div>
    <div style="flex:0"><button class="btn btn-primary" type="submit">Add</button></div>
  </form>
</div>

<div class="card">
  <div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Description</th><th class="num">Complaints</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($cats as $c): ?>
      <?php if ($editId === (int)$c['category_id']): ?>
      <tr>
        <td colspan="5">
          <form method="post" action="" class="filters" style="margin:0">
            <?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">
            <div><label>Name</label><input type="text" name="category_name" maxlength="100" value="<?= e($c['category_name']) ?>" required></div>
            <div style="flex:2"><label>Description</label><input type="text" name="description" maxlength="255" value="<?= e($c['description']) ?>"></div>
            <div style="flex:0;white-space:nowrap"><button class="btn btn-primary" type="submit">Save</button> <a class="btn btn-light" href="categories.php">Cancel</a></div>
          </form>
        </td>
      </tr>
      <?php else: ?>
      <tr>
        <td><?= e($c['category_name']) ?></td>
        <td><?= e($c['description']) ?></td>
        <td class="num"><?= (int)$c['n'] ?></td>
        <td><span class="badge <?= $c['is_active'] ? 'badge-active' : 'badge-inactive' ?>"><?= $c['is_active'] ? 'Active' : 'Disabled' ?></span></td>
        <td><div class="actions">
          <a class="btn btn-secondary btn-sm" href="?edit=<?= (int)$c['category_id'] ?>">Edit</a>
          <form method="post" class="inline" data-confirm="<?= $c['is_active'] ? 'Disable this category? Citizens will no longer be able to choose it.' : 'Enable this category?' ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">
            <button class="btn btn-sm <?= $c['is_active'] ? 'btn-danger' : 'btn-light' ?>" type="submit"><?= $c['is_active'] ? 'Disable' : 'Enable' ?></button>
          </form>
        </div></td>
      </tr>
      <?php endif; ?>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
