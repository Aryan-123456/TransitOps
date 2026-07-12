<?php
// ============================================================
// TransitOps — Dashboard
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/rules.php';
require_once __DIR__ . '/../includes/helpers.php';

$pageTitle  = 'Dashboard';
$currentNav = 'dashboard';

$myDriverId = getCurrentDriverId();
$isDriverView = isDriver();

if ($isDriverView) {
    // ---- DRIVER DASHBOARD QUERIES ----
    $myActiveTrip = $myDriverId ? DB::one("
        SELECT t.*, v.reg_number, v.name AS vname 
        FROM trips t 
        JOIN vehicles v ON v.id = t.vehicle_id 
        WHERE t.driver_id = ? AND t.status = 'Dispatched'
    ", [$myDriverId]) : null;

    $myPendingTrips = $myDriverId ? DB::all("
        SELECT t.*, v.reg_number 
        FROM trips t 
        JOIN vehicles v ON v.id = t.vehicle_id 
        WHERE t.driver_id = ? AND t.status = 'Draft'
    ", [$myDriverId]) : [];

    $myCompletedTrips = $myDriverId ? DB::all("
        SELECT t.*, v.reg_number 
        FROM trips t 
        JOIN vehicles v ON v.id = t.vehicle_id 
        WHERE t.driver_id = ? AND t.status = 'Completed'
        ORDER BY t.completed_at DESC LIMIT 5
    ", [$myDriverId]) : [];

    $availableVehicles = getAvailableVehicles();
    $availableDrivers  = getAvailableDrivers();
} else {
    // ---- FLEET MANAGER / ADMIN DASHBOARD QUERIES ----
    $totalVehicles     = DB::one("SELECT COUNT(*) AS c FROM vehicles WHERE status != 'Retired'")['c'] ?? 0;
    $activeVehicles    = DB::one("SELECT COUNT(*) AS c FROM vehicles WHERE status = 'On Trip'")['c'] ?? 0;
    $availableVehiclesCount = DB::one("SELECT COUNT(*) AS c FROM vehicles WHERE status = 'Available'")['c'] ?? 0;
    $inShopVehicles    = DB::one("SELECT COUNT(*) AS c FROM vehicles WHERE status = 'In Shop'")['c'] ?? 0;
    $openMaint         = DB::one("SELECT COUNT(*) AS c FROM maintenance_logs WHERE status = 'Open'")['c'] ?? 0;

    $activeTrips       = DB::one("SELECT COUNT(*) AS c FROM trips WHERE status = 'Dispatched'")['c'] ?? 0;
    $pendingTrips      = DB::one("SELECT COUNT(*) AS c FROM trips WHERE status = 'Draft'")['c'] ?? 0;
    $driversOnDuty     = DB::one("SELECT COUNT(*) AS c FROM drivers WHERE status = 'On Trip'")['c'] ?? 0;
    $totalDrivers      = DB::one("SELECT COUNT(*) AS c FROM drivers WHERE status != 'Suspended'")['c'] ?? 0;
    $tripsToday        = DB::one("SELECT COUNT(*) AS c FROM trips WHERE DATE(created_at) = CURDATE()")['c'] ?? 0;
    $utilPct           = getFleetUtilisation();
    $totalRevenue      = DB::one("SELECT COALESCE(SUM(revenue),0) AS s FROM trips WHERE status='Completed'")['s'] ?? 0;
    $totalFuelCost     = DB::one("SELECT COALESCE(SUM(cost),0) AS s FROM fuel_logs")['s'] ?? 0;

    $statusCounts = DB::all("SELECT status, COUNT(*) AS cnt FROM vehicles WHERE status != 'Retired' GROUP BY status");
    $statusMap = [];
    foreach ($statusCounts as $r) $statusMap[$r['status']] = (int)$r['cnt'];

    $filterType   = getStr('type',   'all');
    $filterStatus = getStr('fstatus','all');
    $filterRegion = getStr('region', 'all');

    $regions = DB::all("SELECT DISTINCT region FROM vehicles WHERE region IS NOT NULL AND region != '' ORDER BY region");
    $types   = DB::all("SELECT DISTINCT type FROM vehicles ORDER BY type");

    $tripWhere  = "1=1";
    $tripParams = [];
    if ($filterType   !== 'all') { $tripWhere .= " AND v.type = ?";  $tripParams[] = $filterType; }
    if ($filterStatus !== 'all') { $tripWhere .= " AND t.status = ?"; $tripParams[] = $filterStatus; }
    if ($filterRegion !== 'all') { $tripWhere .= " AND v.region = ?"; $tripParams[] = $filterRegion; }

    $recentTrips = DB::all("
        SELECT t.id, t.source, t.destination, t.status,
               t.revenue, t.created_at,
               v.reg_number, v.type AS vtype, v.region,
               COALESCE(d.name, '— (Driver Removed)') AS driver_name
        FROM trips t
        JOIN vehicles v ON v.id = t.vehicle_id
        LEFT JOIN drivers d ON d.id = t.driver_id
        WHERE $tripWhere
        ORDER BY t.created_at DESC
        LIMIT 15
    ", $tripParams);

    $dispatchedTrips = DB::all("
        SELECT t.id, t.source, t.destination, t.dispatched_at,
               v.reg_number, COALESCE(d.name, '— (Driver Removed)') AS driver_name
        FROM trips t
        JOIN vehicles v ON v.id = t.vehicle_id
        LEFT JOIN drivers d ON d.id = t.driver_id
        WHERE t.status = 'Dispatched'
        ORDER BY t.dispatched_at DESC
    ");
}

$csrf = generateCsrfToken();
include __DIR__ . '/../includes/layout_header.php';
?>
<script>window.API_URL = '<?= BASE_URL ?>';</script>

<?php if ($isDriverView): ?>
<!-- ==========================================
     DRIVER DASHBOARD VIEW
=========================================== -->
<div class="two-col">

  <!-- Left Col: Active & Pending Trips -->
  <div>
    <!-- My Active Trip -->
    <div class="card mb-6">
      <div class="card-header">
        <div class="card-title">My Active Trip</div>
      </div>
      <?php if ($myActiveTrip): ?>
        <div style="padding:20px; background:var(--bg-1); border-radius:var(--r-md); border:1px solid var(--s-on-trip);">
          <div style="font-size:18px; font-weight:600; margin-bottom:10px;">
            <?= clean($myActiveTrip['source']) ?> → <?= clean($myActiveTrip['destination']) ?>
          </div>
          <div style="margin-bottom:15px; color:var(--text-muted);">
            <div><strong>Vehicle:</strong> <?= clean($myActiveTrip['reg_number']) ?> (<?= clean($myActiveTrip['vname']) ?>)</div>
            <div><strong>Cargo:</strong> <?= num($myActiveTrip['cargo_weight_kg']) ?> kg</div>
            <div><strong>Dispatched:</strong> <?= dateTime($myActiveTrip['dispatched_at']) ?></div>
          </div>
          <div style="display:flex; gap:10px;">
            <button class="btn btn-green" onclick="openDashboardCompleteModal(<?= $myActiveTrip['id'] ?>)">Complete Trip</button>
            <button class="btn btn-danger" onclick="cancelTrip(<?= $myActiveTrip['id'] ?>, this)">Cancel</button>
          </div>
        </div>
      <?php else: ?>
        <div class="empty-state">
          <div class="empty-state-icon">📍</div>
          You have no active trip.
          <div style="margin-top:15px;">
            <a href="trips.php" class="btn btn-primary">Create Trip</a>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <!-- Pending Trips -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">My Pending Trips (Draft)</div>
        <a href="trips.php?tab=Draft" class="btn btn-sm btn-ghost">View All</a>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Route</th><th>Vehicle</th><th>Actions</th></tr></thead>
          <tbody>
            <?php if (empty($myPendingTrips)): ?>
              <tr><td colspan="3" class="text-center text-muted" style="padding:20px;">No pending trips.</td></tr>
            <?php else: ?>
              <?php foreach ($myPendingTrips as $t): ?>
              <tr>
                <td><?= clean($t['source']) ?> → <?= clean($t['destination']) ?></td>
                <td><?= clean($t['reg_number']) ?></td>
                <td><button class="btn btn-xs btn-primary" onclick="dispatchTrip(<?= $t['id'] ?>, this)">Dispatch</button></td>
              </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Right Col: Vehicles, Drivers, Completed -->
  <div>
    <!-- Available Vehicles -->
    <div class="card mb-6">
      <div class="card-header">
        <div class="card-title">Available Vehicles (<?= count($availableVehicles) ?>)</div>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Reg Number</th><th>Type</th><th>Max Load</th></tr></thead>
          <tbody>
            <?php if (empty($availableVehicles)): ?>
              <tr><td colspan="3" class="text-center text-muted" style="padding:15px;">No vehicles available.</td></tr>
            <?php else: ?>
              <?php foreach (array_slice($availableVehicles, 0, 5) as $v): ?>
              <tr>
                <td class="td-primary"><?= clean($v['reg_number']) ?></td>
                <td><?= clean($v['type']) ?></td>
                <td><?= num($v['max_load_kg']) ?> kg</td>
              </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Available Drivers -->
    <div class="card mb-6">
      <div class="card-header">
        <div class="card-title">Available Drivers (<?= count($availableDrivers) ?>)</div>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Name</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (empty($availableDrivers)): ?>
              <tr><td colspan="2" class="text-center text-muted" style="padding:15px;">No drivers available.</td></tr>
            <?php else: ?>
              <?php foreach (array_slice($availableDrivers, 0, 5) as $d): ?>
              <tr>
                <td class="td-primary"><?= clean($d['name']) ?></td>
                <td><span class="badge badge-green"><?= clean($d['status']) ?></span></td>
              </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Recent Completed Trips -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">Recent Completed Trips</div>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Route</th><th>Vehicle</th><th>Completed On</th></tr></thead>
          <tbody>
            <?php if (empty($myCompletedTrips)): ?>
              <tr><td colspan="3" class="text-center text-muted" style="padding:15px;">No completed trips yet.</td></tr>
            <?php else: ?>
              <?php foreach ($myCompletedTrips as $t): ?>
              <tr>
                <td><?= clean($t['source']) ?> → <?= clean($t['destination']) ?></td>
                <td><?= clean($t['reg_number']) ?></td>
                <td class="text-muted text-sm"><?= dateTime($t['completed_at']) ?></td>
              </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<!-- Include standard complete trip modal for the active trip widget -->
<div class="modal-overlay" id="completeTripModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Complete Trip</span>
      <button class="modal-close" onclick="closeModal('completeTripModal')">×</button>
    </div>
    <form id="completeTripForm" onsubmit="submitDashboardComplete(event)">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="complete">
        <input type="hidden" name="trip_id" id="completeTripId">
        <div class="form-row cols-2">
          <div class="form-group">
            <label>Actual Distance (km) *</label>
            <input type="number" name="actual_distance_km" min="0.1" step="0.01" required>
          </div>
          <div class="form-group">
            <label>Fuel Consumed (L) *</label>
            <input type="number" name="fuel_consumed_l" min="0" step="0.01" required>
          </div>
        </div>
        <div class="form-row cols-1">
          <div class="form-group">
            <label>Fuel Cost (₹) *</label>
            <input type="number" name="fuel_cost" min="0" step="0.01" required>
          </div>
        </div>
        <div class="form-row cols-1">
          <div class="form-group" style="padding:12px;background:rgba(232,149,26,0.1);border-left:3px solid var(--brand);border-radius:4px;margin-top:10px">
            <label style="margin-bottom:8px">Additional Trip Expenses (Optional)</label>
            <div style="display:flex;gap:10px;margin-bottom:8px">
              <input type="text" name="expense_type[]" placeholder="Toll, Parking, etc." style="flex:2">
              <input type="number" name="expense_amount[]" placeholder="Amount (₹)" min="0" step="0.01" style="flex:1">
            </div>
            <div style="display:flex;gap:10px">
              <input type="text" name="expense_type[]" placeholder="Food, Repairs, etc." style="flex:2">
              <input type="number" name="expense_amount[]" placeholder="Amount (₹)" min="0" step="0.01" style="flex:1">
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('completeTripModal')">Cancel</button>
        <button type="submit" class="btn btn-green">Complete Trip</button>
      </div>
    </form>
  </div>
</div>

<script>
function openDashboardCompleteModal(id) {
    document.getElementById('completeTripId').value = id;
    openModal('completeTripModal');
}
function submitDashboardComplete(e) {
    e.preventDefault();
    const form = e.target;
    const btn = form.querySelector('button[type="submit"]');
    
    const formData = new URLSearchParams(new FormData(form));
    // The backend trip_action.php expects these specific keys:
    formData.set('final_odometer', formData.get('actual_distance_km'));
    formData.set('fuel_consumed', formData.get('fuel_consumed_l'));
    
    btn.disabled = true;
    btn.innerText = '...';
    
    fetch(window.API_URL + '/api/trip_action.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: formData.toString()
    }).then(r => r.json()).then(res => {
        if(res.ok) {
            location.reload();
        } else {
            alert(res.message || 'Error completing trip');
            btn.disabled = false;
            btn.innerText = 'Complete Trip';
        }
    }).catch(err => {
        alert('Network error');
        btn.disabled = false;
        btn.innerText = 'Complete Trip';
    });
}
function dispatchTrip(id, btn) {
    if(!confirm('Dispatch this trip now?')) return;
    btn.disabled = true; btn.innerText = '...';
    fetch(window.API_URL + '/api/trip_action.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'csrf_token=<?= $csrf ?>&action=dispatch&trip_id='+id
    }).then(r => r.json()).then(res => {
        if(res.ok) location.reload();
        else { alert(res.message); btn.disabled=false; btn.innerText='Dispatch'; }
    });
}
function cancelTrip(id, btn) {
    if(!confirm('Cancel this trip?')) return;
    btn.disabled = true; btn.innerText = '...';
    fetch(window.API_URL + '/api/trip_action.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'csrf_token=<?= $csrf ?>&action=cancel&trip_id='+id
    }).then(r => r.json()).then(res => {
        if(res.ok) location.reload();
        else { alert(res.message); btn.disabled=false; btn.innerText='Cancel'; }
    });
}
</script>


<?php else: ?>
<!-- ==========================================
     FLEET MANAGER / ADMIN DASHBOARD VIEW
=========================================== -->
<!-- ====== KPI GRID ====== -->
<div class="kpi-grid" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr));margin-bottom:20px">

  <?php if (isFleetManager()): ?>
  <div class="kpi-card">
    <div class="kpi-icon">🚐</div>
    <div class="kpi-value"><?= $activeVehicles ?><span style="font-size:14px;color:var(--text-muted)">/<?= $totalVehicles ?></span></div>
    <div class="kpi-label">Active Vehicles</div>
    <div class="kpi-sub">On Trip right now</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-icon">✅</div>
    <div class="kpi-value"><?= $availableVehiclesCount ?></div>
    <div class="kpi-label">Available Vehicles</div>
    <div class="kpi-sub">Ready to dispatch</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-icon">🔧</div>
    <div class="kpi-value"><?= $inShopVehicles ?></div>
    <div class="kpi-label">In Maintenance</div>
    <div class="kpi-sub"><?= $openMaint ?> open log<?= $openMaint !== 1 ? 's' : '' ?></div>
  </div>
  <?php endif; ?>

  <?php if (isFleetManager() || isSafetyOfficer()): ?>
  <div class="kpi-card">
    <div class="kpi-icon">👤</div>
    <div class="kpi-value"><?= $driversOnDuty ?><span style="font-size:14px;color:var(--text-muted)">/<?= $totalDrivers ?></span></div>
    <div class="kpi-label">Drivers On Duty</div>
    <div class="kpi-sub">Currently On Trip</div>
  </div>
  <?php endif; ?>

  <?php if (isFleetManager()): ?>
  <div class="kpi-card">
    <div class="kpi-icon">📍</div>
    <div class="kpi-value"><?= $activeTrips ?></div>
    <div class="kpi-label">Active Trips</div>
    <div class="kpi-sub">Dispatched now</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-icon">🕐</div>
    <div class="kpi-value"><?= $pendingTrips ?></div>
    <div class="kpi-label">Pending Trips</div>
    <div class="kpi-sub">Draft — awaiting dispatch</div>
  </div>
  <?php endif; ?>

  <?php if (isFleetManager() || isFinancialAnalyst()): ?>
  <div class="kpi-card">
    <div class="kpi-icon">📊</div>
    <div class="kpi-value"><?= $utilPct ?>%</div>
    <div class="kpi-label">Fleet Utilisation</div>
    <div class="kpi-sub">On Trip / non-Retired</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-icon">💰</div>
    <div class="kpi-value" style="font-size:18px"><?= money((float)$totalRevenue) ?></div>
    <div class="kpi-label">Total Revenue</div>
    <div class="kpi-sub">Completed trips</div>
  </div>
  
  <div class="kpi-card">
    <div class="kpi-icon">⛽</div>
    <div class="kpi-value" style="font-size:18px"><?= money((float)$totalFuelCost) ?></div>
    <div class="kpi-label">Total Fuel Cost</div>
    <div class="kpi-sub">All logged fuel</div>
  </div>
  <?php endif; ?>

</div>

<!-- ====== FILTER BAR ====== -->
<div class="card mb-6" style="padding:12px 20px">
  <form method="GET" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
    <span class="text-muted text-sm fw-600" style="text-transform:uppercase;letter-spacing:.4px;white-space:nowrap">Filter Trips</span>

    <select name="type" onchange="this.form.submit()"
            style="background:var(--bg-1);border:1px solid var(--border-light);border-radius:var(--r-md);padding:6px 10px;color:var(--text-primary);font-size:12px;font-family:inherit">
      <option value="all" <?= $filterType === 'all' ? 'selected' : '' ?>>All Types</option>
      <?php foreach ($types as $t): ?>
      <option value="<?= clean($t['type']) ?>" <?= $filterType === $t['type'] ? 'selected' : '' ?>><?= clean($t['type']) ?></option>
      <?php endforeach; ?>
    </select>

    <select name="fstatus" onchange="this.form.submit()"
            style="background:var(--bg-1);border:1px solid var(--border-light);border-radius:var(--r-md);padding:6px 10px;color:var(--text-primary);font-size:12px;font-family:inherit">
      <option value="all"        <?= $filterStatus === 'all'       ? 'selected' : '' ?>>All Trip Statuses</option>
      <option value="Draft"      <?= $filterStatus === 'Draft'     ? 'selected' : '' ?>>Draft</option>
      <option value="Dispatched" <?= $filterStatus === 'Dispatched'? 'selected' : '' ?>>Dispatched</option>
      <option value="Completed"  <?= $filterStatus === 'Completed' ? 'selected' : '' ?>>Completed</option>
      <option value="Cancelled"  <?= $filterStatus === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
    </select>

    <select name="region" onchange="this.form.submit()"
            style="background:var(--bg-1);border:1px solid var(--border-light);border-radius:var(--r-md);padding:6px 10px;color:var(--text-primary);font-size:12px;font-family:inherit">
      <option value="all" <?= $filterRegion === 'all' ? 'selected' : '' ?>>All Regions</option>
      <?php foreach ($regions as $r): ?>
      <option value="<?= clean($r['region']) ?>" <?= $filterRegion === $r['region'] ? 'selected' : '' ?>><?= clean($r['region']) ?></option>
      <?php endforeach; ?>
    </select>

    <?php if ($filterType !== 'all' || $filterStatus !== 'all' || $filterRegion !== 'all'): ?>
    <a href="dashboard.php" class="btn btn-xs btn-ghost">✕ Clear Filters</a>
    <?php endif; ?>

    <span class="text-muted text-sm" style="margin-left:auto">
      Showing <?= count($recentTrips) ?> trip<?= count($recentTrips) !== 1 ? 's' : '' ?>
    </span>
  </form>
</div>

<!-- ====== TWO-COLUMN: Fleet Status + Recent Trips ====== -->
<div class="two-col">

  <!-- Fleet Status Breakdown -->
  <div class="card">
    <div class="card-header">
      <div>
        <div class="card-title">Fleet Status</div>
        <div class="card-subtitle"><?= $totalVehicles ?> non-retired vehicles</div>
      </div>
    </div>
    <?php $segColors = ['Available' => 'var(--s-available)', 'On Trip' => 'var(--s-on-trip)', 'In Shop' => 'var(--s-in-shop)']; ?>
    <div class="fleet-bar">
      <?php foreach ($segColors as $label => $color):
        $cnt = $statusMap[$label] ?? 0;
        $pct = $totalVehicles > 0 ? round($cnt / $totalVehicles * 100, 1) : 0;
      ?>
        <div class="fleet-bar-seg" style="width:<?= $pct ?>%;background:<?= $color ?>" title="<?= $label ?>: <?= $cnt ?>"></div>
      <?php endforeach; ?>
    </div>
    <div class="fleet-legend">
      <?php foreach ($segColors as $label => $color): ?>
        <div class="fleet-legend-item">
          <div class="legend-dot" style="background:<?= $color ?>"></div>
          <span class="text-muted"><?= $label ?>:</span>
          <strong><?= $statusMap[$label] ?? 0 ?></strong>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($dispatchedTrips): ?>
    <hr class="divider">
    <div class="section-title" style="margin-bottom:10px">Currently Dispatched</div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Vehicle</th><th>Driver</th><th>Route</th><th>Since</th></tr></thead>
        <tbody>
          <?php foreach ($dispatchedTrips as $t): ?>
          <tr>
            <td class="td-primary"><?= clean($t['reg_number']) ?></td>
            <td><?= clean($t['driver_name']) ?></td>
            <td><?= clean($t['source']) ?> → <?= clean($t['destination']) ?></td>
            <td class="text-muted text-sm"><?= dateTime($t['dispatched_at']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <!-- Recent Trips (filtered) -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        Recent Trips
        <?php if ($filterType !== 'all' || $filterStatus !== 'all' || $filterRegion !== 'all'): ?>
        <span class="badge badge-orange" style="margin-left:8px;font-size:10px">Filtered</span>
        <?php endif; ?>
      </div>
      <a href="<?= PUBLIC_URL ?>/trips.php" class="btn btn-sm btn-ghost">View All</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Vehicle</th><th>Route</th><th>Status</th><th>Revenue</th></tr>
        </thead>
        <tbody>
          <?php if (empty($recentTrips)): ?>
          <tr><td colspan="4" class="empty-state">
            <div class="empty-state-icon">📍</div>
            No trips match the current filter.
          </td></tr>
          <?php else: ?>
          <?php foreach ($recentTrips as $t): ?>
          <tr>
            <td class="td-primary">
              <?= clean($t['reg_number']) ?>
              <?php if (!empty($t['region'])): ?>
              <div class="text-muted text-sm"><?= clean($t['region']) ?></div>
              <?php endif; ?>
            </td>
            <td class="text-sm"><?= clean($t['source']) ?> → <?= clean($t['destination']) ?></td>
            <td><?= tripStatusBadge($t['status']) ?></td>
            <td><?= $t['revenue'] > 0 ? money((float)$t['revenue']) : '<span class="text-muted">—</span>' ?></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
