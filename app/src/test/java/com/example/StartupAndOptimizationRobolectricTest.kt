package com.example

import android.content.Context
import androidx.compose.material.icons.Icons
import androidx.test.core.app.ApplicationProvider
import com.example.core.SecurityAuditor
import com.example.core.SkyzzEngine
import com.example.security.ShieldVault
import com.example.ui.theme.MarkEmailRead
import com.example.ui.theme.OpenInNew
import com.example.ui.theme.QrCodeScanner
import com.example.ui.theme.ReceiptLong
import com.example.ui.theme.WifiOff
import kotlinx.coroutines.runBlocking
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertSame
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.Robolectric
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config

@RunWith(RobolectricTestRunner::class)
@Config(sdk = [36], application = SkyzzApplication::class)
class StartupAndOptimizationRobolectricTest {

    @Test
    fun mainActivityColdStart_completesLifecycleWithoutCrash() {
        val controller = Robolectric.buildActivity(MainActivity::class.java).setup()
        val activity = controller.get()
        assertNotNull(activity)
        assertTrue(!activity.isFinishing)
        controller.pause().stop().destroy()
    }

    @Test
    fun skyzzApplicationSharedImageLoader_returnsBoundedSingleton() {
        val context = ApplicationProvider.getApplicationContext<Context>()
        val loader1 = SkyzzApplication.getSharedImageLoader(context)
        val loader2 = SkyzzApplication.getSharedImageLoader(context)
        assertSame(loader1, loader2)
        assertNotNull(loader1.memoryCache)
        assertNotNull(loader1.diskCache)
    }

    @Test
    fun securityAuditorCollectCached_reusesRecentSnapshot() {
        val context = ApplicationProvider.getApplicationContext<Context>()
        val first = SecurityAuditor.collectCached(context, maxAgeMs = 10_000L)
        val second = SecurityAuditor.collectCached(context, maxAgeMs = 10_000L)
        assertSame(first, second)
    }

    @Test
    fun customAppIcons_instantiateValidImageVectors() {
        val icons = listOf(
            Icons.Rounded.WifiOff,
            Icons.Rounded.QrCodeScanner,
            Icons.Rounded.ReceiptLong,
            Icons.Rounded.MarkEmailRead,
            Icons.AutoMirrored.Rounded.OpenInNew
        )
        icons.forEach { icon ->
            assertTrue(icon.defaultWidth.value > 0f)
            assertTrue(icon.defaultHeight.value > 0f)
        }
    }

    @Test
    fun shieldVault_sanitizeHttpHeaderValue_stripsControlAndNonAsciiChars() {
        val dirty = " Infinix\r\nSmart\t9\u0000™ 🚀 X6531B "
        val sanitized = ShieldVault.sanitizeHttpHeaderValue(dirty)
        assertEquals("InfinixSmart 9  X6531B", sanitized)
        assertTrue(sanitized.all { it in '\u0020'..'\u007E' })

        val truncated = ShieldVault.sanitizeHttpHeaderValue("A".repeat(300), maxLen = 40)
        assertEquals(40, truncated.length)
    }

    @Test
    fun skyzzEngine_defersKeystoreDecryptionOnInitAndRefreshesOnIo() = runBlocking {
        val context = ApplicationProvider.getApplicationContext<Context>()
        val seededEngine = SkyzzEngine(context)
        seededEngine.saveSession("acc-secret-123", "ref-secret-456")
        seededEngine.setRecaptchaPassToken("pass-secret-789")

        // New instance must start non-blocking (initial flow defaults to false until refreshed off main thread)
        val coldEngine = SkyzzEngine(context)
        assertFalse(coldEngine.isLoggedInFlow.value)
        assertTrue(coldEngine.refreshSessionStateFromStorage())
        assertTrue(coldEngine.isLoggedInFlow.value)

        val rawPrefs = context.getSharedPreferences("skyzz_pedia_runtime", Context.MODE_PRIVATE)
        val storedAcc = rawPrefs.getString("access_token", "").orEmpty()
        assertFalse(storedAcc.contains("acc-secret-123"))
        assertEquals("acc-secret-123", coldEngine.getAccessToken())
        assertEquals("ref-secret-456", coldEngine.getRefreshToken())
        assertEquals("pass-secret-789", coldEngine.getRecaptchaPassToken())

        coldEngine.clearSession()
        assertFalse(coldEngine.refreshSessionStateFromStorage())
        assertEquals("", coldEngine.getAccessToken())
        assertEquals("", coldEngine.getRefreshToken())
        assertEquals("", coldEngine.getRecaptchaPassToken())
    }
}
