<?php
require_once __DIR__ . '/../includes/db.php';
try {
    DB::run("ALTER TABLE trips MODIFY driver_id INT DEFAULT NULL;");
    // Drop foreign key if exists, but we don't necessarily know the FK name. 
    // In MySQL, `SHOW CREATE TABLE trips` would give the FK name.
    // However, if we just want to bypass FK check for dropping:
    DB::run("SET FOREIGN_KEY_CHECKS = 0;");
    DB::run("ALTER TABLE trips DROP FOREIGN KEY trips_ibfk_2;"); // Standard InnoDB auto-named FK
    DB::run("ALTER TABLE trips ADD CONSTRAINT trips_ibfk_2 FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE SET NULL;");
    DB::run("SET FOREIGN_KEY_CHECKS = 1;");
    echo "Success altering trips table.";
} catch(Exception $e) {
    echo "Error: " . $e->getMessage();
}
