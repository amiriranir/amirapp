<?php
/**
 * درگاه پرداخت یکپارچه دیجی‌پی (UPG)
 * مستندات: https://www.mydigipay.com/developers/docs/upg/
 */
class Digipay
{
    private string $clientId;
    private string $clientSecret;
    private string $username;
    private string $password;
    private string $baseUrl;
    private int $rialFactor;
    private string $tokenCacheFile;

    public function __construct(array $config)
    {
        $d = $config['digipay'] ?? [];
        $this->clientId     = (string)($d['client_id'] ?? '');
        $this->clientSecret = (string)($d['client_secret'] ?? '');
        $this->username     = (string)($d['username'] ?? '');
        $this->password     = (string)($d['password'] ?? '');
        $this->baseUrl      = rtrim((string)($d['base_url'] ?? 'https://api.mydigipay.com/digipay/api'), '/');
        $this->rialFactor   = (int)($d['rial_factor'] ?? 10);
        if ($this->rialFactor < 1) {
            $this->rialFactor = 10;
        }
        $this->tokenCacheFile = __DIR__ . '/data/digipay_token.json';
    }

    public function isConfigured(): bool
    {
        return $this->clientId !== ''
            && $this->clientSecret !== ''
            && $this->username !== ''
            && $this->password !== '';
    }

    /**
     * درخواست پرداخت (ایجاد تیکت)
     * @param int $amountToman مبلغ به تومان
     * @param string $callbackUrl آدرس بازگشت
     * @param string $providerId شناسه یکتای سفارش (order code)
     * @param string|null $cellNumber موبایل با صفر اول (09xxxxxxxxx)
     * @return array{ticket:string, redirectUrl:string}
     */
    public function request(int $amountToman, string $callbackUrl, string $providerId, ?string $cellNumber = null): array
    {
        if (!$this->isConfigured()) {
            throw new Exception('اطلاعات دیجی‌پی در config تنظیم نشده است.');
        }
        if ($amountToman < 100) {
            throw new Exception('مبلغ پرداخت نامعتبر است.');
        }
        if ($providerId === '') {
            throw new Exception('شناسه سفارش (providerId) خالی است.');
        }

        $mobile = $this->normalizeMobile($cellNumber);
        if ($mobile === '') {
            throw new Exception('شماره موبایل برای دیجی‌پی الزامی است (فرمت 09xxxxxxxxx).');
        }

        $token = $this->getAccessToken();
        $amountRial = $amountToman * $this->rialFactor;

        $payload = [
            'amount'      => $amountRial,
            'cellNumber'  => $mobile,
            'providerId'  => $providerId,
            'callbackUrl' => $callbackUrl,
        ];

        $data = $this->postJson(
            $this->baseUrl . '/tickets/business?type=11',
            $payload,
            [
                'Authorization: Bearer ' . $token,
                'Agent: WEB',
                'Digipay-Version: 2022-02-02',
                'Content-Type: application/json',
            ]
        );

        $status = (int)($data['result']['status'] ?? -1);
        if ($status !== 0) {
            $msg = (string)($data['result']['message'] ?? 'خطای نامشخص دیجی‌پی');
            throw new Exception('خطای دیجی‌پی (تیکت): ' . $msg);
        }

        $redirectUrl = (string)($data['redirectUrl'] ?? '');
        $ticket = (string)($data['ticket'] ?? '');
        if ($redirectUrl === '') {
            throw new Exception('redirectUrl از دیجی‌پی دریافت نشد.');
        }

        return [
            'ticket'      => $ticket,
            'redirectUrl' => $redirectUrl,
        ];
    }

    /**
     * تأیید پرداخت
     * @param string $trackingCode از Callback
     * @param string $providerId شناسه سفارش
     * @param int $type نوع خرید از Callback (مثلاً 11 wallet، 5 credit، 13 BNPL)
     * @return array پاسخ کامل Verify
     */
    public function verify(string $trackingCode, string $providerId, int $type = 11): array
    {
        if (!$this->isConfigured()) {
            throw new Exception('اطلاعات دیجی‌پی در config تنظیم نشده است.');
        }
        if ($trackingCode === '' || $providerId === '') {
            throw new Exception('trackingCode یا providerId خالی است.');
        }

        $token = $this->getAccessToken();
        $url = $this->baseUrl . '/purchases/verify?type=' . (int)$type;

        $data = $this->postJson(
            $url,
            [
                'trackingCode' => $trackingCode,
                'providerId'   => $providerId,
            ],
            [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ]
        );

        $status = (int)($data['result']['status'] ?? -1);
        if ($status !== 0) {
            $msg = (string)($data['result']['message'] ?? 'تأیید ناموفق');
            throw new Exception('تأیید دیجی‌پی ناموفق: ' . $msg);
        }

        return $data;
    }

    public function redirectToGateway(string $redirectUrl): void
    {
        header('Location: ' . $redirectUrl);
        exit;
    }

    public function getRialFactor(): int
    {
        return $this->rialFactor;
    }

    private function normalizeMobile(?string $mobile): string
    {
        if ($mobile === null || $mobile === '') {
            return '';
        }
        $m = preg_replace('/\D+/', '', $mobile);
        if ($m === null) {
            return '';
        }
        // 98912... → 0912...
        if (str_starts_with($m, '98') && strlen($m) === 12) {
            $m = '0' . substr($m, 2);
        }
        // 912... → 0912...
        if (strlen($m) === 10 && str_starts_with($m, '9')) {
            $m = '0' . $m;
        }
        if (!preg_match('/^09\d{9}$/', $m)) {
            return '';
        }
        return $m;
    }

    private function getAccessToken(): string
    {
        $cached = $this->readTokenCache();
        if ($cached !== null) {
            return $cached;
        }
        return $this->login();
    }

    private function login(): string
    {
        $basic = base64_encode($this->clientId . ':' . $this->clientSecret);

        $ch = curl_init($this->baseUrl . '/oauth/token');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Basic ' . $basic,
            ],
            CURLOPT_POSTFIELDS     => [
                'username'   => $this->username,
                'password'   => $this->password,
                'grant_type' => 'password',
            ],
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            throw new Exception('خطای اتصال به دیجی‌پی (لاگین): ' . $err);
        }

        $data = json_decode((string)$raw, true);
        if (!is_array($data) || empty($data['access_token'])) {
            throw new Exception('لاگین دیجی‌پی ناموفق (HTTP ' . $code . ')');
        }

        $access  = (string)$data['access_token'];
        $refresh = (string)($data['refresh_token'] ?? '');
        $expires = (int)($data['expires_in'] ?? 3600);
        // کمی زودتر منقضی حساب می‌کنیم
        $expireAt = time() + max(60, $expires - 120);

        $this->writeTokenCache([
            'access_token'  => $access,
            'refresh_token' => $refresh,
            'expire_at'     => $expireAt,
        ]);

        return $access;
    }

    private function readTokenCache(): ?string
    {
        if (!is_file($this->tokenCacheFile)) {
            return null;
        }
        $raw = @file_get_contents($this->tokenCacheFile);
        if ($raw === false || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return null;
        }
        $expireAt = (int)($data['expire_at'] ?? 0);
        $token = (string)($data['access_token'] ?? '');
        if ($token === '' || $expireAt <= time()) {
            // تلاش برای refresh
            $refresh = (string)($data['refresh_token'] ?? '');
            if ($refresh !== '') {
                try {
                    return $this->refreshToken($refresh);
                } catch (Exception $e) {
                    return null;
                }
            }
            return null;
        }
        return $token;
    }

    private function refreshToken(string $refreshToken): string
    {
        $basic = base64_encode($this->clientId . ':' . $this->clientSecret);

        $ch = curl_init($this->baseUrl . '/oauth/token');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Basic ' . $basic,
            ],
            CURLOPT_POSTFIELDS     => [
                'grant_type'    => 'refresh_token',
                'refresh_token' => $refreshToken,
            ],
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err || $code === 401) {
            throw new Exception('رفرش توکن دیجی‌پی ناموفق');
        }

        $data = json_decode((string)$raw, true);
        if (!is_array($data) || empty($data['access_token'])) {
            throw new Exception('رفرش توکن دیجی‌پی ناموفق (HTTP ' . $code . ')');
        }

        $access  = (string)$data['access_token'];
        $refresh = (string)($data['refresh_token'] ?? $refreshToken);
        $expires = (int)($data['expires_in'] ?? 3600);
        $expireAt = time() + max(60, $expires - 120);

        $this->writeTokenCache([
            'access_token'  => $access,
            'refresh_token' => $refresh,
            'expire_at'     => $expireAt,
        ]);

        return $access;
    }

    private function writeTokenCache(array $data): void
    {
        $dir = dirname($this->tokenCacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            $this->tokenCacheFile,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }

    private function postJson(string $url, array $payload, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 40,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            throw new Exception('خطای اتصال به دیجی‌پی: ' . $err);
        }

        // توکن منقضی
        if ($code === 401) {
            @unlink($this->tokenCacheFile);
            throw new Exception('توکن دیجی‌پی نامعتبر است؛ دوباره تلاش کنید.');
        }

        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            throw new Exception('پاسخ نامعتبر از دیجی‌پی (HTTP ' . $code . ')');
        }

        return $data;
    }
}
