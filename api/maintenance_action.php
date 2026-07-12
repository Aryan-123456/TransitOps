<?php
// ============================================================
// TransitOps — API: Maintenance Actions (open / close)
// POST-only JSON endpoint
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/rules.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method not allowed.', 405);
}

$user = requireLogin();
requireRole(['FleetManager']);

verifyCsrfToken();

$action = postStr('action');

switch ($action) {
    case 'open':
        $vehicleId   = postInt('vehicle_id');
        $description = postStr('description');
        $cost        = postFloat('cost');
        if (!$vehicleId || !$description) jsonError('Missing required fields.');
        $result = openMaintenance($vehicleId, $description, $cost);
        break;

    case 'close':
        $logId = postInt('log_id');
        if (!$logId) jsonError('Missing log_id.');
        $result = closeMaintenance($logId);
        break;

    default:
        jsonError('Unknown action.');
}

if ($result['ok']) {
    jsonOk($result['reason']);
} else {
    jsonError($result['reason']);
}
