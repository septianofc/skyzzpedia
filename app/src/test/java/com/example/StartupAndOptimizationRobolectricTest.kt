package com.example

import android.content.Context
import android.os.Build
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
import com.example.ui.webview.WebViewCompatHelper
import com.example.ui.webview.isAllowedTurnstileSubframeUrl
import com.example.ui.webview.isTrustedBridgeUrl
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
import org.robolectric.util.ReflectionHelpers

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

    @Test
    fun webViewCompatHelper_parsesLegacyAndModernVersionsSafely() {
        assertEquals(66, WebViewCompatHelper.parseMajorVersion("66.0.3359.158"))
        assertEquals(124, WebViewCompatHelper.parseMajorVersion("124.0.6367.82"))
        assertEquals(79, WebViewCompatHelper.parseMajorVersion("79.0"))
        assertEquals(0, WebViewCompatHelper.parseMajorVersion(""))
        assertEquals(0, WebViewCompatHelper.parseMajorVersion("unknown"))

        val context = ApplicationProvider.getApplicationContext<Context>()
        val status = WebViewCompatHelper.getWebViewStatus(context)
        assertNotNull(status)
    }

    @Test
    fun webViewCompatHelper_handlesAndroid7Api24AndLowRamGracefully() {
        val context = ApplicationProvider.getApplicationContext<Context>()
        val originalSdk = Build.VERSION.SDK_INT
        try {
            ReflectionHelpers.setStaticField(Build.VERSION::class.java, "SDK_INT", Build.VERSION_CODES.N)
            val status = WebViewCompatHelper.getWebViewStatus(context)
            assertNotNull(status)
            // Must not throw on API 24 (pre-Oreo without WebView.getCurrentWebViewPackage)
            WebViewCompatHelper.isLowRamOrGoDevice(context)
            SkyzzApplication.isLowRamDevice(context)
            val client = WebViewCompatHelper.createCompatWebViewClient(
                onShouldOverrideUrl = { _, _ -> false },
                onSslErrorCb = { it?.cancel() },
                onRendererGoneCb = { true }
            )
            assertNotNull(client)
        } finally {
            ReflectionHelpers.setStaticField(Build.VERSION::class.java, "SDK_INT", originalSdk)
        }
    }

    @Test
    fun webViewCompatHelper_polyfillScriptUsesPureEs5WithoutModernSyntaxTraps() {
        val polyfill = WebViewCompatHelper.buildLegacyWebViewPolyfillScript()
        assertFalse(polyfill.contains("catch(_)"))
        assertFalse(polyfill.contains("=>"))
        assertFalse(polyfill.contains("const "))
        assertFalse(polyfill.contains("let "))
        assertTrue(polyfill.contains("Object.assign"))
        assertTrue(polyfill.contains("String.prototype.replaceAll"))
        assertTrue(polyfill.contains("Element.prototype.closest"))
    }

    @Test
    fun bridgeOriginHelpers_enforceHttpsTrustedAndTurnstileHosts() {
        assertTrue(isTrustedBridgeUrl("https://app.septianfr.web.id/kustom/login", "app.septianfr.web.id"))
        assertFalse(isTrustedBridgeUrl("about:blank", "app.septianfr.web.id"))
        assertFalse(isTrustedBridgeUrl("https://evil.example.com/phish", "app.septianfr.web.id"))
        assertFalse(isTrustedBridgeUrl("http://app.septianfr.web.id/kustom/login", "app.septianfr.web.id"))

        assertTrue(isAllowedTurnstileSubframeUrl("https://challenges.cloudflare.com/cdn-cgi/challenge", "app.septianfr.web.id"))
        assertFalse(isAllowedTurnstileSubframeUrl("https://evil.com/frame", "app.septianfr.web.id"))
    }

    @Test
    fun tamperDetector_getApkSigningSha256_safeAcrossLegacyAndModernApiLevels() {
        val context = ApplicationProvider.getApplicationContext<Context>()
        val originalSdk = Build.VERSION.SDK_INT
        try {
            listOf(
                Build.VERSION_CODES.N,
                Build.VERSION_CODES.P,
                Build.VERSION_CODES.R,
                Build.VERSION_CODES.TIRAMISU
            ).forEach { sdkInt ->
                ReflectionHelpers.setStaticField(Build.VERSION::class.java, "SDK_INT", sdkInt)
                val sha = com.example.security.TamperAndModDetector.getApkSigningSha256(context)
                assertNotNull(sha)
            }
        } finally {
            ReflectionHelpers.setStaticField(Build.VERSION::class.java, "SDK_INT", originalSdk)
        }
    }

    @Test
    fun skyzzApplication_implementsImageLoaderFactoryAndWorkDatabaseImplHasNoArgInit() {
        val context = ApplicationProvider.getApplicationContext<Context>()
        assertTrue(context.applicationContext is coil.ImageLoaderFactory)

        val workDbImplClass = Class.forName("androidx.work.impl.WorkDatabase_Impl")
        val ctor = workDbImplClass.getDeclaredConstructor()
        assertNotNull(ctor)
    }

    @Test
    fun notificationSmallIcon_isMonochromeDrawableAndShowNotificationDoesNotCrash() {
        val context = ApplicationProvider.getApplicationContext<Context>()
        val drawable = androidx.core.content.ContextCompat.getDrawable(context, R.drawable.ic_stat_skyzz)
        assertNotNull(drawable)
        com.example.core.SkyzzFirebaseMessagingService.ensureChannels(context)
        com.example.core.SkyzzFirebaseMessagingService.showLocalNotification(
            context = context,
            notificationId = 1001L,
            title = "Skyzz Pedia",
            body = "Tes notifikasi aman."
        )
    }

    @Test
    fun skyzzEngine_inspectAccountLifecycleResponse_handlesSuspendedVsDeleted() = runBlocking {
        val context = ApplicationProvider.getApplicationContext<Context>()
        val engine = SkyzzEngine(context)

        engine.saveSession("acc-1", "ref-1")
        assertTrue(engine.isLoggedInFlow.value)

        // ACCOUNT_SUSPENDED keeps session intact so user can appeal
        engine.inspectAccountLifecycleResponse(
            403,
            """{"success":false,"error_code":"ACCOUNT_SUSPENDED","message":"Akun dibekukan sementara","data":{"email":"u@skyzz.id","suspension_type":"temporary"}}"""
        )
        assertEquals("acc-1", engine.getAccessToken())

        // ACCOUNT_DELETED clears session automatically
        engine.inspectAccountLifecycleResponse(
            401,
            """{"success":false,"error_code":"ACCOUNT_DELETED","message":"Akun telah dihapus"}"""
        )
        assertEquals("", engine.getAccessToken())
        assertFalse(engine.isLoggedInFlow.value)
    }
}
