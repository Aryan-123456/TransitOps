<?php
// ============================================================
// TransitOps — Settings & RBAC
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

$pageTitle  = 'Settings & RBAC';
$currentNav = 'settings';

$user      = currentUser();
$isManager = isFleetManager();

// ---- Handle POST ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
    $action = postStr('action');

    if ($action === 'change_password') {
        $current  = postStr('current_password');
        $newPw    = postStr('new_password');
        $confirm  = postStr('confirm_password');
        $row      = DB::one("SELECT password_hash FROM users WHERE id=?", [$user['id']]);

        if (!password_verify($current, $row['password_hash'] ?? '')) {
            flashSet('error', 'Current password is incorrect.');
        } elseif (strlen($newPw) < 8) {
            flashSet('error', 'New password must be at least 8 characters.');
        } elseif ($newPw !== $confirm) {
            flashSet('error', 'New passwords do not match.');
        } else {
            DB::run("UPDATE users SET password_hash=? WHERE id=?",
                    [password_hash($newPw, PASSWORD_DEFAULT), $user['id']]);
            flashSet('success', 'Password changed successfully.');
        }
        header('Location: settings.php');
        exit;
    }

    if ($action === 'add_user' && $isManager) {
        $name  = postStr('name');
        $email = strtolower(postStr('email'));
        $pw    = postStr('password');
        $role  = postStr('role');
        $validRoles = ['FleetManager','Driver','SafetyOfficer','FinancialAnalyst'];

        if (!$name || !$email || strlen($pw) < 8 || !in_array($role, $validRoles)) {
            flashSet('error', 'Please fill in all fields. Password must be 8+ chars.');
        } else {
            try {
                $pdo = DB::get();
                $pdo->beginTransaction();
                DB::run("INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?)",
                        [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role]);
                $userId = $pdo->lastInsertId();

                if ($role === 'Driver') {
                    $license  = postStr('license_number');
                    $cat      = postStr('license_category');
                    $expiry   = postStr('license_expiry');
                    $contact  = postStr('contact_number');
                    $score    = (float)($_POST['safety_score'] ?? 100.0);

                    if (!$license || !$cat || !$expiry) {
                        $pdo->rollBack();
                        flashSet('error', 'Please fill in all required driver profile fields.');
                        header('Location: settings.php');
                        exit;
                    }
                    DB::run(
                        "INSERT INTO drivers (name, license_number, license_category, license_expiry, contact_number, safety_score, user_id)
                         VALUES (?, ?, ?, ?, ?, ?, ?)",
                        [$name, $license, $cat, $expiry, $contact ?: null, $score, $userId]
                    );
                }

                $pdo->commit();
                flashSet('success', "User {$name} created.");
            } catch (PDOException $e) {
                if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
                $errorMsg = str_contains($e->getMessage(), 'Duplicate') 
                            ? (str_contains($e->getMessage(), 'license_number') ? 'License number already exists.' : 'Email already exists.') 
                            : 'Database error: ' . $e->getMessage();
                flashSet('error', $errorMsg);
            }
        }
        header('Location: settings.php');
        exit;
    }

    if ($action === 'delete_user' && $isManager) {
        $delId = postInt('user_id');
        if ($delId === $user['id']) {
            flashSet('error', 'You cannot delete your own account.');
        } else {
            try {
                $pdo = DB::get();
                $pdo->beginTransaction();
                
                // If user is a driver, delete driver profile (trips.driver_id will become NULL automatically)
                $driverRec = DB::one("SELECT id FROM drivers WHERE user_id = ?", [$delId]);
                if ($driverRec) {
                    $driverId = $driverRec['id'];
                    DB::run("DELETE FROM drivers WHERE id = ?", [$driverId]);
                }
                
                DB::run("DELETE FROM users WHERE id = ?", [$delId]);
                $pdo->commit();
                flashSet('success', 'User and all associated data deleted successfully.');
            } catch (PDOException $e) {
                $pdo->rollBack();
                flashSet('error', 'Database error while deleting user: ' . $e->getMessage());
            }
        }
        header('Location: settings.php');
        exit;
    }
}

// ---- Fetch users (FleetManager only) ----
$users = $isManager ? DB::all("SELECT id, name, email, role, created_at FROM users ORDER BY created_at") : [];

$csrf = generateCsrfToken();

// ---- Permissions matrix ----
$permissions = [
    'View Dashboard'          => ['FleetManager' => true,  'Driver' => true,  'SafetyOfficer' => true,  'FinancialAnalyst' => true],
    'Manage Vehicles'         => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => false, 'FinancialAnalyst' => false],
    'Manage Drivers'          => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => false, 'FinancialAnalyst' => false],
    'Dispatch/Complete Trips' => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => false, 'FinancialAnalyst' => false],
    'Open Maintenance'        => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => true,  'FinancialAnalyst' => false],
    'Close Maintenance'       => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => true,  'FinancialAnalyst' => false],
    'View Maintenance'        => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => true,  'FinancialAnalyst' => false],
    'Add Fuel/Expenses'       => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => false, 'FinancialAnalyst' => true],
    'View Reports'            => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => true,  'FinancialAnalyst' => true],
    'Export CSV'              => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => false, 'FinancialAnalyst' => true],
    'Manage Users'            => ['FleetManager' => true,  'Driver' => false, 'SafetyOfficer' => false, 'FinancialAnalyst' => false],
];

include __DIR__ . '/../includes/layout_header.php';
?>
<script>window.API_URL = '<?= BASE_URL ?>';</script>

<div class="two-col">

  <!-- Change Password -->
  <div class="card">
    <div class="card-header"><div class="card-title">Change Password</div></div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="change_password">
      <div class="form-group" style="margin-bottom:14px">
        <label>Current Password</label>
        <input type="password" name="current_password" required>
      </div>
      <div class="form-group" style="margin-bottom:14px">
        <label>New Password (min 8 chars)</label>
        <input type="password" name="new_password" minlength="8" required>
      </div>
      <div class="form-group" style="margin-bottom:20px">
        <label>Confirm New Password</label>
        <input type="password" name="confirm_password" minlength="8" required>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%">Update Password</button>
    </form>
  </div>

  <!-- Current Session -->
  <div class="card">
    <div class="card-header"><div class="card-title">Session Info</div></div>
    <div style="display:flex;flex-direction:column;gap:12px;font-size:12.5px">
      <div class="flex-between">
        <span class="text-muted">Name</span>
        <span class="fw-600"><?= clean($user['name']) ?></span>
      </div>
      <div class="flex-between">
        <span class="text-muted">Email</span>
        <span><?= clean($user['email']) ?></span>
      </div>
      <div class="flex-between">
        <span class="text-muted">Role</span>
        <span class="badge badge-orange"><?= clean($user['role']) ?></span>
      </div>
      <div class="flex-between">
        <span class="text-muted">App Version</span>
        <span><?= APP_VERSION ?></span>
      </div>
      <hr class="divider">
      <a href="logout.php" class="btn btn-danger btn-sm" style="width:100%;justify-content:center">⏻ Sign Out</a>
    </div>
  </div>

</div>

<!-- Role–Permission Matrix -->
<div class="card mt-6">
  <div class="card-header">
    <div class="card-title">Role Permissions Matrix</div>
    <div class="text-muted text-sm">Read-only — roles are fixed in code</div>
  </div>
  <div class="table-wrap">
    <table class="perm-matrix">
      <thead>
        <tr>
          <th style="text-align:left">Permission</th>
          <th>FleetManager</th>
          <th>Driver</th>
          <th>SafetyOfficer</th>
          <th>FinancialAnalyst</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($permissions as $perm => $roles): ?>
        <tr>
          <td class="td-primary"><?= $perm ?></td>
          <?php foreach (['FleetManager','Driver','SafetyOfficer','FinancialAnalyst'] as $r): ?>
          <td class="<?= $roles[$r] ? 'perm-check' : 'perm-cross' ?>" style="text-align:center">
            <?= $roles[$r] ? '✓' : '·' ?>
          </td>
          <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- User Management (FleetManager only) -->
<?php if ($isManager): ?>
<div class="card mt-6" style="padding:0">
  <div class="card-header" style="padding:14px 20px 0">
    <div class="card-title">User Management</div>
    <button class="btn btn-sm btn-primary" onclick="openModal('addUserModal')">+ Add User</button>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Created</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
          <td class="td-primary"><?= clean($u['name']) ?></td>
          <td><?= clean($u['email']) ?></td>
          <td><span class="badge badge-<?= ['FleetManager'=>'orange','Driver'=>'blue','SafetyOfficer'=>'green','FinancialAnalyst'=>'purple'][$u['role']] ?? 'gray' ?>"><?= clean($u['role']) ?></span></td>
          <td class="text-muted text-sm"><?= dateShort($u['created_at']) ?></td>
          <td class="td-actions">
            <?php if ($u['id'] !== $user['id']): ?>
            <form method="POST" style="display:inline" onsubmit="return confirm('Are you sure you want to delete this user?')">
              <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
              <input type="hidden" name="action" value="delete_user">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <button type="submit" class="btn btn-xs btn-danger">Delete</button>
            </form>
            <?php else: ?>
              <span class="text-muted text-sm">You</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add User Modal -->
<div class="modal-overlay" id="addUserModal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Add New User</span>
      <button class="modal-close" onclick="closeModal('addUserModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="add_user">
        <div class="form-row">
          <div class="form-group">
            <label>Full Name *</label>
            <input type="text" name="name" required>
          </div>
          <div class="form-group">
            <label>Email *</label>
            <input type="email" name="email" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Password (min 8 chars) *</label>
            <input type="password" name="password" minlength="8" required>
          </div>
          <div class="form-group">
            <label>Role *</label>
            <select name="role" id="userRoleSelect" required onchange="toggleDriverFields()">
              <option value="">Select role…</option>
              <option>FleetManager</option>
              <option>Driver</option>
              <option>SafetyOfficer</option>
              <option>FinancialAnalyst</option>
            </select>
          </div>
        </div>
        
        <!-- Driver Specific Fields -->
        <div id="driverFields" style="display:none; margin-top:10px; padding-top:10px; border-top:1px solid var(--border-color);">
          <div style="font-weight:600; margin-bottom:10px; font-size:13px; color:var(--text-muted)">Driver Profile Details</div>
          <div class="form-row">
            <div class="form-group">
              <label>License Number *</label>
              <input type="text" name="license_number" id="df_license" placeholder="DL-0120110012345">
            </div>
            <div class="form-group">
              <label>License Category *</label>
              <select name="license_category" id="df_cat">
                <option value="">Select…</option>
                <option>LMV</option><option>HMV</option><option>HGMV</option>
                <option>MGV</option><option>PSV</option>
              </select>
            </div>
          </div>
          <div class="form-row cols-3">
            <div class="form-group">
              <label>License Expiry *</label>
              <input type="date" name="license_expiry" id="df_expiry" min="<?= date('Y-m-d') ?>">
            </div>
            <div class="form-group">
              <label>Contact Number</label>
              <input type="text" name="contact_number" placeholder="+91 98765 43210">
            </div>
            <div class="form-group">
              <label>Safety Score</label>
              <input type="number" name="safety_score" placeholder="100.0" min="0" max="100" step="0.1" value="100.0">
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('addUserModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Create User</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
function toggleDriverFields() {
  const role = document.getElementById('userRoleSelect').value;
  const fields = document.getElementById('driverFields');
  const reqFields = [document.getElementById('df_license'), document.getElementById('df_cat'), document.getElementById('df_expiry')];
  
  if (role === 'Driver') {
    fields.style.display = 'block';
    reqFields.forEach(f => f.setAttribute('required', 'true'));
  } else {
    fields.style.display = 'none';
    reqFields.forEach(f => f.removeAttribute('required'));
  }
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
