package com.example.ui.webview

import android.annotation.SuppressLint
import android.webkit.JavascriptInterface
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.viewinterop.AndroidView
import com.example.core.ParsedCustomLink
import com.example.core.SkyzzPageLinkParser
import com.example.security.ShieldVault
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
    return host == "challenges.cloudflare.com" || host.endsWith(".challenges.cloudflare.com")
}

/**
 * Full Custom Page WebView with Safe Scoped Skyzz JavaScript Bridge.
 * Intercepts all /kustom/{id}?..., /api/v1/pages/{id}?..., /daget/{code}, and /open/{alias} links
 * so clicked links inside custom pages stay inside the APK, fetch the page JSON from server,
 * and render it natively with all query parameters preserved.
 */
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun FullCustomWebView(
    html: String,
    baseUrl: String,
    pageParamsJson: String,
    pageEnvelopeJson: String = "{}",
    featuresJson: String = "{}",
    bridgeActions: SkyzzJsBridgeActions,
    onWebViewReady: (WebView) -> Unit
) {
    val trustedHost = remember(baseUrl) {
        runCatching { URI(baseUrl).host?.lowercase() }.getOrNull()
            ?.takeIf { it.isNotBlank() }
            ?: ShieldVault.trustedHost().lowercase()
    }
    val wrappedHtml = remember(html, pageParamsJson, pageEnvelopeJson, featuresJson) {
        val safeParams = if (pageParamsJson.isBlank()) "{}" else pageParamsJson
        val safeEnv = if (pageEnvelopeJson.isBlank()) "{}" else pageEnvelopeJson
        val safeFeatures = if (featuresJson.isBlank()) "{}" else featuresJson
        val initScript = "<script>window.SKYZZ_PARAMS=$safeParams;window.SKYZZ_PAGE_JSON=$safeEnv;window.SKYZZ_FEATURES=$safeFeatures;</script>"
        if (html.contains("<head>", ignoreCase = true)) {
            html.replaceFirst("<head>", "<head>$initScript", ignoreCase = true)
        } else {
            "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1,maximum-scale=1\">$initScript</head><body>$html</body></html>"
        }
    }

    AndroidView(
        modifier = Modifier.fillMaxSize(),
        factory = { ctx ->
            WebView(ctx).apply {
                setBackgroundColor(android.graphics.Color.TRANSPARENT)
                settings.apply {
                    javaScriptEnabled = true
                    domStorageEnabled = true
                    cacheMode = WebSettings.LOAD_DEFAULT
                    allowFileAccess = false
                    allowContentAccess = false
                    @Suppress("DEPRECATION")
                    allowFileAccessFromFileURLs = false
                    @Suppress("DEPRECATION")
                    allowUniversalAccessFromFileURLs = false
                    mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
                    useWideViewPort = true
                    loadWithOverviewMode = true
                }
                webChromeClient = WebChromeClient()
                webViewClient = object : WebViewClient() {
                    override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                        val url = request?.url?.toString() ?: return false
                        if (request.isForMainFrame == false && isAllowedTurnstileSubframeUrl(url, trustedHost)) {
                            return false
                        }
                        when (val parsed = SkyzzPageLinkParser.parse(url, baseUrl)) {
                            is ParsedCustomLink.CustomPage -> {
                                bridgeActions.onOpenPage(parsed.pageId, parsed.paramsJson)
                                return true
                            }
                            is ParsedCustomLink.Daget -> {
                                bridgeActions.onOpenDaget(parsed.code)
                                return true
                            }
                            is ParsedCustomLink.Alias -> {
                                bridgeActions.onOpenNative("deeplink", parsed.alias)
                                return true
                            }
                            is ParsedCustomLink.Native -> {
                                bridgeActions.onOpenNative(parsed.screen, parsed.param)
                                return true
                            }
                            null -> Unit
                        }
                        if (url.startsWith("https://") || url.startsWith("mailto:") || url.startsWith("tel:")) {
                            bridgeActions.onOpenExternalUrl(url)
                            return true
                        }
                        return true
                    }
                }
                addJavascriptInterface(SkyzzJsBridge(bridgeActions), "Skyzz")
                onWebViewReady(this)
            }
        },
        update = { wv ->
            if (wv.tag != wrappedHtml.hashCode()) {
                wv.tag = wrappedHtml.hashCode()
                wv.loadDataWithBaseURL(baseUrl, wrappedHtml, "text/html", "UTF-8", null)
            }
        }
    )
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
    @JavascriptInterface fun openPermissions() = actions.onOpenPermissions()
    @JavascriptInterface fun syncDeviceFcm() = actions.onSyncDeviceFcm()
}
