import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:geolocator/geolocator.dart';

class NativeLocationAudit {
  final bool isMockLocation;
  final bool mockProviderDetected;
  final List<String> detectedMockApps;
  final List<String> signals;
  final bool developerModeEnabled;

  const NativeLocationAudit({
    this.isMockLocation = false,
    this.mockProviderDetected = false,
    this.detectedMockApps = const [],
    this.signals = const [],
    this.developerModeEnabled = false,
  });

  factory NativeLocationAudit.fromMap(Map<dynamic, dynamic>? raw) {
    if (raw == null) return const NativeLocationAudit();
    final apps = (raw['detectedMockApps'] as List<dynamic>? ?? [])
        .map((e) => e.toString())
        .where((e) => e.trim().isNotEmpty)
        .toList();
    final signals = (raw['signals'] as List<dynamic>? ?? [])
        .map((e) => e.toString().toUpperCase())
        .where((e) => e.trim().isNotEmpty)
        .toList();

    return NativeLocationAudit(
      isMockLocation: raw['isMockLocation'] == true,
      mockProviderDetected: raw['mockProviderDetected'] == true,
      detectedMockApps: apps,
      signals: signals,
      developerModeEnabled: raw['developerModeEnabled'] == true,
    );
  }
}

class VerifiedLocationResult {
  final Position position;
  final bool isMockDetected;
  final List<String> signals;
  final List<String> detectedMockApps;
  final String? blockReason;

  const VerifiedLocationResult({
    required this.position,
    required this.isMockDetected,
    required this.signals,
    required this.detectedMockApps,
    this.blockReason,
  });

  bool get isTrusted => !isMockDetected && blockReason == null;
}

class LocationSecurityService {
  static const MethodChannel _channel = MethodChannel(
    'com.makerindo.presensi/location_security',
  );

  static const int defaultMaxAccuracyMeters = 150;
  static const Duration maxLocationAge = Duration(minutes: 2);

  /// Audit native Android untuk mendeteksi mock provider & aplikasi Fake GPS terpasang.
  Future<NativeLocationAudit> auditNativeAndroid() async {
    if (kIsWeb || !Platform.isAndroid) {
      return const NativeLocationAudit();
    }

    try {
      final raw = await _channel.invokeMethod<dynamic>('checkLocationSecurity');
      if (raw is Map) {
        return NativeLocationAudit.fromMap(raw);
      }
    } on MissingPluginException {
      // Aman saat dijalankan di environment test atau desktop
    } catch (_) {
      // Tetap lanjutkan pengecekan Geolocator.isMocked dan validasi server
    }

    return const NativeLocationAudit();
  }

  /// Ambil lokasi GPS terkini sekaligus jalankan pemeriksaan berlapis anti Fake GPS.
  Future<VerifiedLocationResult> fetchVerifiedLocation({
    bool enforceAntiFakeGps = true,
    int maxAccuracyMeters = defaultMaxAccuracyMeters,
  }) async {
    final nativeAudit = enforceAntiFakeGps
        ? await auditNativeAndroid()
        : const NativeLocationAudit();

    final pos = await Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(
        accuracy: LocationAccuracy.high,
        timeLimit: Duration(seconds: 15),
      ),
    );

    return evaluatePosition(
      position: pos,
      nativeAudit: nativeAudit,
      enforceAntiFakeGps: enforceAntiFakeGps,
      maxAccuracyMeters: maxAccuracyMeters,
      now: DateTime.now(),
    );
  }

  /// Fungsi evaluasi murni (mudah diuji di unit test) untuk menilai keaslian koordinat GPS.
  static VerifiedLocationResult evaluatePosition({
    required Position position,
    required NativeLocationAudit nativeAudit,
    bool enforceAntiFakeGps = true,
    int maxAccuracyMeters = defaultMaxAccuracyMeters,
    DateTime? now,
  }) {
    final currentTime = now ?? DateTime.now();
    final signals = <String>{...nativeAudit.signals};
    var isMock = nativeAudit.isMockLocation;
    String? blockReason;

    if (position.isMocked) {
      isMock = true;
      signals.add('IS_MOCKED_FLAG');
      blockReason ??=
          'Terdeteksi Lokasi Palsu (Fake GPS / Mock Location) aktif pada perangkat. Matikan aplikasi Fake GPS dan nonaktifkan Mock Location di Opsi Pengembang.';
    }

    if (nativeAudit.mockProviderDetected ||
        signals.contains('MOCK_PROVIDER') ||
        signals.contains('FAKE_GPS_MOCK_APP_SET') ||
        signals.contains('ALLOW_MOCK_LOCATION_ENABLED')) {
      isMock = true;
      blockReason ??=
          'Sistem mendeteksi provider lokasi palsu aktif. Nonaktifkan opsi Mock Location pada perangkat Anda untuk melanjutkan presensi.';
    }

    if (nativeAudit.detectedMockApps.isNotEmpty) {
      isMock = true;
      signals.add('FAKE_GPS_APP_INSTALLED');
      final appList = nativeAudit.detectedMockApps.take(3).join(', ');
      blockReason ??=
          'Aplikasi Fake GPS terdeteksi terpasang di perangkat ($appList). Hapus aplikasi pemalsu lokasi terlebih dahulu untuk dapat melakukan presensi.';
    }

    // Cek Null Island (0, 0)
    if (position.latitude.abs() < 0.0001 && position.longitude.abs() < 0.0001) {
      isMock = true;
      signals.add('INVALID_COORDINATES');
      blockReason ??=
          'Koordinat GPS tidak valid (0, 0). Pastikan perangkat menerima sinyal GPS asli di ruang terbuka.';
    }

    // Cek akurasi palsu (0m tepat sering dihasilkan oleh spoof provider) atau terlalu buruk
    if (enforceAntiFakeGps) {
      if (position.accuracy <= 0) {
        isMock = true;
        signals.add('IMPOSSIBLE_ACCURACY');
        blockReason ??=
            'Pembacaan akurasi GPS tidak wajar (0 m), terindikasi lokasi palsu. Gunakan sinyal GPS asli perangkat.';
      } else if (position.accuracy > maxAccuracyMeters) {
        signals.add('LOW_ACCURACY');
        blockReason ??=
            'Akurasi GPS terlalu rendah (${position.accuracy.toStringAsFixed(0)} m, batas maksimal $maxAccuracyMeters m). Pindah ke area terbuka lalu tekan Perbarui.';
      }

      // Cek kesegaran timestamp lokasi (anti lokasi basi/dibekukan)
      final age = currentTime.difference(position.timestamp).abs();
      if (age > maxLocationAge) {
        signals.add('STALE_LOCATION');
        blockReason ??=
            'Data koordinat GPS sudah terlalu lama (${age.inMinutes} menit). Tekan Perbarui untuk mengambil lokasi langsung saat ini.';
      }
    }

    if (!enforceAntiFakeGps) {
      return VerifiedLocationResult(
        position: position,
        isMockDetected: false,
        signals: signals.toList(),
        detectedMockApps: const [],
        blockReason: null,
      );
    }

    return VerifiedLocationResult(
      position: position,
      isMockDetected: isMock,
      signals: signals.toList(),
      detectedMockApps: nativeAudit.detectedMockApps,
      blockReason: blockReason,
    );
  }
}
