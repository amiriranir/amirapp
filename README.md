# AsamPing Pro (آسام پینگ) — Native Android VPN Client

## Identity
- **Application ID:** `org.asamping.pro`
- **Version:** `0.3` (`versionCode = 3`)
- **Primary Language:** Persian (`fa`, RTL) with secondary English (`en`, LTR)
- **Backend API:** `https://asamping.ir/asamping/mobile_api.php` (HTTPS POST JSON, `Authorization: Bearer`)
- **Minimum SDK:** 26 (Android 8.0)

## Key Features
1. **Home Screen:** Futuristic glowing Earth horizon backdrop, animated neon purple VPN power rings, real `TrafficStats` throughput & connected delay telemetry (`—` when unavailable), quick server & speed test pills.
2. **Access Selection & Activation:** Premium/Free access selection cards (honest free-endpoint availability notice) and 16-character hexadecimal activation code exchange (`[A-F0-9]{16}`) with clipboard paste and automatic uppercase normalization.
3. **Servers:** Segmented Premium/Free tabs, real backend configuration loading (`VLESS` & `VMess` over TCP/RAW/WS/gRPC with TLS/REALITY/None), bounded TCP latency probing (max 4 parallel workers, 1400ms connect / 2400ms overall timeout), and auto best-server selection.
4. **Subscription Details:** VIP crown card, active/inactive state, remaining days (`نامحدود` if negative), traffic usage bar (`1073741824` bytes/GB), conditional optional metadata fields, and URL-encoded renewal link.
5. **Devices & Settings:** Current Android manufacturer/model card, honest remote-device API status, FA/EN RTL/LTR language toggle, official website, about dialog, and session revocation confirmation.
6. **Dedicated Network Speed Test & Diagnostics:** Isolated OkHttpClient that measures real latency, jitter, download, and upload speeds against `gstatic.com` / `speed.cloudflare.com` (with `proof.ovh.net` download fallback) **without interrupting or modifying active VPN tunnels**. Includes Data-Saver (2MB) & Standard (8MB) profiles, live waveform chart, active transport badge (`VPN Tunnel` vs `Direct`), and `asamping.ir` / Xray Core health checks.

## Bundled Native Xray Core (`libv2ray.aar`)
`AndroidLibXrayLite v26.10.17` is bundled directly in `app/libs/libv2ray.aar` (never downloaded at runtime, Play Policy compliant) and wired to Xray Core's native TUN mode via `CoreController.startLoop(configJson, tunFd)`.

Build the debug APK:
```bash
./gradlew assembleDebug
```
Output: `app/build/outputs/apk/debug/app-debug.apk`

## Security Architecture
- **Token Storage:** Android Keystore (`AndroidKeyStore`, `AES/GCM/NoPadding`, random IV).
- **Network Hardening:** HTTPS-only (`network_security_config.xml`), standard system TLS validation, automatic redirects disabled, 256 KB response size cap, 10s connect / 40s read timeouts.
- **No Sensitive Logging:** Bearer tokens and raw VPN share links are never logged.
- **Backup Disabled:** `android:allowBackup="false"` with explicit backup/data-extraction exclusions.
