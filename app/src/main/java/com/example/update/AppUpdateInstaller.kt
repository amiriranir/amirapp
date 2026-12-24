package com.example.update

import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.Settings
import androidx.core.content.FileProvider
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.withContext
import okhttp3.OkHttpClient
import okhttp3.Request
import java.io.File
import java.io.FileOutputStream
import java.security.MessageDigest
import java.util.concurrent.TimeUnit
import kotlin.coroutines.coroutineContext

sealed class DownloadUpdateResult {
    data class Ready(val apkFile: File) : DownloadUpdateResult()
    data class Failed(val reason: String) : DownloadUpdateResult()
}

sealed class InstallLaunchResult {
    data object Launched : InstallLaunchResult()
    data object NeedsPermission : InstallLaunchResult()
    data class Failed(val reason: String) : InstallLaunchResult()
}

class AppUpdateInstaller(private val context: Context) {
    private val client = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(60, TimeUnit.SECONDS)
        .followRedirects(true)
        .followSslRedirects(false)
        .build()

    fun getUpdatesDir(): File = File(context.cacheDir, UPDATES_FOLDER).apply {
        if (!exists()) mkdirs()
    }

    fun getDownloadedApkFile(): File = File(getUpdatesDir(), APK_FILE_NAME)

    suspend fun downloadApk(
        url: String,
        expectedSha256: String?,
        onProgress: (downloadedBytes: Long, totalBytes: Long) -> Unit,
    ): DownloadUpdateResult = withContext(Dispatchers.IO) {
        if (!url.startsWith("https://", ignoreCase = true)) {
            return@withContext DownloadUpdateResult.Failed("https_required")
        }

        val dir = getUpdatesDir()
        val tempFile = File(dir, "$APK_FILE_NAME.part")
        val finalFile = getDownloadedApkFile()
        runCatching { if (tempFile.exists()) tempFile.delete() }

        val request = Request.Builder()
            .url(url)
            .header("Accept", "application/vnd.android.package-archive, application/octet-stream, */*")
            .build()

        try {
            client.newCall(request).execute().use { response ->
                if (!response.isSuccessful) {
                    return@withContext DownloadUpdateResult.Failed("http_${response.code}")
                }
                val finalUrl = response.request.url.toString()
                if (!finalUrl.startsWith("https://", ignoreCase = true)) {
                    return@withContext DownloadUpdateResult.Failed("https_required")
                }
                val body = response.body ?: return@withContext DownloadUpdateResult.Failed("empty_body")
                val totalBytes = body.contentLength()
                if (totalBytes > MAX_APK_BYTES) {
                    return@withContext DownloadUpdateResult.Failed("file_too_large")
                }

                val digest = MessageDigest.getInstance("SHA-256")
                var downloaded = 0L
                var lastReportTime = 0L

                body.byteStream().use { input ->
                    FileOutputStream(tempFile).use { output ->
                        val buffer = ByteArray(16 * 1024)
                        while (true) {
                            coroutineContext.ensureActive()
                            val read = input.read(buffer)
                            if (read == -1) break
                            downloaded += read
                            if (downloaded > MAX_APK_BYTES) {
                                tempFile.delete()
                                return@withContext DownloadUpdateResult.Failed("file_too_large")
                            }
                            output.write(buffer, 0, read)
                            digest.update(buffer, 0, read)

                            val now = System.currentTimeMillis()
                            if (now - lastReportTime >= 120L || (totalBytes > 0 && downloaded == totalBytes)) {
                                lastReportTime = now
                                onProgress(downloaded, totalBytes)
                            }
                        }
                        output.flush()
                    }
                }

                if (downloaded < 4L || !hasZipMagicBytes(tempFile)) {
                    tempFile.delete()
                    return@withContext DownloadUpdateResult.Failed("invalid_apk")
                }

                val expected = expectedSha256?.trim()?.lowercase()?.takeIf { it.length == 64 }
                if (expected != null) {
                    val actual = digest.digest().joinToString("") { "%02x".format(it) }
                    if (actual != expected) {
                        tempFile.delete()
                        return@withContext DownloadUpdateResult.Failed("checksum_mismatch")
                    }
                }

                if (finalFile.exists()) finalFile.delete()
                if (!tempFile.renameTo(finalFile)) {
                    tempFile.copyTo(finalFile, overwrite = true)
                    tempFile.delete()
                }
                onProgress(downloaded, if (totalBytes > 0) totalBytes else downloaded)
                DownloadUpdateResult.Ready(finalFile)
            }
        } catch (e: kotlinx.coroutines.CancellationException) {
            runCatching { if (tempFile.exists()) tempFile.delete() }
            throw e
        } catch (e: Exception) {
            runCatching { if (tempFile.exists()) tempFile.delete() }
            DownloadUpdateResult.Failed(e.javaClass.simpleName)
        }
    }

    fun canInstallPackages(): Boolean {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            context.packageManager.canRequestPackageInstalls()
        } else {
            true
        }
    }

    fun openInstallPermissionSettings() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val intent = Intent(
                Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES,
                Uri.parse("package:${context.packageName}"),
            ).apply {
                addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            }
            runCatching { context.startActivity(intent) }
        }
    }

    fun launchInstaller(apkFile: File): InstallLaunchResult {
        if (!apkFile.exists() || apkFile.length() < 4L) {
            return InstallLaunchResult.Failed("missing_apk")
        }
        if (!canInstallPackages()) {
            openInstallPermissionSettings()
            return InstallLaunchResult.NeedsPermission
        }
        return try {
            val authority = "${context.packageName}.fileprovider"
            val apkUri = FileProvider.getUriForFile(context, authority, apkFile)
            val intent = Intent(Intent.ACTION_VIEW).apply {
                setDataAndType(apkUri, "application/vnd.android.package-archive")
                addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            }
            context.startActivity(intent)
            InstallLaunchResult.Launched
        } catch (e: Exception) {
            InstallLaunchResult.Failed(e.javaClass.simpleName)
        }
    }

    private fun hasZipMagicBytes(file: File): Boolean {
        return runCatching {
            file.inputStream().use { input ->
                val header = ByteArray(4)
                val read = input.read(header)
                read == 4 &&
                    header[0] == 0x50.toByte() &&
                    header[1] == 0x4B.toByte() &&
                    (header[2] == 0x03.toByte() || header[2] == 0x05.toByte()) &&
                    (header[3] == 0x04.toByte() || header[3] == 0x06.toByte())
            }
        }.getOrDefault(false)
    }

    companion object {
        private const val UPDATES_FOLDER = "updates"
        private const val APK_FILE_NAME = "asamping-update.apk"
        private const val MAX_APK_BYTES = 200L * 1024L * 1024L // 200 MB safety ceiling
    }
}
