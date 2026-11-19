import java.net.URI
import java.util.Properties

plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.compose)
    alias(libs.plugins.kotlin.serialization)
}

// Push notifications: only switch on Firebase once google-services.json has been downloaded
// from the Firebase console into this folder (android/app/). Until then the app builds and runs
// without push notifications.
if (file("google-services.json").exists()) {
    apply(plugin = "com.google.gms.google-services")
}

// Read the backend URL from local.properties (different on emulator vs real phone).
val localProps = Properties().apply {
    val file = rootProject.file("local.properties")
    if (file.exists()) file.inputStream().use { load(it) }
}
// Order: -PapiBaseUrl=... on the command line (demo APK), then local.properties, then the emulator default.
//   Demo APK:  ./gradlew assembleDebug -PapiBaseUrl=https://trustbridge.motoride.site/api/
val apiBaseUrl: String = (project.findProperty("apiBaseUrl") as String?)
    ?: localProps.getProperty("api.baseUrl")
    ?: "http://10.0.2.2:8000/api/"

// "Sign in with Google": the WEB client ID from Firebase > Authentication > Google (not a secret).
// Empty -> the "Continue with Google" button is hidden.  local.properties:  google.webClientId=123-abc.apps.googleusercontent.com
val googleWebClientId: String = (project.findProperty("googleWebClientId") as String?)
    ?: localProps.getProperty("google.webClientId")
    ?: ""

android {
    namespace = "com.trustbridge.app"
    compileSdk = 37

    defaultConfig {
        applicationId = "com.trustbridge.app"
        minSdk = 26
        targetSdk = 37
        versionCode = 1
        versionName = "0.1"

        // Available in Kotlin as BuildConfig.API_BASE_URL
        buildConfigField("String", "API_BASE_URL", "\"$apiBaseUrl\"")
        buildConfigField("String", "GOOGLE_WEB_CLIENT_ID", "\"$googleWebClientId\"")
        // Share links https://<this host>/join/ABC123 open the app (AndroidManifest.xml, "join" intent filter)
        manifestPlaceholders["shareHost"] = URI(apiBaseUrl).host
    }

    buildTypes {
        release {
            isMinifyEnabled = false
        }
    }

    buildFeatures {
        compose = true
        buildConfig = true
    }
}

dependencies {
    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.activity.compose)
    implementation(libs.androidx.navigation.compose)
    implementation(libs.androidx.lifecycle.viewmodel.compose)
    implementation(libs.androidx.lifecycle.runtime.compose)
    implementation(libs.androidx.datastore.preferences)

    implementation(platform(libs.compose.bom))
    implementation(libs.compose.ui)
    implementation(libs.compose.ui.tooling.preview)
    implementation(libs.compose.material3)
    implementation(libs.compose.material.icons.extended)
    debugImplementation(libs.compose.ui.tooling)

    implementation(libs.retrofit)
    implementation(libs.retrofit.kotlinx.serialization)
    implementation(libs.okhttp.logging)
    implementation(libs.kotlinx.serialization.json)

    // A4 Verify Identity: in-app front camera video + on-device face detection
    implementation(libs.camerax.camera2)
    implementation(libs.camerax.lifecycle)
    implementation(libs.camerax.video)
    implementation(libs.camerax.view)
    implementation(libs.mlkit.face.detection)
    implementation(libs.mlkit.text.recognition)

    // Opens Stripe Checkout in an in-app browser tab (Custom Tab)
    implementation(libs.androidx.browser)

    // Push notifications (Firebase Cloud Messaging)
    implementation(platform(libs.firebase.bom))
    implementation(libs.firebase.messaging)

    // Loads deal photos from the server's signed links
    implementation(libs.zxing.core)
    implementation(libs.androidx.biometric)
    implementation(libs.androidx.credentials)
    implementation(libs.androidx.credentials.play.services)
    implementation(libs.googleid)
    implementation(libs.play.services.code.scanner)
    implementation(libs.coil.compose)
    implementation(libs.coil.network.okhttp)

    testImplementation(libs.junit)
}
