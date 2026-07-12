<?php
// ============================================================
// TransitOps — Reusable Layout: Header / Sidebar / Topbar
// Include at the top of every page.
// Expected variables from calling page:
//   $pageTitle  string   — shown in topbar and <title>
//   $currentNav string   — active sidebar item key
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';

$_user = requireLogin();
$_flash = flashGet();

$_navItems = [
    'dashboard'     => ['icon' => '⊞',  'label' => 'Dashboard',        'url' => PUBLIC_URL . '/dashboard.php'],
    'vehicles'      => ['icon' => '🚐', 'label' => 'Vehicles',          'url' => PUBLIC_URL . '/vehicles.php'],
    'drivers'       => ['icon' => '👤', 'label' => 'Drivers',           'url' => PUBLIC_URL . '/drivers.php'],
    'trips'         => ['icon' => '📍', 'label' => 'Trip Dispatching',  'url' => PUBLIC_URL . '/trips.php'],
    'maintenance'   => ['icon' => '🔧', 'label' => 'Maintenance',       'url' => PUBLIC_URL . '/maintenance.php'],
    'fuel_expenses' => ['icon' => '⛽', 'label' => 'Fuel & Expenses',   'url' => PUBLIC_URL . '/fuel_expenses.php'],
    'reports'       => ['icon' => '📊', 'label' => 'Reports',           'url' => PUBLIC_URL . '/reports.php'],
    'settings'      => ['icon' => '⚙',  'label' => 'Settings',          'url' => PUBLIC_URL . '/settings.php'],
];

$_allowedNav = [];
switch ($_user['role']) {
    case 'FleetManager':
        $_allowedNav = ['dashboard', 'vehicles', 'drivers', 'trips', 'maintenance', 'fuel_expenses', 'reports', 'settings'];
        break;
    case 'Driver':
        $_allowedNav = ['dashboard', 'vehicles', 'trips', 'fuel_expenses', 'settings'];
        break;
    case 'SafetyOfficer':
        $_allowedNav = ['dashboard', 'vehicles', 'drivers', 'trips', 'settings'];
        break;
    case 'FinancialAnalyst':
        $_allowedNav = ['dashboard', 'vehicles', 'trips', 'maintenance', 'fuel_expenses', 'reports', 'settings'];
        break;
}

// Filter the navigation items so they are hidden from the DOM entirely if unauthorized
$_navItems = array_intersect_key($_navItems, array_flip($_allowedNav));

$_roleBadge = [
    'FleetManager'     => 'badge-orange',
    'Driver'           => 'badge-blue',
    'SafetyOfficer'    => 'badge-green',
    'FinancialAnalyst' => 'badge-purple',
][$_user['role']] ?? 'badge-gray';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= clean($pageTitle ?? 'Dashboard') ?> — <?= APP_NAME ?></title>
  <meta name="description" content="TransitOps Fleet Management System — <?= clean($pageTitle ?? 'Dashboard') ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="icon" type="image/svg+xml" href="<?= PUBLIC_URL ?>/assets/favicon.svg">
  <link rel="stylesheet" href="<?= PUBLIC_URL ?>/assets/style.css">
  <script>
    // Initialize theme before rendering to prevent FOUC
    const savedTheme = localStorage.getItem('theme') || 'dark';
    document.documentElement.setAttribute('data-theme', savedTheme);

    function toggleTheme() {
      const current = document.documentElement.getAttribute('data-theme');
      const next = current === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      localStorage.setItem('theme', next);
    }
  </script>
</head>
<body>
<div class="app-layout">

  <!-- ===================== SIDEBAR ===================== -->
  <aside class="sidebar">
    <div class="sidebar-brand">
      <div class="brand-icon">T</div>
      <div class="brand-text">
        <span class="brand-name"><?= APP_NAME ?></span>
        <span class="brand-sub">Fleet Management</span>
      </div>
    </div>

    <nav class="sidebar-nav">
      <?php foreach ($_navItems as $key => $item): ?>
        <a href="<?= $item['url'] ?>"
           class="nav-item <?= ($currentNav ?? '') === $key ? 'active' : '' ?>">
          <span class="nav-icon"><?= $item['icon'] ?></span>
          <span class="nav-label"><?= $item['label'] ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
      <div class="sidebar-user">
        <div class="user-avatar"><?= strtoupper(substr($_user['name'], 0, 1)) ?></div>
        <div class="user-info">
          <div class="user-name"><?= clean($_user['name']) ?></div>
          <div class="user-role"><?= clean($_user['role']) ?></div>
        </div>
      </div>
      <a href="<?= PUBLIC_URL ?>/logout.php" class="logout-btn" title="Logout">⏻</a>
    </div>
  </aside>

  <!-- ===================== MAIN AREA ===================== -->
  <div class="main-area">

    <!-- Topbar -->
    <header class="topbar">
      <div class="topbar-left">
        <h1 class="page-title"><?= clean($pageTitle ?? 'Dashboard') ?></h1>
      </div>
      <div class="topbar-right">
        <button class="btn btn-sm btn-ghost" onclick="toggleTheme()" title="Toggle Light/Dark Mode" style="font-size:16px; padding:4px 8px;">🌗</button>
        <span class="badge <?= $_roleBadge ?>"><?= clean($_user['role']) ?></span>
        <a href="<?= PUBLIC_URL ?>/logout.php" class="btn btn-sm btn-ghost">Logout</a>
      </div>
    </header>

    <!-- Flash messages -->
    <?php if ($_flash): ?>
      <?php $cls = $_flash['type'] === 'success' ? 'alert-success' : ($_flash['type'] === 'error' ? 'alert-error' : 'alert-info'); ?>
      <div class="alert <?= $cls ?> flash-msg" id="flashMsg">
        <?= clean($_flash['msg']) ?>
        <button class="alert-close" onclick="this.parentElement.remove()">×</button>
      </div>
    <?php endif; ?>

    <!-- Page content starts here -->
    <main class="content">
