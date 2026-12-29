<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('admin');

// ---- CSV export (before any HTML output) ----
if (isset($_GET['export'])) {
    $rows = $pdo->query(
        'SELECT g.complaint_code, g.title, c.category_name, g.status, u.full_name, g.location_text,
                g.latitude, g.longitude, g.created_at, g.updated_at
         FROM grievances g JOIN categories c ON c.category_id = g.category_id
         JOIN users u ON u.user_id = g.user_id ORDER BY g.grievance_id'
    )->fetchAll(PDO::FETCH_NUM);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="grievance-report-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Complaint ID', 'Title', 'Category', 'Status', 'Citizen', 'Location', 'Latitude', 'Longitude', 'Submitted', 'Updated']);
    foreach ($rows as $r) {
        foreach ($r as $i => $cell) {
            // stop spreadsheet formula injection
            if (is_string($cell) && $cell !== '' && strpos('=+-@', $cell[0]) !== false) {
                $r[$i] = "'" . $cell;
            }
        }
        fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

$totals = array_fill_keys(STATUSES, 0);
foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM grievances GROUP BY status')->fetchAll() as $r) {
    $totals[$r['status']] = (int)$r['c'];
}
$grand = array_sum($totals);
$resolvedRate = $grand ? round($totals['Resolved'] / $grand * 100) : 0;
$unresolved = $totals['Submitted'] + $totals['Under Review'] + $totals['In Progress'];

// category x status table
$pivot = [];
foreach ($pdo->query('SELECT category_name FROM categories ORDER BY category_name')->fetchAll() as $r) {
    $pivot[$r['category_name']] = array_fill_keys(STATUSES, 0);
}
foreach ($pdo->query(
    'SELECT c.category_name, g.status, COUNT(*) AS n FROM grievances g
     JOIN categories c ON c.category_id = g.category_id GROUP BY c.category_name, g.status'
)->fetchAll() as $r) {
    $pivot[$r['category_name']][$r['status']] = (int)$r['n'];
}

// last 6 months
$monthly = [];
for ($i = 5; $i >= 0; $i--) {
    $monthly[date('Y-m', strtotime("first day of -$i month"))] = 0;
}
$st = $pdo->query(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS n FROM grievances
     WHERE created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01') GROUP BY m"
);
foreach ($st->fetchAll() as $r) {
    if (isset($monthly[$r['m']])) $monthly[$r['m']] = (int)$r['n'];
}
$maxMonth = max(1, max($monthly));

$pageTitle = 'Reports';
$area = 'admin';
$active = 'reports';
include __DIR__ . '/../includes/header.php';
?>
<div class="stats">
  <div class="stat"><div class="num"><?= $grand ?></div><div class="lbl">Total complaints</div></div>
  <div class="stat s-warn"><div class="num"><?= $unresolved ?></div><div class="lbl">Unresolved</div></div>
  <div class="stat s-ok"><div class="num"><?= $totals['Resolved'] ?></div><div class="lbl">Resolved</div></div>
  <div class="stat"><div class="num"><?= $resolvedRate ?>%</div><div class="lbl">Resolution rate</div></div>
</div>

<div class="card">
  <div class="card-head"><h2>Complaints by category and status</h2>
    <a class="btn btn-secondary btn-sm" href="?export=1">Export CSV</a></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Category</th><?php foreach (STATUSES as $s): ?><th class="num"><?= e($s) ?></th><?php endforeach; ?><th class="num">Total</th></tr></thead>
    <tbody>
    <?php foreach ($pivot as $name => $cnt): ?>
      <tr><td><?= e($name) ?></td>
        <?php foreach (STATUSES as $s): ?><td class="num"><?= $cnt[$s] ?></td><?php endforeach; ?>
        <td class="num"><strong><?= array_sum($cnt) ?></strong></td></tr>
    <?php endforeach; ?>
      <tr><th>All categories</th><?php foreach (STATUSES as $s): ?><th class="num"><?= $totals[$s] ?></th><?php endforeach; ?><th class="num"><?= $grand ?></th></tr>
    </tbody>
  </table></div>
</div>

<div class="card">
  <h2>Complaints by status</h2>
  <?php foreach (STATUSES as $s): ?>
    <div class="bar-row">
      <span><?= e($s) ?></span>
      <div class="bar"><span style="width:<?= $grand ? (int)round($totals[$s] / $grand * 100) : 0 ?>%"></span></div>
      <strong><?= $totals[$s] ?></strong>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <h2>Complaints per month (last 6 months)</h2>
  <?php foreach ($monthly as $m => $n): ?>
    <div class="bar-row">
      <span><?= e(date('M Y', strtotime($m . '-01'))) ?></span>
      <div class="bar"><span style="width:<?= (int)round($n / $maxMonth * 100) ?>%"></span></div>
      <strong><?= $n ?></strong>
    </div>
  <?php endforeach; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
