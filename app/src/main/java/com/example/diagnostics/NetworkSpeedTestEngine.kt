package com.example.diagnostics

import android.content.Context
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import com.example.data.AsamPingEndpoints
import com.example.data.NetworkPathType
import com.example.data.SpeedTestPhase
import com.example.data.SpeedTestProfile
import com.example.data.SpeedTestResult
import com.example.data.ThroughputSample
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.currentCoroutineContext
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.withContext
import okhttp3.CacheControl
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okio.BufferedSink
import java.io.IOException
import java.util.concurrent.TimeUnit
import kotlin.math.abs
import kotlin.random.Random

data class SpeedTestProgressEvent(
    val phase: SpeedTestPhase,
    val liveGaugeMbps: Double = 0.0,
    val phaseProgress: Float = 0f,
    val latencyMs: Int? = null,
    val jitterMs: Int? = null,
    val minLatencyMs: Int? = null,
    val maxLatencyMs: Int? = null,
    val downloadMbps: Double? = null,
    val uploadMbps: Double? = null,
    val bytesTransferred: Long = 0L,
    val endpointHost: String = "—",
    val newDownloadSample: ThroughputSample? = null,
    val newUploadSample: ThroughputSample? = null,
)

/**
 * Isolated, VPN-safe network speed test engine.
 *
 * - Uses its own dedicated OkHttpClient (no shared pools with the backend API client).
 * - Never touches, stops, restarts, or rebinds AsamPingVpnService or its TUN interface.
 * - Uses bounded byte limits and strict duration caps so it never drains mobile quota.
 */
class NetworkSpeedTestEngine(private val context: Context) {

    private val client: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(6, TimeUnit.SECONDS)
        .readTimeout(12, TimeUnit.SECONDS)
        .writeTimeout(12, TimeUnit.SECONDS)
        .retryOnConnectionFailure(false)
        .followRedirects(false)
        .followSslRedirects(false)
        .build()

    fun detectNetworkPath(): NetworkPathType {
        val cm = context.getSystemService(ConnectivityManager::class.java) ?: return NetworkPathType.OFFLINE
        val network = cm.activeNetwork ?: return NetworkPathType.OFFLINE
        val caps = cm.getNetworkCapabilities(network) ?: return NetworkPathType.OFFLINE
        return when {
            caps.hasTransport(NetworkCapabilities.TRANSPORT_VPN) -> NetworkPathType.VPN_TUNNEL
            caps.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) -> NetworkPathType.WIFI
            caps.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR) -> NetworkPathType.CELLULAR
            caps.hasTransport(NetworkCapabilities.TRANSPORT_ETHERNET) -> NetworkPathType.ETHERNET
            else -> NetworkPathType.OTHER
        }
    }

    suspend fun runFullTest(
        profile: SpeedTestProfile,
        onProgress: (SpeedTestProgressEvent) -> Unit,
    ): SpeedTestResult = withContext(Dispatchers.IO) {
        val path = detectNetworkPath()
        if (path == NetworkPathType.OFFLINE) {
            throw IOException("NETWORK_OFFLINE")
        }

        var totalBytes = 0L

        // Phase 1: Latency & Jitter
        onProgress(
            SpeedTestProgressEvent(
                phase = SpeedTestPhase.PROBING_LATENCY,
                phaseProgress = 0.05f,
                endpointHost = "gstatic.com",
            ),
        )
        val latencyStats = measureLatencyAndJitter { idx, total, latestMs, host ->
            onProgress(
                SpeedTestProgressEvent(
                    phase = SpeedTestPhase.PROBING_LATENCY,
                    phaseProgress = ((idx + 1).toFloat() / total.toFloat()).coerceIn(0f, 1f),
                    latencyMs = latestMs,
                    endpointHost = host,
                ),
            )
        }

        onProgress(
            SpeedTestProgressEvent(
                phase = SpeedTestPhase.PROBING_LATENCY,
                phaseProgress = 1f,
                latencyMs = latencyStats.avgMs,
                jitterMs = latencyStats.jitterMs,
                minLatencyMs = latencyStats.minMs,
                maxLatencyMs = latencyStats.maxMs,
                endpointHost = latencyStats.host,
            ),
        )

        currentCoroutineContext().ensureActive()

        // Phase 2: Download speed
        val downloadOutcome = measureDownload(
            targetBytes = profile.downloadBytes,
            onUpdate = { progress, instantMbps, bytesSoFar, host, sample ->
                onProgress(
                    SpeedTestProgressEvent(
                        phase = SpeedTestPhase.TESTING_DOWNLOAD,
                        liveGaugeMbps = instantMbps,
                        phaseProgress = progress,
                        latencyMs = latencyStats.avgMs,
                        jitterMs = latencyStats.jitterMs,
                        minLatencyMs = latencyStats.minMs,
                        maxLatencyMs = latencyStats.maxMs,
                        downloadMbps = instantMbps,
                        bytesTransferred = totalBytes + bytesSoFar,
                        endpointHost = host,
                        newDownloadSample = sample,
                    ),
                )
            },
        )
        totalBytes += downloadOutcome.bytesRead

        currentCoroutineContext().ensureActive()

        // Phase 3: Upload speed
        val uploadOutcome = measureUpload(
            targetBytes = profile.uploadBytes,
            onUpdate = { progress, instantMbps, bytesSoFar, host, sample ->
                onProgress(
                    SpeedTestProgressEvent(
                        phase = SpeedTestPhase.TESTING_UPLOAD,
                        liveGaugeMbps = instantMbps,
                        phaseProgress = progress,
                        latencyMs = latencyStats.avgMs,
                        jitterMs = latencyStats.jitterMs,
                        minLatencyMs = latencyStats.minMs,
                        maxLatencyMs = latencyStats.maxMs,
                        downloadMbps = downloadOutcome.avgMbps,
                        uploadMbps = instantMbps,
                        bytesTransferred = totalBytes + bytesSoFar,
                        endpointHost = host,
                        newUploadSample = sample,
                    ),
                )
            },
        )
        totalBytes += uploadOutcome.bytesSent

        SpeedTestResult(
            timestampMillis = System.currentTimeMillis(),
            latencyMs = latencyStats.avgMs,
            jitterMs = latencyStats.jitterMs,
            minLatencyMs = latencyStats.minMs,
            maxLatencyMs = latencyStats.maxMs,
            downloadMbps = downloadOutcome.avgMbps,
            uploadMbps = uploadOutcome.avgMbps,
            bytesUsed = totalBytes,
            pathType = path,
            endpointHost = downloadOutcome.host,
            profile = profile,
        )
    }

    private data class LatencyStats(
        val avgMs: Int?,
        val jitterMs: Int?,
        val minMs: Int?,
        val maxMs: Int?,
        val host: String,
    )

    private suspend fun measureLatencyAndJitter(
        onSample: (index: Int, total: Int, rttMs: Int?, host: String) -> Unit,
    ): LatencyStats {
        val candidates = listOf(
            AsamPingEndpoints.DELAY_CHECK_URL to "gstatic.com",
            AsamPingEndpoints.DELAY_FALLBACK_URL to "cp.cloudflare.com",
        )
        val samples = mutableListOf<Int>()
        var chosenHost = candidates.first().second
        val totalProbes = 4

        for ((url, host) in candidates) {
            samples.clear()
            chosenHost = host
            for (i in 0 until totalProbes) {
                currentCoroutineContext().ensureActive()
                val req = Request.Builder()
                    .url(url)
                    .get()
                    .cacheControl(CacheControl.FORCE_NETWORK)
                    .header("Connection", "keep-alive")
                    .build()
                val startNanos = System.nanoTime()
                val rtt = try {
                    client.newCall(req).execute().use { resp ->
                        if (resp.code in 200..399) {
                            ((System.nanoTime() - startNanos) / 1_000_000L).toInt().coerceAtLeast(1)
                        } else null
                    }
                } catch (e: CancellationException) {
                    throw e
                } catch (_: Exception) {
                    null
                }
                if (rtt != null) {
                    samples.add(rtt)
                }
                onSample(i, totalProbes, rtt, host)
            }
            if (samples.isNotEmpty()) break
        }

        if (samples.isEmpty()) {
            return LatencyStats(null, null, null, null, chosenHost)
        }
        val avg = samples.average().toInt()
        val jitter = if (samples.size >= 2) {
            samples.zipWithNext { a, b -> abs(a - b) }.average().toInt()
        } else 0
        return LatencyStats(
            avgMs = avg,
            jitterMs = jitter,
            minMs = samples.minOrNull(),
            maxMs = samples.maxOrNull(),
            host = chosenHost,
        )
    }

    private data class DownloadOutcome(
        val avgMbps: Double?,
        val bytesRead: Long,
        val host: String,
    )

    private suspend fun measureDownload(
        targetBytes: Long,
        onUpdate: (Float, Double, Long, String, ThroughputSample?) -> Unit,
    ): DownloadOutcome {
        val candidates = listOf(
            "${AsamPingEndpoints.SPEED_DOWNLOAD_PRIMARY}$targetBytes" to "speed.cloudflare.com",
            AsamPingEndpoints.SPEED_DOWNLOAD_FALLBACK to "proof.ovh.net",
        )

        for ((url, host) in candidates) {
            currentCoroutineContext().ensureActive()
            val req = Request.Builder()
                .url(url)
                .get()
                .cacheControl(CacheControl.FORCE_NETWORK)
                .build()
            val outcome = runCatching {
                client.newCall(req).execute().use { resp ->
                    if (!resp.isSuccessful) return@use null
                    val body = resp.body ?: return@use null
                    val stream = body.byteStream()
                    val buffer = ByteArray(16 * 1024)
                    var totalRead = 0L
                    val startMs = System.currentTimeMillis()
                    var lastReportMs = startMs
                    var lastReportBytes = 0L
                    val maxDurationMs = 10_000L

                    while (totalRead < targetBytes) {
                        currentCoroutineContext().ensureActive()
                        val remaining = (targetBytes - totalRead).coerceAtMost(buffer.size.toLong()).toInt()
                        val read = stream.read(buffer, 0, remaining)
                        if (read == -1) break
                        totalRead += read

                        val nowMs = System.currentTimeMillis()
                        val totalElapsedMs = (nowMs - startMs).coerceAtLeast(1L)
                        val deltaMs = nowMs - lastReportMs
                        if (deltaMs >= 120L) {
                            val deltaBytes = totalRead - lastReportBytes
                            val instantMbps = (deltaBytes * 8.0) / (deltaMs / 1000.0) / 1_000_000.0
                            val progress = maxOf(
                                totalRead.toFloat() / targetBytes.toFloat(),
                                totalElapsedMs.toFloat() / maxDurationMs.toFloat(),
                            ).coerceIn(0f, 1f)
                            onUpdate(
                                progress,
                                instantMbps,
                                totalRead,
                                host,
                                ThroughputSample(progress, instantMbps),
                            )
                            lastReportMs = nowMs
                            lastReportBytes = totalRead
                        }
                        if (totalElapsedMs >= maxDurationMs) break
                    }

                    val elapsedSec = ((System.currentTimeMillis() - startMs) / 1000.0).coerceAtLeast(0.05)
                    if (totalRead <= 0L) null
                    else {
                        val avgMbps = (totalRead * 8.0) / elapsedSec / 1_000_000.0
                        onUpdate(1f, avgMbps, totalRead, host, ThroughputSample(1f, avgMbps))
                        DownloadOutcome(avgMbps, totalRead, host)
                    }
                }
            }.getOrElse { err ->
                if (err is CancellationException) throw err
                null
            }
            if (outcome != null) return outcome
        }

        return DownloadOutcome(null, 0L, "speed.cloudflare.com")
    }

    private data class UploadOutcome(
        val avgMbps: Double?,
        val bytesSent: Long,
        val host: String,
    )

    private suspend fun measureUpload(
        targetBytes: Int,
        onUpdate: (Float, Double, Long, String, ThroughputSample?) -> Unit,
    ): UploadOutcome {
        val host = "speed.cloudflare.com"
        val chunk = ByteArray(16 * 1024)
        Random(42).nextBytes(chunk)
        val maxDurationMs = 8_000L
        var sentBytes = 0L
        val startMs = System.currentTimeMillis()
        var lastReportMs = startMs
        var lastReportBytes = 0L

        val coroutineCtx = currentCoroutineContext()
        val body = object : RequestBody() {
            override fun contentType() = "application/octet-stream".toMediaType()
            override fun contentLength() = targetBytes.toLong()
            override fun writeTo(sink: BufferedSink) {
                var remaining = targetBytes
                while (remaining > 0) {
                    coroutineCtx.ensureActive()
                    val toWrite = remaining.coerceAtMost(chunk.size)
                    sink.write(chunk, 0, toWrite)
                    sink.flush()
                    remaining -= toWrite
                    sentBytes += toWrite

                    val nowMs = System.currentTimeMillis()
                    val totalElapsedMs = (nowMs - startMs).coerceAtLeast(1L)
                    val deltaMs = nowMs - lastReportMs
                    if (deltaMs >= 160L || remaining == 0) {
                        val deltaBytes = sentBytes - lastReportBytes
                        val instantMbps = if (deltaMs > 0L) {
                            (deltaBytes * 8.0) / (deltaMs / 1000.0) / 1_000_000.0
                        } else 0.0
                        val avgSoFarMbps = (sentBytes * 8.0) / (totalElapsedMs / 1000.0).coerceAtLeast(0.08) / 1_000_000.0
                        val smoothedMbps = if (totalElapsedMs < 350L) avgSoFarMbps else (instantMbps * 0.45 + avgSoFarMbps * 0.55)
                        val progress = maxOf(
                            sentBytes.toFloat() / targetBytes.toFloat(),
                            totalElapsedMs.toFloat() / maxDurationMs.toFloat(),
                        ).coerceIn(0f, 1f)
                        onUpdate(
                            progress,
                            smoothedMbps,
                            sentBytes,
                            host,
                            if (totalElapsedMs >= 200L) ThroughputSample(progress, smoothedMbps) else null,
                        )
                        lastReportMs = nowMs
                        lastReportBytes = sentBytes
                    }
                    if (totalElapsedMs >= maxDurationMs) break
                }
            }
        }

        val req = Request.Builder()
            .url(AsamPingEndpoints.SPEED_UPLOAD_PRIMARY)
            .post(body)
            .cacheControl(CacheControl.FORCE_NETWORK)
            .build()

        return try {
            client.newCall(req).execute().use { resp ->
                val elapsedSec = ((System.currentTimeMillis() - startMs) / 1000.0).coerceAtLeast(0.05)
                if (resp.isSuccessful && sentBytes > 0L) {
                    val avgMbps = (sentBytes * 8.0) / elapsedSec / 1_000_000.0
                    onUpdate(1f, avgMbps, sentBytes, host, ThroughputSample(1f, avgMbps))
                    UploadOutcome(avgMbps, sentBytes, host)
                } else {
                    UploadOutcome(null, sentBytes, host)
                }
            }
        } catch (e: CancellationException) {
            throw e
        } catch (_: Exception) {
            UploadOutcome(null, sentBytes, host)
        }
    }
}
