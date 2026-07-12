# TransitOps — Setup Guide

## Prerequisites
- XAMPP / WAMP / any PHP 8.0+ server with MySQL
- PHP extensions: PDO, PDO_MySQL

## Step-by-Step Setup

### 1. Place Files
Copy the `TransitOps` folder into your web server's root:
- XAMPP: `C:/xampp/htdocs/transitops/`
- WAMP: `C:/wamp64/www/transitops/`

### 2. Create the Database
Open phpMyAdmin → New → Database name: `transitops` → Create

### 3. Run the Schema
In phpMyAdmin → Select `transitops` → Import → choose `sql/schema.sql` → Go

### 4. Configure Credentials
Edit `config/config.php`:
```php
define('DB_USER', 'root');
define('DB_PASS', '');         // your MySQL password
define('BASE_URL', '/transitops');
```

### 5. Seed the Database
Visit: `http://localhost/transitops/sql/seed.php`

You should see seeding output. Then **delete or restrict seed.php**.

### 6. Open the App
Go to: `http://localhost/transitops/public/index.php`

## Demo Login Credentials
All passwords: `password123`

| Role | Email |
|------|-------|
| Fleet Manager | fleet@transitops.com |
| Driver | driver@transitops.com |
| Safety Officer | safety@transitops.com |
| Financial Analyst | finance@transitops.com |

## Hackathon Smoke Test (Example Workflow)
1. Login as FleetManager → Dashboard shows fleet overview
2. Vehicles page → VAN-05 is Available, 500 kg capacity
3. Trips page → Draft trip (VAN-05 + Alex, 480 kg) is ready
4. Click **Dispatch** → VAN-05 + Alex → On Trip
5. Try to dispatch VAN-05 again → blocked (On Trip)
6. Click **Complete** → enter odometer + fuel → VAN-05/Alex → Available
7. Maintenance → Open on VAN-05 → In Shop
8. Try to dispatch VAN-05 → blocked (In Shop)
9. Close maintenance → VAN-05 → Available
10. Reports → Check ROI, fuel efficiency, CSV export

## File Structure
```
transitops/
├── api/              AJAX JSON endpoints
├── config/           DB credentials (.htaccess protected)
├── includes/         Business logic (.htaccess protected)
├── public/           Web-accessible pages
│   └── assets/       CSS + JS
└── sql/              Schema + seeder
```
