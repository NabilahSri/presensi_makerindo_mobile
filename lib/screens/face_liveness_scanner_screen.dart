import 'dart:async';
import 'dart:io';

import 'package:camera/camera.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_mlkit_face_detection/google_mlkit_face_detection.dart';

import '../models/models.dart';
import '../services/api_service.dart';
import '../services/auth_controller.dart';
import '../services/face_embedding_service.dart';
import '../services/liveness_detector.dart';
import '../theme/chrono_theme.dart';

class FaceCaptureResult {
  final List<double> embedding;
  final String challengeToken;
  final List<String> completedChallenges;
  final Map<String, dynamic> livenessMetadata;

  const FaceCaptureResult({
    required this.embedding,
    required this.challengeToken,
    required this.completedChallenges,
    required this.livenessMetadata,
  });
}

class FaceLivenessScannerScreen extends StatefulWidget {
  final AuthController auth;

  /// Nilai valid: 'ENROLL', 'CHECK_IN', atau 'CHECK_OUT'.
  final String purpose;

  const FaceLivenessScannerScreen({
    super.key,
    required this.auth,
    required this.purpose,
  });

  @override
  State<FaceLivenessScannerScreen> createState() =>
      _FaceLivenessScannerScreenState();
}

class _FaceLivenessScannerScreenState extends State<FaceLivenessScannerScreen>
    with WidgetsBindingObserver {
  CameraController? _cameraController;
  CameraDescription? _frontCamera;
  FaceDetector? _faceDetector;
  final FaceEmbeddingService _embeddingService = FaceEmbeddingService();

  FaceChallengeSession? _session;
  LivenessDetector? _livenessDetector;
  LivenessStepUpdate? _stepUpdate;

  bool _initializing = true;
  bool _processingFrame = false;
  bool _capturing = false;
  String? _processingLabel;
  String? _errorMessage;

  DateTime? _sessionStartedAt;
  DateTime? _lastFrameProcessedAt;
  Timer? _countdownTimer;
  int _remainingSeconds = 180;

  bool get _isEnrollment => widget.purpose.toUpperCase() == 'ENROLL';

  String get _screenTitle => switch (widget.purpose.toUpperCase()) {
    'ENROLL' => 'Pendaftaran Wajah',
    'CHECK_OUT' => 'Verifikasi Wajah Pulang',
    _ => 'Verifikasi Wajah Masuk',
  };

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _initializeSession();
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
    final controller = _cameraController;
    if (controller == null || !controller.value.isInitialized) return;
    if (state == AppLifecycleState.inactive) {
      _stopCameraResources();
    } else if (state == AppLifecycleState.resumed && !_capturing) {
      _initializeSession();
    }
  }

  Future<void> _stopCameraResources() async {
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

  Future<void> _initializeSession() async {
    _countdownTimer?.cancel();
    await _stopCameraResources();

    if (mounted) {
      setState(() {
        _initializing = true;
        _capturing = false;
        _processingLabel = null;
        _errorMessage = null;
        _stepUpdate = null;
      });
    }

    try {
      // 1. Minta challenge token liveness dari backend + muat model MobileFaceNet + cari kamera depan
      final challengeFuture = widget.auth.api.requestFaceChallenge(
        widget.purpose.toUpperCase(),
      );
      final camerasFuture = availableCameras();
      final modelFuture = _embeddingService.ensureLoaded();

      final session = await challengeFuture;
      final cameras = await camerasFuture;
      await modelFuture;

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
      _session = session;
      _livenessDetector = liveness;
      _sessionStartedAt = DateTime.now();
      _remainingSeconds = session.ttlSeconds;

      _startCountdownTimer();

      await controller.startImageStream(_onCameraImage);

      if (mounted) {
        setState(() {
          _initializing = false;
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
          _initializing = false;
          _errorMessage = e.message;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _initializing = false;
          _errorMessage =
              'Gagal menyiapkan kamera verifikasi wajah: $e. Pastikan izin kamera sudah diberikan.';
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
      if (_capturing) return;
      if (_remainingSeconds <= 1) {
        timer.cancel();
        _stopCameraResources();
        setState(() {
          _remainingSeconds = 0;
          _errorMessage =
              'Waktu sesi verifikasi wajah telah habis. Tekan Ulangi Sesi untuk memulai tantangan baru.';
        });
      } else {
        setState(() => _remainingSeconds--);
      }
    });
  }

  Future<void> _onCameraImage(CameraImage image) async {
    if (_processingFrame || _capturing || !mounted) return;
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
      if (inputImage == null) {
        _processingFrame = false;
        return;
      }

      final faces = await detector.processImage(inputImage);
      final metrics = _extractFrameMetrics(image, faces);
      final update = liveness.processFrame(metrics);

      if (mounted) {
        setState(() => _stepUpdate = update);
      }

      if (update.readyToCapture && !_capturing) {
        await _captureAndExtractBiometric();
      }
    } catch (_) {
      // Abaikan frame yang gagal diproses agar stream tetap mulus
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

  Future<void> _captureAndExtractBiometric() async {
    final controller = _cameraController;
    final session = _session;
    final liveness = _livenessDetector;
    if (controller == null || session == null || liveness == null) return;

    setState(() {
      _capturing = true;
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
        setState(() {
          _processingLabel = 'Membaca ciri biometrik wajah...';
        });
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

      if (_isEnrollment) {
        if (mounted) {
          setState(() {
            _processingLabel = 'Menyimpan biometrik ke akun Anda...';
          });
        }

        final res = await widget.auth.api.enrollFace(
          faceEmbedding: embedding,
          challengeToken: session.token,
          completedChallenges: completedCodes,
          livenessMetadata: metadata,
        );

        await widget.auth.updateUser(res.user);

        if (mounted) {
          ScaffoldMessenger.of(
            context,
          ).showSnackBar(SnackBar(content: Text(res.message)));
          Navigator.of(context).pop(true);
        }
        return;
      }

      if (mounted) {
        Navigator.of(context).pop(
          FaceCaptureResult(
            embedding: embedding,
            challengeToken: session.token,
            completedChallenges: completedCodes,
            livenessMetadata: metadata,
          ),
        );
      }
    } on FaceEmbeddingException catch (e) {
      if (mounted) {
        setState(() {
          _capturing = false;
          _processingLabel = null;
          _errorMessage = e.message;
        });
      }
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _capturing = false;
          _processingLabel = null;
          _errorMessage = e.message;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _capturing = false;
          _processingLabel = null;
          _errorMessage = 'Gagal memproses biometrik wajah: $e';
        });
      }
    } finally {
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

    final orientations = <DeviceOrientation, int>{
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

    if (Platform.isAndroid && format == InputImageFormat.nv21) {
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

    if (Platform.isIOS && format == InputImageFormat.bgra8888) {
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

    // Fallback gabungan bytes jika perangkat mengembalikan multi-plane YUV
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

  Color _ringColor() {
    if (_capturing) return ChronoColors.success;
    final state = _stepUpdate?.state;
    return switch (state) {
      LivenessFaceGuidanceState.completed => ChronoColors.success,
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
    final controller = _cameraController;
    final showCamera =
        !_initializing &&
        _errorMessage == null &&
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
          _screenTitle,
          style: const TextStyle(
            color: Colors.white,
            fontSize: 16.5,
            fontWeight: FontWeight.w700,
          ),
        ),
        actions: [
          if (!_initializing && _errorMessage == null)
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
        child: _initializing
            ? _buildLoadingView()
            : _errorMessage != null
            ? _buildErrorView(_errorMessage!)
            : showCamera
            ? _buildLiveScannerView(controller)
            : _buildLoadingView(),
      ),
    );
  }

  Widget _buildLoadingView() {
    return const Center(
      child: Padding(
        padding: EdgeInsets.all(28),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            CircularProgressIndicator(color: ChronoColors.skyLight),
            SizedBox(height: 18),
            Text(
              'Menyiapkan kamera dan model biometrik wajah...',
              textAlign: TextAlign.center,
              style: TextStyle(
                color: Colors.white,
                fontSize: 14,
                fontWeight: FontWeight.w600,
              ),
            ),
            SizedBox(height: 6),
            Text(
              'Pastikan Anda berada di tempat dengan pencahayaan cukup.',
              textAlign: TextAlign.center,
              style: TextStyle(color: Color(0xFF94A3B8), fontSize: 12.5),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildErrorView(String message) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Container(
          padding: const EdgeInsets.all(22),
          decoration: BoxDecoration(
            color: ChronoColors.navy,
            borderRadius: BorderRadius.circular(20),
            border: Border.all(
              color: ChronoColors.danger.withValues(alpha: 0.5),
            ),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 52,
                height: 52,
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
                'Verifikasi Wajah Tidak Dapat Dilanjutkan',
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 15.5,
                  fontWeight: FontWeight.w700,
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
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: () => Navigator.of(context).pop(null),
                      style: OutlinedButton.styleFrom(
                        foregroundColor: Colors.white,
                        side: BorderSide(
                          color: Colors.white.withValues(alpha: 0.25),
                        ),
                      ),
                      child: const Text('Kembali'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: ElevatedButton.icon(
                      onPressed: _initializeSession,
                      style: ElevatedButton.styleFrom(
                        backgroundColor: ChronoColors.sky,
                        foregroundColor: Colors.white,
                      ),
                      icon: const Icon(Icons.refresh_rounded, size: 18),
                      label: const Text('Ulangi Sesi'),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildLiveScannerView(CameraController controller) {
    final update = _stepUpdate;
    final challenges = _livenessDetector?.challenges ?? const [];
    final completedSet = (update?.completedChallenges ?? const []).toSet();
    final activeChallenge = update?.currentChallenge;
    final ringColor = _ringColor();

    return Column(
      children: [
        // Live Camera + Face Oval Frame
        Expanded(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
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
                    painter: _FaceOvalOverlayPainter(
                      ringColor: ringColor,
                      progress: update?.progress ?? 0.0,
                    ),
                  ),
                  Positioned(
                    top: 14,
                    left: 14,
                    right: 14,
                    child: Center(
                      child: Container(
                        padding: const EdgeInsets.symmetric(
                          horizontal: 12,
                          vertical: 7,
                        ),
                        decoration: BoxDecoration(
                          color: ChronoColors.dark.withValues(alpha: 0.82),
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(
                            color: ringColor.withValues(alpha: 0.65),
                          ),
                        ),
                        child: Text(
                          _isEnrollment
                              ? 'Pendaftaran Wajah (1 Akun = 1 Wajah)'
                              : 'Deteksi Wajah Asli & Liveness Aktif',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 11.5,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                    ),
                  ),
                  if (_capturing && _processingLabel != null)
                    Container(
                      color: ChronoColors.dark.withValues(alpha: 0.78),
                      child: Center(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const CircularProgressIndicator(
                              color: ChronoColors.skyLight,
                            ),
                            const SizedBox(height: 14),
                            Text(
                              _processingLabel!,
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
                ],
              ),
            ),
          ),
        ),

        // Instruction & Progress Panel
        Container(
          width: double.infinity,
          margin: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          padding: const EdgeInsets.all(16),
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
                              'Arahkan wajah Anda ke dalam bingkai oval.',
                          style: const TextStyle(
                            fontSize: 12.5,
                            color: ChronoColors.textSecondary,
                            height: 1.35,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),

              // Daftar tantangan liveness
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: challenges.map((item) {
                  final isDone = completedSet.contains(item);
                  final isCurrent = activeChallenge == item;
                  return Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 6,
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
              const SizedBox(height: 12),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    'Selesai ${completedSet.length} dari ${challenges.length} tantangan gerak',
                    style: const TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w600,
                      color: ChronoColors.textMuted,
                    ),
                  ),
                  TextButton.icon(
                    onPressed: _capturing ? null : _initializeSession,
                    icon: const Icon(Icons.refresh_rounded, size: 15),
                    label: const Text('Ulangi'),
                    style: TextButton.styleFrom(
                      foregroundColor: ChronoColors.sky,
                      minimumSize: const Size(44, 36),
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

class _FaceOvalOverlayPainter extends CustomPainter {
  final Color ringColor;
  final double progress;

  _FaceOvalOverlayPainter({required this.ringColor, required this.progress});

  @override
  void paint(Canvas canvas, Size size) {
    final ovalWidth = size.width * 0.68;
    final ovalHeight = ovalWidth * 1.28;
    final ovalRect = Rect.fromCenter(
      center: Offset(size.width / 2, size.height * 0.48),
      width: ovalWidth,
      height: ovalHeight.clamp(160.0, size.height * 0.72),
    );

    // Mask gelap semi-transparan di luar oval
    final overlayPath = Path()
      ..addRect(Rect.fromLTWH(0, 0, size.width, size.height))
      ..addOval(ovalRect)
      ..fillType = PathFillType.evenOdd;

    canvas.drawPath(
      overlayPath,
      Paint()..color = const Color(0xFF0F172A).withValues(alpha: 0.62),
    );

    // Garis panduan oval
    canvas.drawOval(
      ovalRect,
      Paint()
        ..color = ringColor
        ..style = PaintingStyle.stroke
        ..strokeWidth = 3.5,
    );

    // Indikator progres lengkung di luar oval jika ada tantangan selesai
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
  bool shouldRepaint(covariant _FaceOvalOverlayPainter oldDelegate) {
    return oldDelegate.ringColor != ringColor ||
        oldDelegate.progress != progress;
  }
}
