package com.example.core

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.net.ConnectivityManager
import android.net.Network
import android.net.NetworkCapabilities
import android.net.Uri
import android.os.Build
import android.provider.Settings
import android.util.LruCache
import com.example.BuildConfig
import com.example.SkyzzApplication
import com.example.security.DeviceAttestationClient
import com.example.security.DeviceKeyStoreManager
import com.example.security.PlayIntegrityModule
import com.example.security.RequestSignatureInterceptor
import com.example.security.ShieldVault
import com.google.firebase.FirebaseApp
import com.google.firebase.messaging.FirebaseMessaging
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.SharedFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asSharedFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import okhttp3.ConnectionSpec
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONException
import org.json.JSONObject
import java.io.File
import java.io.FileOutputStream
import java.io.IOException
import java.net.Proxy
import java.net.SocketTimeoutException
import java.net.UnknownHostException
import java.security.KeyStore
import java.security.MessageDigest
import java.security.SecureRandom
import java.util.UUID
import java.util.concurrent.TimeUnit
import javax.net.ssl.SSLContext
import javax.net.ssl.SSLException
import javax.net.ssl.SSLSocketFactory
import javax.net.ssl.TrustManagerFactory
import javax.net.ssl.X509TrustManager
import kotlin.coroutines.resume

sealed class ConnectionError(
    val title: String,
    val detail: String,
    val code: String
) {
    class NoInternet(
        detail: String = "Periksa koneksi Wi-Fi atau data seluler Anda, lalu tekan Coba Lagi."
    ) : ConnectionError("Tidak ada koneksi internet", detail, "NO_INTERNET")

    class ServerUnreachable(
        detail: String = "Server tidak merespons atau mengalami kendala jaringan/SSL/DNS."
    ) : ConnectionError("Gagal terhubung ke server", detail, "SERVER_UNREACHABLE")

    class ServerProblem(
        detail: String = "Server sedang mengalami gangguan internal (HTTP 5xx). Silakan coba sesaat lagi."
    ) : ConnectionError("Terjadi masalah pada server", detail, "SERVER_ERROR")

    class InvalidConfig(
        detail: String = "Respons konfigurasi dari server tidak valid atau tidak lengkap."
    ) : ConnectionError("Gagal memuat konfigurasi aplikasi", detail, "INVALID_CONFIG")

    class SecurityRejected(
        detail: String = "Perangkat tidak memenuhi kebijakan keamanan Skyzz Pedia.",
        val triggers: List<String> = emptyList()
    ) : ConnectionError("Akses Aplikasi Ditolak", detail, "SECURITY_POLICY_BLOCKED")
}

sealed class EngineResult<out T> {
    data class Success<T>(val data: T) : EngineResult<T>()
    data class Failure(val error: ConnectionError) : EngineResult<Nothing>()
}

data class OfflineStatus(
    val isOffline: Boolean = false,
    val reason: String = ""
)

sealed class AccountTerminationEvent {
    data class Deleted(val message: String = "Akun Anda telah dihapus. Silakan masuk atau daftar kembali.") : AccountTerminationEvent()
    data class Suspended(val info: SuspendedAccountInfo) : AccountTerminationEvent()
    data class DeviceBlocked(val message: String = "Perangkat Anda diblokir oleh pemilik aplikasi Skyzz Pedia.") : AccountTerminationEvent()
}

data class ThemeConfig(
    val primary: String = "#1B8EF2",
    val dark: String = "#0B4D8C",
    val light: String = "#E8F4FE",
    val accent: String = "#FF6B00",
    val defaultMode: String = "system"
)

data class NavItemConfig(
    val navKey: String,
    val label: String,
    val iconName: String,
    val iconUrl: String?,
    val activeColor: String,
    val inactiveColor: String,
    val position: String,
    val shape: String,
    val pageType: String,
    val target: String,
    val sortOrder: Int,
    val requiresLogin: Boolean
)

data class VersionControlConfig(
    val latestVersion: String,
    val latestVersionCode: Int,
    val minVersionCode: Int,
    val needsUpdate: Boolean,
    val forceUpdate: Boolean,
    val downloadUrl: String,
    val playStoreUrl: String,
    val message: String,
    val changelog: List<String>
)

data class FeatureFlags(
    val guestModeEnabled: Boolean = false,
    val guestCheckoutEnabled: Boolean = false,
    val registrationEnabled: Boolean = true,
    val googleLoginEnabled: Boolean = true,
    val googleWebClientId: String = "",
    val pinAppEnabled: Boolean = true,
    val pinTrxEnabled: Boolean = true,
    val biometricEnabled: Boolean = true,
    val firebaseEnabled: Boolean = false,
    val turnstileEnabled: Boolean = false,
    val turnstileSiteKey: String = "",
    val turnstileGateSlug: String = "turnstile-gate",
    val turnstileGateUrl: String = "",
    val turnstileGateStrict: Boolean = true,
    val recaptchaV3Enabled: Boolean = false,
    val recaptchaV3SiteKey: String = "",
    val recaptchaV3AllForms: Boolean = false,
    val recaptchaV3MinScore: Double = 0.5,
    val strictRegisterPlayIntegrity: Boolean = false,
    val defaultTopupMode: String = "manual",
    val defaultTransactionMode: String = "manual",
    val homePageId: String = "beranda",
    val directPaymentEnabled: Boolean = false,
    val motazrPayEnabled: Boolean = false,
    val motazrPayQrisEnabled: Boolean = false,
    val defaultPaymentGateway: String = "motazr",
    val motazrPayDetailMode: String = "native",
    val motazrPayCustomTemplateId: String = "motazr_pay_detail",
    val otpLoginEnabled: Boolean = false,
    val otpRegisterEnabled: Boolean = false,
    val apkDownloadUrl: String = "",
    val deviceBlocked: Boolean = false
)

data class UserProfile(
    val id: Long,
    val fullName: String,
    val email: String,
    val phone: String,
    val photoUrl: String,
    val referralCode: String,
    val balance: Long,
    val points: Int,
    val membershipName: String,
    val biometricEnabled: Boolean,
    val hasAppPin: Boolean,
    val hasTrxPin: Boolean
)

data class AppBootstrapConfig(
    val appId: String,
    val appName: String,
    val storeName: String,
    val cacheId: String,
    val cacheEnabled: Boolean,
    val websiteUrl: String,
    val privacyPolicyUrl: String,
    val termsUrl: String,
    val accountDeletionUrl: String,
    val adminWhatsapp: String,
    val maintenanceMode: Boolean,
    val maintenanceMessage: String,
    val theme: ThemeConfig,
    val versionControl: VersionControlConfig,
    val features: FeatureFlags,
    val receiptSettings: ReceiptSettingsConfig = ReceiptSettingsConfig(),
    val securityRisk: SecurityRiskInfo = SecurityRiskInfo(),
    val navigation: List<NavItemConfig>,
    val unreadNotifications: Int,
    val user: UserProfile?,
    val pendingNotifications: List<AppNotificationItem> = emptyList(),
    val fromCache: Boolean = false,
    val loadingConfig: LoadingOverlayConfig = LoadingOverlayConfig(),
    val onesignal: OneSignalConfig = OneSignalConfig()
)

data class RenderedPage(
    val pageId: String,
    val name: String,
    val pageType: String = "unified_code",
    val version: Int,
    val cacheId: String,
    val html: String,
    val renderedFooterHtml: String = "",
    val rawEnvelopeJson: String = "{}",
    val requiresLogin: Boolean,
    val fromCache: Boolean = false,
    val pageMode: String = "unified_code",
    val externalUrl: String = "",
    val kotlinSpec: String = "",
    val pageCategory: String = "custom_feature"
)

/**
 * SkyzzEngine — Lightweight, Cache-First, Offline-Capable & Encrypted Dynamic JSON Client.
 * - All domains & API routes are hidden inside ShieldVault (zero plaintext URLs in DEX/BuildConfig).
 * - All cached server responses are AES-256-GCM encrypted via ShieldVault.seal/unseal.
 * - Instant startup from cache when available + silent background sync & Offline Alert state.
 * - Built-in Device-ID Notification Delivery even when FCM token is empty.
 */
class SkyzzEngine(private val context: Context) {

    private val prefs by lazy(LazyThreadSafetyMode.SYNCHRONIZED) {
        context.getSharedPreferences("skyzz_pedia_runtime", Context.MODE_PRIVATE)
    }
    private val pageCachePrefs by lazy(LazyThreadSafetyMode.SYNCHRONIZED) {
        context.getSharedPreferences("skyzz_pedia_page_cache", Context.MODE_PRIVATE)
    }
    private val apiCachePrefs by lazy(LazyThreadSafetyMode.SYNCHRONIZED) {
        context.getSharedPreferences("skyzz_pedia_api_cache", Context.MODE_PRIVATE)
    }
    private val isLowRamGo: Boolean by lazy(LazyThreadSafetyMode.PUBLICATION) {
        SkyzzApplication.isLowRamDevice(context)
    }
    private val iconMemoryCache by lazy(LazyThreadSafetyMode.SYNCHRONIZED) {
        object : LruCache<String, Bitmap>(if (isLowRamGo) 10 else 24) {}
    }

    init {
        SkyzzApplication.registerTrimListener {
            iconMemoryCache.evictAll()
        }
    }

    val apiBaseUrl: String get() = ShieldVault.apiBase()
    val webBaseUrl: String get() = ShieldVault.webBase()

    private val _offlineStatus = MutableStateFlow(OfflineStatus())
    val offlineStatus: StateFlow<OfflineStatus> = _offlineStatus.asStateFlow()

    private val _securityThreat = MutableStateFlow<SecurityAuditReport?>(null)
    val securityThreat: StateFlow<SecurityAuditReport?> = _securityThreat.asStateFlow()

    private val _isLoggedInFlow = MutableStateFlow(false)
    val isLoggedInFlow: StateFlow<Boolean> = _isLoggedInFlow.asStateFlow()

    private val _accountEventFlow = MutableSharedFlow<AccountTerminationEvent>(extraBufferCapacity = 8)
    val accountEventFlow: SharedFlow<AccountTerminationEvent> = _accountEventFlow.asSharedFlow()

    private var networkCallback: ConnectivityManager.NetworkCallback? = null
    private val cancelLock = Mutex()

    private val deviceKeyStoreManager by lazy(LazyThreadSafetyMode.SYNCHRONIZED) { DeviceKeyStoreManager() }
    private val baseHttpClient: OkHttpClient by lazy(LazyThreadSafetyMode.SYNCHRONIZED) {
        buildHardenedHttpClientBuilder().build()
    }
    private val deviceAttestationClient: DeviceAttestationClient by lazy(LazyThreadSafetyMode.SYNCHRONIZED) {
        DeviceAttestationClient(
            context = context,
            baseHttpClient = baseHttpClient,
            keyStoreManager = deviceKeyStoreManager,
            deviceUuidProvider = ::getDeviceUuid,
            appMetaHeaderProvider = ::buildAppMetaHeaders
        )
    }
    private val httpClient: OkHttpClient by lazy(LazyThreadSafetyMode.SYNCHRONIZED) {
        baseHttpClient.newBuilder()
            .addInterceptor(
                RequestSignatureInterceptor(
                    keyStoreManager = deviceKeyStoreManager,
                    attestationClient = deviceAttestationClient,
                    deviceUuidProvider = ::getDeviceUuid
                )
            )
            .build()
    }

    private fun buildHardenedHttpClientBuilder(): OkHttpClient.Builder {
        val builder = OkHttpClient.Builder()
            .proxy(Proxy.NO_PROXY)
            .connectionSpecs(listOf(ConnectionSpec.MODERN_TLS, ConnectionSpec.COMPATIBLE_TLS))
            .connectTimeout(6, TimeUnit.SECONDS)
            .readTimeout(10, TimeUnit.SECONDS)
            .writeTimeout(10, TimeUnit.SECONDS)
            .callTimeout(14, TimeUnit.SECONDS)
            .retryOnConnectionFailure(true)

        // Pin TLS verification strictly to Android System CAs (rejecting user-installed HttpCanary/mitmproxy/Reqable CAs)
        getOrBuildSystemSslSocketFactory()?.let { (socketFactory, trustManager) ->
            builder.sslSocketFactory(socketFactory, trustManager)
        }
        return builder
    }

    suspend fun refreshSessionStateFromStorage(): Boolean = withContext(Dispatchers.IO) {
        val loggedIn = runCatching { getAccessToken().isNotBlank() }.getOrDefault(false)
        _isLoggedInFlow.value = loggedIn
        loggedIn
    }

    fun checkSecurityPreFlight(forceRefresh: Boolean = false): ConnectionError.SecurityRejected? {
        val audit = if (forceRefresh) SecurityAuditor.collect(context) else SecurityAuditor.collectCached(context)
        return if (audit.hasFatalViolation) {
            _securityThreat.value = audit
            ConnectionError.SecurityRejected(
                detail = audit.violations.joinToString("; ") { it.title },
                triggers = audit.violations.map { it.code }
            )
        } else {
            if (_securityThreat.value != null) _securityThreat.value = null
            null
        }
    }

    fun refreshSecurityState(forceRefresh: Boolean = false): SecurityAuditReport {
        val audit = if (forceRefresh) SecurityAuditor.collect(context) else SecurityAuditor.collectCached(context)
        _securityThreat.value = if (audit.hasFatalViolation) audit else null
        return audit
    }

    fun getDeviceUuid(): String {
        val androidId = runCatching {
            Settings.Secure.getString(context.contentResolver, Settings.Secure.ANDROID_ID)
        }.getOrNull()
        val deterministic = deriveDeviceUuidFromAndroidId(androidId, BuildConfig.APPLICATION_ID)
        val existing = prefs.getString("device_uuid", null)
        if (deterministic != null) {
            if (existing != deterministic) {
                prefs.edit().putString("device_uuid", deterministic).apply()
            }
            return deterministic
        }
        if (!existing.isNullOrBlank()) return existing
        val fresh = "AND-" + UUID.randomUUID().toString().replace("-", "").take(16).uppercase()
        prefs.edit().putString("device_uuid", fresh).apply()
        return fresh
    }

    fun getGuestToken(): String {
        val existing = prefs.getString("guest_token", null)
        if (!existing.isNullOrBlank()) return existing
        val fresh = "GST-" + UUID.randomUUID().toString().replace("-", "").take(16).uppercase()
        prefs.edit().putString("guest_token", fresh).apply()
        return fresh
    }

    private fun readSealedToken(key: String): String {
        val raw = prefs.getString(key, null) ?: return ""
        if (raw.isBlank()) return ""
        val unsealed = ShieldVault.unsealForStorage(context, raw, getDeviceUuid())
        if (unsealed != null) return unsealed
        if (raw.startsWith("aks1:") || raw.startsWith("${ShieldVault.cachePrefix()}:")) {
            return ""
        }
        // Migrate legacy unsealed value in-place
        val sealed = ShieldVault.sealForStorage(context, raw, getDeviceUuid())
        if (sealed.isNotBlank()) prefs.edit().putString(key, sealed).apply()
        return raw
    }

    fun getAccessToken(): String = readSealedToken("access_token")
    fun getRefreshToken(): String = readSealedToken("refresh_token")
    fun getCacheId(): String = prefs.getString("cache_id", "") ?: ""
    fun getSavedFcmToken(): String = prefs.getString("fcm_token", "") ?: ""
    fun getRecaptchaPassToken(): String = readSealedToken("recaptcha_pass_token")

    fun setRecaptchaPassToken(token: String) {
        if (token.isBlank()) {
            prefs.edit().remove("recaptcha_pass_token").apply()
        } else {
            val sealed = ShieldVault.sealForStorage(context, token.trim(), getDeviceUuid())
            if (sealed.isNotBlank()) prefs.edit().putString("recaptcha_pass_token", sealed).apply()
        }
    }

    fun saveFcmTokenLocally(token: String) {
        if (token.isNotBlank()) {
            prefs.edit().putString("fcm_token", token.trim()).apply()
        }
    }

    fun getPreferredPrinterAddress(): String = prefs.getString("bt_printer_addr", "") ?: ""
    fun getPreferredPrinterName(): String = prefs.getString("bt_printer_name", "") ?: ""
    fun getPreferredPaperWidth(): Int = prefs.getInt("bt_paper_mm", 58)

    fun savePreferredPrinter(address: String, name: String, paperMm: Int = 58) {
        prefs.edit()
            .putString("bt_printer_addr", address)
            .putString("bt_printer_name", name)
            .putInt("bt_paper_mm", if (paperMm == 80) 80 else 58)
            .apply()
    }

    // ==================== RESELLER RECEIPT CUSTOMIZATION ====================

    fun getResellerReceiptPrefs(): ResellerReceiptPrefs {
        return ResellerReceiptPrefs(
            storeName = prefs.getString("reseller_store_name", "") ?: "",
            footer = prefs.getString("reseller_footer", "") ?: "",
            supportText = prefs.getString("reseller_support", "") ?: "",
            logoPath = prefs.getString("reseller_logo_path", "") ?: ""
        )
    }

    fun saveResellerReceiptPrefs(storeName: String, footer: String, supportText: String) {
        prefs.edit()
            .putString("reseller_store_name", storeName.trim())
            .putString("reseller_footer", footer.trim())
            .putString("reseller_support", supportText.trim())
            .apply()
    }

    fun saveResellerLogoFromUri(uri: Uri): String? {
        return runCatching {
            val outFile = File(context.filesDir, "reseller_logo.png")
            val rawBytes = context.contentResolver.openInputStream(uri)?.use { it.readBytes() } ?: return null
            val opts = BitmapFactory.Options().apply { inJustDecodeBounds = true }
            BitmapFactory.decodeByteArray(rawBytes, 0, rawBytes.size, opts)
            val maxRaw = maxOf(opts.outWidth, opts.outHeight)
            var sample = 1
            while (maxRaw / sample > 640) sample *= 2
            val decodeOpts = BitmapFactory.Options().apply { inSampleSize = sample }
            val bmp = BitmapFactory.decodeByteArray(rawBytes, 0, rawBytes.size, decodeOpts) ?: return null
            val maxDim = 320f
            val scale = minOf(maxDim / bmp.width.toFloat(), maxDim / bmp.height.toFloat(), 1f)
            val scaled = if (scale < 1f) {
                Bitmap.createScaledBitmap(bmp, (bmp.width * scale).toInt().coerceAtLeast(1), (bmp.height * scale).toInt().coerceAtLeast(1), true)
            } else bmp
            if (scaled !== bmp) bmp.recycle()
            FileOutputStream(outFile).use { fos -> scaled.compress(Bitmap.CompressFormat.PNG, 95, fos) }
            scaled.recycle()
            prefs.edit().putString("reseller_logo_path", outFile.absolutePath).apply()
            outFile.absolutePath
        }.getOrNull()
    }

    fun clearResellerLogo() {
        runCatching {
            val p = prefs.getString("reseller_logo_path", "")
            if (!p.isNullOrBlank()) File(p).delete()
        }
        prefs.edit().remove("reseller_logo_path").apply()
    }

    fun saveResellerPriceForReceipt(refId: String, customSellPrice: Long) {
        val clean = refId.replace(Regex("[^A-Za-z0-9_-]"), "")
        if (clean.isBlank()) return
        if (customSellPrice <= 0L) {
            prefs.edit().remove("reseller_price_$clean").apply()
        } else {
            prefs.edit().putLong("reseller_price_$clean", customSellPrice).apply()
        }
    }

    fun getResellerPriceForReceipt(refId: String): Long {
        val clean = refId.replace(Regex("[^A-Za-z0-9_-]"), "")
        if (clean.isBlank()) return 0L
        return prefs.getLong("reseller_price_$clean", 0L)
    }

    fun applyResellerOverrides(receipt: ReceiptPayload, customSellPrice: Long? = null): ReceiptPayload {
        val rPrefs = getResellerReceiptPrefs()
        val effectivePrice = customSellPrice ?: getResellerPriceForReceipt(receipt.receiptId)
        val newStore = rPrefs.storeName.ifBlank { receipt.storeName }
        val newHeader = if (rPrefs.storeName.isNotBlank()) rPrefs.storeName.uppercase() else receipt.header
        val newFooter = rPrefs.footer.ifBlank { receipt.footer }
        val newSupport = rPrefs.supportText.ifBlank { receipt.supportText }
        val newLogo = rPrefs.logoPath.ifBlank { receipt.logoPath }

        val updatedRows = if (effectivePrice > 0L) {
            val filtered = receipt.rows.filterNot { it.first.equals("Total Bayar", true) || it.first.equals("Harga Jual", true) }
            filtered + ("Total Bayar" to SkyzzFormatters.formatIdr(effectivePrice))
        } else receipt.rows

        val newAmountFmt = if (effectivePrice > 0L) SkyzzFormatters.formatIdr(effectivePrice) else receipt.amountFormatted
        return receipt.copy(
            storeName = newStore,
            header = newHeader,
            footer = newFooter,
            supportText = newSupport,
            logoPath = newLogo,
            amountFormatted = newAmountFmt,
            rows = updatedRows
        )
    }

    fun saveSession(accessToken: String, refreshToken: String) {
        val salt = getDeviceUuid()
        val encAccess = if (accessToken.isBlank()) "" else ShieldVault.sealForStorage(context, accessToken, salt)
        val encRefresh = if (refreshToken.isBlank()) "" else ShieldVault.sealForStorage(context, refreshToken, salt)
        prefs.edit()
            .putString("access_token", encAccess)
            .putString("refresh_token", encRefresh)
            .apply()
        _isLoggedInFlow.value = accessToken.isNotBlank()
    }

    fun clearSession() {
        prefs.edit()
            .remove("access_token")
            .remove("refresh_token")
            .remove("recaptcha_pass_token")
            .remove("enc_bootstrap_config")
            .apply()
        pageCachePrefs.edit().clear().apply()
        apiCachePrefs.edit().clear().apply()
        _isLoggedInFlow.value = false
        runCatching { SkyzzApplication.logoutOneSignalUser() }
    }

    internal fun inspectAccountLifecycleResponse(code: Int, rawBody: String) {
        if (rawBody.isBlank() || !rawBody.contains("error_code")) return
        val errJson = runCatching { JSONObject(rawBody) }.getOrNull() ?: return
        val errCode = errJson.optString("error_code", "").uppercase()
        if (errCode.isBlank()) return
        val msg = errJson.optString("message", "").trim()
        when (errCode) {
            "ACCOUNT_DELETED", "SESSION_DEVICE_MISMATCH" -> {
                clearSession()
                _accountEventFlow.tryEmit(
                    AccountTerminationEvent.Deleted(
                        msg.ifBlank { "Akun Anda telah dihapus. Silakan masuk atau daftar kembali." }
                    )
                )
            }
            "USER_NOT_FOUND" -> {
                if (getAccessToken().isNotBlank() || code == 401 || code == 404) {
                    clearSession()
                    _accountEventFlow.tryEmit(
                        AccountTerminationEvent.Deleted(
                            msg.ifBlank { "Akun tidak ditemukan atau telah dihapus. Silakan masuk kembali." }
                        )
                    )
                }
            }
            "DEVICE_BLOCKED" -> {
                _accountEventFlow.tryEmit(
                    AccountTerminationEvent.DeviceBlocked(
                        msg.ifBlank { "Perangkat Anda diblokir oleh pemilik aplikasi Skyzz Pedia." }
                    )
                )
            }
            "ACCOUNT_SUSPENDED" -> {
                // Keep session intact so user stays on SuspendedAccountScreen and can submit appeal
                val d = errJson.optJSONObject("data") ?: errJson
                val info = SuspendedAccountInfo(
                    email = d.optString("email", ""),
                    reason = d.optString("reason", msg).ifBlank { msg.ifBlank { "Akun ditangguhkan oleh admin." } },
                    suspensionType = d.optString("suspension_type", "temporary").ifBlank { "temporary" },
                    suspendedAt = d.optString("suspended_at", ""),
                    supportWhatsapp = d.optString("support_whatsapp", "")
                )
                _accountEventFlow.tryEmit(AccountTerminationEvent.Suspended(info))
            }
        }
    }

    // Local device App Lock PIN hash (salted SHA-256) + biometric toggle
    fun hasLocalAppPin(): Boolean = !prefs.getString("local_app_pin_hash", null).isNullOrBlank()
    fun isLocalBiometricEnabled(): Boolean = prefs.getBoolean("local_biometric_enabled", false)

    fun setLocalBiometricEnabled(enabled: Boolean) {
        prefs.edit().putBoolean("local_biometric_enabled", enabled).apply()
    }

    fun saveLocalAppPin(pin: String) {
        if (pin.isBlank()) {
            prefs.edit().remove("local_app_pin_hash").apply()
        } else {
            prefs.edit().putString("local_app_pin_hash", sha256(getDeviceUuid() + ":" + pin)).apply()
        }
    }

    fun verifyLocalAppPin(pin: String): Boolean {
        val saved = prefs.getString("local_app_pin_hash", null) ?: return false
        return saved == sha256(getDeviceUuid() + ":" + pin)
    }

    private fun sha256(input: String): String {
        val digest = MessageDigest.getInstance("SHA-256").digest(input.toByteArray(Charsets.UTF_8))
        return digest.joinToString("") { "%02x".format(it) }
    }

    fun markOffline(reason: String = "Koneksi terputus. Menampilkan data tersimpan (Mode Offline).") {
        _offlineStatus.value = OfflineStatus(isOffline = true, reason = reason)
    }

    fun markOnline() {
        if (_offlineStatus.value.isOffline) {
            _offlineStatus.value = OfflineStatus(isOffline = false, reason = "")
        }
    }

    fun startNetworkMonitor(onReconnected: () -> Unit) {
        val cm = runCatching {
            context.getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager
        }.getOrNull() ?: return
        if (!isInternetAvailable()) {
            markOffline("Koneksi internet terputus. Menampilkan data cache (Mode Offline).")
        }
        if (networkCallback != null) return
        val cb = object : ConnectivityManager.NetworkCallback() {
            override fun onAvailable(network: Network) {
                val wasOffline = _offlineStatus.value.isOffline
                markOnline()
                if (wasOffline) onReconnected()
            }

            override fun onLost(network: Network) {
                if (!isInternetAvailable()) {
                    markOffline("Koneksi internet terputus. Menampilkan data cache (Mode Offline).")
                }
            }
        }
        networkCallback = cb
        runCatching { cm.registerDefaultNetworkCallback(cb) }.onFailure { networkCallback = null }
    }

    fun stopNetworkMonitor() {
        val cm = runCatching {
            context.getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager
        }.getOrNull() ?: return
        val cb = networkCallback ?: return
        networkCallback = null
        runCatching { cm.unregisterNetworkCallback(cb) }
    }

    /** Checks active, validated network connectivity */
    fun isInternetAvailable(): Boolean {
        return runCatching {
            val cm = context.getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager ?: return@runCatching false
            val network = cm.activeNetwork ?: return@runCatching false
            val caps = cm.getNetworkCapabilities(network) ?: return@runCatching false
            val hasTransport = caps.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) ||
                caps.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR) ||
                caps.hasTransport(NetworkCapabilities.TRANSPORT_ETHERNET)
            val hasInternet = caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET)
            val validated = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
                caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_VALIDATED)
            } else true
            hasTransport && hasInternet && validated
        }.getOrDefault(false)
    }

    private fun buildAppMetaHeaders(): Map<String, String> {
        val audit = SecurityAuditor.collectCached(context)
        return mapOf(
            "X-App-Name" to ShieldVault.sanitizeHttpHeaderValue(BuildConfig.SKYZZ_APP_NAME),
            "X-App-Id" to ShieldVault.sanitizeHttpHeaderValue(BuildConfig.SKYZZ_APP_ID),
            "X-App-Package" to ShieldVault.sanitizeHttpHeaderValue(BuildConfig.APPLICATION_ID),
            "X-App-Version" to ShieldVault.sanitizeHttpHeaderValue(BuildConfig.VERSION_NAME),
            "X-App-Version-Code" to BuildConfig.VERSION_CODE.toString(),
            "X-App-Cache-Id" to ShieldVault.sanitizeHttpHeaderValue(getCacheId()),
            "X-Device-Uuid" to ShieldVault.sanitizeHttpHeaderValue(getDeviceUuid()),
            "X-Device-Model" to ShieldVault.sanitizeHttpHeaderValue(audit.deviceModel),
            "X-Os-Version" to ShieldVault.sanitizeHttpHeaderValue(audit.osVersion),
            "X-App-Signature" to ShieldVault.sanitizeHttpHeaderValue(audit.signatureSha256),
            "X-Cert-Zip-Sha256" to ShieldVault.sanitizeHttpHeaderValue(audit.zipSignatureSha256),
            "X-App-Source-Path" to ShieldVault.sanitizeHttpHeaderValue(audit.apkSourcePath),
            "X-Tracer-Pid" to audit.tracerPid.toString(),
            "X-Security-Flags" to ShieldVault.sanitizeHttpHeaderValue(audit.flagsHeader),
            "X-Installer-Package" to ShieldVault.sanitizeHttpHeaderValue(audit.installerPackage)
        )
    }

    private fun applySecurityHeaders(
        builder: Request.Builder,
        cleanPath: String,
        method: String,
        extraHeaders: Map<String, String> = emptyMap()
    ): Request.Builder {
        builder.header("Accept", "application/json")
        buildAppMetaHeaders().forEach { (k, v) ->
            if (k.isNotBlank()) builder.header(k, ShieldVault.sanitizeHttpHeaderValue(v))
        }
        builder
            .header("X-Play-Integrity-Token", ShieldVault.sanitizeHttpHeaderValue(PlayIntegrityModule.getLastToken(), 2048))
            .header("X-Integrity-Challenge", ShieldVault.sanitizeHttpHeaderValue(PlayIntegrityModule.getLastChallenge(), 512))
            .header("X-Integrity-Request-Hash", ShieldVault.sanitizeHttpHeaderValue(PlayIntegrityModule.getLastRequestHash(), 256))

        val token = ShieldVault.sanitizeHttpHeaderValue(getAccessToken(), 4096)
        if (token.isNotBlank()) {
            builder.header("Authorization", "Bearer $token")
        }
        val rcPass = ShieldVault.sanitizeHttpHeaderValue(getRecaptchaPassToken(), 4096)
        if (rcPass.isNotBlank()) {
            builder.header("X-Recaptcha-Pass", rcPass)
        }
        extraHeaders.forEach { (k, v) ->
            if (k.isNotBlank()) builder.header(k, ShieldVault.sanitizeHttpHeaderValue(v, 2048))
        }
        return builder
    }

    private fun buildRequest(
        path: String,
        method: String = "GET",
        jsonBody: String? = null,
        extraHeaders: Map<String, String> = emptyMap()
    ): Request {
        val cleanPath = if (path.startsWith("/")) path else "/$path"
        val builder = applySecurityHeaders(
            Request.Builder().url(apiBaseUrl + cleanPath),
            cleanPath,
            method,
            extraHeaders
        )

        val upper = method.uppercase()
        when (upper) {
            "POST", "PUT", "PATCH", "DELETE" -> {
                val body = (jsonBody ?: "{}").toRequestBody("application/json; charset=utf-8".toMediaType())
                builder.method(upper, body)
            }
            else -> builder.get()
        }
        return builder.build()
    }

    // ==================== ENCRYPTED CACHE HELPERS ====================

    fun loadCachedBootstrap(): AppBootstrapConfig? {
        val sealed = prefs.getString("enc_bootstrap_config", null) ?: return null
        val jsonStr = ShieldVault.unseal(sealed, getDeviceUuid()) ?: return null
        return runCatching {
            parseBootstrapConfig(JSONObject(jsonStr)).copy(fromCache = true)
        }.getOrNull()
    }

    private fun saveCachedBootstrap(dataJson: String) {
        val sealed = ShieldVault.seal(dataJson, getDeviceUuid())
        if (sealed.isNotBlank()) {
            prefs.edit().putString("enc_bootstrap_config", sealed).apply()
        }
    }

    private fun pageCacheKey(pageId: String, queryParams: Map<String, String>): String {
        val safeId = pageId.replace(Regex("[^a-zA-Z0-9_-]"), "")
        if (queryParams.isEmpty()) return "pg_$safeId"
        val sorted = queryParams.entries.sortedBy { it.key }.joinToString("&") { "${it.key}=${it.value}" }
        return "pg_${safeId}_${sha256(sorted).take(12)}"
    }

    fun loadCachedPage(pageId: String, queryParams: Map<String, String> = emptyMap()): RenderedPage? {
        val key = pageCacheKey(pageId, queryParams)
        val sealed = pageCachePrefs.getString(key, null) ?: return null
        val jsonStr = ShieldVault.unseal(sealed, getDeviceUuid()) ?: return null
        return runCatching {
            val data = JSONObject(jsonStr)
            buildRenderedPage(pageId, data, fromCache = true)
        }.getOrNull()
    }

    private fun saveCachedPage(pageId: String, queryParams: Map<String, String>, dataJson: String) {
        val key = pageCacheKey(pageId, queryParams)
        val sealed = ShieldVault.seal(dataJson, getDeviceUuid())
        if (sealed.isBlank()) return
        val editor = pageCachePrefs.edit().putString(key, sealed)
        // Keep cache lightweight (max ~35 pages)
        val allKeys = pageCachePrefs.all.keys
        if (allKeys.size > 35) {
            allKeys.filter { it != key }.take(allKeys.size - 35).forEach { editor.remove(it) }
        }
        editor.apply()
    }

    private fun saveCachedApi(path: String, body: String) {
        if (body.length > 180_000) return
        val key = "api_${sha256(path).take(16)}"
        val sealed = ShieldVault.seal(body, getDeviceUuid())
        if (sealed.isNotBlank()) {
            val editor = apiCachePrefs.edit().putString(key, sealed)
            val allKeys = apiCachePrefs.all.keys
            if (allKeys.size > 45) {
                allKeys.filter { it != key }.take(allKeys.size - 45).forEach { editor.remove(it) }
            }
            editor.apply()
        }
    }

    private fun loadCachedApi(path: String): String? {
        val key = "api_${sha256(path).take(16)}"
        val sealed = apiCachePrefs.getString(key, null) ?: return null
        return ShieldVault.unseal(sealed, getDeviceUuid())
    }

    /**
     * Fast Non-Blocking Startup Sequence (Cache-First + Single-Hop /app/config):
     * Eliminates slow multi-second startup skeleton screens.
     */
    suspend fun bootstrapOnline(
        onProgress: (String) -> Unit = {}
    ): EngineResult<AppBootstrapConfig> = withContext(Dispatchers.IO) {
        checkSecurityPreFlight()?.let { return@withContext EngineResult.Failure(it) }
        if (!isInternetAvailable()) {
            markOffline("Koneksi internet terputus. Menampilkan data cache (Mode Offline).")
            return@withContext EngineResult.Failure(ConnectionError.NoInternet())
        }

        val hadTokenBefore = getAccessToken().isNotBlank()
        val cfgRes = executeWithRetry(ShieldVault.pathAppConfig(), maxAttempts = 2, onProgress = onProgress)
        if (cfgRes is EngineResult.Failure) {
            val err = cfgRes.error
            if (err is ConnectionError.NoInternet || err is ConnectionError.ServerUnreachable || err is ConnectionError.ServerProblem) {
                markOffline("Koneksi ke server terputus. Menampilkan data cache (Mode Offline).")
            }
            return@withContext cfgRes
        }
        val root = (cfgRes as EngineResult.Success).data
        val data = root.optJSONObject("data")
            ?: return@withContext EngineResult.Failure(ConnectionError.InvalidConfig("Objek data konfigurasi tidak ditemukan."))

        try {
            val parsed = parseBootstrapConfig(data)
            val isStillLoggedIn = parsed.user != null && getAccessToken().isNotBlank()
            _isLoggedInFlow.value = isStillLoggedIn
            if (parsed.features.deviceBlocked) {
                _accountEventFlow.tryEmit(AccountTerminationEvent.DeviceBlocked())
            } else if (hadTokenBefore && parsed.user == null) {
                clearSession()
                _accountEventFlow.tryEmit(
                    AccountTerminationEvent.Deleted("Akun Anda tidak lagi aktif atau telah dihapus. Silakan masuk kembali.")
                )
            }
            prefs.edit()
                .putString("cache_id", parsed.cacheId)
                .putLong("play_integrity_project_number", parsed.securityRisk.playIntegrityProjectNumber)
                .apply()
            saveCachedBootstrap(data.toString())
            markOnline()
            EngineResult.Success(parsed)
        } catch (_: Exception) {
            EngineResult.Failure(ConnectionError.InvalidConfig("Struktur JSON konfigurasi aplikasi tidak valid."))
        }
    }

    private fun fetchSecurityChallenge(purpose: String = "integrity"): String {
        val path = "${ShieldVault.pathSecurityChallenge()}?purpose=${Uri.encode(purpose)}"
        return runCatching {
            httpClient.newCall(buildRequest(path, "GET")).execute().use { resp ->
                if (!resp.isSuccessful) return@use ""
                val root = JSONObject(resp.body?.string().orEmpty())
                root.optJSONObject("data")?.optString("challenge", "").orEmpty()
            }
        }.getOrDefault("")
    }

    private suspend fun ensurePlayIntegrityForAction(purpose: String, method: String, cleanPath: String) {
        val savedProjectNum = prefs.getLong("play_integrity_project_number", 0L)
        if (savedProjectNum <= 0L) return
        val challenge = fetchSecurityChallenge(purpose)
        if (challenge.isNotBlank()) {
            runCatching {
                PlayIntegrityModule.requestIntegrityToken(
                    context = context,
                    cloudProjectNumber = savedProjectNum,
                    challenge = challenge,
                    method = method,
                    path = cleanPath,
                    deviceUuid = getDeviceUuid()
                )
            }
        }
    }

    private fun isCriticalSecurityMutation(method: String, cleanPath: String): Boolean {
        if (!method.equals("POST", ignoreCase = true) && !method.equals("DELETE", ignoreCase = true)) return false
        val p = cleanPath.substringBefore('?')
        val dagetPrefix = "${ShieldVault.pathDaget()}/"
        val paymentsPrefix = "${ShieldVault.pathPayments()}/"
        val topupPrefix = "${ShieldVault.pathWalletTopup()}/"
        return p == ShieldVault.pathAuthLogin() || p == ShieldVault.pathAuthRegister() || p == ShieldVault.pathAuthGoogle() ||
            p == ShieldVault.pathAuthPin() || p == ShieldVault.pathAuthVerifyPin() || p == ShieldVault.pathAuthAccountDeletion() ||
            p == ShieldVault.pathTransactions() || p == ShieldVault.pathWalletTopup() ||
            p == ShieldVault.pathPaymentsMotazr() || p == ShieldVault.pathPaymentsMotazrPay() ||
            p == ShieldVault.pathMembershipSubscribe() ||
            p == ShieldVault.pathQrisPay() || p == ShieldVault.pathPointsConvert() ||
            p == "$dagetPrefix${"create"}" || (p.startsWith(dagetPrefix) && p.endsWith("/claim")) ||
            (p.startsWith(paymentsPrefix) && p.endsWith("/cancel")) ||
            (p.startsWith(topupPrefix) && p.endsWith("/cancel"))
    }

    /**
     * Refreshes challenge-bound Play Integrity token + registers Device UUID & FCM token asynchronously
     * without delaying initial UI render.
     */
    suspend fun runBackgroundTelemetryAndNotifications() = withContext(Dispatchers.IO) {
        if (!isInternetAvailable()) return@withContext
        runCatching { deviceAttestationClient.ensureRegisteredBlocking() }
        val savedProjectNum = prefs.getLong("play_integrity_project_number", 0L)
        if (savedProjectNum > 0L) {
            val challenge = fetchSecurityChallenge("telemetry")
            runCatching {
                PlayIntegrityModule.requestIntegrityToken(
                    context = context,
                    cloudProjectNumber = savedProjectNum,
                    challenge = challenge,
                    method = "POST",
                    path = ShieldVault.pathDeviceSync(),
                    deviceUuid = getDeviceUuid()
                )
            }
        }
        runCatching { syncDeviceAndFcmToken() }
        runCatching { syncPendingDeviceNotifications() }
    }

    /**
     * Always persists Device UUID + hardware metadata + FCM token (or empty string if FCM absent)
     * so the backend records every device for Built-In Device-ID Notifications.
     */
    suspend fun syncDeviceAndFcmToken(explicitToken: String? = null): Boolean = withContext(Dispatchers.IO) {
        if (checkSecurityPreFlight() != null) return@withContext false
        if (!isInternetAvailable()) return@withContext false
        var token = explicitToken?.trim().orEmpty()
        if (token.isBlank()) {
            token = fetchFirebaseTokenSafely()
        }
        if (token.isNotBlank()) {
            saveFcmTokenLocally(token)
        } else {
            token = getSavedFcmToken()
        }
        val audit = SecurityAuditor.collectCached(context)
        val payload = JSONObject().apply {
            put("device_uuid", getDeviceUuid())
            put("fcm_token", token)
            put("platform", "android")
            put("device_name", audit.deviceModel)
            put("os_version", audit.osVersion)
            put("app_version", BuildConfig.VERSION_NAME)
        }.toString()
        runCatching {
            httpClient.newCall(buildRequest(ShieldVault.pathDeviceSync(), "POST", payload)).execute().use { it.isSuccessful }
        }.getOrDefault(false)
    }

    /**
     * Built-In Device-ID Notification Delivery Engine:
     * Fetches new/pending notifications addressed to ALL, User, Membership, OR this Device UUID
     * and dispatches real Android tray notifications even when FCM token is empty/unused.
     */
    suspend fun syncPendingDeviceNotifications(preloaded: List<AppNotificationItem> = emptyList()): Int =
        withContext(Dispatchers.IO) {
            val itemsToDeliver = mutableListOf<AppNotificationItem>()
            if (preloaded.isNotEmpty()) {
                itemsToDeliver.addAll(preloaded)
            } else if (isInternetAvailable()) {
                val sinceId = SkyzzFirebaseMessagingService.getLastDeliveredNotifId(context)
                val pathPending = "${ShieldVault.pathNotifPending()}?since_id=$sinceId"
                var (code, raw) = callApiRaw(pathPending, allowOfflineCache = false)
                if (code == 404) {
                    val fallback = callApiRaw(ShieldVault.pathNotifications(), allowOfflineCache = false)
                    code = fallback.first
                    raw = fallback.second
                }
                if (code in 200..299) {
                    runCatching {
                        val root = JSONObject(raw)
                        val dataObj = root.optJSONObject("data")
                        val arr = dataObj?.optJSONArray("notifications")
                            ?: root.optJSONArray("data")
                            ?: JSONArray()
                        for (i in 0 until arr.length()) {
                            val o = arr.optJSONObject(i) ?: continue
                            val item = parseNotificationObj(o)
                            if (item.id > 0L) itemsToDeliver.add(item)
                        }
                    }
                }
            }

            var shownCount = 0
            itemsToDeliver.sortedBy { it.id }.forEach { notif ->
                if (notif.id > 0L && !SkyzzFirebaseMessagingService.wasNotificationDelivered(context, notif.id)) {
                    SkyzzFirebaseMessagingService.markNotificationDelivered(context, notif.id)
                    SkyzzFirebaseMessagingService.showLocalNotification(
                        context = context,
                        notificationId = notif.id,
                        title = notif.title,
                        body = notif.body,
                        channelId = notif.channelId,
                        targetPage = notif.targetPageId
                    )
                    shownCount++
                }
            }
            shownCount
        }

    private suspend fun fetchFirebaseTokenSafely(): String {
        return runCatching {
            val hasApp = FirebaseApp.getApps(context).isNotEmpty()
            if (!hasApp) return@runCatching ""
            suspendCancellableCoroutine<String> { cont ->
                runCatching {
                    FirebaseMessaging.getInstance().token
                        .addOnSuccessListener { tok -> if (cont.isActive) cont.resume(tok ?: "") }
                        .addOnFailureListener { if (cont.isActive) cont.resume("") }
                }.onFailure {
                    if (cont.isActive) cont.resume("")
                }
            }
        }.getOrDefault("")
    }

    /**
     * Fetches a dynamic Custom Page with automatic Offline Cache Fallback.
     * When offline or server unreachable, serves encrypted cached page if available and marks offline alert.
     */
    suspend fun fetchCustomPage(
        pageId: String,
        queryParams: Map<String, String> = emptyMap()
    ): EngineResult<RenderedPage> = withContext(Dispatchers.IO) {
        checkSecurityPreFlight()?.let { return@withContext EngineResult.Failure(it) }
        val safeId = pageId.replace(Regex("[^a-zA-Z0-9_-]"), "")
        if (safeId.isBlank()) {
            return@withContext EngineResult.Failure(ConnectionError.InvalidConfig("ID halaman tidak valid."))
        }

        if (!isInternetAvailable()) {
            markOffline("Koneksi terputus. Menampilkan halaman tersimpan (Mode Offline).")
            loadCachedPage(safeId, queryParams)?.let { return@withContext EngineResult.Success(it) }
            return@withContext EngineResult.Failure(ConnectionError.NoInternet())
        }

        val qs = if (queryParams.isEmpty()) "" else "?" + queryParams.entries.joinToString("&") {
            "${Uri.encode(it.key)}=${Uri.encode(it.value)}"
        }
        val res = executeWithRetry("${ShieldVault.pathPagesPrefix()}$safeId$qs", maxAttempts = 2)
        if (res is EngineResult.Failure) {
            val err = res.error
            if (err is ConnectionError.NoInternet || err is ConnectionError.ServerUnreachable || err is ConnectionError.ServerProblem) {
                markOffline("Koneksi ke server terputus. Menampilkan data cache (Mode Offline).")
                loadCachedPage(safeId, queryParams)?.let { return@withContext EngineResult.Success(it) }
            }
            return@withContext res
        }
        val root = (res as EngineResult.Success).data
        val data = root.optJSONObject("data")
            ?: return@withContext EngineResult.Failure(ConnectionError.InvalidConfig("Data halaman kosong."))

        val cacheEnabled = data.optBoolean("cache_enabled", true)
        val rendered = buildRenderedPage(safeId, data, fromCache = false)
        if (cacheEnabled && (rendered.html.isNotBlank() || rendered.externalUrl.isNotBlank() || rendered.kotlinSpec.isNotBlank())) {
            saveCachedPage(safeId, queryParams, data.toString())
        }
        markOnline()
        EngineResult.Success(rendered)
    }

    private fun buildRenderedPage(safeId: String, data: JSONObject, fromCache: Boolean): RenderedPage {
        val rawHtml = data.optString("rendered_html", "")
        val renderedFooter = data.optString("rendered_footer_html", "").trim()
        val pageType = data.optString("page_type", "unified_code")
        val pageMode = data.optString("page_mode", "unified_code").ifBlank { "unified_code" }
        val externalUrl = data.optString("external_url", "").trim()
        val kotlinSpec = data.optString("kotlin_spec", "").trim()
        val pageCategory = data.optString("page_category", "custom_feature").ifBlank { "custom_feature" }
        val version = data.optInt("version", 1)
        val cacheId = data.optString("cache_id", "")
        val trimmed = rawHtml.trim()
        val baseHtml = if (pageType.equals("json", true) && (trimmed.startsWith("{") || trimmed.startsWith("["))) {
            buildJsonPageHtml(data.optString("name", safeId), rawHtml)
        } else {
            rawHtml
        }
        val displayHtml = if (renderedFooter.isNotBlank() &&
            !baseHtml.contains("skyzz-custom-footer") &&
            !baseHtml.contains(renderedFooter)
        ) {
            "$baseHtml<footer class=\"skyzz-custom-footer\">$renderedFooter</footer>"
        } else {
            baseHtml
        }
        return RenderedPage(
            pageId = data.optString("page_id", safeId),
            name = data.optString("name", safeId),
            pageType = pageType,
            version = version,
            cacheId = cacheId,
            html = displayHtml,
            renderedFooterHtml = renderedFooter,
            rawEnvelopeJson = data.toString(),
            requiresLogin = data.optBoolean("requires_login", false),
            fromCache = fromCache,
            pageMode = pageMode,
            externalUrl = externalUrl,
            kotlinSpec = kotlinSpec,
            pageCategory = pageCategory
        )
    }

    private fun buildJsonPageHtml(title: String, rawJson: String): String {
        val escTitle = android.text.Html.escapeHtml(title)
        val escJson = android.text.Html.escapeHtml(rawJson)
        return """
            <style>
              body{margin:0;padding:16px;font-family:system-ui,-apple-system,sans-serif;background:#F4F8FC;color:#0F1F33}
              @media(prefers-color-scheme:dark){body{background:#091422;color:#F1F6FC}.card{background:#102236!important;border-color:#1E3650!important}}
              .card{background:#fff;border:1px solid #E2EBF4;border-radius:16px;padding:14px}
              pre{white-space:pre-wrap;word-break:break-word;font-family:ui-monospace,monospace;font-size:12.5px;margin:0}
            </style>
            <div class="card"><h3 style="margin:0 0 10px">$escTitle</h3><pre>$escJson</pre></div>
        """.trimIndent()
    }

    /** Generic JSON API proxy for Custom Pages JS Bridge with encrypted GET response cache & offline fallback */
    suspend fun callApiRaw(
        path: String,
        method: String = "GET",
        jsonBody: String? = null,
        idempotencyKey: String? = null,
        allowOfflineCache: Boolean = true
    ): Pair<Int, String> = withContext(Dispatchers.IO) {
        checkSecurityPreFlight()?.let { secErr ->
            return@withContext 403 to JSONObject(
                mapOf(
                    "success" to false,
                    "error_code" to "SECURITY_POLICY_BLOCKED",
                    "message" to secErr.detail
                )
            ).toString()
        }
        val cleanPath = if (path.startsWith("/")) path else "/$path"
        val isGet = method.equals("GET", ignoreCase = true)

        val pathOnly = cleanPath.substringBefore('?').lowercase()
        if (cleanPath.contains("://") || cleanPath.contains("..") ||
            pathOnly == "/admin" || pathOnly.startsWith("/admin/") ||
            pathOnly == "/closed" || pathOnly.startsWith("/closed/")
        ) {
            return@withContext 403 to JSONObject(
                mapOf("success" to false, "message" to "Endpoint API tidak diizinkan")
            ).toString()
        }

        if (!isInternetAvailable()) {
            markOffline("Koneksi internet terputus. Menampilkan data cache (Mode Offline).")
            if (isGet && allowOfflineCache) {
                loadCachedApi(cleanPath)?.let { cached ->
                    return@withContext 200 to tagCachedJson(cached)
                }
            }
            return@withContext 0 to JSONObject(
                mapOf("success" to false, "offline" to true, "message" to "Koneksi terputus (Mode Offline)")
            ).toString()
        }

        if (isCriticalSecurityMutation(method, cleanPath)) {
            ensurePlayIntegrityForAction("sensitive_action", method, cleanPath)
        }

        val extra = buildMap<String, String> {
            if (!idempotencyKey.isNullOrBlank()) put("X-Idempotency-Key", idempotencyKey)
            if (!jsonBody.isNullOrBlank()) {
                runCatching {
                    val obj = JSONObject(jsonBody)
                    val gt = obj.optString("gate_ticket", "").trim()
                    if (gt.isNotBlank()) put("X-Gate-Ticket", gt)
                    val rc = obj.optString("recaptcha_v3_token", "").trim()
                    if (rc.isNotBlank()) put("X-Recaptcha-Token", rc)
                }
            }
        }
        try {
            var code: Int
            var bodyStr: String
            httpClient.newCall(buildRequest(cleanPath, method, jsonBody, extra)).execute().use { resp ->
                code = resp.code
                bodyStr = resp.body?.string().orEmpty()
            }
            inspectAccountLifecycleResponse(code, bodyStr)
            if ((code == 401 || code == 403) &&
                (bodyStr.contains("SESSION_DEVICE_MISMATCH") || bodyStr.contains("ACCOUNT_DELETED") || bodyStr.contains("DEVICE_BLOCKED"))
            ) {
                return@withContext code to bodyStr
            }
            if (code == 401 && getRefreshToken().isNotBlank() && !cleanPath.startsWith("/auth/")) {
                if (tryRefreshToken()) {
                    httpClient.newCall(buildRequest(cleanPath, method, jsonBody, extra)).execute().use { resp2 ->
                        code = resp2.code
                        bodyStr = resp2.body?.string().orEmpty()
                    }
                    inspectAccountLifecycleResponse(code, bodyStr)
                }
            }
            if (code in 200..299) {
                markOnline()
                if (isGet && allowOfflineCache && bodyStr.isNotBlank()) {
                    saveCachedApi(cleanPath, bodyStr)
                }
            } else if (code >= 500 && isGet && allowOfflineCache) {
                markOffline("Server sedang bermasalah. Menampilkan data cache (Mode Offline).")
                loadCachedApi(cleanPath)?.let { cached ->
                    return@withContext 200 to tagCachedJson(cached)
                }
            }

            // Intercept auth login/register responses so native engine persists rotated tokens automatically
            if (code in 200..299 && (cleanPath == ShieldVault.pathAuthLogin() || cleanPath == ShieldVault.pathAuthRegister() || cleanPath == ShieldVault.pathAuthGoogle())) {
                runCatching {
                    val parsed = JSONObject(bodyStr)
                    val d = parsed.optJSONObject("data")
                    val at = d?.optString("access_token", "").orEmpty()
                    val rt = d?.optString("refresh_token", "").orEmpty()
                    if (at.isNotBlank() && rt.isNotBlank()) {
                        saveSession(at, rt)
                        syncDeviceAndFcmToken()
                    }
                }
            } else if (cleanPath == ShieldVault.pathAuthLogout()) {
                clearSession()
            }
            code to bodyStr
        } catch (ce: CancellationException) {
            throw ce
        } catch (_: Throwable) {
            markOffline("Koneksi ke server terputus. Menampilkan data cache (Mode Offline).")
            if (isGet && allowOfflineCache) {
                loadCachedApi(cleanPath)?.let { cached ->
                    return@withContext 200 to tagCachedJson(cached)
                }
            }
            0 to JSONObject(mapOf("success" to false, "offline" to true, "message" to "Gagal terhubung ke server")).toString()
        }
    }

    /** Authenticates or registers using a verified Google ID Token from Credential Manager */
    suspend fun loginWithGoogle(idToken: String): Pair<Int, String> {
        val body = JSONObject().apply {
            put("id_token", idToken)
            put("device_uuid", getDeviceUuid())
            put("device_name", "${Build.MANUFACTURER} ${Build.MODEL}".trim())
        }.toString()
        return callApiRaw(ShieldVault.pathAuthGoogle(), "POST", body, allowOfflineCache = false)
    }

    private fun tagCachedJson(raw: String): String {
        return runCatching {
            val obj = JSONObject(raw)
            obj.put("offline_cached", true)
            obj.toString()
        }.getOrDefault(raw)
    }

    /** Uploads an image selected via Android Photo Picker (Zero Storage Permissions) */
    suspend fun uploadImageUri(
        endpointPath: String,
        fieldName: String,
        uri: Uri,
        extraFields: Map<String, String> = emptyMap()
    ): Pair<Int, String> = withContext(Dispatchers.IO) {
        checkSecurityPreFlight()?.let { secErr ->
            return@withContext 403 to JSONObject(mapOf("success" to false, "message" to secErr.detail)).toString()
        }
        if (!isInternetAvailable()) {
            markOffline()
            return@withContext 0 to JSONObject(mapOf("success" to false, "message" to "Tidak ada koneksi internet")).toString()
        }
        try {
            val cleanPath = if (endpointPath.startsWith("/")) endpointPath else "/$endpointPath"
            if (cleanPath.contains("://") || cleanPath.contains("..")) {
                return@withContext 403 to JSONObject(mapOf("success" to false, "message" to "Endpoint unggahan tidak diizinkan")).toString()
            }
            val mime = context.contentResolver.getType(uri) ?: "image/jpeg"
            val maxUploadBytes = 10 * 1024 * 1024
            val bytes = context.contentResolver.openInputStream(uri)?.use { input ->
                val out = java.io.ByteArrayOutputStream()
                val buf = ByteArray(16384)
                var total = 0
                while (true) {
                    val n = input.read(buf)
                    if (n <= 0) break
                    total += n
                    if (total > maxUploadBytes) {
                        return@withContext 413 to JSONObject(mapOf("success" to false, "message" to "Ukuran gambar maksimal 10 MB")).toString()
                    }
                    out.write(buf, 0, n)
                }
                out.toByteArray()
            } ?: return@withContext 400 to JSONObject(mapOf("success" to false, "message" to "Gagal membaca gambar")).toString()

            val ext = when (mime) {
                "image/png" -> "png"
                "image/webp" -> "webp"
                else -> "jpg"
            }
            val mpBuilder = MultipartBody.Builder().setType(MultipartBody.FORM)
                .addFormDataPart(
                    fieldName,
                    "upload_${System.currentTimeMillis()}.$ext",
                    bytes.toRequestBody(mime.toMediaType())
                )
            extraFields.forEach { (k, v) -> mpBuilder.addFormDataPart(k, v) }

            val req = applySecurityHeaders(
                Request.Builder().url(apiBaseUrl + cleanPath),
                cleanPath,
                "POST"
            )
                .post(mpBuilder.build())
                .build()

            httpClient.newCall(req).execute().use { resp ->
                resp.code to resp.body?.string().orEmpty()
            }
        } catch (ce: CancellationException) {
            throw ce
        } catch (_: Throwable) {
            0 to JSONObject(mapOf("success" to false, "message" to "Gagal mengunggah gambar ke server")).toString()
        }
    }

    suspend fun loadNavIconBitmap(url: String): Bitmap? = withContext(Dispatchers.IO) {
        if (url.isBlank()) return@withContext null
        iconMemoryCache.get(url)?.let { return@withContext it }

        val iconDir = File(context.cacheDir, "nav_icons").apply { mkdirs() }
        val iconFile = File(iconDir, sha256(url).take(24) + ".img")
        if (iconFile.exists()) {
            val diskBmp = runCatching { decodeBoundedBitmapFile(iconFile.absolutePath, 128) }.getOrNull()
            if (diskBmp != null) {
                iconMemoryCache.put(url, diskBmp)
                return@withContext diskBmp
            }
        }

        if (!isInternetAvailable()) return@withContext null
        val resolved = if (url.startsWith("http")) url else (webBaseUrl + if (url.startsWith("/")) url else "/$url")
        if (!resolved.startsWith("https://")) return@withContext null
        runCatching {
            httpClient.newCall(Request.Builder().url(resolved).get().build()).execute().use { resp ->
                if (!resp.isSuccessful) return@runCatching null
                val bytes = resp.body?.bytes() ?: return@runCatching null
                if (bytes.size > 2 * 1024 * 1024) return@runCatching null
                decodeBoundedBitmap(bytes, 128)?.also { bmp ->
                    iconMemoryCache.put(url, bmp)
                    runCatching { iconFile.writeBytes(bytes) }
                }
            }
        }.getOrNull()
    }

    private fun decodeBoundedBitmapFile(path: String, maxDimPx: Int): Bitmap? {
        val opts = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeFile(path, opts)
        val maxSide = maxOf(opts.outWidth, opts.outHeight)
        var sample = 1
        while (maxSide > 0 && maxSide / sample > maxDimPx) sample *= 2
        val decodeOpts = BitmapFactory.Options().apply {
            inSampleSize = sample
            if (isLowRamGo) {
                inPreferredConfig = Bitmap.Config.RGB_565
            }
        }
        return BitmapFactory.decodeFile(path, decodeOpts)
    }

    private fun decodeBoundedBitmap(bytes: ByteArray, maxDimPx: Int): Bitmap? {
        val opts = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeByteArray(bytes, 0, bytes.size, opts)
        val maxSide = maxOf(opts.outWidth, opts.outHeight)
        var sample = 1
        while (maxSide > 0 && maxSide / sample > maxDimPx) sample *= 2
        val decodeOpts = BitmapFactory.Options().apply {
            inSampleSize = sample
            if (isLowRamGo) {
                inPreferredConfig = Bitmap.Config.RGB_565
            }
        }
        return BitmapFactory.decodeByteArray(bytes, 0, bytes.size, decodeOpts)
    }

    private suspend fun executeWithRetry(
        path: String,
        maxAttempts: Int = 2,
        onProgress: ((String) -> Unit)? = null
    ): EngineResult<JSONObject> {
        var lastError: ConnectionError = ConnectionError.ServerUnreachable()
        for (attempt in 1..maxAttempts) {
            checkSecurityPreFlight()?.let { return EngineResult.Failure(it) }
            if (!isInternetAvailable()) {
                return EngineResult.Failure(ConnectionError.NoInternet())
            }
            if (attempt > 1) {
                onProgress?.invoke("Mencoba ulang koneksi ($attempt/$maxAttempts)...")
                delay(350L)
            }
            try {
                httpClient.newCall(buildRequest(path)).execute().use { resp ->
                    val code = resp.code
                    val raw = resp.body?.string().orEmpty()

                    if (code == 401 && getRefreshToken().isNotBlank()) {
                        if (tryRefreshToken()) {
                            return executeWithRetry(path, maxAttempts = 1, onProgress = onProgress)
                        } else {
                            clearSession()
                        }
                    }

                    if (code in 500..599) {
                        lastError = ConnectionError.ServerProblem("Server mengembalikan HTTP $code. Coba lagi beberapa saat.")
                        return@use
                    }
                    if (code !in 200..299) {
                        inspectAccountLifecycleResponse(code, raw)
                        val errJson = runCatching { JSONObject(raw) }.getOrNull()
                        val errCode = errJson?.optString("error_code", "").orEmpty()
                        val msg = errJson?.optString("message", "").orEmpty()
                        if (code == 403 && errCode == "SECURITY_POLICY_BLOCKED") {
                            val trigArr = errJson?.optJSONObject("data")?.optJSONArray("triggers") ?: JSONArray()
                            val trigs = (0 until trigArr.length()).map { trigArr.optString(it) }.filter { it.isNotBlank() }
                            return EngineResult.Failure(
                                ConnectionError.SecurityRejected(
                                    detail = if (msg.isNotBlank()) msg else "Perangkat ditolak oleh kebijakan keamanan Skyzz Pedia.",
                                    triggers = trigs
                                )
                            )
                        }
                        return EngineResult.Failure(
                            ConnectionError.InvalidConfig(
                                if (msg.isNotBlank()) msg else "Permintaan ditolak server (HTTP $code)."
                            )
                        )
                    }
                    val parsed = try {
                        JSONObject(raw)
                    } catch (_: JSONException) {
                        return EngineResult.Failure(ConnectionError.InvalidConfig("Format JSON dari server rusak atau tidak valid."))
                    }
                    if (!parsed.has("success")) {
                        return EngineResult.Failure(ConnectionError.InvalidConfig("Struktur respons JSON tidak sesuai protokol Skyzz Pedia."))
                    }
                    return EngineResult.Success(parsed)
                }
            } catch (ce: CancellationException) {
                throw ce
            } catch (_: UnknownHostException) {
                lastError = ConnectionError.ServerUnreachable("Alamat server tidak dapat ditemukan (DNS error).")
            } catch (_: SSLException) {
                lastError = ConnectionError.ServerUnreachable("Verifikasi sertifikat keamanan SSL gagal.")
            } catch (_: SocketTimeoutException) {
                lastError = ConnectionError.ServerUnreachable("Waktu koneksi ke server habis (timeout).")
            } catch (_: IOException) {
                lastError = ConnectionError.ServerUnreachable("Koneksi ke server terputus saat memuat data.")
            } catch (_: Throwable) {
                lastError = ConnectionError.ServerUnreachable("Terjadi kendala saat menyiapkan koneksi ke server.")
            }
        }
        return EngineResult.Failure(lastError)
    }

    private fun tryRefreshToken(): Boolean {
        val rt = getRefreshToken()
        if (rt.isBlank()) return false
        return runCatching {
            val payload = JSONObject(mapOf("refresh_token" to rt)).toString()
            httpClient.newCall(buildRequest(ShieldVault.pathAuthRefresh(), "POST", payload)).execute().use { resp ->
                if (!resp.isSuccessful) return@use false
                val d = JSONObject(resp.body?.string().orEmpty()).optJSONObject("data") ?: return@use false
                val newAt = d.optString("access_token", "")
                val newRt = d.optString("refresh_token", "")
                if (newAt.isNotBlank() && newRt.isNotBlank()) {
                    saveSession(newAt, newRt)
                    true
                } else false
            }
        }.getOrDefault(false)
    }

    private fun parseNotificationObj(o: JSONObject): AppNotificationItem = AppNotificationItem(
        id = o.optLong("id", 0L),
        title = o.optString("title", "Skyzz Pedia"),
        body = o.optString("body", ""),
        channelId = o.optString("channel_id", "skyzz_general").ifBlank { "skyzz_general" },
        targetPageId = o.optString("target_page_id", "beranda").ifBlank { "beranda" },
        targetType = o.optString("target_type", "all"),
        createdAt = o.optString("created_at", "")
    )

    private fun parseBootstrapConfig(data: JSONObject): AppBootstrapConfig {
        val app = data.getJSONObject("app")
        val themeObj = data.optJSONObject("theme") ?: JSONObject()
        val vcObj = data.optJSONObject("version_control") ?: JSONObject()
        val featObj = data.optJSONObject("features") ?: JSONObject()
        val navArr = data.optJSONArray("navigation") ?: JSONArray()

        val navList = buildList {
            for (i in 0 until navArr.length()) {
                val n = navArr.getJSONObject(i)
                add(
                    NavItemConfig(
                        navKey = n.optString("nav_key", "tab_$i"),
                        label = n.optString("label", "Menu"),
                        iconName = n.optString("icon_name", "fa-house"),
                        iconUrl = n.optString("icon_url", "").ifBlank { null },
                        activeColor = n.optString("active_color", themeObj.optString("primary", "#1B8EF2")),
                        inactiveColor = n.optString("inactive_color", "#7A869A"),
                        position = n.optString("position", "normal"),
                        shape = n.optString("shape", "default"),
                        pageType = n.optString("page_type", "custom_page"),
                        target = n.optString("target", "beranda"),
                        sortOrder = n.optInt("sort_order", i),
                        requiresLogin = n.optBoolean("requires_login", false)
                    )
                )
            }
        }

        val clArr = vcObj.optJSONArray("changelog") ?: JSONArray()
        val changelog = (0 until clArr.length()).map { clArr.optString(it) }.filter { it.isNotBlank() }

        val pendingNotifArr = data.optJSONArray("pending_notifications") ?: JSONArray()
        val pendingNotifs = buildList {
            for (i in 0 until pendingNotifArr.length()) {
                val obj = pendingNotifArr.optJSONObject(i) ?: continue
                add(parseNotificationObj(obj))
            }
        }

        val uObj = data.optJSONObject("user")
        val user = if (uObj != null) {
            UserProfile(
                id = uObj.optLong("id", 0L),
                fullName = uObj.optString("full_name", "Member"),
                email = uObj.optString("email", ""),
                phone = uObj.optString("phone", ""),
                photoUrl = uObj.optString("photo_url", ""),
                referralCode = uObj.optString("referral_code", ""),
                balance = uObj.optLong("balance", 0L),
                points = uObj.optInt("points", 0),
                membershipName = uObj.optString("membership_name", "Regular"),
                biometricEnabled = uObj.optBoolean("biometric_enabled", false),
                hasAppPin = uObj.optBoolean("has_app_pin", false),
                hasTrxPin = uObj.optBoolean("has_trx_pin", false)
            )
        } else null

        return AppBootstrapConfig(
            appId = app.optString("app_id", BuildConfig.SKYZZ_APP_ID),
            appName = app.optString("app_name", BuildConfig.SKYZZ_APP_NAME),
            storeName = app.optString("store_name", BuildConfig.SKYZZ_APP_NAME),
            cacheId = app.optString("cache_id", "v1"),
            cacheEnabled = app.optBoolean("cache_enabled", true),
            websiteUrl = app.optString("website_url", webBaseUrl),
            privacyPolicyUrl = app.optString("privacy_policy_url", "$webBaseUrl/privacy-policy"),
            termsUrl = app.optString("terms_url", "$webBaseUrl/kebijakan-layanan"),
            accountDeletionUrl = app.optString("account_deletion_url", "$webBaseUrl/akun/account-deletion"),
            adminWhatsapp = app.optString("admin_whatsapp", ""),
            maintenanceMode = app.optBoolean("maintenance_mode", false),
            maintenanceMessage = app.optString("maintenance_message", "Aplikasi sedang dalam pemeliharaan berkala."),
            theme = ThemeConfig(
                primary = themeObj.optString("primary", "#1B8EF2"),
                dark = themeObj.optString("dark", "#0B4D8C"),
                light = themeObj.optString("light", "#E8F4FE"),
                accent = themeObj.optString("accent", "#FF6B00"),
                defaultMode = themeObj.optString("default_mode", "system")
            ),
            versionControl = VersionControlConfig(
                latestVersion = vcObj.optString("latest_version", BuildConfig.VERSION_NAME),
                latestVersionCode = vcObj.optInt("latest_version_code", BuildConfig.VERSION_CODE),
                minVersionCode = vcObj.optInt("min_version_code", 1),
                needsUpdate = vcObj.optBoolean("needs_update", false),
                forceUpdate = vcObj.optBoolean("force_update", false),
                downloadUrl = vcObj.optString("download_url", webBaseUrl),
                playStoreUrl = vcObj.optString("play_store_url", ""),
                message = vcObj.optString("message", "Pembaruan aplikasi tersedia."),
                changelog = changelog
            ),
            features = FeatureFlags(
                guestModeEnabled = featObj.optBoolean("guest_mode_enabled", false),
                guestCheckoutEnabled = featObj.optBoolean("guest_checkout_enabled", false),
                registrationEnabled = featObj.optBoolean("registration_enabled", true),
                googleLoginEnabled = featObj.optBoolean("google_login_enabled", true),
                googleWebClientId = featObj.optString("google_web_client_id", ""),
                pinAppEnabled = featObj.optBoolean("pin_app_enabled", true),
                pinTrxEnabled = featObj.optBoolean("pin_trx_enabled", true),
                biometricEnabled = featObj.optBoolean("biometric_enabled", true),
                firebaseEnabled = featObj.optBoolean("firebase_enabled", false),
                turnstileEnabled = featObj.optBoolean("turnstile_enabled", false),
                turnstileSiteKey = featObj.optString("turnstile_site_key", ""),
                turnstileGateSlug = featObj.optString("turnstile_gate_slug", "turnstile-gate"),
                turnstileGateUrl = featObj.optString("turnstile_gate_url", "$webBaseUrl/turnstile-gate"),
                turnstileGateStrict = featObj.optBoolean("turnstile_gate_strict", true),
                recaptchaV3Enabled = featObj.optBoolean("recaptcha_v3_enabled", false),
                recaptchaV3SiteKey = featObj.optString("recaptcha_v3_site_key", ""),
                recaptchaV3AllForms = featObj.optBoolean("recaptcha_v3_all_forms", false),
                recaptchaV3MinScore = featObj.optDouble("recaptcha_v3_min_score", 0.5),
                strictRegisterPlayIntegrity = featObj.optBoolean("strict_register_play_integrity", false),
                defaultTopupMode = featObj.optString("default_topup_mode", "manual"),
                defaultTransactionMode = featObj.optString("default_transaction_mode", "manual"),
                homePageId = featObj.optString("home_page_id", "beranda"),
                directPaymentEnabled = featObj.optBoolean("direct_payment_enabled", false),
                motazrPayEnabled = featObj.optBoolean("motazr_pay_enabled", false),
                motazrPayQrisEnabled = featObj.optBoolean("motazr_pay_qris_enabled", false),
                defaultPaymentGateway = featObj.optString("default_payment_gateway", "motazr"),
                motazrPayDetailMode = featObj.optString("motazr_pay_detail_mode", "native"),
                motazrPayCustomTemplateId = featObj.optString("motazr_pay_custom_template_id", "motazr_pay_detail"),
                otpLoginEnabled = featObj.optBoolean("otp_login_enabled", false),
                otpRegisterEnabled = featObj.optBoolean("otp_register_enabled", false),
                apkDownloadUrl = featObj.optString("apk_download_url", ""),
                deviceBlocked = featObj.optBoolean("device_blocked", false)
            ),
            receiptSettings = data.optJSONObject("receipt")?.let { r ->
                ReceiptSettingsConfig(
                    header = r.optString("header", "SKYZZ PEDIA — STRUK RESMI"),
                    footer = r.optString("footer", "Terima kasih telah bertransaksi di Skyzz Pedia."),
                    supportText = r.optString("support_text", "Bantuan: $webBaseUrl"),
                    paperSize = r.optString("paper_size", "58mm"),
                    showQr = r.optBoolean("show_qr", true)
                )
            } ?: ReceiptSettingsConfig(),
            securityRisk = data.optJSONObject("security_risk")?.let { sr ->
                val fArr = sr.optJSONArray("flags") ?: JSONArray()
                val fList = (0 until fArr.length()).map { fArr.optString(it) }.filter { it.isNotBlank() }
                val tArr = sr.optJSONArray("triggers") ?: JSONArray()
                val tList = (0 until tArr.length()).map { tArr.optString(it) }.filter { it.isNotBlank() }
                val rawDecision = sr.optString("decision", "")
                val rawAction = sr.optString("action", if (rawDecision == "block") "block_login" else "allow")
                SecurityRiskInfo(
                    action = rawAction,
                    decision = rawDecision.ifBlank { rawAction },
                    riskScore = sr.optInt("risk_score", 0),
                    flags = fList,
                    triggers = tList,
                    message = sr.optString("warning", sr.optString("message", "")),
                    playIntegrityProjectNumber = sr.optLong("play_integrity_project_number", 0L)
                )
            } ?: SecurityRiskInfo(),
            navigation = navList,
            unreadNotifications = data.optInt("unread_notifications", 0),
            user = user,
            pendingNotifications = pendingNotifs,
            fromCache = false,
            loadingConfig = data.optJSONObject("loading_config")?.let { lc ->
                LoadingOverlayConfig(
                    type = lc.optString("type", "default").ifBlank { "default" },
                    mediaUrl = lc.optString("media_url", ""),
                    text = lc.optString("text", "Memuat...").ifBlank { "Memuat..." }
                )
            } ?: LoadingOverlayConfig(),
            onesignal = data.optJSONObject("onesignal")?.let { os ->
                OneSignalConfig(
                    enabled = os.optBoolean("enabled", false),
                    appId = os.optString("app_id", "")
                )
            } ?: OneSignalConfig()
        )
    }

    // ==================== NATIVE FINTECH API HELPERS ====================

    suspend fun fetchTransactions(status: String = "", mode: String = "", query: String = ""): Pair<List<TransactionItem>, String?> {
        val qs = buildList {
            if (status.isNotBlank()) add("status=${Uri.encode(status)}")
            if (mode.isNotBlank()) add("mode=${Uri.encode(mode)}")
            if (query.isNotBlank()) add("q=${Uri.encode(query)}")
        }.joinToString("&")
        val base = ShieldVault.pathTransactions()
        val path = if (qs.isBlank()) base else "$base?$qs"
        val (code, raw) = callApiRaw(path)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return emptyList<TransactionItem>() to root.optString("message", "Gagal memuat riwayat transaksi")
            }
            val arr = root.optJSONArray("data")
                ?: root.optJSONObject("data")?.optJSONArray("transactions")
                ?: JSONArray()
            val list = (0 until arr.length()).map { parseTransactionObj(arr.getJSONObject(it)) }
            list to null
        }.getOrElse { emptyList<TransactionItem>() to "Gagal membaca data transaksi" }
    }

    suspend fun fetchTransactionDetail(refId: String): Pair<TransactionDetailData?, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathTransactions()}/${Uri.encode(refId)}")
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Detail transaksi tidak ditemukan")
            }
            val d = root.getJSONObject("data")
            val trx = parseTransactionObj(d.getJSONObject("transaction"))
            val logs = parseTimelineLogs(d.optJSONArray("logs"))
            val act = d.optJSONObject("actions") ?: JSONObject()
            TransactionDetailData(
                item = trx,
                logs = logs,
                canPay = act.optBoolean("can_pay", false),
                canUploadProof = act.optBoolean("can_upload_proof", false),
                canCancel = act.optBoolean("can_cancel", false),
                canPrintReceipt = act.optBoolean("can_print_receipt", trx.status == "success"),
                canBuyAgain = act.optBoolean("can_buy_again", true)
            ) to null
        }.getOrElse { null to "Gagal memuat detail transaksi" }
    }

    suspend fun cancelTransaction(refId: String): Pair<Boolean, String> {
        val (code, raw) = callApiRaw("${ShieldVault.pathTransactions()}/${Uri.encode(refId)}/cancel", "POST", "{}")
        val msg = runCatching { JSONObject(raw).optString("message") }.getOrDefault("Gagal membatalkan transaksi")
        return (code in 200..299 && runCatching { JSONObject(raw).optBoolean("success", false) }.getOrDefault(false)) to msg
    }

    suspend fun fetchTransactionReceipt(refId: String): Pair<ReceiptPayload?, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathTransactions()}/${Uri.encode(refId)}/receipt")
        return parseReceiptResponse(code, raw, "transaction")
    }

    suspend fun fetchWalletHistory(type: String = "", query: String = ""): Pair<WalletHistoryData?, String?> {
        val qs = buildList {
            if (type.isNotBlank()) add("type=${Uri.encode(type)}")
            if (query.isNotBlank()) add("q=${Uri.encode(query)}")
        }.joinToString("&")
        val base = ShieldVault.pathWalletHistory()
        val path = if (qs.isBlank()) base else "$base?$qs"
        val (code, raw) = callApiRaw(path)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Gagal memuat mutasi saldo")
            }
            val d = root.getJSONObject("data")
            val ledArr = d.optJSONArray("ledgers") ?: JSONArray()
            val ledgers = (0 until ledArr.length()).map { i ->
                val l = ledArr.getJSONObject(i)
                WalletLedgerItem(
                    id = l.optLong("id", 0L),
                    type = l.optString("type", ""),
                    amount = l.optLong("amount", 0L),
                    balanceBefore = l.optLong("balance_before", 0L),
                    balanceAfter = l.optLong("balance_after", 0L),
                    referenceId = l.optString("reference_id", ""),
                    description = l.optString("description", ""),
                    createdAt = l.optString("created_at", "")
                )
            }
            val topArr = d.optJSONArray("topups") ?: JSONArray()
            val topups = (0 until topArr.length()).map { parseTopupObj(topArr.getJSONObject(it)) }
            WalletHistoryData(
                balance = d.optLong("balance", 0L),
                points = d.optInt("points", 0),
                ledgers = ledgers,
                topups = topups
            ) to null
        }.getOrElse { null to "Gagal membaca data mutasi saldo" }
    }

    suspend fun fetchTopups(status: String = "", query: String = ""): Pair<List<TopupItem>, String?> {
        val qs = buildList {
            if (status.isNotBlank()) add("status=${Uri.encode(status)}")
            if (query.isNotBlank()) add("q=${Uri.encode(query)}")
        }.joinToString("&")
        val base = ShieldVault.pathWalletTopups()
        val path = if (qs.isBlank()) base else "$base?$qs"
        val (code, raw) = callApiRaw(path)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return emptyList<TopupItem>() to root.optString("message", "Gagal memuat riwayat top up")
            }
            val arr = root.optJSONArray("data")
                ?: root.optJSONObject("data")?.optJSONArray("topups")
                ?: JSONArray()
            val list = (0 until arr.length()).map { parseTopupObj(arr.getJSONObject(it)) }
            list to null
        }.getOrElse { emptyList<TopupItem>() to "Gagal membaca data top up" }
    }

    suspend fun fetchTopupDetail(topupCode: String): Pair<TopupDetailData?, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathWalletTopups()}/${Uri.encode(topupCode)}", allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Detail top up tidak ditemukan")
            }
            val d = root.getJSONObject("data")
            val tp = parseTopupObj(d.getJSONObject("topup"))
            val logs = parseTimelineLogs(d.optJSONArray("logs"))
            val act = d.optJSONObject("actions") ?: JSONObject()
            TopupDetailData(
                item = tp,
                logs = logs,
                canUploadProof = act.optBoolean("can_upload_proof", false),
                canPrintReceipt = act.optBoolean("can_print_receipt", tp.status == "approved"),
                canCancel = act.optBoolean("can_cancel", tp.status.equals("pending", ignoreCase = true))
            ) to null
        }.getOrElse { null to "Gagal memuat detail top up" }
    }

    suspend fun cancelManualTopup(topupCode: String): Pair<Boolean, String> = cancelLock.withLock {
        val (code, raw) = callApiRaw("${ShieldVault.pathWalletTopup()}/${Uri.encode(topupCode)}/cancel", "POST", "{}", allowOfflineCache = false)
        val parsed = runCatching { JSONObject(raw) }.getOrNull()
        val ok = code in 200..299 && parsed?.optBoolean("success", false) == true
        ok to (parsed?.optString("message").orEmpty().ifBlank { "Gagal membatalkan top up" })
    }

    suspend fun fetchTopupReceipt(topupCode: String): Pair<ReceiptPayload?, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathWalletTopups()}/${Uri.encode(topupCode)}/receipt")
        return parseReceiptResponse(code, raw, "topup")
    }

    // ==================== AUTO PAYMENT GATEWAY & TOP UP GUARD ====================

    suspend fun fetchPaymentMethodsForTopup(): Pair<List<PaymentMethodOption>, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathPaymentMethods()}?mode=topup", allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return emptyList<PaymentMethodOption>() to root.optString("message", "Gagal memuat metode pembayaran")
            }
            val arr = root.optJSONArray("data") ?: JSONArray()
            val list = (0 until arr.length()).map { i ->
                val o = arr.getJSONObject(i)
                val allowRaw = o.opt("allow_topup")
                val allowTopup = when (allowRaw) {
                    is Boolean -> allowRaw
                    is Number -> allowRaw.toInt() != 0
                    is String -> allowRaw.trim().let { it == "1" || it.equals("true", true) }
                    else -> true
                }
                val blockReason = o.optString("topup_block_reason", "").let { if (it == "null") "" else it }
                PaymentMethodOption(
                    code = o.optString("code", ""),
                    name = o.optString("name", o.optString("code", "")),
                    methodType = o.optString("method_type", "bank"),
                    topupMode = o.optString("topup_mode", "inherit"),
                    accountNumber = o.optString("account_number", ""),
                    accountName = o.optString("account_name", ""),
                    qrisImageUrl = o.optString("qris_image_url", ""),
                    adminFee = o.optLong("admin_fee", 0L),
                    minAmount = o.optLong("min_amount", 10000L),
                    maxAmount = o.optLong("max_amount", 50000000L),
                    requiresProof = o.optInt("requires_proof", 1) == 1 || o.optBoolean("requires_proof", true),
                    instructions = o.optString("instructions", ""),
                    allowTopup = allowTopup,
                    topupBlockReason = blockReason
                )
            }
            list to null
        }.getOrElse { emptyList<PaymentMethodOption>() to "Gagal membaca metode pembayaran" }
    }

    suspend fun fetchPaymentsOverview(): Pair<PaymentsOverviewData?, String?> {
        val (code, raw) = callApiRaw(ShieldVault.pathPayments(), allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Gagal memuat status pembayaran")
            }
            val d = root.getJSONObject("data")
            val invArr = d.optJSONArray("invoices") ?: JSONArray()
            val invoices = (0 until invArr.length()).map { parseMotazrInvoice(invArr.getJSONObject(it)) }
            val activeInv = d.optJSONObject("active_pending_invoice")?.let { parseMotazrInvoice(it) }
            val activeTop = d.optJSONObject("active_pending_topup")?.let { parseTopupObj(it) }
            PaymentsOverviewData(
                invoices = invoices,
                activePendingInvoice = activeInv,
                activePendingTopup = activeTop
            ) to null
        }.getOrElse { null to "Gagal membaca data pembayaran" }
    }

    suspend fun createMotazrPayment(amount: Long, linkedTransactionRef: String = ""): MotazrCreateOutcome {
        val idem = "MTZ-${getDeviceUuid().take(8)}-${System.currentTimeMillis()}"
        val body = JSONObject().apply {
            put("amount", amount)
            if (linkedTransactionRef.isNotBlank()) put("linked_transaction_ref", linkedTransactionRef)
        }.toString()
        val (code, raw) = callApiRaw(ShieldVault.pathPaymentsMotazr(), "POST", body, idem, allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            val msg = root.optString("message", "Gagal membuat pembayaran otomatis")
            val errCode = root.optString("error_code", "")
            val d = root.optJSONObject("data")
            if (code == 409 && errCode == "PENDING_PAYMENT_EXISTS") {
                return MotazrCreateOutcome.PendingExists(
                    message = msg,
                    activeInvoice = d?.optJSONObject("active_invoice")?.let { parseMotazrInvoice(it) },
                    activeTopup = d?.optJSONObject("active_topup")?.let { parseTopupObj(it) }
                )
            }
            if (code !in 200..299 || !root.optBoolean("success", false) || d == null) {
                return MotazrCreateOutcome.Error(msg)
            }
            val inv = d.optJSONObject("invoice")?.let { parseMotazrInvoice(it) }
                ?: parseMotazrInvoice(d)
            MotazrCreateOutcome.Created(inv, msg)
        }.getOrElse { MotazrCreateOutcome.Error("Gagal memproses respons pembayaran otomatis") }
    }

    suspend fun createManualTopup(
        amount: Long,
        paymentMethodCode: String,
        linkedTransactionRef: String = ""
    ): TopupCreateOutcome {
        val idem = "TOP-${getDeviceUuid().take(8)}-${System.currentTimeMillis()}"
        val body = JSONObject().apply {
            put("amount", amount)
            put("payment_method_code", paymentMethodCode)
            if (linkedTransactionRef.isNotBlank()) put("linked_transaction_ref", linkedTransactionRef)
        }.toString()
        val (code, raw) = callApiRaw(ShieldVault.pathWalletTopup(), "POST", body, idem, allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            val msg = root.optString("message", "Gagal membuat top up")
            val errCode = root.optString("error_code", "")
            val d = root.optJSONObject("data")
            if (code == 409 && errCode == "PENDING_PAYMENT_EXISTS") {
                return TopupCreateOutcome.PendingExists(
                    message = msg,
                    activeInvoice = d?.optJSONObject("active_invoice")?.let { parseMotazrInvoice(it) },
                    activeTopup = d?.optJSONObject("active_topup")?.let { parseTopupObj(it) }
                )
            }
            if (code !in 200..299 || !root.optBoolean("success", false) || d == null) {
                return TopupCreateOutcome.Error(msg)
            }
            TopupCreateOutcome.Created(d.optString("topup_code", ""), msg)
        }.getOrElse { TopupCreateOutcome.Error("Gagal memproses respons top up") }
    }

    suspend fun fetchMotazrStatus(uuidOrRef: String): Pair<MotazrDetailData?, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathPayments()}/${Uri.encode(uuidOrRef)}/status", allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Tagihan pembayaran tidak ditemukan")
            }
            val d = root.getJSONObject("data")
            val inv = parseMotazrInvoice(d.getJSONObject("invoice"))
            val logs = parseTimelineLogs(d.optJSONArray("logs"))
            val syncErr = d.optString("gateway_sync_error", "").ifBlank { null }
            MotazrDetailData(inv, logs, syncErr) to null
        }.getOrElse { null to "Gagal memeriksa status pembayaran" }
    }

    suspend fun cancelMotazrPayment(uuidOrRef: String): Pair<MotazrInvoice?, String> = cancelLock.withLock {
        val (code, raw) = callApiRaw("${ShieldVault.pathPayments()}/${Uri.encode(uuidOrRef)}/cancel", "POST", "{}", allowOfflineCache = false)
        return@withLock runCatching {
            val root = JSONObject(raw)
            val msg = root.optString("message", "Gagal membatalkan pembayaran")
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return@runCatching null to msg
            }
            val inv = root.optJSONObject("data")?.optJSONObject("invoice")?.let { parseMotazrInvoice(it) }
            inv to msg
        }.getOrElse { null to "Gagal membatalkan pembayaran" }
    }

    // ==================== AUTO PAYMENT GATEWAY & QRIS DISBURSEMENT ====================

    suspend fun fetchPaymentGateways(): Pair<PaymentGatewaysBundle?, String?> {
        val (code, raw) = callApiRaw(ShieldVault.pathPaymentGateways(), allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Gagal memuat konfigurasi gateway pembayaran")
            }
            val d = root.getJSONObject("data")
            parsePaymentGatewaysBundle(d) to null
        }.getOrElse { null to "Gagal membaca konfigurasi gateway pembayaran" }
    }

    suspend fun createMotazrPayBill(
        amount: Long,
        method: String = "",
        channel: String = "",
        description: String = "",
        linkedTransactionRef: String = ""
    ): MotazrCreateOutcome {
        val idem = "MPY-${getDeviceUuid().take(8)}-${System.currentTimeMillis()}"
        val body = JSONObject().apply {
            put("amount", amount)
            if (method.isNotBlank() && !method.equals("all", ignoreCase = true)) put("method", method)
            if (channel.isNotBlank()) put("channel", channel)
            if (description.isNotBlank()) put("description", description)
            if (linkedTransactionRef.isNotBlank()) put("linked_transaction_ref", linkedTransactionRef)
        }.toString()
        val (code, raw) = callApiRaw(ShieldVault.pathPaymentsMotazrPay(), "POST", body, idem, allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            val msg = root.optString("message", "Gagal membuat tagihan pembayaran")
            val errCode = root.optString("error_code", "")
            val d = root.optJSONObject("data")
            if (code == 409 && errCode == "PENDING_PAYMENT_EXISTS") {
                return MotazrCreateOutcome.PendingExists(
                    message = msg,
                    activeInvoice = d?.optJSONObject("active_invoice")?.let { parseMotazrInvoice(it) },
                    activeTopup = d?.optJSONObject("active_topup")?.let { parseTopupObj(it) }
                )
            }
            if (code !in 200..299 || !root.optBoolean("success", false) || d == null) {
                return MotazrCreateOutcome.Error(msg)
            }
            val inv = d.optJSONObject("invoice")?.let { parseMotazrInvoice(it) } ?: parseMotazrInvoice(d)
            MotazrCreateOutcome.Created(inv, msg)
        }.getOrElse { MotazrCreateOutcome.Error("Gagal memproses respons tagihan pembayaran") }
    }

    suspend fun qrisInquiry(qrString: String, amount: Long? = null): Pair<QrisInquiryResult?, String?> {
        val body = JSONObject().apply {
            put("qr_string", qrString.trim('\r', '\n'))
            if (amount != null && amount > 0L) put("amount", amount)
        }.toString()
        val (code, raw) = callApiRaw(ShieldVault.pathQrisInquiry(), "POST", body, allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Gagal memeriksa merchant QRIS")
            }
            val d = root.getJSONObject("data")
            parseQrisInquiryResult(d) to null
        }.getOrElse { null to "Gagal membaca data merchant QRIS" }
    }

    suspend fun qrisPay(
        qrString: String,
        amount: Long,
        trxPin: String = "",
        idempotencyKey: String? = null
    ): QrisPayOutcome {
        val idem = idempotencyKey?.takeIf { it.isNotBlank() }
            ?: "QRS-${getDeviceUuid().take(8)}-${System.currentTimeMillis()}"
        val body = JSONObject().apply {
            put("qr_string", qrString.trim('\r', '\n'))
            put("amount", amount)
            if (trxPin.isNotBlank()) put("trx_pin", trxPin)
        }.toString()
        val (code, raw) = callApiRaw(ShieldVault.pathQrisPay(), "POST", body, idem, allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            val msg = root.optString("message", "Gagal memproses pembayaran QRIS")
            val errCode = root.optString("error_code", "")
            val d = root.optJSONObject("data")
            val trObj = d?.optJSONObject("transfer")
            val transfer = trObj?.let { parseQrisTransferItem(it) }
            if (code == 409 && errCode == "QRIS_TRANSFER_IN_PROGRESS" && transfer != null) {
                return QrisPayOutcome.Processing(transfer, msg)
            }
            if (code !in 200..299 || !root.optBoolean("success", false) || transfer == null) {
                return QrisPayOutcome.Error(msg, errCode)
            }
            when (transfer.status.lowercase()) {
                "success" -> QrisPayOutcome.Success(transfer, msg)
                "failed" -> QrisPayOutcome.Failed(transfer, msg)
                else -> QrisPayOutcome.Processing(transfer, msg)
            }
        }.getOrElse { QrisPayOutcome.Error("Gagal memproses pembayaran QRIS") }
    }

    suspend fun fetchQrisTransfers(status: String = "all"): Pair<List<QrisTransferItem>, String?> {
        val qs = if (status.isNotBlank() && status != "all") "?status=${Uri.encode(status)}" else ""
        val (code, raw) = callApiRaw("${ShieldVault.pathQrisTransfers()}$qs", allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return emptyList<QrisTransferItem>() to root.optString("message", "Gagal memuat riwayat QRIS Saldo")
            }
            val arr = root.getJSONObject("data").optJSONArray("transfers") ?: JSONArray()
            val list = (0 until arr.length()).map { parseQrisTransferItem(arr.getJSONObject(it)) }
            list to null
        }.getOrElse { emptyList<QrisTransferItem>() to "Gagal membaca riwayat QRIS Saldo" }
    }

    suspend fun fetchQrisTransferDetail(ref: String): Pair<QrisTransferItem?, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathQrisTransfers()}/${Uri.encode(ref)}", allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Detail transaksi QRIS tidak ditemukan")
            }
            val trObj = root.getJSONObject("data").getJSONObject("transfer")
            parseQrisTransferItem(trObj) to null
        }.getOrElse { null to "Gagal memeriksa status pembayaran QRIS" }
    }

    suspend fun fetchQrisTransferReceipt(ref: String): Pair<ReceiptPayload?, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathQrisTransfers()}/${Uri.encode(ref)}/receipt", allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Struk QRIS tidak ditemukan")
            }
            val d = root.getJSONObject("data")
            val rowsArr = d.optJSONArray("rows") ?: JSONArray()
            val rows = (0 until rowsArr.length()).map { idx ->
                val r = rowsArr.getJSONObject(idx)
                r.optString("label", "") to r.optString("value", "-")
            }
            val baseAmt = d.optLong("base_amount", 0L)
            val basePayload = ReceiptPayload(
                receiptId = d.optString("receipt_id", ref),
                type = "qris_disbursement",
                title = d.optString("title", "Struk Pembayaran QRIS"),
                storeName = d.optString("store_name", "Skyzz Pedia"),
                header = d.optString("header", "SKYZZ PEDIA — STRUK RESMI"),
                footer = d.optString("footer", "Terima kasih telah bertransaksi."),
                supportText = d.optString("support_text", ""),
                paperSize = d.optString("paper_size", "58mm"),
                showQr = d.optBoolean("show_qr", true),
                qrPayload = d.optString("qr_payload", ""),
                status = d.optString("status", "SUCCESS"),
                amountFormatted = d.optString("amount_formatted", SkyzzFormatters.formatIdr(baseAmt)),
                createdAt = d.optString("created_at", ""),
                rows = rows,
                baseAmount = baseAmt
            )
            applyResellerOverrides(basePayload) to null
        }.getOrElse { null to "Gagal memuat struk QRIS" }
    }

    // ==================== SKYZZ DAGET, DEEPLINK, APPEAL & ACCOUNT DELETION ====================

    suspend fun fetchDagetDetail(codeStr: String): Pair<DagetInfo?, String?> {
        val clean = SkyzzFormatters.extractDagetCodeFromInput(codeStr)
        val (code, raw) = callApiRaw("${ShieldVault.pathDaget()}/${Uri.encode(clean)}")
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Skyzz Daget tidak ditemukan")
            }
            val d = root.getJSONObject("data")
            val dg = d.optJSONObject("daget") ?: d
            parseDagetInfo(dg, clean, webBaseUrl) to null
        }.getOrElse { null to "Gagal memuat detail Skyzz Daget" }
    }

    suspend fun claimDaget(codeStr: String, pin: String = ""): Pair<DagetClaimResult?, String?> {
        val clean = SkyzzFormatters.extractDagetCodeFromInput(codeStr)
        val idem = "DGCLM-${getDeviceUuid().take(8)}-${System.currentTimeMillis()}"
        val body = JSONObject().apply { if (pin.isNotBlank()) put("pin", pin) }.toString()
        val (code, raw) = callApiRaw("${ShieldVault.pathDaget()}/${Uri.encode(clean)}/claim", "POST", body, idem)
        return runCatching {
            val root = JSONObject(raw)
            val msg = root.optString("message", "Klaim Daget diproses")
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to msg
            }
            val d = root.optJSONObject("data") ?: JSONObject()
            DagetClaimResult(
                amount = d.optLong("claimed_amount", d.optLong("amount", 0L)),
                newBalance = d.optLong("new_balance", 0L),
                message = msg
            ) to null
        }.getOrElse { null to "Gagal mengklaim Skyzz Daget" }
    }

    suspend fun fetchPublicDagets(): Pair<List<DagetInfo>, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathDaget()}/public", allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return emptyList<DagetInfo>() to root.optString("message", "Gagal memuat Daget publik")
            }
            val d = root.optJSONObject("data")
            val arr = d?.optJSONArray("dagets") ?: root.optJSONArray("data") ?: JSONArray()
            val list = (0 until arr.length()).map { i ->
                val item = arr.getJSONObject(i)
                parseDagetInfo(item, item.optString("code", ""), webBaseUrl)
            }
            list to null
        }.getOrElse { emptyList<DagetInfo>() to "Gagal membaca feed Skyzz Daget publik" }
    }

    suspend fun createDaget(
        title: String,
        totalAmount: Long,
        maxClaims: Int,
        splitType: String,
        note: String,
        pin: String,
        trxPin: String,
        customStyle: String = "ocean",
        visibility: String = "private"
    ): Pair<DagetInfo?, String?> {
        val idem = "DGNEW-${getDeviceUuid().take(8)}-${System.currentTimeMillis()}"
        val cleanVis = if (visibility.equals("public", ignoreCase = true)) "public" else "private"
        val body = JSONObject().apply {
            put("title", title)
            put("total_amount", totalAmount)
            put("max_recipients", maxClaims)
            put("max_claims", maxClaims)
            put("split_mode", splitType)
            put("split_type", splitType)
            put("description", note)
            put("note", note)
            put("custom_style", customStyle.ifBlank { "ocean" })
            put("visibility", cleanVis)
            if (pin.isNotBlank()) put("pin", pin)
            if (trxPin.isNotBlank()) put("trx_pin", trxPin)
        }.toString()
        val (code, raw) = callApiRaw("${ShieldVault.pathDaget()}/create", "POST", body, idem)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Gagal membuat Skyzz Daget")
            }
            val d = root.getJSONObject("data")
            val dgCode = d.optString("code", "")
            DagetInfo(
                code = dgCode,
                title = title,
                note = note,
                creatorName = "Anda",
                totalAmount = totalAmount,
                remainingAmount = totalAmount,
                maxClaims = maxClaims,
                claimedCount = 0,
                splitType = splitType,
                requiresPin = pin.isNotBlank(),
                status = "active",
                expiresAt = "",
                alreadyClaimed = false,
                myClaimAmount = 0L,
                shareUrl = d.optString("share_url", "$webBaseUrl/daget/$dgCode"),
                customStyle = customStyle.ifBlank { "ocean" },
                visibility = cleanVis,
                remainingSlots = maxClaims
            ) to null
        }.getOrElse { null to "Gagal membuat Skyzz Daget" }
    }

    suspend fun fetchDagetHistory(): Pair<List<DagetHistoryItem>, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathDaget()}/history/mine")
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return emptyList<DagetHistoryItem>() to root.optString("message", "Gagal memuat riwayat Daget")
            }
            val d = root.getJSONObject("data")
            val out = mutableListOf<DagetHistoryItem>()
            val claims = d.optJSONArray("claims") ?: d.optJSONArray("claimed") ?: JSONArray()
            for (i in 0 until claims.length()) {
                val c = claims.getJSONObject(i)
                out.add(
                    DagetHistoryItem(
                        code = c.optString("code", ""),
                        title = c.optString("title", "Klaim Daget"),
                        amount = c.optLong("amount", 0L),
                        status = "claimed",
                        date = c.optString("claimed_at", ""),
                        isCreator = false
                    )
                )
            }
            val created = d.optJSONArray("created") ?: JSONArray()
            for (i in 0 until created.length()) {
                val c = created.getJSONObject(i)
                val cd = c.optString("code", "")
                val st = c.optString("status", "").ifBlank {
                    if (c.optInt("is_active", 1) == 1) "active" else "inactive"
                }
                out.add(
                    DagetHistoryItem(
                        code = cd,
                        title = c.optString("title", "Daget Dibuat"),
                        amount = c.optLong("total_amount", 0L),
                        status = st,
                        date = c.optString("created_at", ""),
                        isCreator = true,
                        shareUrl = "$webBaseUrl/daget/$cd"
                    )
                )
            }
            out to null
        }.getOrElse { emptyList<DagetHistoryItem>() to "Gagal membaca riwayat Daget" }
    }

    suspend fun resolveDeeplink(alias: String): Pair<DeeplinkResolution?, String?> {
        val (code, raw) = callApiRaw("${ShieldVault.pathDeeplinksResolve()}/${Uri.encode(alias)}")
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Tautan tidak ditemukan atau sudah kedaluwarsa")
            }
            val d = root.getJSONObject("data")
            DeeplinkResolution(
                targetType = d.optString("target_type", "page"),
                targetValue = d.optString("target_value", "beranda"),
                title = d.optString("title", "")
            ) to null
        }.getOrElse { null to "Gagal membuka tautan" }
    }

    suspend fun submitAppeal(email: String, message: String): Pair<Boolean, String> {
        val body = JSONObject(mapOf("email" to email, "message" to message)).toString()
        val (code, raw) = callApiRaw(ShieldVault.pathAuthAppeal(), "POST", body)
        val parsed = runCatching { JSONObject(raw) }.getOrNull()
        val ok = code in 200..299 && parsed?.optBoolean("success", false) == true
        return ok to (parsed?.optString("message") ?: "Gagal mengirim banding")
    }

    suspend fun submitDeviceAppeal(email: String, reason: String): Pair<Boolean, String> {
        val authBase = ShieldVault.pathAuthLogin().substringBeforeLast("/")
        val body = JSONObject().apply {
            put("device_uuid", getDeviceUuid())
            if (email.isNotBlank()) put("email", email.trim())
            put("reason", reason.trim())
        }.toString()
        val (code, raw) = callApiRaw("$authBase/device-appeal", "POST", body, allowOfflineCache = false)
        val parsed = runCatching { JSONObject(raw) }.getOrNull()
        val ok = code in 200..299 && parsed?.optBoolean("success", false) == true
        return ok to (parsed?.optString("message")?.ifBlank { null } ?: "Gagal mengirim banding perangkat")
    }

    suspend fun sendEmailOtp(email: String, purpose: String = "login"): Pair<Boolean, String> {
        val authBase = ShieldVault.pathAuthLogin().substringBeforeLast("/")
        val body = JSONObject(mapOf("email" to email.trim(), "purpose" to purpose)).toString()
        val (code, raw) = callApiRaw("$authBase/otp/send", "POST", body, allowOfflineCache = false)
        val parsed = runCatching { JSONObject(raw) }.getOrNull()
        val ok = code in 200..299 && parsed?.optBoolean("success", false) == true
        return ok to (parsed?.optString("message")?.ifBlank { null } ?: "Gagal mengirim kode OTP email")
    }

    suspend fun verifyEmailOtp(email: String, otpCode: String, purpose: String = "login"): Pair<Boolean, String> {
        val authBase = ShieldVault.pathAuthLogin().substringBeforeLast("/")
        val body = JSONObject(
            mapOf("email" to email.trim(), "purpose" to purpose, "otp_code" to otpCode.trim())
        ).toString()
        val (code, raw) = callApiRaw("$authBase/otp/verify", "POST", body, allowOfflineCache = false)
        val parsed = runCatching { JSONObject(raw) }.getOrNull()
        val ok = code in 200..299 && parsed?.optBoolean("success", false) == true
        return ok to (parsed?.optString("message")?.ifBlank { null } ?: "Kode OTP tidak valid")
    }

    suspend fun fetchMembershipPlans(): Pair<MembershipPlansBundle?, String?> {
        val (code, raw) = callApiRaw(ShieldVault.pathMembershipPlans(), allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Gagal memuat paket membership")
            }
            val d = root.getJSONObject("data")
            val arr = d.optJSONArray("plans") ?: JSONArray()
            val plans = (0 until arr.length()).map { i ->
                val p = arr.getJSONObject(i)
                val benArr = p.optJSONArray("benefits") ?: JSONArray()
                val benefits = (0 until benArr.length()).map { benArr.optString(it) }.filter { it.isNotBlank() }
                MembershipPlan(
                    id = p.optInt("id", 0),
                    name = p.optString("name", "Tier"),
                    badgeColor = p.optString("badge_color", "#1B8EF2").ifBlank { "#1B8EF2" },
                    minPoints = p.optInt("min_points", 0),
                    discountPercent = p.optDouble("discount_percent", 0.0),
                    cashbackPercent = p.optDouble("cashback_percent", 0.0),
                    pointsMultiplier = p.optDouble("points_multiplier", 1.0),
                    upgradePrice = p.optLong("upgrade_price", 0L),
                    billingCycle = p.optString("billing_cycle", "lifetime"),
                    durationDays = p.optInt("duration_days", 0),
                    benefits = benefits,
                    hasVoucher = p.optBoolean("has_voucher", false)
                )
            }
            val curId = if (d.isNull("current_membership_id")) null else d.optInt("current_membership_id")
            val curName = if (d.isNull("current_membership_name")) null else d.optString("current_membership_name")
            val expAt = if (d.isNull("membership_expires_at")) null else d.optString("membership_expires_at")
            MembershipPlansBundle(plans, curId, curName, expAt) to null
        }.getOrElse { null to "Gagal membaca data paket membership" }
    }

    suspend fun subscribeMembership(membershipId: Int, voucherCode: String = ""): MotazrCreateOutcome {
        val idem = "SUB-${getDeviceUuid().take(8)}-${System.currentTimeMillis()}"
        val body = JSONObject().apply {
            put("membership_id", membershipId)
            if (voucherCode.isNotBlank()) put("voucher_code", voucherCode.trim())
        }.toString()
        val (code, raw) = callApiRaw(ShieldVault.pathMembershipSubscribe(), "POST", body, idem, allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            val msg = root.optString("message", "Gagal membuat tagihan membership")
            val errCode = root.optString("error_code", "")
            val d = root.optJSONObject("data")
            if (code == 409 && errCode == "PENDING_PAYMENT_EXISTS") {
                return MotazrCreateOutcome.PendingExists(
                    message = msg,
                    activeInvoice = d?.optJSONObject("active_invoice")?.let { parseMotazrInvoice(it) },
                    activeTopup = d?.optJSONObject("active_topup")?.let { parseTopupObj(it) }
                )
            }
            if (code !in 200..299 || !root.optBoolean("success", false) || d == null) {
                return MotazrCreateOutcome.Error(msg)
            }
            val inv = MotazrInvoice(
                uuid = d.optString("invoice_uuid", d.optString("client_ref", "")),
                clientRef = d.optString("client_ref", ""),
                topupId = 0L,
                topupCode = "",
                amount = d.optLong("amount", 0L),
                uniqueCode = d.optInt("unique_code", 0),
                total = d.optLong("total_amount", d.optLong("amount", 0L)),
                duplicateFlag = false,
                paymentUrl = d.optString("payment_url", ""),
                status = "pending",
                expiresAt = d.optString("expires_at", ""),
                paidAt = "",
                cancelledAt = "",
                createdAt = "",
                gateway = d.optString("gateway", "motazr_pay"),
                gatewayFee = d.optLong("fee", 0L),
                description = "Upgrade Membership ${d.optString("membership_name", "")}".trim()
            )
            MotazrCreateOutcome.Created(inv, msg)
        }.getOrElse { MotazrCreateOutcome.Error("Gagal memproses langganan membership") }
    }

    suspend fun fetchMembershipSubscriptions(): Pair<List<MembershipSubscriptionItem>, String?> {
        val (code, raw) = callApiRaw(ShieldVault.pathMembershipSubscriptions(), allowOfflineCache = false)
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return emptyList<MembershipSubscriptionItem>() to root.optString("message", "Gagal memuat riwayat membership")
            }
            val arr = root.getJSONObject("data").optJSONArray("subscriptions") ?: JSONArray()
            val list = (0 until arr.length()).map { i ->
                val s = arr.getJSONObject(i)
                MembershipSubscriptionItem(
                    id = s.optLong("id", 0L),
                    membershipId = s.optInt("membership_id", 0),
                    membershipName = s.optString("membership_name", "Membership"),
                    badgeColor = s.optString("badge_color", "#1B8EF2").ifBlank { "#1B8EF2" },
                    invoiceUuid = s.optString("invoice_uuid", ""),
                    clientRef = s.optString("client_ref", ""),
                    amount = s.optLong("amount", 0L),
                    billingCycle = s.optString("billing_cycle", "monthly"),
                    status = s.optString("status", "pending"),
                    startsAt = s.optString("starts_at", "").let { if (it == "null") "" else it },
                    expiresAt = s.optString("expires_at", "").let { if (it == "null") "" else it },
                    paymentUrl = s.optString("payment_url", "").let { if (it == "null") "" else it },
                    invoiceStatus = s.optString("invoice_status", "pending").let { if (it == "null") "pending" else it },
                    createdAt = s.optString("created_at", "")
                )
            }
            list to null
        }.getOrElse { emptyList<MembershipSubscriptionItem>() to "Gagal membaca riwayat langganan membership" }
    }

    suspend fun deleteAccountAutomatic(password: String, pin: String, reason: String): Pair<Boolean, String> {
        val body = JSONObject().apply {
            if (password.isNotBlank()) put("password", password)
            if (pin.isNotBlank()) put("pin", pin)
            put("confirm_delete", true)
            put("reason", reason)
        }.toString()
        val (code, raw) = callApiRaw(ShieldVault.pathAuthAccountDeletion(), "POST", body)
        val parsed = runCatching { JSONObject(raw) }.getOrNull()
        val ok = code in 200..299 && parsed?.optBoolean("success", false) == true
        if (ok) {
            clearSession()
            saveLocalAppPin("")
        }
        return ok to (parsed?.optString("message") ?: "Gagal menghapus akun")
    }

    private fun parseTimelineLogs(logsArr: JSONArray?): List<StatusTimelineItem> {
        if (logsArr == null) return emptyList()
        return (0 until logsArr.length()).map {
            val l = logsArr.getJSONObject(it)
            StatusTimelineItem(
                statusFrom = l.optString("status_from", ""),
                statusTo = l.optString("status_to", ""),
                note = l.optString("note", ""),
                actor = l.optString("actor", ""),
                createdAt = l.optString("created_at", "")
            )
        }
    }

    private fun parseTransactionObj(o: JSONObject) = TransactionItem(
        id = o.optLong("id", 0L),
        refId = o.optString("ref_id", ""),
        productName = o.optString("product_name", "Produk PPOB"),
        productCode = o.optString("product_code", ""),
        destination = o.optString("destination", ""),
        totalAmount = o.optLong("total_amount", 0L),
        sellingPrice = o.optLong("selling_price", 0L),
        discountAmount = o.optLong("discount_amount", 0L),
        adminFee = o.optLong("admin_fee", 0L),
        paymentMethodCode = o.optString("payment_method_code", "saldo"),
        processingMode = o.optString("processing_mode", "manual"),
        status = o.optString("status", "pending"),
        paymentStatus = o.optString("payment_status", "unpaid"),
        serialNumber = o.optString("serial_number", ""),
        customerMessage = o.optString("customer_message", ""),
        createdAt = o.optString("created_at", "")
    )

    private fun parseTopupObj(o: JSONObject) = TopupItem(
        id = o.optLong("id", 0L),
        topupCode = o.optString("topup_code", ""),
        paymentMethodCode = o.optString("payment_method_code", ""),
        processingMode = o.optString("processing_mode", "manual"),
        amount = o.optLong("amount", 0L),
        adminFee = o.optLong("admin_fee", 0L),
        uniqueCode = o.optInt("unique_code", 0),
        totalPay = o.optLong("total_pay", 0L),
        status = o.optString("status", "pending"),
        proofImageUrl = o.optString("proof_image_url", ""),
        adminNote = o.optString("admin_note", ""),
        createdAt = o.optString("created_at", ""),
        approvedAt = o.optString("approved_at", "")
    )

    private fun parseReceiptResponse(code: Int, raw: String, type: String): Pair<ReceiptPayload?, String?> {
        return runCatching {
            val root = JSONObject(raw)
            if (code !in 200..299 || !root.optBoolean("success", false)) {
                return null to root.optString("message", "Struk hanya tersedia untuk transaksi berhasil")
            }
            val d = root.getJSONObject("data")
            val r = d.optJSONObject("receipt") ?: d
            val cfg = r.optJSONObject("settings") ?: JSONObject()
            val rows = mutableListOf<Pair<String, String>>()
            val fields = r.optJSONArray("fields")
            if (fields != null) {
                for (i in 0 until fields.length()) {
                    val f = fields.getJSONObject(i)
                    rows.add(f.optString("label", "") to f.optString("value", "-"))
                }
            } else {
                r.optString("ref_id", "").ifBlank { r.optString("topup_code", "") }.takeIf { it.isNotBlank() }?.let { rows.add("Referensi" to it) }
                r.optString("product_name", "").takeIf { it.isNotBlank() }?.let { rows.add("Produk" to it) }
                r.optString("destination", "").takeIf { it.isNotBlank() }?.let { rows.add("Tujuan" to it) }
                r.optString("payment_method", "").takeIf { it.isNotBlank() }?.let { rows.add("Pembayaran" to it) }
                r.optString("serial_number", "").takeIf { it.isNotBlank() }?.let { rows.add("SN / Token" to it) }
                r.optString("created_at", "").takeIf { it.isNotBlank() }?.let { rows.add("Waktu" to it) }
            }
            val refId = r.optString("receipt_id", r.optString("ref_id", r.optString("topup_code", "TRX")))
            val amountVal = r.optLong("total", r.optLong("total_amount", r.optLong("amount", 0L)))
            val basePayload = ReceiptPayload(
                receiptId = refId,
                type = type,
                title = if (type == "topup") "Struk Top Up Saldo" else "Struk Transaksi PPOB",
                storeName = r.optString("store_name", r.optString("app_name", "Skyzz Pedia")),
                header = cfg.optString("header", r.optString("header", "SKYZZ PEDIA — STRUK RESMI")),
                footer = cfg.optString("footer", r.optString("footer", "Terima kasih telah bertransaksi di Skyzz Pedia.")),
                supportText = cfg.optString("support_text", r.optString("support_text", "Bantuan: $webBaseUrl")),
                paperSize = cfg.optString("paper_size", r.optString("paper_size", "58mm")),
                showQr = cfg.optBoolean("show_qr", r.optBoolean("show_qr", true)),
                qrPayload = r.optString("qr_payload", r.optString("verify_qr_data", "$webBaseUrl/open/receipt/$refId")),
                status = r.optString("status", "BERHASIL"),
                amountFormatted = SkyzzFormatters.formatIdr(amountVal),
                createdAt = r.optString("created_at", ""),
                rows = rows,
                baseAmount = amountVal
            )
            applyResellerOverrides(basePayload) to null
        }.getOrElse { null to "Gagal memuat data struk" }
    }

    companion object {
        private val sslLock = Any()

        @Volatile
        private var cachedSystemSslSocketFactory: Pair<SSLSocketFactory, X509TrustManager>? = null

        private fun getOrBuildSystemSslSocketFactory(): Pair<SSLSocketFactory, X509TrustManager>? {
            cachedSystemSslSocketFactory?.let { return it }
            return synchronized(sslLock) {
                cachedSystemSslSocketFactory?.let { return@synchronized it }
                val built = runCatching {
                    val androidStore = KeyStore.getInstance("AndroidCAStore").apply { load(null, null) }
                    val systemOnlyStore = KeyStore.getInstance(KeyStore.getDefaultType()).apply { load(null, null) }
                    val aliases = androidStore.aliases()
                    var count = 0
                    while (aliases.hasMoreElements()) {
                        val alias = aliases.nextElement()
                        if (alias.startsWith("system:", ignoreCase = true)) {
                            androidStore.getCertificate(alias)?.let { cert ->
                                systemOnlyStore.setCertificateEntry(alias, cert)
                                count++
                            }
                        }
                    }
                    if (count <= 0) return@runCatching null
                    val tmf = TrustManagerFactory.getInstance(TrustManagerFactory.getDefaultAlgorithm())
                    tmf.init(systemOnlyStore)
                    val tm = tmf.trustManagers.filterIsInstance<X509TrustManager>().firstOrNull() ?: return@runCatching null
                    val sslCtx = SSLContext.getInstance("TLS")
                    sslCtx.init(null, arrayOf(tm), SecureRandom())
                    sslCtx.socketFactory to tm
                }.getOrNull()
                if (built != null) {
                    cachedSystemSslSocketFactory = built
                }
                built
            }
        }

        internal fun deriveDeviceUuidFromAndroidId(
            androidId: String?,
            packageSalt: String = "com.skyzzpediapay.app.id"
        ): String? {
            val clean = androidId?.trim().orEmpty()
            if (clean.isBlank() || clean.equals("9774d56d682e549c", ignoreCase = true)) {
                return null
            }
            val digest = MessageDigest.getInstance("SHA-256")
                .digest("skyzz_dev_v2:$packageSalt:$clean".toByteArray(Charsets.UTF_8))
            val hex = digest.joinToString("") { "%02x".format(it) }
            return "AND-" + hex.take(16).uppercase()
        }

        internal fun parseMotazrInvoice(o: JSONObject): MotazrInvoice {
            val dup = o.optInt("duplicate_flag", 0) == 1 ||
                o.optBoolean("duplicate_flag", false) ||
                o.optBoolean("duplicate", false)
            return MotazrInvoice(
                uuid = o.optString("uuid", ""),
                clientRef = o.optString("client_ref", ""),
                topupId = o.optLong("topup_id", 0L),
                topupCode = o.optString("topup_code", ""),
                amount = o.optLong("amount", 0L),
                uniqueCode = o.optInt("unique_code", 0),
                total = o.optLong("total", o.optLong("amount", 0L)),
                duplicateFlag = dup,
                paymentUrl = o.optString("payment_url", o.optString("url", "")),
                status = o.optString("status", "pending").ifBlank { "pending" },
                expiresAt = o.optString("expires_at", o.optString("expired_at", "")),
                paidAt = o.optString("paid_at", ""),
                cancelledAt = o.optString("cancelled_at", ""),
                createdAt = o.optString("created_at", ""),
                gateway = o.optString("gateway", "motazr").ifBlank { "motazr" },
                paymentMethod = o.optString("payment_method", ""),
                paymentChannel = o.optString("payment_channel", ""),
                gatewayFee = o.optLong("gateway_fee", 0L),
                description = o.optString("description", "")
            )
        }

        internal fun parsePaymentGatewaysBundle(d: JSONObject): PaymentGatewaysBundle {
            val gwArr = d.optJSONArray("gateways") ?: JSONArray()
            val list = (0 until gwArr.length()).map { i ->
                val g = gwArr.getJSONObject(i)
                val methodsArr = g.optJSONArray("allowed_methods") ?: JSONArray()
                val channelsArr = g.optJSONArray("allowed_channels") ?: JSONArray()
                PaymentGatewayInfo(
                    code = g.optString("code", ""),
                    name = g.optString("name", g.optString("code", "")),
                    subtitle = g.optString("subtitle", ""),
                    minAmount = g.optLong("min_amount", 10000L),
                    maxAmount = g.optLong("max_amount", 5000000L),
                    expiryMinutes = g.optInt("expiry_minutes", 60),
                    flow = g.optString("flow", "direct_code"),
                    allowedMethods = (0 until methodsArr.length()).map { methodsArr.optString(it) }.filter { it.isNotBlank() },
                    allowedChannels = (0 until channelsArr.length()).map { channelsArr.optString(it) }.filter { it.isNotBlank() }
                )
            }
            val qObj = d.optJSONObject("qris_disbursement") ?: JSONObject()
            return PaymentGatewaysBundle(
                gateways = list,
                defaultGateway = d.optString("default_gateway", "motazr"),
                detailMode = d.optString("detail_mode", "native"),
                customTemplateId = d.optString("custom_template_id", "motazr_pay_detail"),
                qrisConfig = QrisDisbursementGatewayConfig(
                    enabled = qObj.optBoolean("enabled", false),
                    minAmount = qObj.optLong("min_amount", 1000L),
                    maxAmount = qObj.optLong("max_amount", 2000000L),
                    dailyLimit = qObj.optLong("daily_limit", 5000000L),
                    todaySpent = qObj.optLong("today_spent", 0L),
                    remainingDailyLimit = qObj.optLong("remaining_daily_limit", 5000000L)
                )
            )
        }

        internal fun parseQrisInquiryResult(d: JSONObject): QrisInquiryResult = QrisInquiryResult(
            qrString = d.optString("qr_string", ""),
            merchantName = d.optString("merchant_name", "Merchant QRIS"),
            merchantNmid = d.optString("merchant_nmid", ""),
            merchantCity = d.optString("merchant_city", ""),
            qrisType = d.optString("qris_type", "static"),
            isAmountEditable = d.optBoolean("is_amount_editable", true),
            amount = d.optLong("amount", 0L),
            fee = d.optLong("fee", 0L),
            total = d.optLong("total", 0L),
            minAmount = d.optLong("min_amount", 1000L),
            maxAmount = d.optLong("max_amount", 2000000L),
            userBalance = d.optLong("user_balance", 0L),
            hasTrxPin = d.optBoolean("has_trx_pin", false)
        )

        internal fun parseQrisTransferItem(o: JSONObject): QrisTransferItem = QrisTransferItem(
            clientRef = o.optString("client_ref", ""),
            uuid = o.optString("uuid", ""),
            merchantName = o.optString("merchant_name", "Merchant QRIS"),
            merchantNmid = o.optString("merchant_nmid", ""),
            merchantCity = o.optString("merchant_city", ""),
            qrisType = o.optString("qris_type", "static"),
            amount = o.optLong("amount", 0L),
            fee = o.optLong("fee", 0L),
            totalDeducted = o.optLong("total_deducted", o.optLong("total", o.optLong("amount", 0L))),
            rrn = o.optString("rrn", ""),
            referenceNumber = o.optString("reference_number", ""),
            status = o.optString("status", "processing").ifBlank { "processing" },
            failureReason = o.optString("failure_reason", ""),
            paidAt = o.optString("paid_at", ""),
            failedAt = o.optString("failed_at", ""),
            createdAt = o.optString("created_at", "")
        )

        internal fun buildFeaturesJson(cfg: AppBootstrapConfig): String {
            val f = cfg.features
            return JSONObject().apply {
                put("registration_enabled", f.registrationEnabled)
                put("google_login_enabled", f.googleLoginEnabled)
                put("google_web_client_id", f.googleWebClientId)
                put("pin_app_enabled", f.pinAppEnabled)
                put("pin_trx_enabled", f.pinTrxEnabled)
                put("biometric_enabled", f.biometricEnabled)
                put("turnstile_enabled", f.turnstileEnabled)
                put("turnstile_site_key", f.turnstileSiteKey)
                put("turnstile_gate_slug", f.turnstileGateSlug)
                put("turnstile_gate_url", f.turnstileGateUrl)
                put("turnstile_gate_strict", f.turnstileGateStrict)
                put("recaptcha_v3_enabled", f.recaptchaV3Enabled)
                put("recaptcha_v3_site_key", f.recaptchaV3SiteKey)
                put("recaptcha_v3_all_forms", f.recaptchaV3AllForms)
                put("recaptcha_v3_min_score", f.recaptchaV3MinScore)
                put("otp_login_enabled", f.otpLoginEnabled)
                put("otp_register_enabled", f.otpRegisterEnabled)
                put("apk_download_url", f.apkDownloadUrl)
                put("device_blocked", f.deviceBlocked)
                put("direct_payment_enabled", f.directPaymentEnabled)
                put("motazr_pay_enabled", f.motazrPayEnabled)
                put("motazr_pay_qris_enabled", f.motazrPayQrisEnabled)
                put("default_payment_gateway", f.defaultPaymentGateway)
                put("home_page_id", f.homePageId)
            }.toString()
        }

        internal fun parseDagetInfo(dg: JSONObject, fallbackCode: String, webBaseUrl: String): DagetInfo {
            val myClaimObj = dg.optJSONObject("my_claim")
            val statusStr = dg.optString("status", "").ifBlank {
                when {
                    dg.optBoolean("is_expired", false) -> "expired"
                    dg.optBoolean("is_active", true) -> "active"
                    else -> "inactive"
                }
            }
            val maxC = dg.optInt("max_claims", dg.optInt("max_recipients", 1))
            val claimedC = dg.optInt("claimed_count", 0)
            val codeVal = dg.optString("code", fallbackCode)
            return DagetInfo(
                code = codeVal,
                title = dg.optString("title", "Skyzz Daget"),
                note = dg.optString("note", "").ifBlank { dg.optString("description", "") },
                creatorName = dg.optString("creator_name", "Skyzz Pedia"),
                totalAmount = dg.optLong("total_amount", 0L),
                remainingAmount = dg.optLong("remaining_amount", 0L),
                maxClaims = maxC,
                claimedCount = claimedC,
                splitType = dg.optString("split_type", dg.optString("split_mode", "random")),
                requiresPin = dg.optBoolean("requires_pin", false),
                status = statusStr,
                expiresAt = dg.optString("expires_at", "").let { if (it == "null") "" else it },
                alreadyClaimed = dg.optBoolean("already_claimed", dg.optBoolean("claimed_by_me", myClaimObj != null)),
                myClaimAmount = dg.optLong("my_claim_amount", myClaimObj?.optLong("amount", 0L) ?: 0L),
                shareUrl = dg.optString("share_url", "$webBaseUrl/daget/$codeVal"),
                customStyle = dg.optString("custom_style", "ocean").ifBlank { "ocean" },
                visibility = dg.optString("visibility", "private").ifBlank { "private" },
                remainingSlots = dg.optInt("remaining_slots", maxOf(0, maxC - claimedC))
            )
        }
    }
}
