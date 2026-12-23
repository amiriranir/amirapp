package com.example.vpn

import com.example.data.ParsedVpnConfig
import com.example.data.ServerProbeResult
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.sync.Semaphore
import kotlinx.coroutines.sync.withPermit
import kotlinx.coroutines.withContext
import kotlinx.coroutines.withTimeoutOrNull
import java.net.InetSocketAddress
import java.net.Socket

class ServerLatencyProber(
    private val maxParallelWorkers: Int = 4,
    private val tcpConnectTimeoutMs: Int = 1400,
    private val overallProbeTimeoutMs: Long = 2400L,
) {
    private val semaphore = Semaphore(maxParallelWorkers)

    suspend fun probeServers(
        configs: List<ParsedVpnConfig>,
        onSingleResult: ((String, ServerProbeResult) -> Unit)? = null,
    ): Map<String, ServerProbeResult> = coroutineScope {
        val deferreds = configs.map { config ->
            async(Dispatchers.IO) {
                semaphore.withPermit {
                    val result = probeSingle(config.address, config.port)
                    onSingleResult?.invoke(config.id, result)
                    config.id to result
                }
            }
        }
        deferreds.awaitAll().toMap()
    }

    suspend fun probeSingle(host: String, port: Int): ServerProbeResult = withContext(Dispatchers.IO) {
        val measured = withTimeoutOrNull(overallProbeTimeoutMs) {
            val socket = Socket()
            try {
                val startNanos = System.nanoTime()
                socket.connect(InetSocketAddress(host, port), tcpConnectTimeoutMs)
                val elapsedMs = ((System.nanoTime() - startNanos) / 1_000_000L).toInt().coerceAtLeast(1)
                ServerProbeResult(latencyMs = elapsedMs, reachable = true, probing = false)
            } catch (_: Exception) {
                ServerProbeResult(latencyMs = null, reachable = false, probing = false)
            } finally {
                runCatching { socket.close() }
            }
        }
        measured ?: ServerProbeResult(latencyMs = null, reachable = false, probing = false)
    }
}
