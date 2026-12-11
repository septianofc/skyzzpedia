package com.example.ui.webview

import android.annotation.SuppressLint
import android.view.MotionEvent
import android.webkit.JavascriptInterface
import android.webkit.WebChromeClient
import android.webkit.WebView
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.defaultMinSize
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.widthIn
import androidx.compose.material3.Button
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.example.core.ParsedCustomLink
import com.example.core.SkyzzPageLinkParser
import com.example.security.ShieldVault
import org.json.JSONObject
import java.net.URI

internal fun isAllowedTurnstileSubframeUrl(urlString: String?, trustedHost: String): Boolean {
    val raw = urlString?.trim().orEmpty()
    if (raw.isBlank()) return false
    val uri = runCatching { URI(raw) }.getOrNull() ?: return false
    if (!uri.scheme.equals("https", ignoreCase = true)) return false
    val host = uri.host?.lowercase()?.trimEnd('.').orEmpty()
    if (host.isBlank()) return false
    val expectedTrusted = trustedHost.lowercase().trimEnd('.')
    if (expectedTrusted.isNotBlank() && host == expectedTrusted) return true
    val allowedHosts = listOf(
        "challenges.cloudflare.com",
        "google.com",
        "gstatic.com",
        "recaptcha.net"
    )
    return allowedHosts.any { allowed -> host == allowed || host.endsWith(".$allowed") }
}

internal fun isTrustedBridgeUrl(urlString: String?, trustedHost: String): Boolean {
    val raw = urlString?.trim().orEmpty()
    if (raw.isBlank()) return false
    if (raw.equals("about:blank", ignoreCase = true)) return true
    val uri = runCatching { URI(raw) }.getOrNull() ?: return false
    if (!uri.scheme.equals("https", ignoreCase = true)) return false
    val host = uri.host?.lowercase()?.trimEnd('.').orEmpty()
    val expected = trustedHost.lowercase().trimEnd('.')
    return expected.isNotBlank() && host == expected
}

/**
 * Full Custom Page WebView with Safe Scoped Skyzz JavaScript Bridge,
 * ES5 polyfills for older Android System WebView builds, Android Go memory protection,
 * and automatic renderer crash recovery.
 */
@SuppressLint("SetJavaScriptEnabled", "ClickableViewAccessibility")
@Composable
fun FullCustomWebView(
    html: String,
    baseUrl: String,
    pageParamsJson: String,
    pageEnvelopeJson: String = "{}",
    featuresJson: String = "{}",
    bridgeActions: SkyzzJsBridgeActions,
    onPullRefresh: () -> Unit = {},
    onWebViewReady: (WebView) -> Unit,
    onWebViewDisposed: (WebView?) -> Unit = {}
) {
    val context = LocalContext.current
    val isLowRamGo = remember(context) { WebViewCompatHelper.isLowRamOrGoDevice(context) }
    val webViewStatus = remember(context) { WebViewCompatHelper.getWebViewStatus(context) }

    val trustedHost = remember(baseUrl) {
        runCatching { URI(baseUrl).host?.lowercase() }.getOrNull()
            ?.takeIf { it.isNotBlank() }
            ?: ShieldVault.trustedHost().lowercase()
    }
    val canNativeGoogleLogin = remember(featuresJson) {
        runCatching {
            val f = JSONObject(featuresJson.ifBlank { "{}" })
            f.optBoolean("google_login_enabled", false) &&
                f.optString("google_web_client_id", "").isNotBlank()
        }.getOrDefault(false)
    }

    val latestActions by rememberUpdatedState(bridgeActions)
    var bridgeAllowedOrigin by remember(trustedHost) { mutableStateOf(true) }
    val delegatingActions = remember {
        object : SkyzzJsBridgeActions {
            override fun onApiCall(method: String, path: String, bodyJson: String, callbackName: String) {
                if (bridgeAllowedOrigin) latestActions.onApiCall(method, path, bodyJson, callbackName)
            }
            override fun onOpenPage(pageId: String, paramsJson: String) =
                latestActions.onOpenPage(pageId, paramsJson)
            override fun onSwitchTab(navKey: String) =
                latestActions.onSwitchTab(navKey)
            override fun onGoBack() =
                latestActions.onGoBack()
            override fun onVerifyTrxPinAndRun(callbackName: String) {
                if (bridgeAllowedOrigin) latestActions.onVerifyTrxPinAndRun(callbackName)
            }
            override fun onPickProof(topupIdOrRef: String, callbackName: String) {
                if (bridgeAllowedOrigin) latestActions.onPickProof(topupIdOrRef, callbackName)
            }
            override fun onPickProfilePhoto(callbackName: String) {
                if (bridgeAllowedOrigin) latestActions.onPickProfilePhoto(callbackName)
            }
            override fun onOpenPinSetup() {
                if (bridgeAllowedOrigin) latestActions.onOpenPinSetup()
            }
            override fun onOpenAccountDeletion() {
                if (bridgeAllowedOrigin) latestActions.onOpenAccountDeletion()
            }
            override fun onLogout() {
                if (bridgeAllowedOrigin) latestActions.onLogout()
            }
            override fun onRefreshConfig() =
                latestActions.onRefreshConfig()
            override fun onShowToast(message: String) =
                latestActions.onShowToast(message)
            override fun onCopy(text: String) =
                latestActions.onCopy(text)
            override fun onShare(title: String, text: String) =
                latestActions.onShare(title, text)
            override fun onOpenExternalUrl(url: String) =
                latestActions.onOpenExternalUrl(url)
            override fun onOpenNative(screen: String, param: String) =
                latestActions.onOpenNative(screen, param)
            override fun onOpenDaget(code: String) =
                latestActions.onOpenDaget(code)
            override fun onOpenReceipt(type: String, refId: String) =
                latestActions.onOpenReceipt(type, refId)
            override fun onOpenPermissions() {
                if (bridgeAllowedOrigin) latestActions.onOpenPermissions()
            }
            override fun onSyncDeviceFcm() {
                if (bridgeAllowedOrigin) latestActions.onSyncDeviceFcm()
            }
            override fun onSetSession(accessToken: String, refreshToken: String) {
                if (bridgeAllowedOrigin) latestActions.onSetSession(accessToken, refreshToken)
            }
            override fun onSetRecaptchaPass(passToken: String) {
                if (bridgeAllowedOrigin) latestActions.onSetRecaptchaPass(passToken)
            }
            override fun onGoogleSignIn(callbackName: String) {
                if (bridgeAllowedOrigin) latestActions.onGoogleSignIn(callbackName)
            }
        }
    }
    val wrappedHtml = remember(html, pageParamsJson, pageEnvelopeJson, featuresJson) {
        val safeParams = if (pageParamsJson.isBlank()) "{}" else pageParamsJson
        val safeEnv = if (pageEnvelopeJson.isBlank()) "{}" else pageEnvelopeJson
        val safeFeatures = if (featuresJson.isBlank()) "{}" else featuresJson
        val polyfills = WebViewCompatHelper.buildLegacyWebViewPolyfillScript()
        val initScript = """
            $polyfills
            <script>
              window.SKYZZ_PARAMS=$safeParams;
              window.SKYZZ_PAGE_JSON=$safeEnv;
              window.SKYZZ_FEATURES=$safeFeatures;
              window.SkyzzRecaptcha=(function(){
                var loading=null;
                function ensureLoaded(){
                  var f=window.SKYZZ_FEATURES||{};
                  var key=(f.recaptcha_v3_site_key||"").trim();
                  if(!key||!(f.recaptcha_v3_enabled||f.recaptcha_v3_all_forms))return Promise.resolve("");
                  if(window.grecaptcha&&typeof window.grecaptcha.ready==="function")return Promise.resolve(key);
                  if(loading)return loading;
                  loading=new Promise(function(resolve){
                    var s=document.createElement("script");
                    s.src="https://www.google.com/recaptcha/api.js?render="+encodeURIComponent(key);
                    s.async=true;s.defer=true;
                    s.onload=function(){resolve(key);};
                    s.onerror=function(){resolve("");};
                    (document.head||document.documentElement).appendChild(s);
                  });
                  return loading;
                }
                return {
                  execute:function(action){
                    return ensureLoaded().then(function(key){
                      if(!key||!window.grecaptcha||typeof window.grecaptcha.ready!=="function")return "";
                      return new Promise(function(resolve){
                        try{
                          window.grecaptcha.ready(function(){
                            window.grecaptcha.execute(key,{action:action||"submit"}).then(resolve,function(){resolve("");});
                          });
                        }catch(err){resolve("");}
                      });
                    });
                  }
                };
              })();
            </script>
        """.trimIndent()
        if (html.contains("<head>", ignoreCase = true)) {
            html.replaceFirst("<head>", "<head>$initScript", ignoreCase = true)
        } else {
            "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1,maximum-scale=1\">$initScript</head><body>$html</body></html>"
        }
    }

    var webViewRef by remember { mutableStateOf<WebView?>(null) }
    var webViewUnavailable by remember { mutableStateOf(false) }
    var webViewGeneration by remember { mutableIntStateOf(0) }
    var autoRecoveryCount by remember { mutableIntStateOf(0) }

    DisposableEffect(webViewGeneration) {
        onDispose {
            val wv = webViewRef
            webViewRef = null
            onWebViewDisposed(wv)
            WebViewCompatHelper.destroyWebViewSafely(
                webView = wv,
                jsInterfaceName = "Skyzz",
                clearCacheOnGo = isLowRamGo
            )
        }
    }

    if (webViewUnavailable) {
        Box(
            modifier = Modifier.fillMaxSize().padding(24.dp),
            contentAlignment = Alignment.Center
        ) {
            Column(
                modifier = Modifier.widthIn(max = 420.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                Text(
                    text = if (webViewStatus.isLegacyVersion) {
                        "Android System WebView Terlalu Lama"
                    } else {
                        "Komponen Tampilan Sistem Terhenti"
                    },
                    style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.Bold,
                    textAlign = TextAlign.Center
                )
                Text(
                    text = if (webViewStatus.isAvailable) {
                        "Versi WebView perangkat (${webViewStatus.versionName}) mengalami gangguan atau kekurangan memori. Muat ulang tampilan atau perbarui Android System WebView."
                    } else {
                        "Android System WebView sedang dinonaktifkan atau belum diperbarui. Aktifkan/perbarui WebView di Play Store lalu muat ulang."
                    },
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    textAlign = TextAlign.Center
                )
                Spacer(Modifier.height(4.dp))
                Button(
                    onClick = {
                        webViewUnavailable = false
                        autoRecoveryCount = 0
                        webViewGeneration += 1
                        onPullRefresh()
                    },
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("webview_retry_button")
                ) {
                    Text("Muat Ulang Tampilan", fontWeight = FontWeight.Bold)
                }
                OutlinedButton(
                    onClick = { WebViewCompatHelper.openWebViewUpdateStore(context) },
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("webview_update_store_button")
                ) {
                    Text("Perbarui System WebView")
                }
                if (canNativeGoogleLogin) {
                    OutlinedButton(
                        onClick = { latestActions.onGoogleSignIn("skyzzNativeFallback") },
                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("webview_google_fallback_button")
                    ) {
                        Text("Masuk dengan Google")
                    }
                }
                OutlinedButton(
                    onClick = { latestActions.onOpenPermissions() },
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("webview_permissions_button")
                ) {
                    Text("Pengaturan & Izin")
                }
            }
        }
        return
    }

    key(webViewGeneration) {
        AndroidView(
            modifier = Modifier.fillMaxSize(),
            factory = { ctx ->
                val created = runCatching {
                    WebView(ctx).apply {
                        setBackgroundColor(android.graphics.Color.TRANSPARENT)
                        WebViewCompatHelper.configureSafeWebSettings(this, isLowRamGo)
                        var downY = 0f
                        var triggeredPull = false
                        setOnTouchListener { v, ev ->
                            when (ev.actionMasked) {
                                MotionEvent.ACTION_DOWN -> {
                                    downY = ev.y
                                    triggeredPull = false
                                }
                                MotionEvent.ACTION_MOVE -> {
                                    if (!triggeredPull && v.scrollY == 0 && (ev.y - downY) > 190f) {
                                        triggeredPull = true
                                        onPullRefresh()
                                    }
                                }
                            }
                            false
                        }
                        webChromeClient = WebChromeClient()
                        webViewClient = WebViewCompatHelper.createCompatWebViewClient(
                            onPageStartedCb = { _, url, _ ->
                                bridgeAllowedOrigin = isTrustedBridgeUrl(url, trustedHost)
                            },
                            onShouldOverrideUrl = { url, isMainFrame ->
                                if (!isMainFrame && isAllowedTurnstileSubframeUrl(url, trustedHost)) {
                                    false
                                } else {
                                    when (val parsed = SkyzzPageLinkParser.parse(url, baseUrl)) {
                                        is ParsedCustomLink.CustomPage -> {
                                            delegatingActions.onOpenPage(parsed.pageId, parsed.paramsJson)
                                            true
                                        }
                                        is ParsedCustomLink.Daget -> {
                                            delegatingActions.onOpenDaget(parsed.code)
                                            true
                                        }
                                        is ParsedCustomLink.Alias -> {
                                            delegatingActions.onOpenNative("deeplink", parsed.alias)
                                            true
                                        }
                                        is ParsedCustomLink.Native -> {
                                            delegatingActions.onOpenNative(parsed.screen, parsed.param)
                                            true
                                        }
                                        null -> {
                                            if (url.startsWith("https://", ignoreCase = true) ||
                                                url.startsWith("mailto:", ignoreCase = true) ||
                                                url.startsWith("tel:", ignoreCase = true)
                                            ) {
                                                delegatingActions.onOpenExternalUrl(url)
                                            }
                                            true
                                        }
                                    }
                                }
                            },
                            onSslErrorCb = { handler ->
                                handler?.cancel()
                                bridgeAllowedOrigin = false
                            },
                            onRendererGoneCb = { view ->
                                val wv = webViewRef
                                if (wv != null && wv === view) {
                                    webViewRef = null
                                    onWebViewDisposed(wv)
                                }
                                WebViewCompatHelper.destroyWebViewSafely(
                                    webView = view,
                                    jsInterfaceName = "Skyzz",
                                    clearCacheOnGo = isLowRamGo
                                )
                                if (autoRecoveryCount < 2) {
                                    autoRecoveryCount += 1
                                    webViewGeneration += 1
                                } else {
                                    webViewUnavailable = true
                                }
                                true
                            }
                        )
                        addJavascriptInterface(SkyzzJsBridge(delegatingActions), "Skyzz")
                    }
                }.getOrNull()

                if (created != null) {
                    webViewRef = created
                    onWebViewReady(created)
                    created
                } else {
                    webViewUnavailable = true
                    android.view.View(ctx)
                }
            },
            update = { view ->
                val wv = view as? WebView ?: return@AndroidView
                if (wv.tag != wrappedHtml.hashCode()) {
                    wv.tag = wrappedHtml.hashCode()
                    runCatching {
                        wv.loadDataWithBaseURL(baseUrl, wrappedHtml, "text/html", "UTF-8", null)
                    }
                }
            }
        )
    }
}

interface SkyzzJsBridgeActions {
    fun onApiCall(method: String, path: String, bodyJson: String, callbackName: String)
    fun onOpenPage(pageId: String, paramsJson: String)
    fun onSwitchTab(navKey: String)
    fun onGoBack()
    fun onVerifyTrxPinAndRun(callbackName: String)
    fun onPickProof(topupIdOrRef: String, callbackName: String)
    fun onPickProfilePhoto(callbackName: String)
    fun onOpenPinSetup()
    fun onOpenAccountDeletion()
    fun onLogout()
    fun onRefreshConfig()
    fun onShowToast(message: String)
    fun onCopy(text: String)
    fun onShare(title: String, text: String)
    fun onOpenExternalUrl(url: String)
    fun onOpenNative(screen: String, param: String)
    fun onOpenDaget(code: String)
    fun onOpenReceipt(type: String, refId: String)
    fun onOpenPermissions()
    fun onSyncDeviceFcm()
    fun onSetSession(accessToken: String, refreshToken: String)
    fun onSetRecaptchaPass(passToken: String)
    fun onGoogleSignIn(callbackName: String)
}

class SkyzzJsBridge(private val actions: SkyzzJsBridgeActions) {
    @JavascriptInterface fun api(method: String, path: String, bodyJson: String, callbackName: String) =
        actions.onApiCall(method, path, bodyJson, callbackName)
    @JavascriptInterface fun openPage(pageId: String, paramsJson: String) =
        actions.onOpenPage(pageId, paramsJson)
    @JavascriptInterface fun openLink(url: String) {
        when (val parsed = SkyzzPageLinkParser.parse(url)) {
            is ParsedCustomLink.CustomPage -> actions.onOpenPage(parsed.pageId, parsed.paramsJson)
            is ParsedCustomLink.Daget -> actions.onOpenDaget(parsed.code)
            is ParsedCustomLink.Alias -> actions.onOpenNative("deeplink", parsed.alias)
            is ParsedCustomLink.Native -> actions.onOpenNative(parsed.screen, parsed.param)
            null -> actions.onOpenExternalUrl(url)
        }
    }
    @JavascriptInterface fun switchTab(navKey: String) = actions.onSwitchTab(navKey)
    @JavascriptInterface fun goBack() = actions.onGoBack()
    @JavascriptInterface fun verifyTrxPinAndRun(callbackName: String) = actions.onVerifyTrxPinAndRun(callbackName)
    @JavascriptInterface fun pickProof(topupIdOrRef: String, callbackName: String) = actions.onPickProof(topupIdOrRef, callbackName)
    @JavascriptInterface fun pickProfilePhoto(callbackName: String) = actions.onPickProfilePhoto(callbackName)
    @JavascriptInterface fun openPinSetup() = actions.onOpenPinSetup()
    @JavascriptInterface fun openAccountDeletion() = actions.onOpenAccountDeletion()
    @JavascriptInterface fun logout() = actions.onLogout()
    @JavascriptInterface fun refreshConfig() = actions.onRefreshConfig()
    @JavascriptInterface fun showToast(message: String) = actions.onShowToast(message)
    @JavascriptInterface fun copy(text: String) = actions.onCopy(text)
    @JavascriptInterface fun share(title: String, text: String) = actions.onShare(title, text)
    @JavascriptInterface fun openExternalUrl(url: String) = actions.onOpenExternalUrl(url)
    @JavascriptInterface fun openNative(screen: String, param: String) = actions.onOpenNative(screen, param)
    @JavascriptInterface fun openDaget(code: String) = actions.onOpenDaget(code)
    @JavascriptInterface fun openReceipt(type: String, refId: String) = actions.onOpenReceipt(type, refId)
    @JavascriptInterface fun openReceipt(refId: String) =
        actions.onOpenReceipt(if (refId.startsWith("TOP", ignoreCase = true)) "topup" else "transaction", refId)
    @JavascriptInterface fun openPermissions() = actions.onOpenPermissions()
    @JavascriptInterface fun syncDeviceFcm() = actions.onSyncDeviceFcm()
    @JavascriptInterface fun setSession(accessToken: String, refreshToken: String) {
        val at = accessToken.trim()
        val rt = refreshToken.trim()
        if (at.isNotEmpty() && at.length <= 4096 && rt.length <= 4096) {
            actions.onSetSession(at, rt)
        }
    }
    @JavascriptInterface fun setRecaptchaPass(passToken: String) {
        val clean = passToken.trim()
        if (clean.length <= 4096) {
            actions.onSetRecaptchaPass(clean)
        }
    }
    @JavascriptInterface fun signInWithGoogle(callbackName: String) =
        actions.onGoogleSignIn(callbackName)
}
