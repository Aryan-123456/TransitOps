<?php
// ============================================================
// TransitOps — PDO Singleton
// ============================================================
require_once __DIR__ . '/../config/config.php';

class DB {
    private static ?PDO $instance = null;

    public static function get(): PDO {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
            );
            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
            } catch (PDOException $e) {
                // Never expose DB credentials in output
                error_log('DB connection failed: ' . $e->getMessage());
                http_response_code(500);
                die(json_encode(['ok' => false, 'message' => 'Database connection failed. Check config.php.']));
            }
        }
        return self::$instance;
    }

    // Convenience query helpers
    public static function run(string $sql, array $params = []): PDOStatement {
        $stmt = self::get()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function one(string $sql, array $params = []): array|false {
        return self::run($sql, $params)->fetch();
    }

    public static function all(string $sql, array $params = []): array {
        return self::run($sql, $params)->fetchAll();
    }

    public static function lastId(): string {
        return self::get()->lastInsertId();
    }
}
