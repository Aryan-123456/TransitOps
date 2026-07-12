<?php
// ============================================================
// TransitOps — Maintenance Logs
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/rules.php';
require_once __DIR__ . '/../includes/helpers.php';

$pageTitle  = 'Maintenance';
$currentNav = 'maintenance';

requireRole(['FleetManager', 'FinancialAnalyst']);
$canEdit = isFleetManager();

// ---- Handle POST ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
    $action = postStr('action');

    if ($action === 'open' && $canEdit) {
        $vehicleId   = postInt('vehicle_id');
        $description = postStr('description');
        $cost        = postFloat('cost');

        $result = openMaintenance($vehicleId, $description, $cost);
        flashSet($result['ok'] ? 'success' : 'error', $result['reason']);
        header('Location: maintenance.php');
        exit;
    }
}

// ---- Fetch vehicles eligible to open maintenance ----
$maintVehicles = DB::all(
    "SELECT id, reg_number, name, status FROM vehicles
     WHERE status IN ('Available','In Shop') ORDER BY reg_number"
);

// ---- Open logs ----
$openLogs = DB::all("
    SELECT ml.*, v.reg_number, v.name AS vname
    FROM maintenance_logs ml
    JOIN vehicles v ON v.id = ml.vehicle_id
    WHERE ml.status = 'Open'
    ORDER BY ml.created_at DESC
");

// ---- Closed logs (last 30) ----
$showClosed = isset($_GET['history']);
$closedLogs = [];
if ($showClosed) {
    $closedLogs = DB::all("
        SELECT ml.*, v.reg_number, v.name AS vname
        FROM maintenance_logs ml
        JOIN vehicles v ON v.id = ml.vehicle_id
        WHERE ml.status = 'Closed'
        ORDER BY ml.closed_at DESC
        LIMIT 50
    ");
}

$csrf = generateCsrfToken();
include __DIR__ . '/../includes/layout_header.php';
?>
<script>window.API_URL = '<?= BASE_URL ?>';</script>

<div class="two-col">

  <!-- Open maintenance form -->
  <?php if ($canEdit): ?>
  <div class="card">
    <div class="card-header">
      <div class="card-title">Open New Maintenance</div>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="open">
      <div class="form-group" style="margin-bottom:14px">
        <label>Vehicle *</label>
        <select name="vehicle_id" required>
          <option value="">Select vehicle…</option>
          <?php foreach ($maintVehicles as $v): ?>
          <option value="<?= $v['id'] ?>">
            <?= clean($v['reg_number']) ?> — <?= clean($v['name']) ?>
            (<?= clean($v['status']) ?>)
          </option>
          <?php endforeach; ?>
        </select>
        <div class="form-hint">On-Trip vehicles are excluded (cannot send in-use vehicle to shop)</div>
      </div>
      <div class="form-group" style="margin-bottom:14px">
        <label>Description *</label>
        <textarea name="description" placeholder="e.g. Engine oil change, brake pad replacement…" required></textarea>
      </div>
      <div class="form-group" style="margin-bottom:20px">
        <label>Estimated Cost (₹)</label>
        <input type="number" name="cost" placeholder="5000" min="0" step="0.01" value="0">
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%">Open Maintenance</button>
    </form>
  </div>
  <?php else: ?>
  <div class="card" style="display:flex;align-items:center;justify-content:center;color:var(--text-muted);min-height:120px;font-size:12.5px">
    Only Fleet Managers and Safety Officers can open maintenance.
  </div>
  <?php endif; ?>

  <!-- Summary stats -->
  <div style="display:flex;flex-direction:column;gap:var(--sp-4)">
    <?php
    $totalOpen   = count($openLogs);
    $totalOpenCost = array_sum(array_column($openLogs, 'cost'));
    $totalMaint  = DB::one("SELECT COALESCE(SUM(cost),0) AS s FROM maintenance_logs WHERE status='Closed'")['s'] ?? 0;
    ?>
    <div class="kpi-card">
      <div class="kpi-icon">🔧</div>
      <div class="kpi-value"><?= $totalOpen ?></div>
      <div class="kpi-label">Open Logs</div>
      <div class="kpi-sub"><?= money($totalOpenCost) ?> estimated</div>
    </div>
    <div class="kpi-card">
      <div class="kpi-icon">✅</div>
      <div class="kpi-value"><?= money((float)$totalMaint) ?></div>
      <div class="kpi-label">Total Closed Cost</div>
      <div class="kpi-sub">All completed maintenance</div>
    </div>
  </div>
</div>

<!-- Open Logs Table -->
<div class="section-header mt-6">
  <div class="section-title">Open Maintenance Logs</div>
</div>
<div class="card" style="padding:0">
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Vehicle</th><th>Description</th><th>Cost</th><th>Opened</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($openLogs)): ?>
        <tr><td colspan="5" class="empty-state">
          <div class="empty-state-icon">✅</div>No open maintenance logs.
        </td></tr>
        <?php else: ?>
        <?php foreach ($openLogs as $log): ?>
        <tr>
          <td class="td-primary">
            <?= clean($log['reg_number']) ?>
            <div class="text-muted text-sm"><?= clean($log['vname']) ?></div>
          </td>
          <td><?= clean($log['description']) ?></td>
          <td><?= money((float)$log['cost']) ?></td>
          <td class="text-muted text-sm"><?= dateTime($log['created_at']) ?></td>
          <td>
            <?php if ($canEdit): ?>
            <button class="btn btn-xs btn-green" onclick="closeMaintenance(<?= $log['id'] ?>, this)">
              Close
            </button>
            <?php else: ?>
            <span class="badge badge-red">Open</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- History toggle -->
<div class="section-header mt-6">
  <div class="section-title">Maintenance History</div>
  <a href="?history=<?= $showClosed ? '0' : '1' ?>" class="btn btn-sm btn-ghost">
    <?= $showClosed ? 'Hide History' : 'Show History' ?>
  </a>
</div>

<?php if ($showClosed): ?>
<div class="card" style="padding:0">
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Vehicle</th><th>Description</th><th>Cost</th><th>Opened</th><th>Closed</th></tr>
      </thead>
      <tbody>
        <?php if (empty($closedLogs)): ?>
        <tr><td colspan="5" class="empty-state">No closed maintenance logs.</td></tr>
        <?php else: ?>
        <?php foreach ($closedLogs as $log): ?>
        <tr>
          <td class="td-primary"><?= clean($log['reg_number']) ?></td>
          <td><?= clean($log['description']) ?></td>
          <td><?= money((float)$log['cost']) ?></td>
          <td class="text-muted text-sm"><?= dateShort($log['created_at']) ?></td>
          <td class="text-muted text-sm"><?= dateTime($log['closed_at']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
