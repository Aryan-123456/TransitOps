# TransitOps — Architecture, Schema & Rules Spec
**Stack:** Plain PHP (no framework) + MySQL
**Purpose:** Implementation instructions for a coding agent. Follow this exactly — the business rules section is the highest-scoring part of the hackathon brief.

---

## 1. Architecture

### 1.1 Folder structure
```
/transitops
  /public                 -> web root (only files reachable via browser)
    index.php             -> login/redirect
    dashboard.php
    vehicles.php
    drivers.php
    trips.php
    maintenance.php
    fuel_expenses.php
    reports.php
    logout.php
    /assets
      style.css
      app.js
  /includes                -> not web-accessible, put outside public root if possible
    db.php                 -> PDO connection (singleton)
    auth.php                -> session helpers, requireLogin(), requireRole()
    rules.php               -> ALL business logic lives here (see section 3)
    helpers.php              -> validation, formatting helpers
  /api                      -> JSON endpoints for AJAX (dashboard filters, status updates, CSV export)
    dashboard_kpis.php
    trip_action.php          -> dispatch/complete/cancel
    maintenance_action.php   -> open/close
    export_csv.php
  /sql
    schema.sql
    seed.sql
  /config
    config.php              -> DB creds, env-style constants
```

### 1.2 Request flow rule
Every page in `/public` must, as its **first lines**, call `requireLogin()` and `requireRole([...])` from `auth.php`. No page trusts client-side role checks alone — role gating happens server-side on every request, including `/api` endpoints.

### 1.3 Data flow rule
No page or API endpoint writes to the database directly with raw SQL for anything that touches a status field (`vehicles.status`, `drivers.status`, `trips.status`, `maintenance_logs.status`). All status-changing writes go through the functions in `rules.php`. This is non-negotiable — it's what keeps the business rules centralized and consistent, and it's exactly what the hackathon's "Mandatory Business Rules" section is scoring.

### 1.4 Connection pattern
Single PDO instance via `db.php`, `ERRMODE_EXCEPTION` on, prepared statements everywhere (no string-concatenated SQL, ever — this is a security requirement, not a style preference).

---

## 2. Database Schema (MySQL)

```sql
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(191) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('FleetManager','Driver','SafetyOfficer','FinancialAnalyst') NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE vehicles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  reg_number VARCHAR(50) UNIQUE NOT NULL,
  name VARCHAR(100) NOT NULL,
  type VARCHAR(50) NOT NULL,
  max_load_kg DECIMAL(10,2) NOT NULL,
  odometer_km DECIMAL(12,2) NOT NULL DEFAULT 0,
  acquisition_cost DECIMAL(12,2) NOT NULL,
  status ENUM('Available','On Trip','In Shop','Retired') NOT NULL DEFAULT 'Available',
  region VARCHAR(100) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE drivers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  license_number VARCHAR(50) UNIQUE NOT NULL,
  license_category VARCHAR(20) NOT NULL,
  license_expiry DATE NOT NULL,
  contact_number VARCHAR(20),
  safety_score DECIMAL(4,1) DEFAULT 100.0,
  status ENUM('Available','On Trip','Off Duty','Suspended') NOT NULL DEFAULT 'Available',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE trips (
  id INT AUTO_INCREMENT PRIMARY KEY,
  source VARCHAR(150) NOT NULL,
  destination VARCHAR(150) NOT NULL,
  vehicle_id INT NOT NULL,
  driver_id INT NOT NULL,
  cargo_weight_kg DECIMAL(10,2) NOT NULL,
  planned_distance_km DECIMAL(10,2) NOT NULL,
  actual_distance_km DECIMAL(10,2) DEFAULT NULL,
  fuel_consumed_l DECIMAL(10,2) DEFAULT NULL,
  status ENUM('Draft','Dispatched','Completed','Cancelled') NOT NULL DEFAULT 'Draft',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  dispatched_at TIMESTAMP NULL,
  completed_at TIMESTAMP NULL,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  FOREIGN KEY (driver_id) REFERENCES drivers(id)
);

CREATE TABLE maintenance_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  vehicle_id INT NOT NULL,
  description VARCHAR(255) NOT NULL,
  cost DECIMAL(12,2) DEFAULT 0,
  status ENUM('Open','Closed') NOT NULL DEFAULT 'Open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  closed_at TIMESTAMP NULL,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id)
);

CREATE TABLE fuel_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  vehicle_id INT NOT NULL,
  trip_id INT DEFAULT NULL,
  liters DECIMAL(10,2) NOT NULL,
  cost DECIMAL(12,2) NOT NULL,
  log_date DATE NOT NULL,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  FOREIGN KEY (trip_id) REFERENCES trips(id)
);

CREATE TABLE expenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  vehicle_id INT NOT NULL,
  type VARCHAR(50) NOT NULL,        -- e.g. 'Toll', 'Maintenance', 'Other'
  amount DECIMAL(12,2) NOT NULL,
  expense_date DATE NOT NULL,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id)
);
```

**Indexes to add:** `vehicles.status`, `drivers.status`, `trips.status`, `trips.vehicle_id`, `trips.driver_id` — the dashboard and dispatch-eligibility queries filter on these constantly.

---

## 3. Business Rules Layer (`includes/rules.php`)

Every function below wraps its writes in a single MySQL transaction (`beginTransaction()` / `commit()` / `rollBack()` on exception). This guarantees vehicle+driver status never desyncs.

### 3.1 `canDispatch($vehicle, $driver, $cargoWeight): array [bool $ok, string $reason]`
Checks, in order (fail fast, return the first violated reason):
1. `$vehicle->status === 'Available'`
2. `$driver->status === 'Available'`
3. `$driver->license_expiry >= today`
4. `$driver->status !== 'Suspended'` (redundant with #2 but check explicitly — Suspended must never slip through)
5. `$cargoWeight <= $vehicle->max_load_kg`

### 3.2 `dispatchTrip($tripId)`
- Re-validates with `canDispatch()` at write time (never trust a stale page load)
- Sets `trips.status = 'Dispatched'`, `dispatched_at = now`
- Sets `vehicles.status = 'On Trip'`
- Sets `drivers.status = 'On Trip'`
- All three writes in one transaction

### 3.3 `completeTrip($tripId, $finalOdometer, $fuelConsumed)`
- Only valid if `trips.status === 'Dispatched'`
- Sets `trips.status = 'Completed'`, `completed_at = now`, stores `actual_distance_km` (final odometer − odometer at dispatch, or just accept as input per the form) and `fuel_consumed_l`
- Updates `vehicles.odometer_km`
- Sets `vehicles.status = 'Available'`
- Sets `drivers.status = 'Available'`
- Inserts a `fuel_logs` row from the fuel consumed (so Reports picks it up automatically)

### 3.4 `cancelTrip($tripId)`
- Only valid if `trips.status === 'Dispatched'` (cancelling a Draft is just a delete/status update, no restore needed)
- Sets `trips.status = 'Cancelled'`
- Restores `vehicles.status = 'Available'`, `drivers.status = 'Available'`

### 3.5 `openMaintenance($vehicleId, $description, $cost)`
- Inserts `maintenance_logs` row with `status = 'Open'`
- Sets `vehicles.status = 'In Shop'`
- **Guard:** reject if `vehicles.status === 'On Trip'` (can't send an in-use vehicle to the shop — surface this as a validation error)

### 3.6 `closeMaintenance($maintenanceId)`
- Sets `maintenance_logs.status = 'Closed'`, `closed_at = now`
- Sets `vehicles.status = 'Available'` **unless** `vehicles.status === 'Retired'` (retired vehicles stay retired — check this explicitly)

### 3.7 Dispatch-eligibility queries (used to populate dropdowns)
- Vehicle picker: `SELECT * FROM vehicles WHERE status = 'Available'` — this alone satisfies "Retired or In Shop vehicles must never appear in dispatch selection" since only `Available` is ever listed.
- Driver picker: `SELECT * FROM drivers WHERE status = 'Available' AND license_expiry >= CURDATE()`

### 3.8 Cost & report calculations (`includes/helpers.php` or `reports.php`)
- **Total operational cost per vehicle** = `SUM(fuel_logs.cost) + SUM(maintenance_logs.cost)` for that vehicle (join both tables, group by vehicle)
- **Fuel efficiency** = `trips.actual_distance_km / fuel_logs.liters` (aggregate per vehicle: total distance / total liters)
- **Fleet utilization %** = `(vehicles WHERE status = 'On Trip') / (total non-Retired vehicles) * 100`
- **Vehicle ROI** = `(Revenue − (Maintenance + Fuel)) / Acquisition Cost` — note: revenue isn't in the schema; add a `revenue` field to `trips` or `expenses` (or treat as a manual per-vehicle input) since the brief references it but doesn't define its source. Flag this decision back to Aryan before building — don't silently invent a revenue source.

---

## 4. Best Practices for the Coding Agent

1. **Prepared statements only.** Every query with user input uses PDO `prepare()` + bound params. No exceptions, no string interpolation into SQL.
2. **Never trust client-side state.** Every status transition re-checks the current DB state inside the transaction, not just what the form/page last rendered — two users could act concurrently.
3. **Password hashing:** `password_hash($pw, PASSWORD_DEFAULT)` on registration/seed, `password_verify()` on login. Never store plaintext.
4. **CSRF protection:** minimum viable — a session token hidden field on every POST form, checked before processing.
5. **Input validation:** validate types/ranges server-side even though the form already restricts them client-side (e.g. cargo weight must be numeric and > 0).
6. **Transactions around every multi-table write** (see section 3) — this is the single most important practice for this project, since almost every scored rule is a multi-table status transition.
7. **Consistent error handling:** rule violations (e.g. `canDispatch` fails) should return a clear reason string that the UI displays inline, not a generic "error occurred."
8. **Keep `/includes` and `/config` outside the web root** if the hosting setup allows it; if not (e.g. shared XAMPP `htdocs`), at minimum block direct access via `.htaccess`.
9. **Seed data:** `sql/seed.sql` should include the exact Example Workflow entities (Van-05, 500kg capacity; driver Alex, valid license) so the judge-facing demo can be run immediately without manual setup.
10. **CSV export:** stream directly with `header('Content-Type: text/csv')` + `fputcsv()` — no external library needed.

---

## 5. Build Order (matches the 8-hour plan)
1. `sql/schema.sql` + `sql/seed.sql`
2. `includes/db.php`, `includes/auth.php` (login, session, RBAC guard)
3. Vehicle + Driver CRUD pages
4. `includes/rules.php` — trip lifecycle functions (this is the core scored logic)
5. Trip pages wired to rules.php
6. Maintenance pages wired to rules.php
7. Fuel/Expense logging + cost rollups
8. Dashboard KPIs + Reports/CSV export
9. Run the exact Example Workflow (section 5 of the brief) end-to-end as a smoke test

---

## 6. Open decision to flag before coding starts
- **ROI's "Revenue" field has no defined source in the brief.** Recommend adding a `revenue` column to `trips` (entered manually per trip, e.g. delivery fee) so ROI has something real to compute against. Confirm with Aryan before the agent builds this in.
