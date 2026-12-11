package com.example.security

import android.content.Context
import android.content.pm.ApplicationInfo
import android.content.pm.PackageManager
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import android.os.Build
import android.os.Debug
import android.os.Process
import com.example.BuildConfig
import java.io.File
import java.io.RandomAccessFile
import java.net.NetworkInterface
import java.nio.ByteBuffer
import java.nio.ByteOrder
import java.security.KeyStore
import java.security.MessageDigest
import java.util.jar.JarFile

data class TamperCheckResult(
    val isHookedOrModded: Boolean,
    val isDebuggerAttached: Boolean,
    val isDebuggableBuild: Boolean,
    val isEmulator: Boolean,
    val isVpnActive: Boolean,
    val isProxyActive: Boolean,
    val hasUserCaCert: Boolean,
    val snifferPackage: String?,
    val signatureSha256: String,
    val zipSignatureSha256: String,
    val apkSourcePath: String,
    val tracerPid: Int,
    val isClonedOrVirtual: Boolean,
    val isIdentityMismatch: Boolean,
    val reasons: List<String>
)

/**
 * Multi-layer Anti-Tamper, Anti-Clone, Anti-Identity-Spoofing, Anti-Hooking & MITM/VPN Detector.
 * Independently cross-checks PackageManager against direct APK JAR/ZIP signer certificates,
 * /proc/self/status TracerPid, /proc/self/maps loaded artifacts, /proc/net/tcp Frida sockets,
 * ClassLoader reflection for Xposed/LSPosed, multi-user UID / dual-space container paths, and VPN/MITM CAs.
 */
object TamperAndModDetector {

    private val hookingAndModPackages = listOf(
        "de.robv.android.xposed.installer",
        "org.meowcat.edxposed.manager",
        "org.lsposed.manager",
        "com.saurik.substrate",
        "com.chelpus.lackypatch",
        "com.dimonvideo.luckypatcher",
        "com.android.vending.billing.InAppBillingService.COIN",
        "com.android.vending.billing.InAppBillingService.LACK",
        "com.ramdroid.appquarantine",
        "top.niunaijun.blackboxa64",
        "io.va.exposed",
        "com.lbe.parallel.intl",
        "com.excelliance.dualaid",
        "com.oasisfeng.island",
        "com.ludashi.dualspace",
        "com.parallel.space.lite",
        "info.cloneapp.mochat.in.go"
    )

    private val snifferAndMitmPackages = listOf(
        "com.guoshi.httpcanary",
        "com.guoshi.httpcanary.premium",
        "io.github.ha0peng.httpcanary",
        "app.greyshirts.sslcapture",
        "com.reqable.android",
        "com.egorovandreyrm.pcapremote",
        "com.emanuelef.remote_capture",
        "jp.co.taosoftware.android.packetcapture",
        "com.minhui.networkcapture",
        "com.minhui.networkcapture.pro",
        "org.proxydroid",
        "com.evbadroid.proxymon",
        "com.charlesproxy.charles",
        "org.sandrop.proxy",
        "com.fiddler.everywhere"
    )

    private val hookLibraryKeywords = listOf(
        "frida",
        "xposedbridge",
        "libxposed",
        "lsposed",
        "edxposed",
        "substrate",
        "libhook",
        "libwhale",
        "libdobby"
    )

    private val virtualContainerPathSignatures = listOf(
        "top.niunaijun.blackbox",
        "io.va.exposed",
        "com.lbe.parallel",
        "com.excelliance.dualaid",
        "com.ludashi.dualspace",
        "com.parallel.space",
        "info.cloneapp",
        "com.oasisfeng.island",
        "/virtual/",
        "/blackbox/",
        "/dualspace/",
        "/multiapp/",
        "/999/"
    )

    private val virtualContainerMapSignatures = listOf(
        "libblackbox",
        "libvirtualapp",
        "libva++",
        "libparallel",
        "libdualspace",
        "com.lbe.parallel",
        "io.va.exposed",
        "top.niunaijun.blackbox",
        "com.ludashi.dualspace",
        "com.excelliance.dualaid"
    )

    private val hookClassesToProbe = listOf(
        "de.robv.android.xposed.XposedBridge",
        "de.robv.android.xposed.XposedHelpers",
        "io.github.lsposed.lspd.core.Main",
        "com.saurik.substrate.MS"
    )

    private const val PKG_CACHE_TTL_MS = 30_000L
    private const val MAPS_CACHE_TTL_MS = 5_000L
    private const val CA_CACHE_TTL_MS = 30_000L

    @Volatile
    private var cachedHookPkgAtMs: Long = 0L

    @Volatile
    private var cachedHookPkg: String? = null

    @Volatile
    private var cachedSnifferPkgAtMs: Long = 0L

    @Volatile
    private var cachedSnifferPkg: String? = null

    @Volatile
    private var cachedStaticSigPair: Pair<String, String>? = null

    @Volatile
    private var cachedStaticSourcePath: String = ""

    @Volatile
    private var cachedMapsAtMs: Long = 0L

    @Volatile
    private var cachedMapsResult: MapsScanResult = MapsScanResult()

    @Volatile
    private var cachedUserCaAtMs: Long = 0L

    @Volatile
    private var cachedUserCaResult: Boolean = false

    private val rootMapKeywords = listOf("magisk", "zygisk", "shamiko", "riru", "lsposed", "libapatch")

    private data class MapsScanResult(
        val hasHookLibrary: Boolean = false,
        val hasVirtualMapSignature: Boolean = false,
        val hasRootMapIndicator: Boolean = false
    )

    fun inspect(context: Context): TamperCheckResult {
        return try {
            inspectInternal(context)
        } catch (_: Throwable) {
            TamperCheckResult(
                isHookedOrModded = false,
                isDebuggerAttached = false,
                isDebuggableBuild = false,
                isEmulator = false,
                isVpnActive = false,
                isProxyActive = false,
                hasUserCaCert = false,
                snifferPackage = null,
                signatureSha256 = getCachedOrReadSignatures(context, "").first,
                zipSignatureSha256 = "",
                apkSourcePath = "",
                tracerPid = 0,
                isClonedOrVirtual = false,
                isIdentityMismatch = false,
                reasons = emptyList()
            )
        }
    }

    private fun inspectInternal(context: Context): TamperCheckResult {
        val reasons = mutableListOf<String>()
        val pm = context.packageManager

        val mapsScan = scanProcSelfMaps()
        val hookedPkg = findInstalledPackageCached(pm, hookingAndModPackages, isHook = true)
        val mapHook = mapsScan.hasHookLibrary
        val stackHook = hasXposedOrFridaInStackTrace()
        val classHook = hasHookingClassLoaded()
        val fridaPort = hasFridaPortOpen()
        val isModded = hookedPkg != null || mapHook || stackHook || classHook || fridaPort

        if (hookedPkg != null) {
            reasons.add("Aplikasi modifikasi / framework hooking terpasang ($hookedPkg)")
        }
        if (mapHook || stackHook || classHook || fridaPort) {
            reasons.add("Modul injeksi memori / Xposed / LSPosed / Frida terdeteksi aktif")
        }

        val snifferPkg = findInstalledPackageCached(pm, snifferAndMitmPackages, isHook = false)
        if (snifferPkg != null) {
            reasons.add("Aplikasi penyadap paket jaringan terpasang ($snifferPkg)")
        }

        val vpnActive = isVpnTunnelActive(context)
        if (vpnActive) {
            reasons.add("Koneksi VPN atau tunnel virtual (tun/wg/ppp) terdeteksi aktif")
        }

        val proxyActive = isHttpOrSocksProxyActive(context)
        if (proxyActive) {
            reasons.add("Proxy HTTP/HTTPS atau SOCKS terkonfigurasi pada jaringan perangkat")
        }

        val userCa = hasUserInstalledCaCertificate()
        if (userCa) {
            reasons.add("Sertifikat CA pengguna (MITM / HttpCanary / mitmproxy) terpasang di perangkat")
        }

        val tracerPid = readTracerPid()
        val debuggerAttached = Debug.isDebuggerConnected() || Debug.waitingForDebugger() || tracerPid > 0
        if (debuggerAttached) {
            reasons.add(if (tracerPid > 0) "Ptrace / debugger aktif terdeteksi (TracerPid=$tracerPid)" else "Debugger aktif terhubung ke proses aplikasi")
        }

        val debuggableFlag = (context.applicationInfo.flags and ApplicationInfo.FLAG_DEBUGGABLE) != 0
        val emulator = isLikelyEmulator()
        if (emulator) {
            reasons.add("Lingkungan emulator / mesin virtual terdeteksi")
        }

        val pkgIdentityMismatch = isPackageIdentityMismatch(
            runtimePackage = context.packageName,
            applicationInfoPkg = context.applicationInfo.packageName,
            expectedAppId = BuildConfig.APPLICATION_ID
        )
        if (pkgIdentityMismatch) {
            reasons.add("Ketidaksesuaian identitas package aplikasi (${context.packageName})")
        }

        val sourcePath = context.applicationInfo.sourceDir.orEmpty()
        val dataPath = runCatching { context.filesDir.absolutePath }.getOrDefault("")
        val userProfileId = Process.myUid() / 100000
        val cloneDetected = isClonedOrVirtualEnvironmentBase(
            sourceDir = sourcePath,
            filesDirPath = dataPath,
            userProfileId = userProfileId,
            expectedPackage = BuildConfig.APPLICATION_ID
        ) || mapsScan.hasVirtualMapSignature
        if (cloneDetected) {
            reasons.add("Aplikasi terdeteksi berjalan di ruang ganda / cloning / container virtual")
        }

        val (pmSha256, zipSha256) = getCachedOrReadSignatures(context, sourcePath)
        val signatureMismatch = pmSha256.isNotBlank() && zipSha256.isNotBlank() && !pmSha256.equals(zipSha256, ignoreCase = true)
        if (pmSha256.isBlank() || zipSha256.isBlank()) {
            reasons.add("Tanda tangan sertifikat APK tidak dapat diverifikasi langsung")
        } else if (signatureMismatch) {
            reasons.add("Pemalsuan sertifikat APK terdeteksi (PackageManager vs ZIP tidak cocok)")
        }

        return TamperCheckResult(
            isHookedOrModded = isModded,
            isDebuggerAttached = debuggerAttached,
            isDebuggableBuild = debuggableFlag,
            isEmulator = emulator,
            isVpnActive = vpnActive,
            isProxyActive = proxyActive,
            hasUserCaCert = userCa,
            snifferPackage = snifferPkg,
            signatureSha256 = pmSha256,
            zipSignatureSha256 = zipSha256,
            apkSourcePath = sourcePath.take(180),
            tracerPid = tracerPid,
            isClonedOrVirtual = cloneDetected,
            isIdentityMismatch = pkgIdentityMismatch || signatureMismatch,
            reasons = reasons.distinct()
        )
    }

    private fun findInstalledPackageCached(pm: PackageManager, candidates: List<String>, isHook: Boolean): String? {
        val now = System.currentTimeMillis()
        if (isHook && cachedHookPkgAtMs > 0L && (now - cachedHookPkgAtMs) < PKG_CACHE_TTL_MS) {
            return cachedHookPkg
        }
        if (!isHook && cachedSnifferPkgAtMs > 0L && (now - cachedSnifferPkgAtMs) < PKG_CACHE_TTL_MS) {
            return cachedSnifferPkg
        }
        val found = candidates.firstOrNull { isPackageInstalled(pm, it) }
        if (isHook) {
            cachedHookPkg = found
            cachedHookPkgAtMs = now
        } else {
            cachedSnifferPkg = found
            cachedSnifferPkgAtMs = now
        }
        return found
    }

    private fun getCachedOrReadSignatures(context: Context, sourcePath: String): Pair<String, String> {
        val existing = cachedStaticSigPair
        if (existing != null && cachedStaticSourcePath == sourcePath && existing.first.isNotBlank() && existing.second.isNotBlank()) {
            return existing
        }
        val pmSha = getApkSigningSha256(context)
        val zipSha = getDirectApkSigningSha256(sourcePath)
        val pair = pmSha to zipSha
        if (pmSha.isNotBlank() && zipSha.isNotBlank()) {
            cachedStaticSourcePath = sourcePath
            cachedStaticSigPair = pair
        }
        return pair
    }

    internal fun isPackageIdentityMismatch(
        runtimePackage: String,
        applicationInfoPkg: String?,
        expectedAppId: String
    ): Boolean {
        if (runtimePackage != expectedAppId) return true
        if (!applicationInfoPkg.isNullOrBlank() && applicationInfoPkg != expectedAppId) return true
        return false
    }

    private fun isClonedOrVirtualEnvironmentBase(
        sourceDir: String,
        filesDirPath: String,
        userProfileId: Int,
        expectedPackage: String
    ): Boolean {
        if (userProfileId != 0) return true
        val lowerData = filesDirPath.lowercase()
        val lowerSrc = sourceDir.lowercase()
        if (virtualContainerPathSignatures.any { sig -> lowerData.contains(sig) || lowerSrc.contains(sig) }) {
            return true
        }
        if (filesDirPath.isNotBlank() && !filesDirPath.contains("/$expectedPackage/")) {
            return true
        }
        if (sourceDir.isNotBlank() && !(sourceDir.startsWith("/data/app/") || sourceDir.startsWith("/mnt/expand/"))) {
            // Allow standard sideload/system partitions only when exact package segment matches; flag foreign sandbox dirs
            if (!sourceDir.contains(expectedPackage)) return true
        }
        return false
    }

    internal fun isClonedOrVirtualEnvironment(
        sourceDir: String,
        filesDirPath: String,
        userProfileId: Int,
        expectedPackage: String,
        mapsText: String
    ): Boolean {
        if (isClonedOrVirtualEnvironmentBase(sourceDir, filesDirPath, userProfileId, expectedPackage)) {
            return true
        }
        val lowerMaps = mapsText.lowercase()
        return virtualContainerMapSignatures.any { sig -> lowerMaps.contains(sig) }
    }

    internal fun parseTracerPid(procStatusContent: String): Int {
        for (line in procStatusContent.lineSequence()) {
            val trimmed = line.trim()
            if (trimmed.startsWith("TracerPid:", ignoreCase = true)) {
                return trimmed.substringAfter(':').trim().toIntOrNull() ?: 0
            }
        }
        return 0
    }

    internal fun hasFridaPortInProcNetTcp(procNetContent: String): Boolean {
        return procNetContent.lineSequence().any { isFridaTcpLine(it) }
    }

    private fun isFridaTcpLine(line: String): Boolean {
        // Default frida-server ports: 27042 (0x69A2) and 27043 (0x69A3)
        val trimmed = line.trim()
        if (trimmed.isEmpty()) return false
        val firstSpace = trimmed.indexOfFirst { it.isWhitespace() }
        if (firstSpace < 0) return false
        var idx = firstSpace
        while (idx < trimmed.length && trimmed[idx].isWhitespace()) idx++
        if (idx >= trimmed.length) return false
        val nextSpace = trimmed.indexOfFirstFrom(idx) { it.isWhitespace() }
        val localAddr = (if (nextSpace < 0) trimmed.substring(idx) else trimmed.substring(idx, nextSpace)).uppercase()
        return localAddr.endsWith(":69A2") || localAddr.endsWith(":69A3")
    }

    private inline fun String.indexOfFirstFrom(startIndex: Int, predicate: (Char) -> Boolean): Int {
        for (i in startIndex until length) {
            if (predicate(this[i])) return i
        }
        return -1
    }

    private fun readTracerPid(): Int {
        return runCatching {
            val f = File("/proc/self/status")
            if (!f.canRead()) return@runCatching 0
            f.bufferedReader().useLines { lines ->
                for (line in lines) {
                    val trimmed = line.trim()
                    if (trimmed.startsWith("TracerPid:", ignoreCase = true)) {
                        return@useLines trimmed.substringAfter(':').trim().toIntOrNull() ?: 0
                    }
                }
                0
            }
        }.getOrDefault(0)
    }

    private fun hasFridaPortOpen(): Boolean {
        for (path in listOf("/proc/net/tcp", "/proc/net/tcp6")) {
            val hit = runCatching {
                val f = File(path)
                if (!f.canRead()) false else f.bufferedReader().useLines { lines ->
                    lines.any { isFridaTcpLine(it) }
                }
            }.getOrDefault(false)
            if (hit) return true
        }
        return false
    }

    private fun hasHookingClassLoaded(): Boolean {
        val loader = TamperAndModDetector::class.java.classLoader
        return hookClassesToProbe.any { cls ->
            runCatching {
                Class.forName(cls, false, loader)
                true
            }.getOrDefault(false)
        }
    }

    internal fun hasRootIndicatorInProcSelfMapsCached(): Boolean = scanProcSelfMaps().hasRootMapIndicator

    private fun scanProcSelfMaps(): MapsScanResult {
        val now = System.currentTimeMillis()
        if (cachedMapsAtMs > 0L && (now - cachedMapsAtMs) < MAPS_CACHE_TTL_MS) {
            return cachedMapsResult
        }
        val res = runCatching {
            val f = File("/proc/self/maps")
            if (!f.canRead()) return@runCatching MapsScanResult()
            var hookFound = false
            var virtualFound = false
            var rootFound = false
            f.bufferedReader().useLines { lines ->
                for (line in lines) {
                    if (!hookFound && hookLibraryKeywords.any { kw -> line.contains(kw, ignoreCase = true) }) {
                        hookFound = true
                    }
                    if (!virtualFound && virtualContainerMapSignatures.any { sig -> line.contains(sig, ignoreCase = true) }) {
                        virtualFound = true
                    }
                    if (!rootFound && rootMapKeywords.any { kw -> line.contains(kw, ignoreCase = true) }) {
                        rootFound = true
                    }
                    if (hookFound && virtualFound && rootFound) break
                }
            }
            MapsScanResult(
                hasHookLibrary = hookFound,
                hasVirtualMapSignature = virtualFound,
                hasRootMapIndicator = rootFound
            )
        }.getOrDefault(MapsScanResult())
        cachedMapsResult = res
        cachedMapsAtMs = now
        return res
    }

    fun isVpnTunnelActive(context: Context): Boolean {
        val cmHit = runCatching {
            val cm = context.getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager ?: return@runCatching false
            val activeCaps = cm.activeNetwork?.let { cm.getNetworkCapabilities(it) }
            if (activeCaps != null && (activeCaps.hasTransport(NetworkCapabilities.TRANSPORT_VPN) || !activeCaps.hasCapability(NetworkCapabilities.NET_CAPABILITY_NOT_VPN))) {
                return@runCatching true
            }
            @Suppress("DEPRECATION")
            cm.allNetworks.any { net ->
                val caps = cm.getNetworkCapabilities(net)
                caps != null && (caps.hasTransport(NetworkCapabilities.TRANSPORT_VPN) || !caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_NOT_VPN))
            }
        }.getOrDefault(false)
        if (cmHit) return true

        return runCatching {
            val ifaces = NetworkInterface.getNetworkInterfaces() ?: return@runCatching false
            while (ifaces.hasMoreElements()) {
                val ni = ifaces.nextElement()
                if (!ni.isUp || ni.interfaceAddresses.isEmpty()) continue
                val n = ni.name.lowercase()
                if (n.startsWith("tun") || n.startsWith("tap") || n.startsWith("ppp") || n.startsWith("pptp") || n.startsWith("wg") || n.startsWith("ipsec") || n.startsWith("utun")) {
                    return@runCatching true
                }
            }
            false
        }.getOrDefault(false)
    }

    fun isHttpOrSocksProxyActive(context: Context): Boolean {
        val sysProxy = listOf("http.proxyHost", "https.proxyHost", "socksProxyHost")
            .any { !System.getProperty(it).isNullOrBlank() }
        if (sysProxy) return true

        return runCatching {
            val cm = context.getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager ?: return@runCatching false
            val proxyInfo = cm.defaultProxy
            proxyInfo != null && !proxyInfo.host.isNullOrBlank() && proxyInfo.port > 0
        }.getOrDefault(false)
    }

    fun hasUserInstalledCaCertificate(): Boolean {
        val now = System.currentTimeMillis()
        if (cachedUserCaAtMs > 0L && (now - cachedUserCaAtMs) < CA_CACHE_TTL_MS) {
            return cachedUserCaResult
        }
        val hit = runCatching {
            val ks = KeyStore.getInstance("AndroidCAStore")
            ks.load(null, null)
            val aliases = ks.aliases()
            while (aliases.hasMoreElements()) {
                val alias = aliases.nextElement()
                if (alias.startsWith("user:", ignoreCase = true)) {
                    return@runCatching true
                }
            }
            false
        }.getOrDefault(false)
        cachedUserCaResult = hit
        cachedUserCaAtMs = now
        return hit
    }

    private fun hasXposedOrFridaInStackTrace(): Boolean {
        return runCatching {
            val st = Throwable().stackTrace
            st.any { frame ->
                val cls = frame.className.lowercase()
                cls.contains("xposed") || cls.contains("lsposed") || cls.contains("substrate") || cls.contains("frida")
            }
        }.getOrDefault(false)
    }

    private fun isPackageInstalled(pm: PackageManager, pkg: String): Boolean {
        return runCatching {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                pm.getPackageInfo(pkg, PackageManager.PackageInfoFlags.of(0))
            } else {
                @Suppress("DEPRECATION")
                pm.getPackageInfo(pkg, 0)
            }
            true
        }.getOrDefault(false)
    }

    private fun isLikelyEmulator(): Boolean {
        val fp = Build.FINGERPRINT.lowercase()
        val model = Build.MODEL.lowercase()
        val prod = Build.PRODUCT.lowercase()
        val hw = Build.HARDWARE.lowercase()
        val brand = Build.BRAND.lowercase()
        val dev = Build.DEVICE.lowercase()
        return fp.startsWith("generic") ||
            fp.contains("unknown") ||
            model.contains("google_sdk") ||
            model.contains("emulator") ||
            model.contains("android sdk built for x86") ||
            hw.contains("goldfish") ||
            hw.contains("ranchu") ||
            prod.contains("sdk_gphone") ||
            prod.contains("vbox86p") ||
            (brand.startsWith("generic") && dev.startsWith("generic"))
    }

    internal fun computeSha256Colon(bytes: ByteArray): String {
        return MessageDigest.getInstance("SHA-256")
            .digest(bytes)
            .joinToString(":") { "%02X".format(it) }
    }

    /**
     * Reads APK signer X.509 certificate directly from the APK container (supports both
     * APK Signature Scheme v2/v3 Signing Block AND legacy v1 JAR signatures), independent
     * of PackageManager hooks (HMA-OSS / LSPosed getPackageInfo spoofers).
     */
    @Suppress("DEPRECATION")
    fun getDirectApkSigningSha256(apkPath: String): String {
        if (apkPath.isBlank()) return ""
        val v2OrV3 = runCatching {
            RandomAccessFile(apkPath, "r").use { raf ->
                extractV2OrV3SigningSha256(raf)
            }
        }.getOrDefault("")
        if (v2OrV3.isNotBlank()) return v2OrV3

        return runCatching {
            JarFile(apkPath, true).use { jar ->
                val manifestEntry = jar.getJarEntry("AndroidManifest.xml")
                val targetEntries = buildList {
                    if (manifestEntry != null) add(manifestEntry)
                    val all = jar.entries()
                    var count = 0
                    while (all.hasMoreElements() && count < 6) {
                        val e = all.nextElement()
                        if (!e.isDirectory && !e.name.startsWith("META-INF/") && e.name != "AndroidManifest.xml") {
                            add(e)
                            count++
                        }
                    }
                }
                val buf = ByteArray(8192)
                for (entry in targetEntries) {
                    jar.getInputStream(entry).use { input ->
                        while (input.read(buf) != -1) {
                            // Stream must be fully read so JarVerifier verifies signatures and populates entry.certificates
                        }
                    }
                    val cert = entry.certificates?.firstOrNull()
                    if (cert != null) {
                        return@use computeSha256Colon(cert.encoded)
                    }
                }
                ""
            }
        }.getOrDefault("")
    }

    internal fun extractV2OrV3SigningSha256(raf: RandomAccessFile): String {
        val fileLen = raf.length()
        if (fileLen < 54L) return ""

        val maxTail = minOf(fileLen, 65557L).toInt()
        val tailOffset = fileLen - maxTail
        val tail = ByteArray(maxTail)
        raf.seek(tailOffset)
        raf.readFully(tail)

        val eocdBuf = ByteBuffer.wrap(tail).order(ByteOrder.LITTLE_ENDIAN)
        var cdOffset = -1L
        for (i in (maxTail - 22) downTo 0) {
            if (eocdBuf.getInt(i) == 0x06054b50) {
                val commentLen = eocdBuf.getShort(i + 20).toInt() and 0xFFFF
                if (i + 22 + commentLen == maxTail) {
                    cdOffset = eocdBuf.getInt(i + 16).toLong() and 0xFFFFFFFFL
                    break
                }
            }
        }
        if (cdOffset < 32L || cdOffset > fileLen) return ""

        val footer = ByteArray(24)
        raf.seek(cdOffset - 24L)
        raf.readFully(footer)
        val footerBuf = ByteBuffer.wrap(footer).order(ByteOrder.LITTLE_ENDIAN)
        val blockSizeFooter = footerBuf.getLong(0)
        val magicBytes = footer.copyOfRange(8, 24)
        if (!magicBytes.contentEquals("APK Sig Block 42".toByteArray(Charsets.US_ASCII))) {
            return ""
        }
        if (blockSizeFooter < 24L || blockSizeFooter > cdOffset - 8L || blockSizeFooter > 16L * 1024L * 1024L) {
            return ""
        }

        val blockStart = cdOffset - 8L - blockSizeFooter
        raf.seek(blockStart)
        val blockSizeHeader = ByteArray(8).also { raf.readFully(it) }
            .let { ByteBuffer.wrap(it).order(ByteOrder.LITTLE_ENDIAN).getLong(0) }
        if (blockSizeHeader != blockSizeFooter) return ""

        val pairsSize = (cdOffset - 24L - (blockStart + 8L)).toInt()
        if (pairsSize <= 12) return ""
        val pairsBytes = ByteArray(pairsSize)
        raf.seek(blockStart + 8L)
        raf.readFully(pairsBytes)

        return parseApkSigningBlockPairs(pairsBytes)
    }

    internal fun parseApkSigningBlockPairs(pairsBytes: ByteArray): String {
        val buf = ByteBuffer.wrap(pairsBytes).order(ByteOrder.LITTLE_ENDIAN)
        var v2CertSha = ""
        var v3CertSha = ""

        while (buf.remaining() >= 12) {
            val pairLen = buf.long
            if (pairLen < 4L || pairLen > buf.remaining().toLong()) break
            val blockId = buf.int
            val valueLen = (pairLen - 4L).toInt()
            val valueStart = buf.position()

            if (blockId == 0x7109871a || blockId == 0xf05368c0.toInt()) {
                val slice = buf.slice().order(ByteOrder.LITTLE_ENDIAN)
                slice.limit(valueLen)
                val sha = extractFirstCertSha256FromSchemeBlock(slice)
                if (sha.isNotBlank()) {
                    if (blockId == 0x7109871a) v2CertSha = sha else v3CertSha = sha
                }
            }
            buf.position(valueStart + valueLen)
        }
        return v3CertSha.ifBlank { v2CertSha }
    }

    private fun extractFirstCertSha256FromSchemeBlock(block: ByteBuffer): String {
        if (block.remaining() < 20) return ""
        val signersLen = block.int
        if (signersLen <= 0 || signersLen > block.remaining()) return ""
        val firstSignerLen = block.int
        if (firstSignerLen <= 0 || firstSignerLen > block.remaining()) return ""
        val signedDataLen = block.int
        if (signedDataLen <= 0 || signedDataLen > block.remaining()) return ""
        val digestsLen = block.int
        if (digestsLen < 0 || digestsLen > block.remaining()) return ""
        block.position(block.position() + digestsLen)
        if (block.remaining() < 8) return ""
        val certsLen = block.int
        if (certsLen <= 4 || certsLen > block.remaining()) return ""
        val firstCertLen = block.int
        if (firstCertLen <= 0 || firstCertLen > block.remaining()) return ""
        val certBytes = ByteArray(firstCertLen)
        block.get(certBytes)
        return computeSha256Colon(certBytes)
    }

    @Suppress("DEPRECATION")
    fun getApkSigningSha256(context: Context): String {
        return runCatching {
            val pm = context.packageManager
            val sigBytes: ByteArray? = when {
                Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU -> {
                    val pi = pm.getPackageInfo(
                        context.packageName,
                        PackageManager.PackageInfoFlags.of(PackageManager.GET_SIGNING_CERTIFICATES.toLong())
                    )
                    val info = pi.signingInfo
                    val sigs = if (info?.hasMultipleSigners() == true) {
                        info.apkContentsSigners
                    } else {
                        info?.signingCertificateHistory
                    }
                    sigs?.firstOrNull()?.toByteArray()
                }
                Build.VERSION.SDK_INT >= Build.VERSION_CODES.P -> {
                    val pi = pm.getPackageInfo(
                        context.packageName,
                        PackageManager.GET_SIGNING_CERTIFICATES
                    )
                    val info = pi.signingInfo
                    val sigs = if (info?.hasMultipleSigners() == true) {
                        info.apkContentsSigners
                    } else {
                        info?.signingCertificateHistory
                    }
                    sigs?.firstOrNull()?.toByteArray()
                }
                else -> {
                    val pi = pm.getPackageInfo(context.packageName, PackageManager.GET_SIGNATURES)
                    pi.signatures?.firstOrNull()?.toByteArray()
                }
            }
            if (sigBytes == null) "" else computeSha256Colon(sigBytes)
        }.getOrDefault("")
    }
}
