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
}
