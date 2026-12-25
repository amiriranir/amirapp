<?php
/**
 * درگاه پرداخت الکترونیک سامان (SEP)
 */

class Sep
{
    private string $terminalId;
    private string $tokenUrl;
    private string $paymentUrl;
    private string $verifyUrl;
    private int $rialFactor;

    public function __construct(array $config)
    {
        $sep = $config['sep'] ?? [];
        $this->terminalId = (string)($sep['terminal_id'] ?? '');
        $this->tokenUrl   = $sep['token_url'] ?? 'https://sep.shaparak.ir/onlinepg/onlinepg';
        $this->paymentUrl = $sep['payment_url'] ?? 'https://sep.shaparak.ir/OnlinePG/OnlinePG';
        $this->verifyUrl  = $sep['verify_url'] ?? 'https://sep.shaparak.ir/verifyTxnRandomSessionkey/ipg/VerifyTransaction';
        $this->rialFactor = (int)($sep['rial_factor'] ?? 10);
    }

    public function isConfigured(): bool
    {
        return $this->terminalId !== '';
    }

    /**
     * دریافت توکن و آماده‌سازی انتقال به درگاه
     * @param int $amountToman مبلغ به تومان
     * @param string $resNum شماره یکتای سفارش
     * @param string $redirectUrl آدرس بازگشت
     * @param string|null $cellNumber موبایل بدون صفر اول (اختیاری)
     */
    public function requestToken(int $amountToman, string $resNum, string $redirectUrl, ?string $cellNumber = null): array
    {
        if (!$this->isConfigured()) {
            throw new Exception('شماره ترمینال سپ تنظیم نشده است.');
        }

        $amountRial = $amountToman * $this->rialFactor;

        $payload = [
            'action'      => 'Token',
            'TerminalId'  => $this->terminalId,
            'Amount'      => $amountRial,
            'ResNum'      => $resNum,
            'RedirectUrl' => $redirectUrl,
        ];
        if ($cellNumber) {
            $payload['CellNumber'] = ltrim($cellNumber, '0');
        }

        $ch = curl_init($this->tokenUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            throw new Exception('خطای اتصال به درگاه: ' . $err);
        }

        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            throw new Exception('پاسخ نامعتبر از درگاه (HTTP ' . $code . ')');
        }

        // status = 1 یعنی موفق
        $status = $data['status'] ?? $data['Status'] ?? null;
        $token  = $data['token'] ?? $data['Token'] ?? null;

        if ((int)$status !== 1 || !$token) {
            $msg = $data['errorDesc'] ?? $data['ErrorDesc'] ?? $data['errorCode'] ?? json_encode($data, JSON_UNESCAPED_UNICODE);
            throw new Exception('خطای درگاه: ' . $msg);
        }

        return [
            'token'       => $token,
            'payment_url' => $this->paymentUrl,
            'amount_rial' => $amountRial,
        ];
    }

    /**
     * تأیید تراکنش بعد از بازگشت از درگاه
     */
    public function verify(string $refNum): array
    {
        if (!$this->isConfigured()) {
            throw new Exception('شماره ترمینال سپ تنظیم نشده است.');
        }

        $payload = [
            'RefNum'         => $refNum,
            'TerminalNumber' => $this->terminalId,
        ];

        $ch = curl_init($this->verifyUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            throw new Exception('خطای تأیید تراکنش: ' . $err);
        }

        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            throw new Exception('پاسخ نامعتبر از تأیید تراکنش');
        }

        return $data;
    }

    public function getPaymentUrl(): string
    {
        return $this->paymentUrl;
    }
}
