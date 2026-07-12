<?php
// ============================================================
// TransitOps — API: Dashboard KPIs (JSON)
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/rules.php';

header('Content-Type: application/json');
requireLogin();

echo json_encode([
    'ok'              => true,
    'active_vehicles' => (int)(DB::one("SELECT COUNT(*) AS c FROM vehicles WHERE status='On Trip'")['c'] ?? 0),
    'total_vehicles'  => (int)(DB::one("SELECT COUNT(*) AS c FROM vehicles WHERE status!='Retired'")['c'] ?? 0),
    'trips_today'     => (int)(DB::one("SELECT COUNT(*) AS c FROM trips WHERE DATE(created_at)=CURDATE()")['c'] ?? 0),
    'open_maint'      => (int)(DB::one("SELECT COUNT(*) AS c FROM maintenance_logs WHERE status='Open'")['c'] ?? 0),
    'utilisation_pct' => getFleetUtilisation(),
    'total_revenue'   => (float)(DB::one("SELECT COALESCE(SUM(revenue),0) AS s FROM trips WHERE status='Completed'")['s'] ?? 0),
    'total_fuel_cost' => (float)(DB::one("SELECT COALESCE(SUM(cost),0) AS s FROM fuel_logs")['s'] ?? 0),
]);
