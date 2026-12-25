# Keep rules for ASAM PING release shrinking (preserves libv2ray reflection & data models)

# AndroidLibXrayLite / Go native bindings loaded via reflection in XrayEngineAdapter.kt
-keep class libv2ray.** { *; }
-keep interface libv2ray.** { *; }
-keep class go.** { *; }
-dontwarn libv2ray.**
-dontwarn go.**

# Keep Android VPN & core data models
-keep class com.example.vpn.** { *; }
-keep class com.example.data.** { *; }

# Keep Moshi / OkHttp reflection metadata
-keepattributes Signature, InnerClasses, EnclosingMethod, RuntimeVisibleAnnotations, RuntimeVisibleParameterAnnotations, AnnotationDefault
-dontwarn okhttp3.**
-dontwarn okio.**
-keepclassmembers class * {
    @com.squareup.moshi.* <fields>;
    @com.squareup.moshi.* <methods>;
}
