package com.example.vpn

import android.content.Context
import android.net.VpnService
import com.example.data.AsamPingEndpoints
import libv2ray.CoreCallbackHandler
import libv2ray.CoreController
import libv2ray.Libv2ray
import java.io.File

interface XrayEngineAdapter {
    fun isEngineAvailable(): Boolean
    fun getEngineVersion(): String?
    fun start(
        service: VpnService,
        xrayJson: String,
        tunFd: Int,
        onStatus: (running: Boolean, message: String) -> Unit,
    ): Result<Unit>
    fun stop()
    fun measureConnectedDelayMs(url: String = AsamPingEndpoints.DELAY_CHECK_URL): Int?
}

/**
 * Direct compile-time integration with AndroidLibXrayLite v26.10.17 (app/libs/libv2ray.aar).
 * Uses Xray Core's native TUN mode via CoreController.startLoop(configJson, tunFd).
 */
class Libv2rayEngineAdapter(private val context: Context) : XrayEngineAdapter {
    private var coreController: CoreController? = null

    override fun isEngineAvailable(): Boolean = true

    override fun getEngineVersion(): String? {
        return runCatching { Libv2ray.checkVersionX() }.getOrNull()
    }

    override fun start(
        service: VpnService,
        xrayJson: String,
        tunFd: Int,
        onStatus: (running: Boolean, message: String) -> Unit,
    ): Result<Unit> {
        return runCatching {
            val assetDir = ensureGeoAssets()
            Libv2ray.initCoreEnv(assetDir.absolutePath, "")

            val handler = object : CoreCallbackHandler {
                override fun onEmitStatus(p0: Long, p1: String?): Long {
                    onStatus(true, p1.orEmpty())
                    return 0L
                }

                override fun shutdown(): Long {
                    onStatus(false, "shutdown")
                    return 0L
                }

                override fun startup(): Long {
                    onStatus(true, "startup")
                    return 0L
                }
            }

            stop()
            val controller = Libv2ray.newCoreController(handler)
            coreController = controller
            controller.startLoop(xrayJson, tunFd)
            if (!controller.isRunning) {
                error("CORE_NOT_RUNNING")
            }
            onStatus(true, "running")
        }.onFailure {
            stop()
        }
    }

    override fun stop() {
        val controller = coreController ?: return
        coreController = null
        runCatching {
            if (controller.isRunning) {
                controller.stopLoop()
            }
        }
    }

    override fun measureConnectedDelayMs(url: String): Int? {
        val controller = coreController ?: return null
        if (!controller.isRunning) return null
        return runCatching {
            val delay = controller.measureDelay(url)
            if (delay > 0L) delay.toInt() else null
        }.getOrNull()
    }

    private fun ensureGeoAssets(): File {
        val targetDir = File(context.filesDir, "xray_assets")
        if (!targetDir.exists()) targetDir.mkdirs()

        val assetNames = listOf("geoip.dat", "geosite.dat", "geoip-only-cn-private.dat")
        for (name in assetNames) {
            val outFile = File(targetDir, name)
            if (!outFile.exists() || outFile.length() == 0L) {
                runCatching {
                    context.assets.open(name).use { input ->
                        outFile.outputStream().use { output ->
                            input.copyTo(output)
                        }
                    }
                }
            }
        }
        return targetDir
    }
}
