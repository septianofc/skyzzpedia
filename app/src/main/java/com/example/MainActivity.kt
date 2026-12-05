package com.example

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.webkit.WebView
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBars
import androidx.compose.material3.Scaffold
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import com.example.core.CustomPageDoc
import com.example.core.DefaultCustomPages
import com.example.core.SkyzzConfig
import com.example.core.SkyzzEngine
import com.example.ui.AppPinLockScreen
import com.example.ui.FullCustomWebView
import com.example.ui.LightweightBottomNavBar
import com.example.ui.PinSecurityDialog
import com.example.ui.ServerConfigDialog
import com.example.ui.SkyzzBridgeCallbacks
import com.example.ui.theme.SkyzzPediaTheme
import kotlinx.coroutines.launch
import org.json.JSONObject

private data class PageEntry(val pageId: String, val paramsJson: String = "{}")

class MainActivity : ComponentActivity() {
    private var pendingDeeplink by mutableStateOf<Uri?>(null)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        pendingDeeplink = intent?.data

        val engine = SkyzzEngine(applicationContext)
        setContent {
            SkyzzFullCustomShell(
                engine = engine,
                incomingDeeplink = pendingDeeplink,
                onDeeplinkConsumed = { pendingDeeplink = null }
            )
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        pendingDeeplink = intent.data
    }
}

@Composable
private fun SkyzzFullCustomShell(
    engine: SkyzzEngine,
    incomingDeeplink: Uri?,
    onDeeplinkConsumed: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var config by remember { mutableStateOf(SkyzzConfig()) }
    var isLocked by remember { mutableStateOf(engine.hasAppPin) }
    var pageStack by remember { mutableStateOf(listOf(PageEntry("beranda"))) }
    var currentDoc by remember { mutableStateOf(DefaultCustomPages.renderLocal("beranda", engine)) }
    var activeWebView by remember { mutableStateOf<WebView?>(null) }

    var showServerDialog by remember { mutableStateOf(false) }
    var showPinDialog by remember { mutableStateOf(false) }
    var pendingProofUpload by remember { mutableStateOf<Pair<Long, String>?>(null) }

    val currentEntry = pageStack.last()

    fun loadPage(pageId: String, forceRefresh: Boolean = false) {
        scope.launch {
            currentDoc = engine.fetchCustomPage(pageId, forceRefresh)
        }
    }

    fun pushPage(pageId: String, paramsJson: String = "{}") {
        pageStack = pageStack + PageEntry(pageId, paramsJson)
        loadPage(pageId)
    }

    fun switchRootTab(target: String) {
        val pageId = when (target) {
            "home" -> "beranda"
            "history" -> "riwayat"
            "recap" -> "rekap"
            "profile" -> "profil"
            else -> target
        }
        pageStack = listOf(PageEntry(pageId))
        loadPage(pageId)
    }

    fun handleDeeplinkUri(uri: Uri) {
        val scheme = uri.scheme?.lowercase() ?: return
        val host = uri.host?.lowercase() ?: ""
        val segs = uri.pathSegments.orEmpty()
        when {
            scheme == "skyzzpedia" && host == "custom" -> segs.firstOrNull()?.let { pushPage(it) }
            scheme == "skyzzpedia" && host == "category" -> segs.firstOrNull()?.toIntOrNull()?.let {
                pushPage("produk", """{"category_id":$it}""")
            }
            scheme == "skyzzpedia" && host in listOf("home", "beranda", "riwayat", "history", "qris", "rekap", "recap", "profil", "profile") ->
                switchRootTab(host)
            scheme == "skyzzpedia" && host.isNotBlank() -> pushPage(host)
            scheme == "https" && segs.firstOrNull() == "kustom" -> segs.getOrNull(1)?.let { pushPage(it) }
            scheme == "https" && segs.firstOrNull() == "open" -> segs.getOrNull(1)?.let { switchRootTab(it) }
        }
    }

    fun dispatchJsCallback(callbackName: String, jsonResult: String) {
        if (callbackName.isBlank()) return
        val safeName = callbackName.replace(Regex("[^a-zA-Z0-9_.]"), "")
        val quoted = JSONObject.quote(jsonResult)
        activeWebView?.post {
            activeWebView?.evaluateJavascript("if(window['$safeName']){window['$safeName']($quoted);}", null)
        }
    }

    // Zero-permission Android Photo Picker for Top Up / QRIS proof upload
    val photoPicker = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri ->
        val pending = pendingProofUpload ?: return@rememberLauncherForActivityResult
        pendingProofUpload = null
        if (uri != null) {
            scope.launch {
                val res = engine.uploadTopupProof(pending.first, uri)
                dispatchJsCallback(pending.second, res)
            }
        }
    }

    LaunchedEffect(Unit) {
        config = engine.fetchConfig()
        loadPage(currentEntry.pageId)
    }

    LaunchedEffect(incomingDeeplink) {
        if (incomingDeeplink != null) {
            handleDeeplinkUri(incomingDeeplink)
            onDeeplinkConsumed()
        }
    }

    BackHandler(enabled = pageStack.size > 1 || (activeWebView?.canGoBack() == true)) {
        val wv = activeWebView
        if (wv != null && wv.canGoBack()) {
            wv.goBack()
        } else if (pageStack.size > 1) {
            pageStack = pageStack.dropLast(1)
            loadPage(pageStack.last().pageId)
        }
    }

    val bridgeCallbacks = remember(config, activeWebView) {
        object : SkyzzBridgeCallbacks {
            override fun onOpenPage(pageId: String, paramsJson: String) = pushPage(pageId, paramsJson)
            override fun onSwitchTab(tabTarget: String) = switchRootTab(tabTarget)
            override fun onGoBack() {
                if (pageStack.size > 1) {
                    pageStack = pageStack.dropLast(1)
                    loadPage(pageStack.last().pageId)
                }
            }
            override fun onApiRequest(method: String, path: String, bodyJson: String, callbackName: String) {
                scope.launch {
                    val result = engine.proxyApi(method, path, bodyJson)
                    dispatchJsCallback(callbackName, result)
                }
            }
            override fun onPickProof(topupId: Long, callbackName: String) {
                pendingProofUpload = topupId to callbackName
                photoPicker.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
            }
            override fun onCopyText(text: String) {
                val cm = context.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
                cm.setPrimaryClip(ClipData.newPlainText("Skyzz Pedia", text))
                Toast.makeText(context, "Disalin ke clipboard", Toast.LENGTH_SHORT).show()
            }
            override fun onShareText(title: String, text: String) {
                val i = Intent(Intent.ACTION_SEND).apply {
                    type = "text/plain"
                    putExtra(Intent.EXTRA_SUBJECT, title)
                    putExtra(Intent.EXTRA_TEXT, text)
                }
                context.startActivity(Intent.createChooser(i, title))
            }
            override fun onOpenExternalUrl(url: String) {
                val uri = Uri.parse(url)
                val sch = uri.scheme?.lowercase()
                if (sch in listOf("https", "http", "tel", "mailto")) {
                    runCatching { context.startActivity(Intent(Intent.ACTION_VIEW, uri)) }
                }
            }
            override fun onOpenServerConfig() { showServerDialog = true }
            override fun onOpenPinSetup() { showPinDialog = true }
            override fun onRefreshConfig() {
                scope.launch {
                    engine.clearPageCache()
                    config = engine.fetchConfig()
                    loadPage(currentEntry.pageId, forceRefresh = true)
                    Toast.makeText(context, "Konfigurasi & halaman diperbarui", Toast.LENGTH_SHORT).show()
                }
            }
            override fun onLogout() {
                engine.clearSession()
                switchRootTab("beranda")
                Toast.makeText(context, "Anda keluar ke Mode Tamu", Toast.LENGTH_SHORT).show()
            }
            override fun onShowToast(message: String) {
                Toast.makeText(context, message, Toast.LENGTH_SHORT).show()
            }
            override fun onHandleDeeplink(uri: Uri) = handleDeeplinkUri(uri)
        }
    }

    SkyzzPediaTheme(
        primaryHex = config.theme.primary,
        darkHex = config.theme.dark,
        lightHex = config.theme.light,
        accentHex = config.theme.accent
    ) {
        if (isLocked) {
            AppPinLockScreen(
                biometricEnabled = engine.biometricEnabled,
                onVerifyPin = { pin ->
                    val ok = engine.verifyAppPin(pin)
                    if (ok) isLocked = false
                    ok
                },
                onBiometricUnlocked = { isLocked = false }
            )
            return@SkyzzPediaTheme
        }

        val isRootTab = pageStack.size == 1 && config.navigation.any { it.target == currentEntry.pageId }

        Scaffold(
            modifier = Modifier.fillMaxSize(),
            contentWindowInsets = WindowInsets.statusBars,
            bottomBar = {
                if (isRootTab) {
                    LightweightBottomNavBar(
                        tabs = config.navigation,
                        activePageId = currentEntry.pageId,
                        onSelectTab = { tab ->
                            if (tab.type == "url") {
                                bridgeCallbacks.onOpenExternalUrl(tab.target)
                            } else {
                                switchRootTab(tab.target)
                            }
                        },
                        onLongPressConfig = { showServerDialog = true }
                    )
                }
            }
        ) { innerPadding ->
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .padding(
                        top = innerPadding.calculateTopPadding(),
                        bottom = if (isRootTab) innerPadding.calculateBottomPadding() else innerPadding.calculateBottomPadding()
                    )
            ) {
                FullCustomWebView(
                    doc = currentDoc,
                    paramsJson = currentEntry.paramsJson,
                    baseUrl = config.websiteUrl,
                    callbacks = bridgeCallbacks,
                    onWebViewReady = { activeWebView = it }
                )
            }
        }

        if (showServerDialog) {
            ServerConfigDialog(
                currentUrl = engine.serverBaseUrl,
                isLive = config.isLiveServer,
                cacheId = config.cacheId,
                onDismiss = { showServerDialog = false },
                onSave = { newUrl ->
                    engine.serverBaseUrl = newUrl
                    showServerDialog = false
                    bridgeCallbacks.onRefreshConfig()
                },
                onClearCache = {
                    engine.clearPageCache()
                    showServerDialog = false
                    loadPage(currentEntry.pageId, forceRefresh = true)
                    Toast.makeText(context, "Cache halaman dibersihkan", Toast.LENGTH_SHORT).show()
                }
            )
        }

        if (showPinDialog) {
            PinSecurityDialog(
                hasPin = engine.hasAppPin,
                biometricEnabled = engine.biometricEnabled,
                onDismiss = { showPinDialog = false },
                onSavePin = { pin ->
                    engine.saveAppPin(pin)
                    Toast.makeText(context, if (pin.isBlank()) "PIN dinonaktifkan" else "PIN Aplikasi disimpan", Toast.LENGTH_SHORT).show()
                },
                onToggleBiometric = { enabled ->
                    engine.biometricEnabled = enabled
                }
            )
        }
    }
}
