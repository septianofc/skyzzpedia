package com.example.ui.webview

import android.annotation.SuppressLint
import android.app.ActivityManager
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.net.Uri
import android.net.http.SslError
import android.os.Build
import android.provider.Settings
import android.view.ViewGroup
import android.webkit.RenderProcessGoneDetail
import android.webkit.SslErrorHandler
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.annotation.RequiresApi

data class WebViewPackageStatus(
    val packageName: String,
    val versionName: String,
    val majorVersion: Int,
    val isAvailable: Boolean,
    val isLegacyVersion: Boolean
)

/**
 * Compatibility layer for Legacy Android (API 24+), Old System WebView (Chrome 51-85),
 * and Android Go Edition / Low-RAM devices.
 */
object WebViewCompatHelper {

    private val legacyCandidatePackages = listOf(
        "com.google.android.webview",
        "com.android.chrome",
        "com.android.webview"
    )

    fun isLowRamOrGoDevice(context: Context): Boolean {
        val appCtx = context.applicationContext ?: context
        val isAmLowRam = runCatching {
            val am = appCtx.getSystemService(Context.ACTIVITY_SERVICE) as? ActivityManager
            am?.isLowRamDevice == true
        }.getOrDefault(false)
        if (isAmLowRam) return true

        val hasLowRamFeature = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
            runCatching {
                appCtx.packageManager.hasSystemFeature(PackageManager.FEATURE_RAM_LOW)
            }.getOrDefault(false)
        } else {
            false
        }
        if (hasLowRamFeature) return true

        return Runtime.getRuntime().maxMemory() <= 192L * 1024L * 1024L
    }

    fun getWebViewStatus(context: Context): WebViewPackageStatus {
        val pkgInfo = runCatching {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                WebView.getCurrentWebViewPackage()
            } else {
                val pm = context.packageManager
                legacyCandidatePackages.firstNotNullOfOrNull { pkg ->
                    runCatching {
                        @Suppress("DEPRECATION")
                        val pi = pm.getPackageInfo(pkg, 0)
                        if (pi.applicationInfo?.enabled != false) pi else null
                    }.getOrNull()
                }
            }
        }.getOrNull()

        if (pkgInfo == null) {
            return WebViewPackageStatus(
                packageName = "",
                versionName = "",
                majorVersion = 0,
                isAvailable = false,
                isLegacyVersion = false
            )
        }
        val verName = pkgInfo.versionName.orEmpty()
        val major = parseMajorVersion(verName)
        return WebViewPackageStatus(
            packageName = pkgInfo.packageName.orEmpty(),
            versionName = verName,
            majorVersion = major,
            isAvailable = true,
            isLegacyVersion = major in 1..79
        )
    }

    internal fun parseMajorVersion(versionName: String?): Int {
        if (versionName.isNullOrBlank()) return 0
        val head = versionName.trim().substringBefore('.')
        return head.takeWhile { it.isDigit() }.toIntOrNull() ?: 0
    }

    @SuppressLint("SetJavaScriptEnabled")
    fun configureSafeWebSettings(webView: WebView, lowRam: Boolean) {
        val s = runCatching { webView.settings }.getOrNull() ?: return
        runCatching { s.javaScriptEnabled = true }
        runCatching { s.domStorageEnabled = true }
        runCatching { s.cacheMode = WebSettings.LOAD_DEFAULT }
        runCatching { s.allowFileAccess = false }
        runCatching { s.allowContentAccess = false }
        @Suppress("DEPRECATION")
        runCatching { s.allowFileAccessFromFileURLs = false }
        @Suppress("DEPRECATION")
        runCatching { s.allowUniversalAccessFromFileURLs = false }
        runCatching { s.mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW }
        runCatching { s.useWideViewPort = true }
        runCatching { s.loadWithOverviewMode = true }
        runCatching { s.mediaPlaybackRequiresUserGesture = true }

        // Prevent ZoomButtonsController WindowLeaked crashes on Android 7.0 - 9.0
        runCatching { s.setSupportZoom(false) }
        runCatching { s.builtInZoomControls = false }
        runCatching { s.displayZoomControls = false }

        // Conserve RAM & storage on Android Go / low-RAM devices
        @Suppress("DEPRECATION")
        runCatching { s.databaseEnabled = !lowRam }
        @Suppress("DEPRECATION")
        runCatching { s.setGeolocationEnabled(false) }

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            runCatching {
                webView.setRendererPriorityPolicy(WebView.RENDERER_PRIORITY_BOUND, true)
            }
        }
    }

    fun destroyWebViewSafely(
        webView: WebView?,
        jsInterfaceName: String? = null,
        clearCacheOnGo: Boolean = false
    ) {
        if (webView == null) return
        runCatching { webView.stopLoading() }
        if (!jsInterfaceName.isNullOrBlank()) {
            runCatching { webView.removeJavascriptInterface(jsInterfaceName) }
        }
        runCatching { webView.webChromeClient = null }
        runCatching { webView.webViewClient = WebViewClient() }
        runCatching { (webView.parent as? ViewGroup)?.removeView(webView) }
        runCatching { webView.loadUrl("about:blank") }
        runCatching { webView.clearHistory() }
        if (clearCacheOnGo) {
            runCatching { webView.clearCache(false) }
        }
        runCatching { webView.removeAllViews() }
        runCatching { webView.destroy() }
    }

    fun openWebViewUpdateStore(context: Context) {
        val status = getWebViewStatus(context)
        val pkg = status.packageName.ifBlank { "com.google.android.webview" }
        val candidates = listOf(
            Intent(Intent.ACTION_VIEW, Uri.parse("market://details?id=$pkg")),
            Intent(Intent.ACTION_VIEW, Uri.parse("https://play.google.com/store/apps/details?id=$pkg")),
            Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:$pkg"))
        )
        for (intent in candidates) {
            intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            val launched = runCatching {
                context.startActivity(intent)
                true
            }.getOrDefault(false)
            if (launched) return
        }
    }

    /**
     * Pure ES5 polyfill bundle for old Android System WebView builds (Chrome 51-84 on Android 7-10 & Go).
     * Never uses arrow functions, let/const, or ES2019 optional catch bindings.
     */
    fun buildLegacyWebViewPolyfillScript(): String = """
        <script>
        (function(){
          try{
            if(typeof Object.assign!=='function'){
              Object.assign=function(target){
                if(target==null)return target;
                var to=Object(target);
                for(var i=1;i<arguments.length;i++){
                  var src=arguments[i];
                  if(src!=null){for(var k in src){if(Object.prototype.hasOwnProperty.call(src,k)){to[k]=src[k];}}}
                }
                return to;
              };
            }
            if(typeof Object.values!=='function'){
              Object.values=function(o){var r=[];for(var k in o){if(Object.prototype.hasOwnProperty.call(o,k))r.push(o[k]);}return r;};
            }
            if(typeof Object.entries!=='function'){
              Object.entries=function(o){var r=[];for(var k in o){if(Object.prototype.hasOwnProperty.call(o,k))r.push([k,o[k]]);}return r;};
            }
            if(typeof Object.fromEntries!=='function'){
              Object.fromEntries=function(it){var o={};if(it&&it.length){for(var i=0;i<it.length;i++){o[it[i][0]]=it[i][1];}}return o;};
            }
            if(!Array.prototype.includes){
              Array.prototype.includes=function(search,from){
                var idx=from||0;if(idx<0)idx=Math.max(0,this.length+idx);
                for(var i=idx;i<this.length;i++){if(this[i]===search||(search!==search&&this[i]!==this[i]))return true;}
                return false;
              };
            }
            if(!Array.prototype.flat){
              Array.prototype.flat=function(depth){
                var d=depth===undefined?1:Number(depth);
                var res=[];
                (function f(arr,lvl){
                  for(var i=0;i<arr.length;i++){
                    if(Array.isArray(arr[i])&&lvl>0){f(arr[i],lvl-1);}else{res.push(arr[i]);}
                  }
                })(this,d);
                return res;
              };
            }
            if(!String.prototype.startsWith){
              String.prototype.startsWith=function(s,p){var pos=p||0;return this.substr(pos,s.length)===s;};
            }
            if(!String.prototype.endsWith){
              String.prototype.endsWith=function(s,l){var len=(l===undefined||l>this.length)?this.length:l;return this.substring(len-s.length,len)===s;};
            }
            if(!String.prototype.includes){
              String.prototype.includes=function(s,p){return this.indexOf(s,p||0)!==-1;};
            }
            if(!String.prototype.replaceAll){
              String.prototype.replaceAll=function(f,r){
                if(f instanceof RegExp){return this.replace(f,r);}
                return this.split(String(f)).join(String(r));
              };
            }
            if(!String.prototype.trimStart){String.prototype.trimStart=function(){return this.replace(/^\s+/,'');};}
            if(!String.prototype.trimEnd){String.prototype.trimEnd=function(){return this.replace(/\s+$/,'');};}
            if(typeof NodeList!=='undefined'&&NodeList.prototype&&!NodeList.prototype.forEach){
              NodeList.prototype.forEach=Array.prototype.forEach;
            }
            if(typeof Element!=='undefined'&&Element.prototype){
              if(!Element.prototype.matches){
                Element.prototype.matches=Element.prototype.webkitMatchesSelector||Element.prototype.msMatchesSelector||function(){return false;};
              }
              if(!Element.prototype.closest){
                Element.prototype.closest=function(sel){
                  var el=this;
                  while(el&&el.nodeType===1){if(el.matches(sel))return el;el=el.parentElement||el.parentNode;}
                  return null;
                };
              }
            }
            if(typeof Promise!=='undefined'&&Promise.prototype&&!Promise.prototype['finally']){
              Promise.prototype['finally']=function(cb){
                var P=this.constructor;
                return this.then(
                  function(v){return P.resolve(cb()).then(function(){return v;});},
                  function(e){return P.resolve(cb()).then(function(){throw e;});}
                );
              };
            }
          }catch(polyErr){}
        })();
        </script>
    """.trimIndent()

    fun createCompatWebViewClient(
        onPageStartedCb: (WebView?, String?, Bitmap?) -> Unit = { _, _, _ -> },
        onPageFinishedCb: (WebView?, String?) -> Unit = { _, _ -> },
        onShouldOverrideUrl: (url: String, isMainFrame: Boolean) -> Boolean,
        onMainFrameError: (description: String) -> Unit = {},
        onSslErrorCb: (SslErrorHandler?) -> Unit,
        onRendererGoneCb: (WebView?) -> Boolean
    ): WebViewClient {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            Api26CompatWebViewClient(
                onPageStartedCb = onPageStartedCb,
                onPageFinishedCb = onPageFinishedCb,
                onShouldOverrideUrl = onShouldOverrideUrl,
                onMainFrameError = onMainFrameError,
                onSslErrorCb = onSslErrorCb,
                onRendererGoneCb = onRendererGoneCb
            )
        } else {
            BaseCompatWebViewClient(
                onPageStartedCb = onPageStartedCb,
                onPageFinishedCb = onPageFinishedCb,
                onShouldOverrideUrl = onShouldOverrideUrl,
                onMainFrameError = onMainFrameError,
                onSslErrorCb = onSslErrorCb
            )
        }
    }

    private open class BaseCompatWebViewClient(
        private val onPageStartedCb: (WebView?, String?, Bitmap?) -> Unit,
        private val onPageFinishedCb: (WebView?, String?) -> Unit,
        private val onShouldOverrideUrl: (url: String, isMainFrame: Boolean) -> Boolean,
        private val onMainFrameError: (description: String) -> Unit,
        private val onSslErrorCb: (SslErrorHandler?) -> Unit
    ) : WebViewClient() {

        override fun onPageStarted(view: WebView?, url: String?, favicon: Bitmap?) {
            onPageStartedCb(view, url, favicon)
        }

        override fun onPageFinished(view: WebView?, url: String?) {
            onPageFinishedCb(view, url)
        }

        override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
            val url = request?.url?.toString() ?: return false
            val isMain = request.isForMainFrame != false
            return onShouldOverrideUrl(url, isMain)
        }

        @Deprecated("Legacy fallback for Android 7.0 / older WebView APKs")
        override fun shouldOverrideUrlLoading(view: WebView?, url: String?): Boolean {
            val raw = url ?: return false
            return onShouldOverrideUrl(raw, true)
        }

        override fun onReceivedError(view: WebView?, request: WebResourceRequest?, error: WebResourceError?) {
            if (request?.isForMainFrame == true) {
                val msg = error?.description?.toString()?.ifBlank { null } ?: "Halaman gagal dimuat."
                onMainFrameError(msg)
            }
        }

        @Deprecated("Legacy fallback for older Android WebView APKs")
        override fun onReceivedError(view: WebView?, errorCode: Int, description: String?, failingUrl: String?) {
            val currentUrl = view?.url
            if (failingUrl.isNullOrBlank() || currentUrl.isNullOrBlank() || failingUrl == currentUrl) {
                val msg = description?.ifBlank { null } ?: "Halaman gagal dimuat ($errorCode)."
                onMainFrameError(msg)
            }
        }

        override fun onReceivedSslError(view: WebView?, handler: SslErrorHandler?, error: SslError?) {
            onSslErrorCb(handler)
        }
    }

    @RequiresApi(Build.VERSION_CODES.O)
    private class Api26CompatWebViewClient(
        onPageStartedCb: (WebView?, String?, Bitmap?) -> Unit,
        onPageFinishedCb: (WebView?, String?) -> Unit,
        onShouldOverrideUrl: (url: String, isMainFrame: Boolean) -> Boolean,
        onMainFrameError: (description: String) -> Unit,
        onSslErrorCb: (SslErrorHandler?) -> Unit,
        private val onRendererGoneCb: (WebView?) -> Boolean
    ) : BaseCompatWebViewClient(
        onPageStartedCb = onPageStartedCb,
        onPageFinishedCb = onPageFinishedCb,
        onShouldOverrideUrl = onShouldOverrideUrl,
        onMainFrameError = onMainFrameError,
        onSslErrorCb = onSslErrorCb
    ) {
        override fun onRenderProcessGone(view: WebView?, detail: RenderProcessGoneDetail?): Boolean {
            return onRendererGoneCb(view)
        }
    }
}
