# Skyzz Pedia Release R8 Minification, Shrinking & Obfuscation Rules

# Standard R8 full-mode optimization & obfuscation (without -overloadaggressively or
# -repackageclasses 'o', which cause VerifyError / NoSuchMethodError across Compose,
# OneSignal, WorkManager, and AndroidX Startup under AGP 9.1.1).
-renamesourcefileattribute SourceFile
-keepattributes SourceFile,LineNumberTable,JavascriptInterface,Signature,InnerClasses,EnclosingMethod,RuntimeVisibleAnnotations,AnnotationDefault
-optimizationpasses 5

# Strip verbose Log calls in Release builds (keep Log.e/wtf for fatal diagnostics)
-assumenosideeffects class android.util.Log {
    public static boolean isLoggable(java.lang.String, int);
    public static int v(...);
    public static int i(...);
    public static int w(...);
    public static int d(...);
}

# Preserve WebView @JavascriptInterface bridge methods only (class internals stay obfuscated)
-keepclassmembers class com.example.ui.webview.SkyzzJsBridge {
    @android.webkit.JavascriptInterface <methods>;
}
-keepclassmembers class * {
    @android.webkit.JavascriptInterface <methods>;
}

# Keep Manifest-referenced Android components, Coil ImageLoaderFactory, Room/WorkManager & Startup Initializers
-keep class com.example.SkyzzApplication implements coil.ImageLoaderFactory {
    <init>();
    public coil.ImageLoader newImageLoader();
}
-keep class com.example.MainActivity { <init>(); }
-keep class com.example.core.SkyzzFirebaseMessagingService { <init>(); }
-keep class * extends androidx.room.RoomDatabase { <init>(...); }
-keep class androidx.work.impl.WorkDatabase_Impl { <init>(...); }
-keep class * extends androidx.work.InputMerger { <init>(...); }
-keep class * implements androidx.startup.Initializer {
    <init>(...);
    public java.lang.Object create(android.content.Context);
    public java.util.List dependencies();
}
-keep class * extends androidx.work.Worker { <init>(...); }
-keep class * extends androidx.work.CoroutineWorker { <init>(...); }
-keep class * extends androidx.work.ListenableWorker { <init>(...); }

# Keep Android reflection hooks used by DeviceKeyStoreManager & RootDetector
-keepclassmembers class android.security.keystore.KeyInfo {
    public boolean isInsideSecurityHardware();
}
-dontwarn android.security.keystore.KeyInfo
-keepclassmembers class android.os.SystemProperties {
    public static java.lang.String get(java.lang.String, java.lang.String);
    public static java.lang.String get(java.lang.String);
}
-dontwarn android.os.SystemProperties

# Rely on AAR consumer ProGuard rules for OneSignal, FCM, Play Integrity, Credentials, and GoogleID
# (Do NOT add blanket -keep class ... { *; } rules, which disable R8 shrinking & bloat classes.dex)
-keep class * implements com.google.firebase.components.ComponentRegistrar { <init>(...); }
-keep class * implements androidx.credentials.CredentialProvider { <init>(...); }
-dontwarn com.onesignal.**
-dontwarn com.google.firebase.**
-dontwarn com.google.android.play.core.**
-dontwarn androidx.credentials.**
-dontwarn com.google.android.libraries.identity.googleid.**

# OkHttp / Okio / Conscrypt optional warnings
-dontwarn okhttp3.**
-dontwarn okio.**
-dontwarn javax.annotation.**
-dontwarn org.conscrypt.**
-dontwarn org.bouncycastle.**
-dontwarn org.openjsse.**

# Biar laporan crash terbaca: nama kelas/metode milik app tidak diacak (tetap boleh di-shrink).
-keepnames class com.example.** { *; }
