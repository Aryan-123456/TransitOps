<?php
// ============================================================
// TransitOps — Reports & Analytics
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/rules.php';
require_once __DIR__ . '/../includes/helpers.php';

$pageTitle  = 'Reports & Analytics';
$currentNav = 'reports';

requireRole(['FleetManager', 'FinancialAnalyst']);
$isFinance = isFinancialAnalyst();

// ---- KPIs ----
$totalRevenue  = DB::one("SELECT COALESCE(SUM(revenue),0) AS s FROM trips WHERE status='Completed'")['s'] ?? 0;
$totalFuel     = DB::one("SELECT COALESCE(SUM(cost),0)    AS s FROM fuel_logs")['s'] ?? 0;
$totalMaint    = DB::one("SELECT COALESCE(SUM(cost),0)    AS s FROM maintenance_logs WHERE status='Closed'")['s'] ?? 0;
$totalExpenses = DB::one("SELECT COALESCE(SUM(amount),0)  AS s FROM expenses")['s'] ?? 0;
$utilPct       = getFleetUtilisation();
$completedTrips= DB::one("SELECT COUNT(*) AS c FROM trips WHERE status='Completed'")['c'] ?? 0;
$totalTrips    = DB::one("SELECT COUNT(*) AS c FROM trips")['c'] ?? 0;

// ---- Fuel efficiency per vehicle ----
$efficiency = getVehicleFuelEfficiency();

// ---- Operational costs per vehicle ----
$opCosts = getVehicleOperationalCosts();

// ---- ROI per vehicle ----
// ROI = (revenue - (fuel + maintenance + expenses)) / acquisition_cost
$roiData = DB::all("
    SELECT v.id, v.reg_number, v.name, v.acquisition_cost,
           COALESCE(r.rev, 0)   AS revenue,
           COALESCE(f.fc, 0)    AS fuel_cost,
           COALESCE(m.mc, 0)    AS maint_cost,
           COALESCE(ex.ec, 0)   AS exp_cost
    FROM vehicles v
    LEFT JOIN (SELECT vehicle_id, SUM(revenue) AS rev FROM trips WHERE status='Completed' GROUP BY vehicle_id)   r  ON r.vehicle_id  = v.id
    LEFT JOIN (SELECT vehicle_id, SUM(cost)    AS fc  FROM fuel_logs        GROUP BY vehicle_id)                  f  ON f.vehicle_id  = v.id
    LEFT JOIN (SELECT vehicle_id, SUM(cost)    AS mc  FROM maintenance_logs GROUP BY vehicle_id)                  m  ON m.vehicle_id  = v.id
    LEFT JOIN (SELECT vehicle_id, SUM(amount)  AS ec  FROM expenses         GROUP BY vehicle_id)                  ex ON ex.vehicle_id = v.id
    WHERE v.status != 'Retired'
    ORDER BY v.reg_number
");

// JSON for charts
$efficiencyJson = json_encode($efficiency);
$costJson       = json_encode($opCosts);

include __DIR__ . '/../includes/layout_header.php';
?>
<script>window.API_URL = '<?= BASE_URL ?>';</script>

<!-- KPI Row -->
<div class="kpi-grid">
  <?php if ($isFinance): ?>
  <div class="kpi-card">
    <div class="kpi-icon">💰</div>
    <div class="kpi-value" style="font-size:22px"><?= money((float)$totalRevenue) ?></div>
    <div class="kpi-label">Total Revenue</div>
    <div class="kpi-sub"><?= $completedTrips ?> completed trips</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-icon">⛽</div>
    <div class="kpi-value" style="font-size:22px"><?= money((float)$totalFuel) ?></div>
    <div class="kpi-label">Total Fuel Cost</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-icon">🔧</div>
    <div class="kpi-value" style="font-size:22px"><?= money((float)$totalMaint) ?></div>
    <div class="kpi-label">Maintenance Cost</div>
  </div>
  <?php endif; ?>
  <div class="kpi-card">
    <div class="kpi-icon">📊</div>
    <div class="kpi-value"><?= $utilPct ?>%</div>
    <div class="kpi-label">Fleet Utilisation</div>
  </div>
</div>

<?php if ($isFinance): ?>
<!-- CSV Exports -->
<div class="toolbar mb-6">
  <span class="text-muted text-sm">Export data:</span>
  <a href="../api/export_csv.php?type=trips"    class="btn btn-sm btn-ghost">📄 Trips CSV</a>
  <a href="../api/export_csv.php?type=fuel"     class="btn btn-sm btn-ghost">⛽ Fuel CSV</a>
  <a href="../api/export_csv.php?type=expenses" class="btn btn-sm btn-ghost">💸 Expenses CSV</a>
</div>
<?php endif; ?>

<!-- Charts -->
<div class="two-col mb-6">
  <div class="card">
    <div class="card-header">
      <div class="card-title">Fuel Efficiency (km / Litre)</div>
    </div>
    <div class="chart-wrap">
      <canvas id="efficiencyChart"></canvas>
    </div>
  </div>
  <?php if ($isFinance): ?>
  <div class="card">
    <div class="card-header">
      <div class="card-title">Operational Cost Breakdown</div>
    </div>
    <div class="chart-wrap">
      <canvas id="costChart"></canvas>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php if ($isFinance): ?>
<!-- ROI Table -->
<div class="card" style="padding:0">
  <div class="card-header" style="padding:14px 20px 0">
    <div class="card-title">Vehicle ROI Analysis</div>
    <div class="text-muted text-sm">ROI = (Revenue − Costs) ÷ Acquisition Cost</div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Vehicle</th>
          <th>Acquisition Cost</th>
          <th>Revenue</th>
          <th>Fuel Cost</th>
          <th>Maintenance</th>
          <th>Other Exp.</th>
          <th>Net Profit</th>
          <th>ROI %</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($roiData)): ?>
        <tr><td colspan="8" class="empty-state">No data yet.</td></tr>
        <?php else: ?>
        <?php foreach ($roiData as $row): ?>
        <?php
          $totalCost  = $row['fuel_cost'] + $row['maint_cost'] + $row['exp_cost'];
          $net        = $row['revenue'] - $totalCost;
          $roi        = $row['acquisition_cost'] > 0 ? ($net / $row['acquisition_cost'] * 100) : 0;
          $roiClass   = $roi >= 0 ? 'roi-positive' : 'roi-negative';
        ?>
        <tr>
          <td class="td-primary">
            <?= clean($row['reg_number']) ?>
            <div class="text-muted text-sm"><?= clean($row['name']) ?></div>
          </td>
          <td><?= money((float)$row['acquisition_cost']) ?></td>
          <td class="roi-positive"><?= money((float)$row['revenue']) ?></td>
          <td class="text-muted"><?= money((float)$row['fuel_cost']) ?></td>
          <td class="text-muted"><?= money((float)$row['maint_cost']) ?></td>
          <td class="text-muted"><?= money((float)$row['exp_cost']) ?></td>
          <td class="<?= $net >= 0 ? 'roi-positive' : 'roi-negative' ?> fw-600"><?= money($net) ?></td>
          <td class="<?= $roiClass ?> fw-600"><?= number_format($roi, 2) ?>%</td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- Inject Chart.js & init -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
  initReportCharts(<?= $efficiencyJson ?>, <?= $costJson ?>);
});
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
