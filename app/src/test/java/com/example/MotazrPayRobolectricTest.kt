package com.example

import com.example.core.SkyzzEngine
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config

@RunWith(RobolectricTestRunner::class)
@Config(sdk = [36])
class MotazrPayRobolectricTest {

    @Test
    fun parseDualGatewayBundleAndInvoices_matchesBackendContract() {
        val gwJson = JSONObject(
            """
            {
              "gateways": [
                {"code": "motazr", "name": "MotaZR Direct", "min_amount": 10000, "max_amount": 5000000, "flow": "direct_code"},
                {"code": "motazr_pay", "name": "MotaZR Pay", "min_amount": 10000, "max_amount": 10000000, "flow": "webview", "allowed_methods": ["qris", "va", "ewallet"]}
              ],
              "default_gateway": "motazr_pay",
              "detail_mode": "native",
              "custom_template_id": "motazr_pay_detail",
              "qris_disbursement": {
                "enabled": true,
                "min_amount": 1000,
                "max_amount": 2000000,
                "daily_limit": 5000000,
                "today_spent": 50000,
                "remaining_daily_limit": 4950000
              }
            }
            """.trimIndent()
        )
        val bundle = SkyzzEngine.parsePaymentGatewaysBundle(gwJson)
        assertEquals("motazr_pay", bundle.defaultGateway)
        assertEquals("native", bundle.detailMode)
        assertEquals(2, bundle.gateways.size)
        assertEquals(listOf("qris", "va", "ewallet"), bundle.gateways[1].allowedMethods)
        assertTrue(bundle.qrisConfig.enabled)
        assertEquals(4950000L, bundle.qrisConfig.remainingDailyLimit)

        val invJson = JSONObject(
            """
            {
              "uuid": "MPY-UUID-99",
              "client_ref": "MPY123",
              "gateway": "motazr_pay",
              "payment_method": "qris",
              "payment_channel": "QRIS",
              "amount": 50000,
              "gateway_fee": 750,
              "total": 50750,
              "payment_url": "https://app.motazr.com/bayar/MPY-UUID-99",
              "status": "pending"
            }
            """.trimIndent()
        )
        val inv = SkyzzEngine.parseMotazrInvoice(invJson)
        assertEquals("motazr_pay", inv.gateway)
        assertEquals(750L, inv.gatewayFee)
        assertEquals(50750L, inv.total)
        assertEquals("https://app.motazr.com/bayar/MPY-UUID-99", inv.paymentUrl)

        val inqJson = JSONObject(
            """
            {
              "qr_string": "0002010102116304ABCD",
              "merchant_name": "Kopi Nusantara",
              "merchant_nmid": "ID1020304050",
              "merchant_city": "Jakarta",
              "qris_type": "dynamic",
              "is_amount_editable": false,
              "amount": 25000,
              "fee": 500,
              "total": 25500,
              "min_amount": 1000,
              "max_amount": 2000000,
              "user_balance": 120000,
              "has_trx_pin": true
            }
            """.trimIndent()
        )
        val inquiry = SkyzzEngine.parseQrisInquiryResult(inqJson)
        assertEquals("Kopi Nusantara", inquiry.merchantName)
        assertFalse(inquiry.isAmountEditable)
        assertEquals(25500L, inquiry.total)
        assertTrue(inquiry.hasTrxPin)

        val qrisTrJson = JSONObject(
            """
            {
              "client_ref": "QRS999",
              "uuid": "TRF-888",
              "merchant_name": "Kopi Nusantara",
              "merchant_nmid": "ID1020304050",
              "amount": 25000,
              "fee": 500,
              "total_deducted": 25500,
              "rrn": "412345678901",
              "status": "success"
            }
            """.trimIndent()
        )
        val qrisTr = SkyzzEngine.parseQrisTransferItem(qrisTrJson)
        assertEquals("Kopi Nusantara", qrisTr.merchantName)
        assertEquals(25500L, qrisTr.totalDeducted)
        assertEquals("412345678901", qrisTr.rrn)
        assertEquals("success", qrisTr.status)
    }

    @Test
    fun buildFeaturesJson_serializesGoogleWebClientId() {
        val cfg = com.example.core.AppBootstrapConfig(
            appId = "APP-SKYZZ-001",
            appName = "Skyzz Pedia",
            storeName = "Skyzz Pedia",
            cacheId = "v1",
            cacheEnabled = true,
            websiteUrl = "https://app.septianfr.web.id",
            privacyPolicyUrl = "https://app.septianfr.web.id/privacy-policy",
            termsUrl = "https://app.septianfr.web.id/kebijakan-layanan",
            accountDeletionUrl = "https://app.septianfr.web.id/akun/account-deletion",
            adminWhatsapp = "",
            maintenanceMode = false,
            maintenanceMessage = "",
            theme = com.example.core.ThemeConfig(),
            versionControl = com.example.core.VersionControlConfig(
                latestVersion = "v1.0.0.0",
                latestVersionCode = 1,
                minVersionCode = 1,
                needsUpdate = false,
                forceUpdate = false,
                downloadUrl = "",
                playStoreUrl = "",
                message = "",
                changelog = emptyList()
            ),
            features = com.example.core.FeatureFlags(
                googleLoginEnabled = true,
                googleWebClientId = "1234567890-abcdef.apps.googleusercontent.com"
            ),
            navigation = emptyList(),
            unreadNotifications = 0,
            user = null
        )
        val json = JSONObject(SkyzzEngine.buildFeaturesJson(cfg))
        assertTrue(json.getBoolean("google_login_enabled"))
        assertEquals("1234567890-abcdef.apps.googleusercontent.com", json.getString("google_web_client_id"))
    }
}
