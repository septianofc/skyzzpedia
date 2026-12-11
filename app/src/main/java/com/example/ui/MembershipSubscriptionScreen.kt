package com.example.ui

import android.widget.Toast
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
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
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.AutoAwesome
import androidx.compose.material.icons.rounded.CheckCircle
import androidx.compose.material.icons.rounded.ConfirmationNumber
import androidx.compose.material.icons.rounded.History
import androidx.compose.material.icons.rounded.WorkspacePremium
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Tab
import androidx.compose.material3.TabRow
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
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
import com.example.core.MembershipPlan
import com.example.core.MembershipPlansBundle
import com.example.core.MembershipSubscriptionItem
import com.example.core.MotazrCreateOutcome
import com.example.core.SkyzzEngine
import com.example.core.SkyzzFormatters
import com.example.ui.theme.parseHexColor
import kotlinx.coroutines.launch

@Composable
fun MembershipSubscriptionScreen(
    engine: SkyzzEngine,
    preselectedMembershipId: Int = 0,
    onOpenMotazrDetail: (String) -> Unit,
    onOpenMotazrPayWebView: (paymentUrl: String, uuidOrRef: String) -> Unit,
    onOpenManualTopupDetail: (String) -> Unit,
    onBalanceUpdated: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var tab by remember { mutableIntStateOf(0) }
    var loading by remember { mutableStateOf(true) }
    var busyPlanId by remember { mutableStateOf<Int?>(null) }
    var plansBundle by remember { mutableStateOf<MembershipPlansBundle?>(null) }
    var subscriptions by remember { mutableStateOf<List<MembershipSubscriptionItem>>(emptyList()) }
    var voucherCode by remember { mutableStateOf("") }
    var errorMsg by remember { mutableStateOf<String?>(null) }

    fun loadPlansAndSubs() {
        scope.launch {
            loading = true
            errorMsg = null
            val (bundle, err) = engine.fetchMembershipPlans()
            val (subs, subErr) = engine.fetchMembershipSubscriptions()
            plansBundle = bundle
            subscriptions = subs
            if (bundle == null) errorMsg = err ?: subErr ?: "Gagal memuat paket membership"
            loading = false
        }
    }

    LaunchedEffect(Unit) { loadPlansAndSubs() }

    Column(Modifier.fillMaxSize()) {
        TabRow(selectedTabIndex = tab) {
            Tab(
                selected = tab == 0,
                onClick = { tab = 0 },
                text = { Text("Paket Membership") },
                modifier = Modifier.testTag("membership_tab_plans")
            )
            Tab(
                selected = tab == 1,
                onClick = { tab = 1 },
                text = { Text("Riwayat Langganan") },
                modifier = Modifier.testTag("membership_tab_history")
            )
        }

        if (loading) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator()
            }
            return
        }

        when (tab) {
            0 -> {
                val bundle = plansBundle
                val sortedPlans = remember(bundle, preselectedMembershipId) {
                    val list = bundle?.plans.orEmpty()
                    if (preselectedMembershipId > 0) {
                        list.sortedByDescending { it.id == preselectedMembershipId }
                    } else list
                }
                LazyColumn(
                    modifier = Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    item {
                        Box(
                            modifier = Modifier
                                .fillMaxWidth()
                                .clip(RoundedCornerShape(20.dp))
                                .background(
                                    Brush.linearGradient(
                                        listOf(
                                            MaterialTheme.colorScheme.primary,
                                            MaterialTheme.colorScheme.secondary
                                        )
                                    )
                                )
                                .padding(18.dp)
                        ) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Icon(
                                    Icons.Rounded.WorkspacePremium,
                                    contentDescription = "Membership Skyzz Pedia",
                                    tint = Color.White,
                                    modifier = Modifier.size(38.dp)
                                )
                                Spacer(Modifier.width(12.dp))
                                Column {
                                    Text(
                                        text = "Membership Anda: ${bundle?.currentMembershipName?.ifBlank { "Reguler" } ?: "Reguler"}",
                                        style = MaterialTheme.typography.titleMedium,
                                        fontWeight = FontWeight.ExtraBold,
                                        color = Color.White
                                    )
                                    val exp = bundle?.membershipExpiresAt.orEmpty()
                                    Text(
                                        text = if (exp.isNotBlank()) "Aktif hingga $exp" else "Nikmati diskon harga produk & cashback lebih besar.",
                                        style = MaterialTheme.typography.bodySmall,
                                        color = Color.White.copy(alpha = 0.9f)
                                    )
                                }
                            }
                        }
                    }

                    if (errorMsg != null) {
                        item {
                            Card(shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.errorContainer)) {
                                Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                    Text(errorMsg!!, color = MaterialTheme.colorScheme.onErrorContainer, fontWeight = FontWeight.SemiBold)
                                    Button(onClick = { loadPlansAndSubs() }) { Text("Muat Ulang") }
                                }
                            }
                        }
                    }

                    item {
                        OutlinedTextField(
                            value = voucherCode,
                            onValueChange = { voucherCode = it.uppercase() },
                            label = { Text("Kode Voucher Upgrade (Opsional)") },
                            leadingIcon = { Icon(Icons.Rounded.ConfirmationNumber, contentDescription = null) },
                            singleLine = true,
                            modifier = Modifier.fillMaxWidth().testTag("membership_voucher_input")
                        )
                    }

                    if (sortedPlans.isEmpty()) {
                        item {
                            Card(shape = RoundedCornerShape(16.dp)) {
                                Column(Modifier.padding(18.dp)) {
                                    Text("Belum ada paket membership berbayar yang tersedia saat ini.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                                }
                            }
                        }
                    } else {
                        items(sortedPlans, key = { it.id }) { plan ->
                            val isCurrent = bundle?.currentMembershipId == plan.id
                            val isHighlighted = preselectedMembershipId > 0 && plan.id == preselectedMembershipId
                            MembershipPlanCard(
                                plan = plan,
                                isCurrent = isCurrent,
                                isHighlighted = isHighlighted,
                                isBusy = busyPlanId == plan.id,
                                anyBusy = busyPlanId != null,
                                onSubscribe = {
                                    scope.launch {
                                        busyPlanId = plan.id
                                        when (val res = engine.subscribeMembership(plan.id, voucherCode)) {
                                            is MotazrCreateOutcome.Created -> {
                                                Toast.makeText(context, res.message, Toast.LENGTH_SHORT).show()
                                                onBalanceUpdated()
                                                if (res.invoice.uuid.isNotBlank()) {
                                                    onOpenMotazrDetail(res.invoice.uuid)
                                                }
                                                if (res.invoice.paymentUrl.isNotBlank()) {
                                                    onOpenMotazrPayWebView(res.invoice.paymentUrl, res.invoice.uuid)
                                                }
                                                loadPlansAndSubs()
                                            }
                                            is MotazrCreateOutcome.PendingExists -> {
                                                Toast.makeText(context, res.message, Toast.LENGTH_LONG).show()
                                                val invUuid = res.activeInvoice?.uuid.orEmpty()
                                                val topCode = res.activeTopup?.topupCode.orEmpty()
                                                if (invUuid.isNotBlank()) onOpenMotazrDetail(invUuid)
                                                else if (topCode.isNotBlank()) onOpenManualTopupDetail(topCode)
                                            }
                                            is MotazrCreateOutcome.Error -> {
                                                Toast.makeText(context, res.message, Toast.LENGTH_LONG).show()
                                            }
                                        }
                                        busyPlanId = null
                                    }
                                }
                            )
                        }
                    }
                }
            }

            1 -> {
                if (subscriptions.isEmpty()) {
                    Box(Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                        Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Icon(Icons.Rounded.History, contentDescription = null, modifier = Modifier.size(40.dp), tint = MaterialTheme.colorScheme.onSurfaceVariant)
                            Text("Belum ada riwayat langganan membership.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                } else {
                    LazyColumn(
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(16.dp),
                        verticalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        items(subscriptions, key = { "${it.id}_${it.clientRef}" }) { sub ->
                            val badge = parseHexColor(sub.badgeColor, MaterialTheme.colorScheme.primary)
                            Card(
                                shape = RoundedCornerShape(18.dp),
                                colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
                                border = BorderStroke(1.dp, badge.copy(alpha = 0.25f)),
                                modifier = Modifier.fillMaxWidth().testTag("membership_sub_card_${sub.clientRef}")
                            ) {
                                Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
                                        Text(sub.membershipName, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                                        StatusPill(sub.status)
                                    }
                                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                        Text(SkyzzFormatters.formatIdr(sub.amount), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold, color = badge)
                                        Text(sub.billingCycle.uppercase(), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                    }
                                    if (sub.startsAt.isNotBlank() || sub.expiresAt.isNotBlank()) {
                                        Text(
                                            "Masa aktif: ${sub.startsAt.ifBlank { "-" }} s/d ${sub.expiresAt.ifBlank { "-" }}",
                                            style = MaterialTheme.typography.bodySmall,
                                            color = MaterialTheme.colorScheme.onSurfaceVariant
                                        )
                                    }
                                    Text("Ref: ${sub.clientRef}", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                    if (sub.status.equals("pending", true) && sub.invoiceUuid.isNotBlank()) {
                                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                            if (sub.paymentUrl.isNotBlank()) {
                                                Button(
                                                    onClick = { onOpenMotazrPayWebView(sub.paymentUrl, sub.invoiceUuid) },
                                                    shape = RoundedCornerShape(12.dp),
                                                    modifier = Modifier.weight(1f).defaultMinSize(minHeight = 46.dp)
                                                ) {
                                                    Text("Bayar Sekarang", fontWeight = FontWeight.Bold)
                                                }
                                            }
                                            OutlinedButton(
                                                onClick = { onOpenMotazrDetail(sub.invoiceUuid) },
                                                shape = RoundedCornerShape(12.dp),
                                                modifier = Modifier.weight(1f).defaultMinSize(minHeight = 46.dp)
                                            ) {
                                                Text("Detail Tagihan")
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
    }
}

@Composable
private fun MembershipPlanCard(
    plan: MembershipPlan,
    isCurrent: Boolean,
    isHighlighted: Boolean,
    isBusy: Boolean,
    anyBusy: Boolean,
    onSubscribe: () -> Unit
) {
    val tierColor = parseHexColor(plan.badgeColor, MaterialTheme.colorScheme.primary)
    Card(
        shape = RoundedCornerShape(20.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
        border = BorderStroke(
            width = if (isCurrent || isHighlighted) 2.dp else 1.dp,
            color = if (isCurrent || isHighlighted) tierColor else MaterialTheme.colorScheme.outlineVariant
        ),
        modifier = Modifier.fillMaxWidth().testTag("membership_plan_card_${plan.id}")
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    Surface(color = tierColor.copy(alpha = 0.14f), shape = RoundedCornerShape(10.dp)) {
                        Icon(Icons.Rounded.AutoAwesome, contentDescription = null, tint = tierColor, modifier = Modifier.padding(8.dp).size(20.dp))
                    }
                    Column {
                        Text(plan.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.ExtraBold)
                        val cycleText = when (plan.billingCycle.lowercase()) {
                            "monthly" -> "Bulanan (${plan.durationDays} hari)"
                            "yearly" -> "Tahunan (${plan.durationDays} hari)"
                            else -> if (plan.durationDays > 0) "${plan.durationDays} hari" else "Selamanya"
                        }
                        Text(cycleText, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
                if (isCurrent) {
                    StatusPill("AKTIF")
                }
            }

            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.Bottom) {
                Text(
                    text = if (plan.upgradePrice > 0L) SkyzzFormatters.formatIdr(plan.upgradePrice) else "Gratis / Poin",
                    style = MaterialTheme.typography.headlineSmall,
                    fontWeight = FontWeight.ExtraBold,
                    color = tierColor
                )
                if (plan.minPoints > 0) {
                    Text("Min. ${plan.minPoints} poin", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }

            HorizontalDivider()

            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                MetricChip("Diskon", "${plan.discountPercent}%", Modifier.weight(1f))
                MetricChip("Cashback", "${plan.cashbackPercent}%", Modifier.weight(1f))
                MetricChip("Poin", "${plan.pointsMultiplier}x", Modifier.weight(1f))
            }

            if (plan.benefits.isNotEmpty()) {
                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    plan.benefits.forEach { ben ->
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Icon(Icons.Rounded.CheckCircle, contentDescription = null, tint = tierColor, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(6.dp))
                            Text(ben, style = MaterialTheme.typography.bodySmall)
                        }
                    }
                }
            }

            if (plan.upgradePrice > 0L) {
                Button(
                    enabled = !anyBusy,
                    onClick = onSubscribe,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().defaultMinSize(minHeight = 48.dp).testTag("membership_subscribe_btn_${plan.id}")
                ) {
                    if (isBusy) {
                        CircularProgressIndicator(Modifier.size(18.dp), color = MaterialTheme.colorScheme.onPrimary, strokeWidth = 2.dp)
                    } else {
                        Text(if (isCurrent) "Perpanjang Paket" else "Langganan Sekarang", fontWeight = FontWeight.Bold)
                    }
                }
            }
        }
    }
}

@Composable
private fun MetricChip(label: String, value: String, modifier: Modifier = Modifier) {
    Surface(
        shape = RoundedCornerShape(12.dp),
        color = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.55f),
        modifier = modifier
    ) {
        Column(Modifier.padding(horizontal = 10.dp, vertical = 8.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            Text(label, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Text(value, style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.ExtraBold)
        }
    }
}
