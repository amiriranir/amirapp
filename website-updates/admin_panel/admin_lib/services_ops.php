<?php
declare(strict_types=1);

/**
 * ASAM PING Admin Panel — Atomic Financial & VPN Configuration Operations
 */

/**
 * Atomic wallet balance adjustment with strict idempotency protection.
 * $txType: 'charge' | 'deduct' | 'promo' | 'refund' | 'admin_adjust'
 */
function apWalletAdjust(
    int $userId,
    int $signedAmount,
    string $txType,
    string $description,
    string $idempotencyKey,
    string $actor
): array {
    if ($userId <= 0) {
        throw new InvalidArgumentException('شناسه کاربر نامعتبر است.');
    }
    if ($signedAmount === 0 || abs($signedAmount) > 500000000) {
        throw new InvalidArgumentException('مبلغ تراکنش نامعتبر است.');
    }
    $allowedTypes = ['charge', 'deduct', 'promo', 'refund', 'admin_adjust'];
    if (!in_array($txType, $allowedTypes, true)) {
        throw new InvalidArgumentException('نوع تراکنش نامعتبر است.');
    }
    $description = mb_substr(trim($description), 0, 220);
    if ($description === '') {
        throw new InvalidArgumentException('ثبت توضیح برای تراکنش الزامی است.');
    }
    $idempotencyKey = trim($idempotencyKey);
    if ($idempotencyKey === '' || strlen($idempotencyKey) > 96) {
        $idempotencyKey = 'adm_' . bin2hex(random_bytes(16));
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Prevent duplicate transaction submission
        if (apTableExists('ap_wallet_tx_idempotency')) {
            $dup = $pdo->prepare('SELECT tx_code, amount FROM ap_wallet_tx_idempotency WHERE idempotency_key = ? LIMIT 1');
            $dup->execute([$idempotencyKey]);
            $prev = $dup->fetch();
            if ($prev) {
                $pdo->rollBack();
                return [
                    'duplicate' => true,
                    'tx_code' => (string)$prev['tx_code'],
                    'message' => 'این تراکنش قبلاً ثبت شده است (جلوگیری از ثبت تکراری).',
                ];
            }
        }

        $st = $pdo->prepare('SELECT id, username, balance FROM users WHERE id = ? FOR UPDATE');
        $st->execute([$userId]);
        $user = $st->fetch();
        if (!$user) {
            throw new RuntimeException('کاربر یافت نشد.');
        }

        $oldBalance = (int)$user['balance'];
        $newBalance = $oldBalance + $signedAmount;
        if ($newBalance < 0) {
            throw new RuntimeException('موجودی کاربر برای این کسر کافی نیست (موجودی فعلی: ' . number_format($oldBalance) . ' تومان).');
        }
        if ($newBalance > 2000000000) {
            throw new RuntimeException('موجودی نهایی از سقف مجاز بیشتر می‌شود.');
        }

        $txCode = 'TX' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3)));
        $pdo->prepare('UPDATE users SET balance = ? WHERE id = ?')->execute([$newBalance, $userId]);
        $fullDesc = $description . ' [ادمین: ' . $actor . ']';
        $pdo->prepare(
            'INSERT INTO transactions (tx_code, user_id, type, amount, description, created_at) VALUES (?, ?, ?, ?, ?, NOW())'
        )->execute([$txCode, $userId, $txType, $signedAmount, $fullDesc]);

        if (apTableExists('ap_wallet_audit44')) {
            $pdo->prepare('INSERT INTO ap_wallet_audit44 (user_id, amount, reason, created_at) VALUES (?, ?, ?, NOW())')
                ->execute([$userId, $signedAmount, mb_substr($fullDesc, 0, 200)]);
        }

        if (apTableExists('ap_wallet_tx_idempotency')) {
            $pdo->prepare(
                'INSERT INTO ap_wallet_tx_idempotency (idempotency_key, tx_code, user_id, amount, tx_type, actor, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())'
            )->execute([$idempotencyKey, $txCode, $userId, $signedAmount, $txType, $actor]);
        }

        $pdo->commit();
        apAudit('wallet_' . $txType, sprintf('%s (%d) %+d Toman | %s', $user['username'], $userId, $signedAmount, $txCode), $actor);

        return [
            'duplicate' => false,
            'tx_code' => $txCode,
            'username' => (string)$user['username'],
            'old_balance' => $oldBalance,
            'new_balance' => $newBalance,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function apConfigHistory(string $serviceCode, string $vpnUsername, string $action, string $detail, string $actor): void
{
    try {
        if (!apTableExists('ap_config_history')) {
            return;
        }
        db()->prepare(
            'INSERT INTO ap_config_history (service_code, vpn_username, action, detail, actor, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())'
        )->execute([
            mb_substr($serviceCode, 0, 100),
            mb_substr($vpnUsername, 0, 120),
            mb_substr($action, 0, 48),
            mb_substr($detail, 0, 490),
            mb_substr($actor, 0, 80),
        ]);
    } catch (Throwable $e) {
    }
}

function apUpsertConfigMeta(string $serviceCode, array $fields): void
{
    if (!apTableExists('ap_vpn_configs_meta')) {
        return;
    }
    $allowed = ['server_id', 'protocol', 'uuid', 'device_limit', 'is_free', 'auto_renew', 'used_bytes', 'data_limit_bytes', 'remote_status', 'last_sync_at', 'admin_notes'];
    $cols = ['service_code'];
    $placeholders = ['?'];
    $vals = [$serviceCode];
    $updates = [];
    foreach ($fields as $k => $v) {
        if (!in_array($k, $allowed, true)) {
            continue;
        }
        $cols[] = $k;
        $placeholders[] = '?';
        $vals[] = $v;
        $updates[] = "`{$k}` = VALUES(`{$k}`)";
    }
    if (!$updates) {
        return;
    }
    $sql = 'INSERT INTO ap_vpn_configs_meta (' . implode(',', $cols) . ') VALUES (' . implode(',', $placeholders) . ')'
        . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
    db()->prepare($sql)->execute($vals);
}

/**
 * Generates a unique safe VPN username matching PasarGuard conventions.
 */
function apSanitizeVpnUsername(string $raw): string
{
    $s = strtolower(trim($raw));
    $s = preg_replace('/[^a-z0-9_]/', '', $s) ?? '';
    if ($s === '' || strlen($s) < 3) {
        return 'ap_' . substr(bin2hex(random_bytes(4)), 0, 8);
    }
    return substr($s, 0, 32);
}

/**
 * Creates a real VPN configuration on the actual server API FIRST, then stores it in MySQL.
 * If server API fails, NOTHING is written to DB (never creates fake configs).
 */
function apCreateRealConfig(array $params, string $actor): array
{
    $userId = (int)($params['user_id'] ?? 0);
    $user = findUserById($userId);
    if (!$user) {
        throw new InvalidArgumentException('کاربر انتخاب‌شده یافت نشد.');
    }

    $serverId = isset($params['server_id']) && (int)$params['server_id'] > 0 ? (int)$params['server_id'] : null;
    $resolved = ApVpnClient::fromServerId($serverId);
    /** @var ApVpnClient $client */
    $client = $resolved['client'];
    $serverRow = $resolved['row'];

    $vpnUsername = apSanitizeVpnUsername((string)($params['vpn_username'] ?? ''));
    $gb = max(0, (int)($params['traffic_gb'] ?? 0));
    $days = max(0, (int)($params['duration_days'] ?? 30));
    $months = $days > 0 ? max(1, (int)round($days / 30)) : 0;
    $deviceLimit = max(0, min(100, (int)($params['device_limit'] ?? 0)));
    $isFree = !empty($params['is_free']);
    $price = $isFree ? 0 : max(0, (int)($params['price'] ?? 0));
    $chargeWallet = !$isFree && !empty($params['charge_wallet']) && $price > 0;
    $protocol = strtolower(trim((string)($params['protocol'] ?? '')));
    $uuid = trim((string)($params['uuid'] ?? ''));
    $notes = mb_substr(trim((string)($params['admin_notes'] ?? '')), 0, 500);
    $title = mb_substr(trim((string)($params['title'] ?? '')), 0, 120);
    if ($title === '') {
        $title = ($gb > 0 ? $gb . ' گیگ' : 'نامحدود') . ' / ' . ($days > 0 ? $days . ' روزه' : 'بدون انقضا');
    }
    if ($isFree) {
        $title .= ' (رایگان)';
    }

    if ($chargeWallet && (int)$user['balance'] < $price) {
        throw new RuntimeException('موجودی کیف پول کاربر برای کسر هزینه کافی نیست.');
    }

    $bytes = $gb > 0 ? $gb * 1024 * 1024 * 1024 : 0;
    $expireTs = $days > 0 ? (time() + ($days * 86400)) : 0;
    $remoteNote = sprintf('ASAMPING | user:%s | by:%s | %s', $user['username'], $actor, $notes);

    // 1) Create REAL config on VPN server API FIRST
    $created = $client->createUser(
        $vpnUsername,
        (int)$serverRow['group_id'],
        $bytes,
        $expireTs,
        mb_substr($remoteNote, 0, 240),
        ['protocol' => $protocol, 'uuid' => $uuid]
    );

    $meta = apExtractRemoteMeta($created);
    $subUrl = $meta['subscription_url'];
    $serviceCode = 'SV' . time() . random_int(100, 999);
    $expireSql = $expireTs > 0 ? date('Y-m-d H:i:s', $expireTs) : null;

    // 2) Persist locally inside DB transaction
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($chargeWallet) {
            $ded = $pdo->prepare('UPDATE users SET balance = balance - ? WHERE id = ? AND balance >= ?');
            $ded->execute([$price, $userId, $price]);
            if ($ded->rowCount() !== 1) {
                throw new RuntimeException('کسر مبلغ از کیف پول انجام نشد.');
            }
            $txCode = 'TX' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3)));
            $pdo->prepare(
                'INSERT INTO transactions (tx_code, user_id, type, amount, description, created_at) VALUES (?, ?, ?, ?, ?, NOW())'
            )->execute([$txCode, $userId, 'purchase', -$price, 'ساخت کانفیگ ' . $vpnUsername . ' توسط ادمین ' . $actor]);
        }

        $pdo->prepare(
            'INSERT INTO services (service_code, user_id, vpn_username, subscription_url, gb, months, title, price, created_at, expire_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)'
        )->execute([
            $serviceCode,
            $userId,
            $vpnUsername,
            $subUrl !== '' ? $subUrl : null,
            $gb,
            $months,
            $title,
            $price,
            $expireSql,
        ]);

        if ($deviceLimit > 0 && apTableExists('ap_unlimited')) {
            $pdo->prepare(
                'INSERT INTO ap_unlimited (service_code, seats) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE seats = VALUES(seats)'
            )->execute([$serviceCode, $deviceLimit]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Attempt rollback on remote server if DB save failed
        try {
            $client->deleteUser($vpnUsername);
        } catch (Throwable $ignored) {
        }
        throw $e;
    }

    apUpsertConfigMeta($serviceCode, [
        'server_id' => (int)$serverRow['id'],
        'protocol' => $meta['protocol'] !== '' ? $meta['protocol'] : $protocol,
        'uuid' => $meta['uuid'] !== '' ? $meta['uuid'] : $uuid,
        'device_limit' => $deviceLimit,
        'is_free' => $isFree ? 1 : 0,
        'auto_renew' => !empty($params['auto_renew']) ? 1 : 0,
        'used_bytes' => $meta['used_bytes'],
        'data_limit_bytes' => $meta['data_limit_bytes'] > 0 ? $meta['data_limit_bytes'] : $bytes,
        'remote_status' => $meta['remote_status'],
        'last_sync_at' => date('Y-m-d H:i:s'),
        'admin_notes' => $notes,
    ]);

    apConfigHistory($serviceCode, $vpnUsername, 'create', sprintf('کاربر: %s | سرور: %s | حجم: %dGB | مدت: %d روز | قیمت: %d تومان', $user['username'], $serverRow['name'], $gb, $days, $price), $actor);
    apAudit('config_create', "{$vpnUsername} -> {$user['username']} ({$serverRow['name']})", $actor);

    // Optional Telegram notify
    $tgSettings = apGetSetting('telegram', ['enabled' => false, 'notify_new_config' => true]);
    if (!empty($tgSettings['notify_new_config']) && function_exists('asampingTelegramNotify')) {
        $msg = "کانفیگ جدید ساخته شد\nکاربر: {$user['username']}\nنام کانفیگ: {$vpnUsername}\nحجم: " . ($gb > 0 ? "{$gb}GB" : 'نامحدود') . "\nمدت: " . ($days > 0 ? "{$days} روز" : 'نامحدود') . "\nادمین: {$actor}";
        @asampingTelegramNotify($msg, apConfig());
    }

    return [
        'service_code' => $serviceCode,
        'vpn_username' => $vpnUsername,
        'subscription_url' => $subUrl,
        'server_name' => (string)$serverRow['name'],
        'expire_at' => $expireSql,
        'uuid' => $meta['uuid'],
        'protocol' => $meta['protocol'],
    ];
}

function apSyncConfigTraffic(string $serviceCode, bool $autoSuspendOnExhausted = false, string $actor = 'system'): array
{
    $st = db()->prepare('SELECT s.*, m.server_id FROM services s LEFT JOIN ap_vpn_configs_meta m ON m.service_code = s.service_code WHERE s.service_code = ? LIMIT 1');
    $st->execute([$serviceCode]);
    $svc = $st->fetch();
    if (!$svc) {
        throw new RuntimeException('کانفیگ یافت نشد.');
    }
    $resolved = ApVpnClient::fromServerId(!empty($svc['server_id']) ? (int)$svc['server_id'] : null);
    /** @var ApVpnClient $client */
    $client = $resolved['client'];
    $remote = $client->getUser((string)$svc['vpn_username']);
    $meta = apExtractRemoteMeta($remote);

    $status = $meta['remote_status'];
    $exhausted = ($meta['data_limit_bytes'] > 0 && $meta['used_bytes'] >= $meta['data_limit_bytes']);
    if ($autoSuspendOnExhausted && $exhausted && $status === 'active') {
        $client->modifyUser((string)$svc['vpn_username'], ['status' => 'disabled']);
        $status = 'disabled';
        apConfigHistory($serviceCode, (string)$svc['vpn_username'], 'auto_suspend', 'تعلیق خودکار پس از اتمام حجم', $actor);
    }

    apUpsertConfigMeta($serviceCode, [
        'server_id' => (int)$resolved['row']['id'],
        'protocol' => $meta['protocol'],
        'uuid' => $meta['uuid'],
        'used_bytes' => $meta['used_bytes'],
        'data_limit_bytes' => $meta['data_limit_bytes'],
        'remote_status' => $status,
        'last_sync_at' => date('Y-m-d H:i:s'),
    ]);

    if ($meta['subscription_url'] !== '' && $meta['subscription_url'] !== (string)($svc['subscription_url'] ?? '')) {
        db()->prepare('UPDATE services SET subscription_url = ? WHERE service_code = ?')
            ->execute([$meta['subscription_url'], $serviceCode]);
    }
    if ($meta['expire_ts'] !== null && $meta['expire_ts'] > 0) {
        db()->prepare('UPDATE services SET expire_at = ? WHERE service_code = ?')
            ->execute([date('Y-m-d H:i:s', $meta['expire_ts']), $serviceCode]);
    }

    if (apTableExists('ap_traffic_snapshots')) {
        db()->prepare(
            'INSERT INTO ap_traffic_snapshots (snapshot_date, service_code, user_id, used_bytes, limit_bytes, created_at)
             VALUES (CURDATE(), ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE used_bytes = VALUES(used_bytes), limit_bytes = VALUES(limit_bytes)'
        )->execute([$serviceCode, (int)$svc['user_id'], $meta['used_bytes'], $meta['data_limit_bytes']]);
    }

    return [
        'service_code' => $serviceCode,
        'vpn_username' => (string)$svc['vpn_username'],
        'used_bytes' => $meta['used_bytes'],
        'data_limit_bytes' => $meta['data_limit_bytes'],
        'remote_status' => $status,
        'exhausted' => $exhausted,
        'expire_at' => $meta['expire_ts'] ? date('Y-m-d H:i:s', $meta['expire_ts']) : ($svc['expire_at'] ?? null),
        'uuid' => $meta['uuid'],
        'protocol' => $meta['protocol'],
        'subscription_url' => $meta['subscription_url'] !== '' ? $meta['subscription_url'] : (string)($svc['subscription_url'] ?? ''),
    ];
}
