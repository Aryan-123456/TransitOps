-- TransitOps Database Schema
-- Run this file first, then run sql/seed.php

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS expenses;
DROP TABLE IF EXISTS fuel_logs;
DROP TABLE IF EXISTS maintenance_logs;
DROP TABLE IF EXISTS trips;
DROP TABLE IF EXISTS drivers;
DROP TABLE IF EXISTS vehicles;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(191) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('FleetManager','Driver','SafetyOfficer','FinancialAnalyst') NOT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE vehicles (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  reg_number       VARCHAR(50)  UNIQUE NOT NULL,
  name             VARCHAR(100) NOT NULL,
  type             VARCHAR(50)  NOT NULL,
  max_load_kg      DECIMAL(10,2) NOT NULL,
  odometer_km      DECIMAL(12,2) NOT NULL DEFAULT 0,
  acquisition_cost DECIMAL(12,2) NOT NULL,
  status           ENUM('Available','On Trip','In Shop','Retired') NOT NULL DEFAULT 'Available',
  region           VARCHAR(100) DEFAULT NULL,
  created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_vehicles_status (status)
);

CREATE TABLE drivers (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  name             VARCHAR(100) NOT NULL,
  license_number   VARCHAR(50)  UNIQUE NOT NULL,
  license_category VARCHAR(20)  NOT NULL,
  license_expiry   DATE         NOT NULL,
  contact_number   VARCHAR(20),
  safety_score     DECIMAL(4,1) DEFAULT 100.0,
  status           ENUM('Available','On Trip','Off Duty','Suspended') NOT NULL DEFAULT 'Available',
  created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_drivers_status (status)
);

CREATE TABLE trips (
  id                  INT AUTO_INCREMENT PRIMARY KEY,
  source              VARCHAR(150) NOT NULL,
  destination         VARCHAR(150) NOT NULL,
  vehicle_id          INT NOT NULL,
  driver_id           INT NOT NULL,
  cargo_weight_kg     DECIMAL(10,2) NOT NULL,
  planned_distance_km DECIMAL(10,2) NOT NULL,
  actual_distance_km  DECIMAL(10,2) DEFAULT NULL,
  fuel_consumed_l     DECIMAL(10,2) DEFAULT NULL,
  revenue             DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Delivery fee / trip revenue (manual entry)',
  status              ENUM('Draft','Dispatched','Completed','Cancelled') NOT NULL DEFAULT 'Draft',
  notes               TEXT DEFAULT NULL,
  created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  dispatched_at       TIMESTAMP NULL,
  completed_at        TIMESTAMP NULL,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  FOREIGN KEY (driver_id)  REFERENCES drivers(id),
  INDEX idx_trips_status     (status),
  INDEX idx_trips_vehicle_id (vehicle_id),
  INDEX idx_trips_driver_id  (driver_id)
);

CREATE TABLE maintenance_logs (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  vehicle_id  INT NOT NULL,
  description VARCHAR(255) NOT NULL,
  cost        DECIMAL(12,2) DEFAULT 0,
  status      ENUM('Open','Closed') NOT NULL DEFAULT 'Open',
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  closed_at   TIMESTAMP NULL,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  INDEX idx_maintenance_status (status),
  INDEX idx_maintenance_vehicle (vehicle_id)
);

CREATE TABLE fuel_logs (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  vehicle_id INT NOT NULL,
  trip_id    INT DEFAULT NULL,
  liters     DECIMAL(10,2) NOT NULL,
  cost       DECIMAL(12,2) NOT NULL,
  log_date   DATE NOT NULL,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  FOREIGN KEY (trip_id)    REFERENCES trips(id),
  INDEX idx_fuel_vehicle (vehicle_id)
);

CREATE TABLE expenses (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  vehicle_id   INT NOT NULL,
  trip_id      INT DEFAULT NULL,
  type         VARCHAR(50)  NOT NULL,
  amount       DECIMAL(12,2) NOT NULL,
  description  VARCHAR(255) DEFAULT NULL,
  expense_date DATE NOT NULL,
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  FOREIGN KEY (trip_id)    REFERENCES trips(id),
  INDEX idx_expenses_vehicle (vehicle_id)
);
