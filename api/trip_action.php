<?php
// ============================================================
// TransitOps — API: Trip Actions (dispatch / complete / cancel)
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
requireRole(['Driver']);

verifyCsrfToken();

$action = postStr('action');
$tripId = postInt('trip_id');

if (!$tripId) jsonError('Missing trip_id.');

switch ($action) {
    case 'dispatch':
        $result = dispatchTrip($tripId);
        break;

    case 'complete':
        $odometer = postFloat('final_odometer');
        $fuel     = postFloat('fuel_consumed');
        if ($odometer <= 0 || $fuel <= 0) jsonError('Invalid odometer or fuel value.');
        $result = completeTrip($tripId, $odometer, $fuel);
        break;

    case 'cancel':
        $result = cancelTrip($tripId);
        break;

    default:
        jsonError('Unknown action.');
}

if ($result['ok']) {
    jsonOk($result['reason']);
} else {
    jsonError($result['reason']);
}
