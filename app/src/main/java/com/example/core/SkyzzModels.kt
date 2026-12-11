package com.example.core

import android.net.Uri
import com.example.security.ShieldVault
import java.text.NumberFormat
import java.util.Locale

data class ReceiptSettingsConfig(
    val header: String = "SKYZZ PEDIA — STRUK RESMI",
    val footer: String = "Terima kasih telah bertransaksi di Skyzz Pedia.",
    val supportText: String = "Bantuan Resmi Skyzz Pedia",
    val paperSize: String = "58mm",
    val showQr: Boolean = true
)

data class AppNotificationItem(
    val id: Long,
    val title: String,
    val body: String,
    val channelId: String = "skyzz_general",
    val targetPageId: String = "beranda",
    val targetType: String = "all",
    val createdAt: String = ""
)

data class SecurityRiskInfo(
    val action: String = "allow",
    val decision: String = "allow",
    val riskScore: Int = 0,
    val flags: List<String> = emptyList(),
    val triggers: List<String> = emptyList(),
    val message: String = "",
    val playIntegrityProjectNumber: Long = 0L
)

data class SuspendedAccountInfo(
    val email: String,
    val reason: String,
    val suspensionType: String, // temporary | permanent
    val suspendedAt: String,
    val supportWhatsapp: String = ""
)

data class StatusTimelineItem(
    val statusFrom: String,
    val statusTo: String,
    val note: String,
    val actor: String,
    val createdAt: String
)

data class TransactionItem(
    val id: Long,
    val refId: String,
    val productName: String,
    val productCode: String,
    val destination: String,
    val totalAmount: Long,
    val sellingPrice: Long,
    val discountAmount: Long,
    val adminFee: Long,
    val paymentMethodCode: String,
    val processingMode: String,
    val status: String,
    val paymentStatus: String,
    val serialNumber: String,
    val customerMessage: String,
    val createdAt: String
)

data class TransactionDetailData(
    val item: TransactionItem,
    val logs: List<StatusTimelineItem>,
    val canPay: Boolean,
    val canUploadProof: Boolean,
    val canCancel: Boolean,
    val canPrintReceipt: Boolean,
    val canBuyAgain: Boolean
)

data class TopupItem(
    val id: Long,
    val topupCode: String,
    val paymentMethodCode: String,
    val processingMode: String,
    val amount: Long,
    val adminFee: Long,
    val uniqueCode: Int,
    val totalPay: Long,
    val status: String,
    val proofImageUrl: String,
    val adminNote: String,
    val createdAt: String,
    val approvedAt: String
)

data class TopupDetailData(
    val item: TopupItem,
    val logs: List<StatusTimelineItem>,
    val canUploadProof: Boolean,
    val canPrintReceipt: Boolean,
    val canCancel: Boolean = false
)

data class ReceiptPayload(
    val receiptId: String,
    val type: String, // transaction | topup
    val title: String,
    val storeName: String,
    val header: String,
    val footer: String,
    val supportText: String,
    val paperSize: String,
    val showQr: Boolean,
    val qrPayload: String,
    val status: String,
    val amountFormatted: String,
    val createdAt: String,
    val rows: List<Pair<String, String>>,
    val logoPath: String = "",
    val baseAmount: Long = 0L
)

data class ResellerReceiptPrefs(
    val storeName: String = "",
    val footer: String = "",
    val supportText: String = "",
    val logoPath: String = ""
)

data class WalletLedgerItem(
    val id: Long,
    val type: String,
    val amount: Long,
    val balanceBefore: Long,
    val balanceAfter: Long,
    val referenceId: String,
    val description: String,
    val createdAt: String
)

data class WalletHistoryData(
    val balance: Long,
    val points: Int,
    val ledgers: List<WalletLedgerItem>,
    val topups: List<TopupItem>
)

data class LoadingOverlayConfig(
    val type: String = "default", // default | logo | gif | video
    val mediaUrl: String = "",
    val text: String = "Memuat..."
)

data class OneSignalConfig(
    val enabled: Boolean = false,
    val appId: String = ""
)

data class MembershipPlan(
    val id: Int,
    val name: String,
    val badgeColor: String = "#1B8EF2",
    val minPoints: Int = 0,
    val discountPercent: Double = 0.0,
    val cashbackPercent: Double = 0.0,
    val pointsMultiplier: Double = 1.0,
    val upgradePrice: Long = 0L,
    val billingCycle: String = "lifetime",
    val durationDays: Int = 0,
    val benefits: List<String> = emptyList(),
    val hasVoucher: Boolean = false
)

data class MembershipPlansBundle(
    val plans: List<MembershipPlan>,
    val currentMembershipId: Int? = null,
    val currentMembershipName: String? = null,
    val membershipExpiresAt: String? = null
)

data class MembershipSubscriptionItem(
    val id: Long = 0L,
    val membershipId: Int,
    val membershipName: String,
    val badgeColor: String = "#1B8EF2",
    val invoiceUuid: String,
    val clientRef: String,
    val amount: Long,
    val billingCycle: String = "monthly",
    val status: String = "pending",
    val startsAt: String = "",
    val expiresAt: String = "",
    val paymentUrl: String = "",
    val invoiceStatus: String = "pending",
    val createdAt: String = ""
)

data class DagetInfo(
    val code: String,
    val title: String,
    val note: String,
    val creatorName: String,
    val totalAmount: Long,
    val remainingAmount: Long,
    val maxClaims: Int,
    val claimedCount: Int,
    val splitType: String,
    val requiresPin: Boolean,
    val status: String,
    val expiresAt: String,
    val alreadyClaimed: Boolean,
    val myClaimAmount: Long,
    val shareUrl: String,
    val customStyle: String = "ocean",
    val visibility: String = "private",
    val remainingSlots: Int = 0
)

data class PaymentMethodOption(
    val code: String,
    val name: String,
    val methodType: String,
    val topupMode: String,
    val accountNumber: String,
    val accountName: String,
    val qrisImageUrl: String,
    val adminFee: Long,
    val minAmount: Long,
    val maxAmount: Long,
    val requiresProof: Boolean,
    val instructions: String,
    val allowTopup: Boolean = true,
    val topupBlockReason: String = ""
)

data class MotazrInvoice(
    val uuid: String,
    val clientRef: String,
    val topupId: Long,
    val topupCode: String,
    val amount: Long,
    val uniqueCode: Int,
    val total: Long,
    val duplicateFlag: Boolean,
    val paymentUrl: String,
    val status: String,
    val expiresAt: String,
    val paidAt: String,
    val cancelledAt: String,
    val createdAt: String,
    val gateway: String = "motazr",
    val paymentMethod: String = "",
    val paymentChannel: String = "",
    val gatewayFee: Long = 0L,
    val description: String = ""
)

data class PaymentGatewayInfo(
    val code: String,
    val name: String,
    val subtitle: String,
    val minAmount: Long,
    val maxAmount: Long,
    val expiryMinutes: Int,
    val flow: String,
    val allowedMethods: List<String> = emptyList(),
    val allowedChannels: List<String> = emptyList()
)

data class QrisDisbursementGatewayConfig(
    val enabled: Boolean = false,
    val minAmount: Long = 1000L,
    val maxAmount: Long = 2000000L,
    val dailyLimit: Long = 5000000L,
    val todaySpent: Long = 0L,
    val remainingDailyLimit: Long = 5000000L
)

data class PaymentGatewaysBundle(
    val gateways: List<PaymentGatewayInfo>,
    val defaultGateway: String = "motazr",
    val detailMode: String = "native",
    val customTemplateId: String = "motazr_pay_detail",
    val qrisConfig: QrisDisbursementGatewayConfig = QrisDisbursementGatewayConfig()
)

data class QrisInquiryResult(
    val qrString: String,
    val merchantName: String,
    val merchantNmid: String,
    val merchantCity: String,
    val qrisType: String,
    val isAmountEditable: Boolean,
    val amount: Long,
    val fee: Long,
    val total: Long,
    val minAmount: Long,
    val maxAmount: Long,
    val userBalance: Long,
    val hasTrxPin: Boolean
)

data class QrisTransferItem(
    val clientRef: String,
    val uuid: String,
    val merchantName: String,
    val merchantNmid: String,
    val merchantCity: String,
    val qrisType: String,
    val amount: Long,
    val fee: Long,
    val totalDeducted: Long,
    val rrn: String,
    val referenceNumber: String,
    val status: String,
    val failureReason: String,
    val paidAt: String,
    val failedAt: String,
    val createdAt: String
)

sealed class QrisPayOutcome {
    data class Success(val transfer: QrisTransferItem, val message: String) : QrisPayOutcome()
    data class Processing(val transfer: QrisTransferItem, val message: String) : QrisPayOutcome()
    data class Failed(val transfer: QrisTransferItem?, val message: String) : QrisPayOutcome()
    data class Error(val message: String, val errorCode: String = "") : QrisPayOutcome()
}

data class PaymentsOverviewData(
    val invoices: List<MotazrInvoice>,
    val activePendingInvoice: MotazrInvoice?,
    val activePendingTopup: TopupItem?
)

data class MotazrDetailData(
    val invoice: MotazrInvoice,
    val logs: List<StatusTimelineItem>,
    val gatewaySyncError: String? = null
)

sealed class MotazrCreateOutcome {
    data class Created(val invoice: MotazrInvoice, val message: String) : MotazrCreateOutcome()
    data class PendingExists(
        val message: String,
        val activeInvoice: MotazrInvoice?,
        val activeTopup: TopupItem?
    ) : MotazrCreateOutcome()
    data class Error(val message: String) : MotazrCreateOutcome()
}

sealed class TopupCreateOutcome {
    data class Created(val topupCode: String, val message: String) : TopupCreateOutcome()
    data class PendingExists(
        val message: String,
        val activeInvoice: MotazrInvoice?,
        val activeTopup: TopupItem?
    ) : TopupCreateOutcome()
    data class Error(val message: String) : TopupCreateOutcome()
}

data class DagetClaimResult(
    val amount: Long,
    val newBalance: Long,
    val message: String
)

data class DagetHistoryItem(
    val code: String,
    val title: String,
    val amount: Long,
    val status: String,
    val date: String,
    val isCreator: Boolean,
    val shareUrl: String = ""
)

data class DeeplinkResolution(
    val targetType: String,
    val targetValue: String,
    val title: String
)

sealed class AppLinkRoute {
    data class OpenAlias(val alias: String, val paramsJson: String = "{}") : AppLinkRoute()
    data class OpenDaget(val code: String) : AppLinkRoute()
    data class OpenCustomPage(val pageId: String, val paramsJson: String = "{}") : AppLinkRoute()
    data class OpenNative(val screen: String, val param: String = "") : AppLinkRoute()
}

object SkyzzFormatters {
    private val idLocale = Locale("id", "ID")

    fun formatIdr(amount: Long): String {
        val nf = NumberFormat.getNumberInstance(idLocale)
        return "Rp ${nf.format(amount)}"
    }

    fun formatReceiptFilename(receiptId: String, ext: String = "pdf"): String {
        val cleanId = receiptId.replace(Regex("[^A-Za-z0-9_-]"), "").ifBlank { "TRX" }
        val cleanExt = ext.lowercase().replace(Regex("[^a-z0-9]"), "").ifBlank { "pdf" }
        return "SkyzzPedia_Receipt_${cleanId}.$cleanExt"
    }

    fun isValidEmvQrisString(raw: String?): Boolean {
        val clean = raw?.trim()?.trim('\r', '\n').orEmpty()
        if (clean.length < 32 || !clean.startsWith("0002")) return false
        return clean.contains("5802ID", ignoreCase = true) || clean.contains("6304", ignoreCase = true)
    }

    fun parseAppLink(uri: Uri?): AppLinkRoute? = parseAppLinkUrl(uri?.toString())

    fun parseAppLinkUrl(rawUrl: String?): AppLinkRoute? {
        if (rawUrl.isNullOrBlank()) return null
        val parsed = runCatching { java.net.URI(rawUrl.trim()) }.getOrNull() ?: return null
        if (!parsed.scheme.equals(ShieldVault.httpsScheme(), ignoreCase = true)) return null
        if (!parsed.host.equals(ShieldVault.trustedHost(), ignoreCase = true)) return null
        return when (val link = SkyzzPageLinkParser.parse(rawUrl, ShieldVault.webBase())) {
            is ParsedCustomLink.CustomPage -> AppLinkRoute.OpenCustomPage(link.pageId, link.paramsJson)
            is ParsedCustomLink.Daget -> AppLinkRoute.OpenDaget(link.code)
            is ParsedCustomLink.Alias -> AppLinkRoute.OpenAlias(link.alias, link.paramsJson)
            is ParsedCustomLink.Native -> AppLinkRoute.OpenNative(link.screen, link.param)
            null -> null
        }
    }

    fun extractDagetCodeFromInput(input: String): String {
        val trimmed = input.trim()
        if (trimmed.contains("/daget/")) {
            return trimmed.substringAfter("/daget/").substringBefore("?").substringBefore("/").replace(Regex("[^A-Za-z0-9]"), "")
        }
        return trimmed.replace(Regex("[^A-Za-z0-9]"), "")
    }
}
