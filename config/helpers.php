<?php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}
// ===================================================
// Kuro Atelier - Helper Functions & Session Handling
// ===================================================

if (php_sapi_name() !== 'cli') {
    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
}
@ini_set('log_errors', '1');

function isHttpsRequest(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (($_SERVER['SERVER_PORT'] ?? null) == 443) {
        return true;
    }
    if (strcasecmp((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''), 'https') === 0) {
        return true;
    }
    if (strcasecmp((string)($_SERVER['REQUEST_SCHEME'] ?? ''), 'https') === 0) {
        return true;
    }
    return false;
}

function initSession(): void {
    $isHttps = isHttpsRequest();

    if (!headers_sent()) {
        @header_remove('X-Powered-By');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
        if ($isHttps) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    if (session_status() === PHP_SESSION_NONE) {
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.cookie_httponly', '1');
        @ini_set('session.cookie_samesite', 'Lax');

        // Set secure cookie params
        session_set_cookie_params([
            'lifetime' => 86400 * 7, // 7 days
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        session_start();
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function getCsrfToken(): string {
    initSession();
    return $_SESSION['csrf_token'];
}

function isSameOriginUrl(string $url, string $currentHost): bool {
    $parts = parse_url(trim($url));
    if (!is_array($parts) || empty($parts['host'])) {
        return false;
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return false;
    }

    $currentParts = parse_url(($scheme ?: 'http') . '://' . $currentHost);
    if (!is_array($currentParts) || empty($currentParts['host'])) {
        return false;
    }

    if (strcasecmp($parts['host'], $currentParts['host']) !== 0) {
        return false;
    }

    $origPort = $parts['port'] ?? null;
    $curPort = $currentParts['port'] ?? null;
    $effectiveOrigPort = $origPort !== null ? (int)$origPort : ($scheme === 'https' ? 443 : 80);
    if ($curPort !== null) {
        return $effectiveOrigPort === (int)$curPort;
    }
    if ($origPort !== null && !in_array((int)$origPort, [80, 443], true)) {
        return false;
    }
    return true;
}

function requirePost(): void {
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method !== 'POST') {
        jsonResponse(false, 'Metode HTTP tidak diizinkan. Gunakan metode POST.', [], 405);
    }

    $currentHost = (string)($_SERVER['HTTP_HOST'] ?? '');

    // Verify Same-Origin if Origin header is present (including rejecting 'null' origin)
    if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== '') {
        if ($currentHost === '' || !isSameOriginUrl((string)$_SERVER['HTTP_ORIGIN'], $currentHost)) {
            jsonResponse(false, 'Permintaan lintas domain (Cross-Origin) ditolak demi keamanan.', [], 403);
        }
    } elseif (!empty($_SERVER['HTTP_REFERER']) && $currentHost !== '') {
        if (!isSameOriginUrl((string)$_SERVER['HTTP_REFERER'], $currentHost)) {
            jsonResponse(false, 'Permintaan lintas domain (Cross-Origin Referer) ditolak demi keamanan.', [], 403);
        }
    }

    // Strictly enforce CSRF token on all non-CLI POST requests
    if (php_sapi_name() !== 'cli') {
        $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
        if (empty($csrfHeader) || !hash_equals(getCsrfToken(), (string)$csrfHeader)) {
            jsonResponse(false, 'Token keamanan CSRF tidak valid atau sesi telah kedaluwarsa. Silakan muat ulang halaman.', [], 403);
        }
    }
}

function jsonResponse(bool $success, string $message, array $data = [], int $statusCode = 200): void {
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        if ($statusCode < 400 && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['csrf_token'])) {
            header('X-CSRF-Token: ' . $_SESSION['csrf_token']);
        }
    }
    echo json_encode([
        'success'   => $success,
        'message'   => $message,
        'data'      => $data,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function getJsonInput(): array {
    $raw = file_get_contents('php://input');
    if (empty($raw)) {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? array_merge($_POST, $decoded) : $_POST;
}

function getClientIp(): string {
    $remoteAddr = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    require_once __DIR__ . '/database.php';
    $trustedRaw = (string)(Database::getEnv('TRUSTED_PROXIES', '') ?? '');
    if ($trustedRaw !== '') {
        $trusted = array_filter(array_map('trim', explode(',', $trustedRaw)));
        if (in_array($remoteAddr, $trusted, true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $forwarded = array_map('trim', explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']));
            for ($i = count($forwarded) - 1; $i >= 0; $i--) {
                $candidate = $forwarded[$i];
                if (filter_var($candidate, FILTER_VALIDATE_IP) && !in_array($candidate, $trusted, true)) {
                    return $candidate;
                }
            }
        }
    }
    return filter_var($remoteAddr, FILTER_VALIDATE_IP) ? $remoteAddr : '0.0.0.0';
}

function ensureRateLimitTable(PDO $db): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    $db->exec("
        CREATE TABLE IF NOT EXISTS `rate_limits` (
            `rate_key` VARCHAR(191) NOT NULL PRIMARY KEY,
            `attempts` INT NOT NULL DEFAULT 0,
            `window_start` INT NOT NULL,
            `locked_until` INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $ready = true;
}

function makeRateLimitKey(string $bucket, string $identifier): string {
    return substr($bucket, 0, 64) . ':' . hash('sha256', $identifier);
}

function enforceRateLimit(PDO $db, string $bucket, string $identifier, string $errorMessage = ''): void {
    if (php_sapi_name() === 'cli') {
        return;
    }
    $key = makeRateLimitKey($bucket, $identifier);
    $now = time();
    try {
        $stmt = $db->prepare("SELECT locked_until FROM rate_limits WHERE rate_key = ?");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02' && !$db->inTransaction()) {
            ensureRateLimitTable($db);
            return;
        }
        error_log('[Kuro RateLimit Check Error] ' . $e->getMessage());
        return;
    }

    if ($row && (int)$row['locked_until'] > $now) {
        $waitSec = (int)$row['locked_until'] - $now;
        $msg = $errorMessage !== ''
            ? str_replace('{seconds}', (string)$waitSec, $errorMessage)
            : "Terlalu banyak percobaan. Silakan tunggu {$waitSec} detik sebelum mencoba kembali.";
        jsonResponse(false, $msg, ['retry_after' => $waitSec], 429);
    }
}

function recordRateLimitHit(PDO $db, string $bucket, string $identifier, int $maxAttempts, int $windowSeconds, int $lockoutSeconds): void {
    if (php_sapi_name() === 'cli') {
        return;
    }
    $key = makeRateLimitKey($bucket, $identifier);
    $now = time();

    try {
        ensureRateLimitTable($db);
    } catch (PDOException $e) {
        error_log('[Kuro RateLimit Table Error] ' . $e->getMessage());
        return;
    }

    $ownTx = !$db->inTransaction();
    try {
        if ($ownTx) {
            $db->beginTransaction();
        }

        $db->prepare("INSERT IGNORE INTO rate_limits (rate_key, attempts, window_start, locked_until) VALUES (?, 0, ?, 0)")
           ->execute([$key, $now]);

        $sel = $db->prepare("SELECT attempts, window_start, locked_until FROM rate_limits WHERE rate_key = ? FOR UPDATE");
        $sel->execute([$key]);
        $row = $sel->fetch();

        if ($row) {
            $attempts = (int)$row['attempts'];
            $windowStart = (int)$row['window_start'];
            $lockedUntil = (int)$row['locked_until'];

            if ($lockedUntil <= $now) {
                if (($windowStart + $windowSeconds) <= $now) {
                    $attempts = 1;
                    $windowStart = $now;
                    $lockedUntil = 0;
                } else {
                    $attempts++;
                }

                if ($attempts >= $maxAttempts) {
                    $attempts = 0;
                    $windowStart = $now;
                    $lockedUntil = $now + $lockoutSeconds;
                }

                $db->prepare("UPDATE rate_limits SET attempts = ?, window_start = ?, locked_until = ? WHERE rate_key = ?")
                   ->execute([$attempts, $windowStart, $lockedUntil, $key]);
            }
        }

        if ($ownTx) {
            $db->commit();
        }

        if (mt_rand(1, 100) === 1) {
            $cutoff = $now - 86400;
            $db->prepare("DELETE FROM rate_limits WHERE locked_until < ? AND window_start < ?")
               ->execute([$cutoff, $cutoff]);
        }
    } catch (PDOException $e) {
        if ($ownTx && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[Kuro RateLimit Record Error] ' . $e->getMessage());
    }
}

function clearRateLimit(PDO $db, string $bucket, string $identifier): void {
    if (php_sapi_name() === 'cli') {
        return;
    }
    $key = makeRateLimitKey($bucket, $identifier);
    try {
        $db->prepare("DELETE FROM rate_limits WHERE rate_key = ?")->execute([$key]);
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            error_log('[Kuro RateLimit Clear Error] ' . $e->getMessage());
        }
    }
}

function sanitizeImageUrl(string $url): ?string {
    $trimmed = trim($url);
    if ($trimmed === '' || strlen($trimmed) > 255) {
        return null;
    }
    if (preg_match('#^assets/images/[a-zA-Z0-9._-]+$#', $trimmed)) {
        return $trimmed;
    }
    if (filter_var($trimmed, FILTER_VALIDATE_URL)) {
        $scheme = strtolower((string)parse_url($trimmed, PHP_URL_SCHEME));
        if ($scheme === 'https') {
            return $trimmed;
        }
    }
    return null;
}

function getCurrentUser(): ?array {
    initSession();
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    require_once __DIR__ . '/database.php';
    $db = Database::getConnection();
    $stmt = $db->prepare("SELECT id, name, email, role, membership_status, title_company, created_at FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function requireAuth(): array {
    $user = getCurrentUser();
    if (!$user) {
        jsonResponse(false, 'Akses terbatas. Silakan masuk terlebih dahulu.', [], 401);
    }
    return $user;
}

// Alias for requireAuth — use in auction & cart contexts
function requireLogin(): array {
    return requireAuth();
}

function requireAdmin(): array {
    $user = requireAuth();
    if ($user['role'] !== 'kuro_admin') {
        jsonResponse(false, 'Akses ditolak. Fitur ini hanya untuk Kuro (Master Perfumer / Admin).', [], 403);
    }
    return $user;
}

function isWhitelisted(): bool {
    $user = getCurrentUser();
    if (!$user) return false;
    return ($user['role'] === 'kuro_admin' || $user['membership_status'] === 'approved');
}

function isAdmin(): bool {
    $user = getCurrentUser();
    return ($user && $user['role'] === 'kuro_admin');
}

function formatRupiah(float $amount): string {
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

function productSeriesCategorySql(string $alias = 'p'): string {
    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
        $alias = 'p';
    }
    return "CASE
        WHEN {$alias}.edition_type = 'auction_ticket' THEN 'Auction Ticket'
        WHEN {$alias}.is_auction = 1 THEN 'Auction'
        WHEN {$alias}.series_category IS NOT NULL AND {$alias}.series_category != '' THEN {$alias}.series_category
        WHEN {$alias}.edition_type = '1-of-1' OR {$alias}.stock = 1 THEN 'Limited Edition'
        WHEN COALESCE({$alias}.initial_stock, {$alias}.stock) <= 8 THEN 'Premium Series'
        WHEN COALESCE({$alias}.initial_stock, {$alias}.stock) <= 12 THEN 'Deluxe Series'
        ELSE 'Reguler Series'
    END";
}

function productSeriesRankSql(string $alias = 'p'): string {
    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
        $alias = 'p';
    }
    return "CASE
        WHEN {$alias}.is_auction = 1 THEN 0
        WHEN {$alias}.series_category = 'Limited Edition' OR {$alias}.edition_type = '1-of-1' OR {$alias}.stock = 1 THEN 1
        WHEN {$alias}.series_category = 'Premium Series' OR COALESCE({$alias}.initial_stock, {$alias}.stock) <= 8 THEN 2
        WHEN {$alias}.series_category = 'Deluxe Series' OR COALESCE({$alias}.initial_stock, {$alias}.stock) <= 12 THEN 3
        ELSE 4
    END";
}
