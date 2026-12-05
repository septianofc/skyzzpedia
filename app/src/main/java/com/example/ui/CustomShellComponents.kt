package com.example.ui

import android.annotation.SuppressLint
import android.content.Context
import android.hardware.biometrics.BiometricPrompt
import android.net.Uri
import android.os.Build
import android.os.CancellationSignal
import android.webkit.JavascriptInterface
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccountCircle
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Info
import androidx.compose.material.icons.filled.List
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Star
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import com.example.core.CustomPageDoc
import com.example.core.NavTab
import com.example.ui.theme.SkyzzBlue
import com.example.ui.theme.SkyzzCobalt
import com.example.ui.theme.SkyzzOrange
import com.example.ui.theme.StatusError

/**
 * Tiny vector QRIS icon drawn via Compose Canvas (avoids importing heavy material-icons-extended!).
 */
@Composable
fun QrisGlyph(tint: Color, modifier: Modifier = Modifier) {
    Canvas(modifier = modifier) {
        val u = size.minDimension / 12f
        val stroke = Stroke(width = u * 1.1f)
        drawRoundRect(tint, Offset(u, u), Size(u * 4f, u * 4f), CornerRadius(u * 0.8f), style = stroke)
        drawRoundRect(tint, Offset(u * 7f, u), Size(u * 4f, u * 4f), CornerRadius(u * 0.8f), style = stroke)
        drawRoundRect(tint, Offset(u, u * 7f), Size(u * 4f, u * 4f), CornerRadius(u * 0.8f), style = stroke)
        drawRect(tint, Offset(u * 2.3f, u * 2.3f), Size(u * 1.4f, u * 1.4f))
        drawRect(tint, Offset(u * 8.3f, u * 2.3f), Size(u * 1.4f, u * 1.4f))
        drawRect(tint, Offset(u * 2.3f, u * 8.3f), Size(u * 1.4f, u * 1.4f))
        drawRect(tint, Offset(u * 7f, u * 7f), Size(u * 1.8f, u * 1.8f))
        drawRect(tint, Offset(u * 9.5f, u * 9.5f), Size(u * 1.8f, u * 1.8f))
        drawRect(tint, Offset(u * 9.5f, u * 7f), Size(u * 1.5f, u * 1.5f))
    }
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
fun LightweightBottomNavBar(
    tabs: List<NavTab>,
    activePageId: String,
    onSelectTab: (NavTab) -> Unit,
    onLongPressConfig: () -> Unit
) {
    Box(modifier = Modifier.fillMaxWidth()) {
        Surface(
            modifier = Modifier
                .fillMaxWidth()
                .align(Alignment.BottomCenter)
                .shadow(10.dp, RoundedCornerShape(topStart = 22.dp, topEnd = 22.dp)),
            shape = RoundedCornerShape(topStart = 22.dp, topEnd = 22.dp),
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 4.dp
        ) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .navigationBarsPadding()
                    .padding(horizontal = 6.dp, vertical = 7.dp),
                horizontalArrangement = Arrangement.SpaceAround,
                verticalAlignment = Alignment.CenterVertically
            ) {
                tabs.forEach { tab ->
                    val isCenter = tab.position == "center" || tab.shape == "circle_elevated"
                    val selected = activePageId == tab.target

                    if (isCenter) {
                        Column(
                            modifier = Modifier
                                .width(68.dp)
                                .height(46.dp)
                                .clickable { onSelectTab(tab) }
                                .testTag("nav_${tab.id}"),
                            horizontalAlignment = Alignment.CenterHorizontally,
                            verticalArrangement = Arrangement.Bottom
                        ) {
                            Text(
                                text = tab.label,
                                style = MaterialTheme.typography.labelSmall,
                                fontWeight = FontWeight.Bold,
                                color = if (selected) MaterialTheme.colorScheme.secondary else MaterialTheme.colorScheme.primary,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                        }
                    } else {
                        val tint = if (selected) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant
                        val icon = when (tab.iconName.lowercase()) {
                            "home" -> Icons.Filled.Home
                            "history", "receipt_long" -> Icons.Filled.List
                            "recap", "bar_chart" -> Icons.Filled.Star
                            "profile", "person" -> Icons.Filled.AccountCircle
                            else -> Icons.Filled.Info
                        }
                        Column(
                            modifier = Modifier
                                .clip(RoundedCornerShape(12.dp))
                                .combinedClickable(
                                    onClick = { onSelectTab(tab) },
                                    onLongClick = onLongPressConfig
                                )
                                .padding(horizontal = 10.dp, vertical = 4.dp)
                                .testTag("nav_${tab.id}"),
                            horizontalAlignment = Alignment.CenterHorizontally
                        ) {
                            Box(
                                modifier = Modifier
                                    .clip(RoundedCornerShape(10.dp))
                                    .background(if (selected) MaterialTheme.colorScheme.primaryContainer else Color.Transparent)
                                    .padding(horizontal = 11.dp, vertical = 3.dp)
                            ) {
                                Icon(icon, contentDescription = tab.label, tint = tint, modifier = Modifier.size(21.dp))
                            }
                            Spacer(Modifier.height(2.dp))
                            Text(
                                text = tab.label,
                                style = MaterialTheme.typography.labelSmall,
                                fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
                                color = tint,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                        }
                    }
                }
            }
        }

        val centerTab = tabs.firstOrNull { it.position == "center" || it.shape == "circle_elevated" }
        if (centerTab != null) {
            val active = activePageId == centerTab.target
            Box(
                modifier = Modifier
                    .align(Alignment.TopCenter)
                    .offset(y = (-22).dp)
                    .size(60.dp)
                    .shadow(12.dp, CircleShape)
                    .clip(CircleShape)
                    .background(MaterialTheme.colorScheme.surface)
                    .padding(4.dp)
                    .clip(CircleShape)
                    .background(
                        Brush.linearGradient(
                            if (active) listOf(SkyzzOrange, Color(0xFFFF8F00)) else listOf(SkyzzBlue, SkyzzCobalt)
                        )
                    )
                    .border(2.dp, Color.White.copy(alpha = 0.75f), CircleShape)
                    .clickable { onSelectTab(centerTab) }
                    .testTag("nav_center_qris_button"),
                contentAlignment = Alignment.Center
            ) {
                QrisGlyph(tint = Color.White, modifier = Modifier.size(26.dp))
            }
        }
    }
}

interface SkyzzBridgeCallbacks {
    fun onOpenPage(pageId: String, paramsJson: String)
    fun onSwitchTab(tabTarget: String)
    fun onGoBack()
    fun onApiRequest(method: String, path: String, bodyJson: String, callbackName: String)
    fun onPickProof(topupId: Long, callbackName: String)
    fun onCopyText(text: String)
    fun onShareText(title: String, text: String)
    fun onOpenExternalUrl(url: String)
    fun onOpenServerConfig()
    fun onOpenPinSetup()
    fun onRefreshConfig()
    fun onLogout()
    fun onShowToast(message: String)
    fun onHandleDeeplink(uri: Uri)
}

@SuppressLint("SetJavaScriptEnabled")
@Composable
fun FullCustomWebView(
    doc: CustomPageDoc,
    paramsJson: String,
    baseUrl: String,
    callbacks: SkyzzBridgeCallbacks,
    onWebViewReady: (WebView) -> Unit,
    modifier: Modifier = Modifier
) {
    var progress by remember { mutableIntStateOf(100) }
    val safeParams = paramsJson.ifBlank { "{}" }

    val fullHtml = remember(doc.pageId, doc.cacheId, doc.unifiedCode, safeParams) {
        """
        <!doctype html>
        <html lang="id">
        <head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0,user-scalable=no">
          <script>
            window.SKYZZ_PARAMS = $safeParams;
            window.SkyzzBridge = window.Skyzz;
            window.Android = window.Skyzz;
          </script>
        </head>
        <body>${doc.unifiedCode}</body>
        </html>
        """.trimIndent()
    }

    Box(modifier = modifier.fillMaxSize()) {
        AndroidView(
            modifier = Modifier.fillMaxSize().testTag("full_custom_webview"),
            factory = { ctx ->
                WebView(ctx).apply {
                    settings.apply {
                        javaScriptEnabled = true
                        domStorageEnabled = true
                        cacheMode = WebSettings.LOAD_DEFAULT
                        allowFileAccess = false
                        allowContentAccess = false
                    }
                    val jsBridge = object {
                        @JavascriptInterface fun openPage(pageId: String, params: String = "{}") { post { callbacks.onOpenPage(pageId, params) } }
                        @JavascriptInterface fun openCustomPage(pageId: String) { post { callbacks.onOpenPage(pageId, "{}") } }
                        @JavascriptInterface fun openCategory(categoryId: Int) { post { callbacks.onOpenPage("produk", """{"category_id":$categoryId}""") } }
                        @JavascriptInterface fun openTopup() { post { callbacks.onOpenPage("topup", "{}") } }
                        @JavascriptInterface fun openQris() { post { callbacks.onSwitchTab("qris") } }
                        @JavascriptInterface fun openHistory() { post { callbacks.onSwitchTab("riwayat") } }
                        @JavascriptInterface fun openLogin() { post { callbacks.onOpenPage("login", "{}") } }
                        @JavascriptInterface fun switchTab(target: String) { post { callbacks.onSwitchTab(target) } }
                        @JavascriptInterface fun goBack() { post { callbacks.onGoBack() } }
                        @JavascriptInterface fun api(method: String, path: String, bodyJson: String, cb: String) { post { callbacks.onApiRequest(method, path, bodyJson, cb) } }
                        @JavascriptInterface fun pickProof(topupId: Long, cb: String) { post { callbacks.onPickProof(topupId, cb) } }
                        @JavascriptInterface fun copy(text: String) { post { callbacks.onCopyText(text) } }
                        @JavascriptInterface fun share(title: String, text: String) { post { callbacks.onShareText(title, text) } }
                        @JavascriptInterface fun openExternalUrl(url: String) { post { callbacks.onOpenExternalUrl(url) } }
                        @JavascriptInterface fun openServerConfig() { post { callbacks.onOpenServerConfig() } }
                        @JavascriptInterface fun openPinSetup() { post { callbacks.onOpenPinSetup() } }
                        @JavascriptInterface fun refreshConfig() { post { callbacks.onRefreshConfig() } }
                        @JavascriptInterface fun logout() { post { callbacks.onLogout() } }
                        @JavascriptInterface fun showToast(msg: String) { post { callbacks.onShowToast(msg) } }
                    }
                    addJavascriptInterface(jsBridge, "Skyzz")
                    addJavascriptInterface(jsBridge, "SkyzzBridge")

                    webChromeClient = object : WebChromeClient() {
                        override fun onProgressChanged(view: WebView?, newProgress: Int) {
                            progress = newProgress
                        }
                    }
                    webViewClient = object : WebViewClient() {
                        override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                            val uri = request?.url ?: return false
                            val scheme = uri.scheme?.lowercase() ?: return false
                            if (scheme == "skyzzpedia") {
                                callbacks.onHandleDeeplink(uri)
                                return true
                            }
                            if (scheme == "tel" || scheme == "mailto" || uri.host?.contains("wa.me") == true) {
                                callbacks.onOpenExternalUrl(uri.toString())
                                return true
                            }
                            return false
                        }
                    }
                    onWebViewReady(this)
                    tag = doc.pageId + ":" + doc.cacheId + ":" + safeParams
                    loadDataWithBaseURL(baseUrl, fullHtml, "text/html", "UTF-8", null)
                }
            },
            update = { wv ->
                val sig = doc.pageId + ":" + doc.cacheId + ":" + safeParams
                if (wv.tag != sig) {
                    wv.tag = sig
                    wv.loadDataWithBaseURL(baseUrl, fullHtml, "text/html", "UTF-8", null)
                }
            }
        )

        if (progress in 1..99) {
            LinearProgressIndicator(
                progress = { progress / 100f },
                modifier = Modifier.fillMaxWidth().height(3.dp).align(Alignment.TopCenter),
                color = MaterialTheme.colorScheme.secondary
            )
        }
    }
}

@Composable
fun ServerConfigDialog(
    currentUrl: String,
    isLive: Boolean,
    cacheId: String,
    onDismiss: () -> Unit,
    onSave: (String) -> Unit,
    onClearCache: () -> Unit
) {
    var url by remember { mutableStateOf(currentUrl) }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Server Hosting JSON API") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(
                    text = if (isLive) "Status: Terhubung (Live JSON)" else "Status: Mode Offline / Cache Lokal",
                    style = MaterialTheme.typography.labelLarge,
                    color = MaterialTheme.colorScheme.primary
                )
                OutlinedTextField(
                    value = url,
                    onValueChange = { url = it },
                    label = { Text("Base URL API (/api/v1)") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth().testTag("server_url_input")
                )
                Text("Cache-ID: $cacheId", style = MaterialTheme.typography.labelSmall)
                OutlinedButton(onClick = onClearCache, modifier = Modifier.fillMaxWidth()) {
                    Text("Bersihkan Cache Custom Halaman")
                }
            }
        },
        confirmButton = {
            Button(onClick = { onSave(url) }, modifier = Modifier.testTag("server_url_save_btn")) {
                Text("Simpan & Muat Ulang")
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) { Text("Tutup") }
        }
    )
}

@Composable
fun PinSecurityDialog(
    hasPin: Boolean,
    biometricEnabled: Boolean,
    onDismiss: () -> Unit,
    onSavePin: (String) -> Unit,
    onToggleBiometric: (Boolean) -> Unit
) {
    var pin by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Keamanan PIN & Biometrik") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text("Kunci Biometrik", fontWeight = FontWeight.SemiBold)
                    Switch(checked = biometricEnabled, onCheckedChange = onToggleBiometric)
                }
                OutlinedTextField(
                    value = pin,
                    onValueChange = { if (it.length <= 6) pin = it.filter(Char::isDigit) },
                    label = { Text("PIN Aplikasi 6 Digit") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword),
                    visualTransformation = PasswordVisualTransformation(),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                if (hasPin) {
                    OutlinedButton(onClick = { onSavePin(""); onDismiss() }, modifier = Modifier.fillMaxWidth()) {
                        Text("Nonaktifkan PIN Aplikasi")
                    }
                }
            }
        },
        confirmButton = {
            Button(onClick = { if (pin.length == 6) { onSavePin(pin); onDismiss() } }, enabled = pin.length == 6) {
                Text("Simpan PIN")
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) { Text("Tutup") }
        }
    )
}

@Composable
fun AppPinLockScreen(
    biometricEnabled: Boolean,
    onVerifyPin: (String) -> Boolean,
    onBiometricUnlocked: () -> Unit
) {
    val ctx = LocalContext.current
    var pin by remember { mutableStateOf("") }
    var err by remember { mutableStateOf<String?>(null) }

    Surface(modifier = Modifier.fillMaxSize(), color = MaterialTheme.colorScheme.background) {
        Column(
            modifier = Modifier.fillMaxSize().padding(28.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.Center
        ) {
            Icon(Icons.Filled.Lock, contentDescription = "Kunci Aplikasi", tint = MaterialTheme.colorScheme.primary, modifier = Modifier.size(44.dp))
            Spacer(Modifier.height(12.dp))
            Text("Buka Skyzz Pedia", style = MaterialTheme.typography.headlineSmall)
            Spacer(Modifier.height(16.dp))
            OutlinedTextField(
                value = pin,
                onValueChange = {
                    val digits = it.filter(Char::isDigit).take(6)
                    pin = digits
                    err = null
                    if (digits.length == 6 && !onVerifyPin(digits)) {
                        err = "PIN salah, coba lagi"
                        pin = ""
                    }
                },
                label = { Text("Masukkan 6 Digit PIN") },
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword),
                visualTransformation = PasswordVisualTransformation(),
                singleLine = true,
                modifier = Modifier.fillMaxWidth()
            )
            if (err != null) {
                Spacer(Modifier.height(8.dp))
                Text(err!!, color = StatusError, fontSize = 13.sp)
            }
            if (biometricEnabled && Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                Spacer(Modifier.height(14.dp))
                OutlinedButton(onClick = { launchBiometric(ctx, onBiometricUnlocked) { err = it } }) {
                    Text("Buka dengan Sidik Jari / Biometrik")
                }
            }
        }
    }
}

private fun launchBiometric(context: Context, onSuccess: () -> Unit, onError: (String) -> Unit) {
    if (Build.VERSION.SDK_INT < Build.VERSION_CODES.P) return
    runCatching {
        val prompt = BiometricPrompt.Builder(context)
            .setTitle("Buka Skyzz Pedia")
            .setSubtitle("Verifikasi biometrik untuk melanjutkan")
            .setNegativeButton("Gunakan PIN", context.mainExecutor) { _, _ -> }
            .build()
        prompt.authenticate(
            CancellationSignal(),
            context.mainExecutor,
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult?) = onSuccess()
                override fun onAuthenticationError(errorCode: Int, errString: CharSequence?) = onError(errString?.toString() ?: "Dibatalkan")
            }
        )
    }.onFailure { onError("Biometrik tidak tersedia") }
}
