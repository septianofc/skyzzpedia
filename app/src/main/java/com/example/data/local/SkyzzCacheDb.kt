package com.example.data.local

import android.content.Context
import androidx.room.Dao
import androidx.room.Database
import androidx.room.Entity
import androidx.room.Insert
import androidx.room.OnConflictStrategy
import androidx.room.PrimaryKey
import androidx.room.Query
import androidx.room.Room
import androidx.room.RoomDatabase
import kotlinx.coroutines.flow.Flow

@Entity(tableName = "cached_pages")
data class CachedPageEntity(
    @PrimaryKey val pageId: String,
    val name: String,
    val version: Int,
    val cacheId: String,
    val unifiedCode: String,
    val updatedAtMillis: Long = System.currentTimeMillis()
)

@Entity(tableName = "local_transactions")
data class LocalTransactionEntity(
    @PrimaryKey val refId: String,
    val productId: Int,
    val productCode: String,
    val productName: String,
    val destination: String,
    val totalAmount: Long,
    val paymentMethodCode: String,
    val status: String,
    val serialNumber: String? = null,
    val customerMessage: String? = null,
    val isGuest: Boolean = false,
    val createdAt: String = ""
)

@Dao
interface SkyzzCacheDao {
    @Query("SELECT * FROM cached_pages WHERE pageId = :pageId LIMIT 1")
    suspend fun getPage(pageId: String): CachedPageEntity?

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun upsertPage(page: CachedPageEntity)

    @Query("SELECT * FROM local_transactions ORDER BY createdAt DESC LIMIT 100")
    fun observeTransactions(): Flow<List<LocalTransactionEntity>>

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun upsertTransactions(items: List<LocalTransactionEntity>)

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun upsertTransaction(item: LocalTransactionEntity)
}

@Database(
    entities = [CachedPageEntity::class, LocalTransactionEntity::class],
    version = 1,
    exportSchema = false
)
abstract class SkyzzCacheDb : RoomDatabase() {
    abstract fun dao(): SkyzzCacheDao

    companion object {
        @Volatile
        private var INSTANCE: SkyzzCacheDb? = null

        fun getInstance(context: Context): SkyzzCacheDb =
            INSTANCE ?: synchronized(this) {
                INSTANCE ?: Room.databaseBuilder(
                    context.applicationContext,
                    SkyzzCacheDb::class.java,
                    "skyzz_pedia_cache.db"
                ).fallbackToDestructiveMigration().build().also { INSTANCE = it }
            }
    }
}
