package com.example

import android.Manifest
import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.hardware.biometrics.BiometricPrompt
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.CancellationSignal
import android.webkit.WebView
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowBack
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import com.example.core.AppBootstrapConfig
import com.example.core.ConnectionError
import com.example.core.EngineResult
import com.example.core.RenderedPage
import com.example.core.SkyzzEngine
import com.example.ui.AccountDeletionDialog
import com.example.ui.BootSkeletonScreen
import com.example.ui.ConnectionErrorScreen
import com.example.ui.DynamicBottomBar
import com.example.ui.ForceUpdateScreen
import com.example.ui.FullCustomWebView
import com.example.ui.MaintenanceScreen
import com.example.ui.PinLockScreen
import com.example.ui.PinSetupDialog
import com.example.ui.SkyzzJsBridgeActions
import com.example.ui.TrxPinDialog
import com.example.ui.theme.SkyzzPediaTheme
import kotlinx.coroutines.launch
import org.json.JSONObject

private data class PageEntry(
    val pageId: String,
    val paramsJson: String = "{}"
)

private sealed class BootState {
    data class Loading(val statusMessage: String) : BootState()
    data class Error(val error: ConnectionError) : BootState()
    data class Ready(val config: AppBootstrapConfig) : BootState()
}

private enum class PickerMode { PROOF, PROFILE_PHOTO }

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        val engine = SkyzzEngine(applicationContext)
        setContent {
            SkyzzPediaApp(engine = engine, activity = this)
        }
    }
}

@Composable
private fun SkyzzPediaApp(engine: SkyzzEngine, activity: ComponentActivity) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var bootState by remember { mutableStateOf<BootState>(BootState.Loading("Memeriksa koneksi internet...")) }
    var isRetrying by remember { mutableStateOf(false) }
    var appUnlocked by remember { mutableStateOf(!engine.hasLocalAppPin()) }
    var pinLockError by remember { mutableStateOf<String?>(null) }

    // Internal navigation state (ZERO Deep Links)
    val pageStack = remember { mutableStateListOf<PageEntry>() }
    var activeNavKey by remember { mutableStateOf("") }
    var activePage by remember { mutableStateOf<RenderedPage?>(null) }
    var pageLoading by remember { mutableStateOf(false) }
    var pageError by remember { mutableStateOf<ConnectionError?>(null) }
    var activeWebView by remember { mutableStateOf<WebView?>(null) }

    // Dialog states
    var showPinSetup by remember { mutableStateOf(false) }
    var pendingTrxPinCallback by remember { mutableStateOf<String?>(null) }
    var showAccountDeletion by remember { mutableStateOf(false) }

    // Android Photo Picker state (Zero Storage Permissions)
    var pickerMode by remember { mutableStateOf(PickerMode.PROOF) }
    var pendingUploadTarget by remember { mutableStateOf("") }
    var pendingUploadCallback by remember { mutableStateOf("") }

    // Android 13+ POST_NOTIFICATIONS runtime permission request
    val notifPermLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { }
    LaunchedEffect(Unit) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            val granted = ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED
            if (!granted) {
                notifPermLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
            }
        }
    }

    fun deliverJsCallback(callbackName: String, payloadJson: String) {
        if (callbackName.isBlank()) return
        val safeCb = callbackName.replace(Regex("[^a-zA-Z0-9_.]"), "")
        if (safeCb.isBlank()) return
        val quoted = JSONObject.quote(payloadJson)
        activeWebView?.post {
            activeWebView?.evaluateJavascript("if(window.$safeCb){window.$safeCb($quoted);}", null)
        }
    }

    val photoPickerLauncher = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri: Uri? ->
        if (uri == null) return@rememberLauncherForActivityResult
        scope.launch {
            Toast.makeText(context, "Mengunggah gambar...", Toast.LENGTH_SHORT).show()
            val (code, body) = when (pickerMode) {
                PickerMode.PROOF -> {
                    val endpoint = if (pendingUploadTarget.startsWith("TRX")) {
                        "/transactions/$pendingUploadTarget/proof"
                    } else {
                        "/wallet/topup/$pendingUploadTarget/proof"
                    }
                    engine.uploadImageUri(
                        endpointPath = endpoint,
                        fieldName = "proof",
                        uri = uri,
                        extraFields = mapOf("guest_token" to engine.getGuestToken())
                    )
                }
                PickerMode.PROFILE_PHOTO -> {
                    engine.uploadImageUri(endpointPath = "/auth/profile/photo", fieldName = "photo", uri = uri)
                }
            }
            deliverJsCallback(pendingUploadCallback, body)
            val msg = runCatching { JSONObject(body).optString("message") }.getOrDefault(if (code in 200..299) "Berhasil diunggah" else "Gagal mengunggah")
            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
        }
    }

    fun openExternalSafe(url: String) {
        if (url.startsWith("https://") || url.startsWith("mailto:") || url.startsWith("tel:")) {
            runCatching {
                context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
            }
        }
    }

    fun loadPageEntry(entry: PageEntry) {
        scope.launch {
            pageLoading = true
            pageError = null
            val paramsMap = buildMap<String, String> {
                runCatching {
                    val obj = JSONObject(entry.paramsJson)
                    obj.keys().forEach { k -> put(k, obj.optString(k, "")) }
                }
            }
            when (val res = engine.fetchCustomPage(entry.pageId, paramsMap)) {
                is EngineResult.Success -> {
                    activePage = res.data
                    pageError = null
                }
                is EngineResult.Failure -> {
                    pageError = res.error
                }
            }
            pageLoading = false
        }
    }

    fun runOnlineBootstrap(reloadCurrentPage: Boolean = false) {
        scope.launch {
            isRetrying = true
            if (bootState !is BootState.Ready) {
                bootState = BootState.Loading("Memeriksa koneksi internet...")
            }
            when (val res = engine.bootstrapOnline { msg ->
                if (bootState !is BootState.Ready) {
                    bootState = BootState.Loading(msg)
                }
            }) {
                is EngineResult.Success -> {
                    val cfg = res.data
                    bootState = BootState.Ready(cfg)
                    if (!reloadCurrentPage || pageStack.isEmpty()) {
                        val firstTab = cfg.navigation.firstOrNull()
                        val homeId = firstTab?.target ?: cfg.features.homePageId
                        activeNavKey = firstTab?.navKey ?: "beranda"
                        pageStack.clear()
                        val rootEntry = PageEntry(homeId, "{}")
                        pageStack.add(rootEntry)
                        loadPageEntry(rootEntry)
                    } else {
                        loadPageEntry(pageStack.last())
                    }
                }
                is EngineResult.Failure -> {
                    bootState = BootState.Error(res.error)
                }
            }
            isRetrying = false
        }
    }

    LaunchedEffect(Unit) { runOnlineBootstrap() }

    val readyCfg = (bootState as? BootState.Ready)?.config
    val systemDark = isSystemInDarkTheme()
    val useDark = when (readyCfg?.theme?.defaultMode) {
        "dark" -> true
        "light" -> false
        else -> systemDark
    }

    SkyzzPediaTheme(
        primaryHex = readyCfg?.theme?.primary,
        darkHex = readyCfg?.theme?.dark,
        lightHex = readyCfg?.theme?.light,
        accentHex = readyCfg?.theme?.accent,
        darkTheme = useDark
    ) {
        when (val st = bootState) {
            is BootState.Loading -> BootSkeletonScreen(statusMessage = st.statusMessage)
            is BootState.Error -> ConnectionErrorScreen(
                error = st.error,
                isRetrying = isRetrying,
                onRetry = { runOnlineBootstrap() }
            )
            is BootState.Ready -> {
                val cfg = st.config
                if (cfg.maintenanceMode) {
                    MaintenanceScreen(message = cfg.maintenanceMessage, onRetry = { runOnlineBootstrap() })
                    return@SkyzzPediaTheme
                }
                if (cfg.versionControl.forceUpdate) {
                    ForceUpdateScreen(version = cfg.versionControl, onOpenUrl = { openExternalSafe(it) })
                    return@SkyzzPediaTheme
                }
                if (!appUnlocked && engine.hasLocalAppPin() && cfg.features.pinAppEnabled) {
                    PinLockScreen(
                        title = "Buka Skyzz Pedia",
                        subtitle = "Masukkan 6 digit PIN keamanan aplikasi Anda",
                        errorText = pinLockError,
                        showBiometric = engine.isLocalBiometricEnabled() && cfg.features.biometricEnabled && Build.VERSION.SDK_INT >= Build.VERSION_CODES.P,
                        onBiometricClick = {
                            launchBiometricPrompt(activity, onSuccess = {
                                appUnlocked = true
                                pinLockError = null
                            }, onError = { msg -> pinLockError = msg })
                        },
                        onPinComplete = { entered ->
                            if (engine.verifyLocalAppPin(entered)) {
                                appUnlocked = true
                                pinLockError = null
                            } else {
                                pinLockError = "PIN aplikasi salah. Coba lagi."
                            }
                        }
                    )
                    return@SkyzzPediaTheme
                }

                // Back button pops internal page stack cleanly
                BackHandler(enabled = pageStack.size > 1) {
                    pageStack.removeAt(pageStack.lastIndex)
                    loadPageEntry(pageStack.last())
                }

                val bridgeActions = remember(cfg) {
                    object : SkyzzJsBridgeActions {
                        override fun onApiCall(method: String, path: String, bodyJson: String, callbackName: String) {
                            scope.launch {
                                val enrichedBody = if (method.equals("POST", true) && bodyJson.isNotBlank()) {
                                    runCatching {
                                        val j = JSONObject(bodyJson)
                                        if (!j.has("guest_token")) j.put("guest_token", engine.getGuestToken())
                                        if (!j.has("device_uuid")) j.put("device_uuid", engine.getDeviceUuid())
                                        j.toString()
                                    }.getOrDefault(bodyJson)
                                } else bodyJson
                                val effectivePath = if (method.equals("GET", true) && path.startsWith("/transactions") && !path.contains("guest_token=") && engine.getAccessToken().isBlank()) {
                                    val sep = if (path.contains("?")) "&" else "?"
                                    "$path${sep}guest_token=${engine.getGuestToken()}"
                                } else path

                                val (_, respBody) = engine.callApiRaw(effectivePath, method, enrichedBody.ifBlank { null })
                                deliverJsCallback(callbackName, respBody)
                                // Refresh app config automatically after login/register so user shortcodes update immediately
                                if (path == "/auth/login" || path == "/auth/register" || path == "/auth/google") {
                                    runCatching {
                                        if (JSONObject(respBody).optBoolean("success", false)) {
                                            runOnlineBootstrap(reloadCurrentPage = false)
                                        }
                                    }
                                }
                            }
                        }

                        override fun onOpenPage(pageId: String, paramsJson: String) {
                            activity.runOnUiThread {
                                val entry = PageEntry(pageId, paramsJson.ifBlank { "{}" })
                                pageStack.add(entry)
                                loadPageEntry(entry)
                            }
                        }

                        override fun onSwitchTab(navKey: String) {
                            activity.runOnUiThread {
                                val nav = cfg.navigation.find { it.navKey == navKey || it.target == navKey }
                                if (nav != null) {
                                    activeNavKey = nav.navKey
                                    pageStack.clear()
                                    val entry = PageEntry(nav.target, "{}")
                                    pageStack.add(entry)
                                    loadPageEntry(entry)
                                } else {
                                    pageStack.clear()
                                    val entry = PageEntry(navKey, "{}")
                                    pageStack.add(entry)
                                    loadPageEntry(entry)
                                }
                            }
                        }

                        override fun onGoBack() {
                            activity.runOnUiThread {
                                if (pageStack.size > 1) {
                                    pageStack.removeAt(pageStack.lastIndex)
                                    loadPageEntry(pageStack.last())
                                }
                            }
                        }

                        override fun onVerifyTrxPinAndRun(callbackName: String) {
                            activity.runOnUiThread {
                                val needsPin = cfg.user?.hasTrxPin == true && cfg.features.pinTrxEnabled
                                if (needsPin) {
                                    pendingTrxPinCallback = callbackName
                                } else {
                                    deliverJsCallback(callbackName, "{}")
                                }
                            }
                        }

                        override fun onPickProof(topupIdOrRef: String, callbackName: String) {
                            activity.runOnUiThread {
                                pickerMode = PickerMode.PROOF
                                pendingUploadTarget = topupIdOrRef
                                pendingUploadCallback = callbackName
                                photoPickerLauncher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                            }
                        }

                        override fun onPickProfilePhoto(callbackName: String) {
                            activity.runOnUiThread {
                                pickerMode = PickerMode.PROFILE_PHOTO
                                pendingUploadCallback = callbackName
                                photoPickerLauncher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                            }
                        }

                        override fun onOpenPinSetup() {
                            activity.runOnUiThread { showPinSetup = true }
                        }

                        override fun onOpenAccountDeletion() {
                            activity.runOnUiThread { showAccountDeletion = true }
                        }

                        override fun onLogout() {
                            scope.launch {
                                engine.callApiRaw("/auth/logout", "POST", "{}")
                                engine.clearSession()
                                Toast.makeText(context, "Berhasil keluar akun", Toast.LENGTH_SHORT).show()
                                runOnlineBootstrap(reloadCurrentPage = false)
                            }
                        }

                        override fun onRefreshConfig() {
                            activity.runOnUiThread { runOnlineBootstrap(reloadCurrentPage = true) }
                        }

                        override fun onShowToast(message: String) {
                            activity.runOnUiThread { Toast.makeText(context, message, Toast.LENGTH_SHORT).show() }
                        }

                        override fun onCopy(text: String) {
                            activity.runOnUiThread {
                                val cm = context.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
                                cm.setPrimaryClip(ClipData.newPlainText("Skyzz Pedia", text))
                                Toast.makeText(context, "Disalin ke clipboard", Toast.LENGTH_SHORT).show()
                            }
                        }

                        override fun onShare(title: String, text: String) {
                            activity.runOnUiThread {
                                val sendIntent = Intent(Intent.ACTION_SEND).apply {
                                    type = "text/plain"
                                    putExtra(Intent.EXTRA_SUBJECT, title)
                                    putExtra(Intent.EXTRA_TEXT, text)
                                }
                                context.startActivity(Intent.createChooser(sendIntent, title))
                            }
                        }

                        override fun onOpenExternalUrl(url: String) {
                            activity.runOnUiThread { openExternalSafe(url) }
                        }
                    }
                }

                Scaffold(
                    containerColor = MaterialTheme.colorScheme.background,
                    topBar = {
                        if (pageStack.size > 1) {
                            Surface(
                                color = MaterialTheme.colorScheme.surface,
                                tonalElevation = 2.dp,
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .statusBarsPadding()
                                        .padding(horizontal = 6.dp, vertical = 4.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    IconButton(
                                        onClick = {
                                            pageStack.removeAt(pageStack.lastIndex)
                                            loadPageEntry(pageStack.last())
                                        },
                                        modifier = Modifier.testTag("subpage_back_button")
                                    ) {
                                        Icon(Icons.AutoMirrored.Rounded.ArrowBack, contentDescription = "Kembali")
                                    }
                                    Spacer(Modifier.width(4.dp))
                                    Text(
                                        text = activePage?.name ?: cfg.appName,
                                        style = MaterialTheme.typography.titleMedium,
                                        fontWeight = FontWeight.Bold,
                                        modifier = Modifier.weight(1f)
                                    )
                                    IconButton(
                                        onClick = { loadPageEntry(pageStack.last()) },
                                        modifier = Modifier.testTag("subpage_refresh_button")
                                    ) {
                                        Icon(Icons.Rounded.Refresh, contentDescription = "Muat Ulang Halaman")
                                    }
                                }
                            }
                        }
                    },
                    bottomBar = {
                        if (pageStack.size <= 1) {
                            DynamicBottomBar(
                                items = cfg.navigation,
                                activeNavKey = activeNavKey,
                                engine = engine,
                                onSelect = { nav ->
                                    if (nav.requiresLogin && cfg.user == null) {
                                        val loginEntry = PageEntry("login", "{}")
                                        pageStack.add(loginEntry)
                                        loadPageEntry(loginEntry)
                                        return@DynamicBottomBar
                                    }
                                    if (nav.pageType == "url") {
                                        openExternalSafe(nav.target)
                                    } else {
                                        activeNavKey = nav.navKey
                                        pageStack.clear()
                                        val entry = PageEntry(nav.target, "{}")
                                        pageStack.add(entry)
                                        loadPageEntry(entry)
                                    }
                                }
                            )
                        }
                    }
                ) { innerPadding ->
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(innerPadding)
                            .then(if (pageStack.size <= 1) Modifier.statusBarsPadding() else Modifier)
                    ) {
                        when {
                            pageError != null -> ConnectionErrorScreen(
                                error = pageError!!,
                                isRetrying = pageLoading,
                                onRetry = { if (pageStack.isNotEmpty()) loadPageEntry(pageStack.last()) else runOnlineBootstrap() }
                            )
                            activePage != null -> FullCustomWebView(
                                html = activePage!!.html,
                                baseUrl = cfg.websiteUrl,
                                pageParamsJson = pageStack.lastOrNull()?.paramsJson ?: "{}",
                                bridgeActions = bridgeActions,
                                onWebViewReady = { wv -> activeWebView = wv }
                            )
                            else -> BootSkeletonScreen("Memuat halaman...")
                        }

                        if (pageLoading && activePage != null) {
                            Box(
                                modifier = Modifier
                                    .align(Alignment.TopEnd)
                                    .padding(14.dp)
                                    .background(MaterialTheme.colorScheme.surface.copy(alpha = 0.85f), MaterialTheme.shapes.small)
                                    .padding(8.dp)
                            ) {
                                CircularProgressIndicator(modifier = Modifier.size(20.dp), strokeWidth = 2.dp)
                            }
                        }
                    }
                }

                if (showPinSetup) {
                    PinSetupDialog(
                        hasAppPin = engine.hasLocalAppPin(),
                        biometricEnabled = engine.isLocalBiometricEnabled(),
                        onDismiss = { showPinSetup = false },
                        onSaveAppPin = { pin ->
                            engine.saveLocalAppPin(pin)
                            if (cfg.user != null) {
                                scope.launch {
                                    engine.callApiRaw("/auth/pin", "POST", JSONObject(mapOf("type" to "app", "pin" to pin)).toString())
                                }
                            }
                            Toast.makeText(context, if (pin.isBlank()) "PIN aplikasi dihapus" else "PIN aplikasi disimpan", Toast.LENGTH_SHORT).show()
                        },
                        onSaveTrxPin = { pin ->
                            scope.launch {
                                val (_, body) = engine.callApiRaw("/auth/pin", "POST", JSONObject(mapOf("type" to "trx", "pin" to pin)).toString())
                                val msg = runCatching { JSONObject(body).optString("message") }.getOrDefault("PIN transaksi disimpan")
                                Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                                runOnlineBootstrap(reloadCurrentPage = true)
                            }
                        },
                        onToggleBiometric = { enabled -> engine.setLocalBiometricEnabled(enabled) }
                    )
                }

                val trxCb = pendingTrxPinCallback
                if (trxCb != null) {
                    TrxPinDialog(
                        onDismiss = { pendingTrxPinCallback = null },
                        onConfirm = { enteredPin ->
                            scope.launch {
                                val (code, body) = engine.callApiRaw(
                                    "/auth/verify-pin",
                                    "POST",
                                    JSONObject(mapOf("type" to "trx", "pin" to enteredPin)).toString()
                                )
                                if (code in 200..299) {
                                    pendingTrxPinCallback = null
                                    deliverJsCallback(trxCb, JSONObject(mapOf("trx_pin" to enteredPin)).toString())
                                } else {
                                    val msg = runCatching { JSONObject(body).optString("message") }.getOrDefault("PIN transaksi salah")
                                    Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                                }
                            }
                        }
                    )
                }

                if (showAccountDeletion) {
                    AccountDeletionDialog(
                        onDismiss = { showAccountDeletion = false },
                        onSubmit = { reason ->
                            showAccountDeletion = false
                            if (cfg.user == null) {
                                openExternalSafe(cfg.accountDeletionUrl)
                            } else {
                                scope.launch {
                                    val (_, body) = engine.callApiRaw(
                                        "/auth/account-deletion",
                                        "POST",
                                        JSONObject(mapOf("reason" to reason)).toString()
                                    )
                                    val msg = runCatching { JSONObject(body).optString("message") }.getOrDefault("Permintaan penghapusan akun dikirim")
                                    Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                                }
                            }
                        }
                    )
                }
            }
        }
    }
}

private fun launchBiometricPrompt(
    activity: ComponentActivity,
    onSuccess: () -> Unit,
    onError: (String) -> Unit
) {
    if (Build.VERSION.SDK_INT < Build.VERSION_CODES.P) {
        onError("Biometrik membutuhkan Android 9 atau lebih baru")
        return
    }
    try {
        val prompt = BiometricPrompt.Builder(activity)
            .setTitle("Autentikasi Skyzz Pedia")
            .setSubtitle("Verifikasi sidik jari atau wajah untuk membuka aplikasi")
            .setNegativeButton("Gunakan PIN", activity.mainExecutor) { _, _ -> }
            .build()
        prompt.authenticate(
            CancellationSignal(),
            activity.mainExecutor,
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult?) {
                    activity.runOnUiThread { onSuccess() }
                }

                override fun onAuthenticationError(errorCode: Int, errString: CharSequence?) {
                    activity.runOnUiThread { onError(errString?.toString() ?: "Autentikasi biometrik dibatalkan") }
                }
            }
        )
    } catch (e: Exception) {
        onError("Sensor biometrik tidak tersedia di perangkat ini")
    }
}
