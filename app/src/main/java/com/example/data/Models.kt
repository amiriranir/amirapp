package com.example.data

enum class AppLanguage(val code: String, val isRtl: Boolean) {
    FA("fa", true),
    EN("en", false),
}

enum class AppRoute {
    HOME,
    SERVERS,
    SUBSCRIPTION,
    DEVICES,
    SETTINGS,
    ACCESS_SELECTION,
    ACTIVATION,
    DIAGNOSTICS,
}

enum class ServerTab {
    PREMIUM,
    FREE,
}

enum class VpnProtocol(val label: String) {
    VLESS("VLESS"),
    VMESS("VMess"),
}

enum class TransportType(val raw: String, val label: String) {
    TCP("tcp", "TCP"),
    RAW("raw", "RAW"),
    WS("ws", "WebSocket"),
    GRPC("grpc", "gRPC"),
    XHTTP("xhttp", "XHTTP"),
}

enum class SecurityType(val raw: String, val label: String) {
    NONE("none", "None"),
    TLS("tls", "TLS"),
    REALITY("reality", "REALITY"),
}

enum class VpnConnectionState {
    DISCONNECTED,
    CONNECTING,
    CONNECTED,
    DISCONNECTING,
    FAILED,
}

enum class CountryHint(val code: String, val faName: String, val enName: String) {
    TURKEY("TR", "ترکیه", "Turkey"),
    GERMANY("DE", "آلمان", "Germany"),
    FRANCE("FR", "فرانسه", "France"),
    NETHERLANDS("NL", "هلند", "Netherlands"),
    SINGAPORE("SG", "سنگاپور", "Singapore"),
    UK("GB", "انگلستان", "United Kingdom"),
    USA("US", "آمریکا", "United States"),
    FINLAND("FI", "فنلاند", "Finland"),
    UAE("AE", "امارات", "UAE"),
    SWEDEN("SE", "سوئد", "Sweden"),
}

data class SubscriptionInfo(
    val id: String,
    val active: Boolean,
    val days: Int,
    val limitBytes: Long,
    val usedBytes: Long,
    val notice: String = "",
    val accountName: String? = null,
    val startDate: String? = null,
    val endDate: String? = null,
    val allowedUsers: Int? = null,
    val activeDevices: Int? = null,
) {
    val isUnlimitedDuration: Boolean get() = days < 0
    val isUnlimitedTraffic: Boolean get() = limitBytes <= 0L
    val remainingBytes: Long get() = if (isUnlimitedTraffic) -1L else (limitBytes - usedBytes).coerceAtLeast(0L)
    val usageFraction: Float
        get() = if (isUnlimitedTraffic || limitBytes == 0L) 0f
        else (usedBytes.toFloat() / limitBytes.toFloat()).coerceIn(0f, 1f)

    fun renewalUrl(): String {
        val encodedId = java.net.URLEncoder.encode(id, Charsets.UTF_8.name())
        return "https://asamping.ir/asamping/dashboard.php?tab=services&sid=$encodedId"
    }

    companion object {
        const val BYTES_PER_GB = 1_073_741_824.0
        const val BYTES_PER_MB = 1_048_576.0
    }
}

data class ParsedVpnConfig(
    val id: String,
    val displayName: String,
    val protocol: VpnProtocol,
    val address: String,
    val port: Int,
    val uuid: String,
    val encryption: String = "none",
    val flow: String = "",
    val alterId: Int = 0,
    val vmessSecurity: String = "auto",
    val transport: TransportType = TransportType.TCP,
    val wsPath: String = "",
    val wsHost: String = "",
    val grpcServiceName: String = "",
    val xhttpMode: String = "",
    val xhttpExtra: String = "",
    val security: SecurityType = SecurityType.NONE,
    val sni: String = "",
    val fingerprint: String = "",
    val realityPublicKey: String = "",
    val realityShortId: String = "",
    val realitySpiderX: String = "",
    val countryHint: CountryHint? = null,
    val xrayJson: String,
)

data class ServerProbeResult(
    val latencyMs: Int? = null,
    val reachable: Boolean = false,
    val probing: Boolean = false,
)

data class VpnServerItem(
    val config: ParsedVpnConfig,
    val probe: ServerProbeResult = ServerProbeResult(),
)

data class ConnectionTelemetry(
    val state: VpnConnectionState = VpnConnectionState.DISCONNECTED,
    val durationSeconds: Long = 0L,
    val connectedPingMs: Int? = null,
    val downloadMbps: Double? = null,
    val uploadMbps: Double? = null,
    val errorMessage: String? = null,
    val engineAvailable: Boolean = false,
    val activeServerId: String? = null,
    val activeServerLabel: String? = null,
)

enum class SpeedTestPhase {
    IDLE,
    PROBING_LATENCY,
    TESTING_DOWNLOAD,
    TESTING_UPLOAD,
    COMPLETED,
    CANCELLED,
    ERROR,
}

enum class SpeedTestProfile(val downloadBytes: Long, val uploadBytes: Int, val labelFa: String, val labelEn: String) {
    DATA_SAVER(2_000_000L, 512 * 1024, "کم‌مصرف · \u200E2 MB", "Saver · 2 MB"),
    STANDARD(8_000_000L, 2 * 1024 * 1024, "استاندارد · \u200E8 MB", "Standard · 8 MB"),
}

enum class NetworkPathType {
    VPN_TUNNEL,
    WIFI,
    CELLULAR,
    ETHERNET,
    OTHER,
    OFFLINE,
}

data class ThroughputSample(
    val elapsedFraction: Float,
    val mbps: Double,
)

data class SpeedTestResult(
    val timestampMillis: Long,
    val latencyMs: Int?,
    val jitterMs: Int?,
    val minLatencyMs: Int?,
    val maxLatencyMs: Int?,
    val downloadMbps: Double?,
    val uploadMbps: Double?,
    val bytesUsed: Long,
    val pathType: NetworkPathType,
    val endpointHost: String,
    val profile: SpeedTestProfile,
)

data class BackendHealthResult(
    val checked: Boolean = false,
    val checking: Boolean = false,
    val reachable: Boolean = false,
    val statusCode: Int? = null,
    val rttMs: Int? = null,
    val error: String? = null,
)

data class SpeedTestUiState(
    val phase: SpeedTestPhase = SpeedTestPhase.IDLE,
    val profile: SpeedTestProfile = SpeedTestProfile.STANDARD,
    val networkPath: NetworkPathType = NetworkPathType.OFFLINE,
    val isVpnTransportActive: Boolean = false,
    val liveGaugeMbps: Double = 0.0,
    val phaseProgress: Float = 0f,
    val latencyMs: Int? = null,
    val jitterMs: Int? = null,
    val minLatencyMs: Int? = null,
    val maxLatencyMs: Int? = null,
    val downloadMbps: Double? = null,
    val uploadMbps: Double? = null,
    val downloadSamples: List<ThroughputSample> = emptyList(),
    val uploadSamples: List<ThroughputSample> = emptyList(),
    val bytesTransferred: Long = 0L,
    val activeEndpointLabel: String = "—",
    val errorMessage: String? = null,
    val lastResult: SpeedTestResult? = null,
    val backendHealth: BackendHealthResult = BackendHealthResult(),
)

data class AuthorizedDeviceItem(
    val id: String,
    val name: String,
    val platform: String,
    val lastSeen: String? = null,
    val expiresAt: String? = null,
    val appVersion: String? = null,
    val isCurrent: Boolean = false,
)

data class UserAccountInfo(
    val username: String,
    val balance: Long,
    val isReseller: Boolean = false,
)

data class ServerMessageItem(
    val id: Long,
    val title: String,
    val body: String,
    val kind: String = "normal",
    val seen: Boolean = false,
)

data class AppUpdateInfo(
    val name: String,
    val version: String,
    val versionCode: Int,
    val buildDate: String = "",
    val notes: String = "",
    val downloadUrl: String = AsamPingEndpoints.DOWNLOAD_PAGE_URL,
    val minSupportedCode: Int = 1,
    val sha256: String? = null,
    val sizeBytes: Long = 0L,
)

data class AppUpdateState(
    val checking: Boolean = false,
    val checked: Boolean = false,
    val updateAvailable: Boolean = false,
    val forceUpdate: Boolean = false,
    val info: AppUpdateInfo? = null,
    val error: String? = null,
    val downloading: Boolean = false,
    val downloadedBytes: Long = 0L,
    val totalBytes: Long = 0L,
    val downloadedApkPath: String? = null,
    val needsInstallPermission: Boolean = false,
) {
    val downloadFraction: Float
        get() = if (totalBytes > 0L) (downloadedBytes.toFloat() / totalBytes.toFloat()).coerceIn(0f, 1f) else 0f
}

data class FreeTierStatus(
    val checked: Boolean = false,
    val enabled: Boolean = false,
    val title: String = "",
    val notice: String = "",
    val disabledMessage: String = "",
    val serverCount: Int = 0,
)

data class FreeConnectResponse(
    val notice: String = "",
    val links: List<String> = emptyList(),
)

sealed interface DeviceManagementProvider {
    val supportsRemoteList: Boolean
    val supportsRemoteRevoke: Boolean
}

object BackendDeviceManagementProvider : DeviceManagementProvider {
    override val supportsRemoteList: Boolean = true
    override val supportsRemoteRevoke: Boolean = true
}

object AsamPingEndpoints {
    const val BASE_URL = "https://asamping.ir/asamping/"
    const val MOBILE_API_URL = "https://asamping.ir/asamping/mobile_api.php"
    const val ACTIVATION_PAGE_URL = "https://asamping.ir/asamping/mobile.php"
    const val DOWNLOAD_PAGE_URL = "https://asamping.ir/asamping/app_download.php"
    const val OFFICIAL_SITE_URL = "https://asamping.ir"
    const val DELAY_CHECK_URL = "https://www.gstatic.com/generate_204"
    const val DELAY_FALLBACK_URL = "https://cp.cloudflare.com/generate_204"
    const val SPEED_DOWNLOAD_PRIMARY = "https://speed.cloudflare.com/__down?bytes="
    const val SPEED_DOWNLOAD_FALLBACK = "https://proof.ovh.net/files/10Mb.dat"
    const val SPEED_UPLOAD_PRIMARY = "https://speed.cloudflare.com/__up"
}
