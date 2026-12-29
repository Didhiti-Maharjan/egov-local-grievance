<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/grievance_view.php';
$user = require_role('admin');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

function load_grievance($pdo, $id) {
    $st = $pdo->prepare(
        'SELECT g.*, c.category_name, u.full_name, u.email, u.phone
         FROM grievances g JOIN categories c ON c.category_id = g.category_id
         JOIN users u ON u.user_id = g.user_id
         WHERE g.grievance_id = ?'
    );
    $st->execute([$id]);
    return $st->fetch();
}

$g = load_grievance($pdo, $id);
$pageTitle = 'Complaint Details';
$area = 'admin';
$active = 'grievances';

if (!$g) {
    http_response_code(404);
    include __DIR__ . '/../includes/header.php';
    echo '<div class="card"><h2>Complaint not found</h2><a href="grievances.php">Back to grievances</a></div>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $newStatus = isset($_POST['status']) ? (string)$_POST['status'] : '';
    $remarks = trim(isset($_POST['remarks']) ? (string)$_POST['remarks'] : '');

    if (!in_array($newStatus, STATUSES, true)) {
        $errors[] = 'Select a valid status.';
    } elseif ($newStatus === 'Rejected' && $remarks === '') {
        $errors[] = 'A reason is required when rejecting a complaint.';
    } elseif (strlen($remarks) > 1000) {
        $errors[] = 'Remarks must be 1000 characters or fewer.';
    } elseif ($newStatus === $g['status'] && $remarks === '') {
        $errors[] = 'Change the status or add a remark.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE grievances SET status = ? WHERE grievance_id = ?')->execute([$newStatus, $id]);
            $pdo->prepare('INSERT INTO grievance_updates (grievance_id, updated_by, status, remarks) VALUES (?, ?, ?, ?)')
                ->execute([$id, $user['user_id'], $newStatus, $remarks !== '' ? $remarks : null]);
            $pdo->commit();
            flash_set('success', 'Complaint updated.');
            redirect('admin/view-grievance.php?id=' . $id);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Update grievance failed: ' . $ex->getMessage());
            $errors[] = 'Could not save the update. Please try again.';
        }
    }
}

$history = fetch_history($pdo, $g['grievance_id']);
if ($g['latitude'] !== null) {
    $needMap = true;
    $pageScript = 'initViewMap(' . (float)$g['latitude'] . ',' . (float)$g['longitude'] . ');';
}
include __DIR__ . '/../includes/header.php';
?>
<p><a href="grievances.php">&larr; Back to grievances</a></p>

<div class="card">
  <h3>Update status / add remarks</h3>
  <?php if ($errors): ?><div class="alert alert-error"><ul><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div><?php endif; ?>
  <form method="post" action="">
    <?= csrf_field() ?>
    <div class="form-row">
      <div class="form-group"><label for="statusSelect">Status</label>
        <select id="statusSelect" name="status">
          <?php foreach (STATUSES as $s): ?><option <?= $s === $g['status'] ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <div class="form-group"><label for="remarks">Remarks for the citizen</label>
      <textarea id="remarks" name="remarks" maxlength="1000"></textarea>
      <p class="hint">Required when rejecting a complaint. Visible to the citizen.</p></div>
    <button class="btn btn-primary" type="submit">Save Update</button>
  </form>
</div>

<?php render_grievance($g, $history, true); ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
