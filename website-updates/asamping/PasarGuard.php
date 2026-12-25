<?php
/**
 * کلاس اتصال به API پنل PasarGuard
 */

class PasarGuard
{
    private string $baseUrl;
    private string $apiKey;

    public function __construct(array $config)
    {
        $this->baseUrl = rtrim($config['base_url'], '/');
        $this->apiKey = $config['api_key'] ?? '';
        if (function_exists('db')) {
            try {
                $override=db()->query('SELECT api_key FROM asamping_mobile_settings WHERE id=1')->fetchColumn();
                if ($override) $this->apiKey=(string)$override;
            } catch (PDOException $e) {
                if ($e->getCode()!=='42S02') throw $e;
            }
        }
    }

    public function createUser(
        string $username,
        int $groupId,
        int $dataLimitBytes = 0,
        int $expireSeconds = 0,
        string $note = ''
    ): array {
        $payload = [
            'username'  => $username,
            'group_ids' => [$groupId],
            'status'    => 'active',
            'note'      => $note,
        ];
        if ($dataLimitBytes > 0) {
            $payload['data_limit'] = $dataLimitBytes;
        }
        if ($expireSeconds > 0) {
            $payload['expire'] = time() + $expireSeconds;
        }
        return $this->request('POST', '/api/user', $payload);
    }

    public function getUser(string $username): array
    {
        return $this->request('GET', '/api/user/' . rawurlencode($username));
    }

    /**
     * ویرایش کاربر (تمدید، افزایش حجم، تغییر وضعیت)
     */
    public function modifyUser(string $username, array $fields): array
    {
        return $this->request('PUT', '/api/user/' . rawurlencode($username), $fields);
    }

    /**
     * ریست کردن حجم مصرف‌شده
     */
    public function resetUserData(string $username): array
    {
        return $this->request('POST', '/api/user/' . rawurlencode($username) . '/reset');
    }

    public function getGroups(): array
    {
        return $this->request('GET', '/api/groups');
    }

    private function request(string $method, string $endpoint, ?array $body = null): array
    {
        $url = $this->baseUrl . $endpoint;
        $headers = [
            'X-Api-Key: ' . $this->apiKey,
            'Accept: application/json',
        ];

        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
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
        $result = curl_exec($ch);
        $error  = curl_error($ch);
        $code   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($error) {
            throw new Exception('خطای cURL: ' . $error);
        }

        $data = json_decode($result, true);
        if (!is_array($data)) {
            throw new Exception('پاسخ نامعتبر از پنل (HTTP ' . $code . ')');
        }

        if ($code >= 300) {
            $msg = is_string($data['detail'] ?? null)
                ? $data['detail']
                : json_encode($data['detail'] ?? $data, JSON_UNESCAPED_UNICODE);
            throw new Exception('خطای پنل (' . $code . '): ' . $msg);
        }

        return $data;
    }
}
