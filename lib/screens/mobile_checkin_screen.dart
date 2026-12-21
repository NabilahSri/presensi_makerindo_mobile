import 'dart:async';
import 'dart:io';

import 'package:camera/camera.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:geolocator/geolocator.dart';
import 'package:google_mlkit_face_detection/google_mlkit_face_detection.dart';

import '../models/models.dart';
import '../services/api_service.dart';
import '../services/auth_controller.dart';
import '../services/face_embedding_service.dart';
import '../services/liveness_detector.dart';
import '../services/location_security_service.dart';
import '../theme/chrono_theme.dart';
import '../widgets/chrono_widgets.dart';
import 'face_liveness_scanner_screen.dart';

enum CheckInMode {
  approvedWfa,
  approvedTugasLuar,
  internDaily,
  onsiteOffice,
  checkoutWfa,
  checkoutTugasLuar,
  checkoutIntern,
  checkoutOnsiteOffice,
}

class MobileCheckInScreen extends StatefulWidget {
  final AuthController auth;
  final CheckInMode mode;
  final String officeName;
  final double officeLatitude;
  final double officeLongitude;
  final int officeRadiusMeters;
  final bool faceRecognitionEnabled;
  final bool faceLivenessRequired;
  final bool antiFakeGpsEnabled;
  final int maxGpsAccuracyMeters;

  const MobileCheckInScreen({
    super.key,
    required this.auth,
    required this.mode,
    required this.officeName,
    required this.officeLatitude,
    required this.officeLongitude,
    required this.officeRadiusMeters,
    this.faceRecognitionEnabled = true,
    this.faceLivenessRequired = true,
    this.antiFakeGpsEnabled = true,
    this.maxGpsAccuracyMeters = 150,
  });

  @override
  State<MobileCheckInScreen> createState() => _MobileCheckInScreenState();
}

class _MobileCheckInScreenState extends State<MobileCheckInScreen>
    with WidgetsBindingObserver {
  final _locationSecurity = LocationSecurityService();
  final _embeddingService = FaceEmbeddingService();

  // State lokasi GPS
  VerifiedLocationResult? _locationResult;
  double? _distanceMeters;
  bool _loadingLocation = true;
  bool _locationServiceDisabled = false;
  bool _locationPermissionDenied = false;
  String? _locationError;

  // State kamera & liveness verifikasi wajah live
  CameraController? _cameraController;
  CameraDescription? _frontCamera;
  FaceDetector? _faceDetector;
  FaceChallengeSession? _challengeSession;
  LivenessDetector? _livenessDetector;
  LivenessStepUpdate? _stepUpdate;

  bool _initializingScanner = false;
  bool _processingFrame = false;
  bool _submitting = false;
  String? _processingLabel;
  String? _scannerError;

  DateTime? _sessionStartedAt;
  DateTime? _lastFrameProcessedAt;
  Timer? _countdownTimer;
  int _remainingSeconds = 180;

  Position? get _position => _locationResult?.position;

  bool get _isCheckout =>
      widget.mode == CheckInMode.checkoutWfa ||
      widget.mode == CheckInMode.checkoutTugasLuar ||
      widget.mode == CheckInMode.checkoutIntern ||
      widget.mode == CheckInMode.checkoutOnsiteOffice;

  bool get _isStrictGeofence =>
      widget.mode == CheckInMode.onsiteOffice ||
      widget.mode == CheckInMode.checkoutOnsiteOffice;

  bool get _isWithinOfficeRadius {
    if (!_isStrictGeofence) return true;
    if (_distanceMeters == null) return false;
    return _distanceMeters! <= widget.officeRadiusMeters;
  }

  bool get _isLocationTrusted => _locationResult?.isTrusted ?? false;

  bool get _hasRegisteredFace => widget.auth.user?.hasRegisteredFace ?? false;

  /// Verifikasi wajah hanya diizinkan jika GPS aktif, aman dari Fake GPS, dan (untuk WFO) di dalam radius kantor.
  bool get _isLocationEligible {
    if (_loadingLocation || _locationError != null || _locationResult == null) {
      return false;
    }
    if (widget.antiFakeGpsEnabled && !_isLocationTrusted) {
      return false;
    }
    if (_isStrictGeofence && !_isWithinOfficeRadius) {
      return false;
    }
    return true;
  }

  String get _locationBlockReason {
    if (_loadingLocation) {
      return 'Sedang memeriksa koordinat GPS asli perangkat Anda...';
    }
    if (_locationError != null) {
      return _locationError!;
    }
    if (_locationResult == null) {
      return 'Koordinat GPS belum tersedia. Tekan Perbarui untuk mengambil lokasi Anda.';
    }
    if (widget.antiFakeGpsEnabled && !_isLocationTrusted) {
      return _locationResult!.blockReason ??
          'Lokasi palsu (Fake GPS / Mock Location) terdeteksi. Matikan aplikasi pemalsu lokasi untuk melanjutkan.';
    }
    if (_isStrictGeofence && !_isWithinOfficeRadius) {
      final dist = _distanceMeters?.toStringAsFixed(0) ?? '-';
      return 'Posisi Anda di luar radius ${widget.officeName} ($dist m dari kantor, batas maksimal ${widget.officeRadiusMeters} m).';
    }
    return 'Titik lokasi tidak memenuhi syarat presensi.';
  }

  String get _appBarTitle => switch (widget.mode) {
    CheckInMode.approvedWfa => 'Presensi Masuk WFA',
    CheckInMode.approvedTugasLuar => 'Presensi Masuk Tugas Luar',
    CheckInMode.internDaily => 'Presensi Masuk Magang',
    CheckInMode.onsiteOffice => 'Presensi Masuk Kantor',
    CheckInMode.checkoutWfa => 'Presensi Pulang WFA',
    CheckInMode.checkoutTugasLuar => 'Presensi Pulang Tugas Luar',
    CheckInMode.checkoutIntern => 'Presensi Pulang Magang',
    CheckInMode.checkoutOnsiteOffice => 'Presensi Pulang Kantor',
  };

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    if (!widget.faceRecognitionEnabled || _hasRegisteredFace) {
      _refreshLocationAndScanner(showPopupOnError: true);
    } else {
      _loadingLocation = false;
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _countdownTimer?.cancel();
    _stopCameraResources();
    _embeddingService.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (widget.faceRecognitionEnabled && !_hasRegisteredFace) return;
    if (state == AppLifecycleState.inactive) {
      _stopCameraResources();
    } else if (state == AppLifecycleState.resumed &&
        !_loadingLocation &&
        !_submitting) {
      _refreshLocationAndScanner(showPopupOnError: false);
    }
  }

  Future<void> _stopCameraResources() async {
    _countdownTimer?.cancel();
    try {
      if (_cameraController != null &&
          _cameraController!.value.isStreamingImages) {
        await _cameraController!.stopImageStream();
      }
    } catch (_) {}

    try {
      await _cameraController?.dispose();
    } catch (_) {}
    _cameraController = null;

    try {
      await _faceDetector?.close();
    } catch (_) {}
    _faceDetector = null;
  }

  Future<void> _refreshLocationAndScanner({
    bool showPopupOnError = false,
  }) async {
    await _stopCameraResources();

    if (mounted) {
      setState(() {
        _loadingLocation = true;
        _locationError = null;
        _locationServiceDisabled = false;
        _locationPermissionDenied = false;
        _scannerError = null;
        _stepUpdate = null;
      });
    }

    try {
      final serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (!serviceEnabled) {
        if (mounted) {
          setState(() {
            _locationServiceDisabled = true;
            _locationError =
                'GPS perangkat tidak aktif. Aktifkan lokasi terlebih dahulu.';
            _locationResult = null;
            _loadingLocation = false;
          });
          if (showPopupOnError) {
            await showLocationRequiredDialog(
              context,
              isPermissionDenied: false,
            );
          }
        }
        return;
      }

      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (permission == LocationPermission.denied ||
          permission == LocationPermission.deniedForever) {
        if (mounted) {
          setState(() {
            _locationPermissionDenied = true;
            _locationError =
                'Izin lokasi ditolak. Berikan izin akses GPS di pengaturan aplikasi.';
            _locationResult = null;
            _loadingLocation = false;
          });
          if (showPopupOnError) {
            await showLocationRequiredDialog(context, isPermissionDenied: true);
          }
        }
        return;
      }

      final verified = await _locationSecurity.fetchVerifiedLocation(
        enforceAntiFakeGps: widget.antiFakeGpsEnabled,
        maxAccuracyMeters: widget.maxGpsAccuracyMeters,
      );

      final dist = Geolocator.distanceBetween(
        verified.position.latitude,
        verified.position.longitude,
        widget.officeLatitude,
        widget.officeLongitude,
      );

      if (!mounted) return;
      setState(() {
        _locationResult = verified;
        _distanceMeters = dist;
        _loadingLocation = false;
      });

      // Jika titik lokasi memenuhi syarat -> langsung buka kamera verifikasi wajah live
      if (_isLocationEligible) {
        await _initializeFaceScanner();
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _locationError = 'Gagal mengambil koordinat GPS: $e';
          _locationResult = null;
          _loadingLocation = false;
        });
      }
    }
  }

  Future<void> _initializeFaceScanner() async {
    if (!_isLocationEligible || _submitting) return;
    await _stopCameraResources();

    if (mounted) {
      setState(() {
        _initializingScanner = true;
        _scannerError = null;
        _stepUpdate = null;
        _processingLabel = null;
      });
    }

    try {
      final purpose = _isCheckout ? 'CHECK_OUT' : 'CHECK_IN';
      final challengeFuture = widget.auth.api.requestFaceChallenge(purpose);
      final camerasFuture = availableCameras();
      final modelFuture = _embeddingService.ensureLoaded();

      final session = await challengeFuture;
      final cameras = await camerasFuture;
      await modelFuture;

      if (!mounted || !_isLocationEligible) return;

      if (cameras.isEmpty) {
        throw Exception('Kamera tidak ditemukan pada perangkat ini.');
      }

      final front = cameras.firstWhere(
        (c) => c.lensDirection == CameraLensDirection.front,
        orElse: () => cameras.first,
      );

      final controller = CameraController(
        front,
        ResolutionPreset.medium,
        enableAudio: false,
        imageFormatGroup: Platform.isAndroid
            ? ImageFormatGroup.nv21
            : ImageFormatGroup.bgra8888,
      );

      await controller.initialize();
      if (!mounted || !_isLocationEligible) {
        await controller.dispose();
        return;
      }

      final detector = FaceDetector(
        options: FaceDetectorOptions(
          performanceMode: FaceDetectorMode.fast,
          enableClassification: true,
          enableTracking: true,
          minFaceSize: 0.18,
        ),
      );

      final parsedChallenges = session.challenges
          .map(LivenessChallengeType.fromApiCode)
          .whereType<LivenessChallengeType>()
          .toList();

      final liveness = LivenessDetector(
        challenges: parsedChallenges.isNotEmpty
            ? parsedChallenges
            : [LivenessChallengeType.blink],
        mirrorHorizontal: front.lensDirection == CameraLensDirection.front,
      );

      _frontCamera = front;
      _cameraController = controller;
      _faceDetector = detector;
      _challengeSession = session;
      _livenessDetector = liveness;
      _sessionStartedAt = DateTime.now();
      _remainingSeconds = session.ttlSeconds;

      _startCountdownTimer();
      await controller.startImageStream(_onCameraImage);

      if (mounted) {
        setState(() {
          _initializingScanner = false;
          _stepUpdate = LivenessStepUpdate(
            state: LivenessFaceGuidanceState.inProgress,
            message: liveness.challenges.first.instruction,
            currentChallenge: liveness.challenges.first,
            completedChallenges: const [],
            totalChallenges: liveness.challenges.length,
            readyToCapture: false,
            framesAnalyzed: 0,
          );
        });
      }
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _initializingScanner = false;
          _scannerError = e.message;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _initializingScanner = false;
          _scannerError =
              'Kamera verifikasi wajah gagal dibuka: $e. Pastikan izin kamera telah diberikan.';
        });
      }
    }
  }

  void _startCountdownTimer() {
    _countdownTimer?.cancel();
    _countdownTimer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (!mounted) {
        timer.cancel();
        return;
      }
      if (_submitting) return;
      if (_remainingSeconds <= 1) {
        timer.cancel();
        _stopCameraResources();
        setState(() {
          _remainingSeconds = 0;
          _scannerError =
              'Waktu sesi verifikasi wajah habis. Tekan Ulangi Pemindaian untuk memulai lagi.';
        });
      } else {
        setState(() => _remainingSeconds--);
      }
    });
  }

  Future<void> _onCameraImage(CameraImage image) async {
    if (_processingFrame || _submitting || !mounted || !_isLocationEligible) {
      return;
    }

    final now = DateTime.now();
    if (_lastFrameProcessedAt != null &&
        now.difference(_lastFrameProcessedAt!).inMilliseconds < 120) {
      return;
    }

    final detector = _faceDetector;
    final liveness = _livenessDetector;
    if (detector == null || liveness == null) return;

    _processingFrame = true;
    _lastFrameProcessedAt = now;

    try {
      final inputImage = _buildInputImage(image);
      if (inputImage == null) return;

      final faces = await detector.processImage(inputImage);
      final metrics = _extractFrameMetrics(image, faces);
      final update = liveness.processFrame(metrics);

      if (mounted) {
        setState(() => _stepUpdate = update);
      }

      if (update.readyToCapture && !_submitting) {
        await _captureVerifyAndSubmit();
      }
    } catch (_) {
      // Abaikan frame gagal agar kamera tetap mulus
    } finally {
      _processingFrame = false;
    }
  }

  FaceFrameMetrics _extractFrameMetrics(CameraImage image, List<Face> faces) {
    if (faces.isEmpty) {
      return const FaceFrameMetrics(faceCount: 0);
    }

    final face = faces.first;
    final rotation = _resolveImageRotation();
    final isRotated =
        rotation == InputImageRotation.rotation90deg ||
        rotation == InputImageRotation.rotation270deg;
    final imgWidth = (isRotated ? image.height : image.width).toDouble();
    final imgHeight = (isRotated ? image.width : image.height).toDouble();

    final box = face.boundingBox;
    final widthRatio = imgWidth > 0
        ? (box.width / imgWidth).clamp(0.0, 1.0)
        : 0.4;
    final centerX = imgWidth > 0
        ? (box.center.dx / imgWidth).clamp(0.0, 1.0)
        : 0.5;
    final centerY = imgHeight > 0
        ? (box.center.dy / imgHeight).clamp(0.0, 1.0)
        : 0.5;

    return FaceFrameMetrics(
      faceCount: faces.length,
      headEulerAngleY: face.headEulerAngleY,
      headEulerAngleZ: face.headEulerAngleZ,
      leftEyeOpenProbability: face.leftEyeOpenProbability,
      rightEyeOpenProbability: face.rightEyeOpenProbability,
      smilingProbability: face.smilingProbability,
      faceWidthRatio: widthRatio,
      faceCenterXRatio: centerX,
      faceCenterYRatio: centerY,
    );
  }

  Future<void> _captureVerifyAndSubmit() async {
    final controller = _cameraController;
    final session = _challengeSession;
    final liveness = _livenessDetector;
    final loc = _locationResult;

    if (controller == null ||
        session == null ||
        liveness == null ||
        loc == null ||
        !_isLocationEligible) {
      return;
    }

    setState(() {
      _submitting = true;
      _processingLabel = 'Mengambil gambar wajah...';
    });

    File? tempImageFile;
    try {
      if (controller.value.isStreamingImages) {
        await controller.stopImageStream();
      }

      final xFile = await controller.takePicture();
      tempImageFile = File(xFile.path);

      if (mounted) {
        setState(() => _processingLabel = 'Membaca biometrik wajah...');
      }

      final embedding = await _embeddingService.extractEmbeddingFromFile(
        tempImageFile,
      );

      final durationMs = _sessionStartedAt != null
          ? DateTime.now().difference(_sessionStartedAt!).inMilliseconds
          : 0;
      final completedCodes = liveness.completedChallenges
          .map((c) => c.apiCode)
          .toList();
      final metadata = liveness.buildMetadata(durationMs: durationMs);

      if (mounted) {
        setState(() {
          _processingLabel = _isCheckout
              ? 'Memverifikasi & mengirim presensi pulang...'
              : 'Memverifikasi & mengirim presensi masuk...';
        });
      }

      final String message;
      if (_isCheckout) {
        final result = await widget.auth.api.submitCheckout(
          latitude: loc.position.latitude,
          longitude: loc.position.longitude,
          faceEmbedding: embedding,
          livenessVerified: true,
          livenessChallengeToken: session.token,
          livenessCompletedChallenges: completedCodes,
          livenessMetadata: metadata,
          isMockLocation: loc.isMockDetected,
          gpsAccuracy: loc.position.accuracy,
          locationSecuritySignals: loc.signals,
        );
        message = result.message;
      } else {
        final presenceType = switch (widget.mode) {
          CheckInMode.onsiteOffice => 'ON_SITE',
          CheckInMode.approvedWfa => 'WFA',
          CheckInMode.approvedTugasLuar => 'TUGAS_LUAR',
          _ => null,
        };
        message = await widget.auth.api.submitMobileCheckIn(
          latitude: loc.position.latitude,
          longitude: loc.position.longitude,
          presenceType: presenceType,
          faceEmbedding: embedding,
          livenessVerified: true,
          livenessChallengeToken: session.token,
          livenessCompletedChallenges: completedCodes,
          livenessMetadata: metadata,
          isMockLocation: loc.isMockDetected,
          gpsAccuracy: loc.position.accuracy,
          locationSecuritySignals: loc.signals,
        );
      }

      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(message)));
        Navigator.of(context).pop(true);
      }
    } on FaceEmbeddingException catch (e) {
      await _stopCameraResources();
      if (mounted) {
        setState(() {
          _submitting = false;
          _processingLabel = null;
          _scannerError = e.message;
        });
      }
    } on ApiException catch (e) {
      await _stopCameraResources();
      if (mounted) {
        setState(() {
          _submitting = false;
          _processingLabel = null;
          _scannerError = e.message;
        });
      }
    } catch (e) {
      await _stopCameraResources();
      if (mounted) {
        setState(() {
          _submitting = false;
          _processingLabel = null;
          _scannerError = 'Gagal mengirim presensi: $e';
        });
      }
    } finally {
      // Hapus file tangkapan sementara dari cache lokal HP agar tidak tersimpan di perangkat
      if (tempImageFile != null) {
        try {
          if (await tempImageFile.exists()) {
            await tempImageFile.delete();
          }
        } catch (_) {}
      }
    }
  }

  InputImageRotation? _resolveImageRotation() {
    final camera = _frontCamera;
    final controller = _cameraController;
    if (camera == null || controller == null) return null;

    final sensorOrientation = camera.sensorOrientation;
    if (Platform.isIOS) {
      return InputImageRotationValue.fromRawValue(sensorOrientation);
    }

    const orientations = <DeviceOrientation, int>{
      DeviceOrientation.portraitUp: 0,
      DeviceOrientation.landscapeLeft: 90,
      DeviceOrientation.portraitDown: 180,
      DeviceOrientation.landscapeRight: 270,
    };
    final deviceRotation =
        orientations[controller.value.deviceOrientation] ?? 0;

    final compensated = camera.lensDirection == CameraLensDirection.front
        ? (sensorOrientation + deviceRotation) % 360
        : (sensorOrientation - deviceRotation + 360) % 360;

    return InputImageRotationValue.fromRawValue(compensated);
  }

  InputImage? _buildInputImage(CameraImage image) {
    final rotation = _resolveImageRotation();
    if (rotation == null) return null;

    final format = InputImageFormatValue.fromRawValue(image.format.raw);
    if (format == null) return null;

    if ((Platform.isAndroid && format == InputImageFormat.nv21) ||
        (Platform.isIOS && format == InputImageFormat.bgra8888)) {
      if (image.planes.isEmpty) return null;
      return InputImage.fromBytes(
        bytes: image.planes.first.bytes,
        metadata: InputImageMetadata(
          size: Size(image.width.toDouble(), image.height.toDouble()),
          rotation: rotation,
          format: format,
          bytesPerRow: image.planes.first.bytesPerRow,
        ),
      );
    }

    final allBytes = WriteBuffer();
    for (final plane in image.planes) {
      allBytes.putUint8List(plane.bytes);
    }
    final bytes = allBytes.done().buffer.asUint8List();

    return InputImage.fromBytes(
      bytes: bytes,
      metadata: InputImageMetadata(
        size: Size(image.width.toDouble(), image.height.toDouble()),
        rotation: rotation,
        format: format,
        bytesPerRow: image.planes.first.bytesPerRow,
      ),
    );
  }

  Future<void> _openFaceEnrollment() async {
    final enrolled = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) =>
            FaceLivenessScannerScreen(auth: widget.auth, purpose: 'ENROLL'),
      ),
    );
    if (enrolled == true && mounted) {
      await widget.auth.refreshProfile().catchError((_) {});
      if (mounted) {
        setState(() {});
        await _refreshLocationAndScanner(showPopupOnError: false);
      }
    }
  }

  Color _ringColor() {
    if (_submitting) return ChronoColors.success;
    final state = _stepUpdate?.state;
    return switch (state) {
      LivenessFaceGuidanceState.completed ||
      LivenessFaceGuidanceState.holdStillForCapture => ChronoColors.success,
      LivenessFaceGuidanceState.inProgress => ChronoColors.skyLight,
      LivenessFaceGuidanceState.moveCloser ||
      LivenessFaceGuidanceState.centerFace => ChronoColors.warning,
      LivenessFaceGuidanceState.noFace ||
      LivenessFaceGuidanceState.multipleFaces => ChronoColors.danger,
      null => ChronoColors.skyLight,
    };
  }

  String _formatCountdown(int seconds) {
    final m = (seconds ~/ 60).toString().padLeft(2, '0');
    final s = (seconds % 60).toString().padLeft(2, '0');
    return '$m:$s';
  }

  @override
  Widget build(BuildContext context) {
    // Gate wajib daftar wajah sebelum presensi
    if (widget.faceRecognitionEnabled && !_hasRegisteredFace) {
      return Scaffold(
        backgroundColor: ChronoColors.background,
        appBar: AppBar(
          title: Text(_appBarTitle),
          actions: const [
            Padding(
              padding: EdgeInsets.only(right: 12),
              child: LiveClockBadge(),
            ),
          ],
        ),
        body: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(20),
            child: ChronoCard(
              padding: const EdgeInsets.all(22),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(
                    width: 60,
                    height: 60,
                    decoration: BoxDecoration(
                      color: ChronoColors.warningBg,
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: ChronoColors.warningBorder),
                    ),
                    child: const Icon(
                      Icons.lock_person_rounded,
                      color: ChronoColors.warningDark,
                      size: 30,
                    ),
                  ),
                  const SizedBox(height: 16),
                  const Text(
                    'Pendaftaran Wajah Wajib Sebelum Presensi',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w800,
                      color: ChronoColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 8),
                  const Text(
                    'Anda belum dapat melakukan presensi masuk atau pulang sebelum mendaftarkan biometrik wajah asli Anda. Satu akun hanya dapat terhubung dengan satu wajah.',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 13,
                      color: ChronoColors.textSecondary,
                      height: 1.45,
                    ),
                  ),
                  const SizedBox(height: 20),
                  SizedBox(
                    width: double.infinity,
                    height: 48,
                    child: ElevatedButton.icon(
                      onPressed: _openFaceEnrollment,
                      style: ElevatedButton.styleFrom(
                        backgroundColor: ChronoColors.sky,
                        foregroundColor: Colors.white,
                      ),
                      icon: const Icon(
                        Icons.face_retouching_natural_rounded,
                        size: 19,
                      ),
                      label: const Text('Daftarkan Wajah Sekarang'),
                    ),
                  ),
                  const SizedBox(height: 10),
                  SizedBox(
                    width: double.infinity,
                    height: 44,
                    child: OutlinedButton(
                      onPressed: () => Navigator.of(context).pop(false),
                      child: const Text('Kembali ke Beranda'),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      );
    }

    final controller = _cameraController;
    final showLiveCamera =
        _isLocationEligible &&
        !_initializingScanner &&
        _scannerError == null &&
        controller != null &&
        controller.value.isInitialized;

    return Scaffold(
      backgroundColor: ChronoColors.dark,
      appBar: AppBar(
        backgroundColor: ChronoColors.dark,
        foregroundColor: Colors.white,
        elevation: 0,
        shape: const Border(),
        title: Text(
          _appBarTitle,
          style: const TextStyle(
            color: Colors.white,
            fontSize: 16.5,
            fontWeight: FontWeight.w700,
          ),
        ),
        actions: [
          if (showLiveCamera)
            Padding(
              padding: const EdgeInsets.only(right: 14),
              child: Center(
                child: Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 10,
                    vertical: 5,
                  ),
                  decoration: BoxDecoration(
                    color: ChronoColors.navy,
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(
                      color: Colors.white.withValues(alpha: 0.14),
                    ),
                  ),
                  child: Text(
                    _formatCountdown(_remainingSeconds),
                    style: ChronoTheme.mono(
                      fontSize: 12,
                      color: _remainingSeconds <= 30
                          ? ChronoColors.warning
                          : Colors.white,
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
      body: SafeArea(
        child: Column(
          children: [
            // 1. TOP LOCATION STRIP (Selalu tampil di atas area verifikasi wajah)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 10),
              child: _buildTopLocationStrip(),
            ),

            // 2. LIVE FACE VERIFICATION AREA (Terkunci otomatis bila lokasi tidak sesuai)
            Expanded(
              child: !_isLocationEligible
                  ? _buildLocationBlockedView()
                  : _initializingScanner
                  ? _buildScannerLoadingView()
                  : _scannerError != null
                  ? _buildScannerErrorView(_scannerError!)
                  : showLiveCamera
                  ? _buildLiveCameraBody(controller)
                  : _buildScannerLoadingView(),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildTopLocationStrip() {
    final pos = _position;

    if (_loadingLocation) {
      return Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
        decoration: BoxDecoration(
          color: ChronoColors.navy,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: Colors.white.withValues(alpha: 0.12)),
        ),
        child: const Row(
          children: [
            SizedBox(
              width: 16,
              height: 16,
              child: CircularProgressIndicator(
                strokeWidth: 2,
                color: ChronoColors.skyLight,
              ),
            ),
            SizedBox(width: 10),
            Expanded(
              child: Text(
                'Memeriksa titik lokasi GPS asli...',
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 12.5,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          ],
        ),
      );
    }

    final isOk = _isLocationEligible;
    final bgColor = isOk
        ? ChronoColors.success.withValues(alpha: 0.16)
        : ChronoColors.danger.withValues(alpha: 0.18);
    final borderColor = isOk
        ? ChronoColors.success.withValues(alpha: 0.5)
        : ChronoColors.danger.withValues(alpha: 0.55);
    final accentColor = isOk
        ? const Color(0xFF6EE7B7)
        : const Color(0xFFFCA5A5);

    String headline;
    String subline;

    if (isOk && pos != null) {
      headline =
          '${pos.latitude.toStringAsFixed(6)}, ${pos.longitude.toStringAsFixed(6)}';
      if (_isStrictGeofence && _distanceMeters != null) {
        subline =
            'Lokasi sesuai · ${_distanceMeters!.toStringAsFixed(0)} m dari kantor (batas ${widget.officeRadiusMeters} m) · GPS ±${pos.accuracy.toStringAsFixed(0)} m';
      } else {
        subline =
            'GPS asli terverifikasi · Akurasi ±${pos.accuracy.toStringAsFixed(0)} m';
      }
    } else if (_locationResult != null &&
        widget.antiFakeGpsEnabled &&
        !_isLocationTrusted) {
      headline = 'Lokasi Diblokir (Indikasi Fake GPS)';
      subline = _locationBlockReason;
    } else if (_isStrictGeofence &&
        _distanceMeters != null &&
        !_isWithinOfficeRadius &&
        pos != null) {
      headline =
          '${pos.latitude.toStringAsFixed(6)}, ${pos.longitude.toStringAsFixed(6)}';
      subline =
          'Di luar radius kantor (${_distanceMeters!.toStringAsFixed(0)} m, batas ${widget.officeRadiusMeters} m)';
    } else {
      headline = 'Titik Lokasi Belum Sesuai';
      subline = _locationBlockReason;
    }

    return Container(
      padding: const EdgeInsets.fromLTRB(12, 10, 8, 10),
      decoration: BoxDecoration(
        color: bgColor,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: borderColor),
      ),
      child: Row(
        children: [
          Icon(
            isOk ? Icons.location_on_rounded : Icons.location_off_rounded,
            color: accentColor,
            size: 20,
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  headline,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: isOk
                      ? ChronoTheme.mono(
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                          color: Colors.white,
                        )
                      : const TextStyle(
                          fontSize: 12.5,
                          fontWeight: FontWeight.w800,
                          color: Colors.white,
                        ),
                ),
                const SizedBox(height: 2),
                Text(
                  subline,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 11.5,
                    color: accentColor,
                    height: 1.3,
                  ),
                ),
              ],
            ),
          ),
          IconButton(
            onPressed: _submitting
                ? null
                : () => _refreshLocationAndScanner(showPopupOnError: false),
            tooltip: 'Perbarui Lokasi',
            icon: const Icon(
              Icons.refresh_rounded,
              color: Colors.white,
              size: 20,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildLocationBlockedView() {
    if (_loadingLocation) {
      return const Center(
        child: Padding(
          padding: EdgeInsets.all(28),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              CircularProgressIndicator(color: ChronoColors.skyLight),
              SizedBox(height: 16),
              Text(
                'Memverifikasi titik lokasi sebelum membuka kamera...',
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 14,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ],
          ),
        ),
      );
    }

    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Container(
          padding: const EdgeInsets.all(22),
          decoration: BoxDecoration(
            color: ChronoColors.navy,
            borderRadius: BorderRadius.circular(22),
            border: Border.all(
              color: ChronoColors.danger.withValues(alpha: 0.5),
            ),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 58,
                height: 58,
                decoration: BoxDecoration(
                  color: ChronoColors.danger.withValues(alpha: 0.18),
                  borderRadius: BorderRadius.circular(16),
                ),
                child: const Icon(
                  Icons.wrong_location_rounded,
                  color: Color(0xFFFCA5A5),
                  size: 30,
                ),
              ),
              const SizedBox(height: 16),
              const Text(
                'Verifikasi Wajah Terkunci',
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 16.5,
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(height: 8),
              Text(
                _locationBlockReason,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  color: Color(0xFFCBD5E1),
                  fontSize: 13,
                  height: 1.45,
                ),
              ),
              const SizedBox(height: 10),
              const Text(
                'Kamera verifikasi wajah akan terbuka otomatis setelah titik lokasi sesuai.',
                textAlign: TextAlign.center,
                style: TextStyle(color: Color(0xFF94A3B8), fontSize: 12),
              ),
              const SizedBox(height: 20),
              if (_locationServiceDisabled || _locationPermissionDenied) ...[
                SizedBox(
                  width: double.infinity,
                  height: 46,
                  child: ElevatedButton.icon(
                    onPressed: () async {
                      if (_locationPermissionDenied) {
                        await Geolocator.openAppSettings();
                      } else {
                        await Geolocator.openLocationSettings();
                      }
                    },
                    style: ElevatedButton.styleFrom(
                      backgroundColor: ChronoColors.sky,
                      foregroundColor: Colors.white,
                    ),
                    icon: const Icon(Icons.settings_outlined, size: 18),
                    label: Text(
                      _locationPermissionDenied
                          ? 'Buka Pengaturan Izin'
                          : 'Aktifkan GPS Perangkat',
                    ),
                  ),
                ),
                const SizedBox(height: 10),
              ],
              SizedBox(
                width: double.infinity,
                height: 46,
                child: ElevatedButton.icon(
                  onPressed: () =>
                      _refreshLocationAndScanner(showPopupOnError: false),
                  style: ElevatedButton.styleFrom(
                    backgroundColor:
                        (_locationServiceDisabled || _locationPermissionDenied)
                        ? ChronoColors.slate
                        : ChronoColors.sky,
                    foregroundColor: Colors.white,
                  ),
                  icon: const Icon(Icons.my_location_rounded, size: 18),
                  label: const Text('Perbarui Titik Lokasi'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildScannerLoadingView() {
    return const Center(
      child: Padding(
        padding: EdgeInsets.all(28),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            CircularProgressIndicator(color: ChronoColors.skyLight),
            SizedBox(height: 16),
            Text(
              'Membuka kamera verifikasi wajah...',
              textAlign: TextAlign.center,
              style: TextStyle(
                color: Colors.white,
                fontSize: 14,
                fontWeight: FontWeight.w600,
              ),
            ),
            SizedBox(height: 6),
            Text(
              'Pastikan wajah berada di tempat yang cukup cahaya.',
              textAlign: TextAlign.center,
              style: TextStyle(color: Color(0xFF94A3B8), fontSize: 12.5),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildScannerErrorView(String message) {
    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Container(
          padding: const EdgeInsets.all(22),
          decoration: BoxDecoration(
            color: ChronoColors.navy,
            borderRadius: BorderRadius.circular(22),
            border: Border.all(
              color: ChronoColors.danger.withValues(alpha: 0.5),
            ),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 54,
                height: 54,
                decoration: BoxDecoration(
                  color: ChronoColors.danger.withValues(alpha: 0.18),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: const Icon(
                  Icons.face_retouching_off_rounded,
                  color: Color(0xFFFCA5A5),
                  size: 28,
                ),
              ),
              const SizedBox(height: 14),
              const Text(
                'Verifikasi Presensi Gagal',
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 15.5,
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(height: 8),
              Text(
                message,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  color: Color(0xFFCBD5E1),
                  fontSize: 13,
                  height: 1.45,
                ),
              ),
              const SizedBox(height: 20),
              SizedBox(
                width: double.infinity,
                height: 46,
                child: ElevatedButton.icon(
                  onPressed: _initializeFaceScanner,
                  style: ElevatedButton.styleFrom(
                    backgroundColor: ChronoColors.sky,
                    foregroundColor: Colors.white,
                  ),
                  icon: const Icon(Icons.refresh_rounded, size: 18),
                  label: const Text('Coba Pindai Wajah Lagi'),
                ),
              ),
              const SizedBox(height: 10),
              SizedBox(
                width: double.infinity,
                height: 44,
                child: OutlinedButton(
                  onPressed: () =>
                      _refreshLocationAndScanner(showPopupOnError: false),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Colors.white,
                    side: BorderSide(
                      color: Colors.white.withValues(alpha: 0.25),
                    ),
                  ),
                  child: const Text('Perbarui Lokasi & Ulangi'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildLiveCameraBody(CameraController controller) {
    final update = _stepUpdate;
    final challenges = _livenessDetector?.challenges ?? const [];
    final completedSet = (update?.completedChallenges ?? const []).toSet();
    final activeChallenge = update?.currentChallenge;
    final ringColor = _ringColor();

    return Column(
      children: [
        // Live camera preview + face oval overlay
        Expanded(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(24),
              child: Stack(
                fit: StackFit.expand,
                children: [
                  FittedBox(
                    fit: BoxFit.cover,
                    child: SizedBox(
                      width: controller.value.previewSize?.height ?? 720,
                      height: controller.value.previewSize?.width ?? 1280,
                      child: CameraPreview(controller),
                    ),
                  ),
                  CustomPaint(
                    painter: _CheckInFaceOvalPainter(
                      ringColor: ringColor,
                      progress: update?.progress ?? 0.0,
                    ),
                  ),
                  if (_submitting && _processingLabel != null)
                    Container(
                      color: ChronoColors.dark.withValues(alpha: 0.8),
                      child: Center(
                        child: Padding(
                          padding: const EdgeInsets.all(24),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              const CircularProgressIndicator(
                                color: ChronoColors.skyLight,
                              ),
                              const SizedBox(height: 14),
                              Text(
                                _processingLabel!,
                                textAlign: TextAlign.center,
                                style: const TextStyle(
                                  color: Colors.white,
                                  fontSize: 14,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ),

        // Bottom liveness guidance card
        Container(
          width: double.infinity,
          margin: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          padding: const EdgeInsets.all(15),
          decoration: BoxDecoration(
            color: ChronoColors.surface,
            borderRadius: BorderRadius.circular(20),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 38,
                    height: 38,
                    decoration: BoxDecoration(
                      color: ringColor.withValues(alpha: 0.14),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: Icon(
                      _iconForChallenge(activeChallenge, update?.state),
                      color: ringColor == ChronoColors.skyLight
                          ? ChronoColors.sky
                          : ringColor,
                      size: 21,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          activeChallenge != null
                              ? activeChallenge.title
                              : (update?.state ==
                                        LivenessFaceGuidanceState.completed
                                    ? 'Wajah Terverifikasi'
                                    : 'Hadap Lurus ke Kamera'),
                          style: const TextStyle(
                            fontSize: 15,
                            fontWeight: FontWeight.w800,
                            color: ChronoColors.textPrimary,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          update?.message ??
                              'Ikuti gerakan wajah untuk mengirim presensi otomatis.',
                          style: const TextStyle(
                            fontSize: 12,
                            color: ChronoColors.textSecondary,
                            height: 1.35,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: challenges.map((item) {
                  final isDone = completedSet.contains(item);
                  final isCurrent = activeChallenge == item;
                  return Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 5,
                    ),
                    decoration: BoxDecoration(
                      color: isDone
                          ? ChronoColors.successBg
                          : isCurrent
                          ? ChronoColors.skyTint
                          : ChronoColors.surfaceMuted,
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(
                        color: isDone
                            ? ChronoColors.successBorder
                            : isCurrent
                            ? ChronoColors.sky
                            : ChronoColors.border,
                      ),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(
                          isDone
                              ? Icons.check_circle_rounded
                              : isCurrent
                              ? Icons.radio_button_checked_rounded
                              : Icons.radio_button_unchecked_rounded,
                          size: 14,
                          color: isDone
                              ? ChronoColors.success
                              : isCurrent
                              ? ChronoColors.sky
                              : ChronoColors.textMuted,
                        ),
                        const SizedBox(width: 6),
                        Text(
                          item.title,
                          style: TextStyle(
                            fontSize: 11.5,
                            fontWeight: FontWeight.w700,
                            color: isDone
                                ? ChronoColors.successDark
                                : isCurrent
                                ? ChronoColors.skyDark
                                : ChronoColors.textSecondary,
                          ),
                        ),
                      ],
                    ),
                  );
                }).toList(),
              ),
              const SizedBox(height: 10),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    'Otomatis terkirim setelah ${challenges.length} gerakan selesai',
                    style: const TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w600,
                      color: ChronoColors.textMuted,
                    ),
                  ),
                  TextButton.icon(
                    onPressed: _submitting ? null : _initializeFaceScanner,
                    icon: const Icon(Icons.refresh_rounded, size: 15),
                    label: const Text('Ulangi'),
                    style: TextButton.styleFrom(
                      foregroundColor: ChronoColors.sky,
                      minimumSize: const Size(44, 34),
                      padding: const EdgeInsets.symmetric(horizontal: 8),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ],
    );
  }

  IconData _iconForChallenge(
    LivenessChallengeType? challenge,
    LivenessFaceGuidanceState? state,
  ) {
    if (state == LivenessFaceGuidanceState.noFace ||
        state == LivenessFaceGuidanceState.multipleFaces) {
      return Icons.warning_amber_rounded;
    }
    if (challenge == null) return Icons.verified_user_rounded;
    return switch (challenge) {
      LivenessChallengeType.blink => Icons.visibility_rounded,
      LivenessChallengeType.turnLeft => Icons.turn_left_rounded,
      LivenessChallengeType.turnRight => Icons.turn_right_rounded,
      LivenessChallengeType.smile => Icons.sentiment_satisfied_alt_rounded,
    };
  }
}

class _CheckInFaceOvalPainter extends CustomPainter {
  final Color ringColor;
  final double progress;

  _CheckInFaceOvalPainter({required this.ringColor, required this.progress});

  @override
  void paint(Canvas canvas, Size size) {
    final ovalWidth = size.width * 0.68;
    final ovalHeight = ovalWidth * 1.28;
    final ovalRect = Rect.fromCenter(
      center: Offset(size.width / 2, size.height * 0.48),
      width: ovalWidth,
      height: ovalHeight.clamp(160.0, size.height * 0.74),
    );

    final overlayPath = Path()
      ..addRect(Rect.fromLTWH(0, 0, size.width, size.height))
      ..addOval(ovalRect)
      ..fillType = PathFillType.evenOdd;

    canvas.drawPath(
      overlayPath,
      Paint()..color = const Color(0xFF0F172A).withValues(alpha: 0.62),
    );

    canvas.drawOval(
      ovalRect,
      Paint()
        ..color = ringColor
        ..style = PaintingStyle.stroke
        ..strokeWidth = 3.5,
    );

    if (progress > 0) {
      final outerRect = ovalRect.inflate(6);
      canvas.drawArc(
        outerRect,
        -1.5707963,
        6.2831853 * progress.clamp(0.0, 1.0),
        false,
        Paint()
          ..color = ChronoColors.success
          ..style = PaintingStyle.stroke
          ..strokeWidth = 4.0
          ..strokeCap = StrokeCap.round,
      );
    }
  }

  @override
  bool shouldRepaint(covariant _CheckInFaceOvalPainter oldDelegate) {
    return oldDelegate.ringColor != ringColor ||
        oldDelegate.progress != progress;
  }
}
