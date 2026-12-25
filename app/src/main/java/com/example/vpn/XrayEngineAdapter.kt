package com.example.vpn

import android.content.Context
import android.net.VpnService
import com.example.data.AsamPingEndpoints
import java.io.File
import java.lang.reflect.InvocationTargetException
import java.lang.reflect.Proxy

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
 * Classpath-safe integration with AndroidLibXrayLite (app/libs/libv2ray.aar).
 *
 * Uses reflection against the statically bundled `libv2ray` classes so the project
 * compiles cleanly even in cloud preview builds where large binary `.aar` artifacts
 * are omitted, while executing the real native core whenever `libv2ray.aar` is bundled.
 */
class Libv2rayEngineAdapter(private val context: Context) : XrayEngineAdapter {
    private var coreController: Any? = null

    private val libv2rayClass: Class<*>? by lazy {
        runCatching { Class.forName("libv2ray.Libv2ray") }.getOrNull()
    }

    private val callbackHandlerClass: Class<*>? by lazy {
        runCatching { Class.forName("libv2ray.CoreCallbackHandler") }.getOrNull()
    }

    override fun isEngineAvailable(): Boolean =
        libv2rayClass != null && callbackHandlerClass != null

    override fun getEngineVersion(): String? {
        val cls = libv2rayClass ?: return null
        return runCatching {
            cls.getMethod("checkVersionX").invoke(null) as? String
        }.getOrNull()
    }

    override fun start(
        service: VpnService,
        xrayJson: String,
        tunFd: Int,
        onStatus: (running: Boolean, message: String) -> Unit,
    ): Result<Unit> {
        val cls = libv2rayClass
        val handlerCls = callbackHandlerClass
        if (cls == null || handlerCls == null) {
            return Result.failure(IllegalStateException("LIBV2RAY_MISSING"))
        }

        return runCatching {
            val assetDir = ensureGeoAssets()
            cls.getMethod("initCoreEnv", String::class.java, String::class.java)
                .invoke(null, assetDir.absolutePath, "")

            val handler = Proxy.newProxyInstance(
                handlerCls.classLoader,
                arrayOf(handlerCls),
            ) { proxy, method, args ->
                when (method.name) {
                    "onEmitStatus" -> {
                        val msg = args?.getOrNull(1) as? String
                        onStatus(true, msg.orEmpty())
                        0L
                    }
                    "shutdown" -> {
                        onStatus(false, "shutdown")
                        0L
                    }
                    "startup" -> {
                        onStatus(true, "startup")
                        0L
                    }
                    "equals" -> proxy === args?.getOrNull(0)
                    "hashCode" -> System.identityHashCode(proxy)
                    "toString" -> "AsamPingCoreCallbackHandler"
                    else -> 0L
                }
            }

            stop()
            val controller = cls.getMethod("newCoreController", handlerCls)
                .invoke(null, handler) ?: error("CORE_INIT_FAILED")
            coreController = controller

            controller.javaClass
                .getMethod("startLoop", String::class.java, Int::class.javaPrimitiveType)
                .invoke(controller, xrayJson, tunFd)

            if (!isControllerRunning(controller)) {
                error("CORE_NOT_RUNNING")
            }
            onStatus(true, "running")
        }.recoverCatching { ex ->
            stop()
            throw (if (ex is InvocationTargetException && ex.targetException != null) {
                ex.targetException
            } else {
                ex
            })
        }
    }

    override fun stop() {
        val controller = coreController ?: return
        coreController = null
        runCatching {
            if (isControllerRunning(controller)) {
                controller.javaClass.getMethod("stopLoop").invoke(controller)
            }
        }
    }

    override fun measureConnectedDelayMs(url: String): Int? {
        val controller = coreController ?: return null
        if (!isControllerRunning(controller)) return null
        return runCatching {
            val delay = (controller.javaClass
                .getMethod("measureDelay", String::class.java)
                .invoke(controller, url) as? Number)?.toLong() ?: -1L
            if (delay > 0L) delay.toInt() else null
        }.getOrNull()
    }

    private fun isControllerRunning(controller: Any): Boolean {
        return runCatching {
            controller.javaClass.getMethod("getIsRunning").invoke(controller) as? Boolean ?: false
        }.getOrDefault(false)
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
