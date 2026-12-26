<?php
declare(strict_types=1);

/**
 * ASAM PING Admin API — Core Handlers
 * Dashboard, Global Search, Users, Wallet, VPN Configs, Servers, Protocols, Traffic
 */

function apHandleCoreAction(string $action, string $method, array $b, array $admin): bool
{
    $pdo = db();
    $actor = (string)$admin['username'];

    switch ($action) {
        case 'dashboard': {
            apRequirePerm('dashboard');
            $usersTotal = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            $usersSuspended = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE disabled = 1')->fetchColumn();
            $usersActive = max(0, $usersTotal - $usersSuspended);
            $walletTotal = (int)$pdo->query('SELECT COALESCE(SUM(balance), 0) FROM users')->fetchColumn();

            $activeConfigs = (int)$pdo->query("SELECT COUNT(*) FROM services WHERE expire_at IS NULL OR expire_at > NOW()")->fetchColumn();
            $expiredConfigs = (int)$pdo->query("SELECT COUNT(*) FROM services WHERE expire_at IS NOT NULL AND expire_at <= NOW()")->fetchColumn();
            $expiringSoon = (int)$pdo->query("SELECT COUNT(*) FROM services WHERE expire_at IS NOT NULL AND expire_at > NOW() AND expire_at <= DATE_ADD(NOW(), INTERVAL 7 DAY)")->fetchColumn();

            $totalUsedBytes = 0;
            if (apTableExists('ap_vpn_configs_meta')) {
                $totalUsedBytes = (int)$pdo->query('SELECT COALESCE(SUM(used_bytes), 0) FROM ap_vpn_configs_meta')->fetchColumn();
            }

            // Revenue from approved charges + approved public_orders + positive real topups
            $dailyRev = (int)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE amount > 0 AND type IN ('charge','topup') AND DATE(created_at) = CURDATE()")->fetchColumn();
            $monthlyRev = (int)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE amount > 0 AND type IN ('charge','topup') AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
            if (apTableExists('public_orders')) {
                $dailyRev += (int)$pdo->query("SELECT COALESCE(SUM(price), 0) FROM public_orders WHERE status = 'approved' AND DATE(created_at) = CURDATE()")->fetchColumn();
                $monthlyRev += (int)$pdo->query("SELECT COALESCE(SUM(price), 0) FROM public_orders WHERE status = 'approved' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
            }

            $pendingCharges = (int)$pdo->query("SELECT COUNT(*) FROM charges WHERE status = 'pending'")->fetchColumn();
            $pendingOrders = apTableExists('public_orders') ? (int)$pdo->query("SELECT COUNT(*) FROM public_orders WHERE status = 'pending'")->fetchColumn() : 0;
            $openTickets = apTableExists('ap_tickets') ? (int)$pdo->query("SELECT COUNT(*) FROM ap_tickets WHERE status IN ('open','waiting')")->fetchColumn() : 0;
            $openTickets += apTableExists('support_messages') ? (int)$pdo->query("SELECT COUNT(*) FROM support_messages WHERE status = 'open'")->fetchColumn() : 0;

            // Servers status (real data from ap_vpn_servers + server_nodes)
            $srvOnline = 0;
            $srvOffline = 0;
            $servers = [];
            if (apTableExists('ap_vpn_servers')) {
                $servers = $pdo->query('SELECT id, name, region, last_status, last_latency_ms, last_checked_at, sales_enabled, is_active FROM ap_vpn_servers ORDER BY is_default DESC, priority ASC')->fetchAll();
                foreach ($servers as $s) {
                    if ($s['last_status'] === 'online') {
                        $srvOnline++;
                    } elseif ($s['last_status'] === 'offline') {
                        $srvOffline++;
                    }
                }
            }

            // Recent 14-day revenue & user signup series (REAL SQL aggregates)
            $revRows = $pdo->query(
                "SELECT DATE(created_at) AS d, COALESCE(SUM(amount), 0) AS total
                 FROM transactions
                 WHERE amount > 0 AND type IN ('charge','topup') AND created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
                 GROUP BY DATE(created_at)"
            )->fetchAll();
            $revMap = [];
            foreach ($revRows as $r) {
                $revMap[$r['d']] = (int)$r['total'];
            }
            if (apTableExists('public_orders')) {
                $poRows = $pdo->query(
                    "SELECT DATE(created_at) AS d, COALESCE(SUM(price), 0) AS total
                     FROM public_orders
                     WHERE status = 'approved' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
                     GROUP BY DATE(created_at)"
                )->fetchAll();
                foreach ($poRows as $r) {
                    $revMap[$r['d']] = ($revMap[$r['d']] ?? 0) + (int)$r['total'];
                }
            }
            $signupRows = $pdo->query(
                "SELECT DATE(created_at) AS d, COUNT(*) AS cnt
                 FROM users
                 WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
                 GROUP BY DATE(created_at)"
            )->fetchAll();
            $signupMap = [];
            foreach ($signupRows as $r) {
                $signupMap[$r['d']] = (int)$r['cnt'];
            }

            $chartSeries = [];
            for ($i = 13; $i >= 0; $i--) {
                $d = date('Y-m-d', strtotime("-{$i} days"));
                $chartSeries[] = [
                    'date' => $d,
                    'label' => toJalali($d, false),
                    'revenue' => $revMap[$d] ?? 0,
                    'signups' => $signupMap[$d] ?? 0,
                ];
            }

            $recentPurchases = $pdo->query(
                'SELECT s.service_code, s.vpn_username, s.title, s.price, s.gb, s.created_at, u.username
                 FROM services s LEFT JOIN users u ON u.id = s.user_id
                 ORDER BY s.id DESC LIMIT 8'
            )->fetchAll();
            foreach ($recentPurchases as &$rp) {
                $rp['created_jalali'] = toJalali($rp['created_at'] ?? '');
            }
            unset($rp);

            $recentAudits = [];
            if (apTableExists('ap_admin_audit47')) {
                $recentAudits = $pdo->query('SELECT actor, action, detail, created_at FROM ap_admin_audit47 ORDER BY id DESC LIMIT 12')->fetchAll();
                foreach ($recentAudits as &$ra) {
                    $ra['created_jalali'] = toJalali($ra['created_at'] ?? '');
                }
                unset($ra);
            }

            apJson(true, [
                'kpis' => [
                    'users_total' => $usersTotal,
                    'users_active' => $usersActive,
                    'users_suspended' => $usersSuspended,
                    'active_configs' => $activeConfigs,
                    'expired_configs' => $expiredConfigs,
                    'expiring_soon' => $expiringSoon,
                    'total_used_bytes' => $totalUsedBytes,
                    'daily_revenue' => $dailyRev,
                    'monthly_revenue' => $monthlyRev,
                    'wallet_total' => $walletTotal,
                    'servers_online' => $srvOnline,
                    'servers_offline' => $srvOffline,
                    'servers_total' => count($servers),
                    'pending_charges' => $pendingCharges,
                    'pending_orders' => $pendingOrders,
                    'open_tickets' => $openTickets,
                ],
                'chart' => $chartSeries,
                'servers' => $servers,
                'recent_purchases' => $recentPurchases,
                'recent_audits' => $recentAudits,
            ]);
            return true;
        }

        case 'global_search': {
            apRequirePerm('search');
            $q = trim((string)($b['q'] ?? ''));
            if (mb_strlen($q) < 1) {
                apJson(true, ['users' => [], 'configs' => [], 'orders' => [], 'transactions' => [], 'servers' => []]);
            }
            $like = '%' . $q . '%';
            $isNum = ctype_digit($q);

            $st = $pdo->prepare('SELECT id, username, mobile, balance, disabled, is_rep FROM users WHERE username LIKE ? OR mobile LIKE ?' . ($isNum ? ' OR id = ?' : '') . ' ORDER BY id DESC LIMIT 10');
            $params = [$like, $like];
            if ($isNum) {
                $params[] = (int)$q;
            }
            $st->execute($params);
            $users = $st->fetchAll();

            $sqlCfg = 'SELECT s.service_code, s.vpn_username, s.title, s.subscription_url, s.user_id, u.username, m.uuid
                       FROM services s
                       LEFT JOIN users u ON u.id = s.user_id
                       LEFT JOIN ap_vpn_configs_meta m ON m.service_code = s.service_code
                       WHERE s.vpn_username LIKE ? OR s.service_code LIKE ? OR s.subscription_url LIKE ? OR m.uuid LIKE ?
                       ORDER BY s.id DESC LIMIT 10';
            $st = $pdo->prepare($sqlCfg);
            $st->execute([$like, $like, $like, $like]);
            $configs = $st->fetchAll();

            $orders = [];
            if (apTableExists('public_orders')) {
                $st = $pdo->prepare('SELECT order_code, contact, gb, price, status, vpn_username FROM public_orders WHERE order_code LIKE ? OR contact LIKE ? OR vpn_username LIKE ? ORDER BY id DESC LIMIT 8');
                $st->execute([$like, $like, $like]);
                $orders = $st->fetchAll();
            }

            $st = $pdo->prepare('SELECT t.tx_code, t.type, t.amount, t.description, u.username FROM transactions t LEFT JOIN users u ON u.id = t.user_id WHERE t.tx_code LIKE ? OR t.description LIKE ? ORDER BY t.id DESC LIMIT 8');
            $st->execute([$like, $like]);
            $txs = $st->fetchAll();

            $servers = [];
            if (apTableExists('ap_vpn_servers')) {
                $st = $pdo->prepare('SELECT id, name, region, last_status FROM ap_vpn_servers WHERE name LIKE ? OR region LIKE ? OR slug LIKE ? LIMIT 6');
                $st->execute([$like, $like, $like]);
                $servers = $st->fetchAll();
            }

            apJson(true, [
                'users' => $users,
                'configs' => $configs,
                'orders' => $orders,
                'transactions' => $txs,
                'servers' => $servers,
            ]);
            return true;
        }

        /* ---------- Users ---------- */
        case 'users_list': {
            apRequirePerm('users.view');
            $q = trim((string)($b['q'] ?? ''));
            $filter = (string)($b['filter'] ?? 'all');
            $page = max(1, (int)($b['page'] ?? 1));
            $perPage = max(10, min(100, (int)($b['per_page'] ?? 25)));
            $offset = ($page - 1) * $perPage;

            $where = ['1=1'];
            $args = [];
            if ($q !== '') {
                $like = '%' . $q . '%';
                $conds = ['u.username LIKE ?', 'u.mobile LIKE ?'];
                $args[] = $like;
                $args[] = $like;
                if (ctype_digit($q)) {
                    $conds[] = 'u.id = ?';
                    $args[] = (int)$q;
                }
                $conds[] = 'EXISTS (SELECT 1 FROM services sx LEFT JOIN ap_vpn_configs_meta mx ON mx.service_code = sx.service_code WHERE sx.user_id = u.id AND (sx.vpn_username LIKE ? OR sx.service_code LIKE ? OR sx.subscription_url LIKE ? OR mx.uuid LIKE ?))';
                array_push($args, $like, $like, $like, $like);
                $where[] = '(' . implode(' OR ', $conds) . ')';
            }
            if ($filter === 'active') {
                $where[] = 'u.disabled = 0';
            } elseif ($filter === 'suspended') {
                $where[] = 'u.disabled = 1';
            } elseif ($filter === 'reseller') {
                $where[] = 'u.is_rep = 1';
            }
            $whereSql = implode(' AND ', $where);

            $cnt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE {$whereSql}");
            $cnt->execute($args);
            $total = (int)$cnt->fetchColumn();

            $sql = "SELECT u.id, u.username, u.mobile, u.balance, u.disabled, u.is_rep, u.custom_price_per_gb, u.created_by, u.created_at,
                           (SELECT COUNT(*) FROM services s WHERE s.user_id = u.id AND (s.expire_at IS NULL OR s.expire_at > NOW())) AS active_configs,
                           (SELECT COALESCE(SUM(m.used_bytes), 0) FROM services s JOIN ap_vpn_configs_meta m ON m.service_code = s.service_code WHERE s.user_id = u.id) AS used_bytes
                    FROM users u
                    WHERE {$whereSql}
                    ORDER BY u.id DESC
                    LIMIT {$perPage} OFFSET {$offset}";
            $st = $pdo->prepare($sql);
            $st->execute($args);
            $rows = $st->fetchAll();
            foreach ($rows as &$r) {
                $r['created_jalali'] = toJalali($r['created_at'] ?? '');
            }
            unset($r);

            apJson(true, ['items' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage]);
            return true;
        }

        case 'user_detail': {
            apRequirePerm('users.view');
            $uid = (int)($b['id'] ?? 0);
            $user = findUserById($uid);
            if (!$user) {
                apJson(false, ['message' => 'کاربر یافت نشد.'], 404);
            }
            unset($user['password_hash']);
            $user['created_jalali'] = toJalali($user['created_at'] ?? '');

            $st = $pdo->prepare(
                'SELECT s.*, m.protocol, m.uuid, m.used_bytes, m.data_limit_bytes, m.remote_status, m.last_sync_at, m.server_id, m.device_limit, m.is_free, m.admin_notes
                 FROM services s
                 LEFT JOIN ap_vpn_configs_meta m ON m.service_code = s.service_code
                 WHERE s.user_id = ? ORDER BY s.id DESC'
            );
            $st->execute([$uid]);
            $services = $st->fetchAll();
            foreach ($services as &$s) {
                $s['created_jalali'] = toJalali($s['created_at'] ?? '');
                $s['expire_jalali'] = !empty($s['expire_at']) ? toJalali($s['expire_at']) : 'نامحدود';
            }
            unset($s);

            $tx = $pdo->prepare('SELECT tx_code, type, amount, description, created_at FROM transactions WHERE user_id = ? ORDER BY id DESC LIMIT 100');
            $tx->execute([$uid]);
            $transactions = $tx->fetchAll();
            foreach ($transactions as &$t) {
                $t['created_jalali'] = toJalali($t['created_at'] ?? '');
            }
            unset($t);

            $ch = $pdo->prepare('SELECT charge_code, amount, receipt_note, receipt_image, status, created_at FROM charges WHERE user_id = ? ORDER BY id DESC LIMIT 50');
            $ch->execute([$uid]);
            $charges = $ch->fetchAll();
            foreach ($charges as &$c) {
                $c['created_jalali'] = toJalali($c['created_at'] ?? '');
            }
            unset($c);

            $notes = [];
            if (apTableExists('ap_user_notes')) {
                $nst = $pdo->prepare('SELECT id, note, actor, created_at FROM ap_user_notes WHERE user_id = ? ORDER BY id DESC LIMIT 50');
                $nst->execute([$uid]);
                $notes = $nst->fetchAll();
                foreach ($notes as &$n) {
                    $n['created_jalali'] = toJalali($n['created_at'] ?? '');
                }
                unset($n);
            }

            $devices = [];
            if (apTableExists('ap_purchase_devices')) {
                $dst = $pdo->prepare('SELECT id, device_name, device_os, app_version, last_seen_at, revoked_at FROM ap_purchase_devices WHERE user_id = ? ORDER BY id DESC LIMIT 30');
                $dst->execute([$uid]);
                $devices = $dst->fetchAll();
                foreach ($devices as &$d) {
                    $d['last_seen_jalali'] = !empty($d['last_seen_at']) ? toJalali($d['last_seen_at']) : '—';
                }
                unset($d);
            }

            apJson(true, [
                'user' => $user,
                'services' => $services,
                'transactions' => $transactions,
                'charges' => $charges,
                'notes' => $notes,
                'devices' => $devices,
            ]);
            return true;
        }

        case 'user_create': {
            apRequirePerm('users.edit');
            $username = trim((string)($b['username'] ?? ''));
            $password = (string)($b['password'] ?? '');
            $mobile = trim((string)($b['mobile'] ?? ''));
            $isRep = !empty($b['is_rep']);
            if (!preg_match('/^[a-zA-Z0-9_.\-]{3,32}$/', $username)) {
                throw new InvalidArgumentException('نام کاربری باید ۳ تا ۳۲ کاراکتر انگلیسی/عدد باشد.');
            }
            if (strlen($password) < 6) {
                $password = generatePassword(10);
            }
            if (findUserByUsername($username)) {
                throw new InvalidArgumentException('این نام کاربری قبلاً ثبت شده است.');
            }
            $id = createLocalUser([
                'username' => $username,
                'password_hash' => hashPassword($password),
                'mobile' => $mobile !== '' ? $mobile : null,
                'balance' => 0,
                'disabled' => 0,
                'created_by' => 'admin:' . $actor,
            ]);
            if ($isRep) {
                setUserRep($username, true);
            }
            apAudit('user_create', "ایجاد کاربر {$username} (#{$id})", $actor);
            apJson(true, ['id' => $id, 'username' => $username, 'generated_password' => $password, 'message' => 'کاربر با موفقیت ساخته شد.']);
            return true;
        }

        case 'user_update': {
            apRequirePerm('users.edit');
            $uid = (int)($b['id'] ?? 0);
            $user = findUserById($uid);
            if (!$user) {
                apJson(false, ['message' => 'کاربر یافت نشد.'], 404);
            }
            $fields = [];
            if (array_key_exists('mobile', $b)) {
                $fields['mobile'] = trim((string)$b['mobile']) !== '' ? mb_substr(trim((string)$b['mobile']), 0, 20) : null;
            }
            if (!empty($b['new_password'])) {
                $np = (string)$b['new_password'];
                if (strlen($np) < 6) {
                    throw new InvalidArgumentException('رمز عبور جدید حداقل ۶ کاراکتر باشد.');
                }
                $fields['password_hash'] = hashPassword($np);
            }
            if ($fields) {
                updateUser((string)$user['username'], $fields);
            }
            if (array_key_exists('is_rep', $b)) {
                setUserRep((string)$user['username'], !empty($b['is_rep']));
            }
            if (array_key_exists('custom_price_per_gb', $b)) {
                $cp = trim((string)$b['custom_price_per_gb']);
                setUserCustomPrice((string)$user['username'], $cp === '' || (int)$cp <= 0 ? null : (int)$cp);
            }
            apAudit('user_update', "ویرایش کاربر {$user['username']} (#{$uid})", $actor);
            apJson(true, ['message' => 'اطلاعات کاربر ذخیره شد.']);
            return true;
        }

        case 'user_toggle': {
            apRequirePerm('users.edit');
            $uid = (int)($b['id'] ?? 0);
            $user = findUserById($uid);
            if (!$user) {
                apJson(false, ['message' => 'کاربر یافت نشد.'], 404);
            }
            $newDisabled = empty($user['disabled']);
            setUserDisabled((string)$user['username'], $newDisabled);
            apAudit($newDisabled ? 'user_suspend' : 'user_activate', "{$user['username']} (#{$uid})", $actor);
            apJson(true, ['disabled' => $newDisabled, 'message' => $newDisabled ? 'حساب کاربر تعلیق شد.' : 'حساب کاربر فعال شد.']);
            return true;
        }

        case 'user_delete': {
            apRequirePerm('users.edit');
            $uid = (int)($b['id'] ?? 0);
            $force = !empty($b['force']);
            $user = findUserById($uid);
            if (!$user) {
                apJson(false, ['message' => 'کاربر یافت نشد.'], 404);
            }
            $cntSt = $pdo->prepare('SELECT COUNT(*) FROM services WHERE user_id = ?');
            $cntSt->execute([$uid]);
            $svcCnt = (int)$cntSt->fetchColumn();
            if (($svcCnt > 0 || (int)$user['balance'] > 0) && !$force) {
                apJson(false, ['requires_force' => true, 'message' => "این کاربر {$svcCnt} سرویس و " . number_format((int)$user['balance']) . ' تومان موجودی دارد. برای حذف قطعی تأیید کنید.'], 409);
            }
            $pdo->beginTransaction();
            try {
                if (apTableExists('ap_user_notes')) {
                    $pdo->prepare('DELETE FROM ap_user_notes WHERE user_id = ?')->execute([$uid]);
                }
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
            apAudit('user_delete', "حذف کاربر {$user['username']} (#{$uid})", $actor);
            apJson(true, ['message' => 'کاربر حذف شد.']);
            return true;
        }

        case 'user_note_add': {
            apRequirePerm('users.edit');
            $uid = (int)($b['user_id'] ?? 0);
            $note = mb_substr(trim((string)($b['note'] ?? '')), 0, 2000);
            if ($uid <= 0 || $note === '' || !findUserById($uid)) {
                throw new InvalidArgumentException('شناسه کاربر یا متن یادداشت نامعتبر است.');
            }
            $pdo->prepare('INSERT INTO ap_user_notes (user_id, note, actor, created_at) VALUES (?, ?, ?, NOW())')
                ->execute([$uid, $note, $actor]);
            apAudit('user_note', "یادداشت روی کاربر #{$uid}", $actor);
            apJson(true, ['message' => 'یادداشت ثبت شد.']);
            return true;
        }

        /* ---------- Wallet ---------- */
        case 'wallet_user_search': {
            apRequirePerm('wallet');
            $q = trim((string)($b['q'] ?? ''));
            if ($q === '' || mb_strlen($q) > 80) {
                apJson(true, ['items' => []]);
                return true;
            }
            $like = '%' . $q . '%';
            $sql = 'SELECT id, username, mobile, balance FROM users WHERE username LIKE ? OR mobile LIKE ?';
            $args = [$like, $like];
            if (ctype_digit($q)) {
                $sql .= ' OR id = ?';
                $args[] = (int)$q;
            }
            $sql .= ' ORDER BY CASE WHEN username = ? THEN 0 ELSE 1 END, id DESC LIMIT 10';
            $args[] = $q;
            $st = $pdo->prepare($sql);
            $st->execute($args);
            apJson(true, ['items' => $st->fetchAll()]);
            return true;
        }

        case 'wallet_adjust': {
            apRequirePerm('wallet');
            $mode = (string)($b['mode'] ?? 'charge');
            $typeMap = ['charge' => 'charge', 'deduct' => 'deduct', 'promo' => 'promo', 'refund' => 'refund'];
            if ($method !== 'POST') {
                apJson(false, ['error' => 'method_not_allowed', 'message' => 'متد نامعتبر است.'], 405);
                return true;
            }
            if (!isset($typeMap[$mode])) {
                throw new InvalidArgumentException('نوع عملیات کیف پول نامعتبر است.');
            }
            $uid = filter_var($b['user_id'] ?? null, FILTER_VALIDATE_INT);
            $amount = filter_var($b['amount'] ?? null, FILTER_VALIDATE_INT);
            if ($uid === false || $uid === null || $uid <= 0) {
                throw new InvalidArgumentException('شناسه کاربر نامعتبر است.');
            }
            if ($amount === false || $amount === null || $amount < 1 || $amount > 500000000) {
                throw new InvalidArgumentException('مبلغ باید عدد صحیحی بین ۱ تا ۵۰۰٬۰۰۰٬۰۰۰ تومان باشد.');
            }
            $desc = (string)($b['description'] ?? '');
            $idem = (string)($b['idempotency_key'] ?? '');
            $signed = $mode === 'deduct' ? -$amount : $amount;
            $res = apWalletAdjust($uid, $signed, $typeMap[$mode], $desc, $idem, $actor);
            apJson(true, array_merge($res, ['message' => !empty($res['duplicate']) ? $res['message'] : 'تراکنش کیف پول با موفقیت ثبت شد.']));
            return true;
        }

        case 'transactions_list': {
            apRequirePerm('wallet');
            $q = trim((string)($b['q'] ?? ''));
            $type = trim((string)($b['type'] ?? 'all'));
            $page = max(1, (int)($b['page'] ?? 1));
            $perPage = 30;
            $offset = ($page - 1) * $perPage;
            $where = ['1=1'];
            $args = [];
            if ($q !== '') {
                $like = '%' . $q . '%';
                $where[] = '(t.tx_code LIKE ? OR t.description LIKE ? OR u.username LIKE ?)';
                array_push($args, $like, $like, $like);
            }
            if ($type !== '' && $type !== 'all') {
                $where[] = 't.type = ?';
                $args[] = $type;
            }
            $ws = implode(' AND ', $where);
            $st = $pdo->prepare("SELECT COUNT(*) FROM transactions t LEFT JOIN users u ON u.id = t.user_id WHERE {$ws}");
            $st->execute($args);
            $total = (int)$st->fetchColumn();
            $st = $pdo->prepare(
                "SELECT t.id, t.tx_code, t.type, t.amount, t.description, t.created_at, t.user_id, u.username
                 FROM transactions t LEFT JOIN users u ON u.id = t.user_id
                 WHERE {$ws} ORDER BY t.id DESC LIMIT {$perPage} OFFSET {$offset}"
            );
            $st->execute($args);
            $rows = $st->fetchAll();
            foreach ($rows as &$r) {
                $r['created_jalali'] = toJalali($r['created_at'] ?? '');
            }
            unset($r);
            apJson(true, ['items' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage]);
            return true;
        }

        /* ---------- VPN Configs ---------- */
        case 'configs_list': {
            apRequirePerm('configs.view');
            $q = trim((string)($b['q'] ?? ''));
            $filter = (string)($b['filter'] ?? 'all');
            $page = max(1, (int)($b['page'] ?? 1));
            $perPage = 25;
            $offset = ($page - 1) * $perPage;
            $where = ['1=1'];
            $args = [];
            if ($q !== '') {
                $like = '%' . $q . '%';
                $where[] = '(s.vpn_username LIKE ? OR s.service_code LIKE ? OR s.subscription_url LIKE ? OR u.username LIKE ? OR m.uuid LIKE ?)';
                array_push($args, $like, $like, $like, $like, $like);
            }
            if ($filter === 'active') {
                $where[] = '(s.expire_at IS NULL OR s.expire_at > NOW())';
            } elseif ($filter === 'expired') {
                $where[] = '(s.expire_at IS NOT NULL AND s.expire_at <= NOW())';
            } elseif ($filter === 'expiring') {
                $where[] = '(s.expire_at IS NOT NULL AND s.expire_at > NOW() AND s.expire_at <= DATE_ADD(NOW(), INTERVAL 7 DAY))';
            } elseif ($filter === 'free') {
                $where[] = 'COALESCE(m.is_free, 0) = 1';
            }
            $ws = implode(' AND ', $where);
            $cnt = $pdo->prepare("SELECT COUNT(*) FROM services s LEFT JOIN users u ON u.id = s.user_id LEFT JOIN ap_vpn_configs_meta m ON m.service_code = s.service_code WHERE {$ws}");
            $cnt->execute($args);
            $total = (int)$cnt->fetchColumn();
            $st = $pdo->prepare(
                "SELECT s.service_code, s.user_id, s.vpn_username, s.subscription_url, s.gb, s.months, s.title, s.price, s.created_at, s.expire_at,
                        u.username,
                        m.server_id, m.protocol, m.uuid, m.device_limit, m.is_free, m.used_bytes, m.data_limit_bytes, m.remote_status, m.last_sync_at,
                        sv.name AS server_name
                 FROM services s
                 LEFT JOIN users u ON u.id = s.user_id
                 LEFT JOIN ap_vpn_configs_meta m ON m.service_code = s.service_code
                 LEFT JOIN ap_vpn_servers sv ON sv.id = m.server_id
                 WHERE {$ws}
                 ORDER BY s.id DESC LIMIT {$perPage} OFFSET {$offset}"
            );
            $st->execute($args);
            $rows = $st->fetchAll();
            foreach ($rows as &$r) {
                $r['created_jalali'] = toJalali($r['created_at'] ?? '');
                $r['expire_jalali'] = !empty($r['expire_at']) ? toJalali($r['expire_at']) : 'نامحدود';
                $r['last_sync_jalali'] = !empty($r['last_sync_at']) ? toJalali($r['last_sync_at']) : 'همگام‌سازی نشده';
                $r['days_left'] = daysUntil($r['expire_at'] ?? null);
            }
            unset($r);
            apJson(true, ['items' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage]);
            return true;
        }

        case 'config_create': {
            apRequirePerm('configs');
            $res = apCreateRealConfig($b, $actor);
            apJson(true, array_merge($res, ['message' => 'کانفیگ واقعی روی سرور ساخته و ثبت شد.']));
            return true;
        }

        case 'config_sync': {
            apRequirePerm('configs');
            $code = trim((string)($b['service_code'] ?? ''));
            $autoSuspend = !empty($b['auto_suspend']);
            $res = apSyncConfigTraffic($code, $autoSuspend, $actor);
            apJson(true, array_merge($res, ['message' => 'اطلاعات زنده از سرور دریافت و به‌روز شد.']));
            return true;
        }

        case 'config_action': {
            apRequirePerm('configs');
            $code = trim((string)($b['service_code'] ?? ''));
            $op = trim((string)($b['op'] ?? ''));
            $st = $pdo->prepare('SELECT s.*, m.server_id FROM services s LEFT JOIN ap_vpn_configs_meta m ON m.service_code = s.service_code WHERE s.service_code = ? LIMIT 1');
            $st->execute([$code]);
            $svc = $st->fetch();
            if (!$svc) {
                apJson(false, ['message' => 'کانفیگ یافت نشد.'], 404);
            }
            $vpnUser = (string)$svc['vpn_username'];

            if ($op === 'transfer') {
                $targetUid = (int)($b['target_user_id'] ?? 0);
                $targetUser = findUserById($targetUid);
                if (!$targetUser) {
                    throw new InvalidArgumentException('کاربر مقصد یافت نشد.');
                }
                $pdo->prepare('UPDATE services SET user_id = ? WHERE service_code = ?')->execute([$targetUid, $code]);
                apConfigHistory($code, $vpnUser, 'transfer', "انتقال به {$targetUser['username']} (#{$targetUid})", $actor);
                apAudit('config_transfer', "{$vpnUser} -> {$targetUser['username']}", $actor);
                apJson(true, ['message' => "کانفیگ به {$targetUser['username']} منتقل شد."]);
            }

            if ($op === 'device_limit') {
                $seats = max(0, min(100, (int)($b['device_limit'] ?? 0)));
                if (apTableExists('ap_unlimited')) {
                    if ($seats > 0) {
                        $pdo->prepare('INSERT INTO ap_unlimited (service_code, seats) VALUES (?, ?) ON DUPLICATE KEY UPDATE seats = VALUES(seats)')->execute([$code, $seats]);
                    } else {
                        $pdo->prepare('DELETE FROM ap_unlimited WHERE service_code = ?')->execute([$code]);
                    }
                }
                apUpsertConfigMeta($code, ['device_limit' => $seats]);
                apConfigHistory($code, $vpnUser, 'device_limit', "محدودیت دستگاه: {$seats}", $actor);
                apJson(true, ['message' => 'محدودیت دستگاه ذخیره شد.']);
            }

            $resolved = ApVpnClient::fromServerId(!empty($svc['server_id']) ? (int)$svc['server_id'] : null);
            /** @var ApVpnClient $client */
            $client = $resolved['client'];

            if ($op === 'toggle') {
                $remote = $client->getUser($vpnUser);
                $cur = (string)($remote['status'] ?? 'active');
                $next = ($cur === 'active') ? 'disabled' : 'active';
                $client->modifyUser($vpnUser, ['status' => $next]);
                apUpsertConfigMeta($code, ['remote_status' => $next, 'last_sync_at' => date('Y-m-d H:i:s')]);
                apConfigHistory($code, $vpnUser, 'toggle', "تغییر وضعیت به {$next}", $actor);
                apAudit('config_toggle', "{$vpnUser} => {$next}", $actor);
                apJson(true, ['remote_status' => $next, 'message' => $next === 'active' ? 'کانفیگ فعال شد.' : 'کانفیگ غیرفعال شد.']);
            }
            if ($op === 'reset_traffic') {
                $client->resetUserData($vpnUser);
                apUpsertConfigMeta($code, ['used_bytes' => 0, 'last_sync_at' => date('Y-m-d H:i:s')]);
                apConfigHistory($code, $vpnUser, 'reset_traffic', 'ریست حجم مصرف‌شده روی سرور', $actor);
                apAudit('config_reset', $vpnUser, $actor);
                apJson(true, ['message' => 'حجم مصرف‌شده روی سرور ریست شد.']);
            }
            if ($op === 'extend') {
                $addDays = max(0, (int)($b['add_days'] ?? 0));
                $addGb = max(0, (int)($b['add_gb'] ?? 0));
                $setDate = trim((string)($b['expire_date'] ?? ''));
                $remote = $client->getUser($vpnUser);
                $fields = [];
                $newExpTs = null;
                if ($setDate !== '') {
                    $ts = strtotime($setDate . ' 23:59:59');
                    if (!$ts) {
                        throw new InvalidArgumentException('تاریخ انقضا نامعتبر است.');
                    }
                    $newExpTs = $ts;
                    $fields['expire'] = $ts;
                } elseif ($addDays > 0) {
                    $base = max(time(), (int)($remote['expire'] ?? 0));
                    $newExpTs = $base + ($addDays * 86400);
                    $fields['expire'] = $newExpTs;
                }
                if ($addGb > 0) {
                    $curLim = max(0, (int)($remote['data_limit'] ?? 0));
                    $fields['data_limit'] = $curLim + ($addGb * 1024 * 1024 * 1024);
                }
                if (!$fields) {
                    throw new InvalidArgumentException('مقدار تمدید یا افزایش حجم را وارد کنید.');
                }
                $fields['status'] = 'active';
                $client->modifyUser($vpnUser, $fields);
                if ($newExpTs !== null) {
                    $pdo->prepare('UPDATE services SET expire_at = ? WHERE service_code = ?')->execute([date('Y-m-d H:i:s', $newExpTs), $code]);
                }
                if ($addGb > 0) {
                    $pdo->prepare('UPDATE services SET gb = gb + ? WHERE service_code = ?')->execute([$addGb, $code]);
                }
                apUpsertConfigMeta($code, [
                    'data_limit_bytes' => $fields['data_limit'] ?? max(0, (int)($remote['data_limit'] ?? 0)),
                    'remote_status' => 'active',
                    'last_sync_at' => date('Y-m-d H:i:s'),
                ]);
                apConfigHistory($code, $vpnUser, 'extend', "افزودن {$addDays} روز / {$addGb} گیگ", $actor);
                apAudit('config_extend', "{$vpnUser} +{$addDays}d +{$addGb}GB", $actor);
                apJson(true, ['message' => 'کانفیگ روی سرور تمدید/به‌روز شد.']);
            }
            if ($op === 'delete') {
                $remoteErr = '';
                try {
                    $client->deleteUser($vpnUser);
                } catch (Throwable $e) {
                    $remoteErr = $e->getMessage();
                }
                $pdo->prepare('DELETE FROM services WHERE service_code = ?')->execute([$code]);
                if (apTableExists('ap_unlimited')) {
                    $pdo->prepare('DELETE FROM ap_unlimited WHERE service_code = ?')->execute([$code]);
                }
                apConfigHistory($code, $vpnUser, 'delete', $remoteErr !== '' ? ('حذف محلی (خطای سرور: ' . $remoteErr . ')') : 'حذف از سرور و دیتابیس', $actor);
                apAudit('config_delete', $vpnUser, $actor);
                apJson(true, ['message' => $remoteErr !== '' ? 'از دیتابیس حذف شد؛ هشدار سرور: ' . $remoteErr : 'کانفیگ از سرور و دیتابیس حذف شد.']);
            }
            throw new InvalidArgumentException('عملیات نامعتبر است.');
        }

        case 'config_history': {
            apRequirePerm('configs.view');
            $code = trim((string)($b['service_code'] ?? ''));
            $st = $pdo->prepare('SELECT action, detail, actor, created_at FROM ap_config_history WHERE service_code = ? ORDER BY id DESC LIMIT 50');
            $st->execute([$code]);
            $rows = $st->fetchAll();
            foreach ($rows as &$r) {
                $r['created_jalali'] = toJalali($r['created_at'] ?? '');
            }
            unset($r);
            apJson(true, ['items' => $rows]);
            return true;
        }

        /* ---------- Servers ---------- */
        case 'servers_list': {
            apRequirePerm('servers.view');
            apSeedPrimaryServerFromConfig();
            $rows = $pdo->query(
                'SELECT id, name, slug, region, server_type, base_url, group_id, capacity, priority, sales_enabled, is_default, is_active,
                        protocols_json, last_status, last_latency_ms, last_checked_at, last_error, system_info_json,
                        (api_key_enc IS NOT NULL AND api_key_enc <> "") AS has_api_key
                 FROM ap_vpn_servers ORDER BY is_default DESC, priority ASC, id ASC'
            )->fetchAll();
            foreach ($rows as &$r) {
                $r['last_checked_jalali'] = !empty($r['last_checked_at']) ? toJalali($r['last_checked_at']) : 'بررسی نشده';
                $r['protocols'] = !empty($r['protocols_json']) ? (json_decode((string)$r['protocols_json'], true) ?: []) : [];
                $r['system_info'] = !empty($r['system_info_json']) ? (json_decode((string)$r['system_info_json'], true) ?: null) : null;
                unset($r['protocols_json'], $r['system_info_json']);
            }
            unset($r);
            $logs = apTableExists('ap_server_api_logs')
                ? $pdo->query('SELECT l.*, s.name AS server_name FROM ap_server_api_logs l LEFT JOIN ap_vpn_servers s ON s.id = l.server_id ORDER BY l.id DESC LIMIT 40')->fetchAll()
                : [];
            foreach ($logs as &$l) {
                $l['created_jalali'] = toJalali($l['created_at'] ?? '');
            }
            unset($l);
            apJson(true, ['items' => $rows, 'logs' => $logs]);
            return true;
        }

        case 'server_save': {
            apRequirePerm('servers');
            $id = (int)($b['id'] ?? 0);
            $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 120);
            $region = mb_substr(trim((string)($b['region'] ?? '')), 0, 80);
            $slug = strtolower(preg_replace('/[^a-z0-9_-]/', '', (string)($b['slug'] ?? '')) ?? '');
            if ($slug === '') {
                $slug = 'srv_' . substr(bin2hex(random_bytes(3)), 0, 6);
            }
            $baseUrl = apValidateHttpsUrl((string)($b['base_url'] ?? ''));
            $apiKeyPlain = trim((string)($b['api_key'] ?? ''));
            $groupId = max(1, (int)($b['group_id'] ?? 1));
            $capacity = max(0, (int)($b['capacity'] ?? 0));
            $priority = max(0, min(999, (int)($b['priority'] ?? 10)));
            $salesEnabled = !empty($b['sales_enabled']) ? 1 : 0;
            $isActive = !empty($b['is_active']) ? 1 : 0;
            $isDefault = !empty($b['is_default']) ? 1 : 0;
            if ($name === '') {
                throw new InvalidArgumentException('نام سرور الزامی است.');
            }
            if ($isDefault) {
                $pdo->exec('UPDATE ap_vpn_servers SET is_default = 0');
            }
            if ($id > 0) {
                if ($apiKeyPlain !== '') {
                    $pdo->prepare(
                        'UPDATE ap_vpn_servers SET name=?, region=?, base_url=?, api_key_enc=?, group_id=?, capacity=?, priority=?, sales_enabled=?, is_default=?, is_active=?, updated_at=NOW() WHERE id=?'
                    )->execute([$name, $region, $baseUrl, apEncrypt($apiKeyPlain), $groupId, $capacity, $priority, $salesEnabled, $isDefault, $isActive, $id]);
                } else {
                    $pdo->prepare(
                        'UPDATE ap_vpn_servers SET name=?, region=?, base_url=?, group_id=?, capacity=?, priority=?, sales_enabled=?, is_default=?, is_active=?, updated_at=NOW() WHERE id=?'
                    )->execute([$name, $region, $baseUrl, $groupId, $capacity, $priority, $salesEnabled, $isDefault, $isActive, $id]);
                }
                apAudit('server_update', "{$name} (#{$id})", $actor);
                apJson(true, ['id' => $id, 'message' => 'تنظیمات سرور ذخیره شد.']);
            } else {
                $enc = $apiKeyPlain !== '' ? apEncrypt($apiKeyPlain) : '';
                $pdo->prepare(
                    'INSERT INTO ap_vpn_servers (name, slug, region, server_type, base_url, api_key_enc, group_id, capacity, priority, sales_enabled, is_default, is_active, last_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$name, $slug, $region, 'pasarguard', $baseUrl, $enc, $groupId, $capacity, $priority, $salesEnabled, $isDefault, $isActive, 'unknown']);
                $newId = (int)$pdo->lastInsertId();
                apAudit('server_create', "{$name} (#{$newId})", $actor);
                apJson(true, ['id' => $newId, 'message' => 'سرور جدید اضافه شد.']);
            }
            return true;
        }

        case 'server_test': {
            apRequirePerm('servers');
            $id = (int)($b['id'] ?? 0);
            $resolved = ApVpnClient::fromServerId($id);
            $res = $resolved['client']->healthCheck();
            apAudit('server_test', "سرور #{$id}: {$res['status']} ({$res['latency_ms']}ms)", $actor);
            apJson(true, $res);
            return true;
        }

        case 'server_delete': {
            apRequirePerm('servers');
            $id = (int)($b['id'] ?? 0);
            $pdo->prepare('DELETE FROM ap_vpn_servers WHERE id = ?')->execute([$id]);
            apAudit('server_delete', "حذف سرور #{$id}", $actor);
            apJson(true, ['message' => 'سرور حذف شد.']);
            return true;
        }

        /* ---------- Protocols ---------- */
        case 'protocols_status': {
            apRequirePerm('protocols');
            $servers = $pdo->query('SELECT id, name, last_status, protocols_json FROM ap_vpn_servers WHERE is_active = 1')->fetchAll();
            $detected = [];
            foreach ($servers as $s) {
                $ps = !empty($s['protocols_json']) ? (json_decode((string)$s['protocols_json'], true) ?: []) : [];
                foreach ($ps as $p) {
                    $detected[$p][] = (string)$s['name'];
                }
            }
            $catalog = [
                ['key' => 'vless', 'label' => 'VLESS', 'note' => 'پشتیبانی‌شده در هسته Xray/PasarGuard'],
                ['key' => 'vmess', 'label' => 'VMess', 'note' => 'پشتیبانی‌شده در هسته Xray/PasarGuard'],
                ['key' => 'trojan', 'label' => 'Trojan', 'note' => 'پشتیبانی‌شده در هسته Xray/PasarGuard'],
                ['key' => 'shadowsocks', 'label' => 'Shadowsocks', 'note' => 'پشتیبانی‌شده در هسته Xray/PasarGuard'],
                ['key' => 'wireguard', 'label' => 'WireGuard', 'note' => 'نیازمند سرور/API مستقل WireGuard'],
                ['key' => 'openvpn', 'label' => 'OpenVPN', 'note' => 'نیازمند سرور/API مستقل OpenVPN'],
                ['key' => 'ikev2', 'label' => 'IKEv2 / IPsec', 'note' => 'نیازمند سرور/API مستقل StrongSwan/IKEv2'],
            ];
            foreach ($catalog as &$c) {
                $c['servers'] = $detected[$c['key']] ?? [];
                $c['available'] = count($c['servers']) > 0;
            }
            unset($c);
            apJson(true, ['items' => $catalog, 'checked_servers' => count($servers)]);
            return true;
        }

        /* ---------- Traffic ---------- */
        case 'traffic_overview': {
            apRequirePerm('traffic.view');
            $top = $pdo->query(
                'SELECT s.service_code, s.vpn_username, s.gb, s.expire_at, u.username,
                        COALESCE(m.used_bytes, 0) AS used_bytes,
                        COALESCE(m.data_limit_bytes, s.gb * 1073741824) AS limit_bytes,
                        COALESCE(m.remote_status, "unknown") AS remote_status,
                        m.last_sync_at
                 FROM services s
                 LEFT JOIN users u ON u.id = s.user_id
                 LEFT JOIN ap_vpn_configs_meta m ON m.service_code = s.service_code
                 ORDER BY used_bytes DESC LIMIT 50'
            )->fetchAll();
            $alerts = [];
            foreach ($top as &$r) {
                $r['expire_jalali'] = !empty($r['expire_at']) ? toJalali($r['expire_at']) : 'نامحدود';
                $pct = ((int)$r['limit_bytes'] > 0) ? round(((int)$r['used_bytes'] / (int)$r['limit_bytes']) * 100, 1) : 0;
                $r['usage_pct'] = $pct;
                if ($pct >= 90) {
                    $alerts[] = ['type' => 'quota', 'service_code' => $r['service_code'], 'vpn_username' => $r['vpn_username'], 'pct' => $pct];
                }
            }
            unset($r);
            $daily = [];
            if (apTableExists('ap_traffic_snapshots')) {
                $daily = $pdo->query(
                    'SELECT snapshot_date, SUM(used_bytes) AS total_used
                     FROM ap_traffic_snapshots
                     WHERE snapshot_date >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
                     GROUP BY snapshot_date ORDER BY snapshot_date ASC'
                )->fetchAll();
            }
            apJson(true, ['top' => $top, 'alerts' => $alerts, 'daily' => $daily]);
            return true;
        }
    }

    return false;
}
