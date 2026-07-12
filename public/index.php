<?php
// ============================================================
// TransitOps — Login Page  (index.php)
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

// Already logged in → go to dashboard
if (currentUser()) {
    header('Location: ' . PUBLIC_URL . '/dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please refresh and try again.';
    } else {
        $email = postStr('email');
        $pass  = postStr('password');
        if (empty($email) || empty($pass)) {
            $error = 'Please enter your email and password.';
        } elseif (!login($email, $pass)) {
            $error = 'Invalid email or password.';
        } else {
            header('Location: ' . PUBLIC_URL . '/dashboard.php');
            exit;
        }
    }
}

$csrfToken = generateCsrfToken();
$expired   = !empty($_GET['expired']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In — <?= APP_NAME ?></title>
  <meta name="description" content="TransitOps Fleet Management — Secure Login">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="icon" type="image/svg+xml" href="<?= PUBLIC_URL ?>/assets/favicon.svg">
  <link rel="stylesheet" href="<?= PUBLIC_URL ?>/assets/style.css">
</head>
<body>
<div class="login-page">
  <div class="login-container">

    <!-- Brand -->
    <div class="login-brand">
      <div class="login-brand-icon">T</div>
      <div>
        <div class="login-brand-name"><?= APP_NAME ?></div>
        <div class="login-brand-sub">Fleet Operations Platform</div>
      </div>
    </div>

    <!-- Card -->
    <div class="login-card">
      <h1 class="login-title">Sign in to your account</h1>
      <p class="login-subtitle">Enter your credentials to access the dashboard</p>

      <?php if ($expired): ?>
        <div class="alert alert-warning" style="margin-bottom:16px">Session expired. Please sign in again.</div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-error" style="margin-bottom:16px"><?= clean($error) ?></div>
      <?php endif; ?>

      <form class="login-form" method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

        <div class="form-group">
          <label for="email">Email Address</label>
          <input type="email" id="email" name="email"
                 value="<?= clean($_POST['email'] ?? '') ?>"
                 placeholder="you@company.com" required autofocus>
        </div>

        <div class="form-group" style="margin-top:14px">
          <label for="password">Password</label>
          <input type="password" id="password" name="password"
                 placeholder="••••••••" required>
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;margin-top:20px;padding:10px;">
          Sign In
        </button>
      </form>
    </div>



    <p style="text-align:center;color:var(--text-muted);font-size:11px;margin-top:20px">
      <?= APP_NAME ?> v<?= APP_VERSION ?>
    </p>
  </div>
</div>
<div id="toastContainer" class="toast-container"></div>
<script src="<?= PUBLIC_URL ?>/assets/app.js"></script>
</body>
</html>
