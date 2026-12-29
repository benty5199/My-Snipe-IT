import java.io.FileInputStream
import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

/*
 * 发布签名配置：从 android/keystore.properties 读取（该文件与 keystore 均不入库）。
 * 模板见 android/keystore.properties.example。
 * 文件不存在时自动降级为未签名构建，不影响日常 debug 开发。
 */
val keystorePropertiesFile = rootProject.file("keystore.properties")
val hasSigningConfig = keystorePropertiesFile.exists()
val keystoreProperties = Properties().apply {
    if (hasSigningConfig) {
        FileInputStream(keystorePropertiesFile).use { load(it) }
    }
}

android {
    namespace = "com.grokability.snipeitmobile"
    compileSdk = 34
    /*
     * 关闭 release 构建的致命 lint 检查。
     * 若构建机的 SDK 里存在命名异常的预览平台（例如 platforms/android-37.0），
     * AGP 8.6 的 lint 会以 `For input string: "37.0"` 直接中断 assembleRelease，
     * 与项目代码无关。需要检查代码问题时手动执行 `gradlew :app:lint`。
     */
    lint {
        checkReleaseBuilds = false
    }

    defaultConfig {
        applicationId = "com.grokability.snipeitmobile"
        minSdk = 24
        targetSdk = 34
        versionCode = 51
        versionName = "0.4.48"
        manifestPlaceholders["appAuthRedirectScheme"] = "com.grokability.snipeitmobile"
    }

    signingConfigs {
        create("release") {
            if (hasSigningConfig) {
                storeFile = rootProject.file(keystoreProperties.getProperty("storeFile"))
                storePassword = keystoreProperties.getProperty("storePassword")
                keyAlias = keystoreProperties.getProperty("keyAlias")
                keyPassword = keystoreProperties.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            if (hasSigningConfig) {
                signingConfig = signingConfigs.getByName("release")
            }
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
