package com.example.ui

import android.annotation.SuppressLint
import android.os.Handler
import android.os.Looper
import android.view.MotionEvent
import android.webkit.WebChromeClient
import android.webkit.WebView
import java.net.URI
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.defaultMinSize
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.LinearProgressIndicator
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
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.example.core.ParsedCustomLink
import com.example.core.RenderedPage
import com.example.core.SkyzzPageLinkParser
import com.example.ui.theme.StatusError
import com.example.ui.theme.StatusErrorBg
import com.example.ui.webview.WebViewCompatHelper
import com.example.ui.webview.isAllowedTurnstileSubframeUrl
import org.json.JSONArray
import org.json.JSONObject

private data class KotlinSpecSection(
    val type: String,
    val title: String,
    val body: String,
    val ctaLabel: String,
    val ctaTarget: String,
    val items: List<String>
)

@Composable
fun KotlinSpecPageRenderer(
    page: RenderedPage,
    onNavigateTarget: (String) -> Unit,
    onRefresh: () -> Unit
) {
    val parsed = remember(page.kotlinSpec, page.name) {
        runCatching {
            val root = JSONObject(page.kotlinSpec.ifBlank { "{}" })
            val title = root.optString("title", page.name).ifBlank { page.name }
            val arr = root.optJSONArray("sections") ?: JSONArray()
            val list = (0 until arr.length()).mapNotNull { idx ->
                val obj = arr.optJSONObject(idx) ?: return@mapNotNull null
                val itemArr = obj.optJSONArray("items") ?: JSONArray()
                val itemsList = (0 until itemArr.length()).map { itemArr.optString(it) }.filter { it.isNotBlank() }
                KotlinSpecSection(
                    type = obj.optString("type", "card").lowercase(),
                    title = obj.optString("title", ""),
                    body = obj.optString("body", ""),
                    ctaLabel = obj.optString("cta_label", ""),
                    ctaTarget = obj.optString("cta_target", ""),
                    items = itemsList
                )
            }
            title to list
        }.getOrElse { page.name to emptyList() }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize().testTag("kotlin_spec_page_${page.pageId}"),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        if (parsed.first.isNotBlank()) {
            item {
                Text(
                    text = parsed.first,
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.ExtraBold
                )
            }
        }

        if (parsed.second.isEmpty()) {
            item {
                Card(shape = RoundedCornerShape(18.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Text(page.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                        Text("Konten halaman belum dikonfigurasi.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                        OutlinedButton(onClick = onRefresh) { Text("Muat Ulang") }
                    }
                }
            }
        } else {
            items(parsed.second) { sec ->
                when (sec.type) {
                    "hero", "banner" -> {
                        Box(
                            modifier = Modifier
                                .fillMaxWidth()
                                .clip(RoundedCornerShape(20.dp))
                                .background(
                                    Brush.linearGradient(
                                        listOf(MaterialTheme.colorScheme.primary, MaterialTheme.colorScheme.secondary)
                                    )
                                )
                                .padding(18.dp)
                        ) {
                            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                if (sec.title.isNotBlank()) {
                                    Text(sec.title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = Color.White)
                                }
                                if (sec.body.isNotBlank()) {
                                    Text(sec.body, style = MaterialTheme.typography.bodyMedium, color = Color.White.copy(alpha = 0.92f))
                                }
                                if (sec.ctaLabel.isNotBlank() && sec.ctaTarget.isNotBlank()) {
                                    Spacer(Modifier.height(4.dp))
                                    OutlinedButton(
                                        onClick = { onNavigateTarget(sec.ctaTarget) },
                                        shape = RoundedCornerShape(12.dp)
                                    ) {
                                        Text(sec.ctaLabel, color = Color.White, fontWeight = FontWeight.Bold)
                                    }
                                }
                            }
                        }
                    }
                    "button", "action" -> {
                        if (sec.ctaLabel.isNotBlank() && sec.ctaTarget.isNotBlank()) {
                            Button(
                                onClick = { onNavigateTarget(sec.ctaTarget) },
                                shape = RoundedCornerShape(14.dp),
                                modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp)
                            ) {
                                Text(sec.ctaLabel, fontWeight = FontWeight.Bold)
                            }
                        }
                    }
                    else -> {
                        Card(
                            shape = RoundedCornerShape(18.dp),
                            colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)
                        ) {
                            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                if (sec.title.isNotBlank()) {
                                    Text(sec.title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                                }
                                if (sec.body.isNotBlank()) {
                                    Text(sec.body, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                }
                                sec.items.forEach { bullet ->
                                    Text("• $bullet", style = MaterialTheme.typography.bodySmall)
                                }
                                if (sec.ctaLabel.isNotBlank() && sec.ctaTarget.isNotBlank()) {
                                    Button(
                                        onClick = { onNavigateTarget(sec.ctaTarget) },
                                        shape = RoundedCornerShape(12.dp),
                                        modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 46.dp)
                                    ) {
                                        Text(sec.ctaLabel, fontWeight = FontWeight.Bold)
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

@SuppressLint("SetJavaScriptEnabled", "ClickableViewAccessibility")
@Composable
fun EmbeddedExternalPageScreen(
    page: RenderedPage,
    baseUrl: String,
    trustedHost: String,
    onOpenCustomLink: (ParsedCustomLink) -> Unit,
    onOpenExternalUrl: (String) -> Unit,
    onPullRefresh: () -> Unit
) {
    val context = LocalContext.current
    val isLowRamGo = remember(context) { WebViewCompatHelper.isLowRamOrGoDevice(context) }
    val safeUrl = remember(page.externalUrl) {
        val u = page.externalUrl.trim()
        if (u.startsWith("https://", ignoreCase = true)) u else ""
    }
    val initialHost = remember(safeUrl) {
        runCatching { URI(safeUrl).host?.lowercase()?.trimEnd('.') }.getOrNull().orEmpty()
    }
    var progress by remember { mutableIntStateOf(15) }
    var loading by remember { mutableStateOf(true) }
    var errorMsg by remember { mutableStateOf<String?>(null) }
    var webViewMissing by remember { mutableStateOf(false) }
    var viewRef by remember { mutableStateOf<WebView?>(null) }
    var webViewGeneration by remember { mutableIntStateOf(0) }
    var autoRecoveryCount by remember { mutableIntStateOf(0) }
    val pullController = remember { PullHoldRefreshController() }
    val actionGuard = rememberUiActionGuard()
    PullHoldTickerEffect(pullController, onPullRefresh)

    DisposableEffect(webViewGeneration) {
        onDispose {
            val wv = viewRef
            viewRef = null
            WebViewCompatHelper.destroyWebViewSafely(
                webView = wv,
                clearCacheOnGo = isLowRamGo
            )
        }
    }

    Column(Modifier.fillMaxSize()) {
        if (loading) {
            LinearProgressIndicator(
                progress = { progress.coerceIn(5, 100) / 100f },
                modifier = Modifier.fillMaxWidth().height(3.dp)
            )
        }
        Box(Modifier.weight(1f).fillMaxWidth()) {
            when {
                safeUrl.isBlank() -> {
                    Card(
                        shape = RoundedCornerShape(18.dp),
                        colors = CardDefaults.cardColors(containerColor = StatusErrorBg),
                        modifier = Modifier.align(Alignment.Center).padding(20.dp).fillMaxWidth()
                    ) {
                        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Text("Tautan halaman tidak valid atau bukan HTTPS.", color = StatusError, fontWeight = FontWeight.Bold)
                            Button(onClick = onPullRefresh) { Text("Muat Ulang") }
                        }
                    }
                }
                errorMsg != null -> {
                    Card(
                        shape = RoundedCornerShape(18.dp),
                        colors = CardDefaults.cardColors(containerColor = StatusErrorBg),
                        modifier = Modifier.align(Alignment.Center).padding(20.dp).fillMaxWidth()
                    ) {
                        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Text("Gagal Memuat Halaman", color = StatusError, fontWeight = FontWeight.Bold)
                            Text(errorMsg!!, style = MaterialTheme.typography.bodySmall)
                            Button(
                                onClick = {
                                    errorMsg = null
                                    loading = true
                                    autoRecoveryCount = 0
                                    if (viewRef == null || webViewMissing) {
                                        webViewMissing = false
                                        webViewGeneration += 1
                                    } else {
                                        viewRef?.loadUrl(safeUrl)
                                    }
                                },
                                modifier = Modifier.defaultMinSize(minHeight = 48.dp)
                            ) { Text("Coba Lagi") }
                            if (webViewMissing) {
                                OutlinedButton(
                                    onClick = { actionGuard.runGuarded { WebViewCompatHelper.openWebViewUpdateStore(context) } },
                                    modifier = Modifier.defaultMinSize(minHeight = 48.dp)
                                ) { Text("Perbarui Komponen Tampilan") }
                            }
                        }
                    }
                }
                else -> {
                    key(webViewGeneration) {
                        AndroidView(
                            modifier = Modifier.fillMaxSize().testTag("external_page_${page.pageId}"),
                            factory = { ctx ->
                                val created = runCatching {
                                    WebView(ctx).apply {
                                        WebViewCompatHelper.configureSafeWebSettings(this, isLowRamGo)
                                        setOnTouchListener { v, ev ->
                                            when (ev.actionMasked) {
                                                MotionEvent.ACTION_DOWN -> {
                                                    pullController.onTouchDown(v.scrollY, ev.y)
                                                }
                                                MotionEvent.ACTION_MOVE -> {
                                                    if (pullController.onTouchMove(v.scrollY, ev.y)) {
                                                        onPullRefresh()
                                                    }
                                                }
                                                MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> {
                                                    pullController.onTouchRelease()
                                                }
                                            }
                                            false
                                        }
                                        webChromeClient = object : WebChromeClient() {
                                            override fun onProgressChanged(view: WebView?, newProgress: Int) {
                                                progress = newProgress
                                                loading = newProgress < 100
                                            }
                                        }
                                        webViewClient = WebViewCompatHelper.createCompatWebViewClient(
                                            onPageStartedCb = { _, _, _ ->
                                                loading = true
                                                errorMsg = null
                                                webViewMissing = false
                                            },
                                            onPageFinishedCb = { _, _ ->
                                                loading = false
                                            },
                                            onShouldOverrideUrl = { url, isMainFrame ->
                                                if (!isMainFrame && isAllowedTurnstileSubframeUrl(url, trustedHost)) {
                                                    false
                                                } else {
                                                    val parsed = SkyzzPageLinkParser.parse(url, baseUrl)
                                                    if (parsed != null) {
                                                        onOpenCustomLink(parsed)
                                                        true
                                                    } else if (url.startsWith("https://", ignoreCase = true)) {
                                                        val targetHost = runCatching { URI(url).host?.lowercase()?.trimEnd('.') }.getOrNull().orEmpty()
                                                        val trusted = trustedHost.lowercase().trimEnd('.')
                                                        if (targetHost.isNotBlank() && (targetHost == trusted || (initialHost.isNotBlank() && targetHost == initialHost))) {
                                                            false
                                                        } else {
                                                            onOpenExternalUrl(url)
                                                            true
                                                        }
                                                    } else if (url.startsWith("mailto:", ignoreCase = true) || url.startsWith("tel:", ignoreCase = true)) {
                                                        onOpenExternalUrl(url)
                                                        true
                                                    } else {
                                                        true
                                                    }
                                                }
                                            },
                                            onMainFrameError = { msg ->
                                                loading = false
                                                errorMsg = msg
                                            },
                                            onSslErrorCb = { handler ->
                                                handler?.cancel()
                                                loading = false
                                                errorMsg = "Sertifikat keamanan halaman tidak valid."
                                            },
                                            onRendererGoneCb = { view ->
                                                if (view != null && viewRef === view) {
                                                    viewRef = null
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
                                                        loading = false
                                                        webViewMissing = true
                                                        errorMsg = "Tampilan halaman terhenti. Tekan Coba Lagi untuk memuat ulang."
                                                    }
                                                }
                                                true
                                            }
                                        )
                                        tag = safeUrl
                                        loadUrl(safeUrl)
                                    }
                                }.getOrNull()

                                if (created != null) {
                                    viewRef = created
                                    created
                                } else {
                                    Handler(Looper.getMainLooper()).post {
                                        loading = false
                                        webViewMissing = true
                                        errorMsg = "Komponen tampilan sistem tidak tersedia atau sedang diperbarui."
                                    }
                                    android.view.View(ctx)
                                }
                            },
                            update = { view ->
                                val wv = view as? WebView ?: return@AndroidView
                                if (wv.tag != safeUrl && safeUrl.isNotBlank()) {
                                    wv.tag = safeUrl
                                    runCatching { wv.loadUrl(safeUrl) }
                                }
                            }
                        )
                    }
                }
            }
            PullHoldRefreshOverlay(
                controller = pullController,
                modifier = Modifier.align(Alignment.TopCenter)
            )
        }
    }
}
