AsamPing 46 — incremental release based on 45
1. Back up files and database. Preserve config.php and existing data directory.
2. Requires prior migrations mobile.sql and upgrades 42–44. Verify ap_purchase_devices has nonunique service_id index (upgrade42). Import upgrade46.sql; it only inserts missing feature settings.
3. Replace site files. Existing APK is unchanged; do not advertise it as 4.6.
4. Feature admin: app activation, device listing, device rename and app notices. Global disable overrides per-user enable. Existing API token revocation remains available in app_admin.php.
5. Activation no longer deletes other device records. Capacity is 1 unless ap_unlimited has a seat count. Each code remains single-use; issue another code for each free slot. Admin can revoke API tokens; this does NOT revoke already exported VPN credentials. No VPN engine added.
6. Android: authenticated settings, notice, device rename, light/dark theme. Requires Android SDK 35, JDK 17, Gradle 8.9 and network access to resolve Android Gradle Plugin 8.7.3. No APK compiled.
7. Remaining: real VPN engine, free/premium server selection, full unlimited checkout, per-device VPN credential revocation, complete feature flags, advanced agents/discounts/RBAC/reporting, reference design fidelity and full integration testing.
8. Existing backup cron unchanged. Use actual host path to backup-cron.php hourly.
