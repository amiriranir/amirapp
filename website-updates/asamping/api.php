<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/access_guard.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/PasarGuard.php';
$config = require __DIR__ . '/config.php';

$user = currentUser();
if (!$user || isUserDisabled($user)) {
    echo json_encode(['ok' => false, 'error' => 'login']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action === 'support_list') {
        $list = [];
        try {
            $list = getUserSupportMessages((int)$user['id']);
        } catch (Exception $e) {}
        $out = [];
        foreach ($list as $m) {
            $out[] = [
                'id' => (int)$m['id'],
                'message' => $m['message'],
                'reply' => $m['reply'] ?? '',
                'created_at' => toJalali($m['created_at'] ?? ''),
                'has_reply' => !empty($m['reply']),
            ];
        }
        echo json_encode(['ok' => true, 'items' => $out], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'support_send') {
        $msg = trim((string)($_POST['message'] ?? ''));
        if (mb_strlen($msg) < 5) {
            echo json_encode(['ok' => false, 'error' => 'پیام کوتاه است']);
            exit;
        }
        saveSupportMessage($user, $msg);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'toggle_service') {
        $vpnUser = trim((string)($_POST['vpn_username'] ?? ''));
        if ($vpnUser === '') {
            echo json_encode(['ok' => false, 'error' => 'نام کانفیگ خالی']);
            exit;
        }
        // اطمینان از مالکیت
        $owned = false;
        foreach (getUserServices($user['username']) as $s) {
            if (($s['vpn_username'] ?? '') === $vpnUser) { $owned = true; break; }
        }
        if (!$owned) {
            echo json_encode(['ok' => false, 'error' => 'دسترسی ندارید']);
            exit;
        }
        $pg = new PasarGuard($config);
        $remote = $pg->getUser($vpnUser);
        $cur = $remote['status'] ?? 'active';
        $newStatus = ($cur === 'active') ? 'disabled' : 'active';
        $pg->modifyUser($vpnUser, ['status' => $newStatus]);
        $stFa = $newStatus === 'active' ? 'فعال' : 'غیرفعال';
        $stCol = $newStatus === 'active' ? '#7dffa8' : '#ff6b6b';
        echo json_encode(['ok' => true, 'status' => $newStatus, 'label' => $stFa, 'color' => $stCol], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'unknown']);
} catch (Exception $ex) {
    echo json_encode(['ok' => false, 'error' => $ex->getMessage()]);
}
