# Skyzz Pedia — Struktur Proyek Android & Shared Hosting

Proyek ini berisi dua komponen lengkap dalam satu repositori GitHub siap pakai:

## 1. Aplikasi Android Produksi (`/app`)
- **Nama Aplikasi**: Skyzz Pedia
- **Package Name (`applicationId`)**: `com.skyzzpediapay.app.id`
- **Versi Awal**: `v1.0.0.0` (`versionCode = 1`)
- **Teknologi**: Kotlin + Jetpack Compose (Material Design 3), Room Cache, Retrofit + OkHttp + Moshi JSON Client, Android Photo Picker (tanpa izin penyimpanan luas), Biometric/PIN Lock, WebView Custom Page Engine dengan JS Bridge terbatas.
- **Lokasi Source**: `/app/src/main/java/com/example/` (direktori Gradle standar agar langsung bisa dikompilasi oleh AI Studio maupun GitHub Actions tanpa konfigurasi tambahan).
- **Build Produksi Otomatis (APK + AAB)**:
  Workflow `/.github/workflows/build-release.yml` otomatis membangun **Release APK** dan **Play Store AAB** tertandatangani (`upload` alias, mode produksi, bukan debug) setiap kali push ke branch `main` atau membuat tag `v*`.
  - Untuk update berkelanjutan di Google Play Console, tambahkan GitHub Repository Secrets:
    - `ANDROID_KEYSTORE_BASE64` (base64 dari file `my-upload-key.jks`)
    - `KEYSTORE_STORE_PASSWORD`
    - `KEYSTORE_KEY_PASSWORD`
  - Jika secret belum diisi, workflow akan otomatis membuat keystore produksi baru dan menampilkan SHA-256 fingerprint untuk disalin ke `hosting/.well-known/assetlinks.json`.

## 2. Backend JSON API & Web Admin Shared Hosting (`/hosting`)
- **100% Pure PHP 8.2+, MySQL/MariaDB, HTML5, CSS3, ES6 JavaScript** — tanpa file `.ts`, `.tsx`, Node.js, atau build frontend.
- Semua komunikasi ke APK menggunakan **strict JSON REST API** (`/api/v1/...`).
- Siap langsung di-upload ke `public_html/` pada cPanel / Shared Hosting.
- Lihat `/hosting/docs/README.md` dan `/hosting/docs/API_DOCS.md` untuk panduan instalasi & dokumentasi API lengkap.
