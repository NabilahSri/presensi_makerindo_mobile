package com.makerindo.presensi

import android.app.AppOpsManager
import android.content.Context
import android.content.pm.ApplicationInfo
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationManager
import android.os.Build
import android.provider.Settings
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    private val locationSecurityChannel = "com.makerindo.presensi/location_security"

    private val knownFakeGpsPackages = setOf(
        "com.lexa.fakegps",
        "com.incorporateapps.fakegps.fre",
        "com.incorporateapps.fakegps",
        "com.incorporateapps.fakegps_route",
        "com.fakegps.mock",
        "com.blogspot.newapphorizons.fakegps",
        "com.gsmartstudio.fakegps",
        "com.rosteam.gpsemulator",
        "com.evezzon.fakegps",
        "com.just4fun.fakegps",
        "com.lkr.fakelocation",
        "com.theappninjas.fakegpsjoystick",
        "com.theappninjas.gpsjoystick",
        "org.hola.gpslocation",
        "com.pe.fakegps",
        "com.fly.gps",
        "fr.dvilleneuve.lockito",
        "com.mock.location",
        "com.marlon.floating.fake.location",
        "com.fakegps.go",
        "com.xposed.fakelocation",
        "com.lerist.fakelocation",
        "com.dv.fakegps",
    )

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, locationSecurityChannel)
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "checkLocationSecurity" -> {
                        try {
                            result.success(inspectLocationSecurity())
                        } catch (e: Exception) {
                            result.error("LOCATION_SECURITY_ERROR", e.message, null)
                        }
                    }
                    else -> result.notImplemented()
                }
            }
    }

    private fun inspectLocationSecurity(): Map<String, Any> {
        val signals = mutableSetOf<String>()
        val detectedMockApps = mutableListOf<String>()
        var mockProviderDetected = false

        // 1. Cek last known location dari provider sistem (GPS, Network, Fused)
        try {
            val locationManager = getSystemService(Context.LOCATION_SERVICE) as? LocationManager
            if (locationManager != null) {
                val providers = mutableListOf(
                    LocationManager.GPS_PROVIDER,
                    LocationManager.NETWORK_PROVIDER
                )
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                    providers.add(LocationManager.FUSED_PROVIDER)
                }
                for (provider in providers) {
                    try {
                        val loc: Location? = locationManager.getLastKnownLocation(provider)
                        if (loc != null && isLocationMocked(loc)) {
                            mockProviderDetected = true
                            signals.add("MOCK_PROVIDER")
                        }
                    } catch (_: SecurityException) {
                        // Abaikan jika izin lokasi belum diberikan
                    } catch (_: Exception) {
                        // Provider tidak tersedia pada perangkat ini
                    }
                }
            }
        } catch (_: Exception) {
            // Fallback aman
        }

        // 2. Cek setting ALLOW_MOCK_LOCATION pada Android lama (< Marshmallow)
        @Suppress("DEPRECATION")
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.M) {
            try {
                val allowMock = Settings.Secure.getString(
                    contentResolver,
                    Settings.Secure.ALLOW_MOCK_LOCATION
                )
                if (allowMock != null && allowMock != "0") {
                    mockProviderDetected = true
                    signals.add("ALLOW_MOCK_LOCATION_ENABLED")
                }
            } catch (_: Exception) {
            }
        }

        // 3. Cek aplikasi Fake GPS yang terpasang (daftar dikenal & permission ACCESS_MOCK_LOCATION)
        try {
            val pm = packageManager
            for (pkgName in knownFakeGpsPackages) {
                if (isPackageInstalled(pm, pkgName)) {
                    detectedMockApps.add(pkgName)
                }
            }

            val installedPackages = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                pm.getInstalledPackages(PackageManager.PackageInfoFlags.of(PackageManager.GET_PERMISSIONS.toLong()))
            } else {
                @Suppress("DEPRECATION")
                pm.getInstalledPackages(PackageManager.GET_PERMISSIONS)
            }

            for (pkgInfo in installedPackages) {
                val pkgName = pkgInfo.packageName ?: continue
                if (pkgName == packageName) continue
                val appInfo = pkgInfo.applicationInfo
                val isSystemApp = appInfo != null && (appInfo.flags and ApplicationInfo.FLAG_SYSTEM) != 0
                if (isSystemApp) continue

                val requestedPermissions = pkgInfo.requestedPermissions ?: continue
                if (requestedPermissions.contains("android.permission.ACCESS_MOCK_LOCATION")) {
                    if (!detectedMockApps.contains(pkgName)) {
                        detectedMockApps.add(pkgName)
                    }
                }
            }

            if (detectedMockApps.isNotEmpty()) {
                signals.add("FAKE_GPS_APP_INSTALLED")
            }
        } catch (_: Exception) {
        }

        // 4. Cek apakah aplikasi mock location aktif via AppOps (jika dapat dibaca)
        try {
            val appOps = getSystemService(Context.APP_OPS_SERVICE) as? AppOpsManager
            if (appOps != null) {
                for (pkgName in detectedMockApps) {
                    try {
                        val uid = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                            packageManager.getApplicationInfo(
                                pkgName,
                                PackageManager.ApplicationInfoFlags.of(0)
                            ).uid
                        } else {
                            @Suppress("DEPRECATION")
                            packageManager.getApplicationInfo(pkgName, 0).uid
                        }

                        val mode = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                            appOps.unsafeCheckOpNoThrow(AppOpsManager.OPSTR_MOCK_LOCATION, uid, pkgName)
                        } else {
                            @Suppress("DEPRECATION")
                            appOps.checkOpNoThrow(AppOpsManager.OPSTR_MOCK_LOCATION, uid, pkgName)
                        }

                        if (mode == AppOpsManager.MODE_ALLOWED) {
                            mockProviderDetected = true
                            signals.add("FAKE_GPS_MOCK_APP_SET")
                        }
                    } catch (_: Exception) {
                    }
                }
            }
        } catch (_: Exception) {
        }

        // 5. Status developer mode (hanya informasional agar tidak mengganggu testing)
        val developerModeEnabled = try {
            Settings.Global.getInt(
                contentResolver,
                Settings.Global.DEVELOPMENT_SETTINGS_ENABLED,
                0
            ) == 1
        } catch (_: Exception) {
            false
        }

        return mapOf(
            "isMockLocation" to (mockProviderDetected || detectedMockApps.isNotEmpty()),
            "mockProviderDetected" to mockProviderDetected,
            "detectedMockApps" to detectedMockApps,
            "signals" to signals.toList(),
            "developerModeEnabled" to developerModeEnabled,
        )
    }

    private fun isLocationMocked(location: Location): Boolean {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            location.isMock
        } else {
            @Suppress("DEPRECATION")
            location.isFromMockProvider
        }
    }

    private fun isPackageInstalled(pm: PackageManager, pkgName: String): Boolean {
        return try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
                pm.getPackageInfo(pkgName, PackageManager.PackageInfoFlags.of(0))
            } else {
                @Suppress("DEPRECATION")
                pm.getPackageInfo(pkgName, 0)
            }
            true
        } catch (_: PackageManager.NameNotFoundException) {
            false
        }
    }
}
