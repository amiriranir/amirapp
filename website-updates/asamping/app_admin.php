<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/web_security.php';
require_once __DIR__ . '/mobile_lib.php';
require_once __DIR__ . '/PasarGuard.php';

$isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

function apJson(bool $ok, array $payload = [], int $status = 200): void {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode(array_merge(['ok' => $ok], $payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function apIniBytes(string $key): int {
    $raw = trim((string)ini_get($key));
    if ($raw === '' || $raw === '-1') {
        return 0;
    }
    $unit = strtolower(substr($raw, -1));
    $val = (float)$raw;
    switch ($unit) {
        case 'g': return (int)($val * 1073741824);
        case 'm': return (int)($val * 1048576);
        case 'k': return (int)($val * 1024);
        default: return (int)$val;
    }
}

function apUploadErrText(int $code): string {
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
            return 'حجم فایل بیشتر از محدودیت upload_max_filesize هاست (' . ini_get('upload_max_filesize') . ') است.';
        case UPLOAD_ERR_FORM_SIZE:
            return 'حجم فایل بیشتر از حد مجاز فرم است.';
        case UPLOAD_ERR_PARTIAL:
            return 'فایل به‌صورت ناقص دریافت شد؛ دوباره تلاش کنید.';
        case UPLOAD_ERR_NO_FILE:
            return 'هیچ فایلی انتخاب نشده است.';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'پوشه موقت (tmp) در هاست در دسترس نیست.';
        case UPLOAD_ERR_CANT_WRITE:
            return 'هاست اجازه نوشتن فایل روی دیسک را نداد (فضا یا دسترسی را بررسی کنید).';
        case UPLOAD_ERR_EXTENSION:
            return 'یکی از افزونه‌های PHP آپلود را متوقف کرد.';
        default:
            return 'خطای ناشناخته PHP هنگام دریافت فایل (کد ' . $code . ').';
    }
}

function apCleanupOldChunks(string $dir): void {
    $files = @glob($dir . '/.apk_upload_*.part');
    if (!is_array($files)) {
        return;
    }
    $cutoff = time() - 7200;
    foreach ($files as $f) {
        if (is_file($f) && (int)@filemtime($f) < $cutoff) {
            @unlink($f);
        }
    }
}

function apReplaceFile(string $src, string $dst): bool {
    @chmod($src, 0644);
    if (@rename($src, $dst)) {
        return true;
    }
    if (@copy($src, $dst)) {
        @chmod($dst, 0644);
        @unlink($src);
        return true;
    }
    return false;
}

function apWriteRelease(string $verName, int $verCode, int $minCode, string $notes, string $apkPath): array {
    $sha256 = is_file($apkPath) ? (string)hash_file('sha256', $apkPath) : '';
    $sizeBytes = is_file($apkPath) ? (int)@filesize($apkPath) : 0;
    $hostRaw = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'asamping.ir'));
    $dirRaw = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/asamping/app_admin.php'))), '/');
    $downloadUrl = 'https://' . ($hostRaw !== '' ? $hostRaw : 'asamping.ir') . $dirRaw . '/AsamPing.apk';

    $payload = [
        'name' => 'AsamPing',
        'version' => $verName,
        'version_code' => $verCode,
        'build_date' => gmdate('Y-m-d'),
        'notes' => $notes,
        'download_url' => $downloadUrl,
        'min_supported_code' => $minCode,
        'sha256' => $sha256,
        'size_bytes' => $sizeBytes,
    ];
    $verPath = __DIR__ . '/version.json';
    $verTmp = __DIR__ . '/.version.json.tmp';
    if (@file_put_contents($verTmp, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
        throw new RuntimeException('ذخیره version.json ناموفق بود (دسترسی نوشتن پوشه ' . basename(__DIR__) . ' را بررسی کنید).');
    }
    if (!apReplaceFile($verTmp, $verPath)) {
        @unlink($verTmp);
        throw new RuntimeException('جایگزینی فایل version.json ناموفق بود.');
    }
    return $payload;
}

webSessionStart();
if (!isAdmin()) {
    if ($isAjax) {
        apJson(false, ['message' => 'نشست مدیریت منقضی شده است؛ صفحه را رفرش کرده و دوباره وارد شوید.'], 401);
    }
    header('Location: amir.php');
    exit;
}
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$cfg = require __DIR__ . '/config.php';
$msg = '';
$msgType = 'ok';
$search = trim((string)($_GET['q'] ?? ''));

$uploadMaxBytes = apIniBytes('upload_max_filesize');
$postMaxBytes = apIniBytes('post_max_size');
$dirWritable = is_writable(__DIR__);
$maxApkBytes = 300 * 1024 * 1024;
$apkPath = __DIR__ . '/AsamPing.apk';

try {
    $settings = apSettings();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Detect PHP silently dropping POST/FILES when Content-Length exceeds post_max_size
        $contentLen = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if (empty($_POST) && empty($_FILES) && $contentLen > 0) {
            $sentMb = round($contentLen / 1048576, 2);
            $postLimit = (string)(ini_get('post_max_size') ?: 'نامشخص');
            $upLimit = (string)(ini_get('upload_max_filesize') ?: 'نامشخص');
            $errMsg = "حجم ارسالی ({$sentMb} MB) بیشتر از محدودیت PHP هاست است (post_max_size: {$postLimit} / upload_max_filesize: {$upLimit}).";
            if ($isAjax) {
                apJson(false, ['message' => $errMsg], 413);
            }
            throw new RuntimeException($errMsg);
        }

        if ($isAjax) {
            $csrfTok = (string)($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
            if (empty($_SESSION['web_csrf']) || !hash_equals((string)$_SESSION['web_csrf'], $csrfTok)) {
                apJson(false, ['message' => 'توکن امنیتی نامعتبر یا منقضی است؛ صفحه را رفرش کنید.'], 403);
            }
        } else {
            webRequireCsrf();
        }

        $chunkAction = trim((string)($_POST['apk_chunk_action'] ?? ''));
        if ($chunkAction !== '') {
            @set_time_limit(180);
            apCleanupOldChunks(__DIR__);

            if ($chunkAction === 'init') {
                $verName = trim((string)($_POST['rel_version'] ?? ''));
                $verCode = (int)($_POST['rel_version_code'] ?? 0);
                $fileName = trim((string)($_POST['file_name'] ?? ''));
                $fileSize = (int)($_POST['file_size'] ?? 0);

                if (!preg_match('/^[0-9A-Za-z._-]{1,32}$/', $verName)) {
                    apJson(false, ['message' => 'شماره نسخه معتبر نیست (مثال: 0.4).'], 400);
                }
                if ($verCode < 1 || $verCode > 999999) {
                    apJson(false, ['message' => 'کد نسخه (version_code) باید عددی بزرگ‌تر از صفر باشد.'], 400);
                }
                if (strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) !== 'apk') {
                    apJson(false, ['message' => 'فقط فایل با پسوند .apk مجاز است.'], 400);
                }
                if ($fileSize < 100 * 1024 || $fileSize > $maxApkBytes) {
                    apJson(false, ['message' => 'حجم فایل APK نامعتبر است (باید بین ۱۰۰ کیلوبایت تا ۳۰۰ مگابایت باشد).'], 400);
                }
                if (!$dirWritable) {
                    apJson(false, ['message' => 'پوشه ' . basename(__DIR__) . ' مجوز نوشتن ندارد (Permission باید 755 باشد).'], 500);
                }
                $freeBytes = @disk_free_space(__DIR__);
                if (is_float($freeBytes) && $freeBytes > 0 && $freeBytes < ($fileSize + 10 * 1024 * 1024)) {
                    $freeMb = round($freeBytes / 1048576, 1);
                    apJson(false, ['message' => "فضای خالی هاست کافی نیست ({$freeMb} MB باقی‌مانده)."], 507);
                }

                $uploadId = bin2hex(random_bytes(16));
                $partPath = __DIR__ . '/.apk_upload_' . $uploadId . '.part';
                if (@file_put_contents($partPath, '') === false) {
                    apJson(false, ['message' => 'امکان ساخت فایل موقت در پوشه ' . basename(__DIR__) . ' وجود ندارد.'], 500);
                }
                @chmod($partPath, 0600);

                // Pick chunk size safely under both upload_max_filesize and post_max_size (default 1 MB)
                $safeChunk = 1024 * 1024;
                if ($uploadMaxBytes > 0) {
                    $safeChunk = min($safeChunk, max(256 * 1024, (int)($uploadMaxBytes * 0.7)));
                }
                if ($postMaxBytes > 0) {
                    $safeChunk = min($safeChunk, max(256 * 1024, (int)($postMaxBytes * 0.7)));
                }
                apJson(true, ['upload_id' => $uploadId, 'chunk_size' => $safeChunk]);
            }

            $uploadId = trim((string)($_POST['upload_id'] ?? ''));
            if (!preg_match('/^[a-f0-9]{32}$/', $uploadId)) {
                apJson(false, ['message' => 'شناسه آپلود نامعتبر است؛ دوباره تلاش کنید.'], 400);
            }
            $partPath = __DIR__ . '/.apk_upload_' . $uploadId . '.part';

            if ($chunkAction === 'abort') {
                if (is_file($partPath)) {
                    @unlink($partPath);
                }
                apJson(true);
            }

            if ($chunkAction === 'part') {
                if (!is_file($partPath)) {
                    apJson(false, ['message' => 'فایل موقت آپلود یافت نشد (ممکن است منقضی شده باشد)؛ دوباره شروع کنید.'], 410);
                }
                $offset = (int)($_POST['offset'] ?? -1);
                if ($offset < 0) {
                    apJson(false, ['message' => 'آفست بخش ارسالی نامعتبر است.'], 400);
                }
                if (!isset($_FILES['chunk'])) {
                    apJson(false, ['message' => 'بخش فایل توسط سرور دریافت نشد.'], 400);
                }
                $cf = $_FILES['chunk'];
                $cErr = (int)($cf['error'] ?? UPLOAD_ERR_NO_FILE);
                if ($cErr !== UPLOAD_ERR_OK) {
                    apJson(false, ['message' => apUploadErrText($cErr)], 400);
                }
                $chunkTmp = (string)($cf['tmp_name'] ?? '');
                if ($chunkTmp === '' || !is_uploaded_file($chunkTmp)) {
                    apJson(false, ['message' => 'فایل موقت بخش نامعتبر است.'], 400);
                }
                $chunkData = @file_get_contents($chunkTmp);
                if ($chunkData === false || $chunkData === '') {
                    apJson(false, ['message' => 'خواندن داده بخش آپلود ناموفق بود.'], 500);
                }
                $chunkLen = strlen($chunkData);
                clearstatcache(true, $partPath);
                $curSize = (int)@filesize($partPath);
                if ($curSize < $offset) {
                    apJson(false, ['message' => 'ترتیب بخش‌های فایل به‌هم خورد؛ لطفاً دوباره آپلود کنید.'], 409);
                }
                if ($curSize >= $offset + $chunkLen) {
                    apJson(true, ['received' => $curSize]);
                }
                if ($offset + $chunkLen > $maxApkBytes) {
                    @unlink($partPath);
                    apJson(false, ['message' => 'حجم فایل از سقف ۳۰۰ مگابایت بیشتر شد.'], 413);
                }
                $fp = @fopen($partPath, 'c+b');
                if (!$fp) {
                    apJson(false, ['message' => 'امکان باز کردن فایل موقت روی هاست نیست.'], 500);
                }
                flock($fp, LOCK_EX);
                fseek($fp, $offset);
                $written = 0;
                while ($written < $chunkLen) {
                    $n = @fwrite($fp, substr($chunkData, $written));
                    if ($n === false || $n === 0) {
                        flock($fp, LOCK_UN);
                        fclose($fp);
                        apJson(false, ['message' => 'نوشتن بخش فایل روی دیسک ناموفق بود (فضای هاست را بررسی کنید).'], 500);
                    }
                    $written += $n;
                }
                fflush($fp);
                flock($fp, LOCK_UN);
                fclose($fp);
                clearstatcache(true, $partPath);
                apJson(true, ['received' => (int)@filesize($partPath)]);
            }

            if ($chunkAction === 'finish') {
                if (!is_file($partPath)) {
                    apJson(false, ['message' => 'فایل نهایی موقت یافت نشد.'], 410);
                }
                $expectedSize = (int)($_POST['file_size'] ?? 0);
                clearstatcache(true, $partPath);
                $actualSize = (int)@filesize($partPath);
                if ($expectedSize > 0 && $actualSize !== $expectedSize) {
                    @unlink($partPath);
                    apJson(false, ['message' => "اندازه فایل ذخیره شده ({$actualSize}) با فایل اصلی ({$expectedSize}) برابر نیست."], 400);
                }
                $fh = @fopen($partPath, 'rb');
                $magic = $fh ? @fread($fh, 4) : '';
                if ($fh) {
                    fclose($fh);
                }
                if (strlen((string)$magic) !== 4 || $magic[0] !== "\x50" || $magic[1] !== "\x4B") {
                    @unlink($partPath);
                    apJson(false, ['message' => 'فایل آپلودشده یک APK/ZIP معتبر نیست.'], 400);
                }
                $verName = trim((string)($_POST['rel_version'] ?? ''));
                $verCode = (int)($_POST['rel_version_code'] ?? 0);
                $minCode = (int)($_POST['rel_min_code'] ?? 1);
                $notes = trim((string)($_POST['rel_notes'] ?? ''));
                if (!preg_match('/^[0-9A-Za-z._-]{1,32}$/', $verName)) {
                    @unlink($partPath);
                    apJson(false, ['message' => 'شماره نسخه معتبر نیست (مثال: 0.4).'], 400);
                }
                if ($verCode < 1 || $verCode > 999999) {
                    @unlink($partPath);
                    apJson(false, ['message' => 'کد نسخه (version_code) باید عددی بزرگ‌تر از صفر باشد.'], 400);
                }
                if ($minCode < 1 || $minCode > $verCode) {
                    $minCode = 1;
                }
                if (mb_strlen($notes) > 600) {
                    $notes = mb_substr($notes, 0, 600);
                }
                if (!apReplaceFile($partPath, $apkPath)) {
                    @unlink($partPath);
                    apJson(false, ['message' => 'جایگزینی فایل AsamPing.apk انجام نشد (دسترسی فایل/پوشه را بررسی کنید).'], 500);
                }
                $payload = apWriteRelease($verName, $verCode, $minCode, $notes, $apkPath);
                $sizeMb = round((float)$payload['size_bytes'] / 1048576, 2);
                $doneMsg = "نسخه {$verName} (کد {$verCode}) با حجم {$sizeMb} MB با موفقیت آپلود و منتشر شد.";
                apJson(true, ['message' => $doneMsg, 'version' => $verName, 'version_code' => $verCode, 'size_mb' => $sizeMb]);
            }

            apJson(false, ['message' => 'عملیات آپلود نامعتبر است.'], 400);
        }

        if (isset($_POST['revoke'])) {
            $st = db()->prepare('UPDATE ap_purchase_devices SET revoked_at = NOW() WHERE id = ?');
            $st->execute([(int)$_POST['revoke']]);
            $msg = 'دسترسی دستگاه به دریافت کانفیگ قطع شد.';
        } elseif (isset($_POST['purge_codes'])) {
            $st = db()->prepare('DELETE FROM ap_purchase_codes WHERE expires_at <= NOW() OR used_at IS NOT NULL');
            $st->execute();
            $msg = 'تعداد ' . (int)$st->rowCount() . ' کد منقضی‌شده یا مصرف‌شده پاک‌سازی شد.';
        } elseif (isset($_POST['upload_release'])) {
            $verName = trim((string)($_POST['rel_version'] ?? ''));
            $verCode = (int)($_POST['rel_version_code'] ?? 0);
            $minCode = (int)($_POST['rel_min_code'] ?? 1);
            $notes = trim((string)($_POST['rel_notes'] ?? ''));

            if (!preg_match('/^[0-9A-Za-z._-]{1,32}$/', $verName)) {
                throw new RuntimeException('شماره نسخه معتبر نیست (مثال: 0.4).');
            }
            if ($verCode < 1 || $verCode > 999999) {
                throw new RuntimeException('کد نسخه (version_code) باید عددی بزرگ‌تر از صفر باشد.');
            }
            if ($minCode < 1 || $minCode > $verCode) {
                $minCode = 1;
            }
            if (mb_strlen($notes) > 600) {
                $notes = mb_substr($notes, 0, 600);
            }

            if (isset($_FILES['apk_file']) && (int)($_FILES['apk_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $f = $_FILES['apk_file'];
                $fErr = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
                if ($fErr !== UPLOAD_ERR_OK) {
                    throw new RuntimeException(apUploadErrText($fErr));
                }
                $origName = (string)($f['name'] ?? '');
                if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'apk') {
                    throw new RuntimeException('فقط فایل با پسوند .apk مجاز است.');
                }
                $tmpUpload = (string)$f['tmp_name'];
                $fSize = (int)@filesize($tmpUpload);
                if ($fSize < 100 * 1024 || $fSize > $maxApkBytes) {
                    throw new RuntimeException('حجم فایل APK نامعتبر است.');
                }
                $fh = @fopen($tmpUpload, 'rb');
                $magic = $fh ? @fread($fh, 4) : '';
                if ($fh) {
                    fclose($fh);
                }
                if (strlen((string)$magic) !== 4 || $magic[0] !== "\x50" || $magic[1] !== "\x4B") {
                    throw new RuntimeException('فایل آپلودشده یک APK/ZIP معتبر نیست.');
                }

                $staging = __DIR__ . '/.AsamPing.apk.tmp';
                if (!@move_uploaded_file($tmpUpload, $staging)) {
                    throw new RuntimeException('امکان ذخیره فایل روی هاست وجود ندارد (دسترسی نوشتن پوشه ' . basename(__DIR__) . ' را بررسی کنید).');
                }
                if (!apReplaceFile($staging, $apkPath)) {
                    @unlink($staging);
                    throw new RuntimeException('جایگزینی فایل AsamPing.apk انجام نشد.');
                }
            }

            apWriteRelease($verName, $verCode, $minCode, $notes, $apkPath);
            $msg = 'نسخه ' . $verName . ' (کد ' . $verCode . ') با موفقیت ثبت شد و برای کاربران داخل اپ فعال است.';
            if ($isAjax) {
                apJson(true, ['message' => $msg, 'version' => $verName, 'version_code' => $verCode]);
            }
        } else {
            $host = strtolower(trim((string)($_POST['host'] ?? '')));
            $key = trim((string)($_POST['key'] ?? ''));
            $notice = trim((string)($_POST['notice'] ?? ''));
            if (
                !preg_match('/^[a-z0-9.-]{0,253}$/D', $host) ||
                preg_match('/[\x00-\x20]/', $key) ||
                strlen($key) > 2048 ||
                mb_strlen($notice) > 220
            ) {
                throw new RuntimeException('invalid_input');
            }
            $pdo = db();
            $pdo->beginTransaction();
            $st = $pdo->prepare('UPDATE asamping_mobile_settings SET api_key = ?, sub_host = ?, notice = ? WHERE id = 1');
            $newKey = isset($_POST['reset']) ? '' : ($key !== '' ? $key : (string)($settings['api_key'] ?? ''));
            $st->execute([$newKey, $host, $notice]);
            if ($key !== '' || isset($_POST['reset'])) {
                (new PasarGuard($cfg))->getGroups();
            }
            $pdo->commit();
            $msg = 'تنظیمات اپلیکیشن با موفقیت ذخیره شد.';
        }
    }
} catch (RuntimeException $re) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $msgType = 'err';
    $msg = $re->getMessage();
    if ($isAjax) {
        apJson(false, ['message' => $msg], 400);
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $msgType = 'err';
    $msg = 'عملیات انجام نشد: ' . $e->getMessage();
    if ($isAjax) {
        apJson(false, ['message' => $msg], 500);
    }
}

$verFile = __DIR__ . '/version.json';
$currentRelease = is_file($verFile) ? (json_decode((string)@file_get_contents($verFile), true) ?: []) : [];
$apkFile = __DIR__ . '/AsamPing.apk';
$apkExists = is_file($apkFile);
$apkSizeMb = $apkExists ? round((float)@filesize($apkFile) / 1048576, 2) : 0.0;
$apkUpdated = $apkExists ? (function_exists('toJalali') ? toJalali((int)@filemtime($apkFile)) : gmdate('Y-m-d H:i', (int)@filemtime($apkFile))) : '—';

$stats = [
    'active_devices' => 0,
    'online_24h' => 0,
    'pending_codes' => 0,
    'revoked_devices' => 0,
];
$devices = [];

try {
    $settings = apSettings();
    $stats['active_devices'] = (int)db()->query(
        'SELECT COUNT(*) FROM ap_purchase_devices WHERE revoked_at IS NULL AND expires_at > NOW()'
    )->fetchColumn();
    $stats['online_24h'] = (int)db()->query(
        'SELECT COUNT(*) FROM ap_purchase_devices WHERE revoked_at IS NULL AND expires_at > NOW() AND last_seen_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
    )->fetchColumn();
    $stats['pending_codes'] = (int)db()->query(
        'SELECT COUNT(*) FROM ap_purchase_codes WHERE used_at IS NULL AND expires_at > NOW()'
    )->fetchColumn();
    $stats['revoked_devices'] = (int)db()->query(
        'SELECT COUNT(*) FROM ap_purchase_devices WHERE revoked_at IS NOT NULL'
    )->fetchColumn();

    $where = 'WHERE d.revoked_at IS NULL AND d.expires_at > NOW()';
    $params = [];
    if ($search !== '') {
        $like = '%' . $search . '%';
        $where .= ' AND (u.username LIKE ? OR u.mobile LIKE ? OR s.service_code LIKE ? OR s.vpn_username LIKE ? OR d.device_name LIKE ?)';
        $params = [$like, $like, $like, $like, $like];
    }

    try {
        $st = db()->prepare(
            'SELECT d.id, d.device_name, d.device_os, d.app_version, d.last_seen_at, d.expires_at, s.service_code, s.vpn_username, u.username, u.mobile ' .
            'FROM ap_purchase_devices d ' .
            'JOIN services s ON d.service_id = s.id AND d.user_id = s.user_id ' .
            'JOIN users u ON u.id = d.user_id ' .
            $where . ' ORDER BY d.last_seen_at DESC LIMIT 150'
        );
        $st->execute($params);
        $devices = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $ignored) {
        $fallbackWhere = 'WHERE d.revoked_at IS NULL AND d.expires_at > NOW()';
        $fallbackParams = [];
        if ($search !== '') {
            $like = '%' . $search . '%';
            $fallbackWhere .= ' AND (u.username LIKE ? OR s.service_code LIKE ? OR d.device_name LIKE ?)';
            $fallbackParams = [$like, $like, $like];
        }
        $st = db()->prepare(
            'SELECT d.id, d.device_name, d.last_seen_at, d.expires_at, s.service_code, u.username ' .
            'FROM ap_purchase_devices d ' .
            'JOIN services s ON d.service_id = s.id AND d.user_id = s.user_id ' .
            'JOIN users u ON u.id = d.user_id ' .
            $fallbackWhere . ' ORDER BY d.last_seen_at DESC LIMIT 150'
        );
        $st->execute($fallbackParams);
        $devices = $st->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    exit('ابتدا فایل upgrade_mobile_fix.sql (و mobile.sql) را در دیتابیس سایت اجرا کنید.');
}
?>
<!doctype html>
<html dir="rtl" lang="fa">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>مدیریت اپلیکیشن AsamPing</title>
<style>
  :root{
    --bg:#080619;--card:#17112F;--primary:#9333EA;--neon:#C026FF;--bright:#D946EF;
    --text:#F6F4FF;--muted:#B3B4CF;--gold:#FFD54A;--ok:#34D399;--cyan:#22D3EE;--err:#FB7185;
  }
  *{box-sizing:border-box}
  body{
    margin:0;min-height:100vh;background:radial-gradient(circle at 50% 0%,#26114d 0%,var(--bg) 55%);
    color:var(--text);font-family:Vazirmatn,Tahoma,system-ui,sans-serif;line-height:1.7;padding:20px 14px 56px;
  }
  .wrap{max-width:920px;margin:0 auto}
  header{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:20px}
  .brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px}
  .mark{
    width:36px;height:36px;border-radius:11px;display:grid;place-items:center;
    background:linear-gradient(135deg,#7C3AED,var(--neon),var(--bright));font-weight:900;
  }
  .nav{display:flex;gap:8px;flex-wrap:wrap}
  .nav a{
    text-decoration:none;color:var(--muted);font-size:12.5px;padding:7px 11px;border-radius:10px;
    border:1px solid rgba(147,51,234,.35);background:rgba(23,17,47,.7);
  }
  .nav a:hover{color:var(--text);border-color:var(--neon)}
  .kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:16px}
  .kpi{
    background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.4);border-radius:16px;padding:16px;
  }
  .kpi small{color:var(--muted);font-size:12px;display:block}
  .kpi strong{font-size:24px;color:var(--text);margin-top:4px;display:block}
  .card{
    background:rgba(23,17,47,.9);border:1px solid rgba(147,51,234,.45);border-radius:20px;
    padding:20px;margin-bottom:16px;box-shadow:0 12px 30px rgba(0,0,0,.4);
  }
  h1{font-size:22px;margin:0 0 12px}
  h2{font-size:16px;margin:0 0 10px}
  p{color:var(--muted);font-size:13px;margin:0 0 12px}
  label{display:block;font-size:13px;color:var(--muted);margin-bottom:12px}
  input[type=text],input[type=password],input[type=search],input[type=number],input[type=file],textarea{
    width:100%;margin-top:5px;padding:11px 13px;border-radius:12px;color:var(--text);
    background:#0c0820;border:1px solid rgba(147,51,234,.45);font-family:inherit;font-size:14px;
  }
  .grid-3{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}
  .row-actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
  button{
    padding:10px 16px;border:none;border-radius:12px;cursor:pointer;font-family:inherit;
    font-weight:700;font-size:13.5px;color:#fff;
    background:linear-gradient(90deg,#7C3AED,var(--neon));
  }
  button.secondary{background:rgba(147,51,234,.2);border:1px solid rgba(147,51,234,.5)}
  button.danger{background:rgba(251,113,133,.16);border:1px solid var(--err);color:var(--err)}
  .alert{padding:11px 14px;border-radius:12px;margin-bottom:14px;font-size:13px}
  .alert-ok{background:rgba(52,211,153,.14);border:1px solid var(--ok);color:var(--ok)}
  .alert-err{background:rgba(251,113,133,.14);border:1px solid var(--err);color:var(--err)}
  .dev{
    display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;
    border-bottom:1px solid rgba(255,255,255,.08);flex-wrap:wrap;
  }
  .dev:last-child{border-bottom:none}
  .badge{
    display:inline-block;font-size:11px;padding:2px 8px;border-radius:8px;margin-left:5px;margin-top:4px;
    background:rgba(147,51,234,.2);color:var(--muted);direction:ltr;
  }
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand"><div class="mark">A</div><span>مدیریت AsamPing</span></div>
    <nav class="nav">
      <a href="admin.php">پنل مدیریت جدید</a>
      <a href="free_admin.php">بخش رایگان</a>
      <a href="feature_admin.php">مدیریت امکانات</a>
      <a href="messages47.php">پیام‌های داخل اپ</a>
      <a href="unlimited_admin.php">پلن چندکاربره</a>
      <a href="amir.php">پنل اصلی ←</a>
    </nav>
  </header>

  <h1>کنترل‌پنل اپلیکیشن اندروید</h1>

  <?php if ($msg !== ''): ?>
    <div class="alert <?= $msgType === 'err' ? 'alert-err' : 'alert-ok' ?>"><?=e($msg)?></div>
  <?php endif ?>

  <section class="kpi-grid">
    <div class="kpi"><small>دستگاه‌های فعال</small><strong style="color:var(--ok)"><?=(int)$stats['active_devices']?></strong></div>
    <div class="kpi"><small>آنلاین ۲۴ ساعت اخیر</small><strong style="color:var(--cyan)"><?=(int)$stats['online_24h']?></strong></div>
    <div class="kpi"><small>کدهای فعال منتظر مصرف</small><strong style="color:var(--gold)"><?=(int)$stats['pending_codes']?></strong></div>
    <div class="kpi"><small>دستگاه‌های لغوشده</small><strong style="color:var(--muted)"><?=(int)$stats['revoked_devices']?></strong></div>
  </section>

  <section class="card" style="border-color:rgba(34,211,238,.55)">
    <h2>آپلود و انتشار نسخه جدید اپلیکیشن (بروزرسانی داخل اپ)</h2>
    <p>
      نسخه فعلی ثبت‌شده: <b style="color:var(--cyan)" dir="ltr">v<?=e((string)($currentRelease['version'] ?? '0.3'))?> (<?=(int)($currentRelease['version_code'] ?? 3)?>)</b>
      · فایل <b dir="ltr">AsamPing.apk</b>:
      <?php if ($apkExists): ?>
        <b style="color:var(--ok)"><?=e((string)$apkSizeMb)?> MB</b> (آخرین آپلود: <bdi><?=e($apkUpdated)?></bdi>)
      <?php else: ?>
        <b style="color:var(--err)">هنوز آپلود نشده</b>
      <?php endif ?>
    </p>
    <form id="releaseUploadForm" method="post" enctype="multipart/form-data" autocomplete="off">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <input type="hidden" name="upload_release" value="1">
      <div class="grid-3">
        <label>شماره نسخه (مثال: 0.4)
          <input name="rel_version" type="text" dir="ltr" required value="<?=e((string)($currentRelease['version'] ?? '0.3'))?>">
        </label>
        <label>کد عددی نسخه (version_code)
          <input name="rel_version_code" type="number" min="1" dir="ltr" required value="<?=(int)($currentRelease['version_code'] ?? 3)?>">
        </label>
        <label>حداقل نسخه مجاز (اجباری)
          <input name="rel_min_code" type="number" min="1" dir="ltr" value="<?=(int)($currentRelease['min_supported_code'] ?? 1)?>">
        </label>
      </div>
      <label>تغییرات نسخه جدید (در پنجره بروزرسانی اپ نمایش داده می‌شود)
        <textarea name="rel_notes" rows="2" maxlength="600" placeholder="بهبود سرعت، رفع خطاها و..."><?=e((string)($currentRelease['notes'] ?? ''))?></textarea>
      </label>
      <label>فایل APK جدید (اختیاری اگر فقط متن/شماره نسخه را ویرایش می‌کنید)
        <input id="apkFileInput" name="apk_file" type="file" accept=".apk,application/vnd.android.package-archive">
      </label>
      <p style="font-size:11.5px;margin-top:-6px;color:var(--muted)">
        آپلود هوشمند تکه‌ای فعال است (محدودیت PHP هاست را دور می‌زند) ·
        پوشه <b dir="ltr"><?=e(basename(__DIR__))?>/</b>:
        <b style="color:<?= $dirWritable ? 'var(--ok)' : 'var(--err)' ?>"><?= $dirWritable ? 'قابل نوشتن ✓' : 'مجوز نوشتن ندارد!' ?></b> ·
        سقف تک‌فایل هاست: <b dir="ltr"><?=e((string)ini_get('upload_max_filesize'))?> / <?=e((string)ini_get('post_max_size'))?></b>
      </p>
      <div id="uploadProgressBox" style="display:none;margin:12px 0 14px;padding:12px 14px;border-radius:14px;background:#0b071e;border:1px solid rgba(34,211,238,.45)">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:13px;margin-bottom:8px;flex-wrap:wrap">
          <span id="uploadStatusText" style="color:var(--cyan);font-weight:700">در حال آماده‌سازی آپلود...</span>
          <span id="uploadPercentText" dir="ltr" style="color:var(--text);font-weight:800;font-family:ui-monospace,monospace">0%</span>
        </div>
        <div style="height:10px;border-radius:999px;background:rgba(255,255,255,.1);overflow:hidden">
          <div id="uploadProgressBar" style="width:0%;height:100%;border-radius:999px;background:linear-gradient(90deg,#7C3AED,#C026FF,#22D3EE);transition:width .18s ease"></div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:11.5px;color:var(--muted);margin-top:6px" dir="ltr">
          <span id="uploadBytesText">0 MB / 0 MB</span>
          <span id="uploadSpeedText">—</span>
        </div>
      </div>
      <div id="uploadResultMsg" style="display:none;margin:10px 0" class="alert"></div>
      <div class="row-actions">
        <button id="uploadSubmitBtn" type="submit" name="upload_release" value="1">آپلود و انتشار بروزرسانی</button>
        <a href="app_download.php" style="color:var(--cyan);font-size:13px;text-decoration:none">مشاهده صفحه دانلود ↗</a>
      </div>
    </form>
    <script>
    (function(){
      var form = document.getElementById('releaseUploadForm');
      if (!form || !window.XMLHttpRequest || !window.FormData) return;
      var fileInput = document.getElementById('apkFileInput');
      var box = document.getElementById('uploadProgressBox');
      var bar = document.getElementById('uploadProgressBar');
      var pctEl = document.getElementById('uploadPercentText');
      var stEl = document.getElementById('uploadStatusText');
      var bytesEl = document.getElementById('uploadBytesText');
      var speedEl = document.getElementById('uploadSpeedText');
      var btn = document.getElementById('uploadSubmitBtn');
      var resEl = document.getElementById('uploadResultMsg');
      var origBtn = btn.textContent;
      var csrfVal = (form.querySelector('input[name="csrf"]') || {}).value || '';

      function fmtMb(b) { return (b / 1048576).toFixed(2) + ' MB'; }
      function setBusy(busy) {
        btn.disabled = busy;
        btn.textContent = busy ? 'در حال آپلود...' : origBtn;
      }
      function showError(title, msg) {
        setBusy(false);
        stEl.textContent = title;
        stEl.style.color = '#FB7185';
        resEl.className = 'alert alert-err';
        resEl.textContent = msg;
        resEl.style.display = 'block';
      }
      function showOk(msg) {
        setBusy(false);
        bar.style.width = '100%';
        pctEl.textContent = '100%';
        stEl.textContent = '✓ آپلود با موفقیت انجام شد!';
        stEl.style.color = '#34D399';
        resEl.className = 'alert alert-ok';
        resEl.textContent = msg;
        resEl.style.display = 'block';
        setTimeout(function(){ window.location.reload(); }, 1500);
      }
      function postForm(fd, onProgress) {
        return new Promise(function(resolve, reject){
          var xhr = new XMLHttpRequest();
          xhr.open('POST', window.location.href, true);
          xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
          if (csrfVal) xhr.setRequestHeader('X-CSRF-Token', csrfVal);
          if (onProgress) {
            xhr.upload.addEventListener('progress', onProgress);
          }
          xhr.addEventListener('load', function(){
            var txt = xhr.responseText || '';
            var data = null;
            try { data = JSON.parse(txt); } catch (e) {}
            if (xhr.status >= 200 && xhr.status < 300 && data && data.ok) {
              resolve(data);
              return;
            }
            if (data && data.message) {
              var err = new Error(data.message);
              err.httpStatus = xhr.status;
              reject(err);
              return;
            }
            var snippet = txt.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 180);
            var err2 = new Error('پاسخ نامعتبر از سرور (HTTP ' + xhr.status + ')' + (snippet ? ': ' + snippet : ''));
            err2.httpStatus = xhr.status;
            reject(err2);
          });
          xhr.addEventListener('error', function(){
            var err = new Error('ارتباط با سرور قطع شد؛ اینترنت خود را بررسی کنید.');
            err.retryable = true;
            reject(err);
          });
          xhr.addEventListener('timeout', function(){
            var err = new Error('زمان پاسخ سرور به پایان رسید.');
            err.retryable = true;
            reject(err);
          });
          xhr.timeout = 120000;
          xhr.send(fd);
        });
      }

      form.addEventListener('submit', async function(ev){
        ev.preventDefault();
        var file = fileInput && fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
        var ver = (form.querySelector('input[name="rel_version"]') || {}).value || '';
        var verCode = (form.querySelector('input[name="rel_version_code"]') || {}).value || '';
        var minCode = (form.querySelector('input[name="rel_min_code"]') || {}).value || '1';
        var notes = (form.querySelector('textarea[name="rel_notes"]') || {}).value || '';

        box.style.display = 'block';
        resEl.style.display = 'none';
        bar.style.width = '0%';
        pctEl.textContent = '0%';
        stEl.style.color = '#22D3EE';
        bytesEl.textContent = '0 MB / 0 MB';
        speedEl.textContent = '—';
        setBusy(true);

        // Metadata-only update (no APK selected)
        if (!file) {
          stEl.textContent = 'در حال ذخیره اطلاعات نسخه...';
          try {
            var metaFd = new FormData(form);
            var metaRes = await postForm(metaFd);
            showOk(metaRes.message || 'اطلاعات نسخه ذخیره شد.');
          } catch (e) {
            showError('خطا در ذخیره نسخه', e.message || 'ذخیره اطلاعات ناموفق بود.');
          }
          return;
        }

        if (!/\.apk$/i.test(file.name)) {
          showError('فرمت فایل نامعتبر', 'فقط فایل با پسوند .apk مجاز است.');
          return;
        }
        if (typeof file.slice !== 'function') {
          showError('مرورگر قدیمی است', 'لطفاً از مرورگر به‌روز استفاده کنید.');
          return;
        }

        var uploadId = '';
        var start = Date.now();
        try {
          stEl.textContent = 'در حال آماده‌سازی آپلود تکه‌ای...';
          bytesEl.textContent = '0 MB / ' + fmtMb(file.size);
          var initFd = new FormData();
          initFd.append('csrf', csrfVal);
          initFd.append('apk_chunk_action', 'init');
          initFd.append('rel_version', ver);
          initFd.append('rel_version_code', verCode);
          initFd.append('file_name', file.name);
          initFd.append('file_size', String(file.size));
          var initRes = await postForm(initFd);
          uploadId = initRes.upload_id;
          var chunkSize = Math.max(262144, parseInt(initRes.chunk_size, 10) || 1048576);
          var totalChunks = Math.ceil(file.size / chunkSize);

          var offset = 0;
          var chunkIndex = 0;
          while (offset < file.size) {
            chunkIndex++;
            var end = Math.min(file.size, offset + chunkSize);
            var blob = file.slice(offset, end);
            var attempt = 0;
            var uploaded = false;
            while (!uploaded) {
              attempt++;
              try {
                var partFd = new FormData();
                partFd.append('csrf', csrfVal);
                partFd.append('apk_chunk_action', 'part');
                partFd.append('upload_id', uploadId);
                partFd.append('offset', String(offset));
                partFd.append('chunk', blob, 'part.bin');
                await postForm(partFd, function(e){
                  if (!e.lengthComputable) return;
                  var cur = Math.min(file.size, offset + Math.min(e.loaded, blob.size));
                  var pct = Math.min(99, Math.round((cur / file.size) * 100));
                  bar.style.width = pct + '%';
                  pctEl.textContent = pct + '%';
                  bytesEl.textContent = fmtMb(cur) + ' / ' + fmtMb(file.size);
                  var elapsed = Math.max(0.2, (Date.now() - start) / 1000);
                  speedEl.textContent = ((cur / 1048576) / elapsed).toFixed(2) + ' MB/s';
                  stEl.textContent = 'در حال آپلود بخش ' + chunkIndex + ' از ' + totalChunks + '... (' + pct + '%)';
                });
                uploaded = true;
              } catch (partErr) {
                var canRetry = partErr.retryable || (partErr.httpStatus >= 500 && partErr.httpStatus < 600);
                if (canRetry && attempt < 3) {
                  stEl.textContent = 'تلاش مجدد بخش ' + chunkIndex + ' (' + attempt + '/3)...';
                  await new Promise(function(r){ setTimeout(r, 1200 * attempt); });
                  continue;
                }
                throw partErr;
              }
            }
            offset = end;
            var donePct = Math.min(99, Math.round((offset / file.size) * 100));
            bar.style.width = donePct + '%';
            pctEl.textContent = donePct + '%';
            bytesEl.textContent = fmtMb(offset) + ' / ' + fmtMb(file.size);
          }

          stEl.textContent = 'آپلود کامل شد؛ در حال بررسی سلامت فایل و ثبت نسخه...';
          var finFd = new FormData();
          finFd.append('csrf', csrfVal);
          finFd.append('apk_chunk_action', 'finish');
          finFd.append('upload_id', uploadId);
          finFd.append('file_size', String(file.size));
          finFd.append('rel_version', ver);
          finFd.append('rel_version_code', verCode);
          finFd.append('rel_min_code', minCode);
          finFd.append('rel_notes', notes);
          var finRes = await postForm(finFd);
          showOk(finRes.message || 'نسخه جدید با موفقیت آپلود و منتشر شد.');
        } catch (err) {
          if (uploadId) {
            try {
              var ab = new FormData();
              ab.append('csrf', csrfVal);
              ab.append('apk_chunk_action', 'abort');
              ab.append('upload_id', uploadId);
              postForm(ab).catch(function(){});
            } catch (ignored) {}
          }
          showError('خطا در آپلود', err.message || 'آپلود ناموفق بود.');
        }
      });
    })();
    </script>
  </section>

  <section class="card">
    <h2>تنظیمات اتصال پاسارگارد · <bdi><?=e((string)parse_url($cfg['base_url'], PHP_URL_HOST))?></bdi></h2>
    <p>کلید فعلی از <b><?=empty($settings['api_key']) ? 'تنظیمات سایت (config.php)' : 'تنظیمات پنل اپ'?></b> خوانده می‌شود.</p>
    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
      <label>کلید جدید API (اختیاری)
        <input name="key" dir="ltr" type="password" autocomplete="new-password" placeholder="X-Api-Key">
      </label>
      <label>دامنهٔ اشتراک در صورت تفاوت با دامنهٔ پنل
        <input name="host" dir="ltr" type="text" placeholder="sub.example.com" value="<?=e((string)($settings['sub_host'] ?? ''))?>">
      </label>
      <label>اعلان عمومی داخل اپلیکیشن (حداکثر ۲۲۰ کاراکتر)
        <input name="notice" type="text" maxlength="220" value="<?=e((string)($settings['notice'] ?? ''))?>">
      </label>
      <div class="row-actions">
        <button type="submit">ذخیرهٔ تنظیمات</button>
        <button type="submit" name="reset" value="1" class="secondary">بازگشت به کلید سایت</button>
        <button type="submit" name="purge_codes" value="1" class="danger">پاک‌سازی کدهای منقضی</button>
      </div>
    </form>
  </section>

  <section class="card">
    <h2>دستگاه‌های مجاز (حداکثر ۱۵۰ مورد اخیر)</h2>
    <form method="get" class="row-actions" style="margin-bottom:14px">
      <input type="search" name="q" value="<?=e($search)?>" placeholder="جستجو با شماره تماس، نام کاربری، نام کانفیگ یا شناسه سرویس..." style="flex:1;margin:0">
      <button type="submit" class="secondary">جستجو</button>
      <?php if ($search !== ''): ?><a href="app_admin.php" style="color:var(--muted);font-size:13px">پاک کردن</a><?php endif ?>
    </form>
    <?php if (!$devices): ?>
      <p>دستگاه فعالی مطابق جستجو یافت نشد.</p>
    <?php else: ?>
      <?php foreach ($devices as $d): ?>
        <div class="dev">
          <div>
            <div><strong><bdi><?=e($d['username'])?></bdi></strong> · <bdi><?=e($d['service_code'])?></bdi></div>
            <div>
              <span class="badge"><?=e((string)$d['device_name'])?></span>
              <?php if (!empty($d['device_os'])): ?><span class="badge"><?=e((string)$d['device_os'])?></span><?php endif ?>
              <?php if (!empty($d['app_version'])): ?><span class="badge">v<?=e((string)$d['app_version'])?></span><?php endif ?>
              <span class="badge">آخرین فعالیت: <?=e(function_exists('toJalali') ? toJalali($d['last_seen_at'] ?? '') : (string)($d['last_seen_at'] ?? ''))?></span>
            </div>
          </div>
          <form method="post" onsubmit="return confirm('دسترسی این دستگاه لغو شود؟');">
            <input type="hidden" name="csrf" value="<?=e(webCsrf())?>">
            <button name="revoke" value="<?=(int)$d['id']?>" class="danger" type="submit">لغو دسترسی</button>
          </form>
        </div>
      <?php endforeach ?>
    <?php endif ?>
  </section>
</div>
</body>
</html>
