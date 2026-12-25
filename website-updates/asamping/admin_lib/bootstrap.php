<?php
declare(strict_types=1);

/**
 * ASAM PING Admin Panel — Security, Config, Crypto & Auto-Migration Bootstrap
 * PHP 7.4+ / 8.x compatible. Reuses existing config.php, db.php, helpers.php, web_security.php.
 */

$__rootDir = dirname(__DIR__);
require_once $__rootDir . '/web_security.php';
require_once $__rootDir . '/db.php';
require_once $__rootDir . '/helpers.php';
if (is_file($__rootDir . '/PasarGuard.php')) {
    require_once $__rootDir . '/PasarGuard.php';
}
if (is_file($__rootDir . '/telegram_notify.php')) {
    require_once $__rootDir . '/telegram_notify.php';
}
if (is_file($__rootDir . '/backup_lib.php')) {
    require_once $__rootDir . '/backup_lib.php';
}
if (is_file($__rootDir . '/unlimited_lib.php')) {
    require_once $__rootDir . '/unlimited_lib.php';
}
if (is_file($__rootDir . '/feature43.php')) {
    require_once $__rootDir . '/feature43.php';
}

function apConfig(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $loaded = require dirname(__DIR__) . '/config.php';
        $cfg = is_array($loaded) ? $loaded : [];
    }
    return $cfg;
}

function apSecurityHeaders(bool $isJson = false): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: SAMEORIGIN');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Robots-Tag: noindex, nofollow');
    if ($isJson) {
        header('Content-Type: application/json; charset=utf-8');
    } else {
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'");
    }
}

function apClientIp(): string
{
    $candidates = [];
    if (!empty($_SERVER['HTTP_AR_REAL_IP'])) {
        $candidates[] = trim((string)$_SERVER['HTTP_AR_REAL_IP']);
    }
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        $candidates[] = trim((string)$_SERVER['REMOTE_ADDR']);
    }
    foreach ($candidates as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '0.0.0.0';
}

function apUserAgent(): string
{
    return mb_substr(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 250);
}

function apCsrfToken(): string
{
    webSessionStart();
    if (empty($_SESSION['ap_adm_csrf']) || !is_string($_SESSION['ap_adm_csrf'])) {
        $_SESSION['ap_adm_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['ap_adm_csrf'];
}

function apVerifyCsrf(): bool
{
    webSessionStart();
    $sessionToken = (string)($_SESSION['ap_adm_csrf'] ?? '');
    if ($sessionToken === '') {
        return false;
    }
    $provided = '';
    if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $provided = (string)$_SERVER['HTTP_X_CSRF_TOKEN'];
    } elseif (isset($_POST['csrf'])) {
        $provided = (string)$_POST['csrf'];
    }
    return $provided !== '' && hash_equals($sessionToken, $provided);
}

function apJson(bool $ok, array $payload = [], int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['ok' => $ok], $payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function apJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Derive an application encryption key from server-side config.php secrets (never hardcoded).
 */
function apCryptoKey(): string
{
    $cfg = apConfig();
    $material = implode('|', [
        (string)($cfg['db']['pass'] ?? ''),
        (string)($cfg['db']['user'] ?? ''),
        (string)($cfg['db']['name'] ?? ''),
        (string)($cfg['admin_password_hash'] ?? ''),
        (string)($cfg['admin_password'] ?? ''),
        (string)($cfg['monitor']['secret'] ?? ''),
        __DIR__,
    ]);
    return hash('sha256', 'asamping-admin-v2|' . $material, true);
}

function apEncrypt(string $plaintext): string
{
    if ($plaintext === '') {
        return '';
    }
    if (!function_exists('openssl_encrypt')) {
        throw new RuntimeException('افزونه OpenSSL برای رمزنگاری اطلاعات سرور فعال نیست.');
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', apCryptoKey(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($cipher === false || strlen($tag) !== 16) {
        throw new RuntimeException('رمزنگاری اطلاعات امنیتی ناموفق بود.');
    }
    return 'v1:' . base64_encode($iv . $tag . $cipher);
}

function apDecrypt(string $encoded): string
{
    if ($encoded === '') {
        return '';
    }
    if (strpos($encoded, 'v1:') !== 0) {
        return '';
    }
    if (!function_exists('openssl_decrypt')) {
        return '';
    }
    $raw = base64_decode(substr($encoded, 3), true);
    if ($raw === false || strlen($raw) <= 28) {
        return '';
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', apCryptoKey(), OPENSSL_RAW_DATA, $iv, $tag);
    return is_string($plain) ? $plain : '';
}

/**
 * Validate outbound server URL to allow HTTPS only and block loopback/private/link-local IPs.
 */
function apValidateHttpsUrl(string $url): string
{
    $url = rtrim(trim($url), '/');
    $parts = parse_url($url);
    if (!is_array($parts)) {
        throw new InvalidArgumentException('آدرس سرور نامعتبر است.');
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = strtolower((string)($parts['host'] ?? ''));
    if ($scheme !== 'https' || $host === '') {
        throw new InvalidArgumentException('آدرس API سرور باید حتماً با https:// شروع شود.');
    }
    if (in_array($host, ['localhost', 'localhost.localdomain'], true)) {
        throw new InvalidArgumentException('آدرس لوکال (localhost) مجاز نیست.');
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new InvalidArgumentException('آدرس IP خصوصی یا رزروشده مجاز نیست.');
        }
    } else {
        $resolved = @gethostbynamel($host);
        if (is_array($resolved) && $resolved) {
            foreach ($resolved as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    throw new InvalidArgumentException('دامنه به IP داخلی/خصوصی اشاره می‌کند و مسدود شد.');
                }
            }
        }
    }
    return $url;
}

function apTableExists(string $table): bool
{
    static $cache = [];
    if (isset($cache[$table])) {
        return $cache[$table];
    }
    try {
        $st = db()->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $st->execute([$table]);
        $cache[$table] = ((int)$st->fetchColumn()) > 0;
    } catch (Throwable $e) {
        $cache[$table] = false;
    }
    return $cache[$table];
}

function apColumnExists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    try {
        $st = db()->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $st->execute([$table, $column]);
        $cache[$key] = ((int)$st->fetchColumn()) > 0;
    } catch (Throwable $e) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

/**
 * Safely runs idempotent admin_schema.sql statements once if ap_vpn_servers is not yet present.
 */
function apEnsureSchema(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        if (apTableExists('ap_vpn_servers') && apTableExists('ap_admins') && apTableExists('ap_wallet_tx_idempotency') && apTableExists('ap_plans')) {
            return;
        }
        $sqlPath = dirname(__DIR__) . '/admin_schema.sql';
        if (!is_file($sqlPath)) {
            return;
        }
        $raw = (string)file_get_contents($sqlPath);
        $lines = preg_replace('/^\s*--.*$/m', '', $raw);
        $stmts = explode(';', (string)$lines);
        $pdo = db();
        foreach ($stmts as $stmt) {
            $stmt = trim($stmt);
            if ($stmt !== '') {
                $pdo->exec($stmt);
            }
        }
        apSeedPrimaryServerFromConfig();
    } catch (Throwable $e) {
        error_log('AsamPing admin auto-schema: ' . $e->getMessage());
    }
}

/**
 * Imports the existing config.php PasarGuard server into ap_vpn_servers automatically if none exist.
 */
function apSeedPrimaryServerFromConfig(): void
{
    try {
        $pdo = db();
        $count = (int)$pdo->query('SELECT COUNT(*) FROM ap_vpn_servers')->fetchColumn();
        if ($count > 0) {
            return;
        }
        $cfg = apConfig();
        $baseUrl = rtrim(trim((string)($cfg['base_url'] ?? '')), '/');
        if ($baseUrl === '' || stripos($baseUrl, 'https://') !== 0) {
            return;
        }
        $apiKey = (string)($cfg['api_key'] ?? '');
        if (apTableExists('asamping_mobile_settings')) {
            $override = $pdo->query('SELECT api_key FROM asamping_mobile_settings WHERE id = 1')->fetchColumn();
            if (is_string($override) && trim($override) !== '') {
                $apiKey = trim($override);
            }
        }
        $groupId = (int)($cfg['group_id'] ?? 1);
        $encKey = $apiKey !== '' ? apEncrypt($apiKey) : '';
        $pdo->prepare(
            'INSERT INTO ap_vpn_servers (name, slug, region, server_type, base_url, api_key_enc, group_id, capacity, priority, sales_enabled, is_default, is_active, last_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, 1, 1, 1, 1, ?)'
        )->execute([
            'سرور اصلی PasarGuard',
            'primary',
            'اصلی',
            'pasarguard',
            $baseUrl,
            $encKey,
            $groupId > 0 ? $groupId : 1,
            'unknown',
        ]);
    } catch (Throwable $e) {
        error_log('AsamPing seed primary server: ' . $e->getMessage());
    }
}

/**
 * Persistent DB-backed rate limit (with session fallback if DB table unavailable).
 */
function apRateLimit(string $scope, int $limit, int $windowSeconds): bool
{
    $ip = apClientIp();
    $key = substr($scope . ':' . hash('sha256', $ip), 0, 120);
    $now = time();
    try {
        if (!apTableExists('ap_admin_rate_limits')) {
            return webRateLimit('ap_' . $scope, $limit, $windowSeconds);
        }
        $pdo = db();
        // Probabilistic cleanup
        if (random_int(1, 50) === 1) {
            $pdo->prepare('DELETE FROM ap_admin_rate_limits WHERE window_start < ?')->execute([$now - 86400]);
        }
        $st = $pdo->prepare('SELECT hits, window_start FROM ap_admin_rate_limits WHERE bucket_key = ?');
        $st->execute([$key]);
        $row = $st->fetch();
        if (!$row || ((int)$row['window_start'] + $windowSeconds) <= $now) {
            $pdo->prepare(
                'INSERT INTO ap_admin_rate_limits (bucket_key, hits, window_start) VALUES (?, 1, ?)
                 ON DUPLICATE KEY UPDATE hits = 1, window_start = VALUES(window_start)'
            )->execute([$key, $now]);
            return true;
        }
        if ((int)$row['hits'] >= $limit) {
            return false;
        }
        $pdo->prepare('UPDATE ap_admin_rate_limits SET hits = hits + 1 WHERE bucket_key = ?')->execute([$key]);
        return true;
    } catch (Throwable $e) {
        return webRateLimit('ap_' . $scope, $limit, $windowSeconds);
    }
}

function apGetSetting(string $key, array $default = []): array
{
    try {
        if (!apTableExists('ap_admin_settings')) {
            return $default;
        }
        $st = db()->prepare('SELECT setting_value FROM ap_admin_settings WHERE setting_key = ? LIMIT 1');
        $st->execute([$key]);
        $raw = $st->fetchColumn();
        if (!is_string($raw) || $raw === '') {
            return $default;
        }
        $dec = json_decode($raw, true);
        return is_array($dec) ? array_merge($default, $dec) : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function apSaveSetting(string $key, array $value): void
{
    $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('خطا در ذخیره‌سازی تنظیمات.');
    }
    db()->prepare(
        'INSERT INTO ap_admin_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    )->execute([$key, $json]);
}

function apCsvCell($val): string
{
    $s = (string)$val;
    if ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s)) {
        return "'" . $s;
    }
    return $s;
}

function apAudit(string $action, string $detail = '', ?string $actor = null): void
{
    $who = $actor;
    if ($who === null || $who === '') {
        $who = (string)($_SESSION['ap_admin_username'] ?? ($_SESSION['is_admin'] ? 'owner' : 'system'));
    }
    $who = mb_substr($who, 0, 64);
    $action = mb_substr($action, 0, 64);
    $detail = mb_substr($detail, 0, 250);
    try {
        db()->prepare('INSERT INTO ap_admin_audit47 (actor, action, detail, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$who, $action, $detail]);
    } catch (Throwable $e) {
        error_log("AsamPing audit [{$who}] {$action}: {$detail}");
    }
}
