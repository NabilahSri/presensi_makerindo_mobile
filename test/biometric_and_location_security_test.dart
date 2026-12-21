import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geolocator/geolocator.dart';
import 'package:presensi_makerindo/models/models.dart';
import 'package:presensi_makerindo/screens/mobile_checkin_screen.dart';
import 'package:presensi_makerindo/services/api_service.dart';
import 'package:presensi_makerindo/services/auth_controller.dart';
import 'package:presensi_makerindo/services/face_embedding_service.dart';
import 'package:presensi_makerindo/services/liveness_detector.dart';
import 'package:presensi_makerindo/services/location_security_service.dart';
import 'package:shared_preferences/shared_preferences.dart';

Position _buildPosition({
  double latitude = -6.9175,
  double longitude = 107.6191,
  double accuracy = 12.0,
  bool isMocked = false,
  DateTime? timestamp,
}) {
  return Position(
    latitude: latitude,
    longitude: longitude,
    timestamp: timestamp ?? DateTime.now(),
    accuracy: accuracy,
    altitude: 700.0,
    altitudeAccuracy: 5.0,
    heading: 0.0,
    headingAccuracy: 1.0,
    speed: 0.0,
    speedAccuracy: 1.0,
    isMocked: isMocked,
  );
}

void main() {
  group('LivenessDetector (Anti Foto Statis)', () {
    test('static photo frames never complete BLINK + TURN_LEFT challenges', () {
      final detector = LivenessDetector(
        challenges: const [
          LivenessChallengeType.blink,
          LivenessChallengeType.turnLeft,
        ],
      );

      // Kirim 20 frame foto diam (mata selalu terbuka, kepala tidak pernah menengok)
      LivenessStepUpdate? last;
      for (var i = 0; i < 20; i++) {
        last = detector.processFrame(
          const FaceFrameMetrics(
            faceCount: 1,
            headEulerAngleY: 1.5,
            headEulerAngleZ: 0.5,
            leftEyeOpenProbability: 0.92,
            rightEyeOpenProbability: 0.91,
            smilingProbability: 0.1,
          ),
        );
      }

      expect(last, isNotNull);
      expect(last!.readyToCapture, isFalse);
      expect(last.completedChallenges, isEmpty);
      expect(last.currentChallenge, LivenessChallengeType.blink);
    });

    test(
      'completes BLINK, TURN_LEFT, SMILE transitions and triggers auto-capture on frontal frames',
      () {
        final detector = LivenessDetector(
          challenges: const [
            LivenessChallengeType.blink,
            LivenessChallengeType.turnLeft,
            LivenessChallengeType.smile,
          ],
          mirrorHorizontal: true,
        );

        // 1. BLINK: buka -> tutup -> buka
        detector.processFrame(
          const FaceFrameMetrics(
            faceCount: 1,
            leftEyeOpenProbability: 0.85,
            rightEyeOpenProbability: 0.88,
          ),
        );
        detector.processFrame(
          const FaceFrameMetrics(
            faceCount: 1,
            leftEyeOpenProbability: 0.12,
            rightEyeOpenProbability: 0.15,
          ),
        );
        final afterBlink = detector.processFrame(
          const FaceFrameMetrics(
            faceCount: 1,
            leftEyeOpenProbability: 0.82,
            rightEyeOpenProbability: 0.80,
          ),
        );
        expect(afterBlink.completedChallenges, [LivenessChallengeType.blink]);
        expect(afterBlink.currentChallenge, LivenessChallengeType.turnLeft);

        // 2. TURN_LEFT: tengok kiri (yaw >= 18) lalu kembali lurus (|yaw| <= 12)
        detector.processFrame(
          const FaceFrameMetrics(faceCount: 1, headEulerAngleY: 24.0),
        );
        final afterTurn = detector.processFrame(
          const FaceFrameMetrics(faceCount: 1, headEulerAngleY: 3.0),
        );
        expect(afterTurn.completedChallenges, [
          LivenessChallengeType.blink,
          LivenessChallengeType.turnLeft,
        ]);
        expect(afterTurn.currentChallenge, LivenessChallengeType.smile);

        // 3. SMILE: netral lalu senyum lebar
        detector.processFrame(
          const FaceFrameMetrics(faceCount: 1, smilingProbability: 0.15),
        );
        final afterSmile = detector.processFrame(
          const FaceFrameMetrics(
            faceCount: 1,
            smilingProbability: 0.88,
            headEulerAngleY: 2.0,
            headEulerAngleZ: 1.0,
            leftEyeOpenProbability: 0.85,
            rightEyeOpenProbability: 0.85,
          ),
        );
        expect(afterSmile.completedChallenges.length, 3);
        expect(afterSmile.readyToCapture, isFalse);

        // 4. Frame lurus stabil kedua -> readyToCapture = true
        final ready = detector.processFrame(
          const FaceFrameMetrics(
            faceCount: 1,
            headEulerAngleY: 1.0,
            headEulerAngleZ: 0.5,
            leftEyeOpenProbability: 0.86,
            rightEyeOpenProbability: 0.84,
          ),
        );
        expect(ready.readyToCapture, isTrue);
        expect(ready.state, LivenessFaceGuidanceState.completed);
      },
    );

    test('warns when multiple faces appear in camera frame', () {
      final detector = LivenessDetector(
        challenges: const [LivenessChallengeType.blink],
      );
      final update = detector.processFrame(
        const FaceFrameMetrics(faceCount: 2),
      );
      expect(update.state, LivenessFaceGuidanceState.multipleFaces);
      expect(update.readyToCapture, isFalse);
    });
  });

  group('FaceEmbeddingService math helpers', () {
    test(
      'l2Normalize produces unit norm and cosineSimilarity distinguishes faces',
      () {
        final personA1 = FaceEmbeddingService.l2Normalize([3.0, 4.0, 0.0, 0.0]);
        final personA2 = FaceEmbeddingService.l2Normalize([
          3.1,
          3.9,
          0.05,
          0.0,
        ]);
        final personB = FaceEmbeddingService.l2Normalize([
          -4.0,
          3.0,
          1.0,
          -2.0,
        ]);

        final sameScore = FaceEmbeddingService.cosineSimilarity(
          personA1,
          personA2,
        );
        final diffScore = FaceEmbeddingService.cosineSimilarity(
          personA1,
          personB,
        );

        expect(sameScore, greaterThan(0.99));
        expect(diffScore, lessThan(0.3));
      },
    );

    test('l2Normalize throws on zero vector', () {
      expect(
        () => FaceEmbeddingService.l2Normalize([0.0, 0.0, 0.0]),
        throwsA(isA<FaceEmbeddingException>()),
      );
    });
  });

  group('LocationSecurityService (Anti Fake GPS)', () {
    test('blocks mocked GPS flag from OS', () {
      final result = LocationSecurityService.evaluatePosition(
        position: _buildPosition(isMocked: true),
        nativeAudit: const NativeLocationAudit(),
      );
      expect(result.isTrusted, isFalse);
      expect(result.isMockDetected, isTrue);
      expect(result.signals, contains('IS_MOCKED_FLAG'));
    });

    test(
      'blocks installed Fake GPS package reported by Android native audit',
      () {
        final result = LocationSecurityService.evaluatePosition(
          position: _buildPosition(isMocked: false),
          nativeAudit: const NativeLocationAudit(
            isMockLocation: true,
            detectedMockApps: ['com.lexa.fakegps'],
            signals: ['FAKE_GPS_APP_INSTALLED'],
          ),
        );
        expect(result.isTrusted, isFalse);
        expect(result.blockReason, contains('com.lexa.fakegps'));
      },
    );

    test('blocks Null Island (0, 0) and zero accuracy', () {
      final nullIsland = LocationSecurityService.evaluatePosition(
        position: _buildPosition(latitude: 0.0, longitude: 0.0),
        nativeAudit: const NativeLocationAudit(),
      );
      expect(nullIsland.isTrusted, isFalse);

      final zeroAccuracy = LocationSecurityService.evaluatePosition(
        position: _buildPosition(accuracy: 0.0),
        nativeAudit: const NativeLocationAudit(),
      );
      expect(zeroAccuracy.isTrusted, isFalse);
      expect(zeroAccuracy.signals, contains('IMPOSSIBLE_ACCURACY'));
    });

    test('blocks stale GPS timestamp', () {
      final staleTime = DateTime.now().subtract(const Duration(minutes: 5));
      final stale = LocationSecurityService.evaluatePosition(
        position: _buildPosition(timestamp: staleTime),
        nativeAudit: const NativeLocationAudit(),
      );
      expect(stale.isTrusted, isFalse);
      expect(stale.signals, contains('STALE_LOCATION'));
    });

    test('accepts authentic fresh GPS position within accuracy threshold', () {
      final valid = LocationSecurityService.evaluatePosition(
        position: _buildPosition(accuracy: 14.5),
        nativeAudit: const NativeLocationAudit(),
      );
      expect(valid.isTrusted, isTrue);
      expect(valid.isMockDetected, isFalse);
      expect(valid.blockReason, isNull);
    });
  });

  group('Biometric & Security Model Parsing', () {
    test(
      'UserProfile and AttendanceTodayData parse face registration and policy fields',
      () {
        final user = UserProfile.fromJson({
          'id': 'u-1',
          'name': 'Budi Santoso',
          'email': 'budi@makerindo.co.id',
          'employment_type': 'KARTAP',
          'has_registered_face': true,
          'face_registered_at': '2026-12-21T08:00:00+07:00',
          'face_model_version': 'mobilefacenet-v1',
          'roles': ['karyawan'],
        });
        expect(user.hasRegisteredFace, isTrue);
        expect(user.faceModelVersion, 'mobilefacenet-v1');

        final today = AttendanceTodayData.fromJson({
          'date': '2026-12-21',
          'has_checked_in': false,
          'has_checked_out': false,
          'can_checkout': false,
          'has_approved_wfa_today': false,
          'has_approved_tugas_luar_today': false,
          'is_on_leave_today': false,
          'can_mobile_checkin': false,
          'can_onsite_checkin': true,
          'face_verification': {
            'has_registered_face': true,
            'face_recognition_enabled': true,
            'face_liveness_required': true,
            'face_match_threshold': 0.78,
            'anti_fake_gps_enabled': true,
            'max_gps_accuracy_meters': 120,
          },
        });
        expect(today.hasRegisteredFace, isTrue);
        expect(today.faceRecognitionEnabled, isTrue);
        expect(today.faceMatchThreshold, 0.78);
        expect(today.antiFakeGpsEnabled, isTrue);
        expect(today.maxGpsAccuracyMeters, 120);

        final session = FaceChallengeSession.fromJson({
          'token': 'nonce-123',
          'purpose': 'CHECK_IN',
          'challenges': ['BLINK', 'SMILE'],
          'expires_at': '2026-12-21T08:03:00+07:00',
          'ttl_seconds': 180,
        });
        expect(session.token, 'nonce-123');
        expect(session.challenges, ['BLINK', 'SMILE']);
      },
    );
  });

  group('Mandatory Face Enrollment Gate UI', () {
    testWidgets(
      'MobileCheckInScreen blocks attendance flow when user has not registered face',
      (tester) async {
        SharedPreferences.setMockInitialValues({});
        final auth = AuthController(api: ApiService());
        await auth.updateUser(
          UserProfile.fromJson({
            'id': 'u-unregistered',
            'name': 'Rani Karyawan',
            'email': 'rani@makerindo.co.id',
            'employment_type': 'KARTAP',
            'has_registered_face': false,
            'roles': ['karyawan'],
          }),
        );

        await tester.pumpWidget(
          MaterialApp(
            home: MobileCheckInScreen(
              auth: auth,
              mode: CheckInMode.onsiteOffice,
              officeName: 'Kantor PT Makerindo',
              officeLatitude: -6.9175,
              officeLongitude: 107.6191,
              officeRadiusMeters: 100,
              faceRecognitionEnabled: true,
            ),
          ),
        );
        await tester.pumpAndSettle();

        expect(
          find.text('Pendaftaran Wajah Wajib Sebelum Presensi'),
          findsOneWidget,
        );
        expect(find.text('Daftarkan Wajah Sekarang'), findsOneWidget);
        expect(find.text('Kirim Presensi Masuk Kantor'), findsNothing);
      },
    );
  });
}
