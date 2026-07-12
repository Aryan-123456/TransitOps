<?php
// ============================================================
// TransitOps — Trip Dispatching
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/rules.php';
require_once __DIR__ . '/../includes/helpers.php';

$pageTitle  = 'Trip Dispatching';
$currentNav = 'trips';

requireRole(['FleetManager', 'Driver', 'SafetyOfficer', 'FinancialAnalyst']);
$canEdit = isDriver();

// ---- Handle POST (Create Trip) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    verifyCsrfToken();
    $action = postStr('action');

    if ($action === 'create') {
        $source      = postStr('source');
        $dest        = postStr('destination');
        $vehicleId   = postInt('vehicle_id');
        $driverId    = postInt('driver_id');
        $cargo       = postFloat('cargo_weight_kg');
        $planned     = postFloat('planned_distance_km');
        $revenue     = postFloat('revenue');
        $notes       = postStr('notes');

        if (!$source || !$dest || !$vehicleId || !$driverId || $cargo <= 0 || $planned <= 0) {
            flashSet('error', 'Please fill in all required fields correctly.');
        } else {
            // Validate cargo weight against vehicle max capacity at creation time
            $vehicle = DB::one("SELECT max_load_kg, reg_number FROM vehicles WHERE id = ?", [$vehicleId]);
            if ($vehicle && $cargo > (float)$vehicle['max_load_kg']) {
                flashSet('error', "Cargo weight {$cargo} kg exceeds vehicle {$vehicle['reg_number']} max capacity of {$vehicle['max_load_kg']} kg.");
            } else {
                DB::run(
                    "INSERT INTO trips (source, destination, vehicle_id, driver_id, cargo_weight_kg, planned_distance_km, revenue, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [$source, $dest, $vehicleId, $driverId, $cargo, $planned, $revenue, $notes ?: null]
                );
                flashSet('success', 'Trip created as Draft. You can now dispatch it.');
            }
        }
        header('Location: trips.php');
        exit;
    }
}

// ---- Fetch data ----
$tab      = getStr('tab', 'Draft');
$validTabs = ['Draft', 'Dispatched', 'Completed', 'Cancelled'];
if (!in_array($tab, $validTabs)) $tab = 'Draft';

$myDriverId = getCurrentDriverId();
$driverFilterSql = '';
$driverFilterParams = [];
if (isDriver()) {
    if ($myDriverId) {
        $driverFilterSql = " AND t.driver_id = ?";
        $driverFilterParams[] = $myDriverId;
    } else {
        $driverFilterSql = " AND 1=0";
    }
}

$trips = DB::all("
    SELECT t.*, v.reg_number, v.max_load_kg, v.odometer_km,
           COALESCE(d.name, '— (Driver Removed)') AS driver_name, COALESCE(d.safety_score, 0) AS safety_score
    FROM trips t
    JOIN vehicles v ON v.id = t.vehicle_id
    LEFT JOIN drivers d ON d.id = t.driver_id
    WHERE t.status = ?$driverFilterSql
    ORDER BY t.created_at DESC
", array_merge([$tab], $driverFilterParams));

// For New Trip form
$availableVehicles = getAvailableVehicles();
$availableDrivers  = getAvailableDrivers();
if (isDriver() && $myDriverId) {
    // Driver can only select themselves
    $availableDrivers = array_filter($availableDrivers, fn($d) => $d['id'] == $myDriverId);
}

// Counts per tab
$tabCounts = [];
foreach ($validTabs as $s) {
    $row = DB::one("SELECT COUNT(*) AS c FROM trips t WHERE t.status = ?$driverFilterSql", array_merge([$s], $driverFilterParams));
    $tabCounts[$s] = (int)($row['c'] ?? 0);
}

$csrf = generateCsrfToken();
include __DIR__ . '/../includes/layout_header.php';
?>
<script>window.API_URL = '<?= BASE_URL ?>';</script>

<div class="toolbar">
  <div class="filter-tabs">
    <?php foreach ($validTabs as $s): ?>
    <a href="?tab=<?= $s ?>" class="filter-tab <?= $tab === $s ? 'active' : '' ?>">
      <?= $s ?>
      <?php if ($tabCounts[$s] > 0): ?>
        <span style="margin-left:4px;background:rgba(255,255,255,.12);padding:0 5px;border-radius:99px;font-size:10px"><?= $tabCounts[$s] ?></span>
      <?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>
  <div class="toolbar-right">
    <?php if ($canEdit): ?>
    <button class="btn btn-primary" onclick="openModal('newTripModal')">+ New Trip</button>
    <?php endif; ?>
  </div>
</div>

<!-- Trips Table -->
<div class="card" style="padding:0">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th><th>Source → Destination</th><th>Vehicle</th><th>Driver</th>
          <th>Cargo (kg)</th><th>Revenue</th>
          <?php if ($tab === 'Completed'): ?><th>Distance</th><th>Fuel (L)</th><?php endif; ?>
          <th>Date</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($trips)): ?>
        <tr><td colspan="10" class="empty-state">
          <div class="empty-state-icon">📍</div>No <?= $tab ?> trips.
        </td></tr>
        <?php else: ?>
        <?php foreach ($trips as $t): ?>
        <tr>
          <td class="td-mono text-sm text-muted">#<?= $t['id'] ?></td>
          <td class="td-primary"><?= clean($t['source']) ?> → <?= clean($t['destination']) ?></td>
          <td><?= clean($t['reg_number']) ?></td>
          <td><?= clean($t['driver_name']) ?></td>
          <td><?= num($t['cargo_weight_kg']) ?> / <?= num($t['max_load_kg']) ?></td>
          <td><?= $t['revenue'] > 0 ? money((float)$t['revenue']) : '<span class="text-muted">—</span>' ?></td>
          <?php if ($tab === 'Completed'): ?>
          <td><?= $t['actual_distance_km'] ? num($t['actual_distance_km']) . ' km' : '—' ?></td>
          <td><?= $t['fuel_consumed_l'] ? num($t['fuel_consumed_l']) . ' L' : '—' ?></td>
          <?php endif; ?>
          <td class="text-muted text-sm">
            <?= $tab === 'Dispatched' ? dateTime($t['dispatched_at']) :
               ($tab === 'Completed'  ? dateTime($t['completed_at'])  : dateShort($t['created_at'])) ?>
          </td>
          <td class="td-actions">
            <?php if ($tab === 'Draft' && $canEdit): ?>
              <button class="btn btn-xs btn-primary" onclick="dispatchTrip(<?= $t['id'] ?>, this)">Dispatch</button>
              <button class="btn btn-xs btn-danger"  onclick="cancelTrip(<?= $t['id'] ?>, this)">Cancel</button>
            <?php elseif ($tab === 'Dispatched' && $canEdit): ?>
              <button class="btn btn-xs btn-green"   onclick="openCompleteModal(<?= $t['id'] ?>)">Complete</button>
              <button class="btn btn-xs btn-danger"  onclick="cancelTrip(<?= $t['id'] ?>, this)">Cancel</button>
            <?php else: ?>
              <span class="text-muted text-sm">—</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ===== NEW TRIP MODAL ===== -->
<?php if ($canEdit): ?>
<div class="modal-overlay" id="newTripModal">
  <div class="modal modal-lg">
    <div class="modal-header">
      <span class="modal-title">Create New Trip</span>
      <button class="modal-close" onclick="closeModal('newTripModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="create">

        <div class="form-row">
          <div class="form-group">
            <label>Source *</label>
            <input type="text" name="source" placeholder="Mumbai Depot" required>
          </div>
          <div class="form-group">
            <label>Destination *</label>
            <input type="text" name="destination" placeholder="Pune Hub" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Vehicle (Available only) *</label>
            <select name="vehicle_id" required>
              <option value="">Select vehicle…</option>
              <?php foreach ($availableVehicles as $v): ?>
              <option value="<?= $v['id'] ?>" data-max="<?= $v['max_load_kg'] ?>">
                <?= clean($v['reg_number']) ?> — <?= clean($v['name']) ?> (max <?= num($v['max_load_kg']) ?> kg)
              </option>
              <?php endforeach; ?>
            </select>
            <?php if (empty($availableVehicles)): ?>
            <div class="form-hint text-muted">⚠ No available vehicles right now.</div>
            <?php endif; ?>
          </div>
          <?php if (isDriver() && $myDriverId): ?>
            <input type="hidden" name="driver_id" value="<?= $myDriverId ?>">
            <div class="form-group" style="display:flex;align-items:center;padding-top:28px">
              <span class="text-muted text-sm">👤 You are automatically assigned as the driver for this trip.</span>
            </div>
          <?php else: ?>
          <div class="form-group">
            <label>Driver (Available, valid license) *</label>
            <select name="driver_id" required>
              <option value="">Select driver…</option>
              <?php foreach ($availableDrivers as $d): ?>
              <option value="<?= $d['id'] ?>">
                <?= clean($d['name']) ?> — <?= clean($d['status']) ?>
              </option>
              <?php endforeach; ?>
            </select>
            <?php if (empty($availableDrivers)): ?>
            <div class="form-hint text-muted">⚠ No available drivers right now.</div>
            <?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
        <div class="form-row cols-3">
          <div class="form-group">
            <label>Cargo Weight (kg) *</label>
            <input type="number" name="cargo_weight_kg" id="cargoInput" placeholder="450" min="0.1" step="0.01" required>
          </div>
          <div class="form-group">
            <label>Planned Distance (km) *</label>
            <input type="number" name="planned_distance_km" placeholder="150" min="0.1" step="0.01" required>
          </div>
          <div class="form-group">
            <label>Revenue (₹)</label>
            <input type="number" name="revenue" placeholder="12000" min="0" step="0.01" value="0">
          </div>
        </div>
        <div class="form-row cols-1">
          <div class="form-group">
            <label>Notes</label>
            <textarea name="notes" placeholder="Optional notes for this trip…" rows="2"></textarea>
          </div>
        </div>

        <!-- canDispatch preview (static note) -->
        <div class="alert alert-info" style="font-size:11.5px;padding:10px 14px">
          ℹ Dispatch eligibility will be re-validated at dispatch time (not just at creation).
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('newTripModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Create Trip (Draft)</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- ===== COMPLETE TRIP MODAL ===== -->
<div class="modal-overlay" id="completeModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Complete Trip</span>
      <button class="modal-close" onclick="closeModal('completeModal')">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="completeTripId">
      <div class="alert alert-info" style="font-size:11.5px;padding:10px 14px;margin-bottom:16px">
        Enter the final odometer reading and fuel consumed. A fuel log will be auto-created.
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Final Odometer Reading (km)</label>
          <input type="number" id="finalOdometer" placeholder="e.g. 48250" min="0" step="0.01">
          <div class="form-hint">Or enter actual distance travelled if odometer unavailable</div>
        </div>
        <div class="form-group">
          <label>Fuel Consumed (litres)</label>
          <input type="number" id="fuelConsumed" placeholder="e.g. 42.5" min="0.1" step="0.01">
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('completeModal')">Cancel</button>
      <button class="btn btn-green" id="completeTripBtn" onclick="submitCompleteTrip()">Complete Trip</button>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
