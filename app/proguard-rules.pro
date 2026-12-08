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

# Keep Data Models, Security Modules & Play Integrity
-keep class com.example.core.** { *; }
-keep class com.example.security.** { *; }
-keep class com.google.android.play.core.integrity.** { *; }
-dontwarn com.google.android.play.core.**

# OkHttp / Okio / Conscrypt optional warnings
-dontwarn okhttp3.**
-dontwarn okio.**
-dontwarn javax.annotation.**
-dontwarn org.conscrypt.**
-dontwarn org.bouncycastle.**
-dontwarn org.openjsse.**

