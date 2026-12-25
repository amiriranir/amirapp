<?php
/**
 * درگاه پرداخت زیبال (Zibal IPG)
 * مستندات: https://help.zibal.ir/ipg/
 */
class Zibal
{
    private string $merchant;
    private string $requestUrl;
    private string $verifyUrl;
    private string $startUrl;
    private int $rialFactor;

    public function __construct(array $config)
    {
        $z = $config['zibal'] ?? [];
        $this->merchant   = (string)($z['merchant'] ?? '');
        $this->requestUrl = $z['request_url'] ?? 'https://gateway.zibal.ir/v1/request';
        $this->verifyUrl  = $z['verify_url'] ?? 'https://gateway.zibal.ir/v1/verify';
        $this->startUrl   = $z['start_url'] ?? 'https://gateway.zibal.ir/start/';
        $this->rialFactor = (int)($z['rial_factor'] ?? 10);
    }

    public function isConfigured(): bool
    {
        return $this->merchant !== '';
    }

    /**
     * درخواست پرداخت
     * @param int $amountToman مبلغ به تومان
     * @param string $callbackUrl آدرس بازگشت
     * @param string|null $orderId شناسه سفارش شما (اختیاری)
     * @param string|null $description توضیحات
     * @param string|null $mobile موبایل کاربر (اختیاری)
     * @return array{trackId:int, result:int, message:string}
     */
    public function request(int $amountToman, string $callbackUrl, ?string $orderId = null, ?string $description = null, ?string $mobile = null): array
    {
        if (!$this->isConfigured()) {
            throw new Exception('کد مرچنت زیبال تنظیم نشده است.');
        }
        if ($amountToman < 100) {
            throw new Exception('مبلغ پرداخت نامعتبر است.');
        }

        $payload = [
            'merchant'    => $this->merchant,
            'amount'      => $amountToman * $this->rialFactor,
            'callbackUrl' => $callbackUrl,
        ];
        if ($orderId !== null && $orderId !== '') {
            $payload['orderId'] = $orderId;
        }
        if ($description !== null && $description !== '') {
            $payload['description'] = $description;
        }
        if ($mobile !== null && $mobile !== '') {
            $payload['mobile'] = $mobile;
        }

        $data = $this->postJson($this->requestUrl, $payload);

        $result = (int)($data['result'] ?? 0);
        if ($result !== 100) {
            $msg = $data['message'] ?? ('کد خطا: ' . $result);
            throw new Exception('خطای زیبال: ' . $msg);
        }

        $trackId = $data['trackId'] ?? null;
        if (!$trackId) {
            throw new Exception('trackId از زیبال دریافت نشد.');
        }

        return [
            'trackId' => (int)$trackId,
            'result'  => $result,
            'message' => (string)($data['message'] ?? 'success'),
        ];
    }

    /**
     * تأیید تراکنش
     * @return array پاسخ کامل زیبال
     */
    public function verify(int $trackId): array
    {
        if (!$this->isConfigured()) {
            throw new Exception('کد مرچنت زیبال تنظیم نشده است.');
        }

        $payload = [
            'merchant' => $this->merchant,
            'trackId'  => $trackId,
        ];

        return $this->postJson($this->verifyUrl, $payload);
    }

    public function getStartUrl(int $trackId): string
    {
        return rtrim($this->startUrl, '/') . '/' . $trackId;
    }

    public function redirectToGateway(int $trackId): void
    {
        header('Location: ' . $this->getStartUrl($trackId));
        exit;
    }

    private function postJson(string $url, array $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            throw new Exception('خطای اتصال به زیبال: ' . $err);
        }

        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            throw new Exception('پاسخ نامعتبر از زیبال (HTTP ' . $code . ')');
        }

        return $data;
    }
}
