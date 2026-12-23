package com.example.vpn

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.net.TrafficStats
import android.net.VpnService
import android.os.Build
import android.os.ParcelFileDescriptor
import android.os.Process
import androidx.core.app.NotificationCompat
import com.example.MainActivity
import com.example.R
import com.example.data.ConnectionTelemetry
import com.example.data.VpnConnectionState
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch

class AsamPingVpnService : VpnService() {
    private val serviceScope = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private lateinit var engineAdapter: XrayEngineAdapter
    private var tunInterface: ParcelFileDescriptor? = null
    private var telemetryJob: Job? = null
    private var startEpochSec: Long = 0L

    override fun onCreate() {
        super.onCreate()
        engineAdapter = Libv2rayEngineAdapter(applicationContext)
        _telemetry.update { it.copy(engineAvailable = engineAdapter.isEngineAvailable()) }
        ensureNotificationChannel()
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        when (intent?.action) {
            ACTION_STOP -> {
                stopTunnel()
                return START_NOT_STICKY
            }
            ACTION_START -> {
                val xrayJson = intent.getStringExtra(EXTRA_XRAY_JSON).orEmpty()
                val serverId = intent.getStringExtra(EXTRA_SERVER_ID).orEmpty()
                val serverLabel = intent.getStringExtra(EXTRA_SERVER_LABEL).orEmpty()
                val serverAddress = intent.getStringExtra(EXTRA_SERVER_ADDRESS).orEmpty()
                startTunnel(xrayJson, serverId, serverLabel, serverAddress)
            }
        }
        return START_STICKY
    }

    private fun startTunnel(
        xrayJson: String,
        serverId: String,
        serverLabel: String,
        serverAddress: String,
    ) {
        if (xrayJson.isBlank() || serverAddress.isBlank()) {
            _telemetry.update {
                it.copy(
                    state = VpnConnectionState.FAILED,
                    errorMessage = "INVALID_CONFIG",
                )
            }
            stopSelf()
            return
        }

        if (!engineAdapter.isEngineAvailable()) {
            _telemetry.update {
                it.copy(
                    state = VpnConnectionState.FAILED,
                    engineAvailable = false,
                    errorMessage = "LIBV2RAY_MISSING",
                )
            }
            stopSelf()
            return
        }

        _telemetry.update {
            it.copy(
                state = VpnConnectionState.CONNECTING,
                activeServerId = serverId,
                activeServerLabel = serverLabel,
                errorMessage = null,
                connectedPingMs = null,
                downloadMbps = null,
                uploadMbps = null,
            )
        }
        startForegroundSafely(buildNotification(getString(R.string.vpn_notification_connecting)))

        serviceScope.launch {
            val established = establishTunInterface(serverLabel)
            if (established == null) {
                _telemetry.update {
                    it.copy(
                        state = VpnConnectionState.FAILED,
                        errorMessage = "TUN_CREATE_FAILED",
                    )
                }
                stopSelf()
                return@launch
            }
            tunInterface = established

            val startResult = engineAdapter.start(
                service = this@AsamPingVpnService,
                xrayJson = xrayJson,
                tunFd = established.fd,
            ) { running, _ ->
                if (!running && _telemetry.value.state == VpnConnectionState.CONNECTED) {
                    stopTunnel()
                }
            }

            startResult.fold(
                onSuccess = {
                    startEpochSec = System.currentTimeMillis() / 1000L
                    _telemetry.update {
                        it.copy(
                            state = VpnConnectionState.CONNECTED,
                            durationSeconds = 0L,
                            errorMessage = null,
                        )
                    }
                    updateNotification(getString(R.string.vpn_notification_connected))
                    startTelemetryLoop()
                },
                onFailure = { err ->
                    closeTun()
                    _telemetry.update {
                        it.copy(
                            state = VpnConnectionState.FAILED,
                            errorMessage = err.message ?: "ENGINE_START_FAILED",
                        )
                    }
                    stopSelf()
                },
            )
        }
    }

    private fun establishTunInterface(sessionName: String): ParcelFileDescriptor? {
        return runCatching {
            val builder = Builder()
                .setSession("AsamPing Pro - ${sessionName.take(24)}")
                .setMtu(1500)
                .addAddress("172.19.0.1", 30)
                .addRoute("0.0.0.0", 0)
                .addDnsServer("1.1.1.1")
                .addDnsServer("8.8.8.8")
            // Disallow our own package so Xray outbound sockets bypass TUN and avoid routing loops
            runCatching { builder.addDisallowedApplication(packageName) }
            builder.establish()
        }.getOrNull()
    }

    private fun startTelemetryLoop() {
        telemetryJob?.cancel()
        telemetryJob = serviceScope.launch {
            val uid = Process.myUid()
            var lastRx = readRxBytes(uid)
            var lastTx = readTxBytes(uid)
            var lastSampleTimeMs = System.currentTimeMillis()
            var delayTick = 0

            while (isActive && _telemetry.value.state == VpnConnectionState.CONNECTED) {
                delay(1000L)
                val nowMs = System.currentTimeMillis()
                val elapsedSec = ((nowMs - lastSampleTimeMs) / 1000.0).coerceAtLeast(0.5)
                val currentRx = readRxBytes(uid)
                val currentTx = readTxBytes(uid)

                val downMbps = if (lastRx >= 0L && currentRx >= lastRx) {
                    ((currentRx - lastRx) * 8.0) / elapsedSec / 1_000_000.0
                } else null
                val upMbps = if (lastTx >= 0L && currentTx >= lastTx) {
                    ((currentTx - lastTx) * 8.0) / elapsedSec / 1_000_000.0
                } else null

                lastRx = currentRx
                lastTx = currentTx
                lastSampleTimeMs = nowMs

                var pingMs = _telemetry.value.connectedPingMs
                if (delayTick % 10 == 0) {
                    pingMs = engineAdapter.measureConnectedDelayMs()
                }
                delayTick++

                _telemetry.update {
                    it.copy(
                        durationSeconds = (nowMs / 1000L - startEpochSec).coerceAtLeast(0L),
                        connectedPingMs = pingMs,
                        downloadMbps = downMbps,
                        uploadMbps = upMbps,
                    )
                }
            }
        }
    }

    private fun readRxBytes(uid: Int): Long {
        val total = TrafficStats.getTotalRxBytes()
        if (total != TrafficStats.UNSUPPORTED.toLong()) return total
        val byUid = TrafficStats.getUidRxBytes(uid)
        return if (byUid != TrafficStats.UNSUPPORTED.toLong()) byUid else -1L
    }

    private fun readTxBytes(uid: Int): Long {
        val total = TrafficStats.getTotalTxBytes()
        if (total != TrafficStats.UNSUPPORTED.toLong()) return total
        val byUid = TrafficStats.getUidTxBytes(uid)
        return if (byUid != TrafficStats.UNSUPPORTED.toLong()) byUid else -1L
    }

    private fun stopTunnel() {
        _telemetry.update { it.copy(state = VpnConnectionState.DISCONNECTING) }
        telemetryJob?.cancel()
        engineAdapter.stop()
        closeTun()
        _telemetry.update {
            ConnectionTelemetry(
                state = VpnConnectionState.DISCONNECTED,
                engineAvailable = engineAdapter.isEngineAvailable(),
            )
        }
        stopForeground(STOP_FOREGROUND_REMOVE)
        stopSelf()
    }

    private fun closeTun() {
        runCatching { tunInterface?.close() }
        tunInterface = null
    }

    override fun onRevoke() {
        stopTunnel()
        super.onRevoke()
    }

    override fun onDestroy() {
        telemetryJob?.cancel()
        engineAdapter.stop()
        closeTun()
        serviceScope.cancel()
        super.onDestroy()
    }

    private fun ensureNotificationChannel() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(
                CHANNEL_ID,
                getString(R.string.vpn_notification_channel_name),
                NotificationManager.IMPORTANCE_LOW,
            ).apply {
                description = getString(R.string.vpn_notification_channel_desc)
                setShowBadge(false)
            }
            getSystemService(NotificationManager::class.java)?.createNotificationChannel(channel)
        }
    }

    private fun startForegroundSafely(notification: Notification) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.UPSIDE_DOWN_CAKE) {
            startForeground(NOTIFICATION_ID, notification, ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE)
        } else {
            startForeground(NOTIFICATION_ID, notification)
        }
    }

    private fun updateNotification(text: String) {
        getSystemService(NotificationManager::class.java)?.notify(NOTIFICATION_ID, buildNotification(text))
    }

    private fun buildNotification(statusText: String): Notification {
        val openIntent = PendingIntent.getActivity(
            this,
            0,
            Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
        )
        val stopIntent = PendingIntent.getService(
            this,
            1,
            Intent(this, AsamPingVpnService::class.java).setAction(ACTION_STOP),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
        )
        return NotificationCompat.Builder(this, CHANNEL_ID)
            .setSmallIcon(R.mipmap.ic_launcher)
            .setContentTitle(getString(R.string.app_name))
            .setContentText(statusText)
            .setOngoing(true)
            .setContentIntent(openIntent)
            .addAction(0, getString(R.string.vpn_notification_disconnect), stopIntent)
            .setPriority(NotificationCompat.PRIORITY_LOW)
            .build()
    }

    companion object {
        const val ACTION_START = "org.asamping.pro.action.START_VPN"
        const val ACTION_STOP = "org.asamping.pro.action.STOP_VPN"
        const val EXTRA_XRAY_JSON = "extra_xray_json"
        const val EXTRA_SERVER_ID = "extra_server_id"
        const val EXTRA_SERVER_LABEL = "extra_server_label"
        const val EXTRA_SERVER_ADDRESS = "extra_server_address"
        private const val CHANNEL_ID = "asamping_vpn_status"
        private const val NOTIFICATION_ID = 4107

        private val _telemetry = MutableStateFlow(ConnectionTelemetry())
        val telemetry: StateFlow<ConnectionTelemetry> = _telemetry.asStateFlow()

        fun refreshEngineAvailability(context: Context) {
            val available = Libv2rayEngineAdapter(context.applicationContext).isEngineAvailable()
            _telemetry.update { it.copy(engineAvailable = available) }
        }

        fun reportVpnError(code: String) {
            _telemetry.update {
                it.copy(
                    state = VpnConnectionState.FAILED,
                    errorMessage = code,
                )
            }
        }
    }
}
