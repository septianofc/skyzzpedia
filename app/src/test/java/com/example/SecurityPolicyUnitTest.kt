package com.example

import com.example.core.SecurityAuditor
import com.example.security.PlayIntegrityModule
import com.example.security.ShieldVault
import com.example.security.TamperAndModDetector
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotEquals
import org.junit.Assert.assertTrue
import org.junit.Test

class SecurityPolicyUnitTest {

    @Test
    fun shieldVault_pathSecurityChallengeMatchesBackendRoute() {
        assertEquals("/security/challenge", ShieldVault.pathSecurityChallenge())
        assertEquals("https://app.septianfr.web.id/api/v1", ShieldVault.apiBase())
    }

    @Test
    fun playIntegrity_computeRequestHashNormalizesPathAndIsDeterministic() {
        val h1 = PlayIntegrityModule.computeRequestHash("post", "/auth/login?foo=bar", "DEV-001", "chal-abc")
        val h2 = PlayIntegrityModule.computeRequestHash("POST", "auth/login", "DEV-001", "chal-abc")
        val h3 = PlayIntegrityModule.computeRequestHash("POST", "/transactions", "DEV-001", "chal-abc")
        val h4 = PlayIntegrityModule.computeRequestHash("POST", "/auth/login", "DEV-002", "chal-abc")
        val h5 = PlayIntegrityModule.computeRequestHash("POST", "/auth/login", "DEV-001", "chal-xyz")

        assertEquals(64, h1.length)
        assertEquals(h1, h2)
        assertNotEquals(h1, h3)
        assertNotEquals(h1, h4)
        assertNotEquals(h1, h5)
    }

    @Test
    fun tamperDetector_parseTracerPidHandlesZeroAttachedAndMissing() {
        val cleanStatus = """
            Name:   skyzz.app
            State:  S (sleeping)
            TracerPid:	0
            Uid:    10245   10245   10245   10245
        """.trimIndent()
        val tracedStatus = """
            Name:   skyzz.app
            TracerPid:  4192
        """.trimIndent()
        val missingStatus = "Name: skyzz.app\nPid: 100"

        assertEquals(0, TamperAndModDetector.parseTracerPid(cleanStatus))
        assertEquals(4192, TamperAndModDetector.parseTracerPid(tracedStatus))
        assertEquals(0, TamperAndModDetector.parseTracerPid(missingStatus))
    }

    @Test
    fun tamperDetector_hasFridaPortInProcNetTcpDetects27042And27043Only() {
        val cleanProcNet = """
              sl  local_address rem_address   st tx_queue rx_queue tr tm->when retrnsmt   uid  timeout inode
               0: 0100007F:0050 00000000:0000 0A 00000000:00000000 00:00000000 00000000     0        0 1000
               1: 00000000:01BB 00000000:0000 0A 00000000:00000000 00:00000000 00000000     0        0 1001
        """.trimIndent()
        val fridaProcNet27042 = cleanProcNet + "\n   2: 0100007F:69A2 00000000:0000 0A 00000000:00000000 00:00000000 00000000 0 0 1002"
        val fridaProcNet27043 = cleanProcNet + "\n   2: 00000000000000000000000000000000:69a3 00000000000000000000000000000000:0000 0A 0 0 0 0 0 0 1003"

        assertFalse(TamperAndModDetector.hasFridaPortInProcNetTcp(cleanProcNet))
        assertTrue(TamperAndModDetector.hasFridaPortInProcNetTcp(fridaProcNet27042))
        assertTrue(TamperAndModDetector.hasFridaPortInProcNetTcp(fridaProcNet27043))
    }

    @Test
    fun tamperDetector_isClonedOrVirtualEnvironmentFlagsClonesAndAllowsCleanInstall() {
        val pkg = "com.skyzzpediapay.app.id"

        assertFalse(
            TamperAndModDetector.isClonedOrVirtualEnvironment(
                sourceDir = "/data/app/~~abc123/$pkg-xyz==/base.apk",
                filesDirPath = "/data/user/0/$pkg/files",
                userProfileId = 0,
                expectedPackage = pkg,
                mapsText = "/data/app/~~abc123/$pkg-xyz==/lib/arm64/libapp.so"
            )
        )

        assertTrue(
            TamperAndModDetector.isClonedOrVirtualEnvironment(
                sourceDir = "/data/app/~~abc123/$pkg-xyz==/base.apk",
                filesDirPath = "/data/user/999/$pkg/files",
                userProfileId = 999,
                expectedPackage = pkg,
                mapsText = ""
            )
        )

        assertTrue(
            TamperAndModDetector.isClonedOrVirtualEnvironment(
                sourceDir = "/data/user/0/com.lbe.parallel.intl/app_clone/base.apk",
                filesDirPath = "/data/user/0/com.lbe.parallel.intl/virtual/$pkg/files",
                userProfileId = 0,
                expectedPackage = pkg,
                mapsText = ""
            )
        )

        assertTrue(
            TamperAndModDetector.isClonedOrVirtualEnvironment(
                sourceDir = "/data/app/~~abc123/$pkg-xyz==/base.apk",
                filesDirPath = "/data/user/0/com.other.sandbox/files",
                userProfileId = 0,
                expectedPackage = pkg,
                mapsText = ""
            )
        )
    }

    @Test
    fun tamperDetector_isPackageIdentityMismatchDetectsSpoofing() {
        val official = "com.skyzzpediapay.app.id"
        assertFalse(TamperAndModDetector.isPackageIdentityMismatch(official, official, official))
        assertTrue(TamperAndModDetector.isPackageIdentityMismatch("com.clone.spoof", official, official))
        assertTrue(TamperAndModDetector.isPackageIdentityMismatch(official, "com.spoof.appinfo", official))
    }

    @Test
    fun tamperDetector_isClonedOrVirtualEnvironmentAllowsCleanRomMapsAndRandomBase64Paths() {
        val pkg = "com.skyzzpediapay.app.id"
        val cleanXiaomiMaps = """
            7a10000000-7a10100000 r--p 00000000 fd:00 100 /apex/com.android.adservices/priv-app/SdkSandbox/SdkSandbox.apk
            7a10200000-7a10300000 r-xp 00000000 fd:00 101 /data/app/~~vAppClone123==/$pkg-xyz==/lib/arm64/libapp.so
            7a10400000-7a10500000 r--p 00000000 fd:00 102 /system_ext/framework/miui-framework.jar
        """.trimIndent()

        assertFalse(
            TamperAndModDetector.isClonedOrVirtualEnvironment(
                sourceDir = "/data/app/~~vAppClone123==/$pkg-xyz==/base.apk",
                filesDirPath = "/data/user/0/$pkg/files",
                userProfileId = 0,
                expectedPackage = pkg,
                mapsText = cleanXiaomiMaps
            )
        )

        assertTrue(
            TamperAndModDetector.isClonedOrVirtualEnvironment(
                sourceDir = "/data/app/~~abc==/$pkg-xyz==/base.apk",
                filesDirPath = "/data/user/0/$pkg/files",
                userProfileId = 0,
                expectedPackage = pkg,
                mapsText = cleanXiaomiMaps + "\n7a10600000-7a10700000 r-xp 00000000 fd:00 103 /data/local/tmp/libblackbox.so"
            )
        )
    }

    @Test
    fun tamperDetector_extractsV2AndV3SigningCertificateSha256DirectlyFromApkBlock() {
        val fakeCert = byteArrayOf(0x30, 0x82.toByte(), 0x01, 0x22, 0x11, 0x22, 0x33, 0x44, 0x55)
        val expectedSha = TamperAndModDetector.computeSha256Colon(fakeCert)

        fun buildSchemeValue(certBytes: ByteArray): ByteArray {
            val certs = java.nio.ByteBuffer.allocate(4 + certBytes.size).order(java.nio.ByteOrder.LITTLE_ENDIAN)
                .putInt(certBytes.size).put(certBytes).array()
            val signedData = java.nio.ByteBuffer.allocate(4 + 4 + 4 + certs.size).order(java.nio.ByteOrder.LITTLE_ENDIAN)
                .putInt(4).putInt(0x01020304) // digestsLen + 4 bytes digest placeholder
                .putInt(certs.size).put(certs)
                .array()
            val signer = java.nio.ByteBuffer.allocate(4 + signedData.size).order(java.nio.ByteOrder.LITTLE_ENDIAN)
                .putInt(signedData.size).put(signedData)
                .array()
            val signers = java.nio.ByteBuffer.allocate(4 + signer.size).order(java.nio.ByteOrder.LITTLE_ENDIAN)
                .putInt(signer.size).put(signer)
                .array()
            return java.nio.ByteBuffer.allocate(4 + signers.size).order(java.nio.ByteOrder.LITTLE_ENDIAN)
                .putInt(signers.size).put(signers)
                .array()
        }

        val v3Val = buildSchemeValue(fakeCert)
        val pairLen = 4L + v3Val.size
        val blockSize = 8L + pairLen + 24L // pairs + footer(24)
        val cdOffset = 64L + 8L + blockSize // 64 bytes fake ZIP entries + header(8) + blockSize

        val apkBytes = java.io.ByteArrayOutputStream()
        apkBytes.write(ByteArray(64)) // ZIP entries placeholder

        val headerBuf = java.nio.ByteBuffer.allocate(8).order(java.nio.ByteOrder.LITTLE_ENDIAN).putLong(blockSize)
        apkBytes.write(headerBuf.array())

        val pairHeader = java.nio.ByteBuffer.allocate(12).order(java.nio.ByteOrder.LITTLE_ENDIAN)
            .putLong(pairLen).putInt(0xf05368c0.toInt())
        apkBytes.write(pairHeader.array())
        apkBytes.write(v3Val)

        val footerBuf = java.nio.ByteBuffer.allocate(24).order(java.nio.ByteOrder.LITTLE_ENDIAN)
            .putLong(blockSize)
            .put("APK Sig Block 42".toByteArray(Charsets.US_ASCII))
        apkBytes.write(footerBuf.array())

        val eocd = java.nio.ByteBuffer.allocate(22).order(java.nio.ByteOrder.LITTLE_ENDIAN)
            .putInt(0x06054b50)
            .putShort(0).putShort(0).putShort(0).putShort(0)
            .putInt(0)
            .putInt(cdOffset.toInt())
            .putShort(0)
        apkBytes.write(eocd.array())

        val tmp = java.io.File.createTempFile("test_signed", ".apk")
        try {
            tmp.writeBytes(apkBytes.toByteArray())
            val actual = TamperAndModDetector.getDirectApkSigningSha256(tmp.absolutePath)
            assertEquals(expectedSha, actual)
        } finally {
            tmp.delete()
        }
    }

    @Test
    fun securityAuditor_sanitizeFlagsPreservesIdentityAndCloneSignals() {
        val sanitized = SecurityAuditor.sanitizeFlags(
            listOf(
                "CLONED_APP",
                "identity_mismatch",
                "SIGNATURE_SPOOFED",
                "debugger",
                "hooking_mod",
                "invalid_injected_flag"
            )
        )
        assertEquals(
            listOf("cloned_app", "identity_mismatch", "signature_spoofed", "debugger", "hooking_mod"),
            sanitized
        )
    }

    @Test
    fun shieldVault_allObfuscatedApiPathsDecodeAccurately() {
        val expected = listOf(
            "/transactions" to ShieldVault.pathTransactions(),
            "/wallet/history" to ShieldVault.pathWalletHistory(),
            "/wallet/topup" to ShieldVault.pathWalletTopup(),
            "/wallet/topups" to ShieldVault.pathWalletTopups(),
            "/payments" to ShieldVault.pathPayments(),
            "/payments/motazr" to ShieldVault.pathPaymentsMotazr(),
            "/payment-methods" to ShieldVault.pathPaymentMethods(),
            "/daget" to ShieldVault.pathDaget(),
            "/auth/login" to ShieldVault.pathAuthLogin(),
            "/auth/register" to ShieldVault.pathAuthRegister(),
            "/auth/google" to ShieldVault.pathAuthGoogle(),
            "/auth/logout" to ShieldVault.pathAuthLogout(),
            "/auth/account-deletion" to ShieldVault.pathAuthAccountDeletion(),
            "/auth/pin" to ShieldVault.pathAuthPin(),
            "/auth/verify-pin" to ShieldVault.pathAuthVerifyPin(),
            "/auth/appeal" to ShieldVault.pathAuthAppeal(),
            "/points/convert" to ShieldVault.pathPointsConvert(),
            "/deeplinks/resolve" to ShieldVault.pathDeeplinksResolve()
        )
        expected.forEach { (plain, actual) ->
            assertEquals(plain, actual)
            assertEquals(plain, ShieldVault.reveal(ShieldVault.scramble(plain)))
        }
    }

    @Test
    fun paymentAndDagetModels_supportPendingGuardCancelAndCustomStyle() {
        val inv = com.example.core.MotazrInvoice(
            uuid = "uuid-motazr-123",
            clientRef = "MTZ20261208001",
            topupId = 42L,
            topupCode = "TOP20261208001",
            amount = 50_000L,
            uniqueCode = 317,
            total = 50_317L,
            duplicateFlag = false,
            paymentUrl = "https://app.motazr.com/pay/uuid-motazr-123",
            status = "pending",
            expiresAt = "2026-12-08 21:00:00",
            paidAt = "",
            cancelledAt = "",
            createdAt = "2026-12-08 20:00:00"
        )
        val pendingOutcome = com.example.core.MotazrCreateOutcome.PendingExists(
            message = "Pembayaran pending masih aktif",
            activeInvoice = inv,
            activeTopup = null
        )
        assertEquals("uuid-motazr-123", pendingOutcome.activeInvoice?.uuid)
        assertEquals(50_317L, pendingOutcome.activeInvoice?.total)

        val dg = com.example.core.DagetInfo(
            code = "DG8899",
            title = "Daget Jumat Berkah",
            note = "Semoga berkah",
            creatorName = "Skyzz",
            totalAmount = 25_000L,
            remainingAmount = 15_000L,
            maxClaims = 5,
            claimedCount = 2,
            splitType = "random",
            requiresPin = false,
            status = "active",
            expiresAt = "",
            alreadyClaimed = false,
            myClaimAmount = 0L,
            shareUrl = "https://app.septianfr.web.id/daget/DG8899",
            customStyle = "emerald"
        )
        assertEquals("emerald", dg.customStyle)
    }

    @Test
    fun featureFlags_turnstileAndStrictPlayIntegrityDefaults() {
        val flags = com.example.core.FeatureFlags()
        assertFalse(flags.turnstileEnabled)
        assertEquals("", flags.turnstileSiteKey)
        assertEquals("turnstile-gate", flags.turnstileGateSlug)
        assertTrue(flags.turnstileGateStrict)
        assertFalse(flags.recaptchaV3Enabled)
        assertEquals("", flags.recaptchaV3SiteKey)
        assertFalse(flags.recaptchaV3AllForms)
        assertEquals(0.5, flags.recaptchaV3MinScore, 0.001)
        assertFalse(flags.strictRegisterPlayIntegrity)

        val enabled = com.example.core.FeatureFlags(
            turnstileEnabled = true,
            turnstileSiteKey = "0x4AAAAAAA_test_key",
            turnstileGateSlug = "gerbang-aman",
            turnstileGateUrl = "https://app.septianfr.web.id/gerbang-aman",
            turnstileGateStrict = true,
            recaptchaV3Enabled = true,
            recaptchaV3SiteKey = "6LcTestSiteKey",
            recaptchaV3AllForms = true,
            recaptchaV3MinScore = 0.7,
            strictRegisterPlayIntegrity = true
        )
        assertTrue(enabled.turnstileEnabled)
        assertEquals("0x4AAAAAAA_test_key", enabled.turnstileSiteKey)
        assertEquals("gerbang-aman", enabled.turnstileGateSlug)
        assertEquals("https://app.septianfr.web.id/gerbang-aman", enabled.turnstileGateUrl)
        assertTrue(enabled.recaptchaV3Enabled)
        assertEquals("6LcTestSiteKey", enabled.recaptchaV3SiteKey)
        assertTrue(enabled.recaptchaV3AllForms)
        assertEquals(0.7, enabled.recaptchaV3MinScore, 0.001)
        assertTrue(enabled.strictRegisterPlayIntegrity)
    }

    @Test
    fun skyzzEngine_deriveDeviceUuidFromAndroidIdIsDeterministicAndRejectsLegacyStub() {
        assertEquals(null, com.example.core.SkyzzEngine.deriveDeviceUuidFromAndroidId(null))
        assertEquals(null, com.example.core.SkyzzEngine.deriveDeviceUuidFromAndroidId("   "))
        assertEquals(null, com.example.core.SkyzzEngine.deriveDeviceUuidFromAndroidId("9774d56d682e549c"))

        val idA1 = com.example.core.SkyzzEngine.deriveDeviceUuidFromAndroidId("a1b2c3d4e5f60708", "com.skyzzpediapay.app.id")
        val idA2 = com.example.core.SkyzzEngine.deriveDeviceUuidFromAndroidId("a1b2c3d4e5f60708", "com.skyzzpediapay.app.id")
        val idB = com.example.core.SkyzzEngine.deriveDeviceUuidFromAndroidId("ffffffff11112222", "com.skyzzpediapay.app.id")

        assertTrue(idA1 != null && idA1.startsWith("AND-") && idA1.length == 20)
        assertEquals(idA1, idA2)
        assertNotEquals(idA1, idB)
    }

    @Test
    fun webView_isAllowedTurnstileSubframeUrlEnforcesHttpsAndTrustedHosts() {
        assertTrue(com.example.ui.webview.isAllowedTurnstileSubframeUrl("https://challenges.cloudflare.com/cdn-cgi/challenge-platform/h/b/turnstile/if/ov2", "app.septianfr.web.id"))
        assertTrue(com.example.ui.webview.isAllowedTurnstileSubframeUrl("https://widget.challenges.cloudflare.com/turnstile", "app.septianfr.web.id"))
        assertTrue(com.example.ui.webview.isAllowedTurnstileSubframeUrl("https://app.septianfr.web.id/turnstile-gate?mode=widget&purpose=login", "app.septianfr.web.id"))
        assertTrue(com.example.ui.webview.isAllowedTurnstileSubframeUrl("https://www.google.com/recaptcha/api2/anchor?k=test", "app.septianfr.web.id"))
        assertTrue(com.example.ui.webview.isAllowedTurnstileSubframeUrl("https://www.gstatic.com/recaptcha/releases/v1/recaptcha.js", "app.septianfr.web.id"))
        assertTrue(com.example.ui.webview.isAllowedTurnstileSubframeUrl("https://www.recaptcha.net/recaptcha/api2/bframe", "app.septianfr.web.id"))

        assertFalse(com.example.ui.webview.isAllowedTurnstileSubframeUrl("http://challenges.cloudflare.com/turnstile", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isAllowedTurnstileSubframeUrl("http://app.septianfr.web.id/turnstile-gate", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isAllowedTurnstileSubframeUrl("https://evil-challenges.cloudflare.com.attacker.test/", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isAllowedTurnstileSubframeUrl("https://google.com.attacker.test/recaptcha", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isAllowedTurnstileSubframeUrl("javascript:alert(1)", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isAllowedTurnstileSubframeUrl(null, "app.septianfr.web.id"))
    }

    @Test
    fun shieldVault_membershipPathsDecodeAccurately() {
        assertEquals("/membership/plans", ShieldVault.pathMembershipPlans())
        assertEquals("/membership/subscribe", ShieldVault.pathMembershipSubscribe())
        assertEquals("/membership/subscriptions", ShieldVault.pathMembershipSubscriptions())
    }

    @Test
    fun upgradedModels_supportLoadingOverlayAllowTopupVisibilityAndPageModes() {
        val loadingCfg = com.example.core.LoadingOverlayConfig(
            type = "gif",
            mediaUrl = "https://app.septianfr.web.id/assets/loader.gif",
            text = "Memuat data..."
        )
        assertEquals("gif", loadingCfg.type)
        assertEquals("Memuat data...", loadingCfg.text)

        val blockedMethod = com.example.core.PaymentMethodOption(
            code = "motazr_pay",
            name = "Pembayaran Instan",
            methodType = "gateway",
            topupMode = "auto",
            accountNumber = "",
            accountName = "",
            qrisImageUrl = "",
            adminFee = 0L,
            minAmount = 10_000L,
            maxAmount = 5_000_000L,
            requiresProof = false,
            instructions = "",
            allowTopup = false,
            topupBlockReason = "Metode dibatasi sementara"
        )
        assertFalse(blockedMethod.allowTopup)
        assertEquals("Metode dibatasi sementara", blockedMethod.topupBlockReason)

        val publicDaget = com.example.core.DagetInfo(
            code = "PUB777",
            title = "Amplop Publik",
            note = "Ambil cepat",
            creatorName = "Admin",
            totalAmount = 50_000L,
            remainingAmount = 50_000L,
            maxClaims = 10,
            claimedCount = 0,
            splitType = "random",
            requiresPin = false,
            status = "active",
            expiresAt = "",
            alreadyClaimed = false,
            myClaimAmount = 0L,
            shareUrl = "https://app.septianfr.web.id/daget/PUB777",
            customStyle = "sunset",
            visibility = "public",
            remainingSlots = 10
        )
        assertEquals("public", publicDaget.visibility)
        assertEquals(10, publicDaget.remainingSlots)

        val specPage = com.example.core.RenderedPage(
            pageId = "promo_native",
            name = "Promo Native",
            pageType = "kotlin_spec",
            version = 2,
            cacheId = "c2",
            html = "",
            requiresLogin = false,
            pageMode = "kotlin_spec",
            externalUrl = "",
            kotlinSpec = """{"title":"Promo","sections":[]}""",
            pageCategory = "promo"
        )
        assertEquals("kotlin_spec", specPage.pageMode)
        assertEquals("promo", specPage.pageCategory)
    }

    @Test
    fun googleSignIn_featureFlagsIncludeWebClientId() {
        val defaultFlags = com.example.core.FeatureFlags()
        assertTrue(defaultFlags.googleLoginEnabled)
        assertEquals("", defaultFlags.googleWebClientId)

        val configured = com.example.core.FeatureFlags(
            googleLoginEnabled = true,
            googleWebClientId = "1234567890-abcdef.apps.googleusercontent.com"
        )
        assertTrue(configured.googleLoginEnabled)
        assertEquals("1234567890-abcdef.apps.googleusercontent.com", configured.googleWebClientId)
    }

    @Test
    fun shieldVault_deviceKeyPathsDecodeAccurately() {
        assertEquals("/device/key/register", ShieldVault.pathDeviceKeyRegister())
        assertEquals("/device/key/status", ShieldVault.pathDeviceKeyStatus())
    }

    @Test
    fun canonicalPayloadBuilder_normalizesPathsHashesBodiesAndBuildsCanonicalStrings() {
        val builder = com.example.security.CanonicalPayloadBuilder

        assertEquals("/app/config", builder.normalizeApiPath("/api/v1/app/config"))
        assertEquals("/transactions", builder.normalizeApiPath("/api/v1/index.php/transactions/"))
        assertEquals("/", builder.normalizeApiPath("/api/v1/"))

        assertEquals(
            "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
            builder.computeBodySha256(null, null)
        )
        assertEquals(
            "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
            builder.computeBodySha256(ByteArray(0), "application/json")
        )
        assertEquals(
            "MULTIPART_FORM",
            builder.computeBodySha256(byteArrayOf(1, 2, 3), "multipart/form-data; boundary=abc")
        )

        val jsonSha = builder.computeBodySha256("""{"amount":50000}""".toByteArray(), "application/json; charset=utf-8")
        assertEquals(64, jsonSha.length)
        assertEquals(jsonSha, builder.sha256Hex("""{"amount":50000}""".toByteArray()))

        val canonicalGet = builder.buildCanonicalString(
            method = "get",
            cleanApiPath = "/transactions",
            rawQuery = "?status=pending&q=pulsa",
            timestampSec = "1765432100",
            nonce = "nonce12345678",
            deviceUuid = "AND-001",
            keyId = "deadbeef01234567deadbeef01234567",
            bodySha256 = builder.EMPTY_BODY_SHA256
        )
        assertEquals(
            "GET\n/transactions\nstatus=pending&q=pulsa\n1765432100\nnonce12345678\nAND-001\ndeadbeef01234567deadbeef01234567\ne3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
            canonicalGet
        )

        val proof = builder.buildChallengeProofPayload("chal99", "AND-001", "kid01")
        assertEquals("chal99|AND-001|kid01", proof)
    }

    @Test
    fun shieldVault_sealAndUnsealRoundTripsAndRejectsWrongSaltOrTamper() {
        val salt = "AND-0011223344556677"
        val secret = "eyJhbGciOiJSUzI1NiJ9.token_payload.sig"
        val sealed = ShieldVault.seal(secret, salt)
        assertTrue(sealed.startsWith("${ShieldVault.cachePrefix()}:"))
        assertFalse(sealed.contains(secret))
        assertEquals(secret, ShieldVault.unseal(sealed, salt))
        assertEquals(null, ShieldVault.unseal(sealed, "AND-DIFFERENT-SALT"))
        assertEquals(null, ShieldVault.unseal("${ShieldVault.cachePrefix()}:deadbeef", salt))
        assertEquals(null, ShieldVault.unseal(secret, salt))
    }

    @Test
    fun webView_isTrustedBridgeUrlRestrictsPrivilegedOriginStrictly() {
        assertTrue(com.example.ui.webview.isTrustedBridgeUrl("https://app.septianfr.web.id/pages/home", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isTrustedBridgeUrl("about:blank", "app.septianfr.web.id"))

        assertFalse(com.example.ui.webview.isTrustedBridgeUrl("http://app.septianfr.web.id/pages/home", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isTrustedBridgeUrl("https://evil.example.com/phish", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isTrustedBridgeUrl("https://app.septianfr.web.id.evil.test/", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isTrustedBridgeUrl("javascript:alert(1)", "app.septianfr.web.id"))
        assertFalse(com.example.ui.webview.isTrustedBridgeUrl("", "app.septianfr.web.id"))
    }

    @Test
    fun qrisScanner_computeQrBitmapSampleSizeCapsLargePhotosSafely() {
        assertEquals(1, com.example.ui.computeQrBitmapSampleSize(800, 600, 1024))
        assertEquals(2, com.example.ui.computeQrBitmapSampleSize(2048, 1536, 1024))
        assertEquals(4, com.example.ui.computeQrBitmapSampleSize(4000, 3000, 1024))
        assertEquals(1, com.example.ui.computeQrBitmapSampleSize(0, 0, 1024))
    }

    @Test
    fun uiActionGuard_blocksDoubleTapWithinCooldownAndAllowsAfterCooldown() {
        val guard = com.example.ui.UiActionGuard(minIntervalMs = 500L)
        assertTrue(guard.allow(nowMs = 1000L))
        assertFalse(guard.allow(nowMs = 1150L))
        assertFalse(guard.allow(nowMs = 1499L))
        assertTrue(guard.allow(nowMs = 1500L))
    }

    @Test
    fun pullHoldRefreshController_requiresScrollTopAndThreeSecondContinuousHold() {
        val ctrl = com.example.ui.PullHoldRefreshController(holdDurationMs = 3_000L, downThresholdPx = 140f)

        // When scrolled down (scrollY > 0), drag must not activate hold
        ctrl.onTouchDown(scrollY = 25, y = 100f)
        assertFalse(ctrl.onTouchMove(scrollY = 25, y = 320f, nowMs = 1000L))
        assertFalse(ctrl.isHolding)

        // When at top (scrollY == 0), drag activates hold; early release resets without triggering
        ctrl.onTouchDown(scrollY = 0, y = 100f)
        assertFalse(ctrl.onTouchMove(scrollY = 0, y = 300f, nowMs = 2000L))
        assertTrue(ctrl.isHolding)
        assertFalse(ctrl.tick(nowMs = 4999L))
        assertEquals(1, ctrl.remainingSeconds)
        ctrl.onTouchRelease()
        assertFalse(ctrl.isHolding)
        assertFalse(ctrl.triggered)

        // Continuous 3000ms hold triggers exactly once
        ctrl.onTouchDown(scrollY = 0, y = 100f)
        ctrl.onTouchMove(scrollY = 0, y = 300f, nowMs = 10_000L)
        assertFalse(ctrl.tick(nowMs = 12_999L))
        assertTrue(ctrl.tick(nowMs = 13_000L))
        assertTrue(ctrl.triggered)
        assertFalse(ctrl.isHolding)
    }

    @Test
    fun qrisScanner_decodeQrisFromYPlane_handlesInvalidBuffersAndDecodesSyntheticQrAcrossCropAndFullFrame() {
        val reader = com.google.zxing.qrcode.QRCodeReader()
        val hints = mapOf(
            com.google.zxing.DecodeHintType.TRY_HARDER to true,
            com.google.zxing.DecodeHintType.ALSO_INVERTED to true
        )
        assertEquals(null, com.example.ui.decodeQrisFromYPlane(ByteArray(0), 100, 100, 0, reader, hints))
        assertEquals(null, com.example.ui.decodeQrisFromYPlane(ByteArray(100), 0, 100, 0, reader, hints))

        val payload = "00020101021126570011ID.CO.BRI.WWW01189360000201001234565204549953033605802ID5911SKYZZ PEDIA6007JAKARTA6304ABCD"
        val matrix = com.google.zxing.qrcode.QRCodeWriter().encode(payload, com.google.zxing.BarcodeFormat.QR_CODE, 240, 240)
        val width = 400
        val height = 400
        val yBytes = ByteArray(width * height) { 255.toByte() }
        val offsetX = (width - matrix.width) / 2
        val offsetY = (height - matrix.height) / 2
        for (y in 0 until matrix.height) {
            for (x in 0 until matrix.width) {
                if (matrix.get(x, y)) {
                    yBytes[(offsetY + y) * width + (offsetX + x)] = 0
                }
            }
        }

        // Frame 0 uses center 70% ROI crop; frame 3 uses full frame
        assertEquals(payload, com.example.ui.decodeQrisFromYPlane(yBytes, width, height, frameIndex = 0, reader = reader, hints = hints))
        assertEquals(payload, com.example.ui.decodeQrisFromYPlane(yBytes, width, height, frameIndex = 3, reader = reader, hints = hints))
    }

    @Test
    fun suspendedAccountInfo_distinguishesPermanentVsTemporarySuspension() {
        val temp = com.example.core.SuspendedAccountInfo(
            email = "member@skyzz.id",
            reason = "Verifikasi transaksi",
            suspensionType = "temporary",
            suspendedAt = "2026-12-12 10:00:00",
            supportWhatsapp = "628123456789"
        )
        val perm = temp.copy(suspensionType = "permanent", reason = "Pelanggaran berat")
        assertFalse(temp.suspensionType.equals("permanent", ignoreCase = true))
        assertTrue(perm.suspensionType.equals("permanent", ignoreCase = true))
    }
}
