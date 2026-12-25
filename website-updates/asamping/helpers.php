<?php

require_once __DIR__ . '/db.php';

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * URL مطلق برای فایل‌های استاتیک (لوگو، تصاویر محصولات و ...)
 * تا در هر مسیری (زیرپوشه، ریدایرکت، clean URL) درست لود شوند.
 */
function asset_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $cfg = @include __DIR__ . '/config.php';
        $base = rtrim((string)($cfg['site_url'] ?? ''), '/');
        if ($base === '') {
            // fallback نسبی اگر site_url تنظیم نشده باشد
            $base = '';
        }
    }
    $path = ltrim(str_replace('\\', '/', $path), '/');
    if ($base === '') {
        return $path === '' ? '' : $path;
    }
    return $path === '' ? $base . '/' : $base . '/' . $path;
}

function generateUsername(string $prefix = 'u'): string
{
    if ($prefix === 's' || $prefix === 'p' || $prefix === 'vip') {
        // vip_ + 4 رقم یکتا
        for ($i = 0; $i < 20; $i++) {
            $name = 'vip_' . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            try {
                $st = db()->prepare('SELECT id FROM services WHERE vpn_username = ? LIMIT 1');
                $st->execute([$name]);
                if (!$st->fetch()) return $name;
            } catch (Exception $e) {
                return $name;
            }
        }
        return 'vip_' . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }
    return $prefix . substr(bin2hex(random_bytes(5)), 0, 10);
}

function daysUntil(?string $expireAt): ?int
{
    if (!$expireAt) return null;
    $ts = strtotime($expireAt);
    if (!$ts) return null;
    return (int)ceil(($ts - time()) / 86400);
}

function saveSupportMessage(?array $user, string $message): void
{
    db()->prepare(
        'INSERT INTO support_messages (user_id, username, message, status, created_at) VALUES (?,?,?,?,?)'
    )->execute([
        $user['id'] ?? null,
        $user['username'] ?? null,
        $message,
        'open',
        date('Y-m-d H:i:s'),
    ]);
}

function getUserSupportMessages(int $userId): array
{
    $st = db()->prepare('SELECT * FROM support_messages WHERE user_id = ? ORDER BY id DESC LIMIT 50');
    $st->execute([$userId]);
    return $st->fetchAll();
}

function getAllSupportMessages(): array
{
    return db()->query('SELECT * FROM support_messages ORDER BY id DESC LIMIT 200')->fetchAll();
}

function generatePassword(int $length = 10): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $pass = '';
    for ($i = 0; $i < $length; $i++) {
        $pass .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $pass;
}

function hashPassword(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

function verifyPassword(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

function formatBytes(int $bytes): string
{
    if ($bytes <= 0) return '۰';
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    $val = (float)$bytes;
    while ($val >= 1024 && $i < count($units) - 1) {
        $val /= 1024;
        $i++;
    }
    return number_format($val, $i >= 2 ? 2 : 0) . ' ' . $units[$i];
}

function formatExpire(?int $ts): string
{
    if (!$ts) return 'نامحدود';
    return toJalali($ts);
}
function toJalali($datetime, bool $withTime = true): string
{
    if (!$datetime) return '—';
    $ts = is_numeric($datetime) ? (int)$datetime : strtotime((string)$datetime);
    if (!$ts) return '—';
    $gy = (int)date('Y', $ts);
    $gm = (int)date('m', $ts);
    $gd = (int)date('d', $ts);
    $time = date('H:i', $ts);

    $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gd + $g_d_m[$gm - 1];
    $jy = -1595 + (33 * intdiv($days, 12053));
    $days %= 12053;
    $jy += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + intdiv($days, 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + intdiv($days - 186, 30);
        $jd = 1 + (($days - 186) % 30);
    }
    $datePart = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    return $withTime ? ("\xE2\x81\xA6" . $datePart . ' · ' . $time . "\xE2\x81\xA9") : ("\xE2\x81\xA6" . $datePart . "\xE2\x81\xA9");
}


function getConfig(bool $forceRefresh = false): array
{
    static $cfg = null;
    if ($cfg === null || $forceRefresh) {
        $cfg = require __DIR__ . '/config.php';
        $settingsFile = __DIR__ . '/data/settings.json';
        if (is_file($settingsFile)) {
            $json = @file_get_contents($settingsFile);
            $overrides = $json ? json_decode($json, true) : null;
            if (is_array($overrides)) {
                foreach (['price_per_gb_public', 'price_per_gb_rep', 'month_extra_fee', 'min_gb_public', 'min_gb_rep', 'min_charge', 'usd_rate'] as $key) {
                    if (isset($overrides[$key]) && is_numeric($overrides[$key])) {
                        $cfg[$key] = (int)$overrides[$key];
                    }
                }
            }
        }
    }
    return $cfg;
}

/** ذخیره تنظیمات سراسری (قیمت‌ها و ...) در data/settings.json */
function saveSettings(array $overrides): bool
{
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $file = $dir . '/settings.json';
    $current = [];
    if (is_file($file)) {
        $json = @file_get_contents($file);
        $current = $json ? (json_decode($json, true) ?: []) : [];
    }
    $allowed = ['price_per_gb_public', 'price_per_gb_rep', 'month_extra_fee', 'min_gb_public', 'min_gb_rep', 'min_charge', 'usd_rate'];
    foreach ($overrides as $k => $v) {
        if (in_array($k, $allowed, true)) {
            $current[$k] = (int)$v;
        }
    }
    $ok = (bool)@file_put_contents($file, json_encode($current, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    // ریست کش استاتیک getConfig
    // چون static داخل تابع است، در همین درخواست بعدی getConfig دوباره می‌خواند اگر null کنیم — اما static فقط در همین request
    return $ok;
}

function getSettingsOverrides(): array
{
    $file = __DIR__ . '/data/settings.json';
    if (!is_file($file)) return [];
    $json = @file_get_contents($file);
    $data = $json ? json_decode($json, true) : null;
    return is_array($data) ? $data : [];
}

/** نماینده یا ساخته‌شده توسط ادمین */
function isPrivilegedUser(?array $user): bool
{
    if (!$user) return false;
    // فقط نقش صریح is_rep که توسط ادمین تأیید شده، قیمت عمده می‌گیرد.
    if (!empty($user['is_rep'])) return true;
    return false;
}

function isAdminUser(?array $user): bool
{
    return false; // حساب کاربری مشتری هرگز معادل مدیر سایت نیست.
}

function setUserRep(string $username, bool $isRep): void
{
    try {
        db()->prepare('UPDATE users SET is_rep = ? WHERE username = ?')->execute([$isRep ? 1 : 0, $username]);
    } catch (Exception $e) {
        throw new RuntimeException('ابتدا مهاجرت دیتابیس را اجرا کنید تا ستون is_rep ایجاد شود.');
    }
}

function pricePerGb(?array $user = null): int
{
    $cfg = getConfig();
    if (isPrivilegedUser($user)) {
        // قیمت اختصاصی نماینده (اگر ادمین تنظیم کرده باشد)
        $custom = isset($user['custom_price_per_gb']) ? (int)$user['custom_price_per_gb'] : 0;
        if ($custom > 0) {
            return $custom;
        }
        return (int)($cfg['price_per_gb_rep'] ?? $cfg['price_per_gb_admin'] ?? 2000);
    }
    return (int)($cfg['price_per_gb_public'] ?? 5000);
}

/** تنظیم قیمت اختصاصی گیگابایت برای یک کاربر (نماینده) — null یا 0 یعنی استفاده از قیمت پیش‌فرض نماینده */
function setUserCustomPrice(string $username, ?int $pricePerGb): void
{
    try {
        $val = ($pricePerGb !== null && $pricePerGb > 0) ? $pricePerGb : null;
        db()->prepare('UPDATE users SET custom_price_per_gb = ? WHERE username = ?')->execute([$val, $username]);
    } catch (Exception $e) {
        throw new RuntimeException('ابتدا مهاجرت دیتابیس را اجرا کنید تا ستون custom_price_per_gb ایجاد شود.');
    }
}

/** قیمت کل: حجم × گیگ + (برای عادی) هر ماه اضافه */
function calcPrice(int $gb, int $months = 1, ?array $user = null): int
{
    $base = $gb * pricePerGb($user);
    if (!isPrivilegedUser($user) && $months > 1) {
        $extra = (int)(getConfig()['month_extra_fee'] ?? 50000);
        $base += ($months - 1) * $extra;
    }
    return $base;
}

function renewPrice(int $volumeGb, int $months = 1, ?array $user = null): int
{
    return calcPrice($volumeGb, $months, $user);
}

/* ---------- Representative requests ---------- */
function createRepresentativeRequest(int $userId, string $note = ''): bool
{
    $pdo = db();
    $st = $pdo->prepare("SELECT id FROM representative_requests WHERE user_id=? AND status='pending' LIMIT 1");
    $st->execute([$userId]);
    if ($st->fetch()) return false;
    $pdo->prepare("INSERT INTO representative_requests (user_id, note, status, created_at) VALUES (?,?, 'pending', ?)")
        ->execute([$userId, $note, date('Y-m-d H:i:s')]);
    return true;
}
function getRepresentativeRequest(int $userId): ?array
{
    $st=db()->prepare('SELECT * FROM representative_requests WHERE user_id=? ORDER BY id DESC LIMIT 1');
    $st->execute([$userId]); $r=$st->fetch(); return $r ?: null;
}
function getRepresentativeRequests(string $status = 'pending'): array
{
    $st=db()->prepare('SELECT rr.*,u.username,u.mobile FROM representative_requests rr JOIN users u ON u.id=rr.user_id WHERE rr.status=? ORDER BY rr.id DESC');
    $st->execute([$status]); return $st->fetchAll();
}
function decideRepresentativeRequest(int $requestId, bool $approve): bool
{
    $pdo=db(); $pdo->beginTransaction();
    try {
        $st=$pdo->prepare('SELECT * FROM representative_requests WHERE id=? FOR UPDATE'); $st->execute([$requestId]); $r=$st->fetch();
        if (!$r || $r['status'] !== 'pending') { $pdo->rollBack(); return false; }
        $status=$approve?'approved':'rejected';
        $pdo->prepare('UPDATE representative_requests SET status=?, reviewed_at=? WHERE id=?')->execute([$status,date('Y-m-d H:i:s'),$requestId]);
        $pdo->prepare('UPDATE users SET is_rep=? WHERE id=?')->execute([$approve?1:0,(int)$r['user_id']]);
        $pdo->commit(); return true;
    } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}

/* ---------- Public Orders ---------- */

function createPublicOrder(array $data): string
{
    $code = 'PO' . time() . random_int(100, 999);
    // user_id اختیاری (اگر ستون نباشد خطا ندهد با try)
    try {
        db()->prepare(
            'INSERT INTO public_orders
             (order_code, user_id, contact, gb, months, price, receipt_note, receipt_image, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $code,
            $data['user_id'] ?? null,
            $data['contact'] ?? null,
            (int)$data['gb'],
            (int)($data['months'] ?? 1),
            (int)$data['price'],
            $data['receipt_note'] ?? null,
            $data['receipt_image'] ?? null,
            'pending',
            date('Y-m-d H:i:s'),
        ]);
    } catch (Exception $e) {
        db()->prepare(
            'INSERT INTO public_orders
             (order_code, contact, gb, months, price, receipt_note, receipt_image, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $code,
            $data['contact'] ?? null,
            (int)$data['gb'],
            (int)($data['months'] ?? 1),
            (int)$data['price'],
            $data['receipt_note'] ?? null,
            $data['receipt_image'] ?? null,
            'pending',
            date('Y-m-d H:i:s'),
        ]);
    }
    return $code;
}

function getUserPublicOrders(int $userId): array
{
    try {
        $st = db()->prepare('SELECT * FROM public_orders WHERE user_id = ? ORDER BY id DESC');
        $st->execute([$userId]);
        return $st->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

function getPublicOrder(string $code): ?array
{
    $st = db()->prepare('SELECT * FROM public_orders WHERE order_code = ? LIMIT 1');
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

function getAllPublicOrders(): array
{
    return db()->query('SELECT * FROM public_orders ORDER BY id DESC LIMIT 200')->fetchAll();
}

function updatePublicOrder(string $code, array $fields): void
{
    $allowed = ['status', 'vpn_username', 'subscription_url', 'receipt_note', 'updated_at'];
    $sets = [];
    $vals = [];
    foreach ($fields as $k => $v) {
        if (!in_array($k, $allowed, true)) continue;
        $sets[] = "`$k` = ?";
        $vals[] = $v;
    }
    if (!$sets) return;
    $vals[] = $code;
    db()->prepare('UPDATE public_orders SET ' . implode(', ', $sets) . ' WHERE order_code = ?')->execute($vals);
}

function updateServiceByCode(string $serviceCode, array $fields): void
{
    $allowed = ['subscription_url', 'gb', 'months', 'title', 'price', 'expire_at', 'vpn_username'];
    $sets = [];
    $vals = [];
    foreach ($fields as $k => $v) {
        if (!in_array($k, $allowed, true)) continue;
        $sets[] = "`$k` = ?";
        $vals[] = $v;
    }
    if (!$sets) return;
    $vals[] = $serviceCode;
    db()->prepare('UPDATE services SET ' . implode(', ', $sets) . ' WHERE service_code = ?')->execute($vals);
}

function getServiceByCode(string $serviceCode): ?array
{
    $st = db()->prepare(
        'SELECT service_code AS id, user_id, vpn_username, subscription_url, gb, months, title, price, created_at, expire_at
         FROM services WHERE service_code = ? LIMIT 1'
    );
    $st->execute([$serviceCode]);
    $row = $st->fetch();
    return $row ?: null;
}

/* ---------- Users ---------- */

function findUserByUsername(string $username): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $st->execute([$username]);
    $row = $st->fetch();
    return $row ?: null;
}

function findUserById(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function getAllUsers(): array
{
    return db()->query('SELECT * FROM users ORDER BY id DESC')->fetchAll();
}

function createLocalUser(array $data): int
{
    $st = db()->prepare(
        'INSERT INTO users (username, password_hash, mobile, balance, disabled, created_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        $data['username'],
        $data['password_hash'],
        $data['mobile'] ?? null,
        (int)($data['balance'] ?? 0),
        (int)($data['disabled'] ?? 0),
        $data['created_by'] ?? 'self',
        $data['created_at'] ?? date('Y-m-d H:i:s'),
    ]);
    return (int)db()->lastInsertId();
}

function updateUser(string $username, array $fields): void
{
    if (!$fields) return;
    $allowed = ['password_hash', 'mobile', 'balance', 'disabled', 'created_by'];
    $sets = [];
    $vals = [];
    foreach ($fields as $k => $v) {
        if (!in_array($k, $allowed, true)) continue;
        $sets[] = "`$k` = ?";
        $vals[] = $v;
    }
    if (!$sets) return;
    $vals[] = $username;
    $sql = 'UPDATE users SET ' . implode(', ', $sets) . ' WHERE username = ?';
    db()->prepare($sql)->execute($vals);
}

function addBalance(string $username, int $amount): void
{
    db()->prepare('UPDATE users SET balance = balance + ? WHERE username = ?')
        ->execute([$amount, $username]);
}

function deductBalance(string $username, int $amount): bool
{
    $st = db()->prepare('UPDATE users SET balance = balance - ? WHERE username = ? AND balance >= ?');
    $st->execute([$amount, $username, $amount]);
    return $st->rowCount() > 0;
}

function isUserDisabled(?array $user): bool
{
    return !empty($user['disabled']);
}

function setUserDisabled(string $username, bool $disabled): void
{
    updateUser($username, ['disabled' => $disabled ? 1 : 0]);
}

/* ---------- Services ---------- */

function addServiceToUser(string $username, array $service): void
{
    $user = findUserByUsername($username);
    if (!$user) return;

    $st = db()->prepare(
        'INSERT INTO services
         (service_code, user_id, vpn_username, subscription_url, gb, months, title, price, created_at, expire_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        $service['id'] ?? ('SV' . time() . random_int(10, 99)),
        (int)$user['id'],
        $service['vpn_username'],
        $service['subscription_url'] ?? null,
        (int)($service['gb'] ?? 0),
        (int)($service['months'] ?? 1),
        $service['title'] ?? null,
        (int)($service['price'] ?? 0),
        $service['created_at'] ?? date('Y-m-d H:i:s'),
        $service['expire_at'] ?? null,
    ]);
}

function getUserServices(string $username): array
{
    $user = findUserByUsername($username);
    if (!$user) return [];

    $st = db()->prepare(
        'SELECT service_code AS id, vpn_username, subscription_url, gb, months, title, price, created_at, expire_at
         FROM services WHERE user_id = ? ORDER BY id DESC'
    );
    $st->execute([(int)$user['id']]);
    return $st->fetchAll();
}

function findUserByVpnUsername(string $vpnUsername): ?array
{
    $st = db()->prepare(
        'SELECT u.* FROM users u
         INNER JOIN services s ON s.user_id = u.id
         WHERE s.vpn_username = ?
         LIMIT 1'
    );
    $st->execute([$vpnUsername]);
    $row = $st->fetch();
    return $row ?: null;
}

/* ---------- Charges ---------- */

function getAllCharges(): array
{
    $sql = 'SELECT c.*, u.username
            FROM charges c
            INNER JOIN users u ON u.id = c.user_id
            ORDER BY c.id DESC';
    $rows = db()->query($sql)->fetchAll();
    foreach ($rows as &$r) {
        $r['id'] = $r['charge_code'];
    }
    unset($r);
    return $rows;
}

function createChargeRequest(string $username, int $amount, string $receiptNote = '', string $receiptImage = ''): string
{
    $user = findUserByUsername($username);
    if (!$user) throw new Exception('کاربر یافت نشد.');

    $code = 'CH' . time() . random_int(100, 999);
    $st = db()->prepare(
        'INSERT INTO charges (charge_code, user_id, amount, receipt_note, receipt_image, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        $code,
        (int)$user['id'],
        $amount,
        $receiptNote,
        $receiptImage ?: null,
        'pending',
        date('Y-m-d H:i:s'),
    ]);
    return $code;
}

function approveCharge(string $chargeCode): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM charges WHERE charge_code = ? AND status = ? FOR UPDATE');
        $st->execute([$chargeCode, 'pending']);
        $row = $st->fetch();
        if (!$row) {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('UPDATE charges SET status = ?, updated_at = ? WHERE charge_code = ?')
            ->execute(['approved', date('Y-m-d H:i:s'), $chargeCode]);
        $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')
            ->execute([(int)$row['amount'], (int)$row['user_id']]);

        $user = findUserById((int)$row['user_id']);
        if ($user) {
            addTransaction($user['username'], 'charge', (int)$row['amount'], 'شارژ کیف پول - ' . $chargeCode);
        }
        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function rejectCharge(string $chargeCode): bool
{
    $st = db()->prepare('UPDATE charges SET status = ?, updated_at = ? WHERE charge_code = ? AND status = ?');
    $st->execute(['rejected', date('Y-m-d H:i:s'), $chargeCode, 'pending']);
    return $st->rowCount() > 0;
}

function getUserCharges(string $username): array
{
    $user = findUserByUsername($username);
    if (!$user) return [];
    $st = db()->prepare(
        'SELECT charge_code AS id, amount, receipt_note, receipt_image, status, created_at, updated_at
         FROM charges WHERE user_id = ? ORDER BY id DESC'
    );
    $st->execute([(int)$user['id']]);
    return $st->fetchAll();
}

function saveReceiptUpload(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return '';
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = mime_content_type($file['tmp_name']) ?: ($file['type'] ?? '');
    if (!isset($allowed[$mime])) {
        throw new Exception('فقط تصویر JPG/PNG/WEBP مجاز است.');
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new Exception('حجم تصویر حداکثر ۵ مگابایت باشد.');
    }
    $dir = __DIR__ . '/data/receipts';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = 'rc_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new Exception('آپلود تصویر ناموفق بود.');
    }
    return 'data/receipts/' . $name;
}

/* ---------- Transactions ---------- */

function addTransaction(string $username, string $type, int $amount, string $description): void
{
    $user = findUserByUsername($username);
    if (!$user) return;
    $code = 'TX' . time() . random_int(10, 99);
    db()->prepare(
        'INSERT INTO transactions (tx_code, user_id, type, amount, description, created_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $code,
        (int)$user['id'],
        $type,
        $amount,
        $description,
        date('Y-m-d H:i:s'),
    ]);
}

function getUserTransactions(string $username): array
{
    $user = findUserByUsername($username);
    if (!$user) return [];
    $st = db()->prepare(
        'SELECT tx_code AS id, type, amount, description, created_at
         FROM transactions WHERE user_id = ? ORDER BY id DESC LIMIT 80'
    );
    $st->execute([(int)$user['id']]);
    return $st->fetchAll();
}

function getAllTransactions(): array
{
    $sql = 'SELECT t.tx_code AS id, t.type, t.amount, t.description, t.created_at, u.username
            FROM transactions t
            INNER JOIN users u ON u.id = t.user_id
            ORDER BY t.id DESC LIMIT 200';
    return db()->query($sql)->fetchAll();
}

/* ---------- Session ---------- */

function currentUser(): ?array
{
    if (empty($_SESSION['user_username'])) return null;
    try { return findUserByUsername($_SESSION['user_username']); } catch (PDOException $e) { error_log('AsamPing session database lookup failed: '.$e->getCode()); http_response_code(503); exit('ارتباط با پایگاه داده موقتاً برقرار نیست.'); }
}

function loginUser(string $username): void
{
    session_regenerate_id(true);
    $_SESSION['user_username'] = $username;
}

function logoutUser(): void
{
    unset($_SESSION['user_username']);
}

function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        header('Location: login.php');
        exit;
    }
    if (isUserDisabled($user)) {
        logoutUser();
        header('Location: login.php?disabled=1');
        exit;
    }
    return $user;
}

function isAdmin(): bool
{
    return !empty($_SESSION['is_admin']);
}
