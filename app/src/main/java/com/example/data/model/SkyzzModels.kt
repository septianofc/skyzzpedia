package com.example.data.model

import com.squareup.moshi.Json

data class ApiEnvelope<T>(
    val success: Boolean = false,
    val message: String = "",
    val data: T? = null,
    val error: ApiErrorInfo? = null
)

data class ApiErrorInfo(
    val code: String = "",
    val details: Any? = null
)

data class AppConfigData(
    @Json(name = "not_modified") val notModified: Boolean = false,
    val app: AppInfo = AppInfo(),
    val theme: ThemeConfig = ThemeConfig(),
    val features: FeatureFlags = FeatureFlags(),
    val update: UpdateInfo = UpdateInfo(),
    val navigation: List<NavMenuItem> = emptyList(),
    val deeplinks: List<DeeplinkRule> = emptyList(),
    @Json(name = "pages_manifest") val pagesManifest: List<PageManifestItem> = emptyList(),
    @Json(name = "member_authenticated") val memberAuthenticated: Boolean = false
)

data class AppInfo(
    val id: String = "APP-SKYZZ-001",
    val name: String = "Skyzz Pedia",
    @Json(name = "store_name") val storeName: String = "Skyzz Pedia",
    @Json(name = "package_name") val packageName: String = "com.skyzzpediapay.app.id",
    val version: String = "v1.0.0.0",
    @Json(name = "version_code") val versionCode: Int = 1,
    @Json(name = "cache_id") val cacheId: String = "skyzzpedia-v1",
    @Json(name = "logo_url") val logoUrl: String? = null,
    @Json(name = "website_url") val websiteUrl: String = "https://app.septianfr.web.id",
    @Json(name = "privacy_policy_url") val privacyPolicyUrl: String = "https://app.septianfr.web.id/privacy-policy",
    @Json(name = "terms_url") val termsUrl: String = "https://app.septianfr.web.id/kebijakan-layanan",
    @Json(name = "account_deletion_url") val accountDeletionUrl: String = "https://app.septianfr.web.id/akun/account-deletion",
    @Json(name = "admin_whatsapp") val adminWhatsapp: String = "6281234567890",
    @Json(name = "admin_email") val adminEmail: String = "support@septianfr.web.id",
    @Json(name = "maintenance_mode") val maintenanceMode: Boolean = false,
    @Json(name = "maintenance_message") val maintenanceMessage: String = ""
)

data class ThemeConfig(
    val primary: String = "#1B8EF2",
    val dark: String = "#0B4D8C",
    val light: String = "#E8F4FE",
    val accent: String = "#FF6B00"
)

data class FeatureFlags(
    @Json(name = "require_login") val requireLogin: Boolean = false,
    @Json(name = "guest_mode") val guestMode: Boolean = true,
    @Json(name = "guest_can_transact") val guestCanTransact: Boolean = true,
    @Json(name = "google_login") val googleLogin: Boolean = true,
    @Json(name = "wallet_enabled") val walletEnabled: Boolean = true,
    @Json(name = "qris_enabled") val qrisEnabled: Boolean = true,
    @Json(name = "pin_lock_enabled") val pinLockEnabled: Boolean = true,
    @Json(name = "biometric_enabled") val biometricEnabled: Boolean = true,
    @Json(name = "show_topup_on_low_balance") val showTopupOnLowBalance: Boolean = true,
    @Json(name = "require_topup_proof") val requireTopupProof: Boolean = true,
    @Json(name = "point_name") val pointName: String = "Skyzz Coin",
    @Json(name = "point_to_rupiah") val pointToRupiah: Int = 10,
    @Json(name = "store_open_hours") val storeOpenHours: String = "00:00 - 23:59 WIB"
)

data class UpdateInfo(
    val available: Boolean = false,
    val force: Boolean = false,
    @Json(name = "latest_version") val latestVersion: String = "v1.0.0.0",
    @Json(name = "latest_version_code") val latestVersionCode: Int = 1,
    @Json(name = "download_url") val downloadUrl: String = "",
    @Json(name = "play_store_url") val playStoreUrl: String = "",
    val message: String = "",
    val changelog: List<String> = emptyList()
)

data class NavMenuItem(
    val id: String = "",
    val label: String = "",
    @Json(name = "icon_name") val iconName: String = "home",
    @Json(name = "icon_url") val iconUrl: String? = null,
    val position: String = "normal",
    val shape: String = "default",
    val type: String = "native",
    val target: String = "home",
    @Json(name = "sort_order") val sortOrder: Int = 0,
    @Json(name = "requires_login") val requiresLogin: Boolean = false
)

data class DeeplinkRule(
    val name: String = "",
    @Json(name = "path_pattern") val pathPattern: String = "",
    @Json(name = "scheme_url") val schemeUrl: String = "",
    @Json(name = "web_url") val webUrl: String = "",
    @Json(name = "target_type") val targetType: String = "custom_page",
    @Json(name = "target_value") val targetValue: String = "",
    @Json(name = "requires_login") val requiresLogin: Boolean = false
)

data class PageManifestItem(
    @Json(name = "page_id") val pageId: String = "",
    val name: String = "",
    @Json(name = "page_type") val pageType: String = "unified_code",
    val version: Int = 1,
    @Json(name = "cache_id") val cacheId: String = "",
    @Json(name = "requires_login") val requiresLogin: Boolean = false
)

data class CustomPagePayload(
    @Json(name = "not_modified") val notModified: Boolean = false,
    @Json(name = "page_id") val pageId: String = "",
    val name: String = "",
    val type: String = "unified_code",
    val version: Int = 1,
    @Json(name = "cache_id") val cacheId: String = "",
    @Json(name = "requires_login") val requiresLogin: Boolean = false,
    val code: String = "",
    @Json(name = "api_permissions") val apiPermissions: List<String> = emptyList()
)

data class AuthTokens(
    @Json(name = "token_type") val tokenType: String = "Bearer",
    @Json(name = "access_token") val accessToken: String = "",
    @Json(name = "refresh_token") val refreshToken: String = "",
    @Json(name = "expires_in") val expiresIn: Int = 3600
)

data class MemberProfile(
    val id: Long = 0,
    @Json(name = "full_name") val fullName: String = "Tamu Skyzz Pedia",
    val email: String = "",
    val phone: String? = null,
    @Json(name = "photo_url") val photoUrl: String? = null,
    @Json(name = "referral_code") val referralCode: String = "-",
    val balance: Long = 0,
    @Json(name = "pending_balance") val pendingBalance: Long = 0,
    val points: Int = 0,
    val status: String = "active",
    @Json(name = "has_app_pin") val hasAppPin: Boolean = false,
    @Json(name = "has_trx_pin") val hasTrxPin: Boolean = false,
    @Json(name = "biometric_enabled") val biometricEnabled: Boolean = false,
    @Json(name = "membership_name") val membershipName: String = "Regular",
    @Json(name = "membership_color") val membershipColor: String = "#1B8EF2"
)

data class AuthResponse(
    val tokens: AuthTokens = AuthTokens(),
    val member: MemberProfile = MemberProfile()
)

data class CategoryItem(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
    @Json(name = "icon_name") val iconName: String = "smartphone",
    @Json(name = "input_type") val inputType: String = "phone",
    @Json(name = "input_label") val inputLabel: String = "Nomor Tujuan",
    @Json(name = "sort_order") val sortOrder: Int = 0
)

data class ProductItem(
    val id: Int = 0,
    @Json(name = "category_id") val categoryId: Int = 0,
    @Json(name = "category_name") val categoryName: String = "",
    val code: String = "",
    val name: String = "",
    val description: String = "",
    @Json(name = "selling_price") val sellingPrice: Long = 0,
    val commission: Long = 0,
    val stock: Int = 9999,
    @Json(name = "is_popular") val isPopular: Boolean = false,
    val status: String = "active"
)

data class PaymentMethodItem(
    val code: String = "",
    val name: String = "",
    @Json(name = "method_type") val methodType: String = "bank_transfer",
    @Json(name = "account_number") val accountNumber: String? = null,
    @Json(name = "account_name") val accountName: String? = null,
    @Json(name = "qris_image_url") val qrisImageUrl: String? = null,
    @Json(name = "admin_fee") val adminFee: Long = 0,
    @Json(name = "min_amount") val minAmount: Long = 10000,
    @Json(name = "max_amount") val maxAmount: Long = 10000000,
    @Json(name = "requires_login") val requiresLogin: Boolean = false,
    @Json(name = "requires_proof") val requiresProof: Boolean = true,
    val instructions: String = ""
)

data class TransactionItem(
    val id: Long = 0,
    @Json(name = "ref_id") val refId: String = "",
    @Json(name = "product_id") val productId: Int = 0,
    @Json(name = "product_code") val productCode: String = "",
    @Json(name = "product_name") val productName: String = "",
    val destination: String = "",
    @Json(name = "selling_price") val sellingPrice: Long = 0,
    @Json(name = "admin_fee") val adminFee: Long = 0,
    @Json(name = "unique_code") val uniqueCode: Int = 0,
    @Json(name = "total_amount") val totalAmount: Long = 0,
    @Json(name = "payment_method_code") val paymentMethodCode: String = "SALDO",
    @Json(name = "payment_status") val paymentStatus: String = "unpaid",
    val status: String = "waiting_payment",
    @Json(name = "serial_number") val serialNumber: String? = null,
    @Json(name = "customer_message") val customerMessage: String? = null,
    @Json(name = "created_at") val createdAt: String = "",
    // Insufficient balance auto-topup fields returned by POST /transactions
    @Json(name = "insufficient_balance") val insufficientBalance: Boolean = false,
    @Json(name = "current_balance") val currentBalance: Long = 0,
    @Json(name = "required_amount") val requiredAmount: Long = 0,
    val shortfall: Long = 0,
    @Json(name = "linked_transaction_ref") val linkedTransactionRef: String? = null
)

data class RecapSummary(
    val period: String = "month",
    @Json(name = "total_count") val totalCount: Int = 0,
    @Json(name = "success_count") val successCount: Int = 0,
    @Json(name = "pending_count") val pendingCount: Int = 0,
    @Json(name = "failed_count") val failedCount: Int = 0,
    @Json(name = "total_spent") val totalSpent: Long = 0,
    @Json(name = "current_balance") val currentBalance: Long = 0,
    val points: Int = 0
)

data class TopupItem(
    val id: Long = 0,
    @Json(name = "topup_code") val topupCode: String = "",
    @Json(name = "payment_method_code") val paymentMethodCode: String = "QRIS",
    val amount: Long = 0,
    @Json(name = "admin_fee") val adminFee: Long = 0,
    @Json(name = "unique_code") val uniqueCode: Int = 0,
    @Json(name = "total_pay") val totalPay: Long = 0,
    val status: String = "pending",
    @Json(name = "linked_transaction_ref") val linkedTransactionRef: String? = null,
    @Json(name = "proof_image_url") val proofImageUrl: String? = null,
    @Json(name = "created_at") val createdAt: String = ""
)

data class NotificationItem(
    val id: Long = 0,
    val title: String = "",
    val body: String = "",
    @Json(name = "image_url") val imageUrl: String? = null,
    val deeplink: String? = null,
    @Json(name = "is_read") val isRead: Int = 0,
    @Json(name = "created_at") val createdAt: String = ""
)
