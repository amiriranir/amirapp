<?php
declare(strict_types=1);

require_once __DIR__ . '/mobile_lib.php';
require_once __DIR__ . '/access_guard.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/PasarGuard.php';
require_once __DIR__ . '/feature43.php';
require_once __DIR__ . '/unlimited_lib.php';
require_once __DIR__ . '/free_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function mobileOut(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function mobileBody(): array {
    $raw = file_get_contents('php://input');
    $j = json_decode($raw ?: '{}', true);
    return is_array($j) ? $j : $_POST;
}

function mobileNormalizeCode(string $raw): string {
    $clean = strtoupper(trim($raw));
    $clean = str_replace([" ", "-", "\r", "\n", "\t", "\xE2\x80\x8C"], '', $clean);
    return $clean;
}

function mobileRateLimitCheck(string $bucket, int $maxHits = 15, int $windowSec = 300): bool {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $dir = rtrim(sys_get_temp_dir(), '/\\') . '/asamping_rl';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $file = $dir . '/' . hash('sha256', $bucket . '|' . $ip) . '.json';
    $now = time();
    $hits = [];
    if (is_file($file)) {
        $parsed = json_decode((string)@file_get_contents($file), true);
        if (is_array($parsed)) {
            $hits = array_values(array_filter($parsed, static fn($t) => is_int($t) && ($now - $t) < $windowSec));
        }
    }
    if (count($hits) >= $maxHits) {
        return false;
    }
    $hits[] = $now;
    @file_put_contents($file, json_encode($hits), LOCK_EX);
    return true;
}

function mobileFormatVersionInfo(): array {
    $path = __DIR__ . '/version.json';
    $raw = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
    if (!is_array($raw)) {
        $raw = [];
    }
    $apkPath = __DIR__ . '/AsamPing.apk';
    $sizeBytes = (int)($raw['size_bytes'] ?? 0);
    if ($sizeBytes <= 0 && is_file($apkPath)) {
        $sizeBytes = (int)@filesize($apkPath);
    }
    $sha256 = strtolower(trim((string)($raw['sha256'] ?? '')));
    if (strlen($sha256) !== 64) {
        $sha256 = '';
    }
    $downloadUrl = trim((string)($raw['download_url'] ?? 'https://asamping.ir/asamping/AsamPing.apk'));
    if ($downloadUrl === '') {
        $downloadUrl = 'https://asamping.ir/asamping/AsamPing.apk';
    }
    if (is_file($apkPath)) {
        if (stripos($downloadUrl, '/Asamping.apk') !== false) {
            $downloadUrl = str_ireplace('/Asamping.apk', '/AsamPing.apk', $downloadUrl);
        } elseif (strcasecmp($downloadUrl, 'Asamping.apk') === 0) {
            $downloadUrl = 'https://asamping.ir/asamping/AsamPing.apk';
        }
    }
    return [
        'name' => (string)($raw['name'] ?? 'AsamPing'),
        'version' => (string)($raw['version'] ?? '0.3'),
        'version_code' => (int)($raw['version_code'] ?? 3),
        'build_date' => (string)($raw['build_date'] ?? ''),
        'notes' => (string)($raw['notes'] ?? ''),
        'download_url' => $downloadUrl,
        'min_supported_code' => (int)($raw['min_supported_code'] ?? 1),
        'sha256' => $sha256,
        'size_bytes' => $sizeBytes,
    ];
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        mobileOut(['ok' => false, 'error' => 'method_not_allowed'], 405);
    }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) {
        mobileOut(['ok' => false, 'error' => 'payload_too_large'], 413);
    }

    $action = (string)($_GET['action'] ?? '');
    $body = mobileBody();

    // Public diagnostic health check (no secrets returned)
    if ($action === 'ping') {
        mobileOut([
            'ok' => true,
            'server_time_utc' => gmdate('c'),
            'server_epoch' => time(),
            'api_version' => '48',
        ]);
    }

    // Public app update metadata check
    if ($action === 'version') {
        mobileOut([
            'ok' => true,
            'app' => mobileFormatVersionInfo(),
        ]);
    }

    // Public toggleable free-tier status check
    if ($action === 'free_status') {
        if (!mobileRateLimitCheck('free_status', 60, 300)) {
            mobileOut(['ok' => false, 'error' => 'rate_limited'], 429);
        }
        $fs = freeLoadSettings();
        $count = !empty($fs['enabled']) ? count(freeGetActiveLinks()) : 0;
        $isActive = !empty($fs['enabled']) && $count > 0;
        mobileOut([
            'ok' => true,
            'enabled' => $isActive,
            'title' => (string)$fs['title'],
            'notice' => $isActive ? (string)$fs['notice'] : '',
            'disabled_msg' => (string)$fs['disabled_msg'],
            'server_count' => $count,
        ]);
    }

    // Public free-tier connection links (only when enabled by admin)
    if ($action === 'free_connect') {
        if (!mobileRateLimitCheck('free_connect', 30, 300)) {
            mobileOut(['ok' => false, 'error' => 'rate_limited'], 429);
        }
        $fs = freeLoadSettings();
        $links = !empty($fs['enabled']) ? freeGetActiveLinks() : [];
        if (empty($fs['enabled']) || !$links) {
            mobileOut([
                'ok' => false,
                'error' => 'free_disabled',
                'message' => (string)$fs['disabled_msg'],
            ], 403);
        }
        mobileOut([
            'ok' => true,
            'enabled' => true,
            'title' => (string)$fs['title'],
            'notice' => (string)$fs['notice'],
            'links' => $links,
        ]);
    }

    // Public activation code exchange -> Bearer access token
    if ($action === 'exchange') {
        if (!mobileRateLimitCheck('exchange', 15, 300)) {
            mobileOut(['ok' => false, 'error' => 'rate_limited'], 429);
        }
        if (!feature43('app_activation')) {
            mobileOut(['ok' => false, 'error' => 'disabled'], 403);
        }

        $code = mobileNormalizeCode((string)($body['code'] ?? ''));
        $device = trim((string)($body['device_name'] ?? 'Mobile device'));
        $deviceOs = mb_substr(trim((string)($body['device_os'] ?? '')), 0, 80);
        $appVersion = mb_substr(trim((string)($body['app_version'] ?? '')), 0, 40);

        if (!preg_match('/^[A-F0-9]{16}$/', $code)) {
            mobileOut(['ok' => false, 'error' => 'invalid_code'], 422);
        }

        $pdo = db();
        $pdo->beginTransaction();

        $st = $pdo->prepare(
            'SELECT c.id, c.user_id, c.service_id, c.used_at, c.expires_at, s.service_code ' .
            'FROM ap_purchase_codes c ' .
            'INNER JOIN services s ON s.id = c.service_id AND s.user_id = c.user_id ' .
            'WHERE c.code_hash = ? LIMIT 1 FOR UPDATE'
        );
        $st->execute([hash('sha256', $code)]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $pdo->rollBack();
            mobileOut(['ok' => false, 'error' => 'code_not_found'], 401);
        }
        if (!empty($row['used_at'])) {
            $pdo->rollBack();
            mobileOut(['ok' => false, 'error' => 'code_already_used'], 401);
        }

        $expCheck = $pdo->prepare('SELECT (expires_at > NOW()) FROM ap_purchase_codes WHERE id = ?');
        $expCheck->execute([(int)$row['id']]);
        if (!(bool)$expCheck->fetchColumn()) {
            $pdo->rollBack();
            mobileOut(['ok' => false, 'error' => 'code_expired'], 401);
        }

        $user = findUserById((int)$row['user_id']);
        if (!$user || isUserDisabled($user)) {
            $pdo->rollBack();
            mobileOut(['ok' => false, 'error' => 'account_disabled'], 403);
        }
        if (!feature43('app_activation', (int)$row['user_id'])) {
            $pdo->rollBack();
            mobileOut(['ok' => false, 'error' => 'disabled'], 403);
        }

        // Enforce device capacity ONLY for unlimited plans explicitly configured by admin (0 = no limit)
        $capacity = ulCapacity((string)$row['service_code']);
        if ($capacity > 0) {
            $count = $pdo->prepare(
                'SELECT COUNT(*) FROM ap_purchase_devices ' .
                'WHERE service_id = ? AND revoked_at IS NULL AND expires_at > NOW()'
            );
            $count->execute([(int)$row['service_id']]);
            $activeCount = (int)$count->fetchColumn();
            if ($activeCount >= $capacity) {
                $pdo->rollBack();
                mobileOut([
                    'ok' => false,
                    'error' => 'capacity_full',
                    'capacity' => $capacity,
                    'active_count' => $activeCount,
                ], 409);
            }
        }

        $token = rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
        $tokenHash = hash('sha256', $token);
        $device = mb_substr($device !== '' ? $device : 'Mobile device', 0, 120);

        $pdo->prepare('UPDATE ap_purchase_codes SET used_at = NOW() WHERE id = ?')
            ->execute([(int)$row['id']]);

        // Handle legacy UNIQUE KEY(service_id) gracefully by purging revoked/expired row if present
        try {
            $pdo->prepare(
                'INSERT INTO ap_purchase_devices (service_id, user_id, device_name, token_hash, created_at, last_seen_at, expires_at) ' .
                'VALUES (?, ?, ?, ?, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL 90 DAY))'
            )->execute([(int)$row['service_id'], (int)$user['id'], $device, $tokenHash]);
        } catch (PDOException $insertEx) {
            if ((string)$insertEx->getCode() === '23000') {
                // Only clean up an inactive row (never delete an active device silently)
                $purged = $pdo->prepare(
                    'DELETE FROM ap_purchase_devices ' .
                    'WHERE service_id = ? AND (revoked_at IS NOT NULL OR expires_at <= NOW())'
                );
                $purged->execute([(int)$row['service_id']]);
                if ($purged->rowCount() > 0) {
                    $pdo->prepare(
                        'INSERT INTO ap_purchase_devices (service_id, user_id, device_name, token_hash, created_at, last_seen_at, expires_at) ' .
                        'VALUES (?, ?, ?, ?, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL 90 DAY))'
                    )->execute([(int)$row['service_id'], (int)$user['id'], $device, $tokenHash]);
                } else {
                    $pdo->rollBack();
                    mobileOut(['ok' => false, 'error' => 'schema_upgrade_required'], 409);
                }
            } else {
                throw $insertEx;
            }
        }

        // Persist optional OS/version metadata when columns exist (upgrade42.sql)
        try {
            $pdo->prepare('UPDATE ap_purchase_devices SET device_os = ?, app_version = ? WHERE token_hash = ?')
                ->execute([$deviceOs, $appVersion, $tokenHash]);
        } catch (Throwable $ignored) {}

        $pdo->commit();

        mobileOut([
            'ok' => true,
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 7776000,
            'user' => ['username' => $user['username']],
            'service' => ['id' => (string)$row['service_code']],
        ]);
    }

    // Authenticated endpoints
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer\s+([A-Za-z0-9_-]{30,})$/i', $auth, $m)) {
        mobileOut(['ok' => false, 'error' => 'unauthorized'], 401);
    }
    $tokenHash = hash('sha256', $m[1]);

    $st = db()->prepare(
        'SELECT d.id AS device_id, d.user_id, d.service_id, s.service_code, s.vpn_username, u.username, u.disabled ' .
        'FROM ap_purchase_devices d ' .
        'INNER JOIN services s ON s.id = d.service_id AND s.user_id = d.user_id ' .
        'INNER JOIN users u ON u.id = d.user_id ' .
        'WHERE d.token_hash = ? AND d.revoked_at IS NULL AND d.expires_at > NOW() LIMIT 1'
    );
    $st->execute([$tokenHash]);
    $authRow = $st->fetch(PDO::FETCH_ASSOC);

    if (!$authRow || !empty($authRow['disabled'])) {
        mobileOut(['ok' => false, 'error' => 'unauthorized'], 401);
    }

    $uid = (int)$authRow['user_id'];
    $currentDeviceId = (int)$authRow['device_id'];
    $serviceId = (int)$authRow['service_id'];
    $serviceCode = (string)$authRow['service_code'];

    db()->prepare('UPDATE ap_purchase_devices SET last_seen_at = NOW() WHERE id = ?')
        ->execute([$currentDeviceId]);

    if ($action === 'me') {
        $u = findUserById($uid);
        mobileOut([
            'ok' => true,
            'user' => [
                'username' => (string)$authRow['username'],
                'balance' => (int)($u['balance'] ?? 0),
                'is_rep' => (bool)($u['is_rep'] ?? false),
            ],
            'service_id' => $serviceCode,
        ]);
    }

    if (in_array($action, ['messages', 'read_message'], true)) {
        require_once __DIR__ . '/messages47_lib.php';
        if (!feature43('announcements', $uid)) {
            mobileOut(['ok' => false, 'error' => 'disabled'], 403);
        }
        if ($action === 'read_message') {
            mobileOut(['ok' => read47($uid, (int)($body['id'] ?? 0))]);
        }
        mobileOut(['ok' => true, 'messages' => messages47($uid)]);
    }

    if ($action === 'settings') {
        $flags = [];
        foreach (array_keys(feature43List()) as $key) {
            $flags[$key] = feature43($key, $uid);
        }
        mobileOut([
            'ok' => true,
            'features' => $flags,
            'notice' => $flags['app_notice'] ? (apSettings()['notice'] ?? '') : '',
            'app' => mobileFormatVersionInfo(),
        ]);
    }

    if ($action === 'rename_device') {
        if (!feature43('app_devices', $uid) || !feature43('app_device_rename', $uid)) {
            mobileOut(['ok' => false, 'error' => 'disabled'], 403);
        }
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            mobileOut(['ok' => false, 'error' => 'invalid_name'], 422);
        }
        db()->prepare('UPDATE ap_purchase_devices SET device_name = ? WHERE id = ?')
            ->execute([$name, $currentDeviceId]);
        mobileOut(['ok' => true, 'device_name' => $name]);
    }

    if ($action === 'devices') {
        if (!feature43('app_devices', $uid)) {
            mobileOut(['ok' => false, 'error' => 'disabled'], 403);
        }
        $cols = 'id, device_name, created_at, last_seen_at, expires_at';
        try {
            $st = db()->prepare(
                'SELECT id, device_name, device_os, app_version, created_at, last_seen_at, expires_at ' .
                'FROM ap_purchase_devices ' .
                'WHERE service_id = ? AND user_id = ? AND revoked_at IS NULL AND expires_at > NOW() ' .
                'ORDER BY id DESC'
            );
            $st->execute([$serviceId, $uid]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $ignored) {
            $st = db()->prepare(
                "SELECT $cols FROM ap_purchase_devices " .
                'WHERE service_id = ? AND user_id = ? AND revoked_at IS NULL AND expires_at > NOW() ' .
                'ORDER BY id DESC'
            );
            $st->execute([$serviceId, $uid]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        }
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['is_current'] = ($r['id'] === $currentDeviceId);
        }
        unset($r);
        $capacity = ulCapacity($serviceCode);
        mobileOut([
            'ok' => true,
            'devices' => $rows,
            'capacity' => $capacity,
            'can_remove' => feature43('device_remove', $uid),
            'can_rename' => feature43('app_device_rename', $uid),
        ]);
    }

    if ($action === 'revoke_device') {
        $targetId = (int)($body['device_id'] ?? 0);
        if ($targetId <= 0) {
            mobileOut(['ok' => false, 'error' => 'invalid_device'], 422);
        }
        if ($targetId !== $currentDeviceId && !feature43('device_remove', $uid)) {
            mobileOut(['ok' => false, 'error' => 'disabled'], 403);
        }
        $upd = db()->prepare(
            'UPDATE ap_purchase_devices SET revoked_at = NOW() ' .
            'WHERE id = ? AND service_id = ? AND user_id = ? AND revoked_at IS NULL'
        );
        $upd->execute([$targetId, $serviceId, $uid]);
        if ($upd->rowCount() === 0) {
            mobileOut(['ok' => false, 'error' => 'not_found'], 404);
        }
        mobileOut(['ok' => true, 'revoked_id' => $targetId, 'revoked_current' => ($targetId === $currentDeviceId)]);
    }

    if ($action === 'revoke') {
        db()->prepare('UPDATE ap_purchase_devices SET revoked_at = NOW() WHERE id = ?')
            ->execute([$currentDeviceId]);
        mobileOut(['ok' => true]);
    }

    if (in_array($action, ['services', 'connect'], true)) {
        $cfg = require __DIR__ . '/config.php';
        $settings = apSettings();
        $pg = new PasarGuard($cfg);
        $wanted = $serviceCode;
        if (isset($body['id']) && (string)$body['id'] !== '' && (string)$body['id'] !== $wanted) {
            mobileOut(['ok' => false, 'error' => 'not_owned'], 403);
        }
        $result = [
            'ok' => true,
            'notice' => feature43('app_notice', $uid) ? (string)($settings['notice'] ?? '') : '',
        ];
        $remote = $pg->getUser((string)$authRow['vpn_username']);
        $info = apSummary($remote, $wanted);

        // Include real capacity / active device count metadata for Subscription screen
        try {
            $cnt = db()->prepare(
                'SELECT COUNT(*) FROM ap_purchase_devices ' .
                'WHERE service_id = ? AND revoked_at IS NULL AND expires_at > NOW()'
            );
            $cnt->execute([$serviceId]);
            $info['active_devices'] = (int)$cnt->fetchColumn();
            $info['allowed_users'] = ulCapacity($wanted);
        } catch (Throwable $ignored) {}
        $info['name'] = (string)$authRow['username'];

        $result['service'] = $info;

        if ($action === 'connect' && $info['active']) {
            $url = apUrl((string)($remote['subscription_url'] ?? ''), $cfg['base_url'], (string)($settings['sub_host'] ?? ''));
            $result['links'] = apFetch($url);
            if (!$result['links']) {
                mobileOut(['ok' => false, 'error' => 'unsupported'], 422);
            }
        }
        mobileOut($result);
    }

    mobileOut(['ok' => false, 'error' => 'unknown_action'], 404);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Asamping mobile: ' . get_class($e) . ' ' . (int)$e->getCode());
    mobileOut(['ok' => false, 'error' => 'sync_failed'], 502);
}
