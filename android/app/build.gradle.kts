plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

android {
    namespace = "com.grokability.snipeitmobile"
    compileSdk = 34

    defaultConfig {
        applicationId = "com.grokability.snipeitmobile"
        minSdk = 24
        targetSdk = 34
        versionCode = 32
        versionName = "0.4.29"
        manifestPlaceholders["appAuthRedirectScheme"] = "com.grokability.snipeitmobile"
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
        debug {
            isMinifyEnabled = false
        }
    }

    buildFeatures {
        buildConfig = true
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    kotlinOptions {
        jvmTarget = "17"
    }
}

dependencies {
    implementation("androidx.core:core-ktx:1.13.1")
    implementation("androidx.appcompat:appcompat:1.7.0")
    implementation("com.google.android.material:material:1.12.0")
    implementation("androidx.activity:activity-ktx:1.9.1")
    implementation("androidx.lifecycle:lifecycle-runtime-ktx:2.8.4")
    implementation("androidx.fragment:fragment-ktx:1.8.2")
    implementation("androidx.lifecycle:lifecycle-viewmodel-ktx:2.8.4")
    implementation("androidx.recyclerview:recyclerview:1.3.2")
    implementation("androidx.swiperefreshlayout:swiperefreshlayout:1.1.0")

    // ZXing embedded 扫码（纯本地依赖，不依赖 GMS；要求 minSdk 24+）
    implementation("com.journeyapps:zxing-android-embedded:4.3.0")

    implementation("androidx.security:security-crypto:1.0.0")
    implementation("net.openid:appauth:0.11.1")
}
