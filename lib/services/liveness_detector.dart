enum LivenessChallengeType {
  blink,
  turnLeft,
  turnRight,
  smile;

  String get apiCode => switch (this) {
    LivenessChallengeType.blink => 'BLINK',
    LivenessChallengeType.turnLeft => 'TURN_LEFT',
    LivenessChallengeType.turnRight => 'TURN_RIGHT',
    LivenessChallengeType.smile => 'SMILE',
  };

  String get title => switch (this) {
    LivenessChallengeType.blink => 'Kedipkan Kedua Mata',
    LivenessChallengeType.turnLeft => 'Tengok ke Kiri',
    LivenessChallengeType.turnRight => 'Tengok ke Kanan',
    LivenessChallengeType.smile => 'Tersenyum Lebar',
  };

  String get instruction => switch (this) {
    LivenessChallengeType.blink =>
      'Tutup lalu buka kedua mata Anda secara alami.',
    LivenessChallengeType.turnLeft =>
      'Putar kepala perlahan ke kiri lalu kembali menghadap kamera.',
    LivenessChallengeType.turnRight =>
      'Putar kepala perlahan ke kanan lalu kembali menghadap kamera.',
    LivenessChallengeType.smile =>
      'Tampilkan senyum jelas ke arah kamera untuk verifikasi.',
  };

  static LivenessChallengeType? fromApiCode(String raw) {
    switch (raw.trim().toUpperCase()) {
      case 'BLINK':
        return LivenessChallengeType.blink;
      case 'TURN_LEFT':
        return LivenessChallengeType.turnLeft;
      case 'TURN_RIGHT':
        return LivenessChallengeType.turnRight;
      case 'SMILE':
        return LivenessChallengeType.smile;
      default:
        return null;
    }
  }
}

class FaceFrameMetrics {
  final int faceCount;
  final double? headEulerAngleY;
  final double? headEulerAngleZ;
  final double? leftEyeOpenProbability;
  final double? rightEyeOpenProbability;
  final double? smilingProbability;
  final double faceWidthRatio;
  final double faceCenterXRatio;
  final double faceCenterYRatio;

  const FaceFrameMetrics({
    required this.faceCount,
    this.headEulerAngleY,
    this.headEulerAngleZ,
    this.leftEyeOpenProbability,
    this.rightEyeOpenProbability,
    this.smilingProbability,
    this.faceWidthRatio = 0.45,
    this.faceCenterXRatio = 0.5,
    this.faceCenterYRatio = 0.5,
  });
}

enum LivenessFaceGuidanceState {
  noFace,
  multipleFaces,
  moveCloser,
  centerFace,
  inProgress,
  holdStillForCapture,
  completed,
}

class LivenessStepUpdate {
  final LivenessFaceGuidanceState state;
  final String message;
  final LivenessChallengeType? currentChallenge;
  final List<LivenessChallengeType> completedChallenges;
  final int totalChallenges;
  final bool readyToCapture;
  final int framesAnalyzed;

  const LivenessStepUpdate({
    required this.state,
    required this.message,
    required this.currentChallenge,
    required this.completedChallenges,
    required this.totalChallenges,
    required this.readyToCapture,
    required this.framesAnalyzed,
  });

  double get progress {
    if (totalChallenges <= 0) return 1.0;
    return (completedChallenges.length / totalChallenges).clamp(0.0, 1.0);
  }
}

/// State machine murni untuk Active Liveness Detection (anti foto / layar statis).
class LivenessDetector {
  final List<LivenessChallengeType> challenges;
  final bool mirrorHorizontal;

  int _currentIndex = 0;
  final List<LivenessChallengeType> _completed = [];
  int _framesAnalyzed = 0;
  int _stableFrontalFrames = 0;

  // Sub-state per tantangan agar wajib terjadi transisi gerak nyata (bukan foto diam)
  bool _blinkSawEyesOpen = false;
  bool _blinkSawEyesClosed = false;
  bool _turnReachedPeak = false;
  bool _smileSawNeutral = false;

  LivenessDetector({
    required List<LivenessChallengeType> challenges,
    this.mirrorHorizontal = true,
  }) : challenges = List.unmodifiable(
         challenges.isEmpty ? [LivenessChallengeType.blink] : challenges,
       );

  bool get isAllChallengesPassed => _currentIndex >= challenges.length;
  int get framesAnalyzed => _framesAnalyzed;
  List<LivenessChallengeType> get completedChallenges =>
      List.unmodifiable(_completed);

  void reset() {
    _currentIndex = 0;
    _completed.clear();
    _framesAnalyzed = 0;
    _stableFrontalFrames = 0;
    _resetStepFlags();
  }

  void _resetStepFlags() {
    _blinkSawEyesOpen = false;
    _blinkSawEyesClosed = false;
    _turnReachedPeak = false;
    _smileSawNeutral = false;
  }

  LivenessStepUpdate processFrame(FaceFrameMetrics frame) {
    if (frame.faceCount == 0) {
      _stableFrontalFrames = 0;
      return LivenessStepUpdate(
        state: LivenessFaceGuidanceState.noFace,
        message: 'Wajah tidak terdeteksi. Arahkan wajah Anda ke dalam bingkai.',
        currentChallenge: isAllChallengesPassed
            ? null
            : challenges[_currentIndex],
        completedChallenges: completedChallenges,
        totalChallenges: challenges.length,
        readyToCapture: false,
        framesAnalyzed: _framesAnalyzed,
      );
    }

    if (frame.faceCount > 1) {
      _stableFrontalFrames = 0;
      return LivenessStepUpdate(
        state: LivenessFaceGuidanceState.multipleFaces,
        message:
            'Terdeteksi lebih dari satu wajah. Pastikan hanya pemilik akun di depan kamera.',
        currentChallenge: isAllChallengesPassed
            ? null
            : challenges[_currentIndex],
        completedChallenges: completedChallenges,
        totalChallenges: challenges.length,
        readyToCapture: false,
        framesAnalyzed: _framesAnalyzed,
      );
    }

    if (frame.faceWidthRatio < 0.22) {
      _stableFrontalFrames = 0;
      return LivenessStepUpdate(
        state: LivenessFaceGuidanceState.moveCloser,
        message: 'Dekatkan wajah Anda ke kamera agar biometrik terbaca jelas.',
        currentChallenge: isAllChallengesPassed
            ? null
            : challenges[_currentIndex],
        completedChallenges: completedChallenges,
        totalChallenges: challenges.length,
        readyToCapture: false,
        framesAnalyzed: _framesAnalyzed,
      );
    }

    if (frame.faceCenterXRatio < 0.18 ||
        frame.faceCenterXRatio > 0.82 ||
        frame.faceCenterYRatio < 0.15 ||
        frame.faceCenterYRatio > 0.85) {
      _stableFrontalFrames = 0;
      return LivenessStepUpdate(
        state: LivenessFaceGuidanceState.centerFace,
        message: 'Posisikan wajah tepat di tengah bingkai panduan.',
        currentChallenge: isAllChallengesPassed
            ? null
            : challenges[_currentIndex],
        completedChallenges: completedChallenges,
        totalChallenges: challenges.length,
        readyToCapture: false,
        framesAnalyzed: _framesAnalyzed,
      );
    }

    _framesAnalyzed++;

    if (!isAllChallengesPassed) {
      final active = challenges[_currentIndex];
      final passed = _evaluateChallenge(active, frame);
      if (passed) {
        _completed.add(active);
        _currentIndex++;
        _resetStepFlags();
      }
    }

    if (!isAllChallengesPassed) {
      final active = challenges[_currentIndex];
      return LivenessStepUpdate(
        state: LivenessFaceGuidanceState.inProgress,
        message: active.instruction,
        currentChallenge: active,
        completedChallenges: completedChallenges,
        totalChallenges: challenges.length,
        readyToCapture: false,
        framesAnalyzed: _framesAnalyzed,
      );
    }

    // Semua tantangan liveness selesai -> tunggu wajah lurus & mata terbuka untuk kualitas embedding terbaik
    final yaw = (frame.headEulerAngleY ?? 0).abs();
    final roll = (frame.headEulerAngleZ ?? 0).abs();
    final leftEye = frame.leftEyeOpenProbability ?? 0.8;
    final rightEye = frame.rightEyeOpenProbability ?? 0.8;

    final isFrontal =
        yaw <= 12.0 && roll <= 12.0 && leftEye >= 0.45 && rightEye >= 0.45;
    if (isFrontal) {
      _stableFrontalFrames++;
    } else {
      _stableFrontalFrames = 0;
    }

    if (_stableFrontalFrames >= 2) {
      return LivenessStepUpdate(
        state: LivenessFaceGuidanceState.completed,
        message: 'Wajah asli terverifikasi. Mengambil gambar...',
        currentChallenge: null,
        completedChallenges: completedChallenges,
        totalChallenges: challenges.length,
        readyToCapture: true,
        framesAnalyzed: _framesAnalyzed,
      );
    }

    return LivenessStepUpdate(
      state: LivenessFaceGuidanceState.holdStillForCapture,
      message: 'Tantangan selesai! Hadap lurus ke depan dan tahan sejenak.',
      currentChallenge: null,
      completedChallenges: completedChallenges,
      totalChallenges: challenges.length,
      readyToCapture: false,
      framesAnalyzed: _framesAnalyzed,
    );
  }

  bool _evaluateChallenge(
    LivenessChallengeType challenge,
    FaceFrameMetrics frame,
  ) {
    switch (challenge) {
      case LivenessChallengeType.blink:
        final left = frame.leftEyeOpenProbability;
        final right = frame.rightEyeOpenProbability;
        if (left == null || right == null) return false;
        final avgOpen = (left + right) / 2.0;

        if (!_blinkSawEyesOpen) {
          if (avgOpen >= 0.60) {
            _blinkSawEyesOpen = true;
          }
          return false;
        }
        if (!_blinkSawEyesClosed) {
          if (left <= 0.28 && right <= 0.28) {
            _blinkSawEyesClosed = true;
          }
          return false;
        }
        return avgOpen >= 0.55;

      case LivenessChallengeType.turnLeft:
        final yaw = frame.headEulerAngleY;
        if (yaw == null) return false;
        // Kamera depan mirrored: menengok ke kiri pengguna biasanya menghasilkan yaw positif/negatif tergantung sensor.
        // Di ML Kit Android kamera depan: tengok kiri pengguna -> yaw >= +18 (jika mirrorHorizontal true), kanan -> <= -18.
        final directionalYaw = mirrorHorizontal ? yaw : -yaw;
        if (!_turnReachedPeak) {
          if (directionalYaw >= 18.0) {
            _turnReachedPeak = true;
          }
          return false;
        }
        return yaw.abs() <= 12.0;

      case LivenessChallengeType.turnRight:
        final yaw = frame.headEulerAngleY;
        if (yaw == null) return false;
        final directionalYaw = mirrorHorizontal ? yaw : -yaw;
        if (!_turnReachedPeak) {
          if (directionalYaw <= -18.0) {
            _turnReachedPeak = true;
          }
          return false;
        }
        return yaw.abs() <= 12.0;

      case LivenessChallengeType.smile:
        final smile = frame.smilingProbability;
        if (smile == null) return false;
        if (!_smileSawNeutral) {
          if (smile <= 0.45) {
            _smileSawNeutral = true;
          }
          return false;
        }
        return smile >= 0.72;
    }
  }

  Map<String, dynamic> buildMetadata({required int durationMs}) => {
    'frames_analyzed': _framesAnalyzed,
    'duration_ms': durationMs,
    'challenges_order': challenges.map((c) => c.apiCode).toList(),
    'completed_order': _completed.map((c) => c.apiCode).toList(),
  };
}
