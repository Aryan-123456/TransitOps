<?php
// ============================================================
// TransitOps — Drivers & Safety Profiles
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

$pageTitle  = 'Drivers & Safety Profiles';
$currentNav = 'drivers';

requireRole(['FleetManager', 'SafetyOfficer']);
$canEdit = isSafetyOfficer();

// ---- Handle POST ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    verifyCsrfToken();
    $action = postStr('action');

    if ($action === 'add') {
        $name     = postStr('name');
        $license  = postStr('license_number');
        $cat      = postStr('license_category');
        $expiry   = postStr('license_expiry');
        $contact  = postStr('contact_number');
        $email    = strtolower(postStr('email'));
        $password = postStr('password');

        if (!$name || !$license || !$cat || !$expiry || !$email || strlen($password) < 8) {
            flashSet('error', 'Please fill in all required fields. Password must be 8+ chars.');
        } else {
            try {
                $pdo = DB::get();
                $pdo->beginTransaction();

                // 1. Create User Account for the Driver
                DB::run("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'Driver')",
                    [$name, $email, password_hash($password, PASSWORD_DEFAULT)]
                );
                $userId = $pdo->lastInsertId();

                // 2. Create Driver Profile
                DB::run(
                    "INSERT INTO drivers (name, license_number, license_category, license_expiry, contact_number, user_id)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$name, $license, $cat, $expiry, $contact ?: null, $userId]
                );

                $pdo->commit();
                flashSet('success', "Driver {$name} added successfully.");
            } catch (PDOException $e) {
                $errorMsg = str_contains($e->getMessage(), 'Duplicate') ? "License number {$license} already exists." : "Database error: " . $e->getMessage();
                flashSet('error', $errorMsg);
            }
        }
        header('Location: drivers.php');
        exit;
    }

    if ($action === 'suspend') {
        $id = postInt('driver_id');
        $d  = DB::one("SELECT status FROM drivers WHERE id=?", [$id]);
        if ($d && $d['status'] === 'On Trip') {
            flashSet('error', 'Cannot suspend a driver who is On Trip.');
        } else {
            DB::run("UPDATE drivers SET status='Suspended' WHERE id=?", [$id]);
            flashSet('success', 'Driver suspended.');
        }
        header('Location: drivers.php');
        exit;
    }

    if ($action === 'unsuspend') {
        $id = postInt('driver_id');
        DB::run("UPDATE drivers SET status='Available' WHERE id=?", [$id]);
        flashSet('success', 'Driver reinstated as Available.');
        header('Location: drivers.php');
        exit;
    }

    if ($action === 'edit') {
        $id      = postInt('driver_id');
        $name    = postStr('name');
        $cat     = postStr('license_category');
        $expiry  = postStr('license_expiry');
        $contact = postStr('contact_number');
        $score   = postFloat('safety_score');
        $score   = max(0, min(100, $score));
        DB::run("UPDATE drivers SET name=?, license_category=?, license_expiry=?, contact_number=?, safety_score=? WHERE id=?",
                [$name, $cat, $expiry, $contact ?: null, $score, $id]);
        flashSet('success', 'Driver updated.');
        header('Location: drivers.php');
        exit;
    }
}

// ---- Fetch drivers ----
$filter  = getStr('status', 'all');
$sql     = "SELECT * FROM drivers WHERE 1=1";
$params  = [];
if ($filter && $filter !== 'all') { $sql .= " AND status=?"; $params[] = $filter; }
$sql    .= " ORDER BY name";
$drivers = DB::all($sql, $params);

$csrf = generateCsrfToken();
include __DIR__ . '/../includes/layout_header.php';
?>
<script>window.API_URL = '<?= BASE_URL ?>';</script>

<div class="toolbar">
  <div class="filter-tabs">
    <?php foreach (['all' => 'All', 'Available' => 'Available', 'On Trip' => 'On Trip', 'Off Duty' => 'Off Duty', 'Suspended' => 'Suspended'] as $val => $lbl): ?>
      <a href="?status=<?= $val ?>" class="filter-tab <?= $filter === $val ? 'active' : '' ?>"><?= $lbl ?></a>
    <?php endforeach; ?>
  </div>
  <input class="search-input" type="text" id="driverSearch" placeholder="Search name, license…">
  <div class="toolbar-right">
    <?php if ($canEdit): ?>
    <button class="btn btn-primary" onclick="openModal('addDriverModal')">+ Add Driver</button>
    <?php endif; ?>
  </div>
</div>

<div class="card" style="padding:0">
  <div class="table-wrap">
    <table id="driversTable">
      <thead>
        <tr>
          <th>Name</th><th>License #</th><th>Category</th>
          <th>Expiry</th><th>Contact</th><th>Safety Score</th><th>Status</th>
          <?php if ($canEdit): ?><th>Actions</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($drivers)): ?>
        <tr><td colspan="8" class="empty-state">
          <div class="empty-state-icon">👤</div>No drivers found.
        </td></tr>
        <?php else: ?>
        <?php foreach ($drivers as $d): ?>
        <?php $expiring = !isExpired($d['license_expiry']) && daysUntilExpiry($d['license_expiry']) <= 30; ?>
        <tr>
          <td class="td-primary"><?= clean($d['name']) ?></td>
          <td class="td-mono text-sm"><?= clean($d['license_number']) ?></td>
          <td><?= clean($d['license_category']) ?></td>
          <td>
            <?= dateShort($d['license_expiry']) ?>
            <?php if (isExpired($d['license_expiry'])): ?>
              <span class="badge badge-red">Expired</span>
            <?php elseif ($expiring): ?>
              <span class="badge badge-orange"><?= daysUntilExpiry($d['license_expiry']) ?>d</span>
            <?php endif; ?>
          </td>
          <td class="text-muted text-sm"><?= $d['contact_number'] ? clean($d['contact_number']) : '—' ?></td>
          <td><?= safetyScoreBar((float)$d['safety_score']) ?></td>
          <td><?= driverStatusBadge($d['status']) ?></td>
          <?php if ($canEdit): ?>
          <td class="td-actions">
            <button class="btn btn-xs btn-blue"
              onclick="openEditDriverModal(<?= htmlspecialchars(json_encode($d), ENT_QUOTES) ?>)">Edit</button>
            <?php if ($d['status'] !== 'Suspended' && $d['status'] !== 'On Trip'): ?>
            <form method="POST" style="display:inline" onsubmit="return confirm('Suspend this driver?')">
              <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
              <input type="hidden" name="action" value="suspend">
              <input type="hidden" name="driver_id" value="<?= $d['id'] ?>">
              <button type="submit" class="btn btn-xs btn-danger">Suspend</button>
            </form>
            <?php elseif ($d['status'] === 'Suspended'): ?>
            <form method="POST" style="display:inline">
              <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
              <input type="hidden" name="action" value="unsuspend">
              <input type="hidden" name="driver_id" value="<?= $d['id'] ?>">
              <button type="submit" class="btn btn-xs btn-green">Reinstate</button>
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

<?php if ($canEdit): ?>
<!-- ===== ADD DRIVER MODAL ===== -->
<div class="modal-overlay" id="addDriverModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Add New Driver</span>
      <button class="modal-close" onclick="closeModal('addDriverModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="add">
        <div class="form-row">
          <div class="form-group">
            <label>Full Name *</label>
            <input type="text" name="name" placeholder="Alex Kumar" required>
          </div>
          <div class="form-group">
            <label>License Number *</label>
            <input type="text" name="license_number" placeholder="DL-0120110012345" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>License Category *</label>
            <select name="license_category" required>
              <option value="">Select…</option>
              <option>LMV</option><option>HMV</option><option>HGMV</option>
              <option>MGV</option><option>PSV</option>
            </select>
          </div>
          <div class="form-group">
            <label>License Expiry *</label>
            <input type="date" name="license_expiry" required min="<?= date('Y-m-d') ?>">
          </div>
        </div>
        <div class="form-row cols-1">
          <div class="form-group">
            <label>Contact Number</label>
            <input type="text" name="contact_number" placeholder="+91 98765 43210">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Login Email *</label>
            <input type="email" name="email" placeholder="driver@transitops.com" required>
          </div>
          <div class="form-group">
            <label>Login Password * (min 8 chars)</label>
            <input type="password" name="password" minlength="8" required>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('addDriverModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Add Driver</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== EDIT DRIVER MODAL ===== -->
<div class="modal-overlay" id="editDriverModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Edit Driver</span>
      <button class="modal-close" onclick="closeModal('editDriverModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="driver_id" id="editDriverId">
        <div class="form-row">
          <div class="form-group">
            <label>Full Name</label>
            <input type="text" id="editDriverName" name="name" required>
          </div>
          <div class="form-group">
            <label>Category</label>
            <select id="editDriverCat" name="license_category" required>
              <option>LMV</option><option>HMV</option><option>HGMV</option>
              <option>MGV</option><option>PSV</option>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>License Expiry</label>
            <input type="date" id="editDriverExpiry" name="license_expiry" required>
          </div>
          <div class="form-group">
            <label>Contact Number</label>
            <input type="text" id="editDriverContact" name="contact_number">
          </div>
        </div>
        <div class="form-row cols-1">
          <div class="form-group">
            <label>Safety Score (0–100)</label>
            <input type="number" id="editSafetyScore" name="safety_score" min="0" max="100" step="0.1">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('editDriverModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
initTableSearch('driverSearch', 'driversTable');

function openEditDriverModal(d) {
  document.getElementById('editDriverId').value      = d.id;
  document.getElementById('editDriverName').value    = d.name;
  document.getElementById('editDriverCat').value     = d.license_category;
  document.getElementById('editDriverExpiry').value  = d.license_expiry;
  document.getElementById('editDriverContact').value = d.contact_number || '';
  document.getElementById('editSafetyScore').value   = d.safety_score;
  openModal('editDriverModal');
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
