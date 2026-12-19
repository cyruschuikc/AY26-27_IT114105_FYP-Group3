plugins {alias(libs.plugins.android.application) }

android {
    namespace = "com.example.teambox_alpha"
    compileSdk {version = release(36) {minorApiLevel = 1}}

    defaultConfig {
        applicationId = "com.example.teambox"
        minSdk = 32
        targetSdk = 36
        versionCode = 29    //should be updating in every update
        val lastGit = "3921fd5" //should be updating in every update
        val verSatisfactionLevel = "ID" //ID: in Develop
        val regionSatisfied = "L" //L: Local (ALPHA)
//        versionName = regionSatisfied + verSatisfactionLevel + "2.9.5"
        versionName = regionSatisfied + verSatisfactionLevel + 2.9 + "-" + lastGit
        // testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_11
        targetCompatibility = JavaVersion.VERSION_11
    }
}

dependencies {
implementation(libs.activity.ktx)
    //    implementation(libs.activity.ktx)
    implementation(libs.appcompat)
    implementation(libs.constraintlayout)
//    implementation(libs.constraintlayout)
    implementation(libs.material)
    testImplementation(libs.junit)
    androidTestImplementation(libs.espresso.core)
    androidTestImplementation(libs.ext.junit)
}
