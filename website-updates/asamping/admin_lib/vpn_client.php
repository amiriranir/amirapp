<?php
declare(strict_types=1);

/**
 * ASAM PING Admin Panel — Real Multi-Server PasarGuard API Client
 * Communicates strictly with actual HTTPS VPN server APIs. Never returns fake metrics.
 */

class ApVpnClient
{
    private ?int $serverId;
    private string $baseUrl;
    private string $apiKey;
    private string $serverName;
    private int $defaultGroupId;

    public function __construct(?int $serverId, string $baseUrl, string $apiKey, string $serverName = '', int $defaultGroupId = 1)
    {
        $this->serverId = $serverId;
        $this->baseUrl = apValidateHttpsUrl($baseUrl);
        $this->apiKey = trim($apiKey);
        $this->serverName = $serverName;
        $this->defaultGroupId = $defaultGroupId > 0 ? $defaultGroupId : 1;
    }

    public static function fromServerRow(array $row): self
    {
        $apiKey = '';
        if (!empty($row['api_key_enc'])) {
            $apiKey = apDecrypt((string)$row['api_key_enc']);
        }
        // Fallback to config.php/override only for primary server seeded from config
        if ($apiKey === '' && !empty($row['is_default'])) {
            $cfg = apConfig();
            $apiKey = (string)($cfg['api_key'] ?? '');
            if (apTableExists('asamping_mobile_settings')) {
                try {
                    $override = db()->query('SELECT api_key FROM asamping_mobile_settings WHERE id = 1')->fetchColumn();
                    if (is_string($override) && trim($override) !== '') {
                        $apiKey = trim($override);
                    }
                } catch (Throwable $e) {
                }
            }
        }
        return new self(
            isset($row['id']) ? (int)$row['id'] : null,
            (string)$row['base_url'],
            $apiKey,
            (string)($row['name'] ?? ''),
            (int)($row['group_id'] ?? 1)
        );
    }

    public static function fromServerId(?int $serverId = null): array
    {
        apEnsureSchema();
        apSeedPrimaryServerFromConfig();
        $row = null;
        if ($serverId !== null && $serverId > 0) {
            $st = db()->prepare('SELECT * FROM ap_vpn_servers WHERE id = ? LIMIT 1');
            $st->execute([$serverId]);
            $row = $st->fetch() ?: null;
        }
        if (!$row) {
            $row = db()->query('SELECT * FROM ap_vpn_servers WHERE is_active = 1 ORDER BY is_default DESC, priority ASC, id ASC LIMIT 1')->fetch() ?: null;
        }
        if (!$row) {
            throw new RuntimeException('هیچ سرور فعالی برای اتصال به API پیکربندی نشده است.');
        }
        return ['row' => $row, 'client' => self::fromServerRow($row)];
    }

    public function getDefaultGroupId(): int
    {
        return $this->defaultGroupId;
    }

    public function createUser(
        string $username,
        int $groupId,
        int $dataLimitBytes = 0,
        int $expireTimestamp = 0,
        string $note = '',
        array $extra = []
    ): array {
        $payload = [
            'username' => $username,
            'group_ids' => [$groupId > 0 ? $groupId : $this->defaultGroupId],
            'status' => 'active',
            'note' => $note,
        ];
        if ($dataLimitBytes > 0) {
            $payload['data_limit'] = $dataLimitBytes;
        }
        if ($expireTimestamp > 0) {
            $payload['expire'] = $expireTimestamp;
        }
        if (!empty($extra['uuid']) && is_string($extra['uuid']) && !empty($extra['protocol'])) {
            $proto = strtolower((string)$extra['protocol']);
            if (in_array($proto, ['vless', 'vmess', 'trojan', 'shadowsocks'], true)) {
                $payload['proxy_settings'] = [
                    $proto => ($proto === 'trojan' || $proto === 'shadowsocks')
                        ? ['password' => (string)$extra['uuid']]
                        : ['id' => (string)$extra['uuid']],
                ];
            }
        }
        return $this->request('POST', '/api/user', $payload);
    }

    public function getUser(string $username): array
    {
        return $this->request('GET', '/api/user/' . rawurlencode($username));
    }

    public function modifyUser(string $username, array $fields): array
    {
        return $this->request('PUT', '/api/user/' . rawurlencode($username), $fields);
    }

    public function resetUserData(string $username): array
    {
        return $this->request('POST', '/api/user/' . rawurlencode($username) . '/reset');
    }

    public function deleteUser(string $username): array
    {
        return $this->request('DELETE', '/api/user/' . rawurlencode($username));
    }

    public function getGroups(): array
    {
        return $this->request('GET', '/api/groups');
    }

    /**
     * Best-effort real system stats query (returns null when API endpoint is unsupported).
     */
    public function probeSystemStats(): ?array
    {
        foreach (['/api/system', '/api/stats'] as $ep) {
            try {
                $data = $this->request('GET', $ep, null, 8, false);
                if (is_array($data)) {
                    return $data;
                }
            } catch (Throwable $e) {
                // Endpoint not available on this panel version
            }
        }
        return null;
    }

    /**
     * Best-effort real nodes query (returns empty array when endpoint is unsupported).
     */
    public function probeNodes(): array
    {
        try {
            $data = $this->request('GET', '/api/nodes', null, 8, false);
            return is_array($data) ? $data : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Best-effort real protocol discovery from server inbounds/groups.
     */
    public function probeProtocols(): array
    {
        $found = [];
        foreach (['/api/inbounds', '/api/groups'] as $ep) {
            try {
                $data = $this->request('GET', $ep, null, 8, false);
                $json = strtolower((string)json_encode($data));
                foreach (['vless', 'vmess', 'trojan', 'shadowsocks', 'wireguard', 'openvpn', 'ikev2'] as $p) {
                    if (strpos($json, $p) !== false && !in_array($p, $found, true)) {
                        $found[] = $p;
                    }
                }
            } catch (Throwable $e) {
            }
        }
        return $found;
    }

    /**
     * Performs a real API health check against PasarGuard and stores result in ap_vpn_servers.
     */
    public function healthCheck(): array
    {
        $t0 = microtime(true);
        $status = 'offline';
        $latency = null;
        $errMsg = '';
        $groups = [];
        $system = null;
        $protocols = [];

        try {
            $groups = $this->request('GET', '/api/groups', null, 10, true);
            $latency = (int)round((microtime(true) - $t0) * 1000);
            $status = 'online';
            $system = $this->probeSystemStats();
            $protocols = $this->probeProtocols();
        } catch (Throwable $e) {
            $latency = (int)round((microtime(true) - $t0) * 1000);
            $errMsg = mb_substr($e->getMessage(), 0, 480);
            $status = 'offline';
        }

        if ($this->serverId !== null && $this->serverId > 0) {
            try {
                db()->prepare(
                    'UPDATE ap_vpn_servers
                     SET last_status = ?, last_latency_ms = ?, last_checked_at = NOW(), last_error = ?,
                         system_info_json = ?, protocols_json = ?
                     WHERE id = ?'
                )->execute([
                    $status,
                    $latency,
                    $errMsg !== '' ? $errMsg : null,
                    $system !== null ? json_encode($system, JSON_UNESCAPED_UNICODE) : null,
                    $protocols ? json_encode($protocols) : null,
                    $this->serverId,
                ]);
            } catch (Throwable $e) {
            }
        }

        return [
            'status' => $status,
            'latency_ms' => $latency,
            'error' => $errMsg,
            'groups' => is_array($groups) ? $groups : [],
            'system' => $system,
            'protocols' => $protocols,
        ];
    }

    private function request(string $method, string $endpoint, ?array $body = null, int $timeout = 25, bool $logErrors = true): array
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('کلید API سرور تنظیم نشده است.');
        }
        $url = $this->baseUrl . $endpoint;
        $headers = [
            'X-Api-Key: ' . $this->apiKey,
            'Accept: application/json',
        ];
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_HTTPHEADER] = $headers;
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
        }
        curl_setopt_array($ch, $opts);
        $t0 = microtime(true);
        $result = curl_exec($ch);
        $error = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $latency = (int)round((microtime(true) - $t0) * 1000);

        if ($error !== '') {
            if ($logErrors) {
                $this->logApi($method, $endpoint, $code ?: null, false, $latency, 'cURL: ' . $error);
            }
            throw new RuntimeException('خطای ارتباط با سرور: ' . $error);
        }

        $data = json_decode((string)$result, true);
        if (!is_array($data)) {
            $msg = 'پاسخ نامعتبر از API سرور (HTTP ' . $code . ')';
            if ($logErrors) {
                $this->logApi($method, $endpoint, $code, false, $latency, $msg);
            }
            throw new RuntimeException($msg);
        }

        if ($code >= 300) {
            $detail = is_string($data['detail'] ?? null)
                ? $data['detail']
                : json_encode($data['detail'] ?? $data, JSON_UNESCAPED_UNICODE);
            $msg = 'خطای API سرور (' . $code . '): ' . mb_substr((string)$detail, 0, 260);
            if ($logErrors) {
                $this->logApi($method, $endpoint, $code, false, $latency, $msg);
            }
            throw new RuntimeException($msg);
        }

        // Log mutations on success too
        if ($method !== 'GET') {
            $this->logApi($method, $endpoint, $code, true, $latency, null);
        }
        return $data;
    }

    private function logApi(string $method, string $endpoint, ?int $code, bool $ok, int $latency, ?string $err): void
    {
        try {
            if (!apTableExists('ap_server_api_logs')) {
                return;
            }
            $actor = (string)($_SESSION['ap_admin_username'] ?? 'system');
            db()->prepare(
                'INSERT INTO ap_server_api_logs (server_id, method, endpoint, http_code, ok, latency_ms, error_message, actor, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            )->execute([
                $this->serverId,
                mb_substr($method, 0, 10),
                mb_substr($endpoint, 0, 250),
                $code,
                $ok ? 1 : 0,
                $latency,
                $err !== null ? mb_substr($err, 0, 490) : null,
                mb_substr($actor, 0, 80),
            ]);
        } catch (Throwable $e) {
        }
    }
}

/**
 * Extracts UUID/identifier and protocol info if returned by PasarGuard user JSON.
 */
function apExtractRemoteMeta(array $remote): array
{
    $uuid = '';
    $protocol = '';
    $proxies = $remote['proxies'] ?? $remote['proxy_settings'] ?? null;
    if (is_array($proxies)) {
        foreach ($proxies as $k => $v) {
            $kl = strtolower((string)$k);
            if (in_array($kl, ['vless', 'vmess', 'trojan', 'shadowsocks'], true)) {
                if ($protocol === '') {
                    $protocol = $kl;
                }
                if ($uuid === '' && is_array($v)) {
                    if (!empty($v['id'])) {
                        $uuid = (string)$v['id'];
                    } elseif (!empty($v['password'])) {
                        $uuid = (string)$v['password'];
                    }
                }
            }
        }
    }
    return [
        'uuid' => $uuid,
        'protocol' => $protocol,
        'used_bytes' => max(0, (int)($remote['used_traffic'] ?? $remote['used_bytes'] ?? 0)),
        'data_limit_bytes' => max(0, (int)($remote['data_limit'] ?? 0)),
        'remote_status' => (string)($remote['status'] ?? 'unknown'),
        'expire_ts' => isset($remote['expire']) && is_numeric($remote['expire']) ? (int)$remote['expire'] : null,
        'subscription_url' => (string)($remote['subscription_url'] ?? ''),
    ];
}
