<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('admin');

$counts = array_fill_keys(STATUSES, 0);
foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM grievances GROUP BY status')->fetchAll() as $r) {
    $counts[$r['status']] = (int)$r['c'];
}
$total = array_sum($counts);
$pending = $counts['Submitted'] + $counts['Under Review'];

$byCat = $pdo->query(
    'SELECT c.category_name, COUNT(g.grievance_id) AS n
     FROM categories c LEFT JOIN grievances g ON g.category_id = c.category_id
     GROUP BY c.category_id, c.category_name HAVING n > 0 ORDER BY n DESC'
)->fetchAll();
$maxCat = 1;
foreach ($byCat as $r) { $maxCat = max($maxCat, (int)$r['n']); }

$recent = $pdo->query(
    'SELECT g.grievance_id, g.complaint_code, g.title, g.status, g.created_at, c.category_name, u.full_name
     FROM grievances g JOIN categories c ON c.category_id = g.category_id
     JOIN users u ON u.user_id = g.user_id
     ORDER BY g.grievance_id DESC LIMIT 8'
)->fetchAll();

$pageTitle = 'Dashboard';
$area = 'admin';
$active = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>
<div class="stats">
  <div class="stat"><div class="num"><?= $total ?></div><div class="lbl">Total complaints</div></div>
  <div class="stat s-warn"><div class="num"><?= $pending ?></div><div class="lbl">Pending (new + under review)</div></div>
  <div class="stat"><div class="num"><?= $counts['In Progress'] ?></div><div class="lbl">In progress</div></div>
  <div class="stat s-ok"><div class="num"><?= $counts['Resolved'] ?></div><div class="lbl">Resolved</div></div>
  <div class="stat s-bad"><div class="num"><?= $counts['Rejected'] ?></div><div class="lbl">Rejected</div></div>
</div>

<div class="card">
  <div class="card-head"><h2>Recently submitted</h2>
    <a class="btn btn-secondary btn-sm" href="grievances.php?status=open">Review unresolved</a></div>
  <?php if (!$recent): ?><p class="muted">No complaints yet.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>ID</th><th>Title</th><th>Citizen</th><th>Category</th><th>Status</th><th>Submitted</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $r): ?>
      <tr>
        <td><a href="view-grievance.php?id=<?= (int)$r['grievance_id'] ?>"><?= e($r['complaint_code']) ?></a></td>
        <td><?= e($r['title']) ?></td>
        <td><?= e($r['full_name']) ?></td>
        <td><?= e($r['category_name']) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><?= e(fmt_date($r['created_at'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Complaints by category</h2>
  <?php if (!$byCat): ?><p class="muted">No data yet.</p><?php endif; ?>
  <?php foreach ($byCat as $r): ?>
    <div class="bar-row">
      <span><?= e($r['category_name']) ?></span>
      <div class="bar"><span style="width:<?= (int)round($r['n'] / $maxCat * 100) ?>%"></span></div>
      <strong><?= (int)$r['n'] ?></strong>
    </div>
  <?php endforeach; ?>
  <p><a href="reports.php">Full reports</a> &middot; <a href="map.php">Open map view</a></p>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
