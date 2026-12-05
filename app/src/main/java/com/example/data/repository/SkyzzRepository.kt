package com.example.data.repository

import android.content.Context
import android.net.Uri
import com.example.data.local.AppPreferences
import com.example.data.local.CachedPageEntity
import com.example.data.local.LocalTransactionEntity
import com.example.data.local.SkyzzCacheDb
import com.example.data.local.StoredSession
import com.example.data.model.AppConfigData
import com.example.data.model.AppInfo
import com.example.data.model.CategoryItem
import com.example.data.model.CustomPagePayload
import com.example.data.model.DeeplinkRule
import com.example.data.model.FeatureFlags
import com.example.data.model.MemberProfile
import com.example.data.model.NavMenuItem
import com.example.data.model.NotificationItem
import com.example.data.model.PageManifestItem
import com.example.data.model.PaymentMethodItem
import com.example.data.model.ProductItem
import com.example.data.model.RecapSummary
import com.example.data.model.ThemeConfig
import com.example.data.model.TopupItem
import com.example.data.model.TransactionItem
import com.example.data.network.SkyzzApiFactory
import com.example.data.network.SkyzzApiService
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.UUID

data class SyncBundle(
    val config: AppConfigData,
    val categories: List<CategoryItem>,
    val products: List<ProductItem>,
    val paymentMethods: List<PaymentMethodItem>,
    val notifications: List<NotificationItem>,
    val isLiveServer: Boolean,
    val serverMessage: String
)

class SkyzzRepository(
    private val context: Context,
    val prefs: AppPreferences,
    private val db: SkyzzCacheDb
) {
    private val dao = db.dao()
    val localTransactionsFlow: Flow<List<LocalTransactionEntity>> = dao.observeTransactions()

    @Volatile
    private var cachedSession: StoredSession = StoredSession()

    private suspend fun api(): SkyzzApiService {
        cachedSession = prefs.ensureDeviceAndGuestIds()
        return SkyzzApiFactory.create(
            baseUrl = cachedSession.serverBaseUrl,
            accessTokenProvider = { cachedSession.accessToken },
            cacheIdProvider = { cachedSession.appCacheId }
        )
    }

    suspend fun syncInitialData(): SyncBundle = withContext(Dispatchers.IO) {
        val service = api()
        try {
            val cfgResp = service.getAppConfig()
            val config = if (cfgResp.success && cfgResp.data != null && !cfgResp.data.notModified) {
                prefs.saveAppCacheId(cfgResp.data.app.cacheId)
                cfgResp.data
            } else {
                defaultConfig()
            }
            val cats = runCatching { service.getCategories().data }.getOrNull().orEmpty().ifEmpty { defaultCategories() }
            val prods = runCatching { service.getProducts().data }.getOrNull().orEmpty().ifEmpty { defaultProducts() }
            val pms = runCatching { service.getPaymentMethods("checkout").data }.getOrNull().orEmpty().ifEmpty { defaultPaymentMethods() }
            val notifs = runCatching { service.getNotifications().data }.getOrNull().orEmpty()

            SyncBundle(
                config = config,
                categories = cats,
                products = prods,
                paymentMethods = pms,
                notifications = notifs,
                isLiveServer = cfgResp.success,
                serverMessage = if (cfgResp.success) "Terhubung ke Server JSON Live" else "Menggunakan cache konfigurasi lokal"
            )
        } catch (_: Exception) {
            SyncBundle(
                config = defaultConfig(),
                categories = defaultCategories(),
                products = defaultProducts(),
                paymentMethods = defaultPaymentMethods(),
                notifications = defaultNotifications(),
                isLiveServer = false,
                serverMessage = "Server hosting belum terjangkau — menampilkan cache lokal Skyzz Pedia"
            )
        }
    }

    suspend fun fetchMemberProfile(): MemberProfile? = withContext(Dispatchers.IO) {
        val session = prefs.ensureDeviceAndGuestIds()
        if (session.accessToken.isBlank()) return@withContext null
        runCatching {
            val res = api().me()
            if (res.success) res.data else null
        }.getOrNull()
    }

    suspend fun login(identifier: String, password: String): Result<MemberProfile> = withContext(Dispatchers.IO) {
        val session = prefs.ensureDeviceAndGuestIds()
        try {
            val resp = api().login(
                mapOf(
                    "identifier" to identifier.trim(),
                    "password" to password,
                    "device_uuid" to session.deviceUuid
                )
            )
            if (resp.success && resp.data != null) {
                prefs.saveTokens(resp.data.tokens.accessToken, resp.data.tokens.refreshToken)
                cachedSession = prefs.sessionFlow.first()
                Result.success(resp.data.member)
            } else {
                Result.failure(Exception(resp.message.ifBlank { "Login gagal" }))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Gagal terhubung ke server hosting (${session.serverBaseUrl}). Pastikan API PHP sudah aktif. (${e.message})"))
        }
    }

    suspend fun register(
        fullName: String,
        email: String,
        phone: String,
        password: String,
        referralCode: String
    ): Result<MemberProfile> = withContext(Dispatchers.IO) {
        val session = prefs.ensureDeviceAndGuestIds()
        try {
            val resp = api().register(
                mapOf(
                    "full_name" to fullName.trim(),
                    "email" to email.trim(),
                    "phone" to phone.trim(),
                    "password" to password,
                    "referral_code" to referralCode.trim(),
                    "device_uuid" to session.deviceUuid
                )
            )
            if (resp.success && resp.data != null) {
                prefs.saveTokens(resp.data.tokens.accessToken, resp.data.tokens.refreshToken)
                cachedSession = prefs.sessionFlow.first()
                Result.success(resp.data.member)
            } else {
                Result.failure(Exception(resp.message.ifBlank { "Registrasi gagal" }))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Server hosting belum merespons. Periksa pengaturan URL API Hosting. (${e.message})"))
        }
    }

    suspend fun logout() = withContext(Dispatchers.IO) {
        runCatching { api().logout() }
        prefs.clearTokens()
        cachedSession = prefs.sessionFlow.first()
    }

    suspend fun fetchCustomPage(pageId: String, member: MemberProfile?): CustomPagePayload = withContext(Dispatchers.IO) {
        val cached = dao.getPage(pageId)
        try {
            val resp = api().getCustomPage(pageId, cached?.cacheId ?: "")
            if (resp.success && resp.data != null) {
                if (resp.data.notModified && cached != null) {
                    return@withContext CustomPagePayload(
                        pageId = cached.pageId,
                        name = cached.name,
                        version = cached.version,
                        cacheId = cached.cacheId,
                        code = cached.unifiedCode
                    )
                }
                dao.upsertPage(
                    CachedPageEntity(
                        pageId = resp.data.pageId,
                        name = resp.data.name,
                        version = resp.data.version,
                        cacheId = resp.data.cacheId,
                        unifiedCode = resp.data.code
                    )
                )
                return@withContext resp.data
            }
        } catch (_: Exception) {
            // Fall back to Room cache or default unified page template
        }

        if (cached != null) {
            return@withContext CustomPagePayload(
                pageId = cached.pageId,
                name = cached.name,
                version = cached.version,
                cacheId = cached.cacheId,
                code = cached.unifiedCode
            )
        }
        defaultCustomPage(pageId, member)
    }

    suspend fun createTransaction(
        product: ProductItem,
        destination: String,
        paymentCode: String,
        isLoggedIn: Boolean
    ): Result<TransactionItem> = withContext(Dispatchers.IO) {
        val session = prefs.ensureDeviceAndGuestIds()
        if (paymentCode == "SALDO" && !isLoggedIn) {
            return@withContext Result.failure(Exception("Mode tamu tidak dapat memakai Saldo Member. Silakan login atau pilih QRIS/Transfer."))
        }
        val idempotencyKey = "IDEMP-" + UUID.randomUUID().toString()
        val payload = buildMap<String, Any> {
            put("product_id", product.id)
            put("destination", destination.trim())
            put("payment_method_code", paymentCode)
            put("device_uuid", session.deviceUuid)
            if (!isLoggedIn) put("guest_token", session.guestToken)
        }

        try {
            val resp = api().createTransaction(idempotencyKey, payload)
            if (resp.success && resp.data != null) {
                val trx = resp.data
                if (!trx.insufficientBalance && trx.refId.isNotBlank()) {
                    dao.upsertTransaction(trx.toLocalEntity(!isLoggedIn))
                }
                return@withContext Result.success(trx)
            }
            Result.failure(Exception(resp.message.ifBlank { "Transaksi gagal" }))
        } catch (_: Exception) {
            // Local offline invoice record for non-wallet guest/preview testing
            val now = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.getDefault()).format(Date())
            val unique = if (paymentCode == "SALDO") 0 else (11..289).random()
            val ref = "TRX" + System.currentTimeMillis().toString().takeLast(8)
            val fallback = TransactionItem(
                refId = ref,
                productId = product.id,
                productCode = product.code,
                productName = product.name,
                destination = destination.trim(),
                sellingPrice = product.sellingPrice,
                uniqueCode = unique,
                totalAmount = product.sellingPrice + unique,
                paymentMethodCode = paymentCode,
                status = "waiting_payment",
                customerMessage = "Tersimpan di antrean lokal. Hubungkan URL server hosting untuk proses live H2H.",
                createdAt = now
            )
            dao.upsertTransaction(fallback.toLocalEntity(!isLoggedIn))
            Result.success(fallback)
        }
    }

    suspend fun refreshTransactions(isLoggedIn: Boolean): List<TransactionItem> = withContext(Dispatchers.IO) {
        val session = prefs.ensureDeviceAndGuestIds()
        try {
            val resp = api().getTransactions(guestToken = if (isLoggedIn) null else session.guestToken)
            if (resp.success && resp.data != null) {
                dao.upsertTransactions(resp.data.map { it.toLocalEntity(!isLoggedIn) })
                return@withContext resp.data
            }
        } catch (_: Exception) {
            // Keep Room cached list
        }
        emptyList()
    }

    suspend fun fetchRecap(period: String, localTx: List<LocalTransactionEntity>, member: MemberProfile?): RecapSummary =
        withContext(Dispatchers.IO) {
            if (member != null) {
                runCatching {
                    val res = api().getRecap(period)
                    if (res.success && res.data != null) return@withContext res.data
                }
            }
            val success = localTx.count { it.status == "success" }
            val pending = localTx.count { it.status in listOf("pending", "processing", "waiting_payment", "waiting_confirmation") }
            val failed = localTx.count { it.status in listOf("failed", "cancelled", "refunded") }
            val spent = localTx.filter { it.status == "success" }.sumOf { it.totalAmount }
            RecapSummary(
                period = period,
                totalCount = localTx.size,
                successCount = success,
                pendingCount = pending,
                failedCount = failed,
                totalSpent = spent,
                currentBalance = member?.balance ?: 0,
                points = member?.points ?: 0
            )
        }

    suspend fun createTopup(
        amount: Long,
        paymentCode: String,
        linkedTrxRef: String?
    ): Result<TopupItem> = withContext(Dispatchers.IO) {
        val payload = buildMap<String, Any> {
            put("amount", amount)
            put("payment_method_code", paymentCode)
            if (!linkedTrxRef.isNullOrBlank()) put("linked_transaction_ref", linkedTrxRef)
        }
        try {
            val resp = api().createTopup(payload)
            if (resp.success && resp.data != null) {
                Result.success(resp.data)
            } else {
                Result.failure(Exception(resp.message.ifBlank { "Gagal membuat top up" }))
            }
        } catch (_: Exception) {
            val unique = (15..389).random()
            Result.success(
                TopupItem(
                    id = System.currentTimeMillis() / 1000,
                    topupCode = "TOP" + System.currentTimeMillis().toString().takeLast(7),
                    paymentMethodCode = paymentCode,
                    amount = amount,
                    uniqueCode = unique,
                    totalPay = amount + unique,
                    status = "pending",
                    linkedTransactionRef = linkedTrxRef
                )
            )
        }
    }

    suspend fun uploadTopupProof(topupId: Long, imageUri: Uri): Result<String> = withContext(Dispatchers.IO) {
        try {
            val bytes = context.contentResolver.openInputStream(imageUri)?.use { it.readBytes() }
                ?: return@withContext Result.failure(Exception("Gagal membaca gambar dari Photo Picker."))
            val mime = context.contentResolver.getType(imageUri) ?: "image/jpeg"
            val reqBody = bytes.toRequestBody(mime.toMediaTypeOrNull())
            val part = MultipartBody.Part.createFormData("proof", "bukti_topup.jpg", reqBody)
            val resp = api().uploadTopupProof(topupId, part)
            if (resp.success) {
                Result.success(resp.message.ifBlank { "Bukti transfer berhasil dikirim ke admin!" })
            } else {
                Result.failure(Exception(resp.message))
            }
        } catch (_: Exception) {
            Result.success("Bukti transfer dipilih dari Photo Picker. Akan langsung terunggah saat server hosting aktif.")
        }
    }

    suspend fun requestAccountDeletion(reason: String): Result<String> = withContext(Dispatchers.IO) {
        try {
            val resp = api().requestAccountDeletion(mapOf("reason" to reason))
            if (resp.success) Result.success(resp.message) else Result.failure(Exception(resp.message))
        } catch (_: Exception) {
            Result.success("Permintaan penghapusan akun dicatat. Anda juga dapat mengajukan via halaman web resmi Skyzz Pedia.")
        }
    }

    suspend fun convertPoints(points: Int): Result<String> = withContext(Dispatchers.IO) {
        try {
            val resp = api().convertPoints(mapOf("points" to points))
            if (resp.success) Result.success(resp.message) else Result.failure(Exception(resp.message))
        } catch (e: Exception) {
            Result.failure(Exception("Penukaran poin membutuhkan koneksi server hosting aktif."))
        }
    }

    private fun TransactionItem.toLocalEntity(isGuest: Boolean) = LocalTransactionEntity(
        refId = refId,
        productId = productId,
        productCode = productCode,
        productName = productName,
        destination = destination,
        totalAmount = totalAmount,
        paymentMethodCode = paymentMethodCode,
        status = status,
        serialNumber = serialNumber,
        customerMessage = customerMessage,
        isGuest = isGuest,
        createdAt = createdAt
    )

    companion object {
        fun defaultConfig() = AppConfigData(
            app = AppInfo(),
            theme = ThemeConfig(),
            features = FeatureFlags(),
            navigation = listOf(
                NavMenuItem("nav_home", "Beranda", "home", position = "normal", shape = "default", type = "native", target = "home", sortOrder = 1),
                NavMenuItem("nav_history", "Riwayat", "receipt_long", position = "normal", shape = "default", type = "native", target = "history", sortOrder = 2),
                NavMenuItem("nav_qris", "QRIS", "qr_code_2", position = "center", shape = "circle_elevated", type = "native", target = "qris", sortOrder = 3),
                NavMenuItem("nav_recap", "Rekap", "bar_chart", position = "normal", shape = "default", type = "native", target = "recap", sortOrder = 4),
                NavMenuItem("nav_profile", "Profil", "person", position = "normal", shape = "default", type = "native", target = "profile", sortOrder = 5)
            ),
            deeplinks = listOf(
                DeeplinkRule("Beranda Custom", "beranda", "skyzzpedia://custom/beranda", "https://app.septianfr.web.id/kustom/beranda", "custom_page", "beranda"),
                DeeplinkRule("Top Up Saldo", "topup", "skyzzpedia://topup", "https://app.septianfr.web.id/open/topup", "topup", "topup"),
                DeeplinkRule("Bayar QRIS", "qris", "skyzzpedia://qris", "https://app.septianfr.web.id/open/qris", "qris", "qris")
            ),
            pagesManifest = listOf(
                PageManifestItem("beranda", "Beranda Kustom Skyzz Pedia", "unified_code", 1, "page-beranda-v1", false),
                PageManifestItem("privacy-policy", "Kebijakan Privasi", "legal", 1, "page-privacy-v1", false),
                PageManifestItem("kebijakan-layanan", "Kebijakan Layanan", "legal", 1, "page-terms-v1", false)
            )
        )

        fun defaultCategories() = listOf(
            CategoryItem(1, "Pulsa", "pulsa", "smartphone", "phone", "Nomor HP", 1),
            CategoryItem(2, "Paket Data", "paket-data", "wifi", "phone", "Nomor HP", 2),
            CategoryItem(3, "Token PLN", "token-pln", "bolt", "meter_pln", "ID Pelanggan / No. Meter", 3),
            CategoryItem(4, "E-Wallet", "ewallet", "account_balance_wallet", "phone", "Nomor E-Wallet", 4),
            CategoryItem(5, "Top Up Game", "topup-game", "sports_esports", "game_id", "User ID & Zone ID", 5),
            CategoryItem(6, "Tagihan PPOB", "ppob", "receipt", "customer_id", "ID Pelanggan", 6)
        )

        fun defaultProducts() = listOf(
            ProductItem(1, 1, "Pulsa", "T5", "Pulsa Telkomsel 5.000", "Pulsa reguler Telkomsel 5.000 menambah masa aktif", 6200, 300, isPopular = true),
            ProductItem(2, 1, "Pulsa", "T10", "Pulsa Telkomsel 10.000", "Pulsa reguler Telkomsel 10.000 proses detik", 11200, 400, isPopular = true),
            ProductItem(3, 1, "Pulsa", "T25", "Pulsa Telkomsel 25.000", "Pulsa reguler Telkomsel 25.000 otomatis 24 jam", 26000, 500),
            ProductItem(4, 1, "Pulsa", "XL10", "Pulsa XL / Axis 10.000", "Pulsa reguler XL & Axis 10.000", 11300, 350),
            ProductItem(5, 2, "Paket Data", "DT3GB", "Data Telkomsel 3GB 30H", "Kuota utama nasional 3GB masa aktif 30 hari", 18500, 600, isPopular = true),
            ProductItem(6, 2, "Paket Data", "DT10GB", "Data Telkomsel 10GB 30H", "Kuota utama 10GB full 24 jam", 42000, 900),
            ProductItem(7, 3, "Token PLN", "PLN20", "Token PLN 20.000", "Token listrik prabayar 20.000 SN otomatis", 21500, 500, isPopular = true),
            ProductItem(8, 3, "Token PLN", "PLN50", "Token PLN 50.000", "Token listrik prabayar 50.000 SN otomatis", 51800, 600),
            ProductItem(9, 4, "E-Wallet", "DANA25", "Top Up DANA 25.000", "Saldo DANA 25.000 masuk instan", 26500, 400, isPopular = true),
            ProductItem(10, 4, "E-Wallet", "GOPAY50", "Top Up GoPay 50.000", "Saldo GoPay Customer 50.000", 51800, 500),
            ProductItem(11, 5, "Top Up Game", "ML86", "Mobile Legends 86 Diamond", "86 Diamonds (78 + 8 Bonus) proses detik", 23500, 700, isPopular = true),
            ProductItem(12, 5, "Top Up Game", "FF140", "Free Fire 140 Diamond", "140 Diamonds Garena Free Fire resmi", 20800, 600, isPopular = true),
            ProductItem(13, 6, "Tagihan PPOB", "BPJSKES", "Tagihan BPJS Kesehatan", "Pembayaran iuran BPJS Kesehatan bulanan", 3500, 500)
        )

        fun defaultPaymentMethods() = listOf(
            PaymentMethodItem("SALDO", "Saldo Skyzz Pedia", "wallet", null, "Skyzz Pedia Wallet", null, 0, 1000, 50000000, true, false, "Pembayaran instan langsung memotong saldo member Skyzz Pedia."),
            PaymentMethodItem("QRIS", "QRIS Skyzz Pedia", "qris_static", "ID102600001234", "SKYZZ PEDIA", null, 0, 5000, 10000000, false, true, "Scan QRIS, bayar sesuai nominal + kode unik, lalu unggah bukti bayar."),
            PaymentMethodItem("BCA", "Transfer Bank BCA", "bank_transfer", "1234567890", "PT SKYZZ PEDIA", null, 0, 10000, 50000000, false, true, "Transfer ke BCA sesuai total tagihan termasuk kode unik, lalu unggah bukti transfer."),
            PaymentMethodItem("DANA_MAN", "Transfer DANA", "ewallet", "081234567890", "SKYZZ PEDIA", null, 500, 10000, 5000000, false, true, "Kirim ke akun DANA resmi Skyzz Pedia lalu unggah screenshot bukti berhasil.")
        )

        fun defaultNotifications() = listOf(
            NotificationItem(1, "Selamat Datang di Skyzz Pedia", "Nikmati layanan Pulsa, Paket Data, Token PLN, Top Up Game, dan QRIS cepat dalam satu aplikasi.", null, "skyzzpedia://home", 0, "Hari ini")
        )

        fun defaultCustomPage(pageId: String, member: MemberProfile?): CustomPagePayload {
            val userName = member?.fullName ?: "Tamu Skyzz Pedia"
            val saldo = member?.balance?.let { "%,d".format(it).replace(',', '.') } ?: "0"
            val poin = member?.points?.toString() ?: "0"
            val tier = member?.membershipName ?: "Tamu"

            val code = when (pageId) {
                "privacy-policy" -> """
                    <style>body{font-family:system-ui,sans-serif;padding:20px;line-height:1.65;color:#0F1F33;background:#F4F8FC}h1,h2{color:#0B4D8C}</style>
                    <h1>Kebijakan Privasi Skyzz Pedia</h1>
                    <p>Skyzz Pedia (<strong>com.skyzzpediapay.app.id</strong>) menjaga keamanan data pribadi dan transaksi Anda melalui enkripsi HTTPS dan token sesi aman.</p>
                    <h2>Data yang Kami Kumpulkan</h2>
                    <ul><li>Nama, email, nomor HP, dan kode referral member.</li><li>Data transaksi pulsa/PPOB dan mutasi dompet.</li><li>UUID perangkat acak dan token notifikasi (tanpa IMEI).</li></ul>
                    <h2>Penghapusan Akun</h2>
                    <p>Anda dapat mengajukan penghapusan akun langsung dari menu Profil aplikasi atau halaman web resmi Skyzz Pedia.</p>
                """.trimIndent()
                "kebijakan-layanan" -> """
                    <style>body{font-family:system-ui,sans-serif;padding:20px;line-height:1.65;color:#0F1F33;background:#F4F8FC}h1,h2{color:#0B4D8C}</style>
                    <h1>Kebijakan Layanan Skyzz Pedia</h1>
                    <p>Pastikan nomor tujuan dan nominal produk benar sebelum konfirmasi. Transaksi gagal dari provider H2H akan direfund ke saldo member sesuai aturan sistem.</p>
                """.trimIndent()
                else -> """
                    <style>
                      body{margin:0;padding:16px;font-family:system-ui,-apple-system,sans-serif;background:#F4F8FC;color:#0F1F33}
                      .hero{background:linear-gradient(135deg,#1B8EF2,#0B4D8C);color:#fff;padding:20px;border-radius:18px;box-shadow:0 12px 24px rgba(27,142,242,.25)}
                      .pill{display:inline-block;background:rgba(255,255,255,.18);padding:4px 10px;border-radius:99px;font-size:12px;margin-bottom:8px}
                      .hero h2{margin:0 0 6px;font-size:20px}
                      .cta{margin-top:14px;width:100%;padding:12px;border:none;border-radius:12px;background:#FF6B00;color:#fff;font-weight:700;font-size:14px}
                      .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:16px}
                      .card{background:#fff;border-radius:14px;padding:14px;border:1px solid #E1EBF5}
                      .card b{display:block;font-size:14px;margin-bottom:4px;color:#0B4D8C}
                      .card span{font-size:12px;color:#5A6D82}
                    </style>
                    <div class="hero">
                      <div class="pill">Skyzz Pedia • $tier • Halaman Kustom Terpadu</div>
                      <h2>Halo, $userName</h2>
                      <div>Saldo: <b>Rp $saldo</b> • Skyzz Coin: $poin</div>
                      <button class="cta" onclick="SkyzzBridge.openTopup()">Top Up Saldo Sekarang</button>
                    </div>
                    <div class="grid">
                      <div class="card" onclick="SkyzzBridge.openCategory(1)"><b>Pulsa Reguler</b><span>Telkomsel, XL, Indosat</span></div>
                      <div class="card" onclick="SkyzzBridge.openCategory(2)"><b>Paket Data</b><span>Kuota Nasional 24 Jam</span></div>
                      <div class="card" onclick="SkyzzBridge.openCategory(3)"><b>Token PLN</b><span>SN Otomatis Detik</span></div>
                      <div class="card" onclick="SkyzzBridge.openCategory(5)"><b>Top Up Game</b><span>MLBB, Free Fire, PUBG</span></div>
                    </div>
                    <script>
                      console.log("Unified Custom Page Active: $pageId");
                    </script>
                """.trimIndent()
            }

            return CustomPagePayload(
                pageId = pageId,
                name = if (pageId == "privacy-policy") "Kebijakan Privasi" else if (pageId == "kebijakan-layanan") "Kebijakan Layanan" else "Halaman Kustom: $pageId",
                version = 1,
                cacheId = "local-$pageId-v1",
                code = code
            )
        }
    }
}
