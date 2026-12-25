<?php
declare(strict_types=1);

/**
 * ASAM PING Admin Panel — Unified Secure JSON API Entry Point
 */

require_once __DIR__ . '/admin_lib/bootstrap.php';
require_once __DIR__ . '/admin_lib/auth.php';
require_once __DIR__ . '/admin_lib/vpn_client.php';
require_once __DIR__ . '/admin_lib/services_ops.php';
require_once __DIR__ . '/admin_lib/api_core.php';
require_once __DIR__ . '/admin_lib/api_business.php';

$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));

// Handle CSV export separately (streams file with Content-Disposition)
if ($action === 'export_csv') {
    apSecurityHeaders(false);
    apEnsureSchema();
    $admin = apRequirePerm('reports');
    apHandleExportCsv((string)($_GET['type'] ?? 'transactions'), $admin);
    exit;
}

if ($action === 'backup_download') {
    apEnsureSchema();
    $admin = apRequirePerm('security');
    apHandleBackupDownload((string)($_GET['file'] ?? ''), $admin);
    exit;
}

apSecurityHeaders(true);
apEnsureSchema();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$body = ($method === 'POST') ? array_merge($_POST, apJsonBody()) : $_GET;

// Public auth endpoints (still CSRF-protected for login/2FA!)
$publicActions = ['auth_status', 'login', 'verify_2fa', 'logout'];
if ($method === 'POST' && !apVerifyCsrf()) {
    apJson(false, ['error' => 'csrf_invalid', 'message' => 'نشست امنیتی منقضی شده است. صفحه را تازه‌سازی کنید.'], 403);
}

try {
    if (in_array($action, $publicActions, true)) {
        if ($action === 'auth_status') {
            $adm = apCurrentAdmin();
            apJson(true, [
                'authenticated' => $adm !== null,
                'admin' => $adm,
                'csrf' => apCsrfToken(),
                'pending_2fa' => !empty($_SESSION['ap_pending_2fa']),
            ]);
        }
        if ($method !== 'POST') {
            apJson(false, ['error' => 'method_not_allowed', 'message' => 'متد نامعتبر است.'], 405);
        }
        if ($action === 'login') {
            $res = apAttemptLogin((string)($body['username'] ?? ''), (string)($body['password'] ?? ''));
            if ($res['state'] === 'failed') {
                apJson(false, ['message' => $res['message']], 401);
            }
            apJson(true, array_merge($res, ['csrf' => apCsrfToken()]));
        }
        if ($action === 'verify_2fa') {
            $res = apVerifyPending2fa((string)($body['code'] ?? ''));
            if ($res['state'] === 'failed') {
                apJson(false, ['message' => $res['message']], 401);
            }
            apJson(true, array_merge($res, ['csrf' => apCsrfToken()]));
        }
        if ($action === 'logout') {
            apLogoutAdmin();
            apJson(true, ['csrf' => apCsrfToken()]);
        }
    }

    // All other routes require authenticated admin session
    $admin = apCurrentAdmin();
    if (!$admin) {
        apJson(false, ['error' => 'auth_required', 'message' => 'لطفاً وارد پنل مدیریت شوید.'], 401);
    }

    // Try core handlers first, then business handlers
    if (apHandleCoreAction($action, $method, $body, $admin)) {
        exit;
    }
    if (apHandleBusinessAction($action, $method, $body, $admin)) {
        exit;
    }

    apJson(false, ['error' => 'unknown_action', 'message' => 'عملیات درخواستی شناخته نشد.'], 404);
} catch (InvalidArgumentException $e) {
    apJson(false, ['error' => 'validation_error', 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    $ref = strtoupper(bin2hex(random_bytes(3)));
    error_log("AsamPing admin_api [{$action}] REF:{$ref} " . get_class($e) . ': ' . $e->getMessage());
    apJson(false, ['error' => 'server_error', 'ref' => $ref, 'message' => $e->getMessage() !== '' ? mb_substr($e->getMessage(), 0, 260) : ('خطای سرور (کد پیگیری: ' . $ref . ')')], 500);
}
