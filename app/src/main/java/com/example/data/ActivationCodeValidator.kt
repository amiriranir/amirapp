package com.example.data

object ActivationCodeValidator {
    private val HEX_16_REGEX = Regex("^[A-F0-9]{16}$")

    fun normalize(raw: String): String {
        return raw
            .replace(" ", "")
            .replace("-", "")
            .replace("\u200C", "")
            .replace("\n", "")
            .replace("\r", "")
            .uppercase()
            .filter { it in '0'..'9' || it in 'A'..'F' }
            .take(16)
    }

    fun normalizeForValidation(raw: String): String {
        return raw
            .replace(" ", "")
            .replace("-", "")
            .replace("\u200C", "")
            .replace("\n", "")
            .replace("\r", "")
            .uppercase()
    }

    fun isValid(raw: String): Boolean {
        return HEX_16_REGEX.matches(normalizeForValidation(raw))
    }

    fun formatGrouped(normalized: String): String {
        return normalized.chunked(4).joinToString("-")
    }
}
