package com.example

import android.content.Intent
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.viewModels
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBars
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.ui.SkyzzRoute
import com.example.ui.SkyzzViewModel
import com.example.ui.components.PinLockOverlay
import com.example.ui.components.SkyzzBottomNavigationBar
import com.example.ui.screens.AuthScreen
import com.example.ui.screens.CategoryProductsScreen
import com.example.ui.screens.CheckoutScreen
import com.example.ui.screens.CustomPageScreen
import com.example.ui.screens.HistoryScreen
import com.example.ui.screens.HomeScreen
import com.example.ui.screens.NotificationsScreen
import com.example.ui.screens.ProfileScreen
import com.example.ui.screens.QrisScreen
import com.example.ui.screens.RecapScreen
import com.example.ui.screens.SecuritySettingsScreen
import com.example.ui.screens.ServerSettingsScreen
import com.example.ui.screens.TopupScreen
import com.example.ui.theme.SkyzzPediaTheme

class MainActivity : ComponentActivity() {
    private val viewModel: SkyzzViewModel by viewModels()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        viewModel.handleDeeplink(intent?.data)

        setContent {
            SkyzzPediaRoot(viewModel = viewModel)
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        viewModel.handleDeeplink(intent.data)
    }
}

@Composable
fun SkyzzPediaRoot(viewModel: SkyzzViewModel) {
    val state by viewModel.uiState.collectAsStateWithLifecycle()
    val snackbarHostState = remember { SnackbarHostState() }

    LaunchedEffect(state.snackbarMessage) {
        state.snackbarMessage?.let { msg ->
            snackbarHostState.showSnackbar(msg)
            viewModel.clearMessage()
        }
    }

    SkyzzPediaTheme(
        primaryHex = state.config.theme.primary,
        darkHex = state.config.theme.dark,
        lightHex = state.config.theme.light,
        accentHex = state.config.theme.accent
    ) {
        if (state.isAppLocked) {
            PinLockOverlay(
                title = "Buka Skyzz Pedia",
                subtitle = "Masukkan 6 digit PIN Aplikasi atau gunakan Biometrik",
                biometricEnabled = state.session.biometricEnabled,
                allowCancel = false,
                onVerifyPin = { viewModel.unlockWithPin(it) },
                onBiometricSuccess = { viewModel.unlockWithBiometricSuccess() }
            )
            return@SkyzzPediaTheme
        }

        val current = state.currentRoute
        val showBottomBar = current is SkyzzRoute.Home ||
            current is SkyzzRoute.History ||
            current is SkyzzRoute.Qris ||
            current is SkyzzRoute.Recap ||
            current is SkyzzRoute.Profile

        Scaffold(
            modifier = Modifier.fillMaxSize(),
            contentWindowInsets = WindowInsets.statusBars,
            snackbarHost = { SnackbarHost(snackbarHostState) },
            bottomBar = {
                if (showBottomBar) {
                    SkyzzBottomNavigationBar(
                        items = state.config.navigation,
                        currentRoute = current,
                        onSelect = { item ->
                            when {
                                item.type == "custom_page" -> viewModel.navigateTo(SkyzzRoute.CustomPage(item.target))
                                item.target == "home" -> viewModel.navigateTo(SkyzzRoute.Home, true)
                                item.target == "history" -> viewModel.navigateTo(SkyzzRoute.History, true)
                                item.target == "qris" -> viewModel.navigateTo(SkyzzRoute.Qris, true)
                                item.target == "recap" -> viewModel.navigateTo(SkyzzRoute.Recap, true)
                                item.target == "profile" -> viewModel.navigateTo(SkyzzRoute.Profile, true)
                                else -> viewModel.navigateTo(SkyzzRoute.CustomPage(item.target))
                            }
                        }
                    )
                }
            }
        ) { innerPadding ->
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .padding(top = innerPadding.calculateTopPadding())
            ) {
                when (current) {
                    is SkyzzRoute.Home -> HomeScreen(
                        state = state,
                        onNavigate = { viewModel.navigateTo(it) },
                        onRefresh = { viewModel.bootstrap() }
                    )
                    is SkyzzRoute.History -> HistoryScreen(
                        state = state,
                        onShowMessage = { viewModel.showMessage(it) }
                    )
                    is SkyzzRoute.Qris -> QrisScreen(
                        state = state,
                        onNavigate = { viewModel.navigateTo(it) },
                        onShowMessage = { viewModel.showMessage(it) }
                    )
                    is SkyzzRoute.Recap -> RecapScreen(
                        state = state,
                        onSelectPeriod = { viewModel.setRecapPeriod(it) }
                    )
                    is SkyzzRoute.Profile -> ProfileScreen(
                        state = state,
                        onNavigate = { viewModel.navigateTo(it) },
                        onConvertPoints = { viewModel.convertPoints(it) },
                        onLogout = { viewModel.logout() },
                        onDeleteAccount = { viewModel.requestAccountDeletion(it) },
                        onShowMessage = { viewModel.showMessage(it) }
                    )
                    is SkyzzRoute.CategoryProducts -> CategoryProductsScreen(
                        categoryId = current.categoryId,
                        state = state,
                        onBack = { viewModel.popBack() },
                        onSelectProduct = { viewModel.navigateTo(SkyzzRoute.Checkout(it)) }
                    )
                    is SkyzzRoute.Checkout -> CheckoutScreen(
                        product = current.product,
                        state = state,
                        onBack = { viewModel.popBack() },
                        onVerifyTrxPin = { viewModel.verifyTrxPin(it) },
                        onSubmitCheckout = { prod, dest, pm -> viewModel.submitCheckout(prod, dest, pm) },
                        onGoToAutoTopup = { amt, ref -> viewModel.navigateTo(SkyzzRoute.Topup(amt, ref)) },
                        onGoToHistory = { viewModel.navigateTo(SkyzzRoute.History, true) }
                    )
                    is SkyzzRoute.Topup -> TopupScreen(
                        suggestedAmount = current.suggestedAmount,
                        linkedTrxRef = current.linkedTrxRef,
                        state = state,
                        onBack = { viewModel.popBack() },
                        onCreateTopup = { amt, pm, ref -> viewModel.submitTopup(amt, pm, ref) },
                        onUploadProof = { id, uri -> viewModel.uploadTopupProof(id, uri) }
                    )
                    is SkyzzRoute.CustomPage -> CustomPageScreen(
                        state = state,
                        onBack = { viewModel.popBack() },
                        onNavigate = { viewModel.navigateTo(it) },
                        onHandleDeeplink = { viewModel.handleDeeplink(it) }
                    )
                    is SkyzzRoute.Auth -> AuthScreen(
                        initialRegister = current.isRegister,
                        isLoading = state.isLoading,
                        onBack = { viewModel.popBack() },
                        onLogin = { id, pw -> viewModel.login(id, pw) },
                        onRegister = { n, e, p, pw, r -> viewModel.register(n, e, p, pw, r) }
                    )
                    is SkyzzRoute.Notifications -> NotificationsScreen(
                        state = state,
                        onBack = { viewModel.popBack() }
                    )
                    is SkyzzRoute.ServerSettings -> ServerSettingsScreen(
                        state = state,
                        onBack = { viewModel.popBack() },
                        onSaveUrl = { viewModel.saveServerUrl(it) }
                    )
                    is SkyzzRoute.SecuritySettings -> SecuritySettingsScreen(
                        state = state,
                        onBack = { viewModel.popBack() },
                        onSaveAppPin = { viewModel.saveAppPin(it) },
                        onSaveTrxPin = { viewModel.saveTrxPin(it) },
                        onToggleBiometric = { viewModel.toggleBiometric(it) }
                    )
                }
            }
        }
    }
}
