<?php
/**
 * بازگشت از درگاه دیجی‌پی / درگاه / سپ
 * درگاه: ?success=1&status=2&trackId=...&orderId=PO...
 * دیجی‌پی: POST/GET با providerId + trackingCode (+ result, type, amount)
 */
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

session_start();

$ok = false;
$message = 'پرداخت ناموفق یا لغو شد.';
$amount = 0;
$extraInfo = '';
$debug = [];

function cb_log(string $msg): void
{
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($dir . '/payment_log.txt', date('Y-m-d H:i:s') . ' | ' . $msg . "\n", FILE_APPEND);
}

/** خواندن فیلد از GET/POST یا JSON body */
function cb_input(string $key, $default = '')
{
    if (isset($_POST[$key])) {
        return $_POST[$key];
    }
    if (isset($_GET[$key])) {
        return $_GET[$key];
    }
    static $jsonBody = null;
    if ($jsonBody === null) {
        $raw = file_get_contents('php://input');
        $jsonBody = is_string($raw) && $raw !== '' ? (json_decode($raw, true) ?: []) : [];
        if (!is_array($jsonBody)) {
            $jsonBody = [];
        }
    }
    return $jsonBody[$key] ?? $default;
}

try {
    require_once __DIR__ . '/helpers.php';
    require_once __DIR__ . '/PasarGuard.php';
    $config = require __DIR__ . '/config.php';

    $trackId = (int)(cb_input('trackId', 0));
    $successFlag = (string)cb_input('success', '');
    $orderId = (string)cb_input('orderId', '');
    $status = (string)cb_input('status', '');

    // تشخیص دیجی‌پی
    $dpProviderId = (string)cb_input('providerId', '');
    $dpTrackingCode = (string)cb_input('trackingCode', '');
    $dpResult = strtoupper((string)cb_input('result', ''));
    $dpType = (int)cb_input('type', 11);
    $dpAmountRial = (int)cb_input('amount', 0);

    $isDigipay = ($dpProviderId !== '' && $dpTrackingCode !== '');
    $isZibal = !$isDigipay && (($trackId > 0) || ($successFlag !== '') || (isset($_GET['orderId']) && $orderId !== ''));

    cb_log('HIT isDigipay=' . ($isDigipay ? '1' : '0') . ' isZibal=' . ($isZibal ? '1' : '0')
        . ' trackId=' . $trackId . ' success=' . $successFlag
        . ' orderId=' . $orderId . ' providerId=' . $dpProviderId
        . ' trackingCode=' . $dpTrackingCode . ' result=' . $dpResult);

    if ($isDigipay) {
        if (!is_file(__DIR__ . '/Digipay.php')) {
            throw new Exception('فایل Digipay.php روی سرور پیدا نشد.');
        }
        require_once __DIR__ . '/Digipay.php';

        $orderId = $dpProviderId;
        $isCharge = (strpos($orderId, 'CH') === 0);
        $isPurchase = (strpos($orderId, 'PO') === 0);

        if (!$isCharge && !$isPurchase) {
            try {
                $st = db()->prepare('SELECT charge_code FROM charges WHERE charge_code = ? LIMIT 1');
                $st->execute([$orderId]);
                if ($st->fetch()) {
                    $isCharge = true;
                }
            } catch (Exception $e) {
                cb_log('charges lookup: ' . $e->getMessage());
            }
            if (!$isCharge) {
                try {
                    $st2 = db()->prepare('SELECT order_code FROM public_orders WHERE order_code = ? LIMIT 1');
                    $st2->execute([$orderId]);
                    if ($st2->fetch()) {
                        $isPurchase = true;
                    }
                } catch (Exception $e) {
                    cb_log('orders lookup: ' . $e->getMessage());
                }
            }
        }

        if (!$isCharge && !$isPurchase) {
            throw new Exception('سفارش «' . $orderId . '» در دیتابیس پیدا نشد.');
        }

        if ($dpResult === 'FAILURE' || $dpResult === 'FAILED' || $dpResult === 'CANCEL') {
            if ($isCharge) {
                try {
                    db()->prepare('UPDATE charges SET status = ?, receipt_note = CONCAT(IFNULL(receipt_note,""), ?), updated_at = ? WHERE charge_code = ? AND status = ?')
                        ->execute(['rejected', ' | دیجی‌پی ناموفق/لغو', date('Y-m-d H:i:s'), $orderId, 'pending']);
                } catch (Exception $e) { /* ignore */ }
            } else {
                try {
                    updatePublicOrder($orderId, [
                        'status' => 'rejected',
                        'receipt_note' => 'دیجی‌پی: ناموفق یا لغو',
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                } catch (Exception $e) { /* ignore */ }
            }
            throw new Exception('پرداخت دیجی‌پی ناموفق یا لغو شد.');
        }

        $digipay = new Digipay($config);
        if (!$digipay->isConfigured()) {
            throw new Exception('اطلاعات دیجی‌پی در config تنظیم نشده است.');
        }

        $verify = $digipay->verify($dpTrackingCode, $orderId, $dpType > 0 ? $dpType : 11);
        cb_log('DIGIPAY VERIFY ' . json_encode($verify, JSON_UNESCAPED_UNICODE));

        $paidAmountRial = (int)($verify['amount'] ?? $dpAmountRial);
        $rrn = (string)($verify['rrn'] ?? '');
        $rialFactor = $digipay->getRialFactor();

        if ($isCharge) {
            $st = db()->prepare('SELECT c.*, u.username FROM charges c INNER JOIN users u ON u.id = c.user_id WHERE c.charge_code = ? LIMIT 1');
            $st->execute([$orderId]);
            $charge = $st->fetch();
            if (!$charge) {
                throw new Exception('درخواست شارژ «' . $orderId . '» یافت نشد.');
            }

            $amount = (int)$charge['amount'];
            $expectedRial = $amount * $rialFactor;
            if (abs($paidAmountRial - $expectedRial) > 1000) {
                cb_log("AMOUNT MISMATCH digipay charge={$orderId} expected={$expectedRial} paid={$paidAmountRial}");
                throw new Exception('مبلغ پرداخت‌شده با مبلغ سفارش مطابقت ندارد.');
            }
            if ($charge['status'] === 'approved') {
                $ok = true;
                $message = 'این پرداخت قبلاً تأیید شده و موجودی اضافه شده است.';
            } else {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $st2 = $pdo->prepare('SELECT * FROM charges WHERE charge_code = ? AND status = ? FOR UPDATE');
                    $st2->execute([$orderId, 'pending']);
                    $row = $st2->fetch();
                    if (!$row) {
                        $pdo->rollBack();
                        $ok = true;
                        $message = 'این پرداخت قبلاً پردازش شده است.';
                    } else {
                        $note = 'دیجی‌پی | tracking:' . $dpTrackingCode . ' | RRN:' . $rrn;
                        $pdo->prepare('UPDATE charges SET status = ?, receipt_note = ?, updated_at = ? WHERE charge_code = ?')
                            ->execute(['approved', $note, date('Y-m-d H:i:s'), $orderId]);
                        $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')
                            ->execute([(int)$row['amount'], (int)$row['user_id']]);
                        $pdo->commit();
                        addTransaction($charge['username'], 'charge', (int)$row['amount'], 'شارژ آنلاین دیجی‌پی - ' . $orderId);
                        $ok = true;
                        $message = 'پرداخت موفق بود. موجودی کیف پول شارژ شد.';
                        $amount = (int)$row['amount'];
                    }
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            }
        } else {
            // خرید سرویس
            $order = getPublicOrder($orderId);
            if (!$order) {
                throw new Exception('سفارش «' . $orderId . '» یافت نشد.');
            }

            $amount = (int)$order['price'];
            $walletUse = 0;
            $prevNote = (string)($order['receipt_note'] ?? '');
            if (preg_match('/WALLET:(\d+)/', $prevNote, $wm)) {
                $walletUse = (int)$wm[1];
            }
            $gatewayExpectedToman = max(0, $amount - $walletUse);
            $expectedRial = $gatewayExpectedToman * $rialFactor;
            if (abs($paidAmountRial - $expectedRial) > 1000) {
                cb_log("AMOUNT MISMATCH digipay order={$orderId} expected={$expectedRial} paid={$paidAmountRial}");
                throw new Exception('مبلغ پرداخت‌شده با مبلغ سفارش مطابقت ندارد.');
            }

            if ($order['status'] === 'approved' || !empty($order['vpn_username'])) {
                $ok = true;
                $message = 'این سفارش قبلاً پردازش شده است.';
                $extraInfo = (string)($order['subscription_url'] ?? '');
            } else {
                $gb = (int)$order['gb'];
                $months = max(1, (int)($order['months'] ?? 1));
                $bytes = $gb * 1024 * 1024 * 1024;
                $expireSec = $months * 30 * 86400;

                $pg = new PasarGuard($config);
                $vpnName = generateUsername('s');
                try {
                    $created = $pg->createUser(
                        $vpnName,
                        (int)$config['group_id'],
                        $bytes,
                        $expireSec,
                        'خرید آنلاین دیجی‌پی ' . $orderId
                    );
                } catch (Exception $e) {
                    cb_log('PasarGuard createUser failed: ' . $e->getMessage());
                    throw new Exception('پرداخت تأیید شد ولی ساخت کانفیگ خطا داد: ' . $e->getMessage() . ' — کد سفارش: ' . $orderId);
                }
                $subUrl = (string)($created['subscription_url'] ?? '');

                $note = 'دیجی‌پی | tracking:' . $dpTrackingCode . ' | RRN:' . $rrn;
                if ($walletUse > 0) {
                    $note .= ' | WALLET:' . $walletUse;
                }
                updatePublicOrder($orderId, [
                    'status' => 'approved',
                    'vpn_username' => $vpnName,
                    'subscription_url' => $subUrl,
                    'receipt_note' => $note,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

                $userId = (int)($order['user_id'] ?? 0);
                if ($userId > 0) {
                    $user = findUserById($userId);
                    if ($user) {
                        if ($walletUse > 0) {
                            $curBal = (int)($user['balance'] ?? 0);
                            $actualDeduct = min($walletUse, $curBal);
                            if ($actualDeduct > 0) {
                                deductBalance($user['username'], $actualDeduct);
                            }
                        }

                        $service = [
                            'id' => 'SV' . time() . random_int(10, 99),
                            'vpn_username' => $vpnName,
                            'subscription_url' => $subUrl,
                            'gb' => $gb,
                            'months' => $months,
                            'title' => "{$gb} گیگ / {$months} ماه",
                            'price' => $amount,
                            'created_at' => date('Y-m-d H:i:s'),
                            'expire_at' => date('Y-m-d H:i:s', time() + $expireSec),
                        ];
                        addServiceToUser($user['username'], $service);

                        $txNote = "خرید آنلاین دیجی‌پی {$gb} گیگ / {$months} ماه - {$orderId}";
                        if ($walletUse > 0) {
                            $txNote .= " (کیف پول: {$walletUse} + درگاه: " . ($amount - $walletUse) . ")";
                        }
                        addTransaction($user['username'], 'buy', -$amount, $txNote);
                    }
                }

                $ok = true;
                $message = 'پرداخت موفق بود. سرویس شما ساخته شد.';
                $extraInfo = $subUrl;
            }
        }
    } elseif ($isZibal) {
        if (!is_file(__DIR__ . '/Zibal.php')) {
            throw new Exception('فایل Zibal.php روی سرور پیدا نشد. آن را آپلود کنید.');
        }
        require_once __DIR__ . '/Zibal.php';

        if ($trackId <= 0) {
            throw new Exception('شناسه تراکنش (trackId) یافت نشد.');
        }
        if ($orderId === '') {
            throw new Exception('شناسه سفارش (orderId) یافت نشد.');
        }

        $isCharge = (strpos($orderId, 'CH') === 0);
        $isPurchase = (strpos($orderId, 'PO') === 0);

        if (!$isCharge && !$isPurchase) {
            try {
                $st = db()->prepare('SELECT charge_code FROM charges WHERE charge_code = ? LIMIT 1');
                $st->execute([$orderId]);
                if ($st->fetch()) {
                    $isCharge = true;
                }
            } catch (Exception $e) {
                cb_log('charges lookup: ' . $e->getMessage());
            }
            if (!$isCharge) {
                try {
                    $st2 = db()->prepare('SELECT order_code FROM public_orders WHERE order_code = ? LIMIT 1');
                    $st2->execute([$orderId]);
                    if ($st2->fetch()) {
                        $isPurchase = true;
                    }
                } catch (Exception $e) {
                    cb_log('orders lookup: ' . $e->getMessage());
                }
            }
        }

        if (!$isCharge && !$isPurchase) {
            throw new Exception('سفارش «' . $orderId . '» در دیتابیس پیدا نشد. ممکن است هنگام هدایت به درگاه ثبت نشده باشد.');
        }

        // success=0 → لغو کاربر
        if ($successFlag === '0') {
            if ($isCharge) {
                try {
                    db()->prepare('UPDATE charges SET status = ?, receipt_note = CONCAT(IFNULL(receipt_note,""), ?), updated_at = ? WHERE charge_code = ? AND status = ?')
                        ->execute(['rejected', ' | درگاه لغو', date('Y-m-d H:i:s'), $orderId, 'pending']);
                } catch (Exception $e) { /* ignore */ }
            } else {
                try {
                    updatePublicOrder($orderId, [
                        'status' => 'rejected',
                        'receipt_note' => 'درگاه: لغو توسط کاربر',
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                } catch (Exception $e) { /* ignore */ }
            }
            throw new Exception('پرداخت توسط کاربر لغو شد.');
        }

        $zibal = new Zibal($config);
        if (!$zibal->isConfigured()) {
            throw new Exception('کد مرچنت درگاه در config تنظیم نشده است.');
        }

        $verify = $zibal->verify($trackId);
        cb_log('VERIFY ' . json_encode($verify, JSON_UNESCAPED_UNICODE));

        $result = (int)($verify['result'] ?? 0);
        // 100 = اولین تأیید موفق | 201 = قبلاً تأیید شده
        if ($result !== 100 && $result !== 201) {
            $msg = (string)($verify['message'] ?? ('کد نتیجه: ' . $result));
            throw new Exception('تأیید درگاه ناموفق: ' . $msg);
        }

        $paidAmountRial = (int)($verify['amount'] ?? 0);
        $refNumber = (string)($verify['refNumber'] ?? $verify['ref_number'] ?? '');
        $cardNumber = (string)($verify['cardNumber'] ?? $verify['card_number'] ?? '');
        $rialFactor = (int)($config['zibal']['rial_factor'] ?? 10);
        if ($rialFactor < 1) {
            $rialFactor = 10;
        }

        if ($isCharge) {
            $st = db()->prepare('SELECT c.*, u.username FROM charges c INNER JOIN users u ON u.id = c.user_id WHERE c.charge_code = ? LIMIT 1');
            $st->execute([$orderId]);
            $charge = $st->fetch();
            if (!$charge) {
                throw new Exception('درخواست شارژ «' . $orderId . '» یافت نشد.');
            }

            $amount = (int)$charge['amount'];
            $expectedRial = $amount * $rialFactor;
            // فقط در تأیید اول مبلغ را چک می‌کنیم (نتیجه ۱۰۰)
            if ($result === 100 && abs($paidAmountRial - $expectedRial) > 1000) {
                cb_log("AMOUNT MISMATCH charge={$orderId} expected={$expectedRial} paid={$paidAmountRial}");
                throw new Exception('مبلغ پرداخت‌شده با مبلغ سفارش مطابقت ندارد. با پشتیبانی تماس بگیرید.');
            }
            if ($charge['status'] === 'approved' || $result === 201) {
                $ok = true;
                $message = 'این پرداخت قبلاً تأیید شده و موجودی اضافه شده است.';
            } else {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $st2 = $pdo->prepare('SELECT * FROM charges WHERE charge_code = ? AND status = ? FOR UPDATE');
                    $st2->execute([$orderId, 'pending']);
                    $row = $st2->fetch();
                    if (!$row) {
                        $pdo->rollBack();
                        $ok = true;
                        $message = 'این پرداخت قبلاً پردازش شده است.';
                    } else {
                        $note = 'درگاه | trackId:' . $trackId . ' | Ref:' . $refNumber . ($cardNumber ? ' | ' . $cardNumber : '');
                        $pdo->prepare('UPDATE charges SET status = ?, receipt_note = ?, updated_at = ? WHERE charge_code = ?')
                            ->execute(['approved', $note, date('Y-m-d H:i:s'), $orderId]);
                        $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')
                            ->execute([(int)$row['amount'], (int)$row['user_id']]);
                        $pdo->commit();
                        addTransaction($charge['username'], 'charge', (int)$row['amount'], 'شارژ آنلاین درگاه - ' . $orderId);
                        $ok = true;
                        $message = 'پرداخت موفق بود. موجودی کیف پول شارژ شد.';
                        $amount = (int)$row['amount'];
                    }
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            }
        } else {
            // خرید سرویس
            $order = getPublicOrder($orderId);
            if (!$order) {
                throw new Exception('سفارش «' . $orderId . '» یافت نشد.');
            }

            $amount = (int)$order['price'];

            // مبلغ درگاه = قیمت کل منهای سهم کیف پول (اگر وجود داشته باشد)
            $walletUse = 0;
            $prevNote = (string)($order['receipt_note'] ?? '');
            if (preg_match('/WALLET:(\d+)/', $prevNote, $wm)) {
                $walletUse = (int)$wm[1];
            }
            $gatewayExpectedToman = max(0, $amount - $walletUse);
            $expectedRial = $gatewayExpectedToman * $rialFactor;
            if ($result === 100 && abs($paidAmountRial - $expectedRial) > 1000) {
                cb_log("AMOUNT MISMATCH order={$orderId} expected={$expectedRial} paid={$paidAmountRial} price={$amount} wallet={$walletUse}");
                throw new Exception('مبلغ پرداخت‌شده با مبلغ سفارش مطابقت ندارد. با پشتیبانی تماس بگیرید.');
            }

            if ($order['status'] === 'approved' || !empty($order['vpn_username'])) {
                $ok = true;
                $message = 'این سفارش قبلاً پردازش شده است.';
                $extraInfo = (string)($order['subscription_url'] ?? '');
            } else {
                $gb = (int)$order['gb'];
                $months = max(1, (int)($order['months'] ?? 1));
                $bytes = $gb * 1024 * 1024 * 1024;
                $expireSec = $months * 30 * 86400;

                $pg = new PasarGuard($config);
                $vpnName = generateUsername('s');
                try {
                    $created = $pg->createUser(
                        $vpnName,
                        (int)$config['group_id'],
                        $bytes,
                        $expireSec,
                        'خرید آنلاین درگاه ' . $orderId
                    );
                } catch (Exception $e) {
                    cb_log('PasarGuard createUser failed: ' . $e->getMessage());
                    throw new Exception('پرداخت تأیید شد ولی ساخت کانفیگ خطا داد: ' . $e->getMessage() . ' — با پشتیبانی تماس بگیرید. کد سفارش: ' . $orderId);
                }
                $subUrl = (string)($created['subscription_url'] ?? '');

                // $walletUse از قبل از receipt_note استخراج شده است

                $note = 'درگاه | trackId:' . $trackId . ' | Ref:' . $refNumber;
                if ($walletUse > 0) {
                    $note .= ' | WALLET:' . $walletUse;
                }
                updatePublicOrder($orderId, [
                    'status' => 'approved',
                    'vpn_username' => $vpnName,
                    'subscription_url' => $subUrl,
                    'receipt_note' => $note,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

                $userId = (int)($order['user_id'] ?? 0);
                if ($userId > 0) {
                    $user = findUserById($userId);
                    if ($user) {
                        // کسر موجودی کیف پول در صورت پرداخت جزئی
                        if ($walletUse > 0) {
                            $curBal = (int)($user['balance'] ?? 0);
                            $actualDeduct = min($walletUse, $curBal);
                            if ($actualDeduct > 0) {
                                deductBalance($user['username'], $actualDeduct);
                            }
                        }

                        $service = [
                            'id' => 'SV' . time() . random_int(10, 99),
                            'vpn_username' => $vpnName,
                            'subscription_url' => $subUrl,
                            'gb' => $gb,
                            'months' => $months,
                            'title' => "{$gb} گیگ / {$months} ماه",
                            'price' => $amount,
                            'created_at' => date('Y-m-d H:i:s'),
                            'expire_at' => date('Y-m-d H:i:s', time() + $expireSec),
                        ];
                        addServiceToUser($user['username'], $service);

                        $txNote = "خرید آنلاین درگاه {$gb} گیگ / {$months} ماه - {$orderId}";
                        if ($walletUse > 0) {
                            $txNote .= " (کیف پول: {$walletUse} + درگاه: " . ($amount - $walletUse) . ")";
                        }
                        addTransaction($user['username'], 'buy', -$amount, $txNote);
                    }
                }

                $ok = true;
                $message = 'پرداخت موفق بود. سرویس شما ساخته شد.';
                $extraInfo = $subUrl;
            }
        }
    } else {
        // SEP قدیمی
        require_once __DIR__ . '/Sep.php';
        $state  = (string)($_POST['State'] ?? $_GET['State'] ?? '');
        $refNum = (string)($_POST['RefNum'] ?? $_GET['RefNum'] ?? '');
        $resNum = (string)($_POST['ResNum'] ?? $_GET['ResNum'] ?? '');
        $statusSep = (string)($_POST['Status'] ?? $_GET['Status'] ?? '');
        $trace  = (string)($_POST['TraceNo'] ?? $_GET['TraceNo'] ?? '');

        if ($resNum === '') {
            throw new Exception('پارامترهای بازگشت درگاه ناقص است.');
        }

        $st = db()->prepare('SELECT c.*, u.username FROM charges c INNER JOIN users u ON u.id = c.user_id WHERE c.charge_code = ? LIMIT 1');
        $st->execute([$resNum]);
        $charge = $st->fetch();
        if (!$charge) {
            throw new Exception('سفارش یافت نشد.');
        }

        if ($charge['status'] === 'approved') {
            $ok = true;
            $message = 'این پرداخت قبلاً تأیید شده است.';
            $amount = (int)$charge['amount'];
        } else {
            $stateOk = (strtoupper($state) === 'OK' || $statusSep === '0' || $statusSep === '2');
            if (!$stateOk || $refNum === '') {
                throw new Exception('پرداخت ناموفق یا لغو شد.');
            }
            $sep = new Sep($config);
            $verify = $sep->verify($refNum);
            $success = $verify['Success'] ?? $verify['success'] ?? false;
            $resultCode = $verify['ResultCode'] ?? $verify['resultCode'] ?? null;
            if (!$success && (int)$resultCode !== 0) {
                throw new Exception('تأیید تراکنش سپ ناموفق بود.');
            }
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $st2 = $pdo->prepare('SELECT * FROM charges WHERE charge_code = ? AND status = ? FOR UPDATE');
                $st2->execute([$resNum, 'pending']);
                $row = $st2->fetch();
                if (!$row) {
                    $pdo->rollBack();
                    $ok = true;
                    $message = 'این پرداخت قبلاً پردازش شده است.';
                } else {
                    $pdo->prepare('UPDATE charges SET status = ?, receipt_note = ?, updated_at = ? WHERE charge_code = ?')
                        ->execute(['approved', 'سپ | Ref:' . $refNum, date('Y-m-d H:i:s'), $resNum]);
                    $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')
                        ->execute([(int)$row['amount'], (int)$row['user_id']]);
                    $pdo->commit();
                    addTransaction($charge['username'], 'charge', (int)$row['amount'], 'شارژ آنلاین سپ - ' . $resNum);
                    $ok = true;
                    $message = 'پرداخت موفق بود. موجودی شارژ شد.';
                    $amount = (int)$row['amount'];
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        }
    }
} catch (Throwable $ex) {
    $ok = false;
    $message = $ex->getMessage();
    cb_log('ERROR: ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta name="robots" content="noindex, nofollow">
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>نتیجه پرداخت | AsamPing</title>
  <link rel="stylesheet" href="style.css">
  <style>
    body { background:#0a0a0c; color:#eee; font-family:Tahoma,sans-serif; }
    .box { max-width:480px; margin:48px auto; padding:28px; background:#141418; border-radius:16px; border:2px solid #3a3a42; text-align:center; font-size:16px; }
    .ok { color:#7dffa8; } .err { color:#ffb4b4; }
    .sub-link { direction:ltr; text-align:left; word-break:break-all; font-size:12px; background:#0c1624; padding:10px; border-radius:8px; margin:12px 0; border:1px solid #1a2a3a; }
    .qr-wrap { margin:16px auto 8px; text-align:center; }
    .qr-wrap img { background:#fff; padding:10px; border-radius:12px; width:180px; height:180px; }
    .btn { display:inline-block; margin:6px; padding:10px 16px; border-radius:10px; text-decoration:none; font-size:14px; }
    .btn-primary { background:#fff; color:#111; }
    .btn-outline { border:1px solid #444; color:#ddd; }
  </style>
<link rel="stylesheet" href="purple-global.css?v=7">
<link rel="stylesheet" href="purple-ui.css?v=7"><link rel="stylesheet" href="premium.css?v=7"><link rel="stylesheet" href="layout-v7.css?v=20261221"><link rel="stylesheet" href="design45.css?v=45">
</head>
<body class="ap-payment_callback">
  <div class="box">
    <h2 class="<?= $ok ? 'ok' : 'err' ?>"><?= $ok ? '✅ پرداخت موفق' : '❌ پرداخت ناموفق' ?></h2>
    <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
    <?php if ($ok && $amount > 0): ?>
      <p>مبلغ: <strong><?= number_format($amount) ?></strong> تومان</p>
    <?php endif; ?>
    <?php if ($ok && ($extraInfo !== '' || isset($service['id']))): ?>
        <?php
          require_once __DIR__ . '/unlimited_lib.php';
          $appSid = $service['id'] ?? '';
          $appUrl = ulIsUnlimited((string)$appSid) ? '' : $extraInfo;
          require __DIR__ . '/app_card.php';
        ?>
    <?php endif; ?>
    <?php if (!$ok): ?>
      <p style="font-size:12px;color:#888;margin-top:16px;direction:ltr;word-break:break-all">
        trackId: <?= htmlspecialchars((string)($_GET['trackId'] ?? ''), ENT_QUOTES, 'UTF-8') ?><br>
        orderId: <?= htmlspecialchars((string)($_GET['orderId'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
      </p>
    <?php endif; ?>
    <div style="margin-top:18px">
      <a class="btn btn-primary" href="dashboard.php">پنل من</a>
      <a class="btn btn-outline" href="index.php">صفحه اصلی</a>
    </div>
  </div>

<?php require __DIR__ . '/ui-footer.php'; ?>
<script src="qr-local.js?v=6" defer></script><script src="delivery.js?v=6" defer></script><script src="purple-ui.js?v=7" defer></script></body>
</html>
