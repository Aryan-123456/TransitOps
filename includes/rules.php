<?php
// ============================================================
// TransitOps — Business Rules Layer
// ALL status-changing writes go through functions in this file.
// Every multi-table write is wrapped in a transaction.
// ============================================================
require_once __DIR__ . '/db.php';

// ============================================================
// 3.1 canDispatch — Eligibility check (no DB writes)
// Returns ['ok' => bool, 'reason' => string]
// ============================================================
function canDispatch(array $vehicle, array $driver, float $cargoWeight): array {
    if ($vehicle['status'] !== 'Available') {
        return ['ok' => false, 'reason' => "Vehicle [{$vehicle['reg_number']}] is not Available (status: {$vehicle['status']})."];
    }
    if ($driver['status'] !== 'Available') {
        return ['ok' => false, 'reason' => "Driver [{$driver['name']}] is not Available (status: {$driver['status']})."];
    }
    if (strtotime($driver['license_expiry']) < strtotime('today')) {
        return ['ok' => false, 'reason' => "Driver [{$driver['name']}] license expired on {$driver['license_expiry']}."];
    }
    // Explicit Suspended check (belt-and-suspenders)
    if ($driver['status'] === 'Suspended') {
        return ['ok' => false, 'reason' => "Driver [{$driver['name']}] is Suspended and cannot be dispatched."];
    }
    if ($cargoWeight > (float)$vehicle['max_load_kg']) {
        return ['ok' => false, 'reason' => "Cargo weight {$cargoWeight} kg exceeds vehicle max load {$vehicle['max_load_kg']} kg."];
    }
    return ['ok' => true, 'reason' => ''];
}

// ============================================================
// 3.2 dispatchTrip
// ============================================================
function dispatchTrip(int $tripId): array {
    $pdo = DB::get();

    $trip = DB::one('SELECT * FROM trips WHERE id = ?', [$tripId]);
    if (!$trip) return ['ok' => false, 'reason' => 'Trip not found.'];
    if ($trip['status'] !== 'Draft') {
        return ['ok' => false, 'reason' => "Trip is already {$trip['status']} — cannot dispatch."];
    }

    $vehicle = DB::one('SELECT * FROM vehicles WHERE id = ?', [$trip['vehicle_id']]);
    $driver  = DB::one('SELECT * FROM drivers  WHERE id = ?', [$trip['driver_id']]);

    // Re-validate at write time
    $check = canDispatch($vehicle, $driver, (float)$trip['cargo_weight_kg']);
    if (!$check['ok']) return $check;

    try {
        $pdo->beginTransaction();

        DB::run(
            "UPDATE trips    SET status = 'Dispatched', dispatched_at = NOW() WHERE id = ?",
            [$tripId]
        );
        DB::run(
            "UPDATE vehicles SET status = 'On Trip'   WHERE id = ?",
            [$trip['vehicle_id']]
        );
        DB::run(
            "UPDATE drivers  SET status = 'On Trip'   WHERE id = ?",
            [$trip['driver_id']]
        );

        $pdo->commit();
        return ['ok' => true, 'reason' => 'Trip dispatched successfully.'];
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('dispatchTrip failed: ' . $e->getMessage());
        return ['ok' => false, 'reason' => 'Database error during dispatch. Please try again.'];
    }
}

// ============================================================
// 3.3 completeTrip
// ============================================================
function completeTrip(int $tripId, float $finalOdometer, float $fuelConsumed): array {
    $pdo = DB::get();

    $trip = DB::one('SELECT * FROM trips WHERE id = ?', [$tripId]);
    if (!$trip)                           return ['ok' => false, 'reason' => 'Trip not found.'];
    if ($trip['status'] !== 'Dispatched') return ['ok' => false, 'reason' => "Trip must be Dispatched to complete (current: {$trip['status']})."];

    $vehicle = DB::one('SELECT * FROM vehicles WHERE id = ?', [$trip['vehicle_id']]);

    if ($fuelConsumed <= 0)  return ['ok' => false, 'reason' => 'Fuel consumed must be greater than 0.'];
    if ($finalOdometer <= 0) return ['ok' => false, 'reason' => 'Final odometer must be greater than 0.'];

    $actualDistance = max(0, $finalOdometer - (float)$vehicle['odometer_km']);
    if ($actualDistance == 0) {
        // Fallback: accept finalOdometer as the actual distance directly
        $actualDistance = $finalOdometer;
    }

    // Estimate fuel cost from the most recent fuel price (avg cost per litre from fuel_logs)
    $avgRow  = DB::one('SELECT AVG(cost / liters) AS avg_cpl FROM fuel_logs WHERE cost > 0 AND liters > 0');
    $avgCpl  = $avgRow['avg_cpl'] ?? 95.00; // fallback ₹95/l
    $fuelCost = $fuelConsumed * (float)$avgCpl;

    try {
        $pdo->beginTransaction();

        DB::run(
            "UPDATE trips SET status = 'Completed', completed_at = NOW(),
             actual_distance_km = ?, fuel_consumed_l = ? WHERE id = ?",
            [$actualDistance, $fuelConsumed, $tripId]
        );
        DB::run(
            "UPDATE vehicles SET odometer_km = odometer_km + ?, status = 'Available' WHERE id = ?",
            [$actualDistance, $trip['vehicle_id']]
        );
        DB::run(
            "UPDATE drivers SET status = 'Available' WHERE id = ?",
            [$trip['driver_id']]
        );
        // Auto-insert fuel log so Reports picks it up
        DB::run(
            "INSERT INTO fuel_logs (vehicle_id, trip_id, liters, cost, log_date)
             VALUES (?, ?, ?, ?, CURDATE())",
            [$trip['vehicle_id'], $tripId, $fuelConsumed, round($fuelCost, 2)]
        );

        $pdo->commit();
        return ['ok' => true, 'reason' => 'Trip completed successfully.'];
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('completeTrip failed: ' . $e->getMessage());
        return ['ok' => false, 'reason' => 'Database error during completion. Please try again.'];
    }
}

// ============================================================
// 3.4 cancelTrip
// ============================================================
function cancelTrip(int $tripId): array {
    $pdo = DB::get();

    $trip = DB::one('SELECT * FROM trips WHERE id = ?', [$tripId]);
    if (!$trip) return ['ok' => false, 'reason' => 'Trip not found.'];

    if ($trip['status'] === 'Draft') {
        // Draft cancel is just a status update — no resource restore needed
        DB::run("UPDATE trips SET status = 'Cancelled' WHERE id = ?", [$tripId]);
        return ['ok' => true, 'reason' => 'Draft trip cancelled.'];
    }

    if ($trip['status'] !== 'Dispatched') {
        return ['ok' => false, 'reason' => "Cannot cancel a trip with status '{$trip['status']}'."];
    }

    try {
        $pdo->beginTransaction();

        DB::run("UPDATE trips    SET status = 'Cancelled' WHERE id = ?",          [$tripId]);
        DB::run("UPDATE vehicles SET status = 'Available' WHERE id = ?",          [$trip['vehicle_id']]);
        DB::run("UPDATE drivers  SET status = 'Available' WHERE id = ?",          [$trip['driver_id']]);

        $pdo->commit();
        return ['ok' => true, 'reason' => 'Trip cancelled and resources restored.'];
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('cancelTrip failed: ' . $e->getMessage());
        return ['ok' => false, 'reason' => 'Database error during cancellation. Please try again.'];
    }
}

// ============================================================
// 3.5 openMaintenance
// ============================================================
function openMaintenance(int $vehicleId, string $description, float $cost): array {
    $pdo = DB::get();

    $vehicle = DB::one('SELECT * FROM vehicles WHERE id = ?', [$vehicleId]);
    if (!$vehicle) return ['ok' => false, 'reason' => 'Vehicle not found.'];
    if ($vehicle['status'] === 'On Trip') {
        return ['ok' => false, 'reason' => "Vehicle [{$vehicle['reg_number']}] is currently On Trip — cannot open maintenance."];
    }
    if ($vehicle['status'] === 'Retired') {
        return ['ok' => false, 'reason' => "Vehicle [{$vehicle['reg_number']}] is Retired — cannot open maintenance."];
    }
    if (empty(trim($description))) {
        return ['ok' => false, 'reason' => 'Description cannot be empty.'];
    }
    if ($cost < 0) {
        return ['ok' => false, 'reason' => 'Cost cannot be negative.'];
    }

    try {
        $pdo->beginTransaction();

        DB::run(
            "INSERT INTO maintenance_logs (vehicle_id, description, cost, status) VALUES (?, ?, ?, 'Open')",
            [$vehicleId, trim($description), $cost]
        );
        DB::run(
            "UPDATE vehicles SET status = 'In Shop' WHERE id = ?",
            [$vehicleId]
        );

        $pdo->commit();
        return ['ok' => true, 'reason' => 'Maintenance opened and vehicle set to In Shop.'];
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('openMaintenance failed: ' . $e->getMessage());
        return ['ok' => false, 'reason' => 'Database error. Please try again.'];
    }
}

// ============================================================
// 3.6 closeMaintenance
// ============================================================
function closeMaintenance(int $maintenanceId): array {
    $pdo = DB::get();

    $log = DB::one('SELECT * FROM maintenance_logs WHERE id = ?', [$maintenanceId]);
    if (!$log)                        return ['ok' => false, 'reason' => 'Maintenance log not found.'];
    if ($log['status'] === 'Closed')  return ['ok' => false, 'reason' => 'Maintenance log is already closed.'];

    $vehicle = DB::one('SELECT * FROM vehicles WHERE id = ?', [$log['vehicle_id']]);

    try {
        $pdo->beginTransaction();

        DB::run(
            "UPDATE maintenance_logs SET status = 'Closed', closed_at = NOW() WHERE id = ?",
            [$maintenanceId]
        );

        // Only restore to Available if NOT Retired (retired stays retired)
        if ($vehicle && $vehicle['status'] !== 'Retired') {
            // Check if there are other OPEN logs for this vehicle
            $openCount = DB::one(
                "SELECT COUNT(*) AS cnt FROM maintenance_logs WHERE vehicle_id = ? AND status = 'Open' AND id != ?",
                [$log['vehicle_id'], $maintenanceId]
            );
            if ((int)($openCount['cnt'] ?? 0) === 0) {
                DB::run("UPDATE vehicles SET status = 'Available' WHERE id = ?", [$log['vehicle_id']]);
            }
        }

        $pdo->commit();
        return ['ok' => true, 'reason' => 'Maintenance closed.'];
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('closeMaintenance failed: ' . $e->getMessage());
        return ['ok' => false, 'reason' => 'Database error. Please try again.'];
    }
}

// ============================================================
// 3.7 Dispatch-eligibility queries
// ============================================================
function getAvailableVehicles(): array {
    return DB::all("SELECT * FROM vehicles WHERE status = 'Available' ORDER BY reg_number");
}

function getAvailableDrivers(): array {
    return DB::all(
        "SELECT id, name, status FROM drivers WHERE status = 'Available' AND license_expiry >= CURDATE() ORDER BY name"
    );
}

// ============================================================
// 3.8 Report / KPI Calculations
// ============================================================

/** Total operational cost per vehicle = fuel + maintenance */
function getVehicleOperationalCosts(): array {
    return DB::all("
        SELECT v.id, v.reg_number, v.name, v.acquisition_cost,
               COALESCE(f.fuel_cost,  0) AS fuel_cost,
               COALESCE(m.maint_cost, 0) AS maint_cost,
               COALESCE(f.fuel_cost, 0) + COALESCE(m.maint_cost, 0) AS total_cost,
               COALESCE(r.revenue, 0)  AS revenue
        FROM vehicles v
        LEFT JOIN (SELECT vehicle_id, SUM(cost) AS fuel_cost  FROM fuel_logs          GROUP BY vehicle_id) f ON f.vehicle_id = v.id
        LEFT JOIN (SELECT vehicle_id, SUM(cost) AS maint_cost FROM maintenance_logs   GROUP BY vehicle_id) m ON m.vehicle_id = v.id
        LEFT JOIN (SELECT vehicle_id, SUM(revenue) AS revenue FROM trips WHERE status='Completed' GROUP BY vehicle_id) r ON r.vehicle_id = v.id
        WHERE v.status != 'Retired'
        ORDER BY v.reg_number
    ");
}

/** Fuel efficiency per vehicle: total actual_distance / total fuel consumed */
function getVehicleFuelEfficiency(): array {
    return DB::all("
        SELECT v.reg_number, v.name,
               COALESCE(SUM(t.actual_distance_km), 0) AS total_distance,
               COALESCE(SUM(fl.liters), 0)            AS total_liters,
               CASE WHEN SUM(fl.liters) > 0
                    THEN ROUND(SUM(t.actual_distance_km) / SUM(fl.liters), 2)
                    ELSE 0 END AS km_per_litre
        FROM vehicles v
        LEFT JOIN trips     t  ON t.vehicle_id = v.id AND t.status = 'Completed'
        LEFT JOIN fuel_logs fl ON fl.vehicle_id = v.id
        WHERE v.status != 'Retired'
        GROUP BY v.id, v.reg_number, v.name
        ORDER BY km_per_litre DESC
    ");
}

/** Fleet utilisation = On Trip / non-Retired */
function getFleetUtilisation(): float {
    $total   = DB::one("SELECT COUNT(*) AS c FROM vehicles WHERE status != 'Retired'");
    $on_trip = DB::one("SELECT COUNT(*) AS c FROM vehicles WHERE status = 'On Trip'");
    $total   = (int)($total['c'] ?? 0);
    if ($total === 0) return 0.0;
    return round(((int)($on_trip['c'] ?? 0)) / $total * 100, 1);
}
