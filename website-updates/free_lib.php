<?php
declare(strict_types=1);

function freeDataDir(): string {
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function freeSettingsPath(): string {
    return freeDataDir() . '/free_settings.json';
}

function freeCachePath(): string {
    return freeDataDir() . '/free_cache.json';
}

function freeDefaultSettings(): array {
    return [
        'enabled' => false,
        'title' => 'اشتراک رایگان',
        'notice' => '',
        'disabled_msg' => 'بخش رایگان در حال حاضر غیرفعال است.',
        'sub_url' => '',
        'links' => [],
        'updated_at' => 0,
    ];
}

function freeLoadSettings(): array {
    $defaults = freeDefaultSettings();
    $path = freeSettingsPath();
    if (!is_file($path)) {
        return $defaults;
    }
    $raw = @file_get_contents($path);
    $parsed = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($parsed)) {
        return $defaults;
    }
    $links = [];
    if (isset($parsed['links']) && is_array($parsed['links'])) {
        $links = freeNormalizeLinks(implode("\n", array_map('strval', $parsed['links'])));
    }
    return [
        'enabled' => !empty($parsed['enabled']),
        'title' => trim((string)($parsed['title'] ?? $defaults['title'])) ?: $defaults['title'],
        'notice' => mb_substr(trim((string)($parsed['notice'] ?? '')), 0, 260),
        'disabled_msg' => mb_substr(trim((string)($parsed['disabled_msg'] ?? $defaults['disabled_msg'])), 0, 260) ?: $defaults['disabled_msg'],
        'sub_url' => trim((string)($parsed['sub_url'] ?? '')),
        'links' => $links,
        'updated_at' => (int)($parsed['updated_at'] ?? 0),
    ];
}

function freeSaveSettings(array $settings): void {
    $path = freeSettingsPath();
    $tmp = $path . '.tmp';
    $payload = [
        'enabled' => !empty($settings['enabled']),
        'title' => mb_substr(trim((string)($settings['title'] ?? 'اشتراک رایگان')) ?: 'اشتراک رایگان', 0, 80),
        'notice' => mb_substr(trim((string)($settings['notice'] ?? '')), 0, 260),
        'disabled_msg' => mb_substr(trim((string)($settings['disabled_msg'] ?? 'بخش رایگان در حال حاضر غیرفعال است.')), 0, 260),
        'sub_url' => trim((string)($settings['sub_url'] ?? '')),
        'links' => array_values(freeNormalizeLinks(implode("\n", array_map('strval', (array)($settings['links'] ?? []))))),
        'updated_at' => time(),
    ];
    $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
        throw new RuntimeException('امکان ذخیره تنظیمات بخش رایگان روی هاست وجود ندارد (دسترسی پوشه data را بررسی کنید).');
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) {
        if (!@copy($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('جایگزینی فایل free_settings.json انجام نشد.');
        }
        @chmod($path, 0600);
        @unlink($tmp);
    }
    freeClearCache();

    // Best-effort sync to ap_features if table exists
    try {
        if (function_exists('db')) {
            db()->prepare(
                'INSERT INTO ap_features (feature, enabled) VALUES (?, ?) ' .
                'ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)'
            )->execute(['free_tier', $payload['enabled'] ? 1 : 0]);
        }
    } catch (Throwable $ignored) {}
}

function freeClearCache(): void {
    $cache = freeCachePath();
    if (is_file($cache)) {
        @unlink($cache);
    }
}

function freeNormalizeLinks(string $rawBody): array {
    $text = trim($rawBody);
    if ($text === '') {
        return [];
    }
    if (strpos($text, '://') === false) {
        $decoded = base64_decode(strtr(preg_replace('/\s+/', '', $text), '-_', '+/'), true);
        if (is_string($decoded) && strpos($decoded, '://') !== false) {
            $text = $decoded;
        }
    }
    $out = [];
    $seen = [];
    $parts = preg_split('/\R/', $text);
    if (!is_array($parts)) {
        return [];
    }
    foreach ($parts as $line) {
        $line = trim($line);
        if ($line === '' || strlen($line) > 8192) {
            continue;
        }
        if (!preg_match('~^(vless|vmess)://~i', $line)) {
            continue;
        }
        if (isset($seen[$line])) {
            continue;
        }
        $seen[$line] = true;
        $out[] = $line;
        if (count($out) >= 20) {
            break;
        }
    }
    return $out;
}

function freeIsSafePublicHttpsUrl(string $url): bool {
    if ($url === '' || strlen($url) > 1024 || preg_match('/[\x00-\x20]/', $url)) {
        return false;
    }
    $u = parse_url($url);
    if (!is_array($u) || strtolower((string)($u['scheme'] ?? '')) !== 'https') {
        return false;
    }
    if (isset($u['user']) || isset($u['pass'])) {
        return false;
    }
    $host = strtolower(trim((string)($u['host'] ?? '')));
    if ($host === '' || $host === 'localhost' || substr($host, -6) === '.local') {
        return false;
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
    }
    return true;
}

function freeFetchRemoteLinks(string $url, bool $forceRefresh = false): array {
    if (!freeIsSafePublicHttpsUrl($url)) {
        return [];
    }
    $cacheFile = freeCachePath();
    if (!$forceRefresh && is_file($cacheFile)) {
        $cRaw = @file_get_contents($cacheFile);
        $cData = is_string($cRaw) ? json_decode($cRaw, true) : null;
        if (
            is_array($cData) &&
            ($cData['url'] ?? '') === $url &&
            (int)($cData['ts'] ?? 0) > (time() - 180) &&
            isset($cData['links']) && is_array($cData['links'])
        ) {
            return $cData['links'];
        }
    }

    $ch = curl_init($url);
    if (!$ch) {
        return [];
    }
    $body = '';
    curl_setopt_array($ch, [
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'AsamPing/3',
        CURLOPT_WRITEFUNCTION => static function ($ch, $part) use (&$body) {
            if (strlen($body) + strlen($part) > 524288) {
                return 0;
            }
            $body .= $part;
            return strlen($part);
        },
    ]);
    $ok = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$ok || $code !== 200) {
        return [];
    }
    $links = freeNormalizeLinks($body);
    if ($links) {
        $tmp = $cacheFile . '.tmp';
        @file_put_contents($tmp, json_encode(['url' => $url, 'ts' => time(), 'links' => $links], JSON_UNESCAPED_SLASHES), LOCK_EX);
        @chmod($tmp, 0600);
        @rename($tmp, $cacheFile);
    }
    return $links;
}

function freeGetActiveLinks(bool $forceRefresh = false): array {
    $s = freeLoadSettings();
    $combined = [];
    $seen = [];
    foreach ($s['links'] as $l) {
        if (!isset($seen[$l])) {
            $seen[$l] = true;
            $combined[] = $l;
        }
    }
    if ($s['sub_url'] !== '' && count($combined) < 20) {
        foreach (freeFetchRemoteLinks($s['sub_url'], $forceRefresh) as $l) {
            if (!isset($seen[$l])) {
                $seen[$l] = true;
                $combined[] = $l;
                if (count($combined) >= 20) {
                    break;
                }
            }
        }
    }
    return $combined;
}
