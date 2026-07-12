<?php
// ============================================================
// TransitOps — Fuel & Expense Management
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

$pageTitle  = 'Fuel & Expenses';
$currentNav = 'fuel_expenses';

requireRole(['FleetManager', 'FinancialAnalyst', 'Driver']);
$canEdit = isFinancialAnalyst();

// ---- Handle POST ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    verifyCsrfToken();
    $action = postStr('action');

    if ($action === 'add_fuel') {
        $vehicleId = postInt('vehicle_id');
        $tripId    = postInt('trip_id') ?: null;
        $liters    = postFloat('liters');
        $cost      = postFloat('cost');
        $date      = postStr('log_date');

        if (!$vehicleId || $liters <= 0 || $cost <= 0 || !$date) {
            flashSet('error', 'Please fill in all fuel log fields.');
        } else {
            DB::run(
                "INSERT INTO fuel_logs (vehicle_id, trip_id, liters, cost, log_date) VALUES (?,?,?,?,?)",
                [$vehicleId, $tripId, $liters, $cost, $date]
            );
            flashSet('success', 'Fuel log added.');
        }
        header('Location: fuel_expenses.php');
        exit;
    }

    if ($action === 'add_expense') {
        $vehicleId = postInt('vehicle_id');
        $tripId    = postInt('trip_id') ?: null;
        $type      = postStr('type');
        $amount    = postFloat('amount');
        $desc      = postStr('description');
        $date      = postStr('expense_date');

        if (!$vehicleId || !$type || $amount <= 0 || !$date) {
            flashSet('error', 'Please fill in all expense fields.');
        } else {
            DB::run(
                "INSERT INTO expenses (vehicle_id, trip_id, type, amount, description, expense_date) VALUES (?,?,?,?,?,?)",
                [$vehicleId, $tripId, $type, $amount, $desc ?: null, $date]
            );
            flashSet('success', 'Expense added.');
        }
        header('Location: fuel_expenses.php');
        exit;
    }
}

// ---- Fetch ----
$myDriverId = getCurrentDriverId();
$driverFilter = "";
$driverParams = [];
if (isDriver()) {
    $driverFilter = $myDriverId ? " WHERE t.driver_id = ?" : " WHERE 1=0";
    if ($myDriverId) $driverParams[] = $myDriverId;
}

$allVehicles = DB::all("SELECT id, reg_number, name FROM vehicles WHERE status != 'Retired' ORDER BY reg_number");
$dispTrips   = DB::all("SELECT id, source, destination FROM trips WHERE status IN ('Draft','Dispatched') " . ($myDriverId ? "AND driver_id = $myDriverId" : "") . " ORDER BY created_at DESC LIMIT 30");

$fuelLogs = DB::all("
    SELECT fl.*, v.reg_number, t.source, t.destination
    FROM fuel_logs fl
    JOIN vehicles v ON v.id = fl.vehicle_id
    LEFT JOIN trips t ON t.id = fl.trip_id
    $driverFilter
    ORDER BY fl.log_date DESC
    LIMIT 50
", $driverParams);

$expenses = DB::all("
    SELECT e.*, v.reg_number, t.source, t.destination
    FROM expenses e
    JOIN vehicles v ON v.id = e.vehicle_id
    LEFT JOIN trips t ON t.id = e.trip_id
    $driverFilter
    ORDER BY e.expense_date DESC
    LIMIT 50
", $driverParams);

// Per-vehicle cost summary
$costSummary = DB::all("
    SELECT v.reg_number, v.name,
           COALESCE(f.fuel_cost, 0)  AS fuel_cost,
           COALESCE(m.maint_cost, 0) AS maint_cost,
           COALESCE(ex.exp_cost, 0)  AS exp_cost
    FROM vehicles v
    LEFT JOIN (SELECT vehicle_id, SUM(cost)   AS fuel_cost  FROM fuel_logs        GROUP BY vehicle_id) f  ON f.vehicle_id  = v.id
    LEFT JOIN (SELECT vehicle_id, SUM(cost)   AS maint_cost FROM maintenance_logs GROUP BY vehicle_id) m  ON m.vehicle_id  = v.id
    LEFT JOIN (SELECT vehicle_id, SUM(amount) AS exp_cost   FROM expenses         GROUP BY vehicle_id) ex ON ex.vehicle_id = v.id
    WHERE v.status != 'Retired'
    ORDER BY (COALESCE(f.fuel_cost,0)+COALESCE(m.maint_cost,0)+COALESCE(ex.exp_cost,0)) DESC
");

$csrf = generateCsrfToken();
include __DIR__ . '/../includes/layout_header.php';
?>
<script>window.API_URL = '<?= BASE_URL ?>';</script>

<div class="toolbar">
  <div class="toolbar-right">
    <?php if ($canEdit): ?>
    <button class="btn btn-primary" onclick="openModal('addFuelModal')">+ Add Fuel Log</button>
    <button class="btn btn-blue" onclick="openModal('addExpenseModal')">+ Add Expense</button>
    <?php endif; ?>
  </div>
</div>

<?php if (!isDriver()): ?>
<!-- Cost Summary per vehicle -->
<div class="card mb-6">
  <div class="card-header">
    <div class="card-title">Cost Summary per Vehicle</div>
    <a href="../api/export_csv.php?type=expenses" class="btn btn-sm btn-ghost">Export CSV</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Vehicle</th><th>Fuel Cost</th><th>Maintenance</th><th>Other Expenses</th><th>Total Op. Cost</th></tr>
      </thead>
      <tbody>
        <?php foreach ($costSummary as $row): ?>
        <tr>
          <td class="td-primary"><?= clean($row['reg_number']) ?> <span class="text-muted text-sm"><?= clean($row['name']) ?></span></td>
          <td><?= money((float)$row['fuel_cost']) ?></td>
          <td><?= money((float)$row['maint_cost']) ?></td>
          <td><?= money((float)$row['exp_cost']) ?></td>
          <td class="fw-600 text-accent"><?= money($row['fuel_cost'] + $row['maint_cost'] + $row['exp_cost']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="two-col">

  <!-- Fuel Logs -->
  <div class="card" style="padding:0">
    <div class="card-header" style="padding:14px 16px 0">
      <div class="card-title">Fuel Logs</div>
      <a href="../api/export_csv.php?type=fuel" class="btn btn-xs btn-ghost">CSV</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Vehicle</th><th>Trip</th><th>Litres</th><th>Cost</th><th>Date</th></tr></thead>
        <tbody>
          <?php if (empty($fuelLogs)): ?>
          <tr><td colspan="5" class="empty-state">No fuel logs.</td></tr>
          <?php else: ?>
          <?php foreach ($fuelLogs as $fl): ?>
          <tr>
            <td class="td-primary"><?= clean($fl['reg_number']) ?></td>
            <td class="text-muted text-sm">
              <?= $fl['trip_id'] ? clean($fl['source']) . ' → ' . clean($fl['destination']) : '—' ?>
            </td>
            <td><?= num($fl['liters']) ?> L</td>
            <td><?= money((float)$fl['cost']) ?></td>
            <td class="text-muted text-sm"><?= dateShort($fl['log_date']) ?></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Other Expenses -->
  <div class="card" style="padding:0">
    <div class="card-header" style="padding:14px 16px 0">
      <div class="card-title">Other Expenses</div>
      <a href="../api/export_csv.php?type=expenses" class="btn btn-xs btn-ghost">CSV</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Vehicle</th><th>Type</th><th>Amount</th><th>Description</th><th>Date</th></tr></thead>
        <tbody>
          <?php if (empty($expenses)): ?>
          <tr><td colspan="5" class="empty-state">No expenses.</td></tr>
          <?php else: ?>
          <?php foreach ($expenses as $ex): ?>
          <tr>
            <td class="td-primary"><?= clean($ex['reg_number']) ?></td>
            <td><?= clean($ex['type']) ?></td>
            <td><?= money((float)$ex['amount']) ?></td>
            <td class="text-muted text-sm"><?= $ex['description'] ? clean($ex['description']) : '—' ?></td>
            <td class="text-muted text-sm"><?= dateShort($ex['expense_date']) ?></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<?php if ($canEdit): ?>
<!-- ===== ADD FUEL LOG MODAL ===== -->
<div class="modal-overlay" id="addFuelModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Add Fuel Log</span>
      <button class="modal-close" onclick="closeModal('addFuelModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="add_fuel">
        <div class="form-row">
          <div class="form-group">
            <label>Vehicle *</label>
            <select name="vehicle_id" required>
              <option value="">Select…</option>
              <?php foreach ($allVehicles as $v): ?>
              <option value="<?= $v['id'] ?>"><?= clean($v['reg_number']) ?> — <?= clean($v['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Linked Trip (optional)</label>
            <select name="trip_id">
              <option value="">No trip</option>
              <?php foreach ($dispTrips as $t): ?>
              <option value="<?= $t['id'] ?>">#<?= $t['id'] ?> <?= clean($t['source']) ?>→<?= clean($t['destination']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Litres *</label>
            <input type="number" name="liters" placeholder="42.5" min="0.1" step="0.01" required>
          </div>
          <div class="form-group">
            <label>Total Cost (₹) *</label>
            <input type="number" name="cost" placeholder="4037.50" min="0.01" step="0.01" required>
          </div>
        </div>
        <div class="form-group">
          <label>Date *</label>
          <input type="date" name="log_date" value="<?= date('Y-m-d') ?>" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('addFuelModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Add Fuel Log</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== ADD EXPENSE MODAL ===== -->
<div class="modal-overlay" id="addExpenseModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Add Expense</span>
      <button class="modal-close" onclick="closeModal('addExpenseModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="add_expense">
        <div class="form-row">
          <div class="form-group">
            <label>Vehicle *</label>
            <select name="vehicle_id" required>
              <option value="">Select…</option>
              <?php foreach ($allVehicles as $v): ?>
              <option value="<?= $v['id'] ?>"><?= clean($v['reg_number']) ?> — <?= clean($v['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Expense Type *</label>
            <select name="type" required>
              <option value="">Select…</option>
              <option>Toll</option><option>Parking</option><option>Tyre</option>
              <option>Insurance</option><option>Permit</option><option>Maintenance</option><option>Other</option>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Amount (₹) *</label>
            <input type="number" name="amount" placeholder="500" min="0.01" step="0.01" required>
          </div>
          <div class="form-group">
            <label>Date *</label>
            <input type="date" name="expense_date" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>
        <div class="form-group">
          <label>Description</label>
          <input type="text" name="description" placeholder="Optional description">
        </div>
        <div class="form-group" style="margin-top:10px">
          <label>Linked Trip (optional)</label>
          <select name="trip_id">
            <option value="">No trip</option>
            <?php foreach ($dispTrips as $t): ?>
            <option value="<?= $t['id'] ?>">#<?= $t['id'] ?> <?= clean($t['source']) ?>→<?= clean($t['destination']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('addExpenseModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Add Expense</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
