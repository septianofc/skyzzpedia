# Skyzz Pedia Release R8 / ProGuard Rules

# Preserve WebView JavascriptInterface bridge methods & annotated signatures
-keepattributes JavascriptInterface
-keepattributes *Annotation*
-keepattributes Signature,InnerClasses,EnclosingMethod
-keepclassmembers class * {
    @android.webkit.JavascriptInterface <methods>;
}
-keep class com.example.ui.SkyzzJsBridge { *; }
-keep interface com.example.ui.SkyzzJsBridgeActions { *; }

# Keep Firebase Cloud Messaging service & Parcelables
-keep class com.example.core.SkyzzFirebaseMessagingService { *; }
-keep class com.google.firebase.messaging.** { *; }
-dontwarn com.google.firebase.**

# Keep Data Models & Security Auditor
-keep class com.example.core.** { *; }

# OkHttp / Okio / Conscrypt optional warnings
-dontwarn okhttp3.**
-dontwarn okio.**
-dontwarn javax.annotation.**
-dontwarn org.conscrypt.**
-dontwarn org.bouncycastle.**
-dontwarn org.openjsse.**

