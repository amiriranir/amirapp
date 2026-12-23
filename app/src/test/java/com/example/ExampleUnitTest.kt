package com.example

import com.example.data.ActivationCodeValidator
import com.example.data.Formatters
import com.example.data.SubscriptionInfo
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class ExampleUnitTest {

    @Test
    fun activationCode_normalizesLowercaseSpacesAndHyphens() {
        val raw = "a1b2-c3d4 e5f6-0718"
        assertEquals("A1B2C3D4E5F60718", ActivationCodeValidator.normalize(raw))
        assertTrue(ActivationCodeValidator.isValid(raw))
    }

    @Test
    fun activationCode_rejectsInvalidLengthOrNonHex() {
        assertFalse(ActivationCodeValidator.isValid("A1B2C3D4"))
        assertFalse(ActivationCodeValidator.isValid("G1B2C3D4E5F60718"))
        assertFalse(ActivationCodeValidator.isValid("A1B2C3D4E5F6071899"))
    }

    @Test
    fun subscription_handlesUnlimitedAndUsagePercentage() {
        val unlimited = SubscriptionInfo(
            id = "svc 123/abc",
            active = true,
            days = -1,
            limitBytes = 0L,
            usedBytes = 500_000L,
        )
        assertTrue(unlimited.isUnlimitedDuration)
        assertTrue(unlimited.isUnlimitedTraffic)
        assertEquals(0f, unlimited.usageFraction, 0.001f)
        assertTrue(unlimited.renewalUrl().contains("sid=svc+123%2Fabc"))

        val capped = SubscriptionInfo(
            id = "svc1",
            active = true,
            days = 15,
            limitBytes = 10L * 1_073_741_824L,
            usedBytes = 5L * 1_073_741_824L,
        )
        assertEquals(0.5f, capped.usageFraction, 0.001f)
        assertEquals("5.00 GB", Formatters.formatBytes(capped.remainingBytes, isRtl = false))
    }

    @Test
    fun formatDuration_formatsHHMMSS() {
        assertEquals("00:00:00", Formatters.formatDuration(0L))
        assertEquals("01:02:03", Formatters.formatDuration(3723L))
    }
}
