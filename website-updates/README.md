# راهنمای کامل آپدیت سایت آسام پینگ (هماهنگ با AsamPing Pro v0.3)

این پوشه شامل نسخهٔ کامل، اصلاح‌شده و ارتقایافتهٔ فایل‌های وب‌سایت متصل به اپلیکیشن **AsamPing Pro** است (بدون دست زدن به `config.php` یا پسوردها).

## فهرست فایل‌ها

1. **`upgrade_mobile_fix.sql`** — یک‌بار در phpMyAdmin اجرا کنید (کاملاً امن و تکرارپذیر):
   - حذف خودکار قید قدیمی `UNIQUE KEY(service_id)` از جدول `ap_purchase_devices`
   - افزودن ستون‌های `device_os` و `app_version` در صورت نبودن
   - فعال‌سازی فلگ‌های `app_activation`, `app_devices`, `app_device_rename`, `app_notice`, `device_remove`
   - پاک‌سازی کدهای منقضی و مصرف‌نشده

2. **`mobile_api.php`** — جایگزین `asamping/mobile_api.php`:
   - حفظ تمام اکشن‌های قبلی (`exchange`, `me`, `messages`, `read_message`, `settings`, `rename_device`, `devices`, `revoke`, `services`, `connect`)
   - اکشن‌های جدید: `revoke_device` (حذف دستگاه دیگر با کنترل مالکیت)، `ping` (تست سلامت و زمان سرور)، `version` (بررسی آپدیت اپ)
   - رفع باگ سوختن کد در صورت پر بودن ظرفیت و تفکیک دقیق خطاها (`code_not_found`, `code_already_used`, `code_expired`, `capacity_full`, `invalid_code`, `disabled`, `rate_limited`, `schema_upgrade_required`)
   - محدودیت نرخ درخواست (Rate Limit) روی `exchange` و ارسال ظرفیت واقعی (`allowed_users`, `active_devices`) و نام کاربری (`name`) در پاسخ سرویس

3. **`mobile.php`** — جایگزین `asamping/mobile.php`:
   - اصلاح مهم QR Code برای سازگاری با `window.APQRCode` موجود در `qr-local.js` سایت
   - استفاده از نشست امن `webSessionStart()` و CSRF و Rate Limit روی صدور کد
   - انتخاب مستقیم سرویس بدون ریدایرکت اجباری
   - اعتبار ۳۰ دقیقه‌ای کد + تایمر زنده + کپی یک‌کلیک + دیپ‌لینک `asamping://activate?code=...`
   - نوار ظرفیت دستگاه‌ها + نمایش OS/نسخه + دکمهٔ لغو دسترسی دستگاه مستقیم از سایت (در صورت فعال بودن `device_remove`)

4. **`app_admin.php`** — جایگزین `asamping/app_admin.php`:
   - کنترل‌پنل نئونی مدیریت اپلیکیشن با کارت‌های آماری زنده (دستگاه‌های فعال، آنلاین ۲۴ ساعت، کدهای منتظر، لغوشده)
   - جستجو در دستگاه‌ها بر اساس نام کاربری، کد سرویس و نام دستگاه
   - نمایش سیستم‌عامل و نسخهٔ اپ + لغو دسترسی + پاک‌سازی یک‌کلیک کدهای منقضی
   - دسترسی سریع به `feature_admin.php`، `messages47.php`، `unlimited_admin.php` و `status.php`

5. **`app_download.php`** — فایل جدید در پوشه `asamping/`:
   - صفحهٔ اختصاصی دانلود و معرفی **AsamPing Pro** هم‌تم با اپلیکیشن
   - خواندن خودکار نسخه و تغییرات از `version.json`، نمایش حجم و هش `SHA-256` فایل `Asamping.apk`
   - نشانگر زندهٔ سلامت و پینگ API + ویژگی‌ها + سوالات متداول

6. **`status.php`** — فایل جدید در پوشه `asamping/`:
   - صفحهٔ زندهٔ وضعیت زیرساخت (HTTPS، دیتابیس، جداول دستگاه‌ها، وضعیت فعال‌سازی، موجود بودن APK، نسخهٔ فعلی)
   - تست زندهٔ زمان پاسخ API از مرورگر کاربر (بدون افشای هیچ اطلاعات محرمانه‌ای)

7. **`app_card.php`** — جایگزین `asamping/app_card.php`:
   - کارت سرویس هم‌شکل با تم بنفش نئونی اپ با لینک اشتراک، QR (`ap-qr.js`) و دکمه‌های مستقیم به `mobile.php`، `app_download.php` و `status.php`

8. **`version.json`** — جایگزین `asamping/version.json` برای نسخهٔ `0.3 (3)`.

## ترتیب نصب روی هاست
1. از دیتابیس و فایل‌های فعلی بکاپ بگیرید.
2. `upgrade_mobile_fix.sql` را یک‌بار در phpMyAdmin اجرا کنید.
3. فایل‌های این پوشه (به‌جز `README.md` و `.sql`) را داخل پوشه `asamping/` هاست آپلود و جایگزین کنید. **به `config.php` دست نزنید.**
4. برای امنیت: مخزن `amiriranir/asampingS` را حتماً **Private** کنید و رمزهای دیتابیس و API را عوض کنید.
