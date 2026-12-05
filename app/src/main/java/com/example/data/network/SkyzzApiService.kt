package com.example.data.network

import com.example.data.model.ApiEnvelope
import com.example.data.model.AppConfigData
import com.example.data.model.AuthResponse
import com.example.data.model.CategoryItem
import com.example.data.model.CustomPagePayload
import com.example.data.model.MemberProfile
import com.example.data.model.NotificationItem
import com.example.data.model.PaymentMethodItem
import com.example.data.model.ProductItem
import com.example.data.model.RecapSummary
import com.example.data.model.TopupItem
import com.example.data.model.TransactionItem
import com.squareup.moshi.Moshi
import com.squareup.moshi.kotlin.reflect.KotlinJsonAdapterFactory
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import retrofit2.Retrofit
import retrofit2.converter.moshi.MoshiConverterFactory
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.Header
import retrofit2.http.Multipart
import retrofit2.http.POST
import retrofit2.http.Part
import retrofit2.http.Path
import retrofit2.http.Query
import java.util.concurrent.TimeUnit

interface SkyzzApiService {
    @GET("app/config")
    suspend fun getAppConfig(): ApiEnvelope<AppConfigData>

    @GET("pages/{pageId}")
    suspend fun getCustomPage(
        @Path("pageId") pageId: String,
        @Header("X-App-Cache-Id") pageCacheId: String = ""
    ): ApiEnvelope<CustomPagePayload>

    @POST("auth/login")
    suspend fun login(@Body payload: Map<String, String>): ApiEnvelope<AuthResponse>

    @POST("auth/register")
    suspend fun register(@Body payload: Map<String, String>): ApiEnvelope<AuthResponse>

    @POST("auth/logout")
    suspend fun logout(): ApiEnvelope<Map<String, Boolean>>

    @GET("auth/me")
    suspend fun me(): ApiEnvelope<MemberProfile>

    @POST("auth/set-pin")
    suspend fun setPin(@Body payload: Map<String, String>): ApiEnvelope<Map<String, Any>>

    @POST("auth/delete-account")
    suspend fun requestAccountDeletion(@Body payload: Map<String, String>): ApiEnvelope<Map<String, String>>

    @GET("categories")
    suspend fun getCategories(): ApiEnvelope<List<CategoryItem>>

    @GET("categories/{categoryId}/products")
    suspend fun getProductsByCategory(@Path("categoryId") categoryId: Int): ApiEnvelope<List<ProductItem>>

    @GET("products")
    suspend fun getProducts(@Query("q") query: String? = null): ApiEnvelope<List<ProductItem>>

    @GET("payment-methods")
    suspend fun getPaymentMethods(@Query("mode") mode: String = "checkout"): ApiEnvelope<List<PaymentMethodItem>>

    @POST("transactions")
    suspend fun createTransaction(
        @Header("X-Idempotency-Key") idempotencyKey: String,
        @Body payload: Map<String, Any>
    ): ApiEnvelope<TransactionItem>

    @GET("transactions")
    suspend fun getTransactions(
        @Query("guest_token") guestToken: String? = null,
        @Query("status") status: String? = null
    ): ApiEnvelope<List<TransactionItem>>

    @GET("transactions/recap")
    suspend fun getRecap(@Query("period") period: String = "month"): ApiEnvelope<RecapSummary>

    @POST("wallet/topup")
    suspend fun createTopup(@Body payload: Map<String, Any>): ApiEnvelope<TopupItem>

    @Multipart
    @POST("wallet/topup/{topupId}/proof")
    suspend fun uploadTopupProof(
        @Path("topupId") topupId: Long,
        @Part proof: MultipartBody.Part
    ): ApiEnvelope<Map<String, Any>>

    @POST("wallet/convert-points")
    suspend fun convertPoints(@Body payload: Map<String, Int>): ApiEnvelope<Map<String, Any>>

    @GET("notifications")
    suspend fun getNotifications(): ApiEnvelope<List<NotificationItem>>
}

object SkyzzApiFactory {
    private val moshi: Moshi = Moshi.Builder()
        .addLast(KotlinJsonAdapterFactory())
        .build()

    fun create(
        baseUrl: String,
        accessTokenProvider: () -> String,
        cacheIdProvider: () -> String
    ): SkyzzApiService {
        val safeBase = if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/"
        val client = OkHttpClient.Builder()
            .connectTimeout(8, TimeUnit.SECONDS)
            .readTimeout(15, TimeUnit.SECONDS)
            .writeTimeout(15, TimeUnit.SECONDS)
            .addInterceptor { chain ->
                val token = accessTokenProvider()
                val reqBuilder = chain.request().newBuilder()
                    .header("Accept", "application/json")
                    .header("X-App-Id", "APP-SKYZZ-001")
                    .header("X-App-Package", "com.skyzzpediapay.app.id")
                    .header("X-App-Version", "v1.0.0.0")
                    .header("X-App-Version-Code", "1")
                val cacheId = cacheIdProvider()
                if (cacheId.isNotBlank() && chain.request().header("X-App-Cache-Id").isNullOrBlank()) {
                    reqBuilder.header("X-App-Cache-Id", cacheId)
                }
                if (token.isNotBlank()) {
                    reqBuilder.header("Authorization", "Bearer $token")
                }
                chain.proceed(reqBuilder.build())
            }
            .build()

        return Retrofit.Builder()
            .baseUrl(safeBase)
            .client(client)
            .addConverterFactory(MoshiConverterFactory.create(moshi))
            .build()
            .create(SkyzzApiService::class.java)
    }
}
