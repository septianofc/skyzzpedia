# Skyzz Pedia — Panduan Konfigurasi & Build Android (APK & AAB Play Store)

## 1. Konfigurasi Aplikasi (`app/build.gradle.kts`)
Identitas dan alamat server ditanam langsung di `BuildConfig` agar tidak dapat diubah oleh member di sisi aplikasi:
- `applicationId`: `com.skyzzpediapay.app.id`
- `versionName`: `v1.0.0.0` (`versionCode = 1`)
- `SKYZZ_APP_NAME`: `Skyzz Pedia`
- `SKYZZ_APP_ID`: `APP-SKYZZ-001`
- `SKYZZ_API_BASE_URL`: `https://app.septianfr.web.id/api/v1`
- `SKYZZ_WEB_BASE_URL`: `https://app.septianfr.web.id`

## 2. Arsitektur Ringan & Mode Online Ketat
- Menggunakan **Kotlin + Jetpack Compose + Material 3 + OkHttp + org.json + WebView + BiometricPrompt + Android Photo Picker** (tanpa Room/Retrofit/Coil/material-icons-extended agar ukuran APK sangat ringan).
- **R8 Minification & Resource Shrinking** aktif di build `release`.
- **Mode Online Ketat**: saat dibuka, APK selalu memeriksa koneksi internet → `/app/health` → `/app/config` dengan exponential backoff retry. Jika offline atau server bermasalah, aplikasi menampilkan layar error profesional dengan tombol **Coba Lagi** (tidak pernah diam-diam membuka halaman palsu/offline).
- **Navigasi Internal Murni**: tidak menggunakan Deep Link, Android App Links, atau `assetlinks.json`.
- **Tema Otomatis**: mengikuti Mode Gelap / Terang sistem perangkat (`isSystemInDarkTheme()`) dan warna dinamis dari server.

## 3. Build Otomatis Release APK & Play Store AAB (GitHub Actions)
Workflow `/.github/workflows/build-release.yml` otomatis menandatangani dan membangun:
1. **Release Signed APK** (`app-release.apk`) untuk distribusi langsung.
2. **Release Signed AAB** (`app-release.aab`) siap unggah ke Google Play Console.

### Cara Menyiapkan GitHub Secrets (Opsional untuk Keystore Sendiri):
Jika ingin menggunakan upload keystore milik Anda sendiri di GitHub Repository → **Settings → Secrets and variables → Actions**:
- `KEYSTORE_BASE64`: isi file `.jks` dalam format base64
- `STORE_PASSWORD`: password keystore
- `KEY_PASSWORD`: password key alias `upload`

Jika secret tidak diisi, workflow secara otomatis membuat keystore produksi sementara untuk proses build & signing otomatis.

## 4. Build Manual Lokal
```bash
# Build Release Signed APK
gradle :app:assembleRelease

# Build Play Store Signed AAB
gradle :app:bundleRelease
```
