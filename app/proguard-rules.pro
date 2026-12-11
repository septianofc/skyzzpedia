# Skyzz Pedia Release R8 / Banking-Grade Obfuscation Rules

# Aggressively obfuscate & repackage all application classes, fields, and methods
# so decompiling the APK yields random/short identifiers (o.a, o.b, etc.)
-repackageclasses 'o'
-allowaccessmodification
-overloadaggressively
-optimizationpasses 5
-renamesourcefileattribute o

# Strip all Log calls in Release builds
-assumenosideeffects class android.util.Log {
    public static boolean isLoggable(java.lang.String, int);
    public static int v(...);
    public static int i(...);
    public static int w(...);
    public static int d(...);
}

# Preserve WebView @JavascriptInterface bridge methods only (class internals stay obfuscated)
-keepattributes JavascriptInterface
-keepattributes *Annotation*
-keepattributes Signature,InnerClasses,EnclosingMethod
-keepclassmembers class com.example.ui.webview.SkyzzJsBridge {
    @android.webkit.JavascriptInterface <methods>;
}
-keepclassmembers class * {
    @android.webkit.JavascriptInterface <methods>;
}

# Keep Manifest-referenced Android components only
-keep class com.example.MainActivity
-keep class com.example.core.SkyzzFirebaseMessagingService

# Keep Firebase Cloud Messaging, Play Integrity & Credential Manager runtime hooks
-keep class com.google.firebase.messaging.** { *; }
-dontwarn com.google.firebase.**
-keep class com.google.android.play.core.integrity.** { *; }
-dontwarn com.google.android.play.core.**
-keep class androidx.credentials.** { *; }
-dontwarn androidx.credentials.**
-keep class com.google.android.libraries.identity.googleid.** { *; }
-dontwarn com.google.android.libraries.identity.googleid.**

# OkHttp / Okio / Conscrypt optional warnings
-dontwarn okhttp3.**
-dontwarn okio.**
-dontwarn javax.annotation.**
-dontwarn org.conscrypt.**
-dontwarn org.bouncycastle.**
-dontwarn org.openjsse.**
