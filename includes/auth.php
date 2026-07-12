<?php
// ============================================================
// TransitOps — Auth & Session Helpers
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/db.php';

// Start session with secure settings
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ---- Public API ------------------------------------------------

/**
 * Attempt login. Returns true on success, false on failure.
 */
function login(string $email, string $password): bool {
    $user = DB::one(
        'SELECT id, name, email, password_hash, role FROM users WHERE email = ?',
        [strtolower(trim($email))]
    );
    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['user_id']   = $user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_email']= $user['email'];
    $_SESSION['user_role'] = $user['role'];
    return true;
}

/**
 * Destroy session and redirect to login.
 */
function logout(): never {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . PUBLIC_URL . '/index.php');
    exit;
}

/**
 * Get current user array or null.
 */
function currentUser(): ?array {
    if (!empty($_SESSION['user_id'])) {
        return [
            'id'    => $_SESSION['user_id'],
            'name'  => $_SESSION['user_name'],
            'email' => $_SESSION['user_email'],
            'role'  => $_SESSION['user_role'],
        ];
    }
    return null;
}

/**
 * Require an authenticated session or redirect to login.
 */
function requireLogin(): array {
    $user = currentUser();
    if (!$user) {
        header('Location: ' . PUBLIC_URL . '/index.php?expired=1');
        exit;
    }
    return $user;
}

/**
 * Require one of the given roles or send 403.
 * @param string[] $roles
 */
function requireRole(array $roles): void {
    $user = currentUser();
    if (!$user || !in_array($user['role'], $roles, true)) {
        http_response_code(403);
        include __DIR__ . '/403.php';
        exit;
    }
}

/**
 * Check if current user has a given role.
 */
function hasRole(string ...$roles): bool {
    $user = currentUser();
    return $user && in_array($user['role'], $roles, true);
}

/**
 * Check if current user is a FleetManager.
 */
function isFleetManager(): bool {
    return hasRole('FleetManager');
}

function isDriver(): bool {
    return hasRole('Driver');
}

function isSafetyOfficer(): bool {
    return hasRole('SafetyOfficer');
}

function isFinancialAnalyst(): bool {
    return hasRole('FinancialAnalyst');
}

/**
 * Returns the driver_id if the current user is a Driver and has a linked profile.
 */
function getCurrentDriverId(): ?int {
    $user = currentUser();
    if ($user && $user['role'] === 'Driver') {
        $d = DB::one("SELECT id FROM drivers WHERE user_id = ?", [$user['id']]);
        return $d ? (int)$d['id'] : null;
    }
    return null;
}
