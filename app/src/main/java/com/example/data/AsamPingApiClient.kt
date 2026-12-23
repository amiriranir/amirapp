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
    data class Unauthorized(val httpCode: Int) : ApiResult<Nothing>()
    data class IncompatibleConfig(val message: String?) : ApiResult<Nothing>()
    data class ServerError(val httpCode: Int, val message: String?) : ApiResult<Nothing>()
    data class NetworkError(val isTimeout: Boolean, val isTlsError: Boolean) : ApiResult<Nothing>()
    data class InvalidResponse(val reason: String) : ApiResult<Nothing>()
}

data class ExchangeResponse(val token: String)

data class ServicesResponse(
    val service: SubscriptionInfo,
    val notice: String,
)

data class ConnectResponse(
    val service: SubscriptionInfo,
    val notice: String,
    val links: List<String>,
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
                        ApiResult.Success(ExchangeResponse(token = token))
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
        val url = "${AsamPingEndpoints.MOBILE_API_URL}?action=services"
        val startNanos = System.nanoTime()
        val request = Request.Builder()
            .url(url)
            .head()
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

                if (code == 401 || code == 403) {
                    return@withContext ApiResult.Unauthorized(code)
                }
                if (code == 422) {
                    val msg = runCatching {
                        JSONObject(rawBody).optString("error").ifBlank { null }
                    }.getOrNull()
                    return@withContext ApiResult.IncompatibleConfig(msg)
                }
                if (code in 300..399) {
                    return@withContext ApiResult.InvalidResponse("redirect_blocked")
                }
                if (code !in 200..299) {
                    val msg = runCatching {
                        val j = JSONObject(rawBody)
                        j.optString("error").ifBlank { j.optString("message").ifBlank { null } }
                    }.getOrNull()
                    return@withContext ApiResult.ServerError(code, msg)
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
        return SubscriptionInfo(
            id = obj.optString("id", "").trim(),
            active = obj.optBoolean("active", false),
            days = obj.optInt("days", 0),
            limitBytes = obj.optLong("limit", 0L).coerceAtLeast(0L),
            usedBytes = obj.optLong("used", 0L).coerceAtLeast(0L),
            notice = notice,
            accountName = obj.optString("name").takeIf { it.isNotBlank() && it != "null" },
            startDate = obj.optString("start_date").takeIf { it.isNotBlank() && it != "null" },
            endDate = obj.optString("end_date").takeIf { it.isNotBlank() && it != "null" },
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
