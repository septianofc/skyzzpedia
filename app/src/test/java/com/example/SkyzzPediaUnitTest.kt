package com.example

import com.example.core.AppLinkRoute
import com.example.core.BluetoothPrinterManager
import com.example.core.ReceiptPayload
import com.example.core.SecurityAuditor
import com.example.core.SkyzzFormatters
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class SkyzzPediaUnitTest {

    @Test
    fun parseAppLinkUrl_validOpenAlias() {
        val route = SkyzzFormatters.parseAppLinkUrl("https://app.septianfr.web.id/open/promo-lebaran")
        assertEquals(AppLinkRoute.OpenAlias("promo-lebaran"), route)
    }

    @Test
    fun parseAppLinkUrl_validOpenDagetAndDirectDaget() {
        val route1 = SkyzzFormatters.parseAppLinkUrl("https://app.septianfr.web.id/open/daget/DG9988AA")
        val route2 = SkyzzFormatters.parseAppLinkUrl("https://app.septianfr.web.id/daget/DG9988AA")
        assertEquals(AppLinkRoute.OpenDaget("DG9988AA"), route1)
        assertEquals(AppLinkRoute.OpenDaget("DG9988AA"), route2)
    }

    @Test
    fun parseAppLinkUrl_validCustomPage() {
        val route1 = SkyzzFormatters.parseAppLinkUrl("https://app.septianfr.web.id/kustom/beranda")
        val route2 = SkyzzFormatters.parseAppLinkUrl("https://app.septianfr.web.id/open/page/promo")
        assertEquals(AppLinkRoute.OpenCustomPage("beranda"), route1)
        assertEquals(AppLinkRoute.OpenCustomPage("promo"), route2)
    }

    @Test
    fun parseAppLinkUrl_rejectsUntrustedHostsAndSchemes() {
        assertNull(SkyzzFormatters.parseAppLinkUrl("http://app.septianfr.web.id/daget/DG1234"))
        assertNull(SkyzzFormatters.parseAppLinkUrl("https://evil.example.com/daget/DG1234"))
        assertNull(SkyzzFormatters.parseAppLinkUrl("https://app.septianfr.web.id/unknown/abc"))
        assertNull(SkyzzFormatters.parseAppLinkUrl(null))
    }

    @Test
    fun extractDagetCodeFromInput_handlesRawAndUrl() {
        assertEquals("DGABC123", SkyzzFormatters.extractDagetCodeFromInput("DGABC123"))
        assertEquals(
            "DGABC123",
            SkyzzFormatters.extractDagetCodeFromInput("https://app.septianfr.web.id/daget/DGABC123?utm=wa")
        )
        assertEquals(
            "DGXYZ99",
            SkyzzFormatters.extractDagetCodeFromInput("  https://app.septianfr.web.id/daget/DGXYZ99/  ")
        )
    }

    @Test
    fun formatReceiptFilename_sanitizesAndMatchesRequiredPattern() {
        assertEquals("SkyzzPedia_Receipt_TRX-2026_01.pdf", SkyzzFormatters.formatReceiptFilename("TRX-2026_01", "pdf"))
        assertEquals("SkyzzPedia_Receipt_TOPUP99.png", SkyzzFormatters.formatReceiptFilename("TOPUP/../../99", "png"))
        assertEquals("SkyzzPedia_Receipt_TRX.pdf", SkyzzFormatters.formatReceiptFilename("!!!", "pdf"))
    }

    @Test
    fun parseCustomPageLinks_preservesQueryParamsInsideApp() {
        val kustom = com.example.core.SkyzzPageLinkParser.parse("https://app.septianfr.web.id/kustom/produk?category_id=3&q=pulsa")
        assertTrue(kustom is com.example.core.ParsedCustomLink.CustomPage)
        val kp = kustom as com.example.core.ParsedCustomLink.CustomPage
        assertEquals("produk", kp.pageId)
        assertEquals("3", kp.params["category_id"])
        assertEquals("pulsa", kp.params["q"])

        val apiLink = com.example.core.SkyzzPageLinkParser.parse("https://app.septianfr.web.id/api/v1/pages/promo?ref=banner")
        assertTrue(apiLink is com.example.core.ParsedCustomLink.CustomPage)
        val ap = apiLink as com.example.core.ParsedCustomLink.CustomPage
        assertEquals("promo", ap.pageId)
        assertEquals("banner", ap.params["ref"])

        val relLink = com.example.core.SkyzzPageLinkParser.parse("/kustom/topup?nominal=50000")
        assertTrue(relLink is com.example.core.ParsedCustomLink.CustomPage)
        assertEquals("50000", (relLink as com.example.core.ParsedCustomLink.CustomPage).params["nominal"])

        assertNull(com.example.core.SkyzzPageLinkParser.parse("https://untrusted.example.com/kustom/produk?id=1"))
    }

    @Test
    fun securityAuditor_sanitizeFlagsAcceptsDevModeRootModVpnMitmAndRejectsUnknowns() {
        val result = SecurityAuditor.sanitizeFlags(
            listOf(
                "ROOT", "dev_mode", "adb_enabled", "hooking_mod", "tamper", "emulator",
                "vpn", "PROXY", "mitm_cert", "sniffer", "non_play_store", "play_integrity_fail", "root", "random_flag"
            )
        )
        assertEquals(
            listOf(
                "root", "dev_mode", "adb_enabled", "hooking_mod", "tamper", "emulator",
                "vpn", "proxy", "mitm_cert", "sniffer", "non_play_store", "play_integrity_fail"
            ),
            result
        )
        assertFalse(result.contains("random_flag"))
    }

    @Test
    fun bluetoothPrinter_buildEscPosBytesProducesValidPayloadFor58mmAnd80mm() {
        val payload = ReceiptPayload(
            receiptId = "TRX-1001",
            type = "transaction",
            title = "Struk Transaksi PPOB",
            storeName = "Konter Reseller Jaya",
            header = "KONTER RESELLER JAYA",
            footer = "Terima kasih telah berbelanja.",
            supportText = "WA 08123456789",
            paperSize = "58mm",
            showQr = true,
            qrPayload = "https://app.septianfr.web.id/open/receipt/TRX-1001",
            status = "SUKSES",
            amountFormatted = "Rp 28.000",
            createdAt = "2026-12-07 10:00:00",
            rows = listOf(
                "ID Transaksi" to "TRX-1001",
                "Produk" to "Pulsa Telkomsel 25K",
                "Tujuan" to "081234567890"
            ),
            logoPath = "",
            baseAmount = 25000L
        )
        val bytes58 = BluetoothPrinterManager.buildEscPosBytes(payload, 58)
        val bytes80 = BluetoothPrinterManager.buildEscPosBytes(payload, 80)

        assertTrue(bytes58.isNotEmpty())
        assertTrue(bytes80.isNotEmpty())
        assertEquals(0x1B.toByte(), bytes58[0])
        assertEquals(0x40.toByte(), bytes58[1])
        assertEquals(0x1B.toByte(), bytes80[0])
        assertEquals(0x40.toByte(), bytes80[1])
        assertTrue(bytes80.size > bytes58.size)
        assertEquals(25000L, payload.baseAmount)
    }

    @Test
    fun shieldVault_decodesAllHiddenServerUrlsAndPathsAccurately() {
        assertEquals("https", com.example.security.ShieldVault.httpsScheme())
        assertEquals("app.septianfr.web.id", com.example.security.ShieldVault.trustedHost())
        assertEquals("/api/v1", com.example.security.ShieldVault.apiPathSegment())
        assertEquals("com.android.vending", com.example.security.ShieldVault.playStorePackage())
        assertEquals("https://app.septianfr.web.id", com.example.security.ShieldVault.webBase())
        assertEquals("https://app.septianfr.web.id/api/v1", com.example.security.ShieldVault.apiBase())
        assertEquals("/app/config", com.example.security.ShieldVault.pathAppConfig())
        assertEquals("/app/health", com.example.security.ShieldVault.pathAppHealth())
        assertEquals("/pages/", com.example.security.ShieldVault.pathPagesPrefix())
        assertEquals("/device/fcm-token", com.example.security.ShieldVault.pathDeviceSync())
        assertEquals("/notifications/pending", com.example.security.ShieldVault.pathNotifPending())
        assertEquals("/notifications", com.example.security.ShieldVault.pathNotifications())
        assertEquals("/auth/refresh", com.example.security.ShieldVault.pathAuthRefresh())
        assertEquals("/payments/gateways", com.example.security.ShieldVault.pathPaymentGateways())
        assertEquals("/payments/motazr-pay", com.example.security.ShieldVault.pathPaymentsMotazrPay())
        assertEquals("/qris/inquiry", com.example.security.ShieldVault.pathQrisInquiry())
        assertEquals("/qris/pay", com.example.security.ShieldVault.pathQrisPay())
        assertEquals("/qris/transfers", com.example.security.ShieldVault.pathQrisTransfers())
        assertEquals("app.motazr.com", com.example.security.ShieldVault.motazrHost())
        assertEquals("/open/motazr-pay-return", com.example.security.ShieldVault.motazrPayReturnPath())
    }

    @Test
    fun shieldVault_sealAndUnsealRoundtripAndRejectsWrongDeviceSalt() {
        val sampleJson = """{"status":true,"url":"https://app.septianfr.web.id/api/v1"}"""
        val sealed = com.example.security.ShieldVault.seal(sampleJson, "device-uuid-123")
        assertTrue(sealed.isNotBlank())
        assertFalse(sealed.contains("septianfr"))
        assertFalse(sealed.contains("status"))

        val unsealed = com.example.security.ShieldVault.unseal(sealed, "device-uuid-123")
        assertEquals(sampleJson, unsealed)

        assertNull(com.example.security.ShieldVault.unseal(sealed, "wrong-device-uuid"))
        assertNull(com.example.security.ShieldVault.unseal("tampered-plaintext", "device-uuid-123"))
    }

    @Test
    fun qrisValidator_validatesEmvQrisAndRejectsInvalidPayloads() {
        val sampleEmv = "00020101021126570011ID.CO.BRI.WWW01189360000200000123450215ID10200123456780303UMI5204549953033605802ID5912WARUNG MAJU6007JAKARTA6304ABCD"
        assertTrue(SkyzzFormatters.isValidEmvQrisString(sampleEmv))
        assertFalse(SkyzzFormatters.isValidEmvQrisString("https://evil.example.com/pay"))
        assertFalse(SkyzzFormatters.isValidEmvQrisString("short"))
    }

    @Test
    fun parseAppLinkUrl_supportsMotazrPayReturnAndQrisRoutes() {
        val retRoute = SkyzzFormatters.parseAppLinkUrl("https://app.septianfr.web.id/open/motazr-pay-return?client_ref=MPY12345")
        assertEquals(AppLinkRoute.OpenNative("motazr_pay_return", "MPY12345"), retRoute)

        val qrisRoute = SkyzzFormatters.parseAppLinkUrl("https://app.septianfr.web.id/open/qris_scanner")
        assertEquals(AppLinkRoute.OpenNative("qris_scanner", ""), qrisRoute)
    }
}
