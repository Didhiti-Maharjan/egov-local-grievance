<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('admin');

$q      = trim(isset($_GET['q']) ? (string)$_GET['q'] : '');
$cat    = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$status = isset($_GET['status']) ? (string)$_GET['status'] : '';
$from   = isset($_GET['from']) ? (string)$_GET['from'] : '';
$to     = isset($_GET['to']) ? (string)$_GET['to'] : '';
$page   = max(1, isset($_GET['page']) ? (int)$_GET['page'] : 1);
$perPage = 15;

$where = [];
$params = [];
if ($q !== '') { $where[] = 'g.complaint_code LIKE ?'; $params[] = '%' . $q . '%'; }
if ($cat > 0)  { $where[] = 'g.category_id = ?'; $params[] = $cat; }
if ($status === 'open') {
    $where[] = "g.status IN ('Submitted','Under Review','In Progress')";
} elseif (in_array($status, STATUSES, true)) {
    $where[] = 'g.status = ?'; $params[] = $status;
} else {
    $status = '';
}
if ($from !== '' && valid_date($from)) { $where[] = 'DATE(g.created_at) >= ?'; $params[] = $from; } else { $from = ''; }
if ($to !== '' && valid_date($to))     { $where[] = 'DATE(g.created_at) <= ?'; $params[] = $to; } else { $to = ''; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare("SELECT COUNT(*) FROM grievances g $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$st = $pdo->prepare(
    "SELECT g.grievance_id, g.complaint_code, g.title, g.status, g.created_at, g.latitude, c.category_name, u.full_name
     FROM grievances g JOIN categories c ON c.category_id = g.category_id
     JOIN users u ON u.user_id = g.user_id
     $whereSql ORDER BY g.grievance_id DESC LIMIT $perPage OFFSET $offset"
);
$st->execute($params);
$rows = $st->fetchAll();
$cats = $pdo->query('SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();

$qs = $_GET;
unset($qs['page']);

$pageTitle = 'Grievances';
$area = 'admin';
$active = 'grievances';
include __DIR__ . '/../includes/header.php';
?>
<form method="get" class="card filters">
  <div><label for="q">Complaint ID</label><input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="e.g. WG-2026-00001"></div>
  <div><label for="category">Category</label>
    <select id="category" name="category"><option value="0">All</option>
      <?php foreach ($cats as $c): ?><option value="<?= (int)$c['category_id'] ?>" <?= $cat === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option><?php endforeach; ?>
    </select></div>
  <div><label for="status">Status</label>
    <select id="status" name="status"><option value="">All</option>
      <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Unresolved (open)</option>
      <?php foreach (STATUSES as $s): ?><option <?= $s === $status ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
    </select></div>
  <div><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div style="flex:0;white-space:nowrap">
    <button class="btn btn-primary" type="submit">Filter</button>
    <a class="btn btn-light" href="grievances.php">Reset</a></div>
</form>

<div class="card">
  <p class="muted"><?= $total ?> complaint(s) found</p>
  <?php if (!$rows): ?><p>No complaints match the filters.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>ID</th><th>Title</th><th>Citizen</th><th>Category</th><th>Status</th><th>Map</th><th>Submitted</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['complaint_code']) ?></td>
        <td><?= e($r['title']) ?></td>
        <td><?= e($r['full_name']) ?></td>
        <td><?= e($r['category_name']) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><?= $r['latitude'] !== null ? 'Yes' : '<span class="muted">No</span>' ?></td>
        <td><?= e(fmt_date($r['created_at'])) ?></td>
        <td><a class="btn btn-secondary btn-sm" href="view-grievance.php?id=<?= (int)$r['grievance_id'] ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($pages > 1): ?>
  <div class="pagination">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
      <?php if ($i === $page): ?><span class="cur"><?= $i ?></span>
      <?php else: ?><a href="?<?= e(http_build_query($qs + ['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
