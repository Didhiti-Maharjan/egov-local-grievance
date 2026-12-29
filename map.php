<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('admin');

$status = isset($_GET['status']) ? (string)$_GET['status'] : '';
$cat    = isset($_GET['category']) ? (int)$_GET['category'] : 0;

$where = ['g.latitude IS NOT NULL', 'g.longitude IS NOT NULL'];
$params = [];
if ($status === 'open') {
    $where[] = "g.status IN ('Submitted','Under Review','In Progress')";
} elseif (in_array($status, STATUSES, true)) {
    $where[] = 'g.status = ?'; $params[] = $status;
} else {
    $status = '';
}
if ($cat > 0) { $where[] = 'g.category_id = ?'; $params[] = $cat; }

$st = $pdo->prepare(
    'SELECT g.grievance_id, g.complaint_code, g.title, g.status, g.latitude, g.longitude, c.category_name
     FROM grievances g JOIN categories c ON c.category_id = g.category_id
     WHERE ' . implode(' AND ', $where) . ' ORDER BY g.grievance_id DESC LIMIT 1000'
);
$st->execute($params);
$items = [];
foreach ($st->fetchAll() as $r) {
    $items[] = [
        'code' => $r['complaint_code'], 'title' => $r['title'], 'status' => $r['status'],
        'category' => $r['category_name'], 'lat' => (float)$r['latitude'], 'lng' => (float)$r['longitude'],
        'url' => BASE_URL . '/admin/view-grievance.php?id=' . (int)$r['grievance_id'],
    ];
}

// areas with repeated complaints: group coordinates rounded to ~100 m
$hs = $pdo->prepare(
    'SELECT ROUND(g.latitude, 3) AS la, ROUND(g.longitude, 3) AS lo, COUNT(*) AS n,
            GROUP_CONCAT(DISTINCT c.category_name ORDER BY c.category_name SEPARATOR ", ") AS cats,
            MIN(g.location_text) AS place
     FROM grievances g JOIN categories c ON c.category_id = g.category_id
     WHERE ' . implode(' AND ', $where) . '
     GROUP BY la, lo HAVING n >= 2 ORDER BY n DESC LIMIT 10'
);
$hs->execute($params);
$hotspots = $hs->fetchAll();

$cats = $pdo->query('SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();
$colors = ['Submitted' => '#6b7785', 'Under Review' => '#b7791f', 'In Progress' => '#2c5f8a', 'Resolved' => '#2f7d4f', 'Rejected' => '#b04a4a'];

$pageTitle = 'Map View';
$area = 'admin';
$active = 'map';
$needMap = true;
$pageScript = 'initOverviewMap(' . json_encode($items, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');';
include __DIR__ . '/../includes/header.php';
?>
<form method="get" class="card filters">
  <div><label for="status">Status</label>
    <select id="status" name="status"><option value="">All</option>
      <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Unresolved (open)</option>
      <?php foreach (STATUSES as $s): ?><option <?= $s === $status ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
    </select></div>
  <div><label for="category">Category</label>
    <select id="category" name="category"><option value="0">All</option>
      <?php foreach ($cats as $c): ?><option value="<?= (int)$c['category_id'] ?>" <?= $cat === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option><?php endforeach; ?>
    </select></div>
  <div style="flex:0"><button class="btn btn-primary" type="submit">Apply</button></div>
</form>

<div class="card">
  <p class="muted"><?= count($items) ?> complaint(s) with a map location. Click a marker for details.</p>
  <div class="legend">
    <?php foreach ($colors as $s => $col): ?><span><span class="dot" style="background:<?= e($col) ?>"></span><?= e($s) ?></span><?php endforeach; ?>
  </div>
  <div id="map" class="map" style="height:460px"></div>
</div>

<div class="card">
  <h3>Areas with repeated complaints</h3>
  <?php if (!$hotspots): ?><p class="muted">No locations with two or more complaints within about 100 m.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Approx. location</th><th>Place note</th><th>Categories</th><th class="num">Complaints</th></tr></thead>
    <tbody>
    <?php foreach ($hotspots as $h): ?>
      <tr>
        <td><?= e($h['la']) ?>, <?= e($h['lo']) ?></td>
        <td><?= e($h['place']) ?></td>
        <td><?= e($h['cats']) ?></td>
        <td class="num"><strong><?= (int)$h['n'] ?></strong></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
