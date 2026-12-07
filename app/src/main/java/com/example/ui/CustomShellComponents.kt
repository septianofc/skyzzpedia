package com.example.ui

import android.annotation.SuppressLint
import android.graphics.Bitmap
import android.webkit.JavascriptInterface
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.defaultMinSize
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Home
import androidx.compose.material.icons.rounded.Info
import androidx.compose.material.icons.rounded.List
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.Person
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.Settings
import androidx.compose.material.icons.rounded.ShoppingCart
import androidx.compose.material.icons.rounded.Star
import androidx.compose.material.icons.rounded.Warning
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import com.example.R
import com.example.core.ConnectionError
import com.example.core.NavItemConfig
import com.example.core.SkyzzEngine
import com.example.core.VersionControlConfig
import com.example.ui.theme.parseHexColor
import org.json.JSONObject

/**
 * Animated Material 3 Boot Loading Skeleton (displayed during strict online health + config fetch).
 */
@Composable
fun BootSkeletonScreen(statusMessage: String) {
    val pulse = rememberInfiniteTransition(label = "skeleton_pulse")
    val alpha by pulse.animateFloat(
        initialValue = 0.35f,
        targetValue = 0.85f,
        animationSpec = infiniteRepeatable(tween(850), RepeatMode.Reverse),
        label = "pulse_alpha"
    )
    val shimmerColor = MaterialTheme.colorScheme.surfaceVariant

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(20.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Spacer(Modifier.height(16.dp))
        Row(
            modifier = Modifier.fillMaxWidth().widthIn(max = 600.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            Surface(
                shape = RoundedCornerShape(14.dp),
                color = Color(0xFFFDFDFD),
                tonalElevation = 2.dp,
                modifier = Modifier.size(48.dp)
            ) {
                Image(
                    painter = painterResource(R.drawable.logo_skyzz_pedia),
                    contentDescription = "Logo Skyzz Pedia",
                    contentScale = ContentScale.Fit,
                    modifier = Modifier.padding(6.dp)
                )
            }
            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = "Skyzz Pedia",
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.ExtraBold
                )
                Text(
                    text = statusMessage,
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.primary
                )
            }
            CircularProgressIndicator(
                modifier = Modifier.size(22.dp),
                strokeWidth = 2.5.dp,
                color = MaterialTheme.colorScheme.primary
            )
        }

        Spacer(Modifier.height(22.dp))
        // Hero wallet card skeleton
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .widthIn(max = 600.dp)
                .height(144.dp)
                .alpha(alpha)
                .clip(RoundedCornerShape(22.dp))
                .background(shimmerColor)
        )
        Spacer(Modifier.height(16.dp))
        // Quick menu grid skeleton
        Row(
            modifier = Modifier.fillMaxWidth().widthIn(max = 600.dp),
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            repeat(4) {
                Box(
                    modifier = Modifier
                        .weight(1f)
                        .height(74.dp)
                        .alpha(alpha)
                        .clip(RoundedCornerShape(16.dp))
                        .background(shimmerColor)
                )
            }
        }
        Spacer(Modifier.height(18.dp))
        repeat(3) {
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .widthIn(max = 600.dp)
                    .height(66.dp)
                    .padding(vertical = 5.dp)
                    .alpha(alpha)
                    .clip(RoundedCornerShape(16.dp))
                    .background(shimmerColor)
            )
        }
    }
}

/**
 * Professional Strict Online Connection Error Screen with exact Section C messages and Coba Lagi button.
 */
@Composable
fun ConnectionErrorScreen(
    error: ConnectionError,
    isRetrying: Boolean,
    onRetry: () -> Unit
) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(24.dp),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(24.dp),
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 2.dp,
            shadowElevation = 4.dp,
            modifier = Modifier.fillMaxWidth().widthIn(max = 460.dp)
        ) {
            Column(
                modifier = Modifier.padding(26.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Box(
                    modifier = Modifier
                        .size(76.dp)
                        .clip(CircleShape)
                        .background(MaterialTheme.colorScheme.errorContainer.copy(alpha = 0.35f)),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        imageVector = Icons.Rounded.Warning,
                        contentDescription = error.title,
                        tint = MaterialTheme.colorScheme.error,
                        modifier = Modifier.size(38.dp)
                    )
                }
                Spacer(Modifier.height(18.dp))
                Text(
                    text = error.title,
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.Bold,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.testTag("connection_error_title")
                )
                Spacer(Modifier.height(8.dp))
                Text(
                    text = error.detail,
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    textAlign = TextAlign.Center
                )
                Spacer(Modifier.height(12.dp))
                Surface(
                    shape = RoundedCornerShape(99.dp),
                    color = MaterialTheme.colorScheme.surfaceVariant
                ) {
                    Text(
                        text = "Kode: ${error.code}",
                        style = MaterialTheme.typography.labelSmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                        modifier = Modifier.padding(horizontal = 12.dp, vertical = 4.dp)
                    )
                }
                Spacer(Modifier.height(22.dp))
                Button(
                    onClick = onRetry,
                    enabled = !isRetrying,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier
                        .fillMaxWidth()
                        .defaultMinSize(minHeight = 52.dp)
                        .testTag("retry_connection_button")
                ) {
                    if (isRetrying) {
                        CircularProgressIndicator(
                            modifier = Modifier.size(20.dp),
                            strokeWidth = 2.dp,
                            color = MaterialTheme.colorScheme.onPrimary
                        )
                        Spacer(Modifier.width(10.dp))
                        Text("Menghubungkan...")
                    } else {
                        Icon(Icons.Rounded.Refresh, contentDescription = null)
                        Spacer(Modifier.width(8.dp))
                        Text("Coba Lagi", fontWeight = FontWeight.Bold)
                    }
                }
            }
        }
    }
}

@Composable
fun MaintenanceScreen(message: String, onRetry: () -> Unit) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .padding(24.dp),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(24.dp),
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 2.dp,
            modifier = Modifier.fillMaxWidth().widthIn(max = 460.dp)
        ) {
            Column(
                modifier = Modifier.padding(26.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Image(
                    painter = painterResource(R.drawable.logo_skyzz_pedia),
                    contentDescription = "Skyzz Pedia",
                    modifier = Modifier.size(64.dp)
                )
                Spacer(Modifier.height(16.dp))
                Text("Pemeliharaan Sistem", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                Spacer(Modifier.height(8.dp))
                Text(
                    text = message.ifBlank { "Server Skyzz Pedia sedang dalam pemeliharaan berkala." },
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    textAlign = TextAlign.Center
                )
                Spacer(Modifier.height(20.dp))
                Button(
                    onClick = onRetry,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 50.dp).testTag("maintenance_retry_button")
                ) {
                    Text("Periksa Lagi")
                }
            }
        }
    }
}

@Composable
fun ForceUpdateScreen(version: VersionControlConfig, onOpenUrl: (String) -> Unit) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .padding(24.dp),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(24.dp),
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 2.dp,
            modifier = Modifier.fillMaxWidth().widthIn(max = 460.dp)
        ) {
            Column(
                modifier = Modifier.padding(26.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Image(
                    painter = painterResource(R.drawable.logo_skyzz_pedia),
                    contentDescription = "Skyzz Pedia",
                    modifier = Modifier.size(64.dp)
                )
                Spacer(Modifier.height(14.dp))
                Text("Pembaruan Wajib (${version.latestVersion})", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, textAlign = TextAlign.Center)
                Spacer(Modifier.height(8.dp))
                Text(version.message, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
                if (version.changelog.isNotEmpty()) {
                    Spacer(Modifier.height(12.dp))
                    Column(modifier = Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        version.changelog.forEach { item ->
                            Text("• $item", style = MaterialTheme.typography.bodySmall)
                        }
                    }
                }
                Spacer(Modifier.height(20.dp))
                val targetUrl = version.playStoreUrl.ifBlank { version.downloadUrl }
                Button(
                    onClick = { onOpenUrl(targetUrl) },
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 52.dp).testTag("force_update_button")
                ) {
                    Text("Perbarui Aplikasi Sekarang", fontWeight = FontWeight.Bold)
                }
            }
        }
    }
}

/**
 * Dynamic Server-Driven Bottom Navigation Bar with Floating Elevated Circular Center Button (QRIS).
 */
@Composable
fun DynamicBottomBar(
    items: List<NavItemConfig>,
    activeNavKey: String,
    engine: SkyzzEngine,
    onSelect: (NavItemConfig) -> Unit
) {
    if (items.isEmpty()) return
    Box(
        modifier = Modifier.fillMaxWidth(),
        contentAlignment = Alignment.BottomCenter
    ) {
        Surface(
            color = MaterialTheme.colorScheme.surface,
            tonalElevation = 6.dp,
            shadowElevation = 10.dp,
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .fillMaxWidth()
        ) {
            Spacer(
                modifier = Modifier
                    .fillMaxWidth()
                    .navigationBarsPadding()
                    .height(64.dp)
            )
        }

        Row(
            modifier = Modifier
                .align(Alignment.BottomCenter)
                .fillMaxWidth()
                .navigationBarsPadding()
                .padding(horizontal = 6.dp),
            horizontalArrangement = Arrangement.SpaceAround,
            verticalAlignment = Alignment.Bottom
        ) {
            items.forEach { item ->
                val isSelected = item.navKey == activeNavKey
                val isCenterCircle = item.position == "center" || item.shape == "circle_elevated"
                val activeTint = parseHexColor(item.activeColor, MaterialTheme.colorScheme.primary)
                val inactiveTint = parseHexColor(item.inactiveColor, MaterialTheme.colorScheme.onSurfaceVariant)

                if (isCenterCircle) {
                    Column(
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.Bottom,
                        modifier = Modifier
                            .weight(1f)
                            .defaultMinSize(minWidth = 60.dp, minHeight = 76.dp)
                            .clickable { onSelect(item) }
                            .padding(top = 2.dp, bottom = 6.dp)
                            .testTag("nav_item_${item.navKey}")
                    ) {
                        Box(
                            modifier = Modifier
                                .size(54.dp)
                                .shadow(8.dp, CircleShape)
                                .clip(CircleShape)
                                .background(
                                    Brush.linearGradient(
                                        listOf(activeTint, MaterialTheme.colorScheme.secondary)
                                    )
                                )
                                .border(3.dp, MaterialTheme.colorScheme.surface, CircleShape),
                            contentAlignment = Alignment.Center
                        ) {
                            DynamicNavIcon(
                                iconName = item.iconName,
                                iconUrl = item.iconUrl,
                                tint = Color.White,
                                size = 25.dp,
                                engine = engine,
                                contentDescription = item.label
                            )
                        }
                        Spacer(Modifier.height(3.dp))
                        Text(
                            text = item.label,
                            fontSize = 10.sp,
                            fontWeight = if (isSelected) FontWeight.Bold else FontWeight.SemiBold,
                            color = if (isSelected) activeTint else inactiveTint,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                    }
                } else {
                    Column(
                        horizontalAlignment = Alignment.CenterHorizontally,
                        verticalArrangement = Arrangement.Center,
                        modifier = Modifier
                            .weight(1f)
                            .height(64.dp)
                            .defaultMinSize(minHeight = 52.dp)
                            .clip(RoundedCornerShape(14.dp))
                            .clickable { onSelect(item) }
                            .padding(vertical = 4.dp)
                            .testTag("nav_item_${item.navKey}")
                    ) {
                        DynamicNavIcon(
                            iconName = item.iconName,
                            iconUrl = item.iconUrl,
                            tint = if (isSelected) activeTint else inactiveTint,
                            size = 22.dp,
                            engine = engine,
                            contentDescription = item.label
                        )
                        Spacer(Modifier.height(3.dp))
                        Text(
                            text = item.label,
                            fontSize = 11.sp,
                            fontWeight = if (isSelected) FontWeight.Bold else FontWeight.Medium,
                            color = if (isSelected) activeTint else inactiveTint,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun DynamicNavIcon(
    iconName: String,
    iconUrl: String?,
    tint: Color,
    size: Dp,
    engine: SkyzzEngine,
    contentDescription: String
) {
    var remoteBitmap by remember(iconUrl) { mutableStateOf<Bitmap?>(null) }
    LaunchedEffect(iconUrl) {
        if (!iconUrl.isNullOrBlank()) {
            remoteBitmap = engine.loadNavIconBitmap(iconUrl)
        }
    }
    val bmp = remoteBitmap
    if (bmp != null) {
        Image(
            bitmap = bmp.asImageBitmap(),
            contentDescription = contentDescription,
            modifier = Modifier.size(size),
            contentScale = ContentScale.Fit
        )
        return
    }
    val lower = iconName.lowercase()
    when {
        lower.contains("qr") || lower.contains("scan") -> QrisVectorIcon(tint = tint, size = size)
        lower.contains("chart") || lower.contains("rekap") || lower.contains("recap") -> ChartVectorIcon(tint = tint, size = size)
        lower.contains("clock") || lower.contains("history") || lower.contains("list") -> Icon(Icons.Rounded.List, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("user") || lower.contains("person") || lower.contains("profil") -> Icon(Icons.Rounded.Person, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("bell") || lower.contains("notif") -> Icon(Icons.Rounded.Notifications, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("cart") || lower.contains("shop") || lower.contains("store") -> Icon(Icons.Rounded.ShoppingCart, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("star") || lower.contains("poin") -> Icon(Icons.Rounded.Star, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("gear") || lower.contains("setting") -> Icon(Icons.Rounded.Settings, contentDescription, tint = tint, modifier = Modifier.size(size))
        lower.contains("info") -> Icon(Icons.Rounded.Info, contentDescription, tint = tint, modifier = Modifier.size(size))
        else -> Icon(Icons.Rounded.Home, contentDescription, tint = tint, modifier = Modifier.size(size))
    }
}

@Composable
private fun QrisVectorIcon(tint: Color, size: Dp) {
    Canvas(modifier = Modifier.size(size)) {
        val w = this.size.width
        val h = this.size.height
        val s = w * 0.1f
        val box = w * 0.34f
        val stroke = Stroke(width = s)
        // Top-left, Top-right, Bottom-left QR finder squares
        drawRoundRect(tint, Offset(s, s), Size(box, box), CornerRadius(3f, 3f), style = stroke)
        drawRoundRect(tint, Offset(w - box - s, s), Size(box, box), CornerRadius(3f, 3f), style = stroke)
        drawRoundRect(tint, Offset(s, h - box - s), Size(box, box), CornerRadius(3f, 3f), style = stroke)
        // Bottom-right data dots
        drawRect(tint, Offset(w * 0.58f, h * 0.58f), Size(w * 0.14f, h * 0.14f))
        drawRect(tint, Offset(w * 0.76f, h * 0.76f), Size(w * 0.14f, h * 0.14f))
        drawRect(tint, Offset(w * 0.76f, h * 0.58f), Size(w * 0.14f, h * 0.12f))
    }
}

@Composable
private fun ChartVectorIcon(tint: Color, size: Dp) {
    Canvas(modifier = Modifier.size(size)) {
        val w = this.size.width
        val h = this.size.height
        val barW = w * 0.2f
        val r = CornerRadius(4f, 4f)
        drawRoundRect(tint, Offset(w * 0.1f, h * 0.52f), Size(barW, h * 0.38f), r)
        drawRoundRect(tint, Offset(w * 0.4f, h * 0.22f), Size(barW, h * 0.68f), r)
        drawRoundRect(tint, Offset(w * 0.7f, h * 0.38f), Size(barW, h * 0.52f), r)
    }
}

/**
 * Full Custom Page WebView with Safe Scoped Skyzz JavaScript Bridge.
 * Zero Deep Link execution. Only internal page navigation & https/mailto/tel external intents.
 */
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun FullCustomWebView(
    html: String,
    baseUrl: String,
    pageParamsJson: String,
    bridgeActions: SkyzzJsBridgeActions,
    onWebViewReady: (WebView) -> Unit
) {
    val wrappedHtml = remember(html, pageParamsJson) {
        val safeParams = if (pageParamsJson.isBlank()) "{}" else pageParamsJson
        val initScript = "<script>window.SKYZZ_PARAMS=$safeParams;</script>"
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
                    mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
                    useWideViewPort = true
                    loadWithOverviewMode = true
                }
                webChromeClient = WebChromeClient()
                webViewClient = object : WebViewClient() {
                    override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                        val url = request?.url?.toString() ?: return false
                        if (url.startsWith(baseUrl)) {
                            when {
                                url.contains("/kustom/") -> {
                                    val pageId = url.substringAfter("/kustom/").substringBefore("?").substringBefore("/")
                                    if (pageId.isNotBlank()) {
                                        bridgeActions.onOpenPage(pageId, "{}")
                                        return true
                                    }
                                }
                                url.contains("/daget/") -> {
                                    val code = url.substringAfter("/daget/").substringBefore("?").substringBefore("/")
                                    if (code.isNotBlank()) {
                                        bridgeActions.onOpenDaget(code)
                                        return true
                                    }
                                }
                                url.contains("/open/") -> {
                                    val alias = url.substringAfter("/open/").substringBefore("?").substringBefore("/")
                                    if (alias.isNotBlank()) {
                                        bridgeActions.onOpenNative("deeplink", alias)
                                        return true
                                    }
                                }
                            }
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

/**
 * 6-Digit PIN & Biometric Lock Screen.
 */
@Composable
fun PinLockScreen(
    title: String,
    subtitle: String,
    errorText: String?,
    showBiometric: Boolean,
    onBiometricClick: () -> Unit,
    onPinComplete: (String) -> Unit
) {
    var pin by remember { mutableStateOf("") }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(MaterialTheme.colorScheme.background)
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Icon(
            Icons.Rounded.Lock,
            contentDescription = title,
            tint = MaterialTheme.colorScheme.primary,
            modifier = Modifier.size(44.dp)
        )
        Spacer(Modifier.height(12.dp))
        Text(title, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        Spacer(Modifier.height(4.dp))
        Text(subtitle, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
        Spacer(Modifier.height(22.dp))

        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            repeat(6) { idx ->
                val filled = idx < pin.length
                Box(
                    modifier = Modifier
                        .size(16.dp)
                        .clip(CircleShape)
                        .background(if (filled) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.surfaceVariant)
                )
            }
        }
        if (!errorText.isNullOrBlank()) {
            Spacer(Modifier.height(10.dp))
            Text(errorText, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
        }
        Spacer(Modifier.height(28.dp))

        val rows = listOf(listOf("1", "2", "3"), listOf("4", "5", "6"), listOf("7", "8", "9"), listOf("C", "0", "⌫"))
        rows.forEach { row ->
            Row(
                horizontalArrangement = Arrangement.spacedBy(18.dp),
                modifier = Modifier.padding(vertical = 6.dp)
            ) {
                row.forEach { key ->
                    OutlinedButton(
                        onClick = {
                            when (key) {
                                "C" -> pin = ""
                                "⌫" -> if (pin.isNotEmpty()) pin = pin.dropLast(1)
                                else -> if (pin.length < 6) {
                                    pin += key
                                    if (pin.length == 6) {
                                        val done = pin
                                        pin = ""
                                        onPinComplete(done)
                                    }
                                }
                            }
                        },
                        shape = CircleShape,
                        contentPadding = PaddingValues(0.dp),
                        modifier = Modifier.size(66.dp).testTag("pin_key_$key")
                    ) {
                        Text(key, fontSize = 20.sp, fontWeight = FontWeight.Bold)
                    }
                }
            }
        }

        if (showBiometric) {
            Spacer(Modifier.height(16.dp))
            TextButton(onClick = onBiometricClick, modifier = Modifier.defaultMinSize(minHeight = 48.dp)) {
                Text("Buka dengan Biometrik", fontWeight = FontWeight.Bold)
            }
        }
    }
}

@Composable
fun PinSetupDialog(
    hasAppPin: Boolean,
    biometricEnabled: Boolean,
    onDismiss: () -> Unit,
    onSaveAppPin: (String) -> Unit,
    onSaveTrxPin: (String) -> Unit,
    onToggleBiometric: (Boolean) -> Unit
) {
    var appPin by remember { mutableStateOf("") }
    var trxPin by remember { mutableStateOf("") }
    var bio by remember { mutableStateOf(biometricEnabled) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Keamanan PIN & Biometrik", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                OutlinedTextField(
                    value = appPin,
                    onValueChange = { if (it.length <= 6 && it.all(Char::isDigit)) appPin = it },
                    label = { Text(if (hasAppPin) "Ganti PIN Aplikasi (6 digit)" else "Buat PIN Aplikasi (6 digit)") },
                    visualTransformation = PasswordVisualTransformation(),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = trxPin,
                    onValueChange = { if (it.length <= 6 && it.all(Char::isDigit)) trxPin = it },
                    label = { Text("PIN Transaksi Saldo (6 digit)") },
                    visualTransformation = PasswordVisualTransformation(),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.SpaceBetween
                ) {
                    Text("Aktifkan Biometrik", style = MaterialTheme.typography.bodyMedium)
                    Switch(checked = bio, onCheckedChange = { bio = it; onToggleBiometric(it) })
                }
            }
        },
        confirmButton = {
            Button(onClick = {
                if (appPin.length == 6) onSaveAppPin(appPin)
                if (trxPin.length == 6) onSaveTrxPin(trxPin)
                onDismiss()
            }) { Text("Simpan") }
        },
        dismissButton = {
            Row {
                if (hasAppPin) {
                    TextButton(onClick = { onSaveAppPin(""); onDismiss() }) { Text("Hapus PIN") }
                }
                TextButton(onClick = onDismiss) { Text("Tutup") }
            }
        }
    )
}

@Composable
fun TrxPinDialog(
    onDismiss: () -> Unit,
    onConfirm: (String) -> Unit
) {
    var pin by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Verifikasi PIN Transaksi", fontWeight = FontWeight.Bold) },
        text = {
            OutlinedTextField(
                value = pin,
                onValueChange = { if (it.length <= 6 && it.all(Char::isDigit)) pin = it },
                label = { Text("Masukkan 6 Digit PIN Transaksi") },
                visualTransformation = PasswordVisualTransformation(),
                singleLine = true,
                modifier = Modifier.fillMaxWidth().testTag("trx_pin_input")
            )
        },
        confirmButton = {
            Button(
                enabled = pin.length == 6,
                onClick = { onConfirm(pin) },
                modifier = Modifier.testTag("trx_pin_confirm_button")
            ) { Text("Verifikasi") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Batal") } }
    )
}

@Composable
fun AccountDeletionDialog(
    onDismiss: () -> Unit,
    onSubmit: (String) -> Unit
) {
    var reason by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Ajukan Penghapusan Akun", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(
                    "Permintaan penghapusan akun akan diproses oleh tim Skyzz Pedia sesuai kebijakan privasi Google Play. Pastikan saldo Anda sudah dikosongkan.",
                    style = MaterialTheme.typography.bodySmall
                )
                OutlinedTextField(
                    value = reason,
                    onValueChange = { reason = it },
                    label = { Text("Alasan penghapusan akun") },
                    modifier = Modifier.fillMaxWidth()
                )
            }
        },
        confirmButton = {
            Button(
                colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error),
                onClick = { onSubmit(reason.ifBlank { "Permintaan pengguna dari aplikasi" }) }
            ) { Text("Kirim Permintaan") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Batal") } }
    )
}
