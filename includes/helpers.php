<?php
// ============================================================
// TransitOps — Helper Functions
// ============================================================
require_once __DIR__ . '/../config/config.php';

// ---- CSRF Protection -------------------------------------------

function generateCsrfToken(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCsrfToken()) . '">';
}

function verifyCsrfToken(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die(json_encode(['ok' => false, 'message' => 'CSRF token mismatch.']));
    }
}

// ---- Input Sanitisation ----------------------------------------

function clean(mixed $val): string {
    return htmlspecialchars(trim((string)$val), ENT_QUOTES, 'UTF-8');
}

function postStr(string $key, string $default = ''): string {
    return trim($_POST[$key] ?? $default);
}

function postInt(string $key, int $default = 0): int {
    return (int)($_POST[$key] ?? $default);
}

function postFloat(string $key, float $default = 0.0): float {
    return (float)($_POST[$key] ?? $default);
}

function getStr(string $key, string $default = ''): string {
    return trim($_GET[$key] ?? $default);
}

function getInt(string $key, int $default = 0): int {
    return (int)($_GET[$key] ?? $default);
}

// ---- Formatting ------------------------------------------------

function money(float $val): string {
    return '₹' . number_format($val, 2);
}

function num(float $val, int $decimals = 2): string {
    return number_format($val, $decimals);
}

function dateShort(?string $date): string {
    if (!$date) return '—';
    return date('d M Y', strtotime($date));
}

function dateTime(?string $dt): string {
    if (!$dt) return '—';
    return date('d M Y, H:i', strtotime($dt));
}

function isExpired(string $dateStr): bool {
    return strtotime($dateStr) < strtotime('today');
}

function daysUntilExpiry(string $dateStr): int {
    return (int)ceil((strtotime($dateStr) - time()) / 86400);
}

// ---- Status Badges ---------------------------------------------

function vehicleStatusBadge(string $status): string {
    $map = [
        'Available' => 'badge-green',
        'On Trip'   => 'badge-orange',
        'In Shop'   => 'badge-blue',
        'Retired'   => 'badge-gray',
    ];
    $cls = $map[$status] ?? 'badge-gray';
    return '<span class="badge ' . $cls . '">' . clean($status) . '</span>';
}

function driverStatusBadge(string $status): string {
    $map = [
        'Available' => 'badge-green',
        'On Trip'   => 'badge-orange',
        'Off Duty'  => 'badge-gray',
        'Suspended' => 'badge-red',
    ];
    $cls = $map[$status] ?? 'badge-gray';
    return '<span class="badge ' . $cls . '">' . clean($status) . '</span>';
}

function tripStatusBadge(string $status): string {
    $map = [
        'Draft'       => 'badge-gray',
        'Dispatched'  => 'badge-orange',
        'Completed'   => 'badge-green',
        'Cancelled'   => 'badge-red',
    ];
    $cls = $map[$status] ?? 'badge-gray';
    return '<span class="badge ' . $cls . '">' . clean($status) . '</span>';
}

function maintenanceStatusBadge(string $status): string {
    return $status === 'Open'
        ? '<span class="badge badge-red">Open</span>'
        : '<span class="badge badge-green">Closed</span>';
}

function safetyScoreBar(float $score): string {
    $pct = min(100, max(0, $score));
    $cls = $pct >= 80 ? 'bar-green' : ($pct >= 50 ? 'bar-orange' : 'bar-red');
    return '<div class="score-bar-wrap"><div class="score-bar ' . $cls . '" style="width:' . $pct . '%"></div></div>'
         . '<span class="score-label">' . number_format($pct, 1) . '</span>';
}

// ---- JSON Response (for API endpoints) -------------------------

function jsonOk(string $message = 'OK', array $data = []): never {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'message' => $message] + $data);
    exit;
}

function jsonError(string $message, int $code = 400): never {
    header('Content-Type: application/json');
    http_response_code($code);
    echo json_encode(['ok' => false, 'message' => $message]);
    exit;
}

// ---- Flash Messages (session-based) ----------------------------

function flashSet(string $type, string $msg): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flashGet(): ?array {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function flashHtml(): string {
    $f = flashGet();
    if (!$f) return '';
    $cls = $f['type'] === 'success' ? 'alert-success' : ($f['type'] === 'error' ? 'alert-error' : 'alert-info');
    return '<div class="alert ' . $cls . '">' . clean($f['msg']) . '</div>';
}
