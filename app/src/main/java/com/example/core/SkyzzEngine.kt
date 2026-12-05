package com.example.core

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import android.net.Uri
import android.os.Build
import com.example.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONException
import org.json.JSONObject
import java.io.IOException
import java.net.SocketTimeoutException
import java.net.UnknownHostException
import java.security.MessageDigest
import java.util.UUID
import java.util.concurrent.ConcurrentHashMap
import java.util.concurrent.TimeUnit
import javax.net.ssl.SSLException

/**
 * Typed Online Connection Errors matching strict online-only specification.
 */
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
}

sealed class EngineResult<out T> {
    data class Success<T>(val data: T) : EngineResult<T>()
    data class Failure(val error: ConnectionError) : EngineResult<Nothing>()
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
    val guestModeEnabled: Boolean = true,
    val guestCheckoutEnabled: Boolean = true,
    val googleLoginEnabled: Boolean = true,
    val pinAppEnabled: Boolean = true,
    val pinTrxEnabled: Boolean = true,
    val biometricEnabled: Boolean = true,
    val firebaseEnabled: Boolean = false,
    val homePageId: String = "beranda"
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
    val navigation: List<NavItemConfig>,
    val unreadNotifications: Int,
    val user: UserProfile?
)

data class RenderedPage(
    val pageId: String,
    val name: String,
    val version: Int,
    val cacheId: String,
    val html: String,
    val requiresLogin: Boolean
)

/**
 * SkyzzEngine — Lightweight, Strict Online-Only Dynamic JSON Client.
 * Server URL and App identity are baked into BuildConfig (never user-editable).
 * Zero Deep Link logic.
 */
class SkyzzEngine(private val context: Context) {

    private val prefs = context.getSharedPreferences("skyzz_pedia_runtime", Context.MODE_PRIVATE)
    private val pageCachePrefs = context.getSharedPreferences("skyzz_pedia_page_cache", Context.MODE_PRIVATE)
    private val iconMemoryCache = ConcurrentHashMap<String, Bitmap>()

    val apiBaseUrl: String = BuildConfig.SKYZZ_API_BASE_URL.trimEnd('/')
    val webBaseUrl: String = BuildConfig.SKYZZ_WEB_BASE_URL.trimEnd('/')

    private val httpClient: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(12, TimeUnit.SECONDS)
        .readTimeout(18, TimeUnit.SECONDS)
        .writeTimeout(18, TimeUnit.SECONDS)
        .callTimeout(25, TimeUnit.SECONDS)
        .retryOnConnectionFailure(true)
        .build()

    fun getDeviceUuid(): String {
        val existing = prefs.getString("device_uuid", null)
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

    fun getAccessToken(): String = prefs.getString("access_token", "") ?: ""
    fun getRefreshToken(): String = prefs.getString("refresh_token", "") ?: ""
    fun getCacheId(): String = prefs.getString("cache_id", "") ?: ""

    fun saveSession(accessToken: String, refreshToken: String) {
        prefs.edit()
            .putString("access_token", accessToken)
            .putString("refresh_token", refreshToken)
            .apply()
    }

    fun clearSession() {
        prefs.edit()
            .remove("access_token")
            .remove("refresh_token")
            .apply()
        pageCachePrefs.edit().clear().apply()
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

    /** Strictly checks active, validated network connectivity */
    fun isInternetAvailable(): Boolean {
        val cm = context.getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager ?: return false
        val network = cm.activeNetwork ?: return false
        val caps = cm.getNetworkCapabilities(network) ?: return false
        val hasTransport = caps.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) ||
            caps.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR) ||
            caps.hasTransport(NetworkCapabilities.TRANSPORT_ETHERNET)
        val hasInternet = caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET)
        val validated = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_VALIDATED)
        } else true
        return hasTransport && hasInternet && validated
    }

    private fun buildRequest(
        path: String,
        method: String = "GET",
        jsonBody: String? = null,
        extraHeaders: Map<String, String> = emptyMap()
    ): Request {
        val cleanPath = if (path.startsWith("/")) path else "/$path"
        val builder = Request.Builder()
            .url(apiBaseUrl + cleanPath)
            .header("Accept", "application/json")
            .header("X-App-Name", BuildConfig.SKYZZ_APP_NAME)
            .header("X-App-Id", BuildConfig.SKYZZ_APP_ID)
            .header("X-App-Package", BuildConfig.APPLICATION_ID)
            .header("X-App-Version", BuildConfig.VERSION_NAME)
            .header("X-App-Version-Code", BuildConfig.VERSION_CODE.toString())
            .header("X-App-Cache-Id", getCacheId())
            .header("X-Device-Uuid", getDeviceUuid())

        val token = getAccessToken()
        if (token.isNotBlank()) {
            builder.header("Authorization", "Bearer $token")
        }
        extraHeaders.forEach { (k, v) -> builder.header(k, v) }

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

    /**
     * Strict Online Startup Sequence:
     * 1. Check internet connectivity
     * 2. Verify server health (/app/health) with exponential backoff retry
     * 3. Fetch & validate dynamic app configuration (/app/config)
     */
    suspend fun bootstrapOnline(onProgress: (String) -> Unit): EngineResult<AppBootstrapConfig> = withContext(Dispatchers.IO) {
        onProgress("Memeriksa koneksi internet...")
        if (!isInternetAvailable()) {
            return@withContext EngineResult.Failure(ConnectionError.NoInternet())
        }

        onProgress("Memeriksa status server Skyzz Pedia...")
        val health = executeWithRetry("/app/health", onProgress = onProgress)
        if (health is EngineResult.Failure) {
            return@withContext health
        }
        val healthJson = (health as EngineResult.Success).data
        if (!healthJson.optBoolean("success", false)) {
            return@withContext EngineResult.Failure(ConnectionError.ServerProblem("Server mengembalikan status tidak sehat."))
        }

        onProgress("Mengambil konfigurasi, tema & navigasi...")
        val cfgRes = executeWithRetry("/app/config", onProgress = onProgress)
        if (cfgRes is EngineResult.Failure) {
            return@withContext cfgRes
        }
        val root = (cfgRes as EngineResult.Success).data
        val data = root.optJSONObject("data")
            ?: return@withContext EngineResult.Failure(ConnectionError.InvalidConfig("Objek data konfigurasi tidak ditemukan."))

        try {
            val parsed = parseBootstrapConfig(data)
            prefs.edit().putString("cache_id", parsed.cacheId).apply()
            EngineResult.Success(parsed)
        } catch (e: Exception) {
            EngineResult.Failure(ConnectionError.InvalidConfig("Struktur JSON konfigurasi aplikasi tidak valid."))
        }
    }

    /** Fetch a single dynamic Custom Page from server (strictly online, using cache only if server permits) */
    suspend fun fetchCustomPage(
        pageId: String,
        queryParams: Map<String, String> = emptyMap()
    ): EngineResult<RenderedPage> = withContext(Dispatchers.IO) {
        if (!isInternetAvailable()) {
            return@withContext EngineResult.Failure(ConnectionError.NoInternet())
        }
        val safeId = pageId.replace(Regex("[^a-zA-Z0-9_-]"), "")
        if (safeId.isBlank()) {
            return@withContext EngineResult.Failure(ConnectionError.InvalidConfig("ID halaman tidak valid."))
        }
        val qs = if (queryParams.isEmpty()) "" else "?" + queryParams.entries.joinToString("&") {
            "${Uri.encode(it.key)}=${Uri.encode(it.value)}"
        }
        val res = executeWithRetry("/pages/$safeId$qs")
        if (res is EngineResult.Failure) {
            return@withContext res
        }
        val root = (res as EngineResult.Success).data
        val data = root.optJSONObject("data")
            ?: return@withContext EngineResult.Failure(ConnectionError.InvalidConfig("Data halaman kosong."))

        val html = data.optString("rendered_html", "")
        val version = data.optInt("version", 1)
        val cacheId = data.optString("cache_id", "")
        val cacheEnabled = data.optBoolean("cache_enabled", true)
        if (cacheEnabled && html.isNotBlank()) {
            pageCachePrefs.edit().putString("page_$safeId", html).putString("cid_$safeId", cacheId).apply()
        }

        EngineResult.Success(
            RenderedPage(
                pageId = data.optString("page_id", safeId),
                name = data.optString("name", safeId),
                version = version,
                cacheId = cacheId,
                html = html,
                requiresLogin = data.optBoolean("requires_login", false)
            )
        )
    }

    /** Generic JSON API proxy for Custom Pages JS Bridge (auto-refreshes token on 401) */
    suspend fun callApiRaw(
        path: String,
        method: String = "GET",
        jsonBody: String? = null,
        idempotencyKey: String? = null
    ): Pair<Int, String> = withContext(Dispatchers.IO) {
        if (!isInternetAvailable()) {
            return@withContext 0 to JSONObject(
                mapOf("success" to false, "message" to "Tidak ada koneksi internet")
            ).toString()
        }
        val cleanPath = if (path.startsWith("/")) path else "/$path"
        // Block any external URL or directory traversal from WebView bridge
        if (cleanPath.contains("://") || cleanPath.contains("..")) {
            return@withContext 400 to JSONObject(
                mapOf("success" to false, "message" to "Endpoint API tidak diizinkan")
            ).toString()
        }
        val extra = if (!idempotencyKey.isNullOrBlank()) mapOf("X-Idempotency-Key" to idempotencyKey) else emptyMap()
        try {
            var code: Int
            var bodyStr: String
            httpClient.newCall(buildRequest(cleanPath, method, jsonBody, extra)).execute().use { resp ->
                code = resp.code
                bodyStr = resp.body?.string().orEmpty()
            }
            if (code == 401 && getRefreshToken().isNotBlank() && !cleanPath.startsWith("/auth/")) {
                if (tryRefreshToken()) {
                    httpClient.newCall(buildRequest(cleanPath, method, jsonBody, extra)).execute().use { resp2 ->
                        code = resp2.code
                        bodyStr = resp2.body?.string().orEmpty()
                    }
                }
            }
            // Intercept auth login/register responses so native engine persists rotated tokens automatically
            if (code in 200..299 && (cleanPath == "/auth/login" || cleanPath == "/auth/register" || cleanPath == "/auth/google")) {
                runCatching {
                    val parsed = JSONObject(bodyStr)
                    val d = parsed.optJSONObject("data")
                    val at = d?.optString("access_token", "").orEmpty()
                    val rt = d?.optString("refresh_token", "").orEmpty()
                    if (at.isNotBlank() && rt.isNotBlank()) saveSession(at, rt)
                }
            } else if (cleanPath == "/auth/logout") {
                clearSession()
            }
            code to bodyStr
        } catch (e: Exception) {
            0 to JSONObject(mapOf("success" to false, "message" to "Gagal terhubung ke server")).toString()
        }
    }

    /** Uploads an image selected via Android Photo Picker (Zero Storage Permissions) */
    suspend fun uploadImageUri(
        endpointPath: String,
        fieldName: String,
        uri: Uri,
        extraFields: Map<String, String> = emptyMap()
    ): Pair<Int, String> = withContext(Dispatchers.IO) {
        if (!isInternetAvailable()) {
            return@withContext 0 to JSONObject(mapOf("success" to false, "message" to "Tidak ada koneksi internet")).toString()
        }
        try {
            val mime = context.contentResolver.getType(uri) ?: "image/jpeg"
            val bytes = context.contentResolver.openInputStream(uri)?.use { it.readBytes() }
                ?: return@withContext 400 to JSONObject(mapOf("success" to false, "message" to "Gagal membaca gambar")).toString()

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

            val cleanPath = if (endpointPath.startsWith("/")) endpointPath else "/$endpointPath"
            val req = Request.Builder()
                .url(apiBaseUrl + cleanPath)
                .header("Accept", "application/json")
                .header("X-App-Id", BuildConfig.SKYZZ_APP_ID)
                .header("X-App-Package", BuildConfig.APPLICATION_ID)
                .header("X-Device-Uuid", getDeviceUuid())
                .apply {
                    val tok = getAccessToken()
                    if (tok.isNotBlank()) header("Authorization", "Bearer $tok")
                }
                .post(mpBuilder.build())
                .build()

            httpClient.newCall(req).execute().use { resp ->
                resp.code to resp.body?.string().orEmpty()
            }
        } catch (e: Exception) {
            0 to JSONObject(mapOf("success" to false, "message" to "Gagal mengunggah gambar ke server")).toString()
        }
    }

    suspend fun loadNavIconBitmap(url: String): Bitmap? = withContext(Dispatchers.IO) {
        if (url.isBlank()) return@withContext null
        iconMemoryCache[url]?.let { return@withContext it }
        val resolved = if (url.startsWith("http")) url else (webBaseUrl + if (url.startsWith("/")) url else "/$url")
        if (!resolved.startsWith("https://")) return@withContext null
        runCatching {
            httpClient.newCall(Request.Builder().url(resolved).get().build()).execute().use { resp ->
                if (!resp.isSuccessful) return@runCatching null
                val bytes = resp.body?.bytes() ?: return@runCatching null
                BitmapFactory.decodeByteArray(bytes, 0, bytes.size)?.also {
                    iconMemoryCache[url] = it
                }
            }
        }.getOrNull()
    }

    private suspend fun executeWithRetry(
        path: String,
        maxAttempts: Int = 3,
        onProgress: ((String) -> Unit)? = null
    ): EngineResult<JSONObject> {
        var lastError: ConnectionError = ConnectionError.ServerUnreachable()
        for (attempt in 1..maxAttempts) {
            if (!isInternetAvailable()) {
                return EngineResult.Failure(ConnectionError.NoInternet())
            }
            if (attempt > 1) {
                onProgress?.invoke("Mencoba ulang koneksi ($attempt/$maxAttempts)...")
                delay(700L * (1L shl (attempt - 2)))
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
                        val msg = runCatching { JSONObject(raw).optString("message", "") }.getOrDefault("")
                        return EngineResult.Failure(
                            ConnectionError.InvalidConfig(
                                if (msg.isNotBlank()) msg else "Permintaan ditolak server (HTTP $code)."
                            )
                        )
                    }
                    val parsed = try {
                        JSONObject(raw)
                    } catch (je: JSONException) {
                        return EngineResult.Failure(ConnectionError.InvalidConfig("Format JSON dari server rusak atau tidak valid."))
                    }
                    if (!parsed.has("success")) {
                        return EngineResult.Failure(ConnectionError.InvalidConfig("Struktur respons JSON tidak sesuai protokol Skyzz Pedia."))
                    }
                    return EngineResult.Success(parsed)
                }
            } catch (e: UnknownHostException) {
                lastError = ConnectionError.ServerUnreachable("Alamat server tidak dapat ditemukan (DNS error).")
            } catch (e: SSLException) {
                lastError = ConnectionError.ServerUnreachable("Verifikasi sertifikat keamanan SSL gagal.")
            } catch (e: SocketTimeoutException) {
                lastError = ConnectionError.ServerUnreachable("Waktu koneksi ke server habis (timeout).")
            } catch (e: IOException) {
                lastError = ConnectionError.ServerUnreachable("Koneksi ke server terputus saat memuat data.")
            }
        }
        return EngineResult.Failure(lastError)
    }

    private fun tryRefreshToken(): Boolean {
        val rt = getRefreshToken()
        if (rt.isBlank()) return false
        return runCatching {
            val payload = JSONObject(mapOf("refresh_token" to rt)).toString()
            httpClient.newCall(buildRequest("/auth/refresh", "POST", payload)).execute().use { resp ->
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
                guestModeEnabled = featObj.optBoolean("guest_mode_enabled", true),
                guestCheckoutEnabled = featObj.optBoolean("guest_checkout_enabled", true),
                googleLoginEnabled = featObj.optBoolean("google_login_enabled", true),
                pinAppEnabled = featObj.optBoolean("pin_app_enabled", true),
                pinTrxEnabled = featObj.optBoolean("pin_trx_enabled", true),
                biometricEnabled = featObj.optBoolean("biometric_enabled", true),
                firebaseEnabled = featObj.optBoolean("firebase_enabled", false),
                homePageId = featObj.optString("home_page_id", "beranda")
            ),
            navigation = navList,
            unreadNotifications = data.optInt("unread_notifications", 0),
            user = user
        )
    }
}
