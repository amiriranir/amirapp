package com.example.data

import android.content.Context
import android.content.SharedPreferences
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import org.json.JSONObject
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

class SecureTokenStore(context: Context) {
    private val prefs: SharedPreferences =
        context.applicationContext.getSharedPreferences(PREFS_NAME, Context.MODE_PRIVATE)

    private fun getOrCreateSecretKey(): SecretKey {
        val keyStore = KeyStore.getInstance(ANDROID_KEYSTORE).apply { load(null) }
        val existing = keyStore.getEntry(KEY_ALIAS, null) as? KeyStore.SecretKeyEntry
        if (existing != null) return existing.secretKey

        val generator = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, ANDROID_KEYSTORE)
        val spec = KeyGenParameterSpec.Builder(
            KEY_ALIAS,
            KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT,
        )
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256)
            .setRandomizedEncryptionRequired(true)
            .build()
        generator.init(spec)
        return generator.generateKey()
    }

    private fun encrypt(plainText: String): String? {
        return runCatching {
            val cipher = Cipher.getInstance(TRANSFORMATION)
            cipher.init(Cipher.ENCRYPT_MODE, getOrCreateSecretKey())
            val iv = cipher.iv
            val cipherBytes = cipher.doFinal(plainText.toByteArray(Charsets.UTF_8))
            val ivB64 = Base64.encodeToString(iv, Base64.NO_WRAP)
            val dataB64 = Base64.encodeToString(cipherBytes, Base64.NO_WRAP)
            "$ivB64:$dataB64"
        }.getOrNull()
    }

    private fun decrypt(payload: String): String? {
        return runCatching {
            val parts = payload.split(":")
            if (parts.size != 2) return null
            val iv = Base64.decode(parts[0], Base64.NO_WRAP)
            val cipherBytes = Base64.decode(parts[1], Base64.NO_WRAP)
            val cipher = Cipher.getInstance(TRANSFORMATION)
            cipher.init(Cipher.DECRYPT_MODE, getOrCreateSecretKey(), GCMParameterSpec(GCM_TAG_LENGTH_BITS, iv))
            String(cipher.doFinal(cipherBytes), Charsets.UTF_8)
        }.getOrNull()
    }

    fun saveAccessToken(token: String): Boolean {
        if (token.isBlank()) return false
        val encrypted = encrypt(token.trim()) ?: return false
        return prefs.edit().putString(KEY_TOKEN, encrypted).commit()
    }

    fun readAccessToken(): String? {
        val stored = prefs.getString(KEY_TOKEN, null) ?: return null
        val decrypted = decrypt(stored)
        if (decrypted.isNullOrBlank()) {
            prefs.edit().remove(KEY_TOKEN).apply()
            return null
        }
        return decrypted
    }

    fun clearSession() {
        prefs.edit()
            .remove(KEY_TOKEN)
            .remove(KEY_SELECTED_SERVER_ID)
            .commit()
    }

    fun saveLanguage(language: AppLanguage) {
        prefs.edit().putString(KEY_LANGUAGE, language.code).apply()
    }

    fun readLanguage(): AppLanguage {
        return when (prefs.getString(KEY_LANGUAGE, AppLanguage.FA.code)) {
            AppLanguage.EN.code -> AppLanguage.EN
            else -> AppLanguage.FA
        }
    }

    fun saveAutoSelectServer(enabled: Boolean) {
        prefs.edit().putBoolean(KEY_AUTO_SERVER, enabled).apply()
    }

    fun readAutoSelectServer(): Boolean {
        return prefs.getBoolean(KEY_AUTO_SERVER, true)
    }

    fun saveSelectedServerId(id: String?) {
        if (id == null) {
            prefs.edit().remove(KEY_SELECTED_SERVER_ID).apply()
        } else {
            prefs.edit().putString(KEY_SELECTED_SERVER_ID, id).apply()
        }
    }

    fun readSelectedServerId(): String? = prefs.getString(KEY_SELECTED_SERVER_ID, null)

    fun saveLastSpeedTest(result: SpeedTestResult) {
        val json = JSONObject().apply {
            put("ts", result.timestampMillis)
            result.latencyMs?.let { put("lat", it) }
            result.jitterMs?.let { put("jit", it) }
            result.minLatencyMs?.let { put("minLat", it) }
            result.maxLatencyMs?.let { put("maxLat", it) }
            result.downloadMbps?.let { put("down", it) }
            result.uploadMbps?.let { put("up", it) }
            put("bytes", result.bytesUsed)
            put("path", result.pathType.name)
            put("host", result.endpointHost)
            put("profile", result.profile.name)
        }
        prefs.edit().putString(KEY_LAST_SPEED_TEST, json.toString()).apply()
    }

    fun readLastSpeedTest(): SpeedTestResult? {
        val raw = prefs.getString(KEY_LAST_SPEED_TEST, null) ?: return null
        return runCatching {
            val json = JSONObject(raw)
            SpeedTestResult(
                timestampMillis = json.getLong("ts"),
                latencyMs = if (json.has("lat")) json.getInt("lat") else null,
                jitterMs = if (json.has("jit")) json.getInt("jit") else null,
                minLatencyMs = if (json.has("minLat")) json.getInt("minLat") else null,
                maxLatencyMs = if (json.has("maxLat")) json.getInt("maxLat") else null,
                downloadMbps = if (json.has("down")) json.getDouble("down") else null,
                uploadMbps = if (json.has("up")) json.getDouble("up") else null,
                bytesUsed = json.optLong("bytes", 0L),
                pathType = runCatching { NetworkPathType.valueOf(json.optString("path")) }
                    .getOrDefault(NetworkPathType.OTHER),
                endpointHost = json.optString("host", "—"),
                profile = runCatching { SpeedTestProfile.valueOf(json.optString("profile")) }
                    .getOrDefault(SpeedTestProfile.STANDARD),
            )
        }.getOrNull()
    }

    companion object {
        private const val PREFS_NAME = "asamping_secure_store"
        private const val ANDROID_KEYSTORE = "AndroidKeyStore"
        private const val KEY_ALIAS = "asamping_master_aes_gcm_key"
        private const val TRANSFORMATION = "AES/GCM/NoPadding"
        private const val GCM_TAG_LENGTH_BITS = 128
        private const val KEY_TOKEN = "enc_access_token"
        private const val KEY_LANGUAGE = "app_language"
        private const val KEY_AUTO_SERVER = "auto_best_server"
        private const val KEY_SELECTED_SERVER_ID = "selected_server_id"
        private const val KEY_LAST_SPEED_TEST = "last_speed_test"
    }
}
