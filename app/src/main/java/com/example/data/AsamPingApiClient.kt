package com.example.data

import android.os.Build
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.io.IOException
import java.net.SocketTimeoutException
import java.net.UnknownHostException
import java.util.concurrent.TimeUnit
import javax.net.ssl.SSLException

sealed class ApiResult<out T> {
    data class Success<T>(val data: T) : ApiResult<T>()
    data class Unauthorized(val httpCode: Int, val errorCode: String? = null) : ApiResult<Nothing>()
    data class IncompatibleConfig(val message: String?) : ApiResult<Nothing>()
    data class ServerError(val httpCode: Int, val message: String?) : ApiResult<Nothing>()
    data class NetworkError(val isTimeout: Boolean, val isTlsError: Boolean) : ApiResult<Nothing>()
    data class InvalidResponse(val reason: String) : ApiResult<Nothing>()
}

data class ExchangeResponse(val token: String, val username: String? = null)

data class ServicesResponse(
    val service: SubscriptionInfo,
    val notice: String,
)

data class ConnectResponse(
    val service: SubscriptionInfo,
    val notice: String,
    val links: List<String>,
)

data class DevicesListResponse(
    val devices: List<AuthorizedDeviceItem>,
    val capacity: Int,
    val canRemove: Boolean,
    val canRename: Boolean,
)

class AsamPingApiClient {
    private val jsonMediaType = "application/json; charset=utf-8".toMediaType()

    private val client: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(10, TimeUnit.SECONDS)
        .readTimeout(40, TimeUnit.SECONDS)
        .writeTimeout(15, TimeUnit.SECONDS)
        .followRedirects(false)
        .followSslRedirects(false)
        .retryOnConnectionFailure(false)
        .build()

    suspend fun exchangeActivationCode(code: String): ApiResult<ExchangeResponse> {
        val deviceName = buildDeviceName()
        val body = JSONObject().apply {
            put("code", code)
            put("device_name", deviceName)
            put("device_os", "Android ${Build.VERSION.RELEASE} (API ${Build.VERSION.SDK_INT})")
            put("app_version", com.example.BuildConfig.VERSION_NAME)
        }
        return when (val res = postJson("exchange", body, token = null)) {
            is ApiResult.Success -> {
                val json = res.data
                if (!json.optBoolean("ok", false)) {
                    ApiResult.ServerError(200, json.optString("error").ifBlank { json.optString("message").ifBlank { null } })
                } else {
                    val token = json.optString("token", "").trim()
                    if (token.isEmpty()) {
                        ApiResult.InvalidResponse("missing_token")
                    } else {
                        val username = json.optJSONObject("user")?.optString("username")?.takeIf { it.isNotBlank() }
                        ApiResult.Success(ExchangeResponse(token = token, username = username))
                    }
                }
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun fetchMe(token: String): ApiResult<UserAccountInfo> {
        return when (val res = postJson("me", JSONObject(), token)) {
            is ApiResult.Success -> {
                val u = res.data.optJSONObject("user") ?: return ApiResult.InvalidResponse("missing_user")
                ApiResult.Success(
                    UserAccountInfo(
                        username = u.optString("username", ""),
                        balance = u.optLong("balance", 0L),
                        isReseller = u.optBoolean("is_rep", false),
                    ),
                )
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun fetchDevices(token: String): ApiResult<DevicesListResponse> {
        return when (val res = postJson("devices", JSONObject(), token)) {
            is ApiResult.Success -> {
                val json = res.data
                if (!json.optBoolean("ok", false)) {
                    ApiResult.ServerError(200, json.optString("error").ifBlank { null })
                } else {
                    val arr = json.optJSONArray("devices") ?: JSONArray()
                    val list = buildList {
                        for (i in 0 until arr.length()) {
                            val obj = arr.optJSONObject(i) ?: continue
                            add(
                                AuthorizedDeviceItem(
                                    id = obj.optString("id", obj.optLong("id", 0L).toString()),
                                    name = obj.optString("device_name", "Mobile device"),
                                    platform = obj.optString("device_os", "").ifBlank { "Android" },
                                    lastSeen = obj.optString("last_seen_at").takeIf { it.isNotBlank() && it != "null" },
                                    expiresAt = obj.optString("expires_at").takeIf { it.isNotBlank() && it != "null" },
                                    appVersion = obj.optString("app_version").takeIf { it.isNotBlank() && it != "null" },
                                    isCurrent = obj.optBoolean("is_current", false),
                                ),
                            )
                        }
                    }
                    ApiResult.Success(
                        DevicesListResponse(
                            devices = list,
                            capacity = json.optInt("capacity", list.size.coerceAtLeast(1)),
                            canRemove = json.optBoolean("can_remove", false),
                            canRename = json.optBoolean("can_rename", true),
                        ),
                    )
                }
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun renameCurrentDevice(token: String, newName: String): ApiResult<Unit> {
        val body = JSONObject().put("name", newName.trim().take(120))
        return when (val res = postJson("rename_device", body, token)) {
            is ApiResult.Success -> {
                if (res.data.optBoolean("ok", false)) ApiResult.Success(Unit)
                else ApiResult.ServerError(200, res.data.optString("error").ifBlank { null })
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun revokeDeviceById(token: String, deviceId: Long): ApiResult<Boolean> {
        val body = JSONObject().put("device_id", deviceId)
        return when (val res = postJson("revoke_device", body, token)) {
            is ApiResult.Success -> {
                if (res.data.optBoolean("ok", false)) {
                    ApiResult.Success(res.data.optBoolean("revoked_current", false))
                } else {
                    ApiResult.ServerError(200, res.data.optString("error").ifBlank { null })
                }
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun fetchMessages(token: String): ApiResult<List<ServerMessageItem>> {
        return when (val res = postJson("messages", JSONObject(), token)) {
            is ApiResult.Success -> {
                val arr = res.data.optJSONArray("messages") ?: JSONArray()
                val items = buildList {
                    for (i in 0 until arr.length()) {
                        val obj = arr.optJSONObject(i) ?: continue
                        add(
                            ServerMessageItem(
                                id = obj.optLong("id", 0L),
                                title = obj.optString("title", ""),
                                body = obj.optString("body", ""),
                                kind = obj.optString("kind", "normal"),
                                seen = obj.optInt("seen", 0) == 1 || obj.optBoolean("seen", false),
                            ),
                        )
                    }
                }
                ApiResult.Success(items)
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun markMessageRead(token: String, id: Long): ApiResult<Unit> {
        return when (val res = postJson("read_message", JSONObject().put("id", id), token)) {
            is ApiResult.Success -> ApiResult.Success(Unit)
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun fetchServices(token: String): ApiResult<ServicesResponse> {
        return when (val res = postJson("services", JSONObject(), token)) {
            is ApiResult.Success -> {
                val json = res.data
                if (!json.optBoolean("ok", false)) {
                    ApiResult.ServerError(200, json.optString("error").ifBlank { json.optString("message").ifBlank { null } })
                } else {
                    val notice = json.optString("notice", "").trim()
                    val serviceObj = json.optJSONObject("service")
                        ?: return ApiResult.InvalidResponse("missing_service")
                    ApiResult.Success(ServicesResponse(parseSubscription(serviceObj, notice), notice))
                }
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun fetchConnectConfigs(token: String): ApiResult<ConnectResponse> {
        return when (val res = postJson("connect", JSONObject(), token)) {
            is ApiResult.Success -> {
                val json = res.data
                if (!json.optBoolean("ok", false)) {
                    ApiResult.ServerError(200, json.optString("error").ifBlank { json.optString("message").ifBlank { null } })
                } else {
                    val notice = json.optString("notice", "").trim()
                    val serviceObj = json.optJSONObject("service")
                        ?: return ApiResult.InvalidResponse("missing_service")
                    val linksArray: JSONArray = json.optJSONArray("links") ?: JSONArray()
                    val links = buildList {
                        for (i in 0 until linksArray.length()) {
                            val link = linksArray.optString(i, "").trim()
                            if (link.startsWith("vless://", ignoreCase = true) ||
                                link.startsWith("vmess://", ignoreCase = true)
                            ) {
                                add(link)
                            }
                        }
                    }
                    ApiResult.Success(
                        ConnectResponse(
                            service = parseSubscription(serviceObj, notice),
                            notice = notice,
                            links = links,
                        ),
                    )
                }
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun revokeSession(token: String): ApiResult<Unit> {
        return when (val res = postJson("revoke", JSONObject(), token)) {
            is ApiResult.Success -> {
                if (res.data.optBoolean("ok", true)) ApiResult.Success(Unit)
                else ApiResult.ServerError(200, res.data.optString("message").ifBlank { null })
            }
            is ApiResult.Unauthorized -> ApiResult.Success(Unit)
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun checkHealth(): BackendHealthResult = withContext(Dispatchers.IO) {
        val url = "${AsamPingEndpoints.MOBILE_API_URL}?action=ping"
        val startNanos = System.nanoTime()
        val request = Request.Builder()
            .url(url)
            .post("{}".toRequestBody(jsonMediaType))
            .header("Content-Type", "application/json")
            .header("Accept", "application/json")
            .build()
        try {
            client.newCall(request).execute().use { response ->
                val rtt = ((System.nanoTime() - startNanos) / 1_000_000L).toInt().coerceAtLeast(1)
                BackendHealthResult(
                    checked = true,
                    checking = false,
                    reachable = response.code in 200..499,
                    statusCode = response.code,
                    rttMs = rtt,
                )
            }
        } catch (e: Exception) {
            BackendHealthResult(
                checked = true,
                checking = false,
                reachable = false,
                error = e.javaClass.simpleName,
            )
        }
    }

    suspend fun checkAppUpdate(): ApiResult<AppUpdateInfo> {
        return when (val res = postJson("version", JSONObject(), token = null)) {
            is ApiResult.Success -> {
                val obj = res.data.optJSONObject("app") ?: return ApiResult.InvalidResponse("missing_app")
                val rawUrl = obj.optString("download_url", "").trim()
                val safeUrl = if (rawUrl.startsWith("https://")) rawUrl else AsamPingEndpoints.DOWNLOAD_PAGE_URL
                ApiResult.Success(
                    AppUpdateInfo(
                        name = obj.optString("name", "AsamPing").ifBlank { "AsamPing" },
                        version = obj.optString("version", com.example.BuildConfig.VERSION_NAME),
                        versionCode = obj.optInt("version_code", com.example.BuildConfig.VERSION_CODE),
                        buildDate = obj.optString("build_date", ""),
                        notes = obj.optString("notes", ""),
                        downloadUrl = safeUrl,
                        minSupportedCode = obj.optInt("min_supported_code", 1),
                        sha256 = obj.optString("sha256", "").trim().takeIf { it.length == 64 },
                        sizeBytes = obj.optLong("size_bytes", 0L).coerceAtLeast(0L),
                    ),
                )
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun fetchFreeStatus(): ApiResult<FreeTierStatus> {
        return when (val res = postJson("free_status", JSONObject(), token = null)) {
            is ApiResult.Success -> {
                val json = res.data
                ApiResult.Success(
                    FreeTierStatus(
                        checked = true,
                        enabled = json.optBoolean("enabled", false),
                        title = json.optString("title", "").trim(),
                        notice = json.optString("notice", "").trim(),
                        disabledMessage = json.optString("disabled_msg", "").trim(),
                        serverCount = json.optInt("server_count", 0).coerceAtLeast(0),
                    ),
                )
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    suspend fun fetchFreeLinks(): ApiResult<FreeConnectResponse> {
        return when (val res = postJson("free_connect", JSONObject(), token = null)) {
            is ApiResult.Success -> {
                val json = res.data
                if (!json.optBoolean("ok", false)) {
                    ApiResult.ServerError(
                        200,
                        json.optString("message").ifBlank { json.optString("error").ifBlank { null } },
                    )
                } else {
                    val notice = json.optString("notice", "").trim()
                    val linksArray: JSONArray = json.optJSONArray("links") ?: JSONArray()
                    val links = buildList {
                        for (i in 0 until linksArray.length()) {
                            val link = linksArray.optString(i, "").trim()
                            if (link.startsWith("vless://", ignoreCase = true) ||
                                link.startsWith("vmess://", ignoreCase = true)
                            ) {
                                add(link)
                            }
                        }
                    }
                    ApiResult.Success(FreeConnectResponse(notice = notice, links = links))
                }
            }
            is ApiResult.Unauthorized -> res
            is ApiResult.IncompatibleConfig -> res
            is ApiResult.ServerError -> res
            is ApiResult.NetworkError -> res
            is ApiResult.InvalidResponse -> res
        }
    }

    private suspend fun postJson(
        action: String,
        payload: JSONObject,
        token: String?,
    ): ApiResult<JSONObject> = withContext(Dispatchers.IO) {
        val url = "${AsamPingEndpoints.MOBILE_API_URL}?action=$action"
        if (!url.startsWith("https://")) {
            return@withContext ApiResult.InvalidResponse("https_required")
        }

        val builder = Request.Builder()
            .url(url)
            .post(payload.toString().toRequestBody(jsonMediaType))
            .header("Content-Type", "application/json")
            .header("Accept", "application/json")

        if (!token.isNullOrBlank()) {
            builder.header("Authorization", "Bearer $token")
        }

        try {
            client.newCall(builder.build()).execute().use { response ->
                val code = response.code
                val rawBody = readLimitedBody(response.body?.byteStream(), MAX_RESPONSE_BYTES)
                    ?: return@withContext ApiResult.InvalidResponse("response_too_large")

                val errCode = runCatching {
                    val obj = JSONObject(rawBody)
                    val base = obj.optString("error").ifBlank {
                        obj.optString("message").ifBlank { null }
                    }
                    if (base == "capacity_full") {
                        val cap = obj.optInt("capacity", 0)
                        val active = obj.optInt("active_count", cap)
                        if (cap > 0) "capacity_full:$active:$cap" else base
                    } else {
                        base
                    }
                }.getOrNull()

                if (code == 401 || code == 403) {
                    return@withContext ApiResult.Unauthorized(code, errCode)
                }
                if (code == 422) {
                    return@withContext ApiResult.IncompatibleConfig(errCode)
                }
                if (code in 300..399) {
                    return@withContext ApiResult.InvalidResponse("redirect_blocked")
                }
                if (code !in 200..299) {
                    return@withContext ApiResult.ServerError(code, errCode)
                }

                val json = runCatching { JSONObject(rawBody) }
                    .getOrElse { return@withContext ApiResult.InvalidResponse("invalid_json") }
                ApiResult.Success(json)
            }
        } catch (e: SocketTimeoutException) {
            ApiResult.NetworkError(isTimeout = true, isTlsError = false)
        } catch (e: SSLException) {
            ApiResult.NetworkError(isTimeout = false, isTlsError = true)
        } catch (e: UnknownHostException) {
            ApiResult.NetworkError(isTimeout = false, isTlsError = false)
        } catch (e: IOException) {
            ApiResult.NetworkError(isTimeout = false, isTlsError = false)
        }
    }

    private fun readLimitedBody(stream: java.io.InputStream?, maxBytes: Int): String? {
        if (stream == null) return ""
        val output = ByteArrayOutputStream()
        val buffer = ByteArray(8192)
        var total = 0
        while (true) {
            val read = stream.read(buffer)
            if (read == -1) break
            total += read
            if (total > maxBytes) return null
            output.write(buffer, 0, read)
        }
        return output.toString(Charsets.UTF_8.name())
    }

    private fun parseSubscription(obj: JSONObject, notice: String): SubscriptionInfo {
        val expireEpoch = obj.optLong("expire", 0L)
        val formattedEnd = if (expireEpoch > 0L) {
            runCatching {
                java.text.SimpleDateFormat("yyyy-MM-dd", java.util.Locale.US)
                    .format(java.util.Date(expireEpoch * 1000L))
            }.getOrNull()
        } else {
            obj.optString("end_date").takeIf { it.isNotBlank() && it != "null" }
        }
        return SubscriptionInfo(
            id = obj.optString("id", "").trim(),
            active = obj.optBoolean("active", false),
            days = obj.optInt("days", 0),
            limitBytes = obj.optLong("limit", 0L).coerceAtLeast(0L),
            usedBytes = obj.optLong("used", 0L).coerceAtLeast(0L),
            notice = notice,
            accountName = obj.optString("name").takeIf { it.isNotBlank() && it != "null" },
            startDate = obj.optString("start_date").takeIf { it.isNotBlank() && it != "null" },
            endDate = formattedEnd,
            allowedUsers = if (obj.has("allowed_users") && !obj.isNull("allowed_users")) obj.optInt("allowed_users") else null,
            activeDevices = if (obj.has("active_devices") && !obj.isNull("active_devices")) obj.optInt("active_devices") else null,
        )
    }

    companion object {
        private const val MAX_RESPONSE_BYTES = 262_144 // 256 KB

        fun buildDeviceName(): String {
            val manufacturer = (Build.MANUFACTURER ?: "Android").trim()
            val model = (Build.MODEL ?: "Device").trim()
            return if (model.startsWith(manufacturer, ignoreCase = true)) {
                model.take(80)
            } else {
                "$manufacturer $model".trim().take(80)
            }
        }
    }
}
