package com.example.ui

import android.app.Application
import android.net.Uri
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.example.data.local.AppPreferences
import com.example.data.local.LocalTransactionEntity
import com.example.data.local.SkyzzCacheDb
import com.example.data.local.StoredSession
import com.example.data.model.AppConfigData
import com.example.data.model.CategoryItem
import com.example.data.model.CustomPagePayload
import com.example.data.model.MemberProfile
import com.example.data.model.NotificationItem
import com.example.data.model.PaymentMethodItem
import com.example.data.model.ProductItem
import com.example.data.model.RecapSummary
import com.example.data.model.TopupItem
import com.example.data.model.TransactionItem
import com.example.data.repository.SkyzzRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

sealed interface SkyzzRoute {
    data object Home : SkyzzRoute
    data object History : SkyzzRoute
    data object Qris : SkyzzRoute
    data object Recap : SkyzzRoute
    data object Profile : SkyzzRoute
    data class CategoryProducts(val categoryId: Int) : SkyzzRoute
    data class Checkout(val product: ProductItem) : SkyzzRoute
    data class Topup(val suggestedAmount: Long = 50000L, val linkedTrxRef: String? = null) : SkyzzRoute
    data class CustomPage(val pageId: String) : SkyzzRoute
    data class Auth(val isRegister: Boolean = false) : SkyzzRoute
    data object Notifications : SkyzzRoute
    data object ServerSettings : SkyzzRoute
    data object SecuritySettings : SkyzzRoute
}

data class SkyzzUiState(
    val isLoading: Boolean = true,
    val isLiveServer: Boolean = false,
    val serverStatusText: String = "Menyinkronkan...",
    val session: StoredSession = StoredSession(),
    val config: AppConfigData = SkyzzRepository.defaultConfig(),
    val member: MemberProfile? = null,
    val categories: List<CategoryItem> = SkyzzRepository.defaultCategories(),
    val products: List<ProductItem> = SkyzzRepository.defaultProducts(),
    val paymentMethods: List<PaymentMethodItem> = SkyzzRepository.defaultPaymentMethods(),
    val transactions: List<LocalTransactionEntity> = emptyList(),
    val notifications: List<NotificationItem> = emptyList(),
    val recap: RecapSummary = RecapSummary(),
    val recapPeriod: String = "month",
    val activeCustomPage: CustomPagePayload? = null,
    val activeTopup: TopupItem? = null,
    val lastCheckoutResult: TransactionItem? = null,
    val isAppLocked: Boolean = false,
    val snackbarMessage: String? = null,
    val routeStack: List<SkyzzRoute> = listOf(SkyzzRoute.Home)
) {
    val currentRoute: SkyzzRoute get() = routeStack.lastOrNull() ?: SkyzzRoute.Home
    val isLoggedIn: Boolean get() = member != null
}

class SkyzzViewModel(application: Application) : AndroidViewModel(application) {
    private val prefs = AppPreferences(application)
    private val db = SkyzzCacheDb.getInstance(application)
    private val repository = SkyzzRepository(application, prefs, db)

    private val _uiState = MutableStateFlow(SkyzzUiState())
    val uiState: StateFlow<SkyzzUiState> = _uiState.asStateFlow()

    init {
        viewModelScope.launch {
            prefs.sessionFlow.collect { session ->
                _uiState.update { it.copy(session = session) }
            }
        }
        viewModelScope.launch {
            repository.localTransactionsFlow.collect { list ->
                val st = _uiState.value
                val recap = repository.fetchRecap(st.recapPeriod, list, st.member)
                _uiState.update { it.copy(transactions = list, recap = recap) }
            }
        }
        bootstrap()
    }

    fun bootstrap() {
        viewModelScope.launch {
            _uiState.update { it.copy(isLoading = true) }
            val session = prefs.ensureDeviceAndGuestIds()
            val shouldLock = session.appPinHash.isNotBlank()
            val bundle = repository.syncInitialData()
            val member = repository.fetchMemberProfile()
            repository.refreshTransactions(member != null)
            val recap = repository.fetchRecap(_uiState.value.recapPeriod, _uiState.value.transactions, member)

            _uiState.update {
                it.copy(
                    isLoading = false,
                    isLiveServer = bundle.isLiveServer,
                    serverStatusText = bundle.serverMessage,
                    config = bundle.config,
                    categories = bundle.categories,
                    products = bundle.products,
                    paymentMethods = bundle.paymentMethods,
                    notifications = bundle.notifications,
                    member = member,
                    recap = recap,
                    isAppLocked = shouldLock
                )
            }
        }
    }

    fun navigateTo(route: SkyzzRoute, clearBackStack: Boolean = false) {
        if (route is SkyzzRoute.CustomPage) {
            loadCustomPage(route.pageId)
        }
        if (route is SkyzzRoute.Topup && !_uiState.value.isLoggedIn) {
            showMessage("Silakan login member terlebih dahulu untuk Top Up Saldo.")
            _uiState.update { it.copy(routeStack = it.routeStack + SkyzzRoute.Auth(false)) }
            return
        }
        _uiState.update { state ->
            val nextStack = if (clearBackStack) listOf(route) else state.routeStack + route
            state.copy(routeStack = nextStack, lastCheckoutResult = null)
        }
    }

    fun popBack(): Boolean {
        val current = _uiState.value.routeStack
        if (current.size <= 1) return false
        _uiState.update { it.copy(routeStack = current.dropLast(1), lastCheckoutResult = null) }
        return true
    }

    fun handleDeeplink(uri: Uri?) {
        if (uri == null) return
        val scheme = uri.scheme?.lowercase() ?: return
        val segments = uri.pathSegments.orEmpty()
        val host = uri.host?.lowercase() ?: ""

        if (scheme == "skyzzpedia") {
            when (host) {
                "home" -> navigateTo(SkyzzRoute.Home, true)
                "history" -> navigateTo(SkyzzRoute.History, true)
                "qris" -> navigateTo(SkyzzRoute.Qris, true)
                "recap" -> navigateTo(SkyzzRoute.Recap, true)
                "profile" -> navigateTo(SkyzzRoute.Profile, true)
                "topup" -> navigateTo(SkyzzRoute.Topup())
                "login" -> navigateTo(SkyzzRoute.Auth(false))
                "register" -> navigateTo(SkyzzRoute.Auth(true))
                "category" -> segments.firstOrNull()?.toIntOrNull()?.let { navigateTo(SkyzzRoute.CategoryProducts(it)) }
                "product" -> segments.firstOrNull()?.toIntOrNull()?.let { pid ->
                    _uiState.value.products.find { it.id == pid }?.let { navigateTo(SkyzzRoute.Checkout(it)) }
                }
                "custom" -> segments.firstOrNull()?.let { navigateTo(SkyzzRoute.CustomPage(it)) }
            }
        } else if (scheme == "https" && segments.isNotEmpty()) {
            when (segments.first()) {
                "kustom" -> segments.getOrNull(1)?.let { navigateTo(SkyzzRoute.CustomPage(it)) }
                "open" -> when (segments.getOrNull(1)) {
                    "topup" -> navigateTo(SkyzzRoute.Topup())
                    "qris" -> navigateTo(SkyzzRoute.Qris, true)
                    "category" -> segments.getOrNull(2)?.toIntOrNull()?.let { navigateTo(SkyzzRoute.CategoryProducts(it)) }
                    "product" -> segments.getOrNull(2)?.toIntOrNull()?.let { pid ->
                        _uiState.value.products.find { it.id == pid }?.let { navigateTo(SkyzzRoute.Checkout(it)) }
                    }
                    else -> navigateTo(SkyzzRoute.Home, true)
                }
            }
        }
    }

    fun loadCustomPage(pageId: String) {
        viewModelScope.launch {
            val payload = repository.fetchCustomPage(pageId, _uiState.value.member)
            _uiState.update { it.copy(activeCustomPage = payload) }
        }
    }

    fun login(identifier: String, password: String) {
        viewModelScope.launch {
            _uiState.update { it.copy(isLoading = true) }
            val result = repository.login(identifier, password)
            result.fold(
                onSuccess = { member ->
                    repository.refreshTransactions(true)
                    _uiState.update {
                        it.copy(
                            isLoading = false,
                            member = member,
                            routeStack = listOf(SkyzzRoute.Home),
                            snackbarMessage = "Selamat datang kembali, ${member.fullName}!"
                        )
                    }
                },
                onFailure = { err ->
                    _uiState.update { it.copy(isLoading = false, snackbarMessage = err.message) }
                }
            )
        }
    }

    fun register(fullName: String, email: String, phone: String, password: String, referral: String) {
        viewModelScope.launch {
            _uiState.update { it.copy(isLoading = true) }
            val result = repository.register(fullName, email, phone, password, referral)
            result.fold(
                onSuccess = { member ->
                    _uiState.update {
                        it.copy(
                            isLoading = false,
                            member = member,
                            routeStack = listOf(SkyzzRoute.Home),
                            snackbarMessage = "Akun berhasil dibuat! Selamat datang, ${member.fullName}."
                        )
                    }
                },
                onFailure = { err ->
                    _uiState.update { it.copy(isLoading = false, snackbarMessage = err.message) }
                }
            )
        }
    }

    fun logout() {
        viewModelScope.launch {
            repository.logout()
            _uiState.update {
                it.copy(
                    member = null,
                    routeStack = listOf(SkyzzRoute.Home),
                    snackbarMessage = "Anda keluar ke Mode Tamu."
                )
            }
        }
    }

    fun submitCheckout(product: ProductItem, destination: String, paymentCode: String) {
        viewModelScope.launch {
            _uiState.update { it.copy(isLoading = true) }
            val result = repository.createTransaction(product, destination, paymentCode, _uiState.value.isLoggedIn)
            result.fold(
                onSuccess = { trx ->
                    val refreshedMember = if (_uiState.value.isLoggedIn) repository.fetchMemberProfile() else null
                    _uiState.update {
                        it.copy(
                            isLoading = false,
                            member = refreshedMember ?: it.member,
                            lastCheckoutResult = trx,
                            snackbarMessage = trx.customerMessage ?: "Transaksi berhasil dibuat"
                        )
                    }
                },
                onFailure = { err ->
                    _uiState.update { it.copy(isLoading = false, snackbarMessage = err.message) }
                }
            )
        }
    }

    fun submitTopup(amount: Long, paymentCode: String, linkedTrxRef: String?) {
        viewModelScope.launch {
            _uiState.update { it.copy(isLoading = true) }
            val result = repository.createTopup(amount, paymentCode, linkedTrxRef)
            result.fold(
                onSuccess = { topup ->
                    _uiState.update {
                        it.copy(
                            isLoading = false,
                            activeTopup = topup,
                            snackbarMessage = "Invoice Top Up ${topup.topupCode} dibuat. Unggah bukti bayar untuk verifikasi."
                        )
                    }
                },
                onFailure = { err ->
                    _uiState.update { it.copy(isLoading = false, snackbarMessage = err.message) }
                }
            )
        }
    }

    fun uploadTopupProof(topupId: Long, imageUri: Uri) {
        viewModelScope.launch {
            _uiState.update { it.copy(isLoading = true) }
            val result = repository.uploadTopupProof(topupId, imageUri)
            result.fold(
                onSuccess = { msg ->
                    _uiState.update {
                        it.copy(
                            isLoading = false,
                            activeTopup = it.activeTopup?.copy(status = "waiting_confirmation"),
                            snackbarMessage = msg
                        )
                    }
                },
                onFailure = { err ->
                    _uiState.update { it.copy(isLoading = false, snackbarMessage = err.message) }
                }
            )
        }
    }

    fun setRecapPeriod(period: String) {
        viewModelScope.launch {
            val st = _uiState.value
            val recap = repository.fetchRecap(period, st.transactions, st.member)
            _uiState.update { it.copy(recapPeriod = period, recap = recap) }
        }
    }

    fun saveServerUrl(url: String) {
        viewModelScope.launch {
            prefs.saveServerUrl(url)
            prefs.saveAppCacheId("")
            showMessage("URL Server Hosting disimpan. Menyinkronkan ulang...")
            bootstrap()
        }
    }

    fun saveAppPin(pin: String) {
        viewModelScope.launch {
            prefs.saveAppPin(pin)
            showMessage(if (pin.isBlank()) "Kunci PIN Aplikasi dinonaktifkan." else "PIN Aplikasi 6 digit berhasil diaktifkan.")
        }
    }

    fun saveTrxPin(pin: String) {
        viewModelScope.launch {
            prefs.saveTrxPin(pin)
            showMessage(if (pin.isBlank()) "PIN Transaksi dinonaktifkan." else "PIN Transaksi 6 digit berhasil disimpan.")
        }
    }

    fun toggleBiometric(enabled: Boolean) {
        viewModelScope.launch {
            prefs.setBiometricEnabled(enabled)
            showMessage(if (enabled) "Kunci Biometrik diaktifkan." else "Kunci Biometrik dinonaktifkan.")
        }
    }

    fun unlockWithPin(pin: String): Boolean {
        val ok = prefs.verifyAppPin(pin, _uiState.value.session.appPinHash)
        if (ok) _uiState.update { it.copy(isAppLocked = false) }
        return ok
    }

    fun unlockWithBiometricSuccess() {
        _uiState.update { it.copy(isAppLocked = false) }
    }

    fun verifyTrxPin(pin: String): Boolean {
        val hash = _uiState.value.session.trxPinHash
        return hash.isBlank() || prefs.verifyTrxPin(pin, hash)
    }

    fun convertPoints(points: Int) {
        viewModelScope.launch {
            val res = repository.convertPoints(points)
            res.fold(
                onSuccess = { msg ->
                    val refreshed = repository.fetchMemberProfile()
                    _uiState.update { it.copy(member = refreshed ?: it.member, snackbarMessage = msg) }
                },
                onFailure = { err -> showMessage(err.message ?: "Gagal menukar poin") }
            )
        }
    }

    fun requestAccountDeletion(reason: String) {
        viewModelScope.launch {
            val res = repository.requestAccountDeletion(reason)
            res.fold(
                onSuccess = { showMessage(it) },
                onFailure = { showMessage(it.message ?: "Gagal mengirim permintaan hapus akun") }
            )
        }
    }

    fun showMessage(msg: String) {
        _uiState.update { it.copy(snackbarMessage = msg) }
    }

    fun clearMessage() {
        _uiState.update { it.copy(snackbarMessage = null) }
    }
}
