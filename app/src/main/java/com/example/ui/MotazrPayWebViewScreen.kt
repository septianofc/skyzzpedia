package com.example.ui

import android.annotation.SuppressLint
import android.content.Intent
import android.net.Uri
import android.os.Handler
import android.os.Looper
import android.webkit.WebChromeClient
import android.webkit.WebView
import android.widget.Toast
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.defaultMinSize
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.Refresh
import com.example.ui.theme.WarningAmber
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.example.core.MotazrInvoice
import com.example.core.SkyzzEngine
import com.example.security.ShieldVault
import com.example.ui.theme.StatusError
import com.example.ui.theme.StatusErrorBg
import com.example.ui.theme.StatusSuccess
import com.example.ui.theme.StatusSuccessBg
import com.example.ui.webview.WebViewCompatHelper
import kotlinx.coroutines.launch

/**
 * In-App WebView for MotaZR Pay bills (https://app.motazr.com/bayar/{uuid}).
 * Never opens external Chrome; intercepts return URL and reconciles status on backend.
 */
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun MotazrPayWebViewScreen(
    engine: SkyzzEngine,
    paymentUrl: String,
    invoiceUuidOrRef: String,
    onCompleted: (MotazrInvoice?) -> Unit,
    onReturnBack: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val isLowRamGo = remember(context) { WebViewCompatHelper.isLowRamOrGoDevice(context) }

    var loadProgress by remember { mutableIntStateOf(10) }
    var isPageLoading by remember { mutableStateOf(true) }
    var webError by remember { mutableStateOf<String?>(null) }
    var webViewMissing by remember { mutableStateOf(false) }
    var checkingStatus by remember { mutableStateOf(false) }
    var webViewRef by remember { mutableStateOf<WebView?>(null) }
    var webViewGeneration by remember { mutableIntStateOf(0) }
    var autoRecoveryCount by remember { mutableIntStateOf(0) }

    DisposableEffect(webViewGeneration) {
        onDispose {
            val wv = webViewRef
            webViewRef = null
            WebViewCompatHelper.destroyWebViewSafely(
                webView = wv,
                clearCacheOnGo = isLowRamGo
            )
        }
    }

    val safeStartUrl = remember(paymentUrl) {
        val trimmed = paymentUrl.trim()
        if (trimmed.startsWith("https://", ignoreCase = true)) trimmed else ""
    }

    fun checkServerStatus(fromReturnUrl: Boolean) {
        if (invoiceUuidOrRef.isBlank()) {
            if (fromReturnUrl) onReturnBack()
            return
        }
        scope.launch {
            checkingStatus = true
            val (det, err) = engine.fetchMotazrStatus(invoiceUuidOrRef)
            checkingStatus = false
            if (det != null) {
                val st = det.invoice.status.lowercase()
                Toast.makeText(context, "Status Tagihan: ${st.uppercase()}", Toast.LENGTH_SHORT).show()
                if (st == "paid" || fromReturnUrl) {
                    onCompleted(det.invoice)
                }
            } else {
                Toast.makeText(context, err ?: "Gagal memeriksa status tagihan", Toast.LENGTH_SHORT).show()
                if (fromReturnUrl) onReturnBack()
            }
        }
    }

    Column(modifier = Modifier.fillMaxSize()) {
        // Security badge bar
        Surface(
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 1.dp,
            modifier = Modifier.fillMaxWidth()
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 14.dp, vertical = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween
            ) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    modifier = Modifier.weight(1f)
                ) {
                    Surface(color = StatusSuccessBg, shape = RoundedCornerShape(99.dp)) {
                        Icon(
                            Icons.Rounded.Lock,
                            contentDescription = "HTTPS Aman",
                            tint = StatusSuccess,
                            modifier = Modifier.padding(6.dp).size(14.dp)
                        )
                    }
                    Spacer(Modifier.width(8.dp))
                    Column {
                        Text(
                            "Pembayaran Aman Terenkripsi",
                            style = MaterialTheme.typography.labelLarge,
                            fontWeight = FontWeight.Bold,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                        Text(
                            if (invoiceUuidOrRef.isNotBlank()) "Ref: $invoiceUuidOrRef" else "Gerbang Pembayaran Resmi",
                            style = MaterialTheme.typography.labelSmall,
                            color = MaterialTheme.colorScheme.onSurfaceVariant,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                    }
                }
                OutlinedButton(
                    enabled = !checkingStatus,
                    onClick = { webViewRef?.reload() },
                    modifier = Modifier.defaultMinSize(minHeight = 40.dp).testTag("motazr_pay_wv_reload_btn")
                ) {
                    Icon(Icons.Rounded.Refresh, contentDescription = "Muat ulang", modifier = Modifier.size(16.dp))
                }
            }
        }

        if (isPageLoading) {
            LinearProgressIndicator(
                progress = { (loadProgress.coerceIn(5, 100)) / 100f },
                modifier = Modifier.fillMaxWidth().height(3.dp)
            )
        }

        Box(modifier = Modifier.weight(1f).fillMaxWidth()) {
            when {
                safeStartUrl.isBlank() -> {
                    Column(
                        modifier = Modifier.fillMaxSize().padding(24.dp),
                        verticalArrangement = Arrangement.Center,
                        horizontalAlignment = Alignment.CenterHorizontally
                    ) {
                        Icon(Icons.Rounded.WarningAmber, contentDescription = null, tint = StatusError, modifier = Modifier.size(44.dp))
                        Spacer(Modifier.height(10.dp))
                        Text("URL tagihan tidak valid atau tidak menggunakan HTTPS.", fontWeight = FontWeight.Bold)
                        Spacer(Modifier.height(12.dp))
                        Button(onClick = onReturnBack) { Text("Kembali") }
                    }
                }
                webError != null -> {
                    Card(
                        shape = RoundedCornerShape(18.dp),
                        colors = CardDefaults.cardColors(containerColor = StatusErrorBg),
                        modifier = Modifier.align(Alignment.Center).padding(20.dp).fillMaxWidth()
                    ) {
                        Column(Modifier.padding(18.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                            Text("Gagal Memuat Halaman Pembayaran", fontWeight = FontWeight.Bold, color = StatusError)
                            Text(webError ?: "Koneksi terputus.", style = MaterialTheme.typography.bodySmall)
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                Button(
                                    onClick = {
                                        webError = null
                                        isPageLoading = true
                                        autoRecoveryCount = 0
                                        if (webViewRef == null || webViewMissing) {
                                            webViewMissing = false
                                            webViewGeneration += 1
                                        } else {
                                            webViewRef?.loadUrl(safeStartUrl)
                                        }
                                    },
                                    modifier = Modifier.weight(1f).defaultMinSize(minHeight = 48.dp)
                                ) {
                                    Text("Coba Lagi")
                                }
                                OutlinedButton(
                                    onClick = { checkServerStatus(fromReturnUrl = false) },
                                    modifier = Modifier.weight(1f).defaultMinSize(minHeight = 48.dp)
                                ) {
                                    Text("Cek Status")
                                }
                            }
                            if (webViewMissing) {
                                OutlinedButton(
                                    onClick = { WebViewCompatHelper.openWebViewUpdateStore(context) },
                                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp)
                                ) {
                                    Text("Perbarui Komponen Tampilan")
                                }
                            }
                        }
                    }
                }
                else -> {
                    key(webViewGeneration) {
                        AndroidView(
                            modifier = Modifier.fillMaxSize().testTag("motazr_pay_webview"),
                            factory = { ctx ->
                                val created = runCatching {
                                    WebView(ctx).apply {
                                        WebViewCompatHelper.configureSafeWebSettings(this, isLowRamGo)
                                        webChromeClient = object : WebChromeClient() {
                                            override fun onProgressChanged(view: WebView?, newProgress: Int) {
                                                loadProgress = newProgress
                                                isPageLoading = newProgress < 100
                                            }
                                        }
                                        webViewClient = WebViewCompatHelper.createCompatWebViewClient(
                                            onPageStartedCb = { _, _, _ ->
                                                isPageLoading = true
                                                webError = null
                                                webViewMissing = false
                                            },
                                            onPageFinishedCb = { _, _ ->
                                                isPageLoading = false
                                            },
                                            onShouldOverrideUrl = { raw, _ ->
                                                val parsed = runCatching { Uri.parse(raw) }.getOrNull()
                                                if (parsed == null) {
                                                    false
                                                } else {
                                                    val scheme = parsed.scheme?.lowercase().orEmpty()
                                                    val host = parsed.host?.lowercase().orEmpty()
                                                    val path = parsed.path.orEmpty()

                                                    val trusted = engine.webBaseUrl.let { runCatching { Uri.parse(it).host?.lowercase() }.getOrNull() }
                                                    if ((host == trusted || host == ShieldVault.trustedHost().lowercase()) &&
                                                        (path.startsWith(ShieldVault.motazrPayReturnPath()) || path.contains("motazr-pay-return"))
                                                    ) {
                                                        checkServerStatus(fromReturnUrl = true)
                                                        true
                                                    } else if (scheme == "https") {
                                                        false
                                                    } else if (scheme in setOf("gojek", "gopay", "dana", "ovo", "shopeeid", "linkaja")) {
                                                        runCatching { ctx.startActivity(Intent(Intent.ACTION_VIEW, parsed)) }
                                                            .onFailure {
                                                                Toast.makeText(ctx, "Aplikasi dompet digital tidak terpasang di perangkat.", Toast.LENGTH_SHORT).show()
                                                            }
                                                        true
                                                    } else if (scheme == "intent") {
                                                        runCatching {
                                                            val parsedIntent = Intent.parseUri(raw, Intent.URI_INTENT_SCHEME).apply {
                                                                addCategory(Intent.CATEGORY_BROWSABLE)
                                                                component = null
                                                                selector = null
                                                            }
                                                            ctx.startActivity(parsedIntent)
                                                        }.onFailure {
                                                            Toast.makeText(ctx, "Aplikasi dompet digital tidak terpasang di perangkat.", Toast.LENGTH_SHORT).show()
                                                        }
                                                        true
                                                    } else {
                                                        true
                                                    }
                                                }
                                            },
                                            onMainFrameError = { msg ->
                                                isPageLoading = false
                                                webError = msg
                                            },
                                            onSslErrorCb = { handler ->
                                                handler?.cancel()
                                                isPageLoading = false
                                                webError = "Sertifikat SSL tidak valid atau diblokir demi keamanan."
                                            },
                                            onRendererGoneCb = { view ->
                                                if (view != null && webViewRef === view) {
                                                    webViewRef = null
                                                }
                                                WebViewCompatHelper.destroyWebViewSafely(
                                                    webView = view,
                                                    clearCacheOnGo = isLowRamGo
                                                )
                                                Handler(Looper.getMainLooper()).post {
                                                    if (autoRecoveryCount < 2) {
                                                        autoRecoveryCount += 1
                                                        webViewGeneration += 1
                                                    } else {
                                                        isPageLoading = false
                                                        webViewMissing = true
                                                        webError = "Sesi tampilan pembayaran terhenti. Tekan Coba Lagi untuk memuat ulang."
                                                    }
                                                }
                                                true
                                            }
                                        )
                                        loadUrl(safeStartUrl)
                                    }
                                }.getOrNull()

                                if (created != null) {
                                    webViewRef = created
                                    created
                                } else {
                                    Handler(Looper.getMainLooper()).post {
                                        isPageLoading = false
                                        webViewMissing = true
                                        webError = "Komponen tampilan sistem tidak tersedia atau sedang diperbarui."
                                    }
                                    android.view.View(ctx)
                                }
                            },
                            update = { view ->
                                val wv = view as? WebView ?: return@AndroidView
                                if (wv.tag != safeStartUrl && safeStartUrl.isNotBlank()) {
                                    wv.tag = safeStartUrl
                                    runCatching { wv.loadUrl(safeStartUrl) }
                                }
                            }
                        )
                    }
                }
            }
        }

        // Persistent bottom action bar inside screen
        Surface(
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 3.dp,
            modifier = Modifier.fillMaxWidth()
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 14.dp, vertical = 10.dp),
                horizontalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                OutlinedButton(
                    enabled = !checkingStatus,
                    onClick = onReturnBack,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.weight(1f).defaultMinSize(minHeight = 48.dp).testTag("motazr_pay_wv_back_btn")
                ) {
                    Text("Detail Tagihan")
                }
                Button(
                    enabled = !checkingStatus,
                    onClick = { checkServerStatus(fromReturnUrl = false) },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.weight(1.4f).defaultMinSize(minHeight = 48.dp).testTag("motazr_pay_wv_verify_btn")
                ) {
                    if (checkingStatus) {
                        CircularProgressIndicator(Modifier.size(18.dp), color = MaterialTheme.colorScheme.onPrimary, strokeWidth = 2.dp)
                    } else {
                        Icon(Icons.Rounded.CheckCircle, contentDescription = null, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Saya Sudah Bayar", fontWeight = FontWeight.Bold)
                    }
                }
            }
        }
    }
}
