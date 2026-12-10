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
import androidx.compose.ui.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.core.AppBootstrapConfig
import com.example.core.AppLinkRoute
import com.example.core.ConnectionError
import com.example.core.EngineResult
import com.example.core.ParsedCustomLink
import com.example.core.ReceiptPayload
import com.example.core.RenderedPage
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
import com.example.ui.ForceUpdateScreen
import com.example.ui.MaintenanceScreen
import com.example.ui.MemberTopupHistoryScreen
import com.example.ui.MemberTransactionHistoryScreen
import com.example.ui.MemberWalletLedgerScreen
import com.example.ui.MotazrPaymentDetailScreen
import com.example.ui.OfflineAlertBanner
import com.example.ui.PaymentInvoiceHistoryScreen
import com.example.ui.PermissionsAndPrinterScreen
import com.example.ui.ReceiptPreviewScreen
import com.example.ui.SkyzzDagetScreen
import com.example.ui.SuspendedAccountScreen
import com.example.ui.TopupDetailScreen
import com.example.ui.TopupScreen
import com.example.ui.TransactionDetailScreen
import com.example.ui.dialogs.PinLockScreen
import com.example.ui.dialogs.PinSetupDialog
import com.example.ui.dialogs.TrxPinDialog
import com.example.ui.navigation.DynamicBottomBar
import com.example.ui.security.SecurityRejectedScreen
import com.example.ui.theme.SkyzzPediaTheme
import com.example.ui.webview.FullCustomWebView
import com.example.ui.webview.SkyzzJsBridgeActions
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import org.json.JSONObject

private data class PageEntry(
    val pageId: String,
    val paramsJson: String = "{}"
)

/**
 * Halaman yang boleh diakses tanpa sesi login.
 * Tambahkan alias login/register di sini jika ID halaman server berbeda.
 */
private fun isPublicAuthPage(pageId: String): Boolean {
    val page = pageId.trim().trim('/').lowercase()

    return page in setOf(
        "login",
        "register",
        "daftar",
        "masuk"
    ) || page.endsWith("/login") ||
        page.endsWith("/register") ||
        page.endsWith("/daftar") ||
        page.endsWith("/masuk")
}

private sealed class NativeOverlay(val title: String) {
    data object TransactionHistory : NativeOverlay("Riwayat Transaksi")
    data class TransactionDetail(val refId: String) : NativeOverlay("Detail Transaksi")
    data object WalletHistory : NativeOverlay("Mutasi Saldo")
    data class Topup(
        val initialAmount: Long = 0L,
        val linkedTransactionRef: String = ""
    ) : NativeOverlay("Top Up Saldo")
    data class MotazrPaymentDetail(val uuidOrRef: String) : NativeOverlay("Pembayaran MotaZR")
    data object PaymentHistory : NativeOverlay("Riwayat Pembayaran")
    data object TopupHistory : NativeOverlay("Riwayat Top Up")
    data class TopupDetail(val topupCode: String) : NativeOverlay("Detail Top Up")
    data class Daget(val initialCode: String = "") : NativeOverlay("Skyzz Daget")
    data class ReceiptPreview(val payload: ReceiptPayload) : NativeOverlay("Struk Resmi")
    data object PermissionsAndPrinter : NativeOverlay("Izin, Perangkat & Printer")
}

private sealed class BootState {
    data class Loading(val statusMessage: String) : BootState()
    data class Error(val error: ConnectionError) : BootState()
    data class Ready(val config: AppBootstrapConfig) : BootState()
}

private enum class PickerMode {
    PROOF,
    PROFILE_PHOTO,
    RESELLER_LOGO
}

class MainActivity : ComponentActivity() {

    private val pendingIntentState = mutableStateOf<Intent?>(null)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()

        SkyzzFirebaseMessagingService.ensureChannels(applicationContext)

        pendingIntentState.value = intent

        val engine = SkyzzEngine(applicationContext)

        setContent {
            SkyzzPediaApp(
                engine = engine,
                activity = this,
                incomingIntent = pendingIntentState.value,
                onIntentConsumed = {
                    pendingIntentState.value = null
                }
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
    val scope = rememberCoroutineScope()

    val initialCache = remember {
        engine.loadCachedBootstrap()
    }

    val initialHomeId = remember(initialCache) {
        initialCache?.navigation?.firstOrNull()?.target
            ?: initialCache?.features?.homePageId
            ?: "beranda"
    }

    val initialNavKey = remember(initialCache) {
        initialCache?.navigation?.firstOrNull()?.navKey ?: "beranda"
    }

    val initialIsLoggedIn = remember(initialCache) {
        initialCache?.user != null
    }

    val initialPageId = remember(initialCache) {
        if (initialIsLoggedIn) initialHomeId else "login"
    }

    val initialPage = remember(initialCache, initialPageId) {
        if (initialCache != null) {
            engine.loadCachedPage(initialPageId)
        } else {
            null
        }
    }

    var bootState by remember {
        mutableStateOf<BootState>(
            if (initialCache != null) {
                BootState.Ready(initialCache)
            } else {
                BootState.Loading("Memuat Skyzz Pedia...")
            }
        )
    }

    var isRetrying by remember { mutableStateOf(false) }

    var securityAudit by remember {
        mutableStateOf(engine.refreshSecurityState())
    }

    val liveSecurityThreat by engine.securityThreat.collectAsStateWithLifecycle()

    var appUnlocked by remember {
        mutableStateOf(!engine.hasLocalAppPin())
    }

    var pinLockError by remember {
        mutableStateOf<String?>(null)
    }

    val lifecycleOwner = LocalLifecycleOwner.current

    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_RESUME) {
                securityAudit = engine.refreshSecurityState()
            }
        }

        lifecycleOwner.lifecycle.addObserver(observer)

        onDispose {
            lifecycleOwner.lifecycle.removeObserver(observer)
        }
    }

    val offlineStatus by engine.offlineStatus.collectAsStateWithLifecycle()

    var offlineAlertDismissed by remember {
        mutableStateOf(false)
    }

    LaunchedEffect(offlineStatus.isOffline) {
        if (offlineStatus.isOffline) {
            offlineAlertDismissed = false
        }
    }

    // Navigation stack.
    val pageStack = remember {
        mutableStateListOf<PageEntry>().apply {
            if (initialCache != null) {
                add(PageEntry(initialPageId, "{}"))
            }
        }
    }

    val nativeStack = remember {
        mutableStateListOf<NativeOverlay>()
    }

    var activeNavKey by remember {
        mutableStateOf(
            if (initialIsLoggedIn) initialNavKey else "login"
        )
    }

    var activePage by remember {
        mutableStateOf(initialPage)
    }

    var pageLoading by remember {
        mutableStateOf(false)
    }

    var pageError by remember {
        mutableStateOf<ConnectionError?>(null)
    }

    var activeWebView by remember {
        mutableStateOf<WebView?>(null)
    }

    // Account and dialog states.
    var suspendedInfo by remember {
        mutableStateOf<SuspendedAccountInfo?>(null)
    }

    var showPinSetup by remember {
        mutableStateOf(false)
    }

    var pendingTrxPinCallback by remember {
        mutableStateOf<String?>(null)
    }

    var showAccountDeletion by remember {
        mutableStateOf(false)
    }

    // Photo Picker.
    var pickerMode by remember {
        mutableStateOf(PickerMode.PROOF)
    }

    var pendingUploadTarget by remember {
        mutableStateOf("")
    }

    var pendingUploadCallback by remember {
        mutableStateOf("")
    }

    var resellerLogoVersion by remember {
        mutableStateOf(0)
    }

    val notifPermLauncher =
        rememberLauncherForActivityResult(
            ActivityResultContracts.RequestPermission()
        ) { }

    LaunchedEffect(Unit) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            val granted = ContextCompat.checkSelfPermission(
                context,
                Manifest.permission.POST_NOTIFICATIONS
            ) == PackageManager.PERMISSION_GRANTED

            if (!granted) {
                notifPermLauncher.launch(
                    Manifest.permission.POST_NOTIFICATIONS
                )
            }
        }
    }

    fun deliverJsCallback(
        callbackName: String,
        payloadJson: String
    ) {
        if (callbackName.isBlank()) return

        val safeCb = callbackName.replace(
            Regex("[^a-zA-Z0-9_.]"),
            ""
        )

        if (safeCb.isBlank()) return

        val quoted = JSONObject.quote(payloadJson)

        activeWebView?.post {
            activeWebView?.evaluateJavascript(
                "if(window.$safeCb){window.$safeCb($quoted);}",
                null
            )
        }
    }

    fun copyText(text: String) {
        val cm = context.getSystemService(
            Context.CLIPBOARD_SERVICE
        ) as ClipboardManager

        cm.setPrimaryClip(
            ClipData.newPlainText("Skyzz Pedia", text)
        )

        Toast.makeText(
            context,
            "Disalin ke clipboard",
            Toast.LENGTH_SHORT
        ).show()
    }

    fun shareText(title: String, text: String) {
        val sendIntent = Intent(Intent.ACTION_SEND).apply {
            type = "text/plain"
            putExtra(Intent.EXTRA_SUBJECT, title)
            putExtra(Intent.EXTRA_TEXT, text)
        }

        context.startActivity(
            Intent.createChooser(sendIntent, title)
        )
    }

    fun openExternalSafe(url: String) {
        if (
            url.startsWith("https://") ||
            url.startsWith("mailto:") ||
            url.startsWith("tel:")
        ) {
            runCatching {
                context.startActivity(
                    Intent(Intent.ACTION_VIEW, Uri.parse(url))
                )
            }
        }
    }

    val photoPickerLauncher =
        rememberLauncherForActivityResult(
            ActivityResultContracts.PickVisualMedia()
        ) { uri: Uri? ->

            if (uri == null) {
                return@rememberLauncherForActivityResult
            }

            if (pickerMode == PickerMode.RESELLER_LOGO) {
                val savedPath = engine.saveResellerLogoFromUri(uri)
                resellerLogoVersion++

                Toast.makeText(
                    context,
                    if (savedPath != null) {
                        "Logo struk toko berhasil disimpan"
                    } else {
                        "Gagal membaca gambar logo"
                    },
                    Toast.LENGTH_SHORT
                ).show()

                return@rememberLauncherForActivityResult
            }

            scope.launch {
                Toast.makeText(
                    context,
                    "Mengunggah gambar...",
                    Toast.LENGTH_SHORT
                ).show()

                val (code, body) = when (pickerMode) {
                    PickerMode.PROOF -> {
                        val endpoint =
                            if (pendingUploadTarget.startsWith("TRX")) {
                                "${ShieldVault.pathTransactions()}/$pendingUploadTarget/proof"
                            } else {
                                "${ShieldVault.pathWalletTopup()}/$pendingUploadTarget/proof"
                            }

                        engine.uploadImageUri(
                            endpointPath = endpoint,
                            fieldName = "proof",
                            uri = uri
                        )
                    }

                    PickerMode.PROFILE_PHOTO -> {
                        val authBase =
                            ShieldVault.pathAuthLogin().substringBeforeLast("/")

                        engine.uploadImageUri(
                            endpointPath = "$authBase/profile/photo",
                            fieldName = "photo",
                            uri = uri
                        )
                    }

                    PickerMode.RESELLER_LOGO -> 200 to "{}"
                }

                deliverJsCallback(
                    pendingUploadCallback,
                    body
                )

                val msg = runCatching {
                    JSONObject(body).optString("message")
                }.getOrDefault(
                    if (code in 200..299) {
                        "Berhasil diunggah"
                    } else {
                        "Gagal mengunggah"
                    }
                )

                Toast.makeText(
                    context,
                    msg,
                    Toast.LENGTH_SHORT
                ).show()
            }
        }

    /**
     * Memaksa halaman non-auth kembali ke login ketika sesi tidak tersedia.
     */
    fun openLoginPage() {
        nativeStack.clear()
        pageStack.clear()

        activeNavKey = "login"
        pageError = null
        activeWebView = null

        val entry = PageEntry("login", "{}")

        pageStack.add(entry)
        loadPageEntryForLogin@ run {
            scope.launch {
                pageLoading = true

                when (
                    val result = engine.fetchCustomPage(
                        entry.pageId,
                        emptyMap()
                    )
                ) {
                    is EngineResult.Success -> {
                        activePage = result.data
                        pageError = null
                    }

                    is EngineResult.Failure -> {
                        pageError = result.error
                    }
                }

                pageLoading = false
            }
        }
    }

    /**
     * Semua pemanggilan halaman melewati pemeriksaan sesi.
     */
    fun loadPageEntry(entry: PageEntry) {
        val loggedIn = (
            bootState as? BootState.Ready
        )?.config?.user != null

        if (!loggedIn && !isPublicAuthPage(entry.pageId)) {
            nativeStack.clear()
            pageStack.clear()

            activeNavKey = "login"

            val loginEntry = PageEntry("login", "{}")
            pageStack.add(loginEntry)

            scope.launch {
                pageLoading = true

                when (
                    val result = engine.fetchCustomPage(
                        loginEntry.pageId,
                        emptyMap()
                    )
                ) {
                    is EngineResult.Success -> {
                        activePage = result.data
                        pageError = null
                    }

                    is EngineResult.Failure -> {
                        pageError = result.error
                    }
                }

                pageLoading = false
            }

            return
        }

        val paramsMap = buildMap<String, String> {
            runCatching {
                val obj = JSONObject(entry.paramsJson)

                obj.keys().forEach { key ->
                    put(key, obj.optString(key, ""))
                }
            }
        }

        val cached = engine.loadCachedPage(
            entry.pageId,
            paramsMap
        )

        if (cached != null) {
            activePage = cached
            pageError = null
        }

        scope.launch {
            pageLoading = cached == null

            if (cached == null) {
                pageError = null
            }

            when (
                val result = engine.fetchCustomPage(
                    entry.pageId,
                    paramsMap
                )
            ) {
                is EngineResult.Success -> {
                    activePage = result.data
                    pageError = null
                }

                is EngineResult.Failure -> {
                    if (
                        result.error is ConnectionError.SecurityRejected
                    ) {
                        pageError = result.error
                    } else if (
                        cached == null &&
                        (
                            activePage == null ||
                            activePage?.pageId != entry.pageId
                        )
                    ) {
                        pageError = result.error
                    }
                }
            }

            pageLoading = false
        }
    }

    fun handleNativeTarget(
        screen: String,
        param: String = "",
        isLoggedIn: Boolean
    ) {
        val key = screen.lowercase()

        // GLOBAL LOGIN GATE:
        // Tidak ada native screen yang boleh dibuka tanpa login.
        if (!isLoggedIn) {
            openLoginPage()
            return
        }

        when (key) {
            "history", "transactions", "riwayat" -> {
                nativeStack.add(
                    NativeOverlay.TransactionHistory
                )
            }

            "trx_detail", "transaction_detail" -> {
                if (param.isNotBlank()) {
                    nativeStack.add(
                        NativeOverlay.TransactionDetail(param)
                    )
                }
            }

            "wallet_history", "mutasi_native", "wallet_ledger", "ledger" -> {
                nativeStack.add(
                    NativeOverlay.WalletHistory
                )
            }

            "mutasi", "mutasi_saldo" -> {
                nativeStack.clear()

                val entry = PageEntry("mutasi", "{}")
                pageStack.add(entry)
                loadPageEntry(entry)
            }

            "topup", "topup_create" -> {
                val amount = param.toLongOrNull() ?: 0L

                nativeStack.add(
                    NativeOverlay.Topup(
                        initialAmount = amount
                    )
                )
            }

            "payment_detail", "motazr_detail" -> {
                if (param.isNotBlank()) {
                    nativeStack.add(
                        NativeOverlay.MotazrPaymentDetail(param)
                    )
                }
            }

            "payment_history", "payments" -> {
                nativeStack.add(
                    NativeOverlay.PaymentHistory
                )
            }

            "topup_history", "topups" -> {
                nativeStack.add(
                    NativeOverlay.TopupHistory
                )
            }

            "topup_detail" -> {
                if (param.isNotBlank()) {
                    nativeStack.add(
                        NativeOverlay.TopupDetail(param)
                    )
                }
            }

            "daget" -> {
                nativeStack.add(
                    NativeOverlay.Daget(param)
                )
            }

            "permissions", "printer", "settings" -> {
                nativeStack.add(
                    NativeOverlay.PermissionsAndPrinter
                )
            }

            "receipt" -> {
                scope.launch {
                    val (receipt, error) =
                        if (param.startsWith("TOP", ignoreCase = true)) {
                            engine.fetchTopupReceipt(param)
                        } else {
                            engine.fetchTransactionReceipt(param)
                        }

                    if (receipt != null) {
                        nativeStack.add(
                            NativeOverlay.ReceiptPreview(receipt)
                        )
                    } else {
                        Toast.makeText(
                            context,
                            error ?: "Struk belum tersedia",
                            Toast.LENGTH_SHORT
                        ).show()
                    }
                }
            }

            "deeplink" -> {
                scope.launch {
                    val (result, error) = engine.resolveDeeplink(param)

                    if (result == null) {
                        Toast.makeText(
                            context,
                            error ?: "Tautan tidak valid",
                            Toast.LENGTH_SHORT
                        ).show()

                        return@launch
                    }

                    when (result.targetType.lowercase()) {
                        "daget" -> {
                            nativeStack.add(
                                NativeOverlay.Daget(result.targetValue)
                            )
                        }

                        "history" -> {
                            handleNativeTarget(
                                "history",
                                "",
                                true
                            )
                        }

                        "topup" -> {
                            handleNativeTarget(
                                "topup",
                                "",
                                true
                            )
                        }

                        "page" -> {
                            nativeStack.clear()

                            val entry = PageEntry(
                                result.targetValue,
                                "{}"
                            )

                            pageStack.add(entry)
                            loadPageEntry(entry)
                        }

                        else -> {
                            nativeStack.clear()

                            val entry = PageEntry(
                                "produk",
                                JSONObject(
                                    mapOf(
                                        "id" to result.targetValue,
                                        "type" to result.targetType
                                    )
                                ).toString()
                            )

                            pageStack.add(entry)
                            loadPageEntry(entry)
                        }
                    }
                }
            }
        }
    }

    fun runOnlineBootstrap(
        reloadCurrentPage: Boolean = false,
        silent: Boolean = false
    ) {
        scope.launch {
            isRetrying = true

            if (
                bootState !is BootState.Ready &&
                !silent
            ) {
                bootState = BootState.Loading(
                    "Menghubungkan ke server..."
                )
            }

            when (
                val result = engine.bootstrapOnline { message ->
                    if (
                        bootState !is BootState.Ready &&
                        !silent
                    ) {
                        bootState = BootState.Loading(message)
                    }
                }
            ) {
                is EngineResult.Success -> {
                    val cfg = result.data

                    val previousConfig =
                        (bootState as? BootState.Ready)?.config

                    val wasLoggedIn =
                        previousConfig?.user != null

                    val previousCacheId =
                        previousConfig?.cacheId

                    bootState = BootState.Ready(cfg)

                    if (
                        cfg.securityRisk.message.isNotBlank() &&
                        cfg.securityRisk.action != "allow"
                    ) {
                        Toast.makeText(
                            context,
                            cfg.securityRisk.message,
                            Toast.LENGTH_LONG
                        ).show()
                    }

                    // Sinkronisasi notifikasi dan telemetry.
                    if (cfg.pendingNotifications.isNotEmpty()) {
                        launch {
                            engine.syncPendingDeviceNotifications(
                                cfg.pendingNotifications
                            )
                        }
                    }

                    launch {
                        engine.runBackgroundTelemetryAndNotifications()
                    }

                    val currentPageId =
                        pageStack.lastOrNull()?.pageId.orEmpty()

                    if (cfg.user == null) {
                        // Tidak memiliki sesi: wajib Login.
                        nativeStack.clear()

                        if (
                            pageStack.isEmpty() ||
                            !isPublicAuthPage(currentPageId)
                        ) {
                            pageStack.clear()

                            activeNavKey = "login"

                            val loginEntry = PageEntry(
                                "login",
                                "{}"
                            )

                            pageStack.add(loginEntry)
                            loadPageEntry(loginEntry)
                        } else if (
                            reloadCurrentPage ||
                            activePage == null
                        ) {
                            loadPageEntry(pageStack.last())
                        }
                    } else {
                        // Login berhasil atau sesi baru terdeteksi.
                        if (
                            !wasLoggedIn ||
                            isPublicAuthPage(currentPageId) ||
                            pageStack.isEmpty()
                        ) {
                            nativeStack.clear()

                            val firstTab =
                                cfg.navigation.firstOrNull()

                            val homeId =
                                firstTab?.target
                                    ?: cfg.features.homePageId

                            activeNavKey =
                                firstTab?.navKey ?: "beranda"

                            pageStack.clear()

                            val homeEntry = PageEntry(
                                homeId,
                                "{}"
                            )

                            pageStack.add(homeEntry)
                            loadPageEntry(homeEntry)
                        } else if (
                            reloadCurrentPage ||
                            activePage == null ||
                            activePage?.fromCache == true ||
                            previousCacheId != cfg.cacheId
                        ) {
                            loadPageEntry(pageStack.last())
                        }
                    }
                }

                is EngineResult.Failure -> {
                    val error = result.error

                    if (
                        error is ConnectionError.SecurityRejected ||
                        bootState !is BootState.Ready
                    ) {
                        bootState = BootState.Error(error)
                    } else {
                        offlineAlertDismissed = false

                        if (!silent) {
                            Toast.makeText(
                                context,
                                "Koneksi terputus — Menampilkan data cache (Mode Offline)",
                                Toast.LENGTH_SHORT
                            ).show()
                        }
                    }
                }
            }

            isRetrying = false
        }
    }

    DisposableEffect(Unit) {
        engine.startNetworkMonitor {
            scope.launch {
                runOnlineBootstrap(
                    reloadCurrentPage = true,
                    silent = true
                )
            }
        }

        onDispose {
            engine.stopNetworkMonitor()
        }
    }

    LaunchedEffect(Unit) {
        if (
            initialCache != null &&
            activePage == null
        ) {
            loadPageEntry(
                PageEntry(initialPageId, "{}")
            )
        }

        runOnlineBootstrap(
            silent = initialCache != null
        )
    }

    val readyCfg =
        (bootState as? BootState.Ready)?.config

    // Polling notifikasi.
    LaunchedEffect(readyCfg != null) {
        if (readyCfg == null) {
            return@LaunchedEffect
        }

        while (isActive) {
            delay(20_000L)

            if (engine.isInternetAvailable()) {
                engine.syncPendingDeviceNotifications()
            }
        }
    }

    // Deep link dan notifikasi.
    LaunchedEffect(incomingIntent, readyCfg != null) {
        if (
            incomingIntent == null ||
            readyCfg == null
        ) {
            return@LaunchedEffect
        }

        val isLoggedIn = readyCfg.user != null

        // GLOBAL GATE: seluruh deep link ditolak saat belum login.
        if (!isLoggedIn) {
            openLoginPage()
            onIntentConsumed()
            return@LaunchedEffect
        }

        val notifPage =
            incomingIntent.getStringExtra("skyzz_target_page")

        val route =
            SkyzzFormatters.parseAppLink(incomingIntent.data)

        when {
            route is AppLinkRoute.OpenDaget -> {
                nativeStack.add(
                    NativeOverlay.Daget(route.code)
                )
            }

            route is AppLinkRoute.OpenAlias -> {
                handleNativeTarget(
                    "deeplink",
                    route.alias,
                    isLoggedIn
                )
            }

            route is AppLinkRoute.OpenCustomPage -> {
                nativeStack.clear()

                val entry = PageEntry(
                    route.pageId,
                    route.paramsJson
                )

                pageStack.add(entry)
                loadPageEntry(entry)
            }

            route is AppLinkRoute.OpenNative -> {
                handleNativeTarget(
                    route.screen,
                    route.param,
                    isLoggedIn
                )
            }

            !notifPage.isNullOrBlank() -> {
                nativeStack.clear()

                val entry = PageEntry(
                    notifPage,
                    "{}"
                )

                pageStack.add(entry)
                loadPageEntry(entry)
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
        val effectiveAudit =
            liveSecurityThreat ?: securityAudit

        val serverRejectedError =
            (
                bootState as? BootState.Error
            )?.error as? ConnectionError.SecurityRejected
                ?: (pageError as? ConnectionError.SecurityRejected)

        val serverRiskAction =
            readyCfg?.securityRisk?.action.orEmpty()

        val serverRiskDecision =
            readyCfg?.securityRisk?.decision.orEmpty()

        val serverPolicyRejected =
            serverRiskAction == "block_login" ||
                serverRiskAction == "reject_app" ||
                serverRiskDecision == "block"

        if (
            effectiveAudit.hasFatalViolation ||
            serverRejectedError != null ||
            serverPolicyRejected
        ) {
            val combinedViolations = buildList {
                addAll(effectiveAudit.violations)

                val serverTriggers =
                    serverRejectedError?.triggers
                        ?: readyCfg?.securityRisk?.triggers.orEmpty()

                serverTriggers.forEach { trigger ->
                    if (
                        none {
                            it.code.equals(
                                trigger,
                                ignoreCase = true
                            )
                        }
                    ) {
                        add(
                            SecurityViolation(
                                code = trigger.uppercase(),
                                title = "Kebijakan Keamanan Server: ${trigger.uppercase()}",
                                detail = serverRejectedError?.detail
                                    ?: readyCfg?.securityRisk?.message.orEmpty()
                            )
                        )
                    }
                }
            }

            SecurityRejectedScreen(
                violations = combinedViolations,
                serverReason =
                    serverRejectedError?.detail
                        ?: readyCfg?.securityRisk?.message.orEmpty(),
                onRecheck = {
                    val fresh = engine.refreshSecurityState()
                    securityAudit = fresh

                    if (fresh.hasFatalViolation) {
                        Toast.makeText(
                            context,
                            "Nonaktifkan VPN, Proxy, Sertifikat MITM, Mode Pengembangan, atau Root terlebih dahulu.",
                            Toast.LENGTH_SHORT
                        ).show()
                    } else {
                        pageError = null
                        runOnlineBootstrap(
                            reloadCurrentPage = true
                        )
                    }
                },
                onExitApp = {
                    activity.finishAffinity()
                }
            )

            return@SkyzzPediaTheme
        }

        val currentSuspended = suspendedInfo

        if (currentSuspended != null) {
            SuspendedAccountScreen(
                engine = engine,
                info = currentSuspended,
                onContactSupport = {
                    val whatsapp =
                        readyCfg?.adminWhatsapp
                            ?.filter(Char::isDigit)
                            .orEmpty()

                    val url =
                        if (whatsapp.isNotBlank()) {
                            "https://wa.me/$whatsapp"
                        } else {
                            "${engine.webBaseUrl}/kebijakan-layanan"
                        }

                    openExternalSafe(url)
                },
                onBackToPublic = {
                    suspendedInfo = null
                }
            )

            return@SkyzzPediaTheme
        }

        when (val state = bootState) {
            is BootState.Loading -> {
                BootSkeletonScreen(
                    statusMessage = state.statusMessage
                )
            }

            is BootState.Error -> {
                ConnectionErrorScreen(
                    error = state.error,
                    isRetrying = isRetrying,
                    onRetry = {
                        runOnlineBootstrap()
                    }
                )
            }

            is BootState.Ready -> {
                val cfg = state.config
                val isLoggedIn = cfg.user != null

                if (cfg.maintenanceMode) {
                    MaintenanceScreen(
                        message = cfg.maintenanceMessage,
                        onRetry = {
                            runOnlineBootstrap()
                        }
                    )

                    return@SkyzzPediaTheme
                }

                if (cfg.versionControl.forceUpdate) {
                    ForceUpdateScreen(
                        version = cfg.versionControl,
                        onOpenUrl = {
                            openExternalSafe(it)
                        }
                    )

                    return@SkyzzPediaTheme
                }

                if (
                    !appUnlocked &&
                    engine.hasLocalAppPin() &&
                    cfg.features.pinAppEnabled
                ) {
                    PinLockScreen(
                        title = "Buka Skyzz Pedia",
                        subtitle = "Masukkan 6 digit PIN keamanan aplikasi Anda",
                        errorText = pinLockError,
                        showBiometric =
                            engine.isLocalBiometricEnabled() &&
                                cfg.features.biometricEnabled &&
                                Build.VERSION.SDK_INT >= Build.VERSION_CODES.P,
                        onBiometricClick = {
                            launchBiometricPrompt(
                                activity,
                                onSuccess = {
                                    appUnlocked = true
                                    pinLockError = null
                                },
                                onError = {
                                    pinLockError = it
                                }
                            )
                        },
                        onPinComplete = { entered ->
                            if (engine.verifyLocalAppPin(entered)) {
                                appUnlocked = true
                                pinLockError = null
                            } else {
                                pinLockError =
                                    "PIN aplikasi salah. Coba lagi."
                            }
                        }
                    )

                    return@SkyzzPediaTheme
                }

                val currentPageId =
                    pageStack.lastOrNull()?.pageId.orEmpty()

                // Perlindungan UI tambahan.
                // Jika state belum login dan halaman bukan auth,
                // jangan render WebView atau native screen.
                if (
                    !isLoggedIn &&
                    !isPublicAuthPage(currentPageId)
                ) {
                    LaunchedEffect(isLoggedIn, currentPageId) {
                        openLoginPage()
                    }

                    BootSkeletonScreen(
                        statusMessage = "Silakan login untuk melanjutkan..."
                    )

                    return@SkyzzPediaTheme
                }

                // Jika logout, jangan biarkan overlay lama tertinggal.
                LaunchedEffect(isLoggedIn) {
                    if (!isLoggedIn) {
                        nativeStack.clear()
                    }
                }

                BackHandler(
                    enabled =
                        nativeStack.isNotEmpty() ||
                            (
                                isLoggedIn &&
                                    pageStack.size > 1
                            )
                ) {
                    if (nativeStack.isNotEmpty()) {
                        nativeStack.removeAt(
                            nativeStack.lastIndex
                        )
                    } else if (
                        isLoggedIn &&
                        pageStack.size > 1
                    ) {
                        pageStack.removeAt(
                            pageStack.lastIndex
                        )

                        loadPageEntry(pageStack.last())
                    }
                }

                val bridgeActions = remember(cfg, isLoggedIn) {
                    object : SkyzzJsBridgeActions {

                        override fun onApiCall(
                            method: String,
                            path: String,
                            bodyJson: String,
                            callbackName: String
                        ) {
                            scope.launch {
                                val enrichedBody =
                                    if (
                                        method.equals("POST", true) &&
                                        bodyJson.isNotBlank()
                                    ) {
                                        runCatching {
                                            val json =
                                                JSONObject(bodyJson)

                                            if (!json.has("device_uuid")) {
                                                json.put(
                                                    "device_uuid",
                                                    engine.getDeviceUuid()
                                                )
                                            }

                                            json.toString()
                                        }.getOrDefault(bodyJson)
                                    } else {
                                        bodyJson
                                    }

                                val (_, responseBody) =
                                    engine.callApiRaw(
                                        path,
                                        method,
                                        enrichedBody.ifBlank { null }
                                    )

                                deliverJsCallback(
                                    callbackName,
                                    responseBody
                                )

                                // Login/register/Google login.
                                if (
                                    path == ShieldVault.pathAuthLogin() ||
                                    path == ShieldVault.pathAuthRegister() ||
                                    path == ShieldVault.pathAuthGoogle()
                                ) {
                                    runCatching {
                                        val parsed =
                                            JSONObject(responseBody)

                                        if (
                                            parsed.optBoolean(
                                                "success",
                                                false
                                            )
                                        ) {
                                            runOnlineBootstrap(
                                                reloadCurrentPage = false
                                            )
                                        } else if (
                                            parsed.optString(
                                                "error_code"
                                            ) == "ACCOUNT_SUSPENDED"
                                        ) {
                                            val errorData =
                                                parsed.optJSONObject("data")
                                                    ?: JSONObject()

                                            val requestEmail =
                                                runCatching {
                                                    JSONObject(bodyJson)
                                                        .optString("email", "")
                                                }.getOrDefault("")

                                            activity.runOnUiThread {
                                                suspendedInfo =
                                                    SuspendedAccountInfo(
                                                        email = errorData.optString(
                                                            "email",
                                                            requestEmail
                                                        ),
                                                        reason = errorData.optString(
                                                            "suspension_reason",
                                                            parsed.optString(
                                                                "message",
                                                                "Akun ditangguhkan."
                                                            )
                                                        ),
                                                        suspensionType = errorData.optString(
                                                            "suspension_type",
                                                            "temporary"
                                                        ),
                                                        suspendedAt = errorData.optString(
                                                            "suspended_at",
                                                            ""
                                                        ),
                                                        supportWhatsapp =
                                                            cfg.adminWhatsapp
                                                    )
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        override fun onOpenPage(
                            pageId: String,
                            paramsJson: String
                        ) {
                            activity.runOnUiThread {
                                // GLOBAL LOGIN GATE.
                                if (
                                    !isLoggedIn &&
                                    !isPublicAuthPage(pageId)
                                ) {
                                    openLoginPage()
                                    return@runOnUiThread
                                }

                                val lower = pageId.lowercase()

                                if (lower == "daget") {
                                    if (isLoggedIn) {
                                        nativeStack.add(
                                            NativeOverlay.Daget()
                                        )
                                    } else {
                                        openLoginPage()
                                    }

                                    return@runOnUiThread
                                }

                                if (
                                    lower == "topup" ||
                                    lower == "topup_native"
                                ) {
                                    if (!isLoggedIn) {
                                        openLoginPage()
                                        return@runOnUiThread
                                    }

                                    val params =
                                        runCatching {
                                            JSONObject(
                                                paramsJson.ifBlank { "{}" }
                                            )
                                        }.getOrNull()

                                    val amount =
                                        params?.optLong(
                                            "amount",
                                            0L
                                        ) ?: 0L

                                    val linkedRef =
                                        params?.optString(
                                            "linked_transaction_ref",
                                            ""
                                        ).orEmpty()

                                    nativeStack.add(
                                        NativeOverlay.Topup(
                                            initialAmount = amount,
                                            linkedTransactionRef = linkedRef
                                        )
                                    )

                                    return@runOnUiThread
                                }

                                if (
                                    lower == "riwayat_native" ||
                                    lower == "history_native"
                                ) {
                                    handleNativeTarget(
                                        "history",
                                        "",
                                        isLoggedIn
                                    )

                                    return@runOnUiThread
                                }

                                if (
                                    lower == "mutasi_native" ||
                                    lower == "wallet_history"
                                ) {
                                    handleNativeTarget(
                                        "wallet_history",
                                        "",
                                        isLoggedIn
                                    )

                                    return@runOnUiThread
                                }

                                val entry = PageEntry(
                                    pageId,
                                    paramsJson.ifBlank { "{}" }
                                )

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

                                val nav = cfg.navigation.find {
                                    it.navKey == navKey ||
                                        it.target == navKey
                                }

                                if (nav != null) {
                                    activeNavKey = nav.navKey

                                    pageStack.clear()

                                    val entry = PageEntry(
                                        nav.target,
                                        "{}"
                                    )

                                    pageStack.add(entry)
                                    loadPageEntry(entry)
                                } else {
                                    pageStack.clear()

                                    val entry = PageEntry(
                                        navKey,
                                        "{}"
                                    )

                                    pageStack.add(entry)
                                    loadPageEntry(entry)
                                }
                            }
                        }

                        override fun onGoBack() {
                            activity.runOnUiThread {
                                if (nativeStack.isNotEmpty()) {
                                    nativeStack.removeAt(
                                        nativeStack.lastIndex
                                    )
                                } else if (
                                    isLoggedIn &&
                                    pageStack.size > 1
                                ) {
                                    pageStack.removeAt(
                                        pageStack.lastIndex
                                    )

                                    loadPageEntry(pageStack.last())
                                } else if (!isLoggedIn) {
                                    openLoginPage()
                                }
                            }
                        }

                        override fun onVerifyTrxPinAndRun(
                            callbackName: String
                        ) {
                            activity.runOnUiThread {
                                if (!isLoggedIn) {
                                    openLoginPage()
                                    return@runOnUiThread
                                }

                                val needsPin =
                                    cfg.user?.hasTrxPin == true &&
                                        cfg.features.pinTrxEnabled

                                if (needsPin) {
                                    pendingTrxPinCallback =
                                        callbackName
                                } else {
                                    deliverJsCallback(
                                        callbackName,
                                        "{}"
                                    )
                                }
                            }
                        }

                        override fun onPickProof(
                            topupIdOrRef: String,
                            callbackName: String
                        ) {
                            activity.runOnUiThread {
                                if (!isLoggedIn) {
                                    openLoginPage()
                                    return@runOnUiThread
                                }

                                pickerMode = PickerMode.PROOF
                                pendingUploadTarget = topupIdOrRef
                                pendingUploadCallback = callbackName

                                photoPickerLauncher.launch(
                                    PickVisualMediaRequest(
                                        ActivityResultContracts.PickVisualMedia.ImageOnly
                                    )
                                )
                            }
                        }

                        override fun onPickProfilePhoto(
                            callbackName: String
                        ) {
                            activity.runOnUiThread {
                                if (!isLoggedIn) {
                                    openLoginPage()
                                    return@runOnUiThread
                                }

                                pickerMode = PickerMode.PROFILE_PHOTO
                                pendingUploadCallback = callbackName

                                photoPickerLauncher.launch(
                                    PickVisualMediaRequest(
                                        ActivityResultContracts.PickVisualMedia.ImageOnly
                                    )
                                )
                            }
                        }

                        override fun onOpenPinSetup() {
                            activity.runOnUiThread {
                                if (isLoggedIn) {
                                    showPinSetup = true
                                } else {
                                    openLoginPage()
                                }
                            }
                        }

                        override fun onOpenAccountDeletion() {
                            activity.runOnUiThread {
                                if (isLoggedIn) {
                                    showAccountDeletion = true
                                } else {
                                    openLoginPage()
                                }
                            }
                        }

                        override fun onLogout() {
                            scope.launch {
                                engine.callApiRaw(
                                    ShieldVault.pathAuthLogout(),
                                    "POST",
                                    "{}"
                                )

                                engine.clearSession()

                                nativeStack.clear()
                                pageStack.clear()
                                activePage = null
                                activeWebView = null
                                pageError = null
                                activeNavKey = "login"

                                Toast.makeText(
                                    context,
                                    "Berhasil keluar akun",
                                    Toast.LENGTH_SHORT
                                ).show()

                                runOnlineBootstrap(
                                    reloadCurrentPage = false
                                )
                            }
                        }

                        override fun onRefreshConfig() {
                            activity.runOnUiThread {
                                runOnlineBootstrap(
                                    reloadCurrentPage = true
                                )
                            }
                        }

                        override fun onShowToast(message: String) {
                            activity.runOnUiThread {
                                Toast.makeText(
                                    context,
                                    message,
                                    Toast.LENGTH_SHORT
                                ).show()
                            }
                        }

                        override fun onCopy(text: String) {
                            activity.runOnUiThread {
                                copyText(text)
                            }
                        }

                        override fun onShare(
                            title: String,
                            text: String
                        ) {
                            activity.runOnUiThread {
                                shareText(title, text)
                            }
                        }

                        override fun onOpenExternalUrl(url: String) {
                            activity.runOnUiThread {
                                openExternalSafe(url)
                            }
                        }

                        override fun onOpenNative(
                            screen: String,
                            param: String
                        ) {
                            activity.runOnUiThread {
                                handleNativeTarget(
                                    screen,
                                    param,
                                    isLoggedIn
                                )
                            }
                        }

                        override fun onOpenDaget(code: String) {
                            activity.runOnUiThread {
                                if (isLoggedIn) {
                                    nativeStack.add(
                                        NativeOverlay.Daget(code)
                                    )
                                } else {
                                    openLoginPage()
                                }
                            }
                        }

                        override fun onOpenReceipt(
                            type: String,
                            refId: String
                        ) {
                            activity.runOnUiThread {
                                handleNativeTarget(
                                    "receipt",
                                    refId,
                                    isLoggedIn
                                )
                            }
                        }

                        override fun onOpenPermissions() {
                            activity.runOnUiThread {
                                if (isLoggedIn) {
                                    nativeStack.add(
                                        NativeOverlay.PermissionsAndPrinter
                                    )
                                } else {
                                    openLoginPage()
                                }
                            }
                        }

                        override fun onSyncDeviceFcm() {
                            if (!isLoggedIn) {
                                activity.runOnUiThread {
                                    openLoginPage()
                                }
                                return
                            }

                            scope.launch {
                                val ok =
                                    engine.syncDeviceAndFcmToken()

                                Toast.makeText(
                                    context,
                                    if (ok) {
                                        "Device ID & FCM tersinkron"
                                    } else {
                                        "Gagal sinkronisasi"
                                    },
                                    Toast.LENGTH_SHORT
                                ).show()
                            }
                        }

                        override fun onSetSession(
                            accessToken: String,
                            refreshToken: String
                        ) {
                            if (accessToken.isNotBlank()) {
                                engine.saveSession(
                                    accessToken,
                                    refreshToken
                                )

                                scope.launch {
                                    engine.syncDeviceAndFcmToken()

                                    runOnlineBootstrap(
                                        reloadCurrentPage = false
                                    )
                                }
                            }
                        }

                        override fun onSetRecaptchaPass(
                            passToken: String
                        ) {
                            engine.setRecaptchaPassToken(passToken)
                        }
                    }
                }

                val activeOverlay =
                    nativeStack.lastOrNull()

                val showSubpageTopBar =
                    activeOverlay != null ||
                        (
                            isLoggedIn &&
                                pageStack.size > 1
                        )

                Scaffold(
                    containerColor =
                        MaterialTheme.colorScheme.background,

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
                                        .padding(
                                            horizontal = 8.dp,
                                            vertical = 4.dp
                                        ),
                                    verticalAlignment =
                                        Alignment.CenterVertically
                                ) {
                                    IconButton(
                                        onClick = {
                                            if (nativeStack.isNotEmpty()) {
                                                nativeStack.removeAt(
                                                    nativeStack.lastIndex
                                                )
                                            } else if (
                                                isLoggedIn &&
                                                pageStack.size > 1
                                            ) {
                                                pageStack.removeAt(
                                                    pageStack.lastIndex
                                                )

                                                loadPageEntry(
                                                    pageStack.last()
                                                )
                                            } else if (!isLoggedIn) {
                                                openLoginPage()
                                            }
                                        },
                                        modifier = Modifier.testTag(
                                            "subpage_back_button"
                                        )
                                    ) {
                                        Icon(
                                            Icons.AutoMirrored.Rounded.ArrowBack,
                                            contentDescription = "Kembali"
                                        )
                                    }

                                    Spacer(
                                        Modifier.width(4.dp)
                                    )

                                    Text(
                                        text =
                                            activeOverlay?.title
                                                ?: (
                                                    activePage?.name
                                                        ?: cfg.appName
                                                    ),
                                        style =
                                            MaterialTheme.typography.titleMedium,
                                        fontWeight = FontWeight.ExtraBold,
                                        modifier = Modifier.weight(1f)
                                    )

                                    if (
                                        activeOverlay == null &&
                                        isLoggedIn &&
                                        pageStack.size > 1
                                    ) {
                                        IconButton(
                                            onClick = {
                                                loadPageEntry(
                                                    pageStack.last()
                                                )
                                            },
                                            modifier = Modifier.testTag(
                                                "subpage_refresh_button"
                                            )
                                        ) {
                                            Icon(
                                                Icons.Rounded.Refresh,
                                                contentDescription = "Muat Ulang"
                                            )
                                        }
                                    }
                                }
                            }
                        }
                    },

                    bottomBar = {
                        // Bottom navigation hanya tampil jika sudah login.
                        if (
                            isLoggedIn &&
                            activeOverlay == null &&
                            pageStack.size <= 1
                        ) {
                            DynamicBottomBar(
                                items = cfg.navigation,
                                activeNavKey = activeNavKey,
                                engine = engine,
                                onSelect = { nav ->
                                    if (!isLoggedIn) {
                                        openLoginPage()
                                        return@DynamicBottomBar
                                    }

                                    val parsedLink =
                                        SkyzzPageLinkParser.parse(
                                            nav.target,
                                            cfg.websiteUrl
                                        )

                                    when {
                                        parsedLink is ParsedCustomLink.CustomPage -> {
                                            activeNavKey = nav.navKey
                                            pageStack.clear()

                                            val entry = PageEntry(
                                                parsedLink.pageId,
                                                parsedLink.paramsJson
                                            )

                                            pageStack.add(entry)
                                            loadPageEntry(entry)
                                        }

                                        parsedLink is ParsedCustomLink.Daget -> {
                                            nativeStack.add(
                                                NativeOverlay.Daget(
                                                    parsedLink.code
                                                )
                                            )
                                        }

                                        parsedLink is ParsedCustomLink.Alias -> {
                                            handleNativeTarget(
                                                "deeplink",
                                                parsedLink.alias,
                                                isLoggedIn
                                            )
                                        }

                                        parsedLink is ParsedCustomLink.Native -> {
                                            handleNativeTarget(
                                                parsedLink.screen,
                                                parsedLink.param,
                                                isLoggedIn
                                            )
                                        }

                                        nav.pageType == "url" -> {
                                            openExternalSafe(nav.target)
                                        }

                                        else -> {
                                            activeNavKey = nav.navKey
                                            pageStack.clear()

                                            val entry = PageEntry(
                                                nav.target,
                                                "{}"
                                            )

                                            pageStack.add(entry)
                                            loadPageEntry(entry)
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
                            .then(
                                if (!showSubpageTopBar) {
                                    Modifier.statusBarsPadding()
                                } else {
                                    Modifier
                                }
                            )
                    ) {

                        OfflineAlertBanner(
                            offlineStatus = offlineStatus,
                            dismissed = offlineAlertDismissed,
                            isRetrying = isRetrying,
                            onRetry = {
                                runOnlineBootstrap(
                                    reloadCurrentPage = true,
                                    silent = false
                                )
                            },
                            onDismiss = {
                                offlineAlertDismissed = true
                            }
                        )

                        Box(
                            modifier = Modifier
                                .weight(1f)
                                .fillMaxWidth()
                        ) {
                            when (activeOverlay) {

                                is NativeOverlay.TransactionHistory -> {
                                    MemberTransactionHistoryScreen(
                                        engine = engine,
                                        onSelectTransaction = { ref ->
                                            nativeStack.add(
                                                NativeOverlay.TransactionDetail(ref)
                                            )
                                        }
                                    )
                                }

                                is NativeOverlay.TransactionDetail -> {
                                    TransactionDetailScreen(
                                        engine = engine,
                                        refId = activeOverlay.refId,
                                        resellerLogoVersion = resellerLogoVersion,
                                        onCopy = {
                                            copyText(it)
                                        },
                                        onUploadProof = { ref ->
                                            pickerMode = PickerMode.PROOF
                                            pendingUploadTarget = ref
                                            pendingUploadCallback = ""

                                            photoPickerLauncher.launch(
                                                PickVisualMediaRequest(
                                                    ActivityResultContracts.PickVisualMedia.ImageOnly
                                                )
                                            )
                                        },
                                        onPickResellerLogo = {
                                            pickerMode = PickerMode.RESELLER_LOGO

                                            photoPickerLauncher.launch(
                                                PickVisualMediaRequest(
                                                    ActivityResultContracts.PickVisualMedia.ImageOnly
                                                )
                                            )
                                        },
                                        onOpenReceipt = { receipt ->
                                            nativeStack.add(
                                                NativeOverlay.ReceiptPreview(receipt)
                                            )
                                        },
                                        onBuyAgain = { _ ->
                                            nativeStack.clear()

                                            val entry = PageEntry(
                                                cfg.features.homePageId,
                                                "{}"
                                            )

                                            pageStack.clear()
                                            pageStack.add(entry)
                                            loadPageEntry(entry)
                                        }
                                    )
                                }

                                is NativeOverlay.WalletHistory -> {
                                    MemberWalletLedgerScreen(
                                        engine = engine,
                                        onOpenTransactionDetail = { ref ->
                                            nativeStack.add(
                                                NativeOverlay.TransactionDetail(ref)
                                            )
                                        }
                                    )
                                }

                                is NativeOverlay.Topup -> {
                                    TopupScreen(
                                        engine = engine,
                                        initialAmount = activeOverlay.initialAmount,
                                        linkedTransactionRef =
                                            activeOverlay.linkedTransactionRef,
                                        onCopy = {
                                            copyText(it)
                                        },
                                        onOpenExternalUrl = {
                                            openExternalSafe(it)
                                        },
                                        onOpenMotazrDetail = { uuid ->
                                            nativeStack.add(
                                                NativeOverlay.MotazrPaymentDetail(uuid)
                                            )
                                        },
                                        onOpenManualTopupDetail = { code ->
                                            nativeStack.add(
                                                NativeOverlay.TopupDetail(code)
                                            )
                                        },
                                        onOpenInvoiceHistory = {
                                            nativeStack.add(
                                                NativeOverlay.PaymentHistory
                                            )
                                        },
                                        onBalanceUpdated = {
                                            runOnlineBootstrap(
                                                reloadCurrentPage = true
                                            )
                                        }
                                    )
                                }

                                is NativeOverlay.MotazrPaymentDetail -> {
                                    MotazrPaymentDetailScreen(
                                        engine = engine,
                                        uuidOrRef = activeOverlay.uuidOrRef,
                                        onCopy = {
                                            copyText(it)
                                        },
                                        onOpenExternalUrl = {
                                            openExternalSafe(it)
                                        },
                                        onBalanceUpdated = {
                                            runOnlineBootstrap(
                                                reloadCurrentPage = true
                                            )
                                        },
                                        onCreateNewTopup = {
                                            if (nativeStack.isNotEmpty()) {
                                                nativeStack.removeAt(
                                                    nativeStack.lastIndex
                                                )
                                            }

                                            nativeStack.add(
                                                NativeOverlay.Topup()
                                            )
                                        }
                                    )
                                }

                                is NativeOverlay.PaymentHistory -> {
                                    PaymentInvoiceHistoryScreen(
                                        engine = engine,
                                        onSelectInvoice = { uuid ->
                                            nativeStack.add(
                                                NativeOverlay.MotazrPaymentDetail(uuid)
                                            )
                                        }
                                    )
                                }

                                is NativeOverlay.TopupHistory -> {
                                    MemberTopupHistoryScreen(
                                        engine = engine,
                                        onSelectTopup = { code ->
                                            nativeStack.add(
                                                NativeOverlay.TopupDetail(code)
                                            )
                                        }
                                    )
                                }

                                is NativeOverlay.TopupDetail -> {
                                    TopupDetailScreen(
                                        engine = engine,
                                        topupCode = activeOverlay.topupCode,
                                        onCopy = {
                                            copyText(it)
                                        },
                                        onUploadProof = { code ->
                                            pickerMode = PickerMode.PROOF
                                            pendingUploadTarget = code
                                            pendingUploadCallback = ""

                                            photoPickerLauncher.launch(
                                                PickVisualMediaRequest(
                                                    ActivityResultContracts.PickVisualMedia.ImageOnly
                                                )
                                            )
                                        },
                                        onOpenReceipt = { receipt ->
                                            nativeStack.add(
                                                NativeOverlay.ReceiptPreview(receipt)
                                            )
                                        }
                                    )
                                }

                                is NativeOverlay.Daget -> {
                                    SkyzzDagetScreen(
                                        engine = engine,
                                        initialCode = activeOverlay.initialCode,
                                        isLoggedIn = isLoggedIn,
                                        onRequireLogin = {
                                            openLoginPage()
                                        },
                                        onBalanceUpdated = {
                                            runOnlineBootstrap(
                                                reloadCurrentPage = true
                                            )
                                        },
                                        onShare = { title, text ->
                                            shareText(title, text)
                                        },
                                        onCopy = {
                                            copyText(it)
                                        }
                                    )
                                }

                                is NativeOverlay.ReceiptPreview -> {
                                    ReceiptPreviewScreen(
                                        engine = engine,
                                        receipt = activeOverlay.payload,
                                        resellerLogoVersion = resellerLogoVersion,
                                        onPickResellerLogo = {
                                            pickerMode = PickerMode.RESELLER_LOGO

                                            photoPickerLauncher.launch(
                                                PickVisualMediaRequest(
                                                    ActivityResultContracts.PickVisualMedia.ImageOnly
                                                )
                                            )
                                        },
                                        onOpenPrinterSettings = {
                                            nativeStack.add(
                                                NativeOverlay.PermissionsAndPrinter
                                            )
                                        }
                                    )
                                }

                                is NativeOverlay.PermissionsAndPrinter -> {
                                    PermissionsAndPrinterScreen(
                                        engine = engine
                                    )
                                }

                                null -> {
                                    when {
                                        pageError != null -> {
                                            ConnectionErrorScreen(
                                                error = pageError!!,
                                                isRetrying = pageLoading,
                                                onRetry = {
                                                    if (pageStack.isNotEmpty()) {
                                                        loadPageEntry(
                                                            pageStack.last()
                                                        )
                                                    } else {
                                                        runOnlineBootstrap()
                                                    }
                                                }
                                            )
                                        }

                                        activePage != null -> {
                                            val featuresJson = remember(
                                                cfg.features,
                                                cfg.websiteUrl
                                            ) {
                                                JSONObject().apply {
                                                    put(
                                                        "turnstile_enabled",
                                                        cfg.features.turnstileEnabled
                                                    )

                                                    put(
                                                        "turnstile_site_key",
                                                        cfg.features.turnstileSiteKey
                                                    )

                                                    put(
                                                        "turnstile_gate_slug",
                                                        cfg.features.turnstileGateSlug
                                                    )

                                                    put(
                                                        "turnstile_gate_url",
                                                        cfg.features.turnstileGateUrl.ifBlank {
                                                            "${cfg.websiteUrl.trimEnd('/')}/${cfg.features.turnstileGateSlug}"
                                                        }
                                                    )

                                                    put(
                                                        "turnstile_gate_strict",
                                                        cfg.features.turnstileGateStrict
                                                    )

                                                    put(
                                                        "recaptcha_v3_enabled",
                                                        cfg.features.recaptchaV3Enabled
                                                    )

                                                    put(
                                                        "recaptcha_v3_site_key",
                                                        cfg.features.recaptchaV3SiteKey
                                                    )

                                                    put(
                                                        "recaptcha_v3_all_forms",
                                                        cfg.features.recaptchaV3AllForms
                                                    )

                                                    put(
                                                        "recaptcha_v3_min_score",
                                                        cfg.features.recaptchaV3MinScore
                                                    )

                                                    put(
                                                        "strict_register_play_integrity",
                                                        cfg.features.strictRegisterPlayIntegrity
                                                    )

                                                    put(
                                                        "registration_enabled",
                                                        cfg.features.registrationEnabled
                                                    )

                                                    put(
                                                        "google_login_enabled",
                                                        cfg.features.googleLoginEnabled
                                                    )
                                                }.toString()
                                            }

                                            FullCustomWebView(
                                                html = activePage!!.html,
                                                baseUrl = cfg.websiteUrl,
                                                pageParamsJson =
                                                    pageStack.lastOrNull()?.paramsJson
                                                        ?: "{}",
                                                pageEnvelopeJson =
                                                    activePage!!.rawEnvelopeJson,
                                                featuresJson = featuresJson,
                                                bridgeActions = bridgeActions,
                                                onWebViewReady = { webView ->
                                                    activeWebView = webView
                                                }
                                            )
                                        }

                                        else -> {
                                            BootSkeletonScreen(
                                                "Memuat halaman..."
                                            )
                                        }
                                    }

                                    if (
                                        pageLoading &&
                                        activePage != null
                                    ) {
                                        Box(
                                            modifier = Modifier
                                                .align(Alignment.TopEnd)
                                                .padding(14.dp)
                                                .background(
                                                    MaterialTheme.colorScheme.surface.copy(
                                                        alpha = 0.85f
                                                    ),
                                                    MaterialTheme.shapes.small
                                                )
                                                .padding(8.dp)
                                        ) {
                                            CircularProgressIndicator(
                                                modifier = Modifier.size(20.dp),
                                                strokeWidth = 2.dp
                                            )
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                if (showPinSetup) {
                    PinSetupDialog(
                        hasAppPin = engine.hasLocalAppPin(),
                        biometricEnabled =
                            engine.isLocalBiometricEnabled(),
                        onDismiss = {
                            showPinSetup = false
                        },
                        onSaveAppPin = { pin ->
                            engine.saveLocalAppPin(pin)

                            if (cfg.user != null) {
                                scope.launch {
                                    engine.callApiRaw(
                                        ShieldVault.pathAuthPin(),
                                        "POST",
                                        JSONObject(
                                            mapOf(
                                                "type" to "app",
                                                "pin" to pin
                                            )
                                        ).toString()
                                    )
                                }
                            }

                            Toast.makeText(
                                context,
                                if (pin.isBlank()) {
                                    "PIN aplikasi dihapus"
                                } else {
                                    "PIN aplikasi disimpan"
                                },
                                Toast.LENGTH_SHORT
                            ).show()
                        },
                        onSaveTrxPin = { pin ->
                            scope.launch {
                                val (_, body) =
                                    engine.callApiRaw(
                                        ShieldVault.pathAuthPin(),
                                        "POST",
                                        JSONObject(
                                            mapOf(
                                                "type" to "trx",
                                                "pin" to pin
                                            )
                                        ).toString()
                                    )

                                val message = runCatching {
                                    JSONObject(body).optString("message")
                                }.getOrDefault(
                                    "PIN transaksi disimpan"
                                )

                                Toast.makeText(
                                    context,
                                    message,
                                    Toast.LENGTH_SHORT
                                ).show()

                                runOnlineBootstrap(
                                    reloadCurrentPage = true
                                )
                            }
                        },
                        onToggleBiometric = { enabled ->
                            engine.setLocalBiometricEnabled(enabled)
                        }
                    )
                }

                val trxCallback = pendingTrxPinCallback

                if (trxCallback != null) {
                    TrxPinDialog(
                        onDismiss = {
                            pendingTrxPinCallback = null
                        },
                        onConfirm = { enteredPin ->
                            scope.launch {
                                val (code, body) =
                                    engine.callApiRaw(
                                        ShieldVault.pathAuthVerifyPin(),
                                        "POST",
                                        JSONObject(
                                            mapOf(
                                                "type" to "trx",
                                                "pin" to enteredPin
                                            )
                                        ).toString()
                                    )

                                if (code in 200..299) {
                                    pendingTrxPinCallback = null

                                    deliverJsCallback(
                                        trxCallback,
                                        JSONObject(
                                            mapOf(
                                                "trx_pin" to enteredPin
                                            )
                                        ).toString()
                                    )
                                } else {
                                    val message = runCatching {
                                        JSONObject(body).optString("message")
                                    }.getOrDefault(
                                        "PIN transaksi salah"
                                    )

                                    Toast.makeText(
                                        context,
                                        message,
                                        Toast.LENGTH_SHORT
                                    ).show()
                                }
                            }
                        }
                    )
                }

                if (showAccountDeletion) {
                    if (!isLoggedIn) {
                        showAccountDeletion = false
                        openLoginPage()
                    } else {
                        AutoAccountDeletionDialog(
                            hasTrxPin =
                                cfg.user?.hasTrxPin == true,
                            onDismiss = {
                                showAccountDeletion = false
                            },
                            onConfirmDelete = { password, pin, reason ->
                                showAccountDeletion = false

                                scope.launch {
                                    val (ok, message) =
                                        engine.deleteAccountAutomatic(
                                            password,
                                            pin,
                                            reason
                                        )

                                    Toast.makeText(
                                        context,
                                        message,
                                        Toast.LENGTH_LONG
                                    ).show()

                                    if (ok) {
                                        nativeStack.clear()
                                        pageStack.clear()
                                        activePage = null

                                        runOnlineBootstrap(
                                            reloadCurrentPage = false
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
}

private fun launchBiometricPrompt(
    activity: ComponentActivity,
    onSuccess: () -> Unit,
    onError: (String) -> Unit
) {
    if (Build.VERSION.SDK_INT < Build.VERSION_CODES.P) {
        onError(
            "Biometrik membutuhkan Android 9 atau lebih baru"
        )
        return
    }

    try {
        val prompt = BiometricPrompt.Builder(activity)
            .setTitle("Autentikasi Skyzz Pedia")
            .setSubtitle(
                "Verifikasi sidik jari atau wajah untuk membuka aplikasi"
            )
            .setNegativeButton(
                "Gunakan PIN",
                activity.mainExecutor
            ) { _, _ -> }
            .build()

        prompt.authenticate(
            CancellationSignal(),
            activity.mainExecutor,
            object : BiometricPrompt.AuthenticationCallback() {

                override fun onAuthenticationSucceeded(
                    result: BiometricPrompt.AuthenticationResult?
                ) {
                    activity.runOnUiThread {
                        onSuccess()
                    }
                }

                override fun onAuthenticationError(
                    errorCode: Int,
                    errString: CharSequence?
                ) {
                    activity.runOnUiThread {
                        onError(
                            errString?.toString()
                                ?: "Autentikasi biometrik dibatalkan"
                        )
                    }
                }
            }
        )
    } catch (_: Exception) {
        onError(
            "Sensor biometrik tidak tersedia di perangkat ini"
        )
    }
}ngkat ini")
    }
}
