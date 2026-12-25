<?php
declare(strict_types=1);

/**
 * ASAM PING Admin API — Business & Security Handlers
 * Plans, Promo Codes, Orders/Charges/Refunds, Resellers, Tickets, Telegram, Admins/2FA/Sessions, Backups, Exports
 */

function apHandleBusinessAction(string $action, string $method, array $b, array $admin): bool
{
    $pdo = db();
    $actor = (string)$admin['username'];

    switch ($action) {
        /* ---------- Plans & Pricing ---------- */
        case 'plans_overview': {
            apRequirePerm('plans');
            $cfg = getConfig(true);
            $plans = apTableExists('ap_plans') ? $pdo->query('SELECT * FROM ap_plans ORDER BY sort_order ASC, id DESC')->fetchAll() : [];
            $promos = apTableExists('ap_promo_codes') ? $pdo->query('SELECT * FROM ap_promo_codes ORDER BY id DESC')->fetchAll() : [];
            foreach ($promos as &$p) {
                $p['expires_jalali'] = !empty($p['expires_at']) ? toJalali($p['expires_at']) : 'بدون انقضا';
            }
            unset($p);
            $ulPlans = apTableExists('ap_unlimited_plans') ? $pdo->query('SELECT * FROM ap_unlimited_plans ORDER BY seats ASC, months ASC')->fetchAll() : [];
            apJson(true, [
                'pricing' => [
                    'price_per_gb_public' => (int)($cfg['price_per_gb_public'] ?? 0),
                    'price_per_gb_rep' => (int)($cfg['price_per_gb_rep'] ?? 0),
                    'month_extra_fee' => (int)($cfg['month_extra_fee'] ?? 0),
                    'min_gb_public' => (int)($cfg['min_gb_public'] ?? 25),
                    'min_gb_rep' => (int)($cfg['min_gb_rep'] ?? 1),
                    'min_charge' => (int)($cfg['min_charge'] ?? 0),
                ],
                'plans' => $plans,
                'promos' => $promos,
                'unlimited_plans' => $ulPlans,
            ]);
            return true;
        }

        case 'pricing_save': {
            apRequirePerm('plans');
            $allowed = ['price_per_gb_public', 'price_per_gb_rep', 'month_extra_fee', 'min_gb_public', 'min_gb_rep', 'min_charge'];
            $update = [];
            foreach ($allowed as $k) {
                if (isset($b[$k]) && is_numeric($b[$k]) && (int)$b[$k] >= 0) {
                    $update[$k] = (int)$b[$k];
                }
            }
            if (!$update) {
                throw new InvalidArgumentException('مقدار معتبری ارسال نشده است.');
            }
            saveSettings($update);
            apAudit('pricing_update', json_encode($update), $actor);
            apJson(true, ['message' => 'تعرفه‌های سراسری ذخیره شد.']);
            return true;
        }

        case 'plan_save': {
            apRequirePerm('plans');
            $id = (int)($b['id'] ?? 0);
            $title = mb_substr(trim((string)($b['title'] ?? '')), 0, 150);
            $planType = (string)($b['plan_type'] ?? 'monthly');
            if (!in_array($planType, ['daily', 'weekly', 'monthly', 'multi_month', 'traffic', 'unlimited', 'custom'], true)) {
                $planType = 'custom';
            }
            $days = max(0, (int)($b['duration_days'] ?? 30));
            $gb = max(0, (int)($b['traffic_gb'] ?? 0));
            $dev = max(0, min(100, (int)($b['device_limit'] ?? 0)));
            $price = max(0, (int)($b['price'] ?? 0));
            $promoPrice = isset($b['promo_price']) && $b['promo_price'] !== '' && (int)$b['promo_price'] >= 0 ? (int)$b['promo_price'] : null;
            $isUnlimited = !empty($b['is_unlimited']) ? 1 : 0;
            $autoRenew = !empty($b['auto_renew']) ? 1 : 0;
            $enabled = !empty($b['enabled']) ? 1 : 0;
            $desc = mb_substr(trim((string)($b['description'] ?? '')), 0, 480);
            if ($title === '') {
                throw new InvalidArgumentException('عنوان پلن الزامی است.');
            }
            if ($id > 0) {
                $pdo->prepare(
                    'UPDATE ap_plans SET title=?, plan_type=?, duration_days=?, traffic_gb=?, device_limit=?, price=?, promo_price=?, is_unlimited=?, auto_renew=?, enabled=?, description=? WHERE id=?'
                )->execute([$title, $planType, $days, $gb, $dev, $price, $promoPrice, $isUnlimited, $autoRenew, $enabled, $desc, $id]);
            } else {
                $pdo->prepare(
                    'INSERT INTO ap_plans (title, plan_type, duration_days, traffic_gb, device_limit, price, promo_price, is_unlimited, auto_renew, enabled, description) VALUES (?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([$title, $planType, $days, $gb, $dev, $price, $promoPrice, $isUnlimited, $autoRenew, $enabled, $desc]);
            }
            apAudit('plan_save', $title, $actor);
            apJson(true, ['message' => 'پلن ذخیره شد.']);
            return true;
        }

        case 'plan_delete': {
            apRequirePerm('plans');
            $pdo->prepare('DELETE FROM ap_plans WHERE id = ?')->execute([(int)($b['id'] ?? 0)]);
            apAudit('plan_delete', '#' . (int)($b['id'] ?? 0), $actor);
            apJson(true, ['message' => 'پلن حذف شد.']);
            return true;
        }

        case 'promo_save': {
            apRequirePerm('plans');
            $code = strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', (string)($b['code'] ?? '')) ?? '');
            if (strlen($code) < 3) {
                throw new InvalidArgumentException('کد تخفیف حداقل ۳ کاراکتر انگلیسی/عدد باشد.');
            }
            $type = ($b['discount_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
            $val = max(1, (int)($b['discount_value'] ?? 0));
            if ($type === 'percent' && $val > 100) {
                throw new InvalidArgumentException('درصد تخفیف بین ۱ تا ۱۰۰ است.');
            }
            $minAmt = max(0, (int)($b['min_amount'] ?? 0));
            $maxUses = max(0, (int)($b['max_uses'] ?? 0));
            $expRaw = trim((string)($b['expires_at'] ?? ''));
            $exp = $expRaw !== '' && strtotime($expRaw) ? date('Y-m-d 23:59:59', strtotime($expRaw)) : null;
            $note = mb_substr(trim((string)($b['note'] ?? '')), 0, 190);
            $pdo->prepare(
                'INSERT INTO ap_promo_codes (code, discount_type, discount_value, min_amount, max_uses, expires_at, note, enabled)
                 VALUES (?,?,?,?,?,?,?,1)
                 ON DUPLICATE KEY UPDATE discount_type=VALUES(discount_type), discount_value=VALUES(discount_value), min_amount=VALUES(min_amount), max_uses=VALUES(max_uses), expires_at=VALUES(expires_at), note=VALUES(note), enabled=1'
            )->execute([$code, $type, $val, $minAmt, $maxUses, $exp, $note]);
            apAudit('promo_save', $code, $actor);
            apJson(true, ['message' => 'کد تخفیف ذخیره شد.']);
            return true;
        }

        case 'promo_delete': {
            apRequirePerm('plans');
            $pdo->prepare('DELETE FROM ap_promo_codes WHERE id = ?')->execute([(int)($b['id'] ?? 0)]);
            apJson(true, ['message' => 'کد تخفیف حذف شد.']);
            return true;
        }

        /* ---------- Orders, Charges & Gateways ---------- */
        case 'orders_overview': {
            apRequirePerm('orders.view');
            $status = (string)($b['status'] ?? 'all');
            $charges = getAllCharges();
            if ($status !== 'all') {
                $charges = array_values(array_filter($charges, static fn($c) => ($c['status'] ?? '') === $status));
            }
            foreach ($charges as &$c) {
                $c['created_jalali'] = toJalali($c['created_at'] ?? '');
            }
            unset($c);
            $orders = apTableExists('public_orders') ? getAllPublicOrders() : [];
            if ($status !== 'all') {
                $orders = array_values(array_filter($orders, static fn($o) => ($o['status'] ?? '') === $status));
            }
            foreach ($orders as &$o) {
                $o['created_jalali'] = toJalali($o['created_at'] ?? '');
            }
            unset($o);
            $cfg = apConfig();
            // Expose ONLY enabled boolean flags — NEVER expose secrets/merchant keys!
            $gateways = [
                ['name' => 'Zibal', 'configured' => !empty($cfg['zibal']['merchant'])],
                ['name' => 'SEP', 'configured' => !empty($cfg['sep']['terminal_id'])],
                ['name' => 'Digipay', 'configured' => !empty($cfg['digipay']['client_id']) || !empty($cfg['digipay']['username'])],
                ['name' => 'کارت‌به‌کارت', 'configured' => true],
            ];
            apJson(true, ['charges' => $charges, 'public_orders' => $orders, 'gateways' => $gateways]);
            return true;
        }

        case 'charge_decide': {
            apRequirePerm('orders');
            $code = trim((string)($b['charge_code'] ?? ''));
            $decision = (string)($b['decision'] ?? '');
            if ($decision === 'approve') {
                $ok = approveCharge($code);
                if (!$ok) {
                    apJson(false, ['message' => 'امکان تایید این درخواست نیست (احتمالاً قبلاً بررسی شده).'], 409);
                }
                apAudit('charge_approve', $code, $actor);
                apJson(true, ['message' => 'درخواست شارژ تایید و به کیف پول کاربر اضافه شد.']);
            } elseif ($decision === 'reject') {
                $ok = rejectCharge($code);
                if (!$ok) {
                    apJson(false, ['message' => 'امکان رد این درخواست نیست.'], 409);
                }
                apAudit('charge_reject', $code, $actor);
                apJson(true, ['message' => 'درخواست شارژ رد شد.']);
            }
            throw new InvalidArgumentException('تصمیم نامعتبر است.');
        }

        case 'order_decide': {
            apRequirePerm('orders');
            $code = trim((string)($b['order_code'] ?? ''));
            $decision = (string)($b['decision'] ?? '');
            $order = getPublicOrder($code);
            if (!$order || ($order['status'] ?? '') !== 'pending') {
                apJson(false, ['message' => 'سفارش معتبر یا در انتظار تایید نیست.'], 409);
            }
            if ($decision === 'reject') {
                updatePublicOrder($code, ['status' => 'rejected', 'updated_at' => date('Y-m-d H:i:s')]);
                apAudit('order_reject', $code, $actor);
                apJson(true, ['message' => 'سفارش رد شد.']);
            }
            if ($decision === 'approve') {
                $resolved = ApVpnClient::fromServerId(null);
                /** @var ApVpnClient $client */
                $client = $resolved['client'];
                $gb = max(1, (int)$order['gb']);
                $months = max(1, (int)$order['months']);
                $vpnName = generateUsername('p');
                $created = $client->createUser($vpnName, $client->getDefaultGroupId(), $gb * 1024 * 1024 * 1024, time() + ($months * 30 * 86400), 'سفارش ' . $code);
                $subUrl = (string)($created['subscription_url'] ?? '');
                updatePublicOrder($code, [
                    'status' => 'approved',
                    'vpn_username' => $vpnName,
                    'subscription_url' => $subUrl,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                if (!empty($order['user_id'])) {
                    $owner = findUserById((int)$order['user_id']);
                    if ($owner) {
                        addServiceToUser((string)$owner['username'], [
                            'id' => 'SV' . time() . random_int(10, 99),
                            'vpn_username' => $vpnName,
                            'subscription_url' => $subUrl,
                            'gb' => $gb,
                            'months' => $months,
                            'title' => "{$gb} گیگ / {$months} ماه",
                            'price' => (int)$order['price'],
                            'created_at' => date('Y-m-d H:i:s'),
                            'expire_at' => date('Y-m-d H:i:s', time() + ($months * 30 * 86400)),
                        ]);
                    }
                }
                apAudit('order_approve', "{$code} => {$vpnName}", $actor);
                apJson(true, ['vpn_username' => $vpnName, 'subscription_url' => $subUrl, 'message' => 'سفارش تایید و کانفیگ واقعی ساخته شد.']);
            }
            throw new InvalidArgumentException('تصمیم نامعتبر است.');
        }

        /* ---------- Resellers ---------- */
        case 'resellers_overview': {
            apRequirePerm('resellers.view');
            $reps = $pdo->query(
                'SELECT u.id, u.username, u.mobile, u.balance, u.disabled, u.custom_price_per_gb, u.created_at,
                        rm.commission_percent, rm.wholesale_price_per_gb, rm.suspended AS rep_suspended, rm.notes AS rep_notes,
                        (SELECT COUNT(*) FROM users c WHERE c.created_by = u.username) AS customer_count,
                        (SELECT COALESCE(SUM(s.price), 0) FROM services s WHERE s.user_id = u.id) AS total_sales
                 FROM users u
                 LEFT JOIN ap_reseller_meta rm ON rm.user_id = u.id
                 WHERE u.is_rep = 1 ORDER BY u.id DESC'
            )->fetchAll();
            foreach ($reps as &$r) {
                $pct = (float)($r['commission_percent'] ?? 0);
                $r['commission_amount'] = (int)round(((int)$r['total_sales'] * $pct) / 100);
                $r['created_jalali'] = toJalali($r['created_at'] ?? '');
            }
            unset($r);
            $requests = [];
            if (apTableExists('representative_requests')) {
                $requests = getRepresentativeRequests('pending');
                foreach ($requests as &$rr) {
                    $rr['created_jalali'] = toJalali($rr['created_at'] ?? '');
                }
                unset($rr);
            }
            apJson(true, ['resellers' => $reps, 'requests' => $requests]);
            return true;
        }

        case 'reseller_update': {
            apRequirePerm('resellers');
            $uid = (int)($b['user_id'] ?? 0);
            $user = findUserById($uid);
            if (!$user) {
                throw new InvalidArgumentException('کاربر یافت نشد.');
            }
            $comm = max(0.0, min(100.0, (float)($b['commission_percent'] ?? 0)));
            $wpRaw = trim((string)($b['wholesale_price_per_gb'] ?? ''));
            $wp = $wpRaw !== '' && (int)$wpRaw > 0 ? (int)$wpRaw : null;
            $suspended = !empty($b['suspended']) ? 1 : 0;
            $notes = mb_substr(trim((string)($b['notes'] ?? '')), 0, 500);
            setUserRep((string)$user['username'], true);
            setUserCustomPrice((string)$user['username'], $wp);
            $pdo->prepare(
                'INSERT INTO ap_reseller_meta (user_id, commission_percent, wholesale_price_per_gb, suspended, notes)
                 VALUES (?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE commission_percent=VALUES(commission_percent), wholesale_price_per_gb=VALUES(wholesale_price_per_gb), suspended=VALUES(suspended), notes=VALUES(notes)'
            )->execute([$uid, $comm, $wp, $suspended, $notes]);
            apAudit('reseller_update', "{$user['username']} comm={$comm}%", $actor);
            apJson(true, ['message' => 'تنظیمات نماینده ذخیره شد.']);
            return true;
        }

        case 'rep_request_decide': {
            apRequirePerm('resellers');
            $reqId = (int)($b['request_id'] ?? 0);
            $approve = !empty($b['approve']);
            $ok = decideRepresentativeRequest($reqId, $approve);
            apAudit('rep_request', "#{$reqId} => " . ($approve ? 'approve' : 'reject'), $actor);
            apJson($ok, ['message' => $ok ? ($approve ? 'درخواست نمایندگی تایید شد.' : 'درخواست رد شد.') : 'درخواست یافت نشد.']);
            return true;
        }

        /* ---------- Tickets & Support ---------- */
        case 'tickets_list': {
            apRequirePerm('tickets');
            $tickets = [];
            if (apTableExists('ap_tickets')) {
                $tickets = $pdo->query(
                    'SELECT t.*, COALESCE(tm.priority, "normal") AS priority, COALESCE(tm.assigned_admin, "") AS assigned_admin,
                            (SELECT COUNT(*) FROM ap_ticket_messages m WHERE m.ticket_id = t.id) AS msg_count
                     FROM ap_tickets t
                     LEFT JOIN ap_ticket_meta tm ON tm.ticket_id = t.id
                     ORDER BY t.updated_at DESC LIMIT 100'
                )->fetchAll();
                foreach ($tickets as &$t) {
                    $t['updated_jalali'] = toJalali($t['updated_at'] ?? '');
                }
                unset($t);
            }
            $legacy = apTableExists('support_messages') ? getAllSupportMessages() : [];
            foreach ($legacy as &$l) {
                $l['created_jalali'] = toJalali($l['created_at'] ?? '');
            }
            unset($l);
            apJson(true, ['tickets' => $tickets, 'legacy_messages' => $legacy]);
            return true;
        }

        case 'ticket_detail': {
            apRequirePerm('tickets');
            $tid = (int)($b['id'] ?? 0);
            $st = $pdo->prepare('SELECT t.*, COALESCE(tm.priority, "normal") AS priority, COALESCE(tm.assigned_admin, "") AS assigned_admin FROM ap_tickets t LEFT JOIN ap_ticket_meta tm ON tm.ticket_id = t.id WHERE t.id = ? LIMIT 1');
            $st->execute([$tid]);
            $ticket = $st->fetch();
            if (!$ticket) {
                apJson(false, ['message' => 'تیکت یافت نشد.'], 404);
            }
            $ms = $pdo->prepare('SELECT id, author, body, created_at FROM ap_ticket_messages WHERE ticket_id = ? ORDER BY id ASC');
            $ms->execute([$tid]);
            $messages = $ms->fetchAll();
            foreach ($messages as &$m) {
                $m['created_jalali'] = toJalali($m['created_at'] ?? '');
            }
            unset($m);
            $notes = [];
            if (apTableExists('ap_ticket_notes')) {
                $ns = $pdo->prepare('SELECT id, note, actor, created_at FROM ap_ticket_notes WHERE ticket_id = ? ORDER BY id DESC');
                $ns->execute([$tid]);
                $notes = $ns->fetchAll();
                foreach ($notes as &$n) {
                    $n['created_jalali'] = toJalali($n['created_at'] ?? '');
                }
                unset($n);
            }
            apJson(true, ['ticket' => $ticket, 'messages' => $messages, 'notes' => $notes]);
            return true;
        }

        case 'ticket_reply': {
            apRequirePerm('tickets');
            $tid = (int)($b['ticket_id'] ?? 0);
            $reply = mb_substr(trim((string)($b['body'] ?? '')), 0, 4000);
            $status = (string)($b['status'] ?? 'answered');
            if (!in_array($status, ['open', 'answered', 'waiting', 'closed'], true)) {
                $status = 'answered';
            }
            if ($tid <= 0 || $reply === '') {
                throw new InvalidArgumentException('متن پاسخ خالی است.');
            }
            $pdo->prepare('INSERT INTO ap_ticket_messages (ticket_id, author, body) VALUES (?, ?, ?)')->execute([$tid, 'admin', $reply]);
            $pdo->prepare('UPDATE ap_tickets SET status = ? WHERE id = ?')->execute([$status, $tid]);
            apAudit('ticket_reply', "تیکت #{$tid} ({$status})", $actor);
            apJson(true, ['message' => 'پاسخ ارسال شد.']);
            return true;
        }

        case 'ticket_meta': {
            apRequirePerm('tickets');
            $tid = (int)($b['ticket_id'] ?? 0);
            $priority = (string)($b['priority'] ?? 'normal');
            $status = (string)($b['status'] ?? '');
            if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
                $priority = 'normal';
            }
            $pdo->prepare('INSERT INTO ap_ticket_meta (ticket_id, priority, assigned_admin) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE priority=VALUES(priority), assigned_admin=VALUES(assigned_admin)')
                ->execute([$tid, $priority, $actor]);
            if (in_array($status, ['open', 'answered', 'waiting', 'closed'], true)) {
                $pdo->prepare('UPDATE ap_tickets SET status = ? WHERE id = ?')->execute([$status, $tid]);
            }
            if (!empty($b['internal_note'])) {
                $pdo->prepare('INSERT INTO ap_ticket_notes (ticket_id, note, actor) VALUES (?, ?, ?)')->execute([$tid, mb_substr(trim((string)$b['internal_note']), 0, 1000), $actor]);
            }
            apJson(true, ['message' => 'وضعیت تیکت ذخیره شد.']);
            return true;
        }

        case 'legacy_support_reply': {
            apRequirePerm('tickets');
            $id = (int)($b['id'] ?? 0);
            $reply = mb_substr(trim((string)($b['reply'] ?? '')), 0, 2000);
            if ($id <= 0 || $reply === '') {
                throw new InvalidArgumentException('متن پاسخ خالی است.');
            }
            $pdo->prepare('UPDATE support_messages SET reply = ?, status = ?, updated_at = NOW() WHERE id = ?')->execute([$reply, 'answered', $id]);
            apJson(true, ['message' => 'پاسخ پیام پشتیبانی ثبت شد.']);
            return true;
        }

        /* ---------- Telegram ---------- */
        case 'telegram_overview': {
            apRequirePerm('telegram.view');
            $cfg = apConfig();
            $configured = !empty($cfg['telegram']['bot_token']) && !empty($cfg['telegram']['chat_id']);
            $settings = apGetSetting('telegram', [
                'notify_new_order' => true,
                'notify_new_config' => true,
                'notify_expiry' => true,
                'notify_traffic' => true,
                'notify_server_down' => true,
                'notify_ticket' => true,
            ]);
            $events = [];
            if (apTableExists('telegram_events')) {
                $events = $pdo->query('SELECT id, event_type, payload, status, created_at FROM telegram_events ORDER BY id DESC LIMIT 40')->fetchAll();
                foreach ($events as &$ev) {
                    $ev['created_jalali'] = toJalali($ev['created_at'] ?? '');
                }
                unset($ev);
            }
            apJson(true, ['configured' => $configured, 'settings' => $settings, 'events' => $events]);
            return true;
        }

        case 'telegram_save': {
            apRequirePerm('telegram');
            $settings = [
                'notify_new_order' => !empty($b['notify_new_order']),
                'notify_new_config' => !empty($b['notify_new_config']),
                'notify_expiry' => !empty($b['notify_expiry']),
                'notify_traffic' => !empty($b['notify_traffic']),
                'notify_server_down' => !empty($b['notify_server_down']),
                'notify_ticket' => !empty($b['notify_ticket']),
            ];
            apSaveSetting('telegram', $settings);
            apAudit('telegram_settings', 'به‌روزرسانی اعلان‌های تلگرام', $actor);
            apJson(true, ['message' => 'تنظیمات اعلان‌های تلگرام ذخیره شد.']);
            return true;
        }

        case 'telegram_send': {
            apRequirePerm('telegram');
            $msg = mb_substr(trim((string)($b['message'] ?? '')), 0, 2000);
            if ($msg === '') {
                throw new InvalidArgumentException('متن پیام خالی است.');
            }
            if (!function_exists('asampingTelegramNotify')) {
                apJson(false, ['message' => 'ماژول telegram_notify.php یافت نشد.'], 500);
            }
            $ok = asampingTelegramNotify($msg, apConfig());
            apAudit('telegram_send', $ok ? 'ارسال موفق' : 'ارسال ناموفق', $actor);
            apJson($ok, ['message' => $ok ? 'پیام در تلگرام ارسال شد.' : 'ارسال ناموفق بود؛ توکن ربات و Chat ID را در config.php بررسی کنید.']);
            return true;
        }

        /* ---------- Admins, RBAC, 2FA, Sessions & Backups ---------- */
        case 'security_overview': {
            apRequirePerm('security');
            $admins = $pdo->query('SELECT id, username, display_name, email, role, totp_enabled, disabled, last_login_at, last_login_ip, created_at FROM ap_admins ORDER BY id ASC')->fetchAll();
            foreach ($admins as &$a) {
                $a['last_login_jalali'] = !empty($a['last_login_at']) ? toJalali($a['last_login_at']) : '—';
            }
            unset($a);
            $sessions = $pdo->query('SELECT id, admin_actor, role, ip_address, user_agent, created_at, last_seen_at, revoked_at FROM ap_admin_sessions ORDER BY id DESC LIMIT 30')->fetchAll();
            foreach ($sessions as &$s) {
                $s['last_seen_jalali'] = toJalali($s['last_seen_at'] ?? '');
            }
            unset($s);
            $logins = $pdo->query('SELECT username, ip_address, status, detail, created_at FROM ap_admin_login_logs ORDER BY id DESC LIMIT 40')->fetchAll();
            foreach ($logins as &$lg) {
                $lg['created_jalali'] = toJalali($lg['created_at'] ?? '');
            }
            unset($lg);
            $audits = $pdo->query('SELECT actor, action, detail, created_at FROM ap_admin_audit47 ORDER BY id DESC LIMIT 50')->fetchAll();
            foreach ($audits as &$au) {
                $au['created_jalali'] = toJalali($au['created_at'] ?? '');
            }
            unset($au);
            $backups = [];
            $backupErr = '';
            if (function_exists('backupFiles')) {
                try {
                    foreach (backupFiles() as $f) {
                        $backups[] = ['name' => basename($f), 'size_kb' => round((int)filesize($f) / 1024, 1), 'date_jalali' => toJalali((int)filemtime($f))];
                    }
                } catch (Throwable $e) {
                    $backupErr = $e->getMessage();
                }
            }
            apJson(true, [
                'roles' => apRoles(),
                'admins' => $admins,
                'sessions' => $sessions,
                'logins' => $logins,
                'audits' => $audits,
                'backups' => $backups,
                'backup_error' => $backupErr,
            ]);
            return true;
        }

        case 'admin_save': {
            apRequirePerm('security');
            $username = trim((string)($b['username'] ?? ''));
            $display = mb_substr(trim((string)($b['display_name'] ?? '')), 0, 120);
            $role = (string)($b['role'] ?? 'operator');
            $password = (string)($b['password'] ?? '');
            $roles = apRoles();
            if (!isset($roles[$role])) {
                $role = 'viewer';
            }
            if (!preg_match('/^[a-zA-Z0-9_.\-]{3,32}$/', $username) || strtolower($username) === 'owner') {
                throw new InvalidArgumentException('نام کاربری مدیر باید ۳ تا ۳۲ کاراکتر انگلیسی و غیر از owner باشد.');
            }
            if (strlen($password) < 8) {
                throw new InvalidArgumentException('رمز عبور مدیر باید حداقل ۸ کاراکتر باشد.');
            }
            $pdo->prepare(
                'INSERT INTO ap_admins (username, display_name, password_hash, role, disabled) VALUES (?, ?, ?, ?, 0)
                 ON DUPLICATE KEY UPDATE display_name=VALUES(display_name), password_hash=VALUES(password_hash), role=VALUES(role), updated_at=NOW()'
            )->execute([$username, $display !== '' ? $display : $username, password_hash($password, PASSWORD_DEFAULT), $role]);
            apAudit('admin_save', "{$username} ({$role})", $actor);
            apJson(true, ['message' => 'حساب مدیر ذخیره شد.']);
            return true;
        }

        case 'admin_toggle': {
            apRequirePerm('security');
            $id = (int)($b['id'] ?? 0);
            $pdo->prepare('UPDATE ap_admins SET disabled = 1 - disabled WHERE id = ?')->execute([$id]);
            apAudit('admin_toggle', "ادمین #{$id}", $actor);
            apJson(true, ['message' => 'وضعیت حساب مدیر تغییر کرد.']);
            return true;
        }

        case 'session_revoke': {
            apRequirePerm('security');
            $id = (int)($b['id'] ?? 0);
            $pdo->prepare('UPDATE ap_admin_sessions SET revoked_at = NOW() WHERE id = ?')->execute([$id]);
            apAudit('session_revoke', "نشست #{$id}", $actor);
            apJson(true, ['message' => 'نشست باطل شد.']);
            return true;
        }

        case 'totp_setup': {
            if ((int)$admin['id'] <= 0) {
                throw new InvalidArgumentException('برای فعال‌سازی 2FA، یک حساب مدیر اختصاصی بسازید و با آن وارد شوید.');
            }
            $secret = apTotpGenerateSecret();
            $_SESSION['ap_totp_setup_secret'] = $secret;
            apJson(true, [
                'secret' => $secret,
                'uri' => apTotpUri((string)$admin['username'], $secret),
            ]);
            return true;
        }

        case 'totp_enable': {
            if ((int)$admin['id'] <= 0) {
                throw new InvalidArgumentException('این قابلیت روی حساب‌های مدیر تعریف‌شده فعال است.');
            }
            $secret = (string)($_SESSION['ap_totp_setup_secret'] ?? '');
            $code = (string)($b['code'] ?? '');
            if ($secret === '' || !apTotpVerify($secret, $code)) {
                throw new InvalidArgumentException('کد تایید نادرست است. ساعت گوشی و کد ۶ رقمی را بررسی کنید.');
            }
            $backupPlain = [];
            $backupHashes = [];
            for ($i = 0; $i < 6; $i++) {
                $c = strtoupper(bin2hex(random_bytes(4)));
                $backupPlain[] = $c;
                $backupHashes[] = password_hash($c, PASSWORD_DEFAULT);
            }
            $pdo->prepare('UPDATE ap_admins SET totp_secret_enc = ?, totp_enabled = 1, backup_codes_json = ? WHERE id = ?')
                ->execute([apEncrypt($secret), json_encode($backupHashes), (int)$admin['id']]);
            unset($_SESSION['ap_totp_setup_secret']);
            apAudit('totp_enable', 'فعال‌سازی 2FA', $actor);
            apJson(true, ['backup_codes' => $backupPlain, 'message' => 'ورود دو‌مرحله‌ای فعال شد. کدهای بازیابی را ذخیره کنید.']);
            return true;
        }

        case 'backup_run': {
            apRequirePerm('security');
            if (!function_exists('backupRun')) {
                apJson(false, ['message' => 'ماژول backup_lib.php یافت نشد.'], 500);
            }
            $msg = backupRun(true);
            apAudit('backup_run', $msg, $actor);
            apJson(true, ['message' => $msg]);
            return true;
        }
    }

    return false;
}

function apHandleExportCsv(string $type, array $admin): void
{
    $pdo = db();
    $allowed = ['transactions', 'orders', 'users'];
    if (!in_array($type, $allowed, true)) {
        http_response_code(400);
        exit('Invalid export type');
    }
    apAudit('export_csv', $type, (string)$admin['username']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="asamping-' . $type . '-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel Persian support

    if ($type === 'transactions') {
        fputcsv($out, ['tx_code', 'username', 'type', 'amount_toman', 'description', 'created_at']);
        $rows = $pdo->query('SELECT t.tx_code, u.username, t.type, t.amount, t.description, t.created_at FROM transactions t LEFT JOIN users u ON u.id = t.user_id ORDER BY t.id DESC LIMIT 5000');
        while ($r = $rows->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, array_map('apCsvCell', array_values($r)));
        }
    } elseif ($type === 'orders') {
        fputcsv($out, ['order_code', 'contact', 'gb', 'months', 'price_toman', 'status', 'vpn_username', 'created_at']);
        $rows = $pdo->query('SELECT order_code, contact, gb, months, price, status, vpn_username, created_at FROM public_orders ORDER BY id DESC LIMIT 5000');
        while ($r = $rows->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, array_map('apCsvCell', array_values($r)));
        }
    } elseif ($type === 'users') {
        fputcsv($out, ['id', 'username', 'mobile', 'balance_toman', 'disabled', 'is_rep', 'created_at']);
        $rows = $pdo->query('SELECT id, username, mobile, balance, disabled, is_rep, created_at FROM users ORDER BY id DESC LIMIT 5000');
        while ($r = $rows->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, array_map('apCsvCell', array_values($r)));
        }
    }
    fclose($out);
}

function apHandleBackupDownload(string $file, array $admin): void
{
    $name = basename($file);
    if ($name === '' || !function_exists('backupFiles')) {
        http_response_code(404);
        exit('Not found');
    }
    foreach (backupFiles() as $f) {
        if (basename($f) === $name && is_file($f)) {
            apAudit('backup_download', $name, (string)$admin['username']);
            header('Content-Type: application/gzip');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            readfile($f);
            exit;
        }
    }
    http_response_code(404);
    exit('Not found');
}
