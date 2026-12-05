package com.example.core

import android.content.Context
import android.net.Uri
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONObject
import java.io.File
import java.security.MessageDigest
import java.util.UUID
import java.util.concurrent.TimeUnit

data class NavTab(
    val id: String,
    val label: String,
    val iconName: String,
    val position: String, // normal | center
    val shape: String,    // default | circle_elevated
    val type: String,     // custom_page | native | url
    val target: String,
    val requiresLogin: Boolean = false
)

data class AppThemeTokens(
    val primary: String = "#1B8EF2",
    val dark: String = "#0B4D8C",
    val light: String = "#E8F4FE",
    val accent: String = "#FF6B00"
)

data class SkyzzConfig(
    val appName: String = "Skyzz Pedia",
    val version: String = "v1.0.0.0",
    val cacheId: String = "skyzzpedia-v1",
    val websiteUrl: String = "https://app.septianfr.web.id",
    val theme: AppThemeTokens = AppThemeTokens(),
    val navigation: List<NavTab> = defaultTabs(),
    val isLiveServer: Boolean = false
) {
    companion object {
        fun defaultTabs() = listOf(
            NavTab("nav_home", "Beranda", "home", "normal", "default", "custom_page", "beranda"),
            NavTab("nav_history", "Riwayat", "history", "normal", "default", "custom_page", "riwayat"),
            NavTab("nav_qris", "QRIS", "qris", "center", "circle_elevated", "custom_page", "qris"),
            NavTab("nav_recap", "Rekap", "recap", "normal", "default", "custom_page", "rekap"),
            NavTab("nav_profile", "Profil", "profile", "normal", "default", "custom_page", "profil")
        )
    }
}

data class CustomPageDoc(
    val pageId: String,
    val name: String,
    val version: Int,
    val cacheId: String,
    val unifiedCode: String,
    val fromServer: Boolean
)

/**
 * Ultra-lightweight JSON Engine + Flat-File Page Cache (Zero Room/Retrofit/Moshi bloat).
 * Every request to the PHP shared hosting backend strictly speaks JSON and carries
 * X-App-* headers + Bearer Access Token.
 */
class SkyzzEngine(private val context: Context) {
    private val prefs = context.getSharedPreferences("skyzz_shell_prefs", Context.MODE_PRIVATE)
    private val cacheDir = File(context.filesDir, "skyzz_pages").apply { mkdirs() }

    private val client = OkHttpClient.Builder()
        .connectTimeout(7, TimeUnit.SECONDS)
        .readTimeout(15, TimeUnit.SECONDS)
        .writeTimeout(15, TimeUnit.SECONDS)
        .build()

    var serverBaseUrl: String
        get() = prefs.getString("server_url", DEFAULT_API_URL) ?: DEFAULT_API_URL
        set(value) {
            val clean = value.trim().let { u ->
                val s = if (u.startsWith("https://") || u.startsWith("http://")) u else "https://$u"
                s.trimEnd('/')
            }
            prefs.edit().putString("server_url", clean).remove("app_cache_id").apply()
        }

    val deviceUuid: String
        get() = prefs.getString("device_uuid", null) ?: ("AND-" + UUID.randomUUID().toString()).also {
            prefs.edit().putString("device_uuid", it).apply()
        }

    val guestToken: String
        get() = prefs.getString("guest_token", null) ?: ("GST-" + UUID.randomUUID().toString().replace("-", "").take(20)).also {
            prefs.edit().putString("guest_token", it).apply()
        }

    var accessToken: String
        get() = prefs.getString("access_token", "") ?: ""
        set(value) = prefs.edit().putString("access_token", value).apply()

    var refreshToken: String
        get() = prefs.getString("refresh_token", "") ?: ""
        set(value) = prefs.edit().putString("refresh_token", value).apply()

    var cachedMemberJson: String
        get() = prefs.getString("member_json", "") ?: ""
        set(value) = prefs.edit().putString("member_json", value).apply()

    val isLoggedIn: Boolean get() = accessToken.isNotBlank()

    var biometricEnabled: Boolean
        get() = prefs.getBoolean("biometric_enabled", false)
        set(value) = prefs.edit().putBoolean("biometric_enabled", value).apply()

    val hasAppPin: Boolean get() = !prefs.getString("app_pin_hash", null).isNullOrBlank()

    fun saveAppPin(pin: String) {
        prefs.edit().putString("app_pin_hash", if (pin.isBlank()) "" else sha256("APP:$pin")).apply()
    }

    fun verifyAppPin(pin: String): Boolean {
        val stored = prefs.getString("app_pin_hash", "") ?: ""
        return stored.isNotBlank() && sha256("APP:$pin") == stored
    }

    fun clearSession() {
        prefs.edit().remove("access_token").remove("refresh_token").remove("member_json").apply()
        clearPageCache()
    }

    fun clearPageCache() {
        cacheDir.listFiles()?.forEach { it.delete() }
        prefs.edit().remove("app_cache_id").apply()
    }

    private fun newRequestBuilder(fullUrl: String, customCacheId: String? = null): Request.Builder {
        val b = Request.Builder()
            .url(fullUrl)
            .header("Accept", "application/json")
            .header("X-App-Id", "APP-SKYZZ-001")
            .header("X-App-Package", "com.skyzzpediapay.app.id")
            .header("X-App-Version", "v1.0.0.0")
            .header("X-App-Version-Code", "1")
        val cid = customCacheId ?: prefs.getString("app_cache_id", "").orEmpty()
        if (cid.isNotBlank()) b.header("X-App-Cache-Id", cid)
        if (accessToken.isNotBlank()) b.header("Authorization", "Bearer $accessToken")
        return b
    }

    suspend fun fetchConfig(): SkyzzConfig = withContext(Dispatchers.IO) {
        val cachedRaw = prefs.getString("config_json", null)
        try {
            val req = newRequestBuilder("$serverBaseUrl/app/config").get().build()
            client.newCall(req).execute().use { resp ->
                val body = resp.body?.string().orEmpty()
                if (resp.isSuccessful && body.isNotBlank()) {
                    val root = JSONObject(body)
                    if (root.optBoolean("success", false)) {
                        val data = root.optJSONObject("data")
                        if (data != null && !data.optBoolean("not_modified", false)) {
                            prefs.edit()
                                .putString("config_json", data.toString())
                                .putString("app_cache_id", data.optJSONObject("app")?.optString("cache_id").orEmpty())
                                .apply()
                            return@withContext parseConfig(data, isLive = true)
                        }
                        if (cachedRaw != null) {
                            return@withContext parseConfig(JSONObject(cachedRaw), isLive = true)
                        }
                    }
                }
            }
        } catch (_: Exception) {
            // Fall through to cached or default config
        }
        if (cachedRaw != null) {
            runCatching { parseConfig(JSONObject(cachedRaw), isLive = false) }.getOrElse { SkyzzConfig() }
        } else {
            SkyzzConfig()
        }
    }

    private fun parseConfig(data: JSONObject, isLive: Boolean): SkyzzConfig {
        val app = data.optJSONObject("app") ?: JSONObject()
        val theme = data.optJSONObject("theme") ?: JSONObject()
        val navArr = data.optJSONArray("navigation") ?: JSONArray()
        val tabs = mutableListOf<NavTab>()
        for (i in 0 until navArr.length()) {
            val n = navArr.optJSONObject(i) ?: continue
            val rawTarget = n.optString("target", "beranda")
            // Map legacy native targets to full-custom page IDs automatically
            val mappedTarget = when (rawTarget) {
                "home" -> "beranda"
                "history" -> "riwayat"
                "recap" -> "rekap"
                "profile" -> "profil"
                else -> rawTarget
            }
            tabs.add(
                NavTab(
                    id = n.optString("id", "nav_$i"),
                    label = n.optString("label", "Menu"),
                    iconName = n.optString("icon_name", "home"),
                    position = n.optString("position", "normal"),
                    shape = n.optString("shape", "default"),
                    type = n.optString("type", "custom_page"),
                    target = mappedTarget,
                    requiresLogin = n.optBoolean("requires_login", false)
                )
            )
        }
        return SkyzzConfig(
            appName = app.optString("name", "Skyzz Pedia"),
            version = app.optString("version", "v1.0.0.0"),
            cacheId = app.optString("cache_id", "skyzzpedia-v1"),
            websiteUrl = app.optString("website_url", "https://app.septianfr.web.id"),
            theme = AppThemeTokens(
                primary = theme.optString("primary", "#1B8EF2"),
                dark = theme.optString("dark", "#0B4D8C"),
                light = theme.optString("light", "#E8F4FE"),
                accent = theme.optString("accent", "#FF6B00")
            ),
            navigation = tabs.ifEmpty { SkyzzConfig.defaultTabs() },
            isLiveServer = isLive
        )
    }

    /**
     * Fetches a Full Custom Page (1 unified HTML+CSS+JS `code` block) from hosting JSON API.
     * Uses flat-file cache by cache_id for instant load and falls back cleanly to built-in templates.
     */
    suspend fun fetchCustomPage(pageId: String, forceRefresh: Boolean = false): CustomPageDoc = withContext(Dispatchers.IO) {
        val safeId = pageId.replace(Regex("[^a-zA-Z0-9_\\-]"), "").ifBlank { "beranda" }
        val file = File(cacheDir, "$safeId.json")
        val cachedObj = if (file.exists()) runCatching { JSONObject(file.readText()) }.getOrNull() else null
        val cachedCid = if (forceRefresh) "" else cachedObj?.optString("cache_id").orEmpty()

        try {
            val req = newRequestBuilder("$serverBaseUrl/pages/$safeId", cachedCid).get().build()
            client.newCall(req).execute().use { resp ->
                val body = resp.body?.string().orEmpty()
                if (resp.isSuccessful && body.isNotBlank()) {
                    val root = JSONObject(body)
                    if (root.optBoolean("success", false)) {
                        val data = root.optJSONObject("data")
                        if (data != null) {
                            if (data.optBoolean("not_modified", false) && cachedObj != null) {
                                return@withContext CustomPageDoc(
                                    pageId = safeId,
                                    name = cachedObj.optString("name", safeId),
                                    version = cachedObj.optInt("version", 1),
                                    cacheId = cachedObj.optString("cache_id", ""),
                                    unifiedCode = cachedObj.optString("code", ""),
                                    fromServer = true
                                )
                            }
                            val code = data.optString("code", "")
                            if (code.isNotBlank()) {
                                file.writeText(data.toString())
                                return@withContext CustomPageDoc(
                                    pageId = safeId,
                                    name = data.optString("name", safeId),
                                    version = data.optInt("version", 1),
                                    cacheId = data.optString("cache_id", ""),
                                    unifiedCode = code,
                                    fromServer = true
                                )
                            }
                        }
                    }
                }
            }
        } catch (_: Exception) {
            // Fall through to local file cache or built-in template
        }

        if (cachedObj != null && cachedObj.optString("code", "").isNotBlank()) {
            return@withContext CustomPageDoc(
                pageId = safeId,
                name = cachedObj.optString("name", safeId),
                version = cachedObj.optInt("version", 1),
                cacheId = cachedObj.optString("cache_id", ""),
                unifiedCode = cachedObj.optString("code", ""),
                fromServer = false
            )
        }

        DefaultCustomPages.renderLocal(safeId, this@SkyzzEngine)
    }

    /**
     * Secure Native JSON Proxy for Full Custom HTML+CSS+JS pages.
     * Injects Bearer Access Token + X-App-* headers natively without exposing tokens to JS.
     */
    suspend fun proxyApi(method: String, path: String, bodyJson: String?): String = withContext(Dispatchers.IO) {
        val cleanPath = path.trim().let { if (it.startsWith("/")) it else "/$it" }
        // Prevent SSRF / external redirect via path
        if (cleanPath.contains("://") || cleanPath.startsWith("//")) {
            return@withContext JSONObject().put("success", false).put("message", "Path API tidak valid").toString()
        }
        val url = "$serverBaseUrl$cleanPath"
        val upper = method.uppercase()
        try {
            val reqBuilder = newRequestBuilder(url)
            if (upper == "POST" || upper == "PUT" || upper == "PATCH") {
                val payload = (bodyJson ?: "{}").ifBlank { "{}" }
                // Inject device_uuid / guest_token for auth & transactions automatically
                val enriched = runCatching {
                    val obj = JSONObject(payload)
                    if (!obj.has("device_uuid")) obj.put("device_uuid", deviceUuid)
                    if (!isLoggedIn && !obj.has("guest_token")) obj.put("guest_token", guestToken)
                    obj.toString()
                }.getOrDefault(payload)
                val rb = enriched.toRequestBody("application/json; charset=utf-8".toMediaType())
                reqBuilder.method(upper, rb)
            } else {
                reqBuilder.get()
            }

            client.newCall(reqBuilder.build()).execute().use { resp ->
                val raw = resp.body?.string().orEmpty()
                // If login/register succeeded, securely capture tokens in native storage!
                if (resp.isSuccessful && (cleanPath == "/auth/login" || cleanPath == "/auth/register")) {
                    runCatching {
                        val json = JSONObject(raw)
                        if (json.optBoolean("success", false)) {
                            val data = json.optJSONObject("data")
                            val tokens = data?.optJSONObject("tokens")
                            val member = data?.optJSONObject("member")
                            if (tokens != null) {
                                accessToken = tokens.optString("access_token", "")
                                refreshToken = tokens.optString("refresh_token", "")
                                // Strip raw token from payload passed back to WebView JS
                                tokens.put("access_token", "[MANAGED_BY_NATIVE_APK]")
                                tokens.put("refresh_token", "[MANAGED_BY_NATIVE_APK]")
                            }
                            if (member != null) {
                                cachedMemberJson = member.toString()
                            }
                            clearPageCache()
                            return@withContext json.toString()
                        }
                    }
                }
                if (resp.isSuccessful && cleanPath == "/auth/me") {
                    runCatching {
                        val json = JSONObject(raw)
                        if (json.optBoolean("success", false)) {
                            json.optJSONObject("data")?.let { cachedMemberJson = it.toString() }
                        }
                    }
                }
                return@withContext raw.ifBlank {
                    JSONObject().put("success", false).put("message", "Respon kosong (${resp.code})").toString()
                }
            }
        } catch (e: Exception) {
            JSONObject()
                .put("success", false)
                .put("offline", true)
                .put("message", "Server hosting belum terhubung (${e.message ?: "offline"})")
                .toString()
        }
    }

    suspend fun uploadTopupProof(topupId: Long, imageUri: Uri): String = withContext(Dispatchers.IO) {
        try {
            val bytes = context.contentResolver.openInputStream(imageUri)?.use { it.readBytes() }
                ?: return@withContext JSONObject().put("success", false).put("message", "Gagal membaca gambar").toString()
            val mime = context.contentResolver.getType(imageUri) ?: "image/jpeg"
            val body = MultipartBody.Builder()
                .setType(MultipartBody.FORM)
                .addFormDataPart("proof", "bukti_transfer.jpg", bytes.toRequestBody(mime.toMediaTypeOrNull()))
                .build()
            val req = newRequestBuilder("$serverBaseUrl/wallet/topup/$topupId/proof").post(body).build()
            client.newCall(req).execute().use { resp ->
                resp.body?.string().orEmpty().ifBlank {
                    JSONObject().put("success", resp.isSuccessful).put("message", "Status upload: ${resp.code}").toString()
                }
            }
        } catch (e: Exception) {
            JSONObject()
                .put("success", true)
                .put("local_preview", true)
                .put("message", "Gambar bukti dipilih lewat Photo Picker. Hubungkan server hosting live untuk mengunggah.")
                .toString()
        }
    }

    private fun sha256(s: String): String =
        MessageDigest.getInstance("SHA-256").digest(s.toByteArray()).joinToString("") { "%02x".format(it) }

    companion object {
        const val DEFAULT_API_URL = "https://app.septianfr.web.id/api/v1"
    }
}
