<?php
// ============================================================
// TransitOps — Vehicle Registry
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

$pageTitle  = 'Vehicle Registry';
$currentNav = 'vehicles';

requireRole(['FleetManager', 'Driver', 'SafetyOfficer', 'FinancialAnalyst']);
$isManager = isFleetManager();

// ---- Handle POST (Add / Edit / Retire) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isManager) {
    verifyCsrfToken();
    $action = postStr('action');

    if ($action === 'add') {
        $reg  = postStr('reg_number');
        $name = postStr('name');
        $type = postStr('type');
        $load = postFloat('max_load_kg');
        $odo  = postFloat('odometer_km');
        $cost = postFloat('acquisition_cost');
        $rgn  = postStr('region');

        if (!$reg || !$name || !$type || $load <= 0 || $cost <= 0) {
            flashSet('error', 'Please fill in all required fields.');
        } else {
            try {
                DB::run(
                    "INSERT INTO vehicles (reg_number, name, type, max_load_kg, odometer_km, acquisition_cost, region)
                     VALUES (?, ?, ?, ?, ?, ?, ?)",
                    [$reg, $name, $type, $load, $odo, $cost, $rgn ?: null]
                );
                flashSet('success', "Vehicle {$reg} added successfully.");
            } catch (PDOException $e) {
                flashSet('error', str_contains($e->getMessage(), 'Duplicate') ? "Registration number {$reg} already exists." : 'Database error: ' . $e->getMessage());
            }
        }
        header('Location: vehicles.php');
        exit;
    }

    if ($action === 'edit') {
        $id   = postInt('vehicle_id');
        $name = postStr('name');
        $type = postStr('type');
        $load = postFloat('max_load_kg');
        $cost = postFloat('acquisition_cost');
        $rgn  = postStr('region');
        DB::run("UPDATE vehicles SET name=?, type=?, max_load_kg=?, acquisition_cost=?, region=? WHERE id=?",
                [$name, $type, $load, $cost, $rgn ?: null, $id]);
        flashSet('success', 'Vehicle updated.');
        header('Location: vehicles.php');
        exit;
    }

    if ($action === 'retire') {
        $id = postInt('vehicle_id');
        $v  = DB::one("SELECT status FROM vehicles WHERE id=?", [$id]);
        if ($v && $v['status'] === 'On Trip') {
            flashSet('error', 'Cannot retire a vehicle that is On Trip.');
        } else {
            DB::run("UPDATE vehicles SET status='Retired' WHERE id=?", [$id]);
            flashSet('success', 'Vehicle retired.');
        }
        header('Location: vehicles.php');
        exit;
    }
}

// ---- Fetch vehicles ----
$filter = getStr('status', 'all');
$search = getStr('q');
$sql    = "SELECT v.*, (SELECT COUNT(*) FROM maintenance_logs WHERE vehicle_id=v.id AND status='Open') AS open_maint
           FROM vehicles v WHERE 1=1";
$params = [];
if ($filter && $filter !== 'all') { $sql .= " AND v.status = ?"; $params[] = $filter; }
if ($search) { $sql .= " AND (v.reg_number LIKE ? OR v.name LIKE ? OR v.region LIKE ?)"; $sq = "%{$search}%"; $params = array_merge($params, [$sq, $sq, $sq]); }
$sql .= " ORDER BY v.reg_number";
$vehicles = DB::all($sql, $params);

$csrf = generateCsrfToken();
include __DIR__ . '/../includes/layout_header.php';
?>
<script>window.API_URL = '<?= BASE_URL ?>';</script>

<!-- Toolbar -->
<div class="toolbar">
  <form method="GET" style="display:contents">
    <div class="filter-tabs" id="vehicleStatusTabs">
      <?php foreach (['all' => 'All', 'Available' => 'Available', 'On Trip' => 'On Trip', 'In Shop' => 'In Shop', 'Retired' => 'Retired'] as $val => $lbl): ?>
        <a href="?status=<?= $val ?>&q=<?= urlencode($search) ?>"
           class="filter-tab <?= $filter === $val ? 'active' : '' ?>"><?= $lbl ?></a>
      <?php endforeach; ?>
    </div>
    <input class="search-input" type="text" name="q" id="vehicleSearch"
           placeholder="Search reg, name, region…" value="<?= clean($search) ?>">
    <button type="submit" class="btn btn-ghost btn-sm">Search</button>
  </form>
  <div class="toolbar-right">
    <?php if ($isManager): ?>
    <button class="btn btn-primary" onclick="openModal('addVehicleModal')">+ Add Vehicle</button>
    <?php endif; ?>
  </div>
</div>

<!-- Table -->
<div class="card" style="padding:0">
  <div class="table-wrap">
    <table id="vehiclesTable">
      <thead>
        <tr>
          <th>Reg #</th><th>Name</th><th>Type</th><th>Status</th>
          <th>Max Load</th><th>Odometer</th><th>Region</th>
          <th>Acq. Cost</th><th>Created</th>
          <?php if ($isManager): ?><th>Actions</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($vehicles)): ?>
        <tr><td colspan="10" class="empty-state">
          <div class="empty-state-icon">🚐</div>No vehicles found.
        </td></tr>
        <?php else: ?>
        <?php foreach ($vehicles as $v): ?>
        <tr>
          <td class="td-primary td-mono"><?= clean($v['reg_number']) ?></td>
          <td class="td-primary"><?= clean($v['name']) ?></td>
          <td><?= clean($v['type']) ?></td>
          <td>
            <?= vehicleStatusBadge($v['status']) ?>
            <?php if ($v['open_maint'] > 0): ?>
              <span class="badge badge-red" title="Open maintenance"><?= $v['open_maint'] ?> open</span>
            <?php endif; ?>
          </td>
          <td><?= num($v['max_load_kg']) ?> kg</td>
          <td><?= num($v['odometer_km']) ?> km</td>
          <td><?= $v['region'] ? clean($v['region']) : '<span class="text-muted">—</span>' ?></td>
          <td><?= money((float)$v['acquisition_cost']) ?></td>
          <td class="text-muted text-sm"><?= dateShort($v['created_at']) ?></td>
          <?php if ($isManager): ?>
          <td class="td-actions">
            <button class="btn btn-xs btn-blue"
              onclick="openEditModal(<?= htmlspecialchars(json_encode($v), ENT_QUOTES) ?>)">Edit</button>
            <?php if ($v['status'] !== 'Retired'): ?>
            <form method="POST" style="display:inline" onsubmit="return confirm('Retire this vehicle?')">
              <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
              <input type="hidden" name="action" value="retire">
              <input type="hidden" name="vehicle_id" value="<?= $v['id'] ?>">
              <button type="submit" class="btn btn-xs btn-danger">Retire</button>
            </form>
            <?php endif; ?>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($isManager): ?>
<!-- ===== ADD VEHICLE MODAL ===== -->
<div class="modal-overlay" id="addVehicleModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Add New Vehicle</span>
      <button class="modal-close" onclick="closeModal('addVehicleModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="add">
        <div class="form-row">
          <div class="form-group">
            <label for="reg_number">Registration Number *</label>
            <input type="text" id="reg_number" name="reg_number" placeholder="VAN-05" required>
          </div>
          <div class="form-group">
            <label for="vname">Vehicle Name *</label>
            <input type="text" id="vname" name="name" placeholder="Transit Van" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label for="vtype">Type *</label>
            <select id="vtype" name="type" required>
              <option value="">Select type…</option>
              <option>Van</option><option>Truck</option><option>Bus</option>
              <option>Pickup</option><option>Lorry</option><option>Other</option>
            </select>
          </div>
          <div class="form-group">
            <label for="max_load">Max Load (kg) *</label>
            <input type="number" id="max_load" name="max_load_kg" placeholder="500" min="1" step="0.01" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label for="odometer">Current Odometer (km)</label>
            <input type="number" id="odometer" name="odometer_km" value="0" min="0" step="0.01">
          </div>
          <div class="form-group">
            <label for="acq_cost">Acquisition Cost (₹) *</label>
            <input type="number" id="acq_cost" name="acquisition_cost" placeholder="1500000" min="0" step="0.01" required>
          </div>
        </div>
        <div class="form-row cols-1">
          <div class="form-group">
            <label for="region">Region</label>
            <input type="text" id="region" name="region" placeholder="North Zone">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('addVehicleModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Add Vehicle</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== EDIT VEHICLE MODAL ===== -->
<div class="modal-overlay" id="editVehicleModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Edit Vehicle</span>
      <button class="modal-close" onclick="closeModal('editVehicleModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="vehicle_id" id="editVehicleId">
        <div class="form-row">
          <div class="form-group">
            <label>Registration Number</label>
            <input type="text" id="editRegNum" disabled style="opacity:.5">
          </div>
          <div class="form-group">
            <label for="editName">Vehicle Name</label>
            <input type="text" id="editName" name="name" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label for="editType">Type</label>
            <select id="editType" name="type" required>
              <option>Van</option><option>Truck</option><option>Bus</option>
              <option>Pickup</option><option>Lorry</option><option>Other</option>
            </select>
          </div>
          <div class="form-group">
            <label for="editMaxLoad">Max Load (kg)</label>
            <input type="number" id="editMaxLoad" name="max_load_kg" min="1" step="0.01" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label for="editAcqCost">Acquisition Cost (₹)</label>
            <input type="number" id="editAcqCost" name="acquisition_cost" min="0" step="0.01" required>
          </div>
          <div class="form-group">
            <label for="editRegion">Region</label>
            <input type="text" id="editRegion" name="region">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('editVehicleModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditModal(v) {
  document.getElementById('editVehicleId').value = v.id;
  document.getElementById('editRegNum').value    = v.reg_number;
  document.getElementById('editName').value      = v.name;
  document.getElementById('editType').value      = v.type;
  document.getElementById('editMaxLoad').value   = v.max_load_kg;
  document.getElementById('editAcqCost').value   = v.acquisition_cost;
  document.getElementById('editRegion').value    = v.region || '';
  openModal('editVehicleModal');
}
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
