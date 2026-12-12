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
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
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
import androidx.compose.runtime.DisposableEffect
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
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.core.AccountTerminationEvent
import com.example.core.AppBootstrapConfig
import com.example.core.AppLinkRoute
import com.example.core.ConnectionError
import com.example.core.EngineResult
import com.example.core.GoogleAuthHelper
import com.example.core.ParsedCustomLink
import com.example.core.ReceiptPayload
import com.example.core.RenderedPage
import com.example.core.SecurityAuditReport
import com.example.core.SecurityViolation
import com.example.core.SkyzzEngine
import com.example.core.SkyzzFirebaseMessagingService
import com.example.core.SkyzzFormatters
import com.example.core.SkyzzPageLinkParser
import com.example.core.SuspendedAccountInfo
import com.example.security.ShieldVault
import com.example.ui.AutoAccountDeletionDialog
import com.example.ui.BootSkeletonScreen
import com.example.ui.ConnectionErrorScreen
import com.example.ui.DeviceBlockedScreen
import com.example.ui.EmailOtpDialog
import com.example.ui.EmbeddedExternalPageScreen
import com.example.ui.ForceUpdateScreen
import com.example.ui.GlobalLoadingOverlay
import com.example.ui.KotlinSpecPageRenderer
import com.example.ui.MaintenanceScreen
import com.example.ui.MemberTopupHistoryScreen
import com.example.ui.MemberTransactionHistoryScreen
import com.example.ui.MemberWalletLedgerScreen
import com.example.ui.MembershipSubscriptionScreen
import com.example.ui.MotazrPayWebViewScreen
import com.example.ui.MotazrPaymentDetailScreen
import com.example.ui.OfflineAlertBanner
import com.example.ui.PaymentInvoiceHistoryScreen
import com.example.ui.PermissionsAndPrinterScreen
import com.example.ui.QrisScannerAndPayScreen
import com.example.ui.QrisTransferHistoryScreen
import com.example.ui.ReceiptPreviewScreen
import com.example.ui.SkyzzDagetScreen
import com.example.ui.SuspendedAccountScreen
import com.example.ui.TopPullRefreshBar
import com.example.ui.TopupDetailScreen
import com.example.ui.TopupScreen
import com.example.ui.TransactionDetailScreen
import com.example.ui.rememberUiActionGuard
import com.example.ui.dialogs.PinLockScreen
import com.example.ui.dialogs.PinSetupDialog
import com.example.ui.dialogs.TrxPinDialog
import com.example.ui.navigation.DynamicBottomBar
import com.example.ui.security.SecurityRejectedScreen
import com.example.ui.theme.SkyzzPediaTheme
import com.example.ui.webview.FullCustomWebView
import com.example.ui.webview.SkyzzJsBridgeActions
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.CoroutineExceptionHandler
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.net.URI

private data class PageEntry(
    val pageId: String,
    val paramsJson: String = "{}"
)

private sealed class NativeOverlay(val title: String) {
    data object TransactionHistory : NativeOverlay("Riwayat Transaksi")
    data class TransactionDetail(val refId: String) : NativeOverlay("Detail Transaksi")
    data object WalletHistory : NativeOverlay("Mutasi Saldo")
    data class Topup(val initialAmount: Long = 0L, val linkedTransactionRef: String = "") : NativeOverlay("Top Up Saldo")
    data class MotazrPaymentDetail(val uuidOrRef: String) : NativeOverlay("Detail Pembayaran")
    data class MotazrPayWebView(val paymentUrl: String, val uuidOrRef: String) : NativeOverlay("Pembayaran Tagihan")
    data object PaymentHistory : NativeOverlay("Riwayat Pembayaran")
    data object TopupHistory : NativeOverlay("Riwayat Top Up")
    data class TopupDetail(val topupCode: String) : NativeOverlay("Detail Top Up")
    data class Daget(val initialCode: String = "") : NativeOverlay("Skyzz Daget")
    data object QrisScanner : NativeOverlay("Bayar QRIS Saldo")
    data object QrisHistory : NativeOverlay("Riwayat QRIS")
    data class Membership(val preselectedId: Int = 0) : NativeOverlay("Paket Membership")
    data class ReceiptPreview(val payload: ReceiptPayload) : NativeOverlay("Struk Resmi")
    data object PermissionsAndPrinter : NativeOverlay("Izin, Perangkat & Printer")
}

private sealed class BootState {
    data class Loading(val statusMessage: String) : BootState()
    data class Error(val error: ConnectionError) : BootState()
    data class Ready(val config: AppBootstrapConfig) : BootState()
}

private enum class PickerMode { PROOF, PROFILE_PHOTO, RESELLER_LOGO }

class MainActivity : ComponentActivity() {
    private val pendingIntentState = mutableStateOf<Intent?>(null)
    private val engine: SkyzzEngine by lazy(LazyThreadSafetyMode.NONE) {
        SkyzzEngine(applicationContext)
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        runCatching { enableEdgeToEdge() }
        pendingIntentState.value = intent
        setContent {
            SkyzzPediaApp(
                engine = engine,
                activity = this,
                incomingIntent = pendingIntentState.value,
                onIntentConsumed = { pendingIntentState.value = null }
            )
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        pendingIntentState.value = intent
    }
}

@Composable
private fun SkyzzPediaApp(
    engine: SkyzzEngine,
    activity: ComponentActivity,
    incomingIntent: Intent?,
    onIntentConsumed: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope {
        CoroutineExceptionHandler { _, _ -> }
    }

    var bootState by remember {
        mutableStateOf<BootState>(BootState.Loading("Memuat Skyzz Pedia..."))
    }
    var isRetrying by remember { mutableStateOf(false) }
    var securityAudit by remember { mutableStateOf<SecurityAuditReport?>(null) }
    val liveSecurityThreat by engine.securityThreat.collectAsStateWithLifecycle()
    var appUnlocked by remember { mutableStateOf(false) }
    var localHasPin by remember { mutableStateOf(false) }
    var localBiometricEnabled by remember { mutableStateOf(false) }
    var pinLockError by remember { mutableStateOf<String?>(null) }
    val uiGuard = rememberUiActionGuard(500L)
    var isLoggingOut by remember { mutableStateOf(false) }

    val lifecycleOwner = LocalLifecycleOwner.current
    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_RESUME) {
                scope.launch {
                    try {
                        val fresh = withContext(Dispatchers.IO) { engine.refreshSecurityState(forceRefresh = false) }
                        securityAudit = fresh
                    } catch (ce: CancellationException) {
                        throw ce
                    } catch (_: Throwable) {
                    }
                }
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose { lifecycleOwner.lifecycle.removeObserver(observer) }
    }

    val offlineStatus by engine.offlineStatus.collectAsStateWithLifecycle()
    var offlineAlertDismissed by remember { mutableStateOf(false) }
    LaunchedEffect(offlineStatus.isOffline) {
        if (offlineStatus.isOffline) offlineAlertDismissed = false
    }

    // Navigation stacks: WebView Custom Pages + Native Fintech Overlays
    val pageStack = remember { mutableStateListOf<PageEntry>() }
    val nativeStack = remember { mutableStateListOf<NativeOverlay>() }
    var activeNavKey by remember { mutableStateOf("beranda") }
    var activePage by remember { mutableStateOf<RenderedPage?>(null) }
    var pageLoading by remember { mutableStateOf(false) }
    var pageError by remember { mutableStateOf<ConnectionError?>(null) }
    var activeWebView by remember { mutableStateOf<WebView?>(null) }
    var pageLoadJob by remember { mutableStateOf<Job?>(null) }
    var pullRefreshJob by remember { mutableStateOf<Job?>(null) }
    var manualPullRefreshing by remember { mutableStateOf(false) }

    // Suspended account, device blocked & dialog states
    var suspendedInfo by remember { mutableStateOf<SuspendedAccountInfo?>(null) }
    var deviceBlockedByApi by remember { mutableStateOf(false) }
    var otpPromptState by remember { mutableStateOf<Pair<String, String>?>(null) }
    var showPinSetup by remember { mutableStateOf(false) }
    var pendingTrxPinCallback by remember { mutableStateOf<String?>(null) }
    var showAccountDeletion by remember { mutableStateOf(false) }

    // Android Photo Picker state (Zero Storage Permissions)
    var pickerMode by remember { mutableStateOf(PickerMode.PROOF) }
    var pendingUploadTarget by remember { mutableStateOf("") }
    var pendingUploadCallback by remember { mutableStateOf("") }
    var resellerLogoVersion by remember { mutableStateOf(0) }

    // Android 13+ POST_NOTIFICATIONS runtime permission request (deferred until boot config is ready)
    val notifPermLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { }
    val readyCfg = (bootState as? BootState.Ready)?.config
    LaunchedEffect(readyCfg != null) {
        if (readyCfg == null) return@LaunchedEffect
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
            runCatching {
                activeWebView?.evaluateJavascript("if(window.$safeCb){window.$safeCb($quoted);}", null)
            }
        }
    }

    fun copyText(text: String) {
        runCatching {
            val cm = context.getSystemService(Context.CLIPBOARD_SERVICE) as? ClipboardManager ?: return
            cm.setPrimaryClip(ClipData.newPlainText("Skyzz Pedia", text))
            Toast.makeText(context, "Disalin ke clipboard", Toast.LENGTH_SHORT).show()
        }.onFailure {
            Toast.makeText(context, "Gagal menyalin teks", Toast.LENGTH_SHORT).show()
        }
    }

    fun shareText(title: String, text: String) {
        runCatching {
            val sendIntent = Intent(Intent.ACTION_SEND).apply {
                type = "text/plain"
                putExtra(Intent.EXTRA_SUBJECT, title)
                putExtra(Intent.EXTRA_TEXT, text)
            }
            context.startActivity(Intent.createChooser(sendIntent, title))
        }.onFailure {
            Toast.makeText(context, "Tidak ada aplikasi untuk membagikan", Toast.LENGTH_SHORT).show()
        }
    }

    fun openExternalSafe(url: String) {
        if (url.startsWith("https://") || url.startsWith("mailto:") || url.startsWith("tel:")) {
            runCatching {
                context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
            }
        }
    }

    val photoPickerLauncher = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri: Uri? ->
        if (uri == null) return@rememberLauncherForActivityResult
        if (pickerMode == PickerMode.RESELLER_LOGO) {
            val savedPath = engine.saveResellerLogoFromUri(uri)
            resellerLogoVersion++
            Toast.makeText(
                context,
                if (savedPath != null) "Logo struk toko berhasil disimpan" else "Gagal membaca gambar logo",
                Toast.LENGTH_SHORT
            ).show()
            return@rememberLauncherForActivityResult
        }
        scope.launch {
            Toast.makeText(context, "Mengunggah gambar...", Toast.LENGTH_SHORT).show()
            val (code, body) = when (pickerMode) {
                PickerMode.PROOF -> {
                    val encodedTarget = Uri.encode(pendingUploadTarget.trim())
                    val endpoint = if (pendingUploadTarget.startsWith("TRX")) {
                        "${ShieldVault.pathTransactions()}/$encodedTarget/proof"
                    } else {
                        "${ShieldVault.pathWalletTopup()}/$encodedTarget/proof"
                    }
                    engine.uploadImageUri(
                        endpointPath = endpoint,
                        fieldName = "proof",
                        uri = uri
                    )
                }
                PickerMode.PROFILE_PHOTO -> {
                    val authBase = ShieldVault.pathAuthLogin().substringBeforeLast("/")
                    engine.uploadImageUri(endpointPath = "$authBase/profile/photo", fieldName = "photo", uri = uri)
                }
                PickerMode.RESELLER_LOGO -> 200 to "{}"
            }
            deliverJsCallback(pendingUploadCallback, body)
            val msg = runCatching { JSONObject(body).optString("message") }
                .getOrDefault(if (code in 200..299) "Berhasil diunggah" else "Gagal mengunggah")
            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
        }
    }

    fun loadPageEntry(entry: PageEntry) {
        pageLoadJob?.cancel()
        val paramsMap = buildMap<String, String> {
            runCatching {
                val obj = JSONObject(entry.paramsJson)
                obj.keys().forEach { k -> put(k, obj.optString(k, "")) }
            }
        }
        pageLoadJob = scope.launch {
            var cached: RenderedPage? = null
            try {
                pageLoading = activePage?.pageId != entry.pageId
                cached = withContext(Dispatchers.IO) {
                    runCatching { engine.loadCachedPage(entry.pageId, paramsMap) }.getOrNull()
                }
                if (cached != null) {
                    activePage = cached
                    pageError = null
                    pageLoading = false
                } else {
                    activePage = null
                    pageError = null
                    pageLoading = true
                }
                when (val res = engine.fetchCustomPage(entry.pageId, paramsMap)) {
                    is EngineResult.Success -> {
                        activePage = res.data
                        pageError = null
                    }
                    is EngineResult.Failure -> {
                        if (res.error is ConnectionError.SecurityRejected) {
                            pageError = res.error
                        } else if (cached == null && (activePage == null || activePage?.pageId != entry.pageId)) {
                            pageError = res.error
                        }
                    }
                }
            } catch (ce: CancellationException) {
                throw ce
            } catch (_: Throwable) {
                if (cached == null && (activePage == null || activePage?.pageId != entry.pageId)) {
                    pageError = ConnectionError.ServerUnreachable("Gagal memuat halaman.")
                }
            } finally {
                pageLoading = false
            }
        }
    }

    fun triggerPullRefresh() {
        pullRefreshJob?.cancel()
        manualPullRefreshing = true
        if (pageStack.isNotEmpty()) {
            loadPageEntry(pageStack.last())
        }
        pullRefreshJob = scope.launch {
            delay(3_000L)
            manualPullRefreshing = false
        }
    }

    fun openLoginPage() {
        // Global authentication gate: remove every protected page and native overlay.
        nativeStack.clear()
        pageStack.clear()
        activePage = null
        pageError = null
        activeNavKey = "login"
        val entry = PageEntry("login", "{}")
        pageStack.add(entry)
        loadPageEntry(entry)
    }

    fun runOnlineBootstrap(reloadCurrentPage: Boolean = false, silent: Boolean = false) {
        scope.launch {
            isRetrying = true
            try {
                if (bootState !is BootState.Ready && !silent) {
                    bootState = BootState.Loading("Menghubungkan ke server...")
                }
                when (val res = engine.bootstrapOnline { msg ->
                    if (bootState !is BootState.Ready && !silent) {
                        bootState = BootState.Loading(msg)
                    }
                }) {
                    is EngineResult.Success -> {
                        val cfg = res.data
                        val prevCacheId = (bootState as? BootState.Ready)?.config?.cacheId
                        bootState = BootState.Ready(cfg)
                        deviceBlockedByApi = cfg.features.deviceBlocked
                        launch(Dispatchers.IO) {
                            runCatching {
                                SkyzzApplication.initOneSignalIfNeeded(context, cfg.onesignal.enabled, cfg.onesignal.appId)
                                cfg.user?.id?.toInt()?.let { SkyzzApplication.loginOneSignalUser(it) }
                            }
                        }
                        if (cfg.securityRisk.message.isNotBlank() && cfg.securityRisk.action != "allow") {
                            Toast.makeText(context, cfg.securityRisk.message, Toast.LENGTH_LONG).show()
                        }
                        // Deliver Device-ID / pending notifications & run telemetry asynchronously (non-blocking)
                        if (cfg.pendingNotifications.isNotEmpty()) {
                            launch(Dispatchers.IO) {
                                runCatching { engine.syncPendingDeviceNotifications(cfg.pendingNotifications) }
                            }
                        }
                        launch(Dispatchers.IO) {
                            runCatching { engine.runBackgroundTelemetryAndNotifications() }
                        }

                        val currentPageId = pageStack.lastOrNull()?.pageId?.lowercase().orEmpty()
                        val authPageIds = setOf("login", "register", "daftar")

                        if (cfg.user == null) {
                            // Never leave cached/home/custom pages visible to a signed-out user.
                            nativeStack.clear()
                            if (currentPageId !in authPageIds) {
                                pageStack.clear()
                                activePage = null
                                pageError = null
                                activeNavKey = "login"
                                val loginEntry = PageEntry("login", "{}")
                                pageStack.add(loginEntry)
                                loadPageEntry(loginEntry)
                            } else if (reloadCurrentPage || activePage == null || activePage?.fromCache == true || prevCacheId != cfg.cacheId) {
                                loadPageEntry(pageStack.last())
                            }
                        } else if (currentPageId in authPageIds || pageStack.isEmpty()) {
                            // After successful login, leave the auth flow and open the configured home page.
                            nativeStack.clear()
                            pageStack.clear()
                            val firstTab = cfg.navigation.firstOrNull()
                            val homeId = firstTab?.target ?: cfg.features.homePageId
                            activeNavKey = firstTab?.navKey ?: "beranda"
                            val rootEntry = PageEntry(homeId, "{}")
                            pageStack.add(rootEntry)
                            loadPageEntry(rootEntry)
                        } else if (reloadCurrentPage || activePage == null || activePage?.fromCache == true || prevCacheId != cfg.cacheId) {
                            loadPageEntry(pageStack.last())
                        }
                    }
                    is EngineResult.Failure -> {
                        val err = res.error
                        if (err is ConnectionError.SecurityRejected || bootState !is BootState.Ready) {
                            bootState = BootState.Error(err)
                        } else {
                            offlineAlertDismissed = false
                            if (!silent) {
                                Toast.makeText(context, "Koneksi terputus — Menampilkan data cache (Mode Offline)", Toast.LENGTH_SHORT).show()
                            }
                        }
                    }
                }
            } catch (ce: CancellationException) {
                throw ce
            } catch (_: Throwable) {
                if (bootState !is BootState.Ready) {
                    bootState = BootState.Error(
                        ConnectionError.ServerUnreachable("Gagal menghubungi server. Silakan coba lagi.")
                    )
                } else {
                    offlineAlertDismissed = false
                }
            } finally {
                isRetrying = false
            }
        }
    }

    fun handleNativeTarget(screen: String, param: String = "", isLoggedIn: Boolean) {
        val key = screen.lowercase()
        when (key) {
            "history", "transactions", "riwayat" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                nativeStack.add(NativeOverlay.TransactionHistory)
            }
            "trx_detail", "transaction_detail" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                if (param.isNotBlank()) nativeStack.add(NativeOverlay.TransactionDetail(param))
            }
            "wallet_history", "mutasi_native", "wallet_ledger", "ledger" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                nativeStack.add(NativeOverlay.WalletHistory)
            }
            "mutasi", "mutasi_saldo" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                nativeStack.clear()
                val e = PageEntry("mutasi", "{}")
                pageStack.add(e)
                loadPageEntry(e)
            }
            "topup", "topup_create" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                val amt = param.toLongOrNull() ?: 0L
                nativeStack.add(NativeOverlay.Topup(initialAmount = amt))
            }
            "payment_detail", "motazr_detail" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                if (param.isNotBlank()) nativeStack.add(NativeOverlay.MotazrPaymentDetail(param))
            }
            "payment_history", "payments" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                nativeStack.add(NativeOverlay.PaymentHistory)
            }
            "topup_history", "topups" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                nativeStack.add(NativeOverlay.TopupHistory)
            }
            "topup_detail" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                if (param.isNotBlank()) nativeStack.add(NativeOverlay.TopupDetail(param))
            }
            "daget" -> nativeStack.add(NativeOverlay.Daget(param))
            "qris", "qris_scanner" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                nativeStack.add(NativeOverlay.QrisScanner)
            }
            "qris_history", "qris_transfers" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                nativeStack.add(NativeOverlay.QrisHistory)
            }
            "motazr_pay_webview" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                if (param.startsWith("https://", ignoreCase = true)) {
                    nativeStack.add(NativeOverlay.MotazrPayWebView(param, ""))
                }
            }
            "motazr_pay_return" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                if (param.isNotBlank()) nativeStack.add(NativeOverlay.MotazrPaymentDetail(param))
                else runOnlineBootstrap(reloadCurrentPage = true)
            }
            "membership", "membership_plans", "upgrade" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                nativeStack.add(NativeOverlay.Membership(param.toIntOrNull() ?: 0))
            }
            "pin_setup", "pin" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                showPinSetup = true
            }
            "permissions", "printer", "settings" -> nativeStack.add(NativeOverlay.PermissionsAndPrinter)
            "receipt" -> {
                if (!isLoggedIn) { openLoginPage(); return }
                scope.launch {
                    val (rcp, err) = if (param.startsWith("TOP", ignoreCase = true)) {
                        engine.fetchTopupReceipt(param)
                    } else {
                        engine.fetchTransactionReceipt(param)
                    }
                    if (rcp != null) nativeStack.add(NativeOverlay.ReceiptPreview(rcp))
                    else Toast.makeText(context, err ?: "Struk belum tersedia", Toast.LENGTH_SHORT).show()
                }
            }
            "deeplink" -> {
                scope.launch {
                    val (res, err) = engine.resolveDeeplink(param)
                    if (res == null) {
                        Toast.makeText(context, err ?: "Tautan tidak valid", Toast.LENGTH_SHORT).show()
                        return@launch
                    }
                    when (res.targetType.lowercase()) {
                        "daget" -> nativeStack.add(NativeOverlay.Daget(res.targetValue))
                        "history" -> handleNativeTarget("history", "", isLoggedIn)
                        "topup" -> handleNativeTarget("topup", "", isLoggedIn)
                        "qris" -> handleNativeTarget("qris", "", isLoggedIn)
                        "membership" -> handleNativeTarget("membership", res.targetValue, isLoggedIn)
                        "page" -> {
                            nativeStack.clear()
                            val e = PageEntry(res.targetValue, "{}")
                            pageStack.add(e)
                            loadPageEntry(e)
                        }
                        else -> {
                            nativeStack.clear()
                            val e = PageEntry("produk", JSONObject(mapOf("id" to res.targetValue, "type" to res.targetType)).toString())
                            pageStack.add(e)
                            loadPageEntry(e)
                        }
                    }
                }
            }
        }
    }

    DisposableEffect(Unit) {
        onDispose { engine.stopNetworkMonitor() }
    }

    LaunchedEffect(Unit) {
        try {
            val snap = withContext(Dispatchers.IO) {
                runCatching { SkyzzFirebaseMessagingService.ensureChannels(context.applicationContext) }
                runCatching { engine.refreshSessionStateFromStorage() }
                val audit = engine.refreshSecurityState(forceRefresh = false)
                val hasPin = runCatching { engine.hasLocalAppPin() }.getOrDefault(false)
                val bioEnabled = runCatching { engine.isLocalBiometricEnabled() }.getOrDefault(false)
                val cfg = runCatching { engine.loadCachedBootstrap() }.getOrNull()
                val homeId = cfg?.navigation?.firstOrNull()?.target ?: cfg?.features?.homePageId ?: "beranda"
                val navKey = cfg?.navigation?.firstOrNull()?.navKey ?: "beranda"
                val page = if (cfg != null && cfg.user != null) runCatching { engine.loadCachedPage(homeId) }.getOrNull() else null
                runCatching {
                    engine.startNetworkMonitor {
                        scope.launch { runOnlineBootstrap(reloadCurrentPage = true, silent = true) }
                    }
                }
                ColdStartSnapshot(
                    config = cfg,
                    homeId = homeId,
                    navKey = navKey,
                    homePage = page,
                    audit = audit,
                    appUnlocked = !hasPin,
                    hasLocalPin = hasPin,
                    biometricEnabled = bioEnabled
                )
            }
            securityAudit = snap.audit
            localHasPin = snap.hasLocalPin
            localBiometricEnabled = snap.biometricEnabled
            appUnlocked = snap.appUnlocked
            val cachedCfg = snap.config
            if (cachedCfg != null) {
                val startPageId = if (cachedCfg.user != null) snap.homeId else "login"
                activeNavKey = if (cachedCfg.user != null) snap.navKey else "login"
                if (pageStack.isEmpty()) pageStack.add(PageEntry(startPageId, "{}"))
                if (cachedCfg.user != null && snap.homePage != null) activePage = snap.homePage
                bootState = BootState.Ready(cachedCfg)
                if (cachedCfg.user == null || snap.homePage == null) {
                    loadPageEntry(PageEntry(startPageId, "{}"))
                }
            }
            runOnlineBootstrap(silent = cachedCfg != null)
        } catch (ce: CancellationException) {
            throw ce
        } catch (_: Throwable) {
            if (bootState !is BootState.Ready) {
                bootState = BootState.Error(
                    ConnectionError.ServerUnreachable("Gagal memulai aplikasi. Ketuk Coba Lagi.")
                )
            }
        }
    }

    LaunchedEffect(engine) {
        engine.accountEventFlow.collect { ev ->
            when (ev) {
                is AccountTerminationEvent.Deleted -> {
                    suspendedInfo = null
                    deviceBlockedByApi = false
                    Toast.makeText(context, ev.message, Toast.LENGTH_LONG).show()
                    openLoginPage()
                    runOnlineBootstrap(reloadCurrentPage = false, silent = true)
                }
                is AccountTerminationEvent.Suspended -> {
                    suspendedInfo = ev.info
                }
                is AccountTerminationEvent.DeviceBlocked -> {
                    deviceBlockedByApi = true
                }
            }
        }
    }

    // Cold-start & warm-start notification intent router + periodic built-in Device-ID notification polling
    LaunchedEffect(readyCfg != null) {
        if (readyCfg == null) return@LaunchedEffect
        while (isActive) {
            delay(20_000L)
            try {
                val online = withContext(Dispatchers.IO) { engine.isInternetAvailable() }
                if (online) {
                    engine.syncPendingDeviceNotifications()
                }
            } catch (ce: CancellationException) {
                throw ce
            } catch (_: Throwable) {
            }
        }
    }
    LaunchedEffect(incomingIntent, readyCfg != null) {
        if (incomingIntent == null || readyCfg == null) return@LaunchedEffect
        val isLoggedIn = readyCfg.user != null
        if (!isLoggedIn) {
            openLoginPage()
            onIntentConsumed()
            return@LaunchedEffect
        }
        val notifPage = incomingIntent.getStringExtra("skyzz_target_page")
        val route = SkyzzFormatters.parseAppLink(incomingIntent.data)
        when {
            route is AppLinkRoute.OpenDaget -> nativeStack.add(NativeOverlay.Daget(route.code))
            route is AppLinkRoute.OpenAlias -> handleNativeTarget("deeplink", route.alias, isLoggedIn)
            route is AppLinkRoute.OpenCustomPage -> {
                nativeStack.clear()
                val e = PageEntry(route.pageId, route.paramsJson)
                pageStack.add(e)
                loadPageEntry(e)
            }
            route is AppLinkRoute.OpenNative -> handleNativeTarget(route.screen, route.param, isLoggedIn)
            !notifPage.isNullOrBlank() -> {
                nativeStack.clear()
                val e = PageEntry(notifPage, "{}")
                pageStack.add(e)
                loadPageEntry(e)
            }
        }
        onIntentConsumed()
    }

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
        // Hard Security Enforcement: Pre-Request VPN/Proxy/MITM-Cert/Sniffer/DevMode/Root/Tamper or Server Block -> Reject App
        val effectiveAudit = liveSecurityThreat ?: securityAudit
        val serverRejectedError = ((bootState as? BootState.Error)?.error as? ConnectionError.SecurityRejected)
            ?: (pageError as? ConnectionError.SecurityRejected)
        val serverRiskAction = readyCfg?.securityRisk?.action.orEmpty()
        val serverRiskDecision = readyCfg?.securityRisk?.decision.orEmpty()
        val serverPolicyRejected = serverRiskAction == "block_login" || serverRiskAction == "reject_app" || serverRiskDecision == "block"
        if (effectiveAudit?.hasFatalViolation == true || serverRejectedError != null || serverPolicyRejected) {
            val combinedViolations = buildList {
                effectiveAudit?.violations?.let { addAll(it) }
                val serverTriggers = serverRejectedError?.triggers
                    ?: readyCfg?.securityRisk?.triggers.orEmpty()
                serverTriggers.forEach { trig ->
                    if (none { it.code.equals(trig, ignoreCase = true) }) {
                        add(
                            SecurityViolation(
                                code = trig.uppercase(),
                                title = "Kebijakan Keamanan Server: ${trig.uppercase()}",
                                detail = serverRejectedError?.detail
                                    ?: readyCfg?.securityRisk?.message.orEmpty()
                            )
                        )
                    }
                }
            }
            SecurityRejectedScreen(
                violations = combinedViolations,
                serverReason = serverRejectedError?.detail ?: readyCfg?.securityRisk?.message.orEmpty(),
                onRecheck = {
                    scope.launch {
                        try {
                            val fresh = withContext(Dispatchers.IO) { engine.refreshSecurityState(forceRefresh = true) }
                            securityAudit = fresh
                            if (fresh.hasFatalViolation) {
                                Toast.makeText(
                                    context,
                                    "Nonaktifkan VPN, Proxy, Sertifikat MITM, Mode Pengembangan, atau Root terlebih dahulu.",
                                    Toast.LENGTH_SHORT
                                ).show()
                            } else {
                                pageError = null
                                runOnlineBootstrap(reloadCurrentPage = true)
                            }
                        } catch (ce: CancellationException) {
                            throw ce
                        } catch (_: Throwable) {
                            Toast.makeText(context, "Gagal memeriksa ulang status keamanan.", Toast.LENGTH_SHORT).show()
                        }
                    }
                },
                onExitApp = { activity.finishAffinity() }
            )
            return@SkyzzPediaTheme
        }

        val currentSuspended = suspendedInfo
        if (currentSuspended != null) {
            SuspendedAccountScreen(
                engine = engine,
                info = currentSuspended,
                onContactSupport = {
                    val wa = readyCfg?.adminWhatsapp?.filter(Char::isDigit).orEmpty()
                    val url = if (wa.isNotBlank()) "https://wa.me/$wa" else "${engine.webBaseUrl}/kebijakan-layanan"
                    openExternalSafe(url)
                },
                onLogout = {
                    if (!isLoggingOut) {
                        isLoggingOut = true
                        scope.launch {
                            try {
                                engine.callApiRaw(ShieldVault.pathAuthLogout(), "POST", "{}")
                                engine.clearSession()
                                GoogleAuthHelper.signOut(context)
                                suspendedInfo = null
                                openLoginPage()
                                runOnlineBootstrap(reloadCurrentPage = false, silent = true)
                            } finally {
                                isLoggingOut = false
                            }
                        }
                    }
                }
            )
            return@SkyzzPediaTheme
        }

        when (val st = bootState) {
            is BootState.Loading -> BootSkeletonScreen(statusMessage = st.statusMessage)
            is BootState.Error -> ConnectionErrorScreen(
                error = st.error,
                isRetrying = isRetrying,
                onRetry = { runOnlineBootstrap() }
            )
            is BootState.Ready -> {
                val cfg = st.config
                val isLoggedIn = cfg.user != null

                if (cfg.features.deviceBlocked || deviceBlockedByApi) {
                    DeviceBlockedScreen(
                        engine = engine,
                        onRetryBoot = {
                            deviceBlockedByApi = false
                            runOnlineBootstrap(reloadCurrentPage = true)
                        },
                        onContactOwner = {
                            val wa = cfg.adminWhatsapp.filter(Char::isDigit)
                            val url = if (wa.isNotBlank()) "https://wa.me/$wa" else "${engine.webBaseUrl}/kebijakan-layanan"
                            openExternalSafe(url)
                        }
                    )
                    return@SkyzzPediaTheme
                }
                if (cfg.maintenanceMode) {
                    MaintenanceScreen(message = cfg.maintenanceMessage, onRetry = { runOnlineBootstrap() })
                    return@SkyzzPediaTheme
                }
                if (cfg.versionControl.forceUpdate) {
                    ForceUpdateScreen(version = cfg.versionControl, onOpenUrl = { openExternalSafe(it) })
                    return@SkyzzPediaTheme
                }
                if (!appUnlocked && localHasPin && cfg.features.pinAppEnabled) {
                    PinLockScreen(
                        title = "Buka Skyzz Pedia",
                        subtitle = "Masukkan 6 digit PIN keamanan aplikasi Anda",
                        errorText = pinLockError,
                        showBiometric = localBiometricEnabled && cfg.features.biometricEnabled && Build.VERSION.SDK_INT >= Build.VERSION_CODES.P,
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

                // Back handler prioritizes native overlays first, then internal WebView page stack,
                // and returns signed-out users from register/daftar back to login.
                val currentLowerForBack = pageStack.lastOrNull()?.pageId?.lowercase().orEmpty()
                val isRegisterAtRoot = !isLoggedIn && currentLowerForBack in setOf("register", "daftar")
                BackHandler(enabled = nativeStack.isNotEmpty() || pageStack.size > 1 || isRegisterAtRoot) {
                    if (nativeStack.isNotEmpty()) {
                        nativeStack.removeAt(nativeStack.lastIndex)
                    } else if (pageStack.size > 1) {
                        pageStack.removeAt(pageStack.lastIndex)
                        loadPageEntry(pageStack.last())
                    } else if (isRegisterAtRoot) {
                        openLoginPage()
                    }
                }

                val bridgeActions = remember(cfg) {
                    object : SkyzzJsBridgeActions {
                        override fun onApiCall(method: String, path: String, bodyJson: String, callbackName: String) {
                            scope.launch {
                                val cleanAuthPath = path.substringBefore('?').trimEnd('/')
                                val authBase = ShieldVault.pathAuthLogin().substringBeforeLast("/").trimEnd('/')
                                val allowedAuthPaths = setOf(
                                    ShieldVault.pathAuthLogin().trimEnd('/'),
                                    ShieldVault.pathAuthRegister().trimEnd('/'),
                                    ShieldVault.pathAuthGoogle().trimEnd('/'),
                                    "$authBase/otp/send",
                                    "$authBase/otp/verify",
                                    "$authBase/device-appeal"
                                )
                                if (!isLoggedIn && cleanAuthPath !in allowedAuthPaths) {
                                    deliverJsCallback(
                                        callbackName,
                                        JSONObject(mapOf("success" to false, "message" to "Silakan login atau daftar untuk melanjutkan.", "error_code" to "AUTH_REQUIRED")).toString()
                                    )
                                    return@launch
                                }
                                val enrichedBody = if (method.equals("POST", true) && bodyJson.isNotBlank()) {
                                    runCatching {
                                        val j = JSONObject(bodyJson)
                                        if (!j.has("device_uuid")) j.put("device_uuid", engine.getDeviceUuid())
                                        j.toString()
                                    }.getOrDefault(bodyJson)
                                } else bodyJson

                                val (_, respBody) = engine.callApiRaw(path, method, enrichedBody.ifBlank { null })
                                deliverJsCallback(callbackName, respBody)

                                // Handle login success (sync config + FCM), DEVICE_BLOCKED, OTP_REQUIRED, or ACCOUNT_SUSPENDED
                                runCatching {
                                    val parsed = JSONObject(respBody)
                                    val errCode = parsed.optString("error_code")
                                    if (errCode == "DEVICE_BLOCKED") {
                                        activity.runOnUiThread { deviceBlockedByApi = true }
                                    } else if (errCode == "OTP_REQUIRED") {
                                        val errData = parsed.optJSONObject("data") ?: JSONObject()
                                        val reqEmail = runCatching { JSONObject(bodyJson).optString("email", "") }.getOrDefault("")
                                        val otpEmail = errData.optString("email", reqEmail)
                                        val purpose = errData.optString(
                                            "purpose",
                                            if (cleanAuthPath == ShieldVault.pathAuthRegister().trimEnd('/')) "register" else "login"
                                        )
                                        if (otpEmail.isNotBlank()) {
                                            activity.runOnUiThread { otpPromptState = otpEmail to purpose }
                                        }
                                    } else if (cleanAuthPath == ShieldVault.pathAuthLogin().trimEnd('/') ||
                                        cleanAuthPath == ShieldVault.pathAuthRegister().trimEnd('/') ||
                                        cleanAuthPath == ShieldVault.pathAuthGoogle().trimEnd('/')
                                    ) {
                                        if (parsed.optBoolean("success", false)) {
                                            runOnlineBootstrap(reloadCurrentPage = false)
                                        } else if (errCode == "ACCOUNT_SUSPENDED") {
                                            val errData = parsed.optJSONObject("data") ?: JSONObject()
                                            val reqEmail = runCatching { JSONObject(bodyJson).optString("email", "") }.getOrDefault("")
                                            activity.runOnUiThread {
                                                suspendedInfo = SuspendedAccountInfo(
                                                    email = errData.optString("email", reqEmail),
                                                    reason = errData.optString("suspension_reason", parsed.optString("message", "Akun ditangguhkan.")),
                                                    suspensionType = errData.optString("suspension_type", "temporary"),
                                                    suspendedAt = errData.optString("suspended_at", ""),
                                                    supportWhatsapp = cfg.adminWhatsapp
                                                )
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        override fun onOpenPage(pageId: String, paramsJson: String) {
                            activity.runOnUiThread {
                                val lower = pageId.lowercase()
                                if (!isLoggedIn && lower !in setOf("login", "register", "daftar")) {
                                    openLoginPage()
                                    return@runOnUiThread
                                }
                                if (lower == "daget") {
                                    nativeStack.add(NativeOverlay.Daget())
                                    return@runOnUiThread
                                }
                                if (lower == "qris" || lower == "qris_scanner") {
                                    handleNativeTarget("qris", "", isLoggedIn)
                                    return@runOnUiThread
                                }
                                if (lower == "qris_history") {
                                    handleNativeTarget("qris_history", "", isLoggedIn)
                                    return@runOnUiThread
                                }
                                if (lower == "membership" || lower == "membership_plans") {
                                    val pid = runCatching { JSONObject(paramsJson.ifBlank { "{}" }).optInt("membership_id", 0) }.getOrDefault(0)
                                    nativeStack.add(NativeOverlay.Membership(pid))
                                    return@runOnUiThread
                                }
                                if (lower == "topup" || lower == "topup_native") {
                                    if (!isLoggedIn) {
                                        openLoginPage()
                                        return@runOnUiThread
                                    }
                                    val pObj = runCatching { JSONObject(paramsJson.ifBlank { "{}" }) }.getOrNull()
                                    val amt = pObj?.optLong("amount", 0L) ?: 0L
                                    val linkedRef = pObj?.optString("linked_transaction_ref", "").orEmpty()
                                    nativeStack.add(NativeOverlay.Topup(initialAmount = amt, linkedTransactionRef = linkedRef))
                                    return@runOnUiThread
                                }
                                if (lower == "riwayat_native" || lower == "history_native") {
                                    handleNativeTarget("history", "", isLoggedIn)
                                    return@runOnUiThread
                                }
                                if (lower == "mutasi_native" || lower == "wallet_history") {
                                    handleNativeTarget("wallet_history", "", isLoggedIn)
                                    return@runOnUiThread
                                }
                                val normalizedParams = paramsJson.ifBlank { "{}" }
                                if (lower == "login") {
                                    nativeStack.clear()
                                    pageStack.clear()
                                    activeNavKey = "login"
                                    val entry = PageEntry("login", normalizedParams)
                                    pageStack.add(entry)
                                    loadPageEntry(entry)
                                    return@runOnUiThread
                                }
                                if (lower in setOf("register", "daftar")) {
                                    if (pageStack.lastOrNull()?.pageId?.lowercase() == lower) {
                                        return@runOnUiThread
                                    }
                                    val entry = PageEntry(lower, normalizedParams)
                                    pageStack.add(entry)
                                    loadPageEntry(entry)
                                    return@runOnUiThread
                                }
                                val currentTop = pageStack.lastOrNull()
                                if (currentTop != null && currentTop.pageId.equals(pageId, ignoreCase = true) && currentTop.paramsJson == normalizedParams) {
                                    return@runOnUiThread
                                }
                                val entry = PageEntry(pageId, normalizedParams)
                                pageStack.add(entry)
                                loadPageEntry(entry)
                            }
                        }

                        override fun onSwitchTab(navKey: String) {
                            activity.runOnUiThread {
                                if (!isLoggedIn) {
                                    openLoginPage()
                                    return@runOnUiThread
                                }
                                nativeStack.clear()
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
                                if (!isLoggedIn && pageStack.size <= 1) return@runOnUiThread
                                if (nativeStack.isNotEmpty()) {
                                    nativeStack.removeAt(nativeStack.lastIndex)
                                } else if (pageStack.size > 1) {
                                    pageStack.removeAt(pageStack.lastIndex)
                                    loadPageEntry(pageStack.last())
                                }
                            }
                        }

                        override fun onVerifyTrxPinAndRun(callbackName: String) {
                            activity.runOnUiThread {
                                if (!isLoggedIn) return@runOnUiThread
                                val needsPin = cfg.user?.hasTrxPin == true && cfg.features.pinTrxEnabled
                                if (needsPin) pendingTrxPinCallback = callbackName
                                else deliverJsCallback(callbackName, "{}")
                            }
                        }

                        override fun onPickProof(topupIdOrRef: String, callbackName: String) {
                            activity.runOnUiThread {
                                if (!isLoggedIn) return@runOnUiThread
                                pickerMode = PickerMode.PROOF
                                pendingUploadTarget = topupIdOrRef
                                pendingUploadCallback = callbackName
                                photoPickerLauncher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                            }
                        }

                        override fun onPickProfilePhoto(callbackName: String) {
                            activity.runOnUiThread {
                                if (!isLoggedIn) return@runOnUiThread
                                pickerMode = PickerMode.PROFILE_PHOTO
                                pendingUploadCallback = callbackName
                                photoPickerLauncher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                            }
                        }

                        override fun onOpenPinSetup() = activity.runOnUiThread { if (isLoggedIn) showPinSetup = true }
                        override fun onOpenAccountDeletion() = activity.runOnUiThread { if (isLoggedIn) showAccountDeletion = true }

                        override fun onLogout() {
                            if (!isLoggedIn || isLoggingOut) return
                            isLoggingOut = true
                            scope.launch {
                                try {
                                    engine.callApiRaw(ShieldVault.pathAuthLogout(), "POST", "{}")
                                    engine.clearSession()
                                    GoogleAuthHelper.signOut(context)
                                    nativeStack.clear()
                                    Toast.makeText(context, "Berhasil keluar akun", Toast.LENGTH_SHORT).show()
                                    runOnlineBootstrap(reloadCurrentPage = false)
                                } finally {
                                    isLoggingOut = false
                                }
                            }
                        }

                        override fun onRefreshConfig() = activity.runOnUiThread { runOnlineBootstrap(reloadCurrentPage = true) }
                        override fun onShowToast(message: String) = activity.runOnUiThread { Toast.makeText(context, message, Toast.LENGTH_SHORT).show() }
                        override fun onCopy(text: String) = activity.runOnUiThread { copyText(text) }
                        override fun onShare(title: String, text: String) = activity.runOnUiThread { shareText(title, text) }
                        override fun onOpenExternalUrl(url: String) = activity.runOnUiThread { if (isLoggedIn) openExternalSafe(url) }
                        override fun onOpenNative(screen: String, param: String) = activity.runOnUiThread {
                            if (isLoggedIn) handleNativeTarget(screen, param, isLoggedIn) else openLoginPage()
                        }
                        override fun onOpenDaget(code: String) = activity.runOnUiThread { if (isLoggedIn) nativeStack.add(NativeOverlay.Daget(code)) else openLoginPage() }
                        override fun onOpenReceipt(type: String, refId: String) = activity.runOnUiThread {
                            if (isLoggedIn) handleNativeTarget("receipt", refId, isLoggedIn) else openLoginPage()
                        }
                        override fun onOpenPermissions() = activity.runOnUiThread { if (isLoggedIn) nativeStack.add(NativeOverlay.PermissionsAndPrinter) }
                        override fun onSyncDeviceFcm() {
                            if (!isLoggedIn) return
                            scope.launch {
                                val ok = engine.syncDeviceAndFcmToken()
                                Toast.makeText(context, if (ok) "Device ID & FCM tersinkron" else "Gagal sinkronisasi", Toast.LENGTH_SHORT).show()
                            }
                        }
                        override fun onSetSession(accessToken: String, refreshToken: String) = activity.runOnUiThread {
                            if (accessToken.isNotBlank()) {
                                engine.saveSession(accessToken, refreshToken)
                                runOnlineBootstrap(reloadCurrentPage = false)
                            }
                        }
                        override fun onSetRecaptchaPass(passToken: String) = activity.runOnUiThread {
                            engine.setRecaptchaPassToken(passToken)
                        }
                        override fun onGoogleSignIn(callbackName: String) {
                            val webClientId = cfg.features.googleWebClientId.trim()
                            if (!cfg.features.googleLoginEnabled || webClientId.isBlank()) {
                                deliverJsCallback(
                                    callbackName,
                                    JSONObject(
                                        mapOf(
                                            "success" to false,
                                            "message" to "Masuk dengan Google belum diaktifkan."
                                        )
                                    ).toString()
                                )
                                return
                            }
                            scope.launch {
                                val signRes = GoogleAuthHelper.signIn(activity, webClientId)
                                val idToken = signRes.getOrElse { err ->
                                    deliverJsCallback(
                                        callbackName,
                                        JSONObject(
                                            mapOf(
                                                "success" to false,
                                                "message" to (err.message ?: "Gagal masuk dengan Google")
                                            )
                                        ).toString()
                                    )
                                    return@launch
                                }
                                val (_, respBody) = engine.loginWithGoogle(idToken)
                                deliverJsCallback(callbackName, respBody)
                                runCatching {
                                    val parsed = JSONObject(respBody)
                                    val errCode = parsed.optString("error_code")
                                    if (errCode == "DEVICE_BLOCKED") {
                                        activity.runOnUiThread { deviceBlockedByApi = true }
                                    } else if (parsed.optBoolean("success", false)) {
                                        runOnlineBootstrap(reloadCurrentPage = false)
                                    } else if (errCode == "ACCOUNT_SUSPENDED") {
                                        val accObj = parsed.optJSONObject("details")?.optJSONObject("account_status")
                                            ?: parsed.optJSONObject("data")
                                            ?: JSONObject()
                                        activity.runOnUiThread {
                                            suspendedInfo = SuspendedAccountInfo(
                                                email = accObj.optString("email", ""),
                                                reason = accObj.optString(
                                                    "reason",
                                                    accObj.optString("suspension_reason", parsed.optString("message", "Akun ditangguhkan."))
                                                ),
                                                suspensionType = accObj.optString("suspension_type", "temporary"),
                                                suspendedAt = accObj.optString("suspended_at", ""),
                                                supportWhatsapp = cfg.adminWhatsapp
                                            )
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                val activeOverlay = nativeStack.lastOrNull()
                val authPageIds = setOf("login", "register", "daftar")
                val currentPageLower = pageStack.lastOrNull()?.pageId?.lowercase().orEmpty()
                val isAuthPage = currentPageLower in authPageIds
                val showSubpageTopBar = isLoggedIn && !isAuthPage && (activeOverlay != null || pageStack.size > 1)

                Scaffold(
                    containerColor = MaterialTheme.colorScheme.background,
                    topBar = {
                        if (showSubpageTopBar) {
                            Surface(
                                color = MaterialTheme.colorScheme.surface,
                                tonalElevation = 2.dp,
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .statusBarsPadding()
                                        .padding(horizontal = 8.dp, vertical = 4.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    IconButton(
                                        onClick = {
                                            uiGuard.runGuarded {
                                                if (nativeStack.isNotEmpty()) nativeStack.removeAt(nativeStack.lastIndex)
                                                else if (pageStack.size > 1) {
                                                    pageStack.removeAt(pageStack.lastIndex)
                                                    loadPageEntry(pageStack.last())
                                                }
                                            }
                                        },
                                        modifier = Modifier.testTag("subpage_back_button")
                                    ) {
                                        Icon(Icons.AutoMirrored.Rounded.ArrowBack, contentDescription = "Kembali")
                                    }
                                    Spacer(Modifier.width(4.dp))
                                    Text(
                                        text = activeOverlay?.title ?: (activePage?.name ?: cfg.appName),
                                        style = MaterialTheme.typography.titleMedium,
                                        fontWeight = FontWeight.ExtraBold,
                                        modifier = Modifier.weight(1f)
                                    )
                                    if (activeOverlay == null && pageStack.size > 1) {
                                        IconButton(
                                            onClick = { uiGuard.runGuarded { triggerPullRefresh() } },
                                            modifier = Modifier.testTag("subpage_refresh_button")
                                        ) {
                                            Icon(Icons.Rounded.Refresh, contentDescription = "Muat Ulang")
                                        }
                                    }
                                }
                            }
                        }
                    },
                    bottomBar = {
                        if (isLoggedIn && !isAuthPage && activeOverlay == null && pageStack.size <= 1) {
                            DynamicBottomBar(
                                items = cfg.navigation,
                                activeNavKey = activeNavKey,
                                engine = engine,
                                onSelect = { nav ->
                                    uiGuard.runGuarded {
                                        if (nav.requiresLogin && !isLoggedIn) {
                                            openLoginPage()
                                            return@runGuarded
                                        }
                                        val parsedLink = SkyzzPageLinkParser.parse(nav.target, cfg.websiteUrl)
                                        when {
                                            parsedLink is ParsedCustomLink.CustomPage -> {
                                                activeNavKey = nav.navKey
                                                pageStack.clear()
                                                val entry = PageEntry(parsedLink.pageId, parsedLink.paramsJson)
                                                pageStack.add(entry)
                                                loadPageEntry(entry)
                                            }
                                            parsedLink is ParsedCustomLink.Daget -> nativeStack.add(NativeOverlay.Daget(parsedLink.code))
                                            parsedLink is ParsedCustomLink.Alias -> handleNativeTarget("deeplink", parsedLink.alias, isLoggedIn)
                                            parsedLink is ParsedCustomLink.Native -> handleNativeTarget(parsedLink.screen, parsedLink.param, isLoggedIn)
                                            nav.pageType == "url" -> openExternalSafe(nav.target)
                                            else -> {
                                                activeNavKey = nav.navKey
                                                pageStack.clear()
                                                val entry = PageEntry(nav.target, "{}")
                                                pageStack.add(entry)
                                                loadPageEntry(entry)
                                            }
                                        }
                                    }
                                }
                            )
                        }
                    }
                ) { innerPadding ->
                    Column(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(innerPadding)
                            .then(if (!showSubpageTopBar) Modifier.statusBarsPadding() else Modifier)
                            .then(if (!isLoggedIn || isAuthPage) Modifier.navigationBarsPadding().imePadding() else Modifier)
                    ) {
                        OfflineAlertBanner(
                            offlineStatus = offlineStatus,
                            dismissed = offlineAlertDismissed,
                            isRetrying = isRetrying,
                            onRetry = { runOnlineBootstrap(reloadCurrentPage = true, silent = false) },
                            onDismiss = { offlineAlertDismissed = true }
                        )
                        TopPullRefreshBar(visible = manualPullRefreshing)
                        Box(modifier = Modifier.weight(1f).fillMaxWidth()) {
                            when (activeOverlay) {
                            is NativeOverlay.TransactionHistory -> MemberTransactionHistoryScreen(
                                engine = engine,
                                onSelectTransaction = { ref -> nativeStack.add(NativeOverlay.TransactionDetail(ref)) }
                            )
                            is NativeOverlay.TransactionDetail -> TransactionDetailScreen(
                                engine = engine,
                                refId = activeOverlay.refId,
                                resellerLogoVersion = resellerLogoVersion,
                                onCopy = { copyText(it) },
                                onUploadProof = { ref ->
                                    pickerMode = PickerMode.PROOF
                                    pendingUploadTarget = ref
                                    pendingUploadCallback = ""
                                    photoPickerLauncher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                                },
                                onPickResellerLogo = {
                                    pickerMode = PickerMode.RESELLER_LOGO
                                    photoPickerLauncher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                                },
                                onOpenReceipt = { rcp -> nativeStack.add(NativeOverlay.ReceiptPreview(rcp)) },
                                onBuyAgain = { _ ->
                                    nativeStack.clear()
                                    val e = PageEntry(cfg.features.homePageId, "{}")
                                    pageStack.clear()
                                    pageStack.add(e)
                                    loadPageEntry(e)
                                }
                            )
                            is NativeOverlay.WalletHistory -> MemberWalletLedgerScreen(
                                engine = engine,
                                onOpenTransactionDetail = { ref -> nativeStack.add(NativeOverlay.TransactionDetail(ref)) }
                            )
                            is NativeOverlay.Topup -> TopupScreen(
                                engine = engine,
                                initialAmount = activeOverlay.initialAmount,
                                linkedTransactionRef = activeOverlay.linkedTransactionRef,
                                onCopy = { copyText(it) },
                                onOpenExternalUrl = { openExternalSafe(it) },
                                onOpenMotazrPayWebView = { payUrl, uuid ->
                                    nativeStack.add(NativeOverlay.MotazrPayWebView(payUrl, uuid))
                                },
                                onOpenMotazrDetail = { uuid -> nativeStack.add(NativeOverlay.MotazrPaymentDetail(uuid)) },
                                onOpenManualTopupDetail = { code -> nativeStack.add(NativeOverlay.TopupDetail(code)) },
                                onOpenInvoiceHistory = { nativeStack.add(NativeOverlay.PaymentHistory) },
                                onBalanceUpdated = { runOnlineBootstrap(reloadCurrentPage = true) }
                            )
                            is NativeOverlay.MotazrPaymentDetail -> MotazrPaymentDetailScreen(
                                engine = engine,
                                uuidOrRef = activeOverlay.uuidOrRef,
                                onCopy = { copyText(it) },
                                onOpenExternalUrl = { openExternalSafe(it) },
                                onOpenMotazrPayWebView = { payUrl, uuid ->
                                    nativeStack.add(NativeOverlay.MotazrPayWebView(payUrl, uuid))
                                },
                                onBalanceUpdated = { runOnlineBootstrap(reloadCurrentPage = true) },
                                onCreateNewTopup = {
                                    if (nativeStack.isNotEmpty()) nativeStack.removeAt(nativeStack.lastIndex)
                                    nativeStack.add(NativeOverlay.Topup())
                                }
                            )
                            is NativeOverlay.MotazrPayWebView -> MotazrPayWebViewScreen(
                                engine = engine,
                                paymentUrl = activeOverlay.paymentUrl,
                                invoiceUuidOrRef = activeOverlay.uuidOrRef,
                                onCompleted = { inv ->
                                    if (nativeStack.isNotEmpty()) nativeStack.removeAt(nativeStack.lastIndex)
                                    runOnlineBootstrap(reloadCurrentPage = true)
                                    if (inv != null && inv.uuid.isNotBlank()) {
                                        nativeStack.add(NativeOverlay.MotazrPaymentDetail(inv.uuid))
                                    }
                                },
                                onReturnBack = {
                                    if (nativeStack.isNotEmpty()) nativeStack.removeAt(nativeStack.lastIndex)
                                }
                            )
                            is NativeOverlay.PaymentHistory -> PaymentInvoiceHistoryScreen(
                                engine = engine,
                                onSelectInvoice = { uuid -> nativeStack.add(NativeOverlay.MotazrPaymentDetail(uuid)) }
                            )
                            is NativeOverlay.TopupHistory -> MemberTopupHistoryScreen(
                                engine = engine,
                                onSelectTopup = { code -> nativeStack.add(NativeOverlay.TopupDetail(code)) }
                            )
                            is NativeOverlay.TopupDetail -> TopupDetailScreen(
                                engine = engine,
                                topupCode = activeOverlay.topupCode,
                                onCopy = { copyText(it) },
                                onUploadProof = { code ->
                                    pickerMode = PickerMode.PROOF
                                    pendingUploadTarget = code
                                    pendingUploadCallback = ""
                                    photoPickerLauncher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                                },
                                onOpenReceipt = { rcp -> nativeStack.add(NativeOverlay.ReceiptPreview(rcp)) }
                            )
                            is NativeOverlay.Daget -> SkyzzDagetScreen(
                                engine = engine,
                                initialCode = activeOverlay.initialCode,
                                isLoggedIn = isLoggedIn,
                                onRequireLogin = { openLoginPage() },
                                onBalanceUpdated = { runOnlineBootstrap(reloadCurrentPage = true) },
                                onShare = { t, txt -> shareText(t, txt) },
                                onCopy = { copyText(it) }
                            )
                            is NativeOverlay.QrisScanner -> QrisScannerAndPayScreen(
                                engine = engine,
                                pinTrxEnabled = cfg.features.pinTrxEnabled,
                                onOpenHistory = { nativeStack.add(NativeOverlay.QrisHistory) },
                                onOpenReceipt = { rcp -> nativeStack.add(NativeOverlay.ReceiptPreview(rcp)) },
                                onBalanceUpdated = { runOnlineBootstrap(reloadCurrentPage = true) }
                            )
                            is NativeOverlay.QrisHistory -> QrisTransferHistoryScreen(
                                engine = engine,
                                onOpenReceipt = { rcp -> nativeStack.add(NativeOverlay.ReceiptPreview(rcp)) },
                                onBalanceUpdated = { runOnlineBootstrap(reloadCurrentPage = true) }
                            )
                            is NativeOverlay.Membership -> MembershipSubscriptionScreen(
                                engine = engine,
                                preselectedMembershipId = activeOverlay.preselectedId,
                                onOpenMotazrDetail = { uuid -> nativeStack.add(NativeOverlay.MotazrPaymentDetail(uuid)) },
                                onOpenMotazrPayWebView = { payUrl, uuid ->
                                    nativeStack.add(NativeOverlay.MotazrPayWebView(payUrl, uuid))
                                },
                                onOpenManualTopupDetail = { code -> nativeStack.add(NativeOverlay.TopupDetail(code)) },
                                onBalanceUpdated = { runOnlineBootstrap(reloadCurrentPage = true) }
                            )
                            is NativeOverlay.ReceiptPreview -> ReceiptPreviewScreen(
                                engine = engine,
                                receipt = activeOverlay.payload,
                                resellerLogoVersion = resellerLogoVersion,
                                onPickResellerLogo = {
                                    pickerMode = PickerMode.RESELLER_LOGO
                                    photoPickerLauncher.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
                                },
                                onOpenPrinterSettings = { nativeStack.add(NativeOverlay.PermissionsAndPrinter) }
                            )
                            is NativeOverlay.PermissionsAndPrinter -> PermissionsAndPrinterScreen(engine = engine)
                            null -> {
                                val rendered = activePage
                                val featuresJson = remember(cfg) { SkyzzEngine.buildFeaturesJson(cfg) }
                                val trustedHost = remember(cfg.websiteUrl) {
                                    runCatching { URI(cfg.websiteUrl).host?.lowercase() }.getOrNull()
                                        ?.takeIf { it.isNotBlank() }
                                        ?: ShieldVault.trustedHost().lowercase()
                                }
                                when {
                                    pageError != null -> ConnectionErrorScreen(
                                        error = pageError!!,
                                        isRetrying = pageLoading,
                                        onRetry = { if (pageStack.isNotEmpty()) loadPageEntry(pageStack.last()) else runOnlineBootstrap() }
                                    )
                                    rendered != null -> when (rendered.pageMode.lowercase()) {
                                        "webview_url" -> EmbeddedExternalPageScreen(
                                            page = rendered,
                                            baseUrl = cfg.websiteUrl,
                                            trustedHost = trustedHost,
                                            onOpenCustomLink = { parsedLink ->
                                                when (parsedLink) {
                                                    is ParsedCustomLink.CustomPage -> {
                                                        val e = PageEntry(parsedLink.pageId, parsedLink.paramsJson)
                                                        pageStack.add(e)
                                                        loadPageEntry(e)
                                                    }
                                                    is ParsedCustomLink.Daget -> nativeStack.add(NativeOverlay.Daget(parsedLink.code))
                                                    is ParsedCustomLink.Alias -> handleNativeTarget("deeplink", parsedLink.alias, isLoggedIn)
                                                    is ParsedCustomLink.Native -> handleNativeTarget(parsedLink.screen, parsedLink.param, isLoggedIn)
                                                }
                                            },
                                            onOpenExternalUrl = { openExternalSafe(it) },
                                            onPullRefresh = { triggerPullRefresh() }
                                        )
                                        "kotlin_spec" -> KotlinSpecPageRenderer(
                                            page = rendered,
                                            onNavigateTarget = { target ->
                                                when (val parsed = SkyzzPageLinkParser.parse(target, cfg.websiteUrl)) {
                                                    is ParsedCustomLink.CustomPage -> {
                                                        val e = PageEntry(parsed.pageId, parsed.paramsJson)
                                                        pageStack.add(e)
                                                        loadPageEntry(e)
                                                    }
                                                    is ParsedCustomLink.Daget -> nativeStack.add(NativeOverlay.Daget(parsed.code))
                                                    is ParsedCustomLink.Alias -> handleNativeTarget("deeplink", parsed.alias, isLoggedIn)
                                                    is ParsedCustomLink.Native -> handleNativeTarget(parsed.screen, parsed.param, isLoggedIn)
                                                    null -> if (target.startsWith("https://", true)) openExternalSafe(target)
                                                }
                                            },
                                            onRefresh = { triggerPullRefresh() }
                                        )
                                        else -> FullCustomWebView(
                                            html = rendered.html,
                                            baseUrl = cfg.websiteUrl,
                                            pageParamsJson = pageStack.lastOrNull()?.paramsJson ?: "{}",
                                            pageEnvelopeJson = rendered.rawEnvelopeJson,
                                            featuresJson = featuresJson,
                                            bridgeActions = bridgeActions,
                                            onPullRefresh = { triggerPullRefresh() },
                                            onWebViewReady = { wv -> activeWebView = wv },
                                            onWebViewDisposed = { wv -> if (activeWebView === wv) activeWebView = null }
                                        )
                                    }
                                    else -> BootSkeletonScreen("Memuat halaman...")
                                }
                                GlobalLoadingOverlay(
                                    config = cfg.loadingConfig,
                                    visible = pageLoading && rendered == null
                                )
                                if (pageLoading && rendered != null) {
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
                        }
                    }
                }

                if (showPinSetup) {
                    PinSetupDialog(
                        hasAppPin = localHasPin,
                        hasTrxPin = cfg.user?.hasTrxPin == true,
                        biometricEnabled = localBiometricEnabled,
                        onDismiss = { showPinSetup = false },
                        onSaveAppPin = { pin, cred ->
                            if (cfg.user == null) {
                                engine.saveLocalAppPin(pin)
                                localHasPin = pin.isNotBlank()
                                Toast.makeText(context, if (pin.isBlank()) "PIN aplikasi dihapus" else "PIN aplikasi disimpan", Toast.LENGTH_SHORT).show()
                            } else {
                                scope.launch {
                                    val payload = JSONObject().apply {
                                        put("type", "app")
                                        put("pin", pin)
                                        if (cred.isNotBlank()) {
                                            if (cred.length == 6 && cred.all(Char::isDigit)) put("current_pin", cred)
                                            else put("current_password", cred)
                                        }
                                    }
                                    val (code, body) = engine.callApiRaw(ShieldVault.pathAuthPin(), "POST", payload.toString())
                                    if (code in 200..299) {
                                        engine.saveLocalAppPin(pin)
                                        localHasPin = pin.isNotBlank()
                                        runOnlineBootstrap(reloadCurrentPage = true)
                                    }
                                    val msg = runCatching { JSONObject(body).optString("message") }
                                        .getOrDefault(if (code in 200..299) (if (pin.isBlank()) "PIN aplikasi dihapus" else "PIN aplikasi disimpan") else "Gagal memperbarui PIN aplikasi")
                                    Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                                }
                            }
                        },
                        onSaveTrxPin = { pin, cred ->
                            scope.launch {
                                val payload = JSONObject().apply {
                                    put("type", "trx")
                                    put("pin", pin)
                                    if (cred.isNotBlank()) {
                                        if (cred.length == 6 && cred.all(Char::isDigit)) put("current_pin", cred)
                                        else put("current_password", cred)
                                    }
                                }
                                val (code, body) = engine.callApiRaw(ShieldVault.pathAuthPin(), "POST", payload.toString())
                                val msg = runCatching { JSONObject(body).optString("message") }
                                    .getOrDefault(if (code in 200..299) "PIN transaksi disimpan" else "Gagal memperbarui PIN transaksi")
                                Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                                if (code in 200..299) {
                                    runOnlineBootstrap(reloadCurrentPage = true)
                                }
                            }
                        },
                        onToggleBiometric = { enabled ->
                            engine.setLocalBiometricEnabled(enabled)
                            localBiometricEnabled = enabled
                        }
                    )
                }

                val trxCb = pendingTrxPinCallback
                if (trxCb != null) {
                    TrxPinDialog(
                        onDismiss = { pendingTrxPinCallback = null },
                        onConfirm = { enteredPin ->
                            scope.launch {
                                val (code, body) = engine.callApiRaw(
                                    ShieldVault.pathAuthVerifyPin(),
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
                    if (!isLoggedIn) {
                        showAccountDeletion = false
                        openExternalSafe(cfg.accountDeletionUrl)
                    } else {
                        AutoAccountDeletionDialog(
                            hasTrxPin = cfg.user?.hasTrxPin == true,
                            onDismiss = { showAccountDeletion = false },
                            onConfirmDelete = { pw, pin, reason ->
                                showAccountDeletion = false
                                scope.launch {
                                    val (ok, msg) = engine.deleteAccountAutomatic(pw, pin, reason)
                                    Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                                    if (ok) {
                                        nativeStack.clear()
                                        runOnlineBootstrap(reloadCurrentPage = false)
                                    }
                                }
                            }
                        )
                    }
                }

                otpPromptState?.let { (otpEmail, otpPurpose) ->
                    EmailOtpDialog(
                        email = otpEmail,
                        purpose = otpPurpose,
                        engine = engine,
                        onDismiss = { otpPromptState = null },
                        onVerified = { verifiedCode ->
                            otpPromptState = null
                            activeWebView?.post {
                                val quotedCode = JSONObject.quote(verifiedCode)
                                runCatching {
                                    activeWebView?.evaluateJavascript(
                                        "if(window.onSkyzzEmailOtpVerified){window.onSkyzzEmailOtpVerified($quotedCode);}",
                                        null
                                    )
                                }
                            }
                        }
                    )
                }
            }
        }
    }
}

private data class ColdStartSnapshot(
    val config: AppBootstrapConfig?,
    val homeId: String,
    val navKey: String,
    val homePage: RenderedPage?,
    val audit: SecurityAuditReport,
    val appUnlocked: Boolean,
    val hasLocalPin: Boolean,
    val biometricEnabled: Boolean
)

private fun launchBiometricPrompt(
    activity: ComponentActivity,
    onSuccess: () -> Unit,
    onError: (String) -> Unit
) {
    if (Build.VERSION.SDK_INT < Build.VERSION_CODES.P) {
        onError("Biometrik membutuhkan Android 9 atau lebih baru")
        return
    }
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
        val bm = activity.getSystemService(android.hardware.biometrics.BiometricManager::class.java)
        val status = runCatching {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
                bm?.canAuthenticate(android.hardware.biometrics.BiometricManager.Authenticators.BIOMETRIC_WEAK)
            } else {
                @Suppress("DEPRECATION")
                bm?.canAuthenticate()
            }
        }.getOrNull()
        if (status != null && status != android.hardware.biometrics.BiometricManager.BIOMETRIC_SUCCESS) {
            onError("Sidik jari atau wajah belum terdaftar atau sensor tidak tersedia")
            return
        }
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
    } catch (_: Throwable) {
        onError("Sensor biometrik tidak tersedia di perangkat ini")
    }
}
