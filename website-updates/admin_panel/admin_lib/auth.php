<?php
declare(strict_types=1);

/**
 * ASAM PING Admin Panel — Multi-Admin Auth, RBAC, Pure-PHP TOTP 2FA & Session Tracking
 */

function apRoles(): array
{
    return [
        'super_admin' => [
            'label' => 'مدیر ارشد',
            'perms' => ['*'],
        ],
        'finance' => [
            'label' => 'امور مالی',
            'perms' => ['dashboard', 'users.view', 'wallet', 'orders', 'plans', 'resellers.view', 'reports', 'search'],
        ],
        'operator' => [
            'label' => 'اپراتور فنی و سرور',
            'perms' => ['dashboard', 'users.view', 'users.edit', 'configs', 'servers', 'traffic', 'protocols', 'search'],
        ],
        'support' => [
            'label' => 'پشتیبانی',
            'perms' => ['dashboard', 'users.view', 'configs.view', 'tickets', 'traffic.view', 'telegram.view', 'search'],
        ],
        'viewer' => [
            'label' => 'مشاهده‌گر (فقط خواندن)',
            'perms' => ['dashboard', 'users.view', 'configs.view', 'servers.view', 'orders.view', 'traffic.view', 'search'],
        ],
    ];
}

function apMasterPasswordValid(string $password): bool
{
    $cfg = apConfig();
    $hash = (string)($cfg['admin_password_hash'] ?? '');
    $plain = (string)($cfg['admin_password'] ?? '');
    if ($hash !== '') {
        return password_verify($password, $hash);
    }
    return $plain !== '' && hash_equals($plain, $password);
}

function apCurrentAdmin(): ?array
{
    webSessionStart();
    if (empty($_SESSION['is_admin'])) {
        return null;
    }

    // Verify tracked session was not revoked remotely
    $sidHash = (string)($_SESSION['ap_adm_sess_hash'] ?? '');
    if ($sidHash !== '' && apTableExists('ap_admin_sessions')) {
        try {
            $st = db()->prepare('SELECT revoked_at FROM ap_admin_sessions WHERE session_hash = ? LIMIT 1');
            $st->execute([$sidHash]);
            $row = $st->fetch();
            if ($row && !empty($row['revoked_at'])) {
                apLogoutAdmin();
                return null;
            }
            if ($row) {
                db()->prepare('UPDATE ap_admin_sessions SET last_seen_at = NOW() WHERE session_hash = ?')->execute([$sidHash]);
            }
        } catch (Throwable $e) {
            // Keep working gracefully if DB temporarily unavailable
        }
    }

    $adminId = (int)($_SESSION['ap_admin_id'] ?? 0);
    $username = (string)($_SESSION['ap_admin_username'] ?? 'owner');
    $role = (string)($_SESSION['ap_admin_role'] ?? 'super_admin');
    $displayName = (string)($_SESSION['ap_admin_display'] ?? 'مدیر اصلی');
    $permsRaw = $_SESSION['ap_admin_perms'] ?? null;
    $totpEnabled = !empty($_SESSION['ap_admin_totp']);

    if ($adminId > 0 && apTableExists('ap_admins')) {
        try {
            $st = db()->prepare('SELECT id, username, display_name, email, role, permissions_json, totp_enabled, disabled FROM ap_admins WHERE id = ? LIMIT 1');
            $st->execute([$adminId]);
            $a = $st->fetch();
            if (!$a || !empty($a['disabled'])) {
                apLogoutAdmin();
                return null;
            }
            $username = (string)$a['username'];
            $role = (string)$a['role'];
            $displayName = (string)($a['display_name'] ?: $a['username']);
            $totpEnabled = !empty($a['totp_enabled']);
            $permsRaw = $a['permissions_json'] ? json_decode((string)$a['permissions_json'], true) : null;
        } catch (Throwable $e) {
            // Fall through to session snapshot
        }
    }

    $roles = apRoles();
    $roleDef = $roles[$role] ?? $roles['viewer'];
    $perms = is_array($permsRaw) && $permsRaw ? array_values($permsRaw) : $roleDef['perms'];

    return [
        'id' => $adminId,
        'username' => $username,
        'display_name' => $displayName,
        'role' => $role,
        'role_label' => $roleDef['label'],
        'permissions' => $perms,
        'totp_enabled' => $totpEnabled,
        'is_owner' => $adminId === 0,
    ];
}

function apCan(string $perm, ?array $admin = null): bool
{
    $a = $admin ?? apCurrentAdmin();
    if (!$a) {
        return false;
    }
    $perms = $a['permissions'] ?? [];
    if (in_array('*', $perms, true) || $a['role'] === 'super_admin') {
        return true;
    }
    if (in_array($perm, $perms, true)) {
        return true;
    }
    // Grant parent prefix permission (e.g., 'users' grants 'users.view' and 'users.edit')
    $parts = explode('.', $perm);
    if (count($parts) === 2 && in_array($parts[0], $perms, true)) {
        return true;
    }
    return false;
}

function apRequirePerm(string $perm): array
{
    $admin = apCurrentAdmin();
    if (!$admin) {
        apJson(false, ['error' => 'auth_required', 'message' => 'لطفاً دوباره وارد پنل مدیریت شوید.'], 401);
    }
    if (!apCan($perm, $admin)) {
        apJson(false, ['error' => 'forbidden', 'message' => 'شما مجوز انجام این عملیات را ندارید.'], 403);
    }
    return $admin;
}

function apLogLogin(string $username, string $status, string $detail = ''): void
{
    try {
        if (!apTableExists('ap_admin_login_logs')) {
            return;
        }
        db()->prepare(
            'INSERT INTO ap_admin_login_logs (username, ip_address, user_agent, status, detail, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())'
        )->execute([
            mb_substr($username, 0, 80),
            apClientIp(),
            apUserAgent(),
            mb_substr($status, 0, 24),
            mb_substr($detail, 0, 250),
        ]);
    } catch (Throwable $e) {
        error_log('AsamPing login log failed: ' . $e->getMessage());
    }
}

function apRegisterSession(int $adminId, string $username, string $role): void
{
    session_regenerate_id(true);
    $rawToken = bin2hex(random_bytes(32));
    $hash = hash('sha256', $rawToken);
    $_SESSION['is_admin'] = true;
    $_SESSION['ap_admin_id'] = $adminId;
    $_SESSION['ap_admin_username'] = $username;
    $_SESSION['ap_admin_role'] = $role;
    $_SESSION['ap_adm_sess_hash'] = $hash;
    $_SESSION['ap_adm_csrf'] = bin2hex(random_bytes(32));
    unset($_SESSION['ap_pending_2fa']);

    try {
        if (apTableExists('ap_admin_sessions')) {
            db()->prepare(
                'INSERT INTO ap_admin_sessions (session_hash, admin_actor, admin_id, role, ip_address, user_agent, created_at, last_seen_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())'
            )->execute([$hash, $username, $adminId > 0 ? $adminId : null, $role, apClientIp(), apUserAgent()]);
        }
        if ($adminId > 0 && apTableExists('ap_admins')) {
            db()->prepare('UPDATE ap_admins SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?')
                ->execute([apClientIp(), $adminId]);
        }
    } catch (Throwable $e) {
        error_log('AsamPing register session: ' . $e->getMessage());
    }
}

function apLogoutAdmin(): void
{
    webSessionStart();
    $sidHash = (string)($_SESSION['ap_adm_sess_hash'] ?? '');
    if ($sidHash !== '' && apTableExists('ap_admin_sessions')) {
        try {
            db()->prepare('UPDATE ap_admin_sessions SET revoked_at = NOW() WHERE session_hash = ?')->execute([$sidHash]);
        } catch (Throwable $e) {
        }
    }
    unset(
        $_SESSION['is_admin'],
        $_SESSION['ap_admin_id'],
        $_SESSION['ap_admin_username'],
        $_SESSION['ap_admin_role'],
        $_SESSION['ap_admin_display'],
        $_SESSION['ap_admin_perms'],
        $_SESSION['ap_admin_totp'],
        $_SESSION['ap_adm_sess_hash'],
        $_SESSION['ap_pending_2fa']
    );
}

/* ---------- Pure-PHP RFC 6238 TOTP (2FA) ---------- */

function apBase32Encode(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    $len = strlen($bytes);
    for ($i = 0; $i < $len; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        }
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function apBase32Decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $clean = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32) ?? '');
    $bits = '';
    $len = strlen($clean);
    for ($i = 0; $i < $len; $i++) {
        $pos = strpos($alphabet, $clean[$i]);
        if ($pos === false) {
            continue;
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function apTotpGenerateSecret(): string
{
    return apBase32Encode(random_bytes(20));
}

function apTotpCode(string $secret, ?int $timeSlice = null): string
{
    if ($timeSlice === null) {
        $timeSlice = (int)floor(time() / 30);
    }
    $key = apBase32Decode($secret);
    if ($key === '') {
        return '';
    }
    $high = ($timeSlice >> 32) & 0xFFFFFFFF;
    $low = $timeSlice & 0xFFFFFFFF;
    $timeBytes = pack('NN', $high, $low);
    $hmac = hash_hmac('sha1', $timeBytes, $key, true);
    $offset = ord($hmac[strlen($hmac) - 1]) & 0x0F;
    $num = (
        ((ord($hmac[$offset]) & 0x7F) << 24) |
        ((ord($hmac[$offset + 1]) & 0xFF) << 16) |
        ((ord($hmac[$offset + 2]) & 0xFF) << 8) |
        (ord($hmac[$offset + 3]) & 0xFF)
    ) % 1000000;
    return str_pad((string)$num, 6, '0', STR_PAD_LEFT);
}

function apTotpVerify(string $secret, string $code, int $window = 1): bool
{
    $code = preg_replace('/\D+/', '', $code) ?? '';
    if (strlen($code) !== 6) {
        return false;
    }
    $slice = (int)floor(time() / 30);
    for ($i = -$window; $i <= $window; $i++) {
        $expected = apTotpCode($secret, $slice + $i);
        if ($expected !== '' && hash_equals($expected, $code)) {
            return true;
        }
    }
    return false;
}

function apTotpUri(string $accountName, string $secret): string
{
    $issuer = 'ASAM PING';
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $accountName)
        . '?secret=' . rawurlencode($secret)
        . '&issuer=' . rawurlencode($issuer)
        . '&digits=6&period=30';
}

/**
 * Authenticates either a named admin account in ap_admins OR the owner password in config.php.
 * Returns ['state' => 'ok'|'2fa_required'|'failed', ...].
 */
function apAttemptLogin(string $username, string $password): array
{
    $username = trim($username);
    if (!apRateLimit('login', 10, 300)) {
        apLogLogin($username, 'rate_limited', 'بیش از حد مجاز');
        return ['state' => 'failed', 'message' => 'تعداد تلاش‌های ورود بیش از حد مجاز است. ۵ دقیقه صبر کنید.'];
    }

    // 1) Named admin account lookup (when username is provided and isn't empty/owner)
    if ($username !== '' && strtolower($username) !== 'owner' && apTableExists('ap_admins')) {
        $st = db()->prepare('SELECT * FROM ap_admins WHERE username = ? LIMIT 1');
        $st->execute([$username]);
        $row = $st->fetch();
        if ($row) {
            if (!empty($row['disabled'])) {
                apLogLogin($username, 'disabled', 'حساب غیرفعال');
                return ['state' => 'failed', 'message' => 'این حساب مدیریت غیرفعال شده است.'];
            }
            if (!password_verify($password, (string)$row['password_hash'])) {
                apLogLogin($username, 'failed', 'رمز نادرست');
                return ['state' => 'failed', 'message' => 'نام کاربری یا رمز عبور نادرست است.'];
            }
            if (!empty($row['totp_enabled']) && !empty($row['totp_secret_enc'])) {
                $_SESSION['ap_pending_2fa'] = [
                    'admin_id' => (int)$row['id'],
                    'username' => (string)$row['username'],
                    'display_name' => (string)($row['display_name'] ?: $row['username']),
                    'role' => (string)$row['role'],
                    'expires' => time() + 300,
                ];
                return ['state' => '2fa_required', 'username' => (string)$row['username']];
            }
            $_SESSION['ap_admin_display'] = (string)($row['display_name'] ?: $row['username']);
            $_SESSION['ap_admin_totp'] = false;
            apRegisterSession((int)$row['id'], (string)$row['username'], (string)$row['role']);
            apLogLogin((string)$row['username'], 'ok', 'ورود موفق');
            apAudit('login', 'ورود به پنل مدیریت از ' . apClientIp(), (string)$row['username']);
            return ['state' => 'ok', 'admin' => apCurrentAdmin()];
        }
    }

    // 2) Master owner password fallback from config.php (so owner is never locked out)
    if (($username === '' || strtolower($username) === 'owner' || strtolower($username) === 'admin') && apMasterPasswordValid($password)) {
        $_SESSION['ap_admin_display'] = 'مدیر اصلی';
        $_SESSION['ap_admin_totp'] = false;
        apRegisterSession(0, 'owner', 'super_admin');
        apLogLogin('owner', 'ok', 'ورود با رمز اصلی config.php');
        apAudit('login', 'ورود مدیر اصلی از ' . apClientIp(), 'owner');
        return ['state' => 'ok', 'admin' => apCurrentAdmin()];
    }

    apLogLogin($username !== '' ? $username : 'owner', 'failed', 'نام کاربری یا رمز نادرست');
    return ['state' => 'failed', 'message' => 'نام کاربری یا رمز عبور نادرست است.'];
}

function apVerifyPending2fa(string $code): array
{
    $pending = $_SESSION['ap_pending_2fa'] ?? null;
    if (!is_array($pending) || time() > (int)($pending['expires'] ?? 0)) {
        unset($_SESSION['ap_pending_2fa']);
        return ['state' => 'failed', 'message' => 'مهلت تأیید دو‌مرحله‌ای منقضی شده است. دوباره وارد شوید.'];
    }
    if (!apRateLimit('2fa', 8, 300)) {
        return ['state' => 'failed', 'message' => 'تعداد تلاش‌های کد تایید بیش از حد مجاز است.'];
    }
    $adminId = (int)$pending['admin_id'];
    $st = db()->prepare('SELECT * FROM ap_admins WHERE id = ? LIMIT 1');
    $st->execute([$adminId]);
    $row = $st->fetch();
    if (!$row || !empty($row['disabled'])) {
        unset($_SESSION['ap_pending_2fa']);
        return ['state' => 'failed', 'message' => 'حساب مدیریت معتبر نیست.'];
    }

    $secret = apDecrypt((string)($row['totp_secret_enc'] ?? ''));
    $ok = ($secret !== '' && apTotpVerify($secret, $code));
    $usedBackup = false;

    if (!$ok && !empty($row['backup_codes_json'])) {
        $hashes = json_decode((string)$row['backup_codes_json'], true);
        if (is_array($hashes)) {
            $cleanCode = strtoupper(trim($code));
            foreach ($hashes as $idx => $h) {
                if (is_string($h) && password_verify($cleanCode, $h)) {
                    $ok = true;
                    $usedBackup = true;
                    unset($hashes[$idx]);
                    db()->prepare('UPDATE ap_admins SET backup_codes_json = ? WHERE id = ?')
                        ->execute([json_encode(array_values($hashes)), $adminId]);
                    break;
                }
            }
        }
    }

    if (!$ok) {
        apLogLogin((string)$row['username'], '2fa_failed', 'کد دو‌مرحله‌ای نادرست');
        return ['state' => 'failed', 'message' => 'کد تایید دو‌مرحله‌ای نادرست است.'];
    }

    $_SESSION['ap_admin_display'] = (string)($row['display_name'] ?: $row['username']);
    $_SESSION['ap_admin_totp'] = true;
    apRegisterSession($adminId, (string)$row['username'], (string)$row['role']);
    apLogLogin((string)$row['username'], 'ok', $usedBackup ? 'ورود با کد بازیابی 2FA' : 'ورود با 2FA');
    apAudit('login_2fa', 'ورود دو‌مرحله‌ای از ' . apClientIp(), (string)$row['username']);
    return ['state' => 'ok', 'admin' => apCurrentAdmin()];
}
