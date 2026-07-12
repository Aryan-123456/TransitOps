<?php
// ============================================================
// TransitOps — Central Configuration
// ============================================================
// Copy this file or edit values to match your environment.

// ----- Database -------------------------------------------------
define('DB_HOST',    'localhost');
define('DB_PORT',    '3306');
define('DB_NAME',    'transitops');
define('DB_USER',    'root');
define('DB_PASS',    '');          // Change for production!
define('DB_CHARSET', 'utf8mb4');

// ----- Application ----------------------------------------------
define('APP_NAME',   'TransitOps');
define('APP_VERSION','1.0.0');

// Base URL — adjust if running in a sub-folder.
// Examples:
//   XAMPP in htdocs/transitops  → '/transitops'
//   Domain root                 → ''
define('BASE_URL', '/transitops');

define('PUBLIC_URL',  BASE_URL . '/public');
define('API_URL',     BASE_URL . '/api');

// ----- Security -------------------------------------------------
// Secret used to strengthen CSRF tokens (change in production!)
define('CSRF_SECRET', 'T@4nZ!kP8mQw#Rx2');

// Session cookie lifetime in seconds (8 hours)
define('SESSION_LIFETIME', 28800);

// ----- Paths (server-side) --------------------------------------
define('ROOT_PATH',     dirname(__DIR__));
define('INCLUDES_PATH', ROOT_PATH . '/includes');
define('PUBLIC_PATH',   ROOT_PATH . '/public');

// ----- Timezone -------------------------------------------------
date_default_timezone_set('Asia/Kolkata');

// ----- Error handling -------------------------------------------
// In production: set to 0 / log to file
ini_set('display_errors', 1);
error_reporting(E_ALL);
