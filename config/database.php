<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
// ===================================================
// Kuro Atelier - Database Connection (PDO)
// Supports Port 3307 (MariaDB XAMPP) & 3306 (Standard MySQL)
// Supports .env / config.local.php & Environment Variables
// ===================================================

class Database {
    private static ?PDO $instance = null;
    private static bool $envLoaded = false;

    public static function loadEnv(): void {
        if (self::$envLoaded) {
            return;
        }
        self::$envLoaded = true;

        $localConfig = __DIR__ . '/config.local.php';
        if (is_file($localConfig)) {
            $cfg = require $localConfig;
            if (is_array($cfg)) {
                foreach ($cfg as $k => $v) {
                    if (is_string($k) && getenv($k) === false && !isset($_ENV[$k])) {
                        @putenv("{$k}={$v}");
                        $_ENV[$k] = (string)$v;
                    }
                }
            }
        }

        $envFile = dirname(__DIR__) . '/.env';
        if (is_file($envFile) && is_readable($envFile)) {
            $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '' || $trimmed[0] === '#' || strpos($trimmed, '=') === false) {
                        continue;
                    }
                    [$key, $val] = explode('=', $trimmed, 2);
                    $key = trim($key);
                    $val = trim($val);
                    if ($key === '') {
                        continue;
                    }
                    if (
                        (strlen($val) >= 2) &&
                        (($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
                         ($val[0] === "'" && $val[strlen($val) - 1] === "'"))
                    ) {
                        $val = substr($val, 1, -1);
                    }
                    if (getenv($key) === false && !isset($_ENV[$key])) {
                        @putenv("{$key}={$val}");
                        $_ENV[$key] = $val;
                    }
                }
            }
        }
    }

    public static function getEnv(string $key, ?string $default = null): ?string {
        self::loadEnv();
        $val = getenv($key);
        if ($val !== false) {
            return (string)$val;
        }
        if (isset($_ENV[$key])) {
            return (string)$_ENV[$key];
        }
        if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
            return $_SERVER[$key];
        }
        return $default;
    }

    public static function getConnection(): PDO {
        if (self::$instance !== null) {
            return self::$instance;
        }

        self::loadEnv();
        $appEnv = strtolower((string)self::getEnv('APP_ENV', 'local'));
        $isProd = ($appEnv === 'production');

        $host = self::getEnv('DB_HOST', '127.0.0.1');
        $dbName = self::getEnv('DB_NAME', 'kuro_ecommerce');
        $user = self::getEnv('DB_USER', $isProd ? '' : 'root');
        $pass = self::getEnv('DB_PASS', $isProd ? null : '');

        if ($isProd && (empty($user) || $pass === null || $pass === '')) {
            error_log('[Kuro Atelier Security Error] Production database credentials (DB_USER / DB_PASS) are not configured.');
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Layanan sedang dalam konfigurasi keamanan. Silakan hubungi administrator.'
            ]);
            exit;
        }

        // Priority 1: Check configured port or port 3307 (active running instance)
        // Priority 2: Fallback to 3306 (default XAMPP/MySQL)
        $envPort = self::getEnv('DB_PORT');
        $portsToTry = ($envPort !== null && $envPort !== '') ? [(int)$envPort] : [3307, 3306];
        $lastException = null;

        foreach ($portsToTry as $port) {
            try {
                $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
                $options = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
                ];

                self::$instance = new PDO($dsn, $user, (string)$pass, $options);
                return self::$instance;
            } catch (PDOException $e) {
                $lastException = $e;
            }
        }

        // Log internal exception details server-side without leaking to client
        if ($lastException) {
            error_log('[Kuro Atelier DB Error] ' . $lastException->getMessage());
        }

        // If connection fails on all ports, return generic error JSON
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Gagal terhubung ke layanan database. Silakan coba beberapa saat lagi.'
        ]);
        exit;
    }
}
