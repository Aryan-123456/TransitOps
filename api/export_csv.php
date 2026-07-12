<?php
// ============================================================
// TransitOps — API: CSV Export
// GET ?type=trips|fuel|expenses
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

requireLogin();
requireRole(['FinancialAnalyst']);

$type = getStr('type', 'trips');

header('Content-Type: text/csv; charset=UTF-8');
header('Cache-Control: no-cache, no-store');

switch ($type) {

    case 'trips':
        header('Content-Disposition: attachment; filename="trips_' . date('Ymd') . '.csv"');
        $rows = DB::all("
            SELECT t.id, t.status, t.source, t.destination,
                   v.reg_number, d.name AS driver,
                   t.cargo_weight_kg, t.planned_distance_km, t.actual_distance_km,
                   t.fuel_consumed_l, t.revenue,
                   t.created_at, t.dispatched_at, t.completed_at
            FROM trips t
            JOIN vehicles v ON v.id = t.vehicle_id
            JOIN drivers  d ON d.id = t.driver_id
            ORDER BY t.created_at DESC
        ");
        $cols = ['ID','Status','Source','Destination','Vehicle','Driver',
                 'Cargo(kg)','Planned Dist(km)','Actual Dist(km)','Fuel(L)','Revenue',
                 'Created','Dispatched','Completed'];
        break;

    case 'fuel':
        header('Content-Disposition: attachment; filename="fuel_logs_' . date('Ymd') . '.csv"');
        $rows = DB::all("
            SELECT fl.id, v.reg_number, fl.trip_id, fl.liters, fl.cost, fl.log_date
            FROM fuel_logs fl
            JOIN vehicles v ON v.id = fl.vehicle_id
            ORDER BY fl.log_date DESC
        ");
        $cols = ['ID','Vehicle','Trip ID','Litres','Cost','Date'];
        break;

    case 'expenses':
        header('Content-Disposition: attachment; filename="expenses_' . date('Ymd') . '.csv"');
        $rows = DB::all("
            SELECT e.id, v.reg_number, e.type, e.amount, e.description, e.expense_date
            FROM expenses e
            JOIN vehicles v ON v.id = e.vehicle_id
            ORDER BY e.expense_date DESC
        ");
        $cols = ['ID','Vehicle','Type','Amount','Description','Date'];
        break;

    default:
        header('HTTP/1.1 400 Bad Request');
        die('Invalid type parameter. Use: trips, fuel, expenses');
}

// Stream CSV using fputcsv (no external library needed)
$output = fopen('php://output', 'w');
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM for Excel
fputcsv($output, $cols);
foreach ($rows as $row) {
    fputcsv($output, array_values($row));
}
fclose($output);
exit;
