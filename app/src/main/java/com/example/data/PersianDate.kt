package com.example.data

import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Date
import java.util.Locale
import java.util.TimeZone

/**
 * Pure-Kotlin Gregorian to Persian (Shamsi / Jalali) date converter.
 * Outputs ASCII digits in the canonical format `YYYY/MM/DD` (e.g. `1405/09/25`),
 * or `YYYY/MM/DD · HH:mm` when [includeTime] is true.
 */
object PersianDate {

    private val tehranTz: TimeZone = TimeZone.getTimeZone("Asia/Tehran")

    private val dateTimePatterns = listOf(
        "yyyy-MM-dd'T'HH:mm:ss.SSSXXX",
        "yyyy-MM-dd'T'HH:mm:ssXXX",
        "yyyy-MM-dd'T'HH:mm:ss'Z'",
        "yyyy-MM-dd'T'HH:mm:ss",
        "yyyy-MM-dd HH:mm:ss",
        "yyyy-MM-dd HH:mm",
        "yyyy-MM-dd",
        "yyyy/MM/dd HH:mm:ss",
        "yyyy/MM/dd HH:mm",
        "yyyy/MM/dd",
    )

    private val jalaliAlreadyRegex = Regex("""^\s*(1[34]\d{2})[/\-](\d{1,2})[/\-](\d{1,2})(?:[ T](\d{1,2}:\d{2}))?""")

    fun formatDate(raw: String?): String = format(raw, includeTime = false)

    fun formatDateTime(raw: String?): String = format(raw, includeTime = true)

    fun formatMillis(epochMillis: Long, includeTime: Boolean = false): String {
        if (epochMillis <= 0L) return "—"
        val cal = Calendar.getInstance(tehranTz).apply { timeInMillis = epochMillis }
        val (jy, jm, jd) = gregorianToJalali(
            cal.get(Calendar.YEAR),
            cal.get(Calendar.MONTH) + 1,
            cal.get(Calendar.DAY_OF_MONTH),
        )
        return if (includeTime) {
            val hh = cal.get(Calendar.HOUR_OF_DAY)
            val mm = cal.get(Calendar.MINUTE)
            String.format(Locale.US, "%04d/%02d/%02d · %02d:%02d", jy, jm, jd, hh, mm)
        } else {
            String.format(Locale.US, "%04d/%02d/%02d", jy, jm, jd)
        }
    }

    private fun format(raw: String?, includeTime: Boolean): String {
        val text = raw?.trim().orEmpty()
        if (text.isEmpty() || text == "—" || text == "-") return "—"

        // Normalize Persian/Arabic-Indic digits if present
        val normalized = normalizeDigits(text)

        // If already Jalali (e.g. 1405/09/25 or 1405-09-25 12:30)
        jalaliAlreadyRegex.find(normalized)?.let { match ->
            val jy = match.groupValues[1].toIntOrNull() ?: return@let
            val jm = match.groupValues[2].toIntOrNull() ?: return@let
            val jd = match.groupValues[3].toIntOrNull() ?: return@let
            val hm = match.groupValues[4]
            val datePart = String.format(Locale.US, "%04d/%02d/%02d", jy, jm, jd)
            return if (includeTime && hm.isNotEmpty()) "$datePart · $hm" else datePart
        }

        // Pure numeric unix timestamp (seconds or millis)
        if (normalized.all { it.isDigit() } && normalized.length >= 9) {
            val num = normalized.toLongOrNull() ?: return text
            val millis = if (num < 10_000_000_000L) num * 1000L else num
            return formatMillis(millis, includeTime)
        }

        val parsed = parseGregorian(normalized) ?: return text
        val hasTimeInInput = includeTime && (normalized.contains(':') || normalized.contains('T'))
        return formatMillis(parsed.time, includeTime = hasTimeInInput)
    }

    private fun parseGregorian(text: String): Date? {
        for (pattern in dateTimePatterns) {
            try {
                val sdf = SimpleDateFormat(pattern, Locale.US).apply {
                    isLenient = false
                    timeZone = if (pattern.contains("'Z'") || pattern.contains("XXX")) {
                        TimeZone.getTimeZone("UTC")
                    } else {
                        tehranTz
                    }
                }
                val parsed = sdf.parse(text)
                if (parsed != null) return parsed
            } catch (_: Exception) {
                // try next pattern
            }
        }
        return null
    }

    private fun normalizeDigits(input: String): String {
        val sb = StringBuilder(input.length)
        for (ch in input) {
            when (ch) {
                in '۰'..'۹' -> sb.append(('0' + (ch - '۰')))
                in '٠'..'٩' -> sb.append(('0' + (ch - '٠')))
                else -> sb.append(ch)
            }
        }
        return sb.toString()
    }

    /**
     * Standard Gregorian -> Jalali conversion (Kazimierz M. Borkowski / JDF algorithm).
     */
    fun gregorianToJalali(gyInput: Int, gm: Int, gd: Int): Triple<Int, Int, Int> {
        val gDaysInMonth = intArrayOf(0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334)
        var gy = gyInput
        val jy: Int
        if (gy > 1600) {
            jy = 979
            gy -= 1600
        } else {
            jy = 0
            gy -= 621
        }
        val gy2 = if (gm > 2) gy + 1 else gy
        var days = (365 * gy) +
            ((gy2 + 3) / 4) -
            ((gy2 + 99) / 100) +
            ((gy2 + 399) / 400) -
            80 + gd + gDaysInMonth[(gm - 1).coerceIn(0, 11)]
        var resJy = jy + 33 * (days / 12053)
        days %= 12053
        resJy += 4 * (days / 1461)
        days %= 1461
        if (days > 365) {
            resJy += (days - 1) / 365
            days = (days - 1) % 365
        }
        val jm: Int
        val jd: Int
        if (days < 186) {
            jm = 1 + days / 31
            jd = 1 + days % 31
        } else {
            jm = 7 + (days - 186) / 30
            jd = 1 + (days - 186) % 30
        }
        return Triple(resJy, jm, jd)
    }
}
