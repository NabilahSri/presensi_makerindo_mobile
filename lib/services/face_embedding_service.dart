import 'dart:io';
import 'dart:math' as math;
import 'dart:typed_data';

import 'package:flutter_litert/flutter_litert.dart';
import 'package:google_mlkit_face_detection/google_mlkit_face_detection.dart';
import 'package:image/image.dart' as img;

class FaceEmbeddingException implements Exception {
  final String message;
  const FaceEmbeddingException(this.message);

  @override
  String toString() => message;
}

/// Ekstraktor vektor biometrik wajah 192-dimensi on-device menggunakan MobileFaceNet (LiteRT).
class FaceEmbeddingService {
  static const String modelAssetPath = 'assets/models/mobilefacenet.tflite';
  static const int inputSize = 112;
  static const int embeddingDimension = 192;

  Interpreter? _interpreter;

  bool get isLoaded => _interpreter != null;

  Future<void> ensureLoaded() async {
    if (_interpreter != null) return;
    final options = InterpreterOptions()..threads = 2;
    _interpreter = await Interpreter.fromAsset(
      modelAssetPath,
      options: options,
    );
  }

  void dispose() {
    _interpreter?.close();
    _interpreter = null;
  }

  /// Deteksi tepat 1 wajah pada foto hasil capture kamera live lalu ekstrak vektor embedding 192-dimensi.
  Future<List<double>> extractEmbeddingFromFile(File imageFile) async {
    await ensureLoaded();

    final detector = FaceDetector(
      options: FaceDetectorOptions(
        performanceMode: FaceDetectorMode.accurate,
        enableLandmarks: true,
        enableClassification: true,
        minFaceSize: 0.15,
      ),
    );

    try {
      final inputImage = InputImage.fromFilePath(imageFile.path);
      final faces = await detector.processImage(inputImage);

      if (faces.isEmpty) {
        throw const FaceEmbeddingException(
          'Wajah tidak ditemukan pada gambar yang diambil. Pastikan pencahayaan cukup lalu ulangi pemindaian.',
        );
      }
      if (faces.length > 1) {
        throw const FaceEmbeddingException(
          'Terdeteksi lebih dari satu wajah pada gambar. Pastikan hanya Anda yang berada di depan kamera.',
        );
      }

      final face = faces.first;
      final bytes = await imageFile.readAsBytes();
      final decoded = img.decodeImage(bytes);
      if (decoded == null) {
        throw const FaceEmbeddingException(
          'Gagal membaca berkas gambar wajah.',
        );
      }

      final oriented = img.bakeOrientation(decoded);
      final croppedFace = _cropAndResizeFace(oriented, face);
      final inputTensor = _imageToFloatInput(croppedFace);

      final outputShape = _interpreter!.getOutputTensor(0).shape;
      final outDim = outputShape.isNotEmpty
          ? outputShape.last
          : embeddingDimension;
      final outputBuffer = List<double>.filled(
        outDim,
        0.0,
      ).reshape([1, outDim]);

      _interpreter!.run(inputTensor, outputBuffer);

      final rawEmbedding = (outputBuffer[0] as List)
          .map((e) => (e as num).toDouble())
          .toList(growable: false);

      return l2Normalize(rawEmbedding);
    } finally {
      await detector.close();
    }
  }

  img.Image _cropAndResizeFace(img.Image source, Face face) {
    final box = face.boundingBox;
    // Tambah margin 12% agar konteks rahang & dahi tetap konsisten
    final padX = box.width * 0.12;
    final padY = box.height * 0.12;

    final left = (box.left - padX).round().clamp(0, source.width - 1);
    final top = (box.top - padY).round().clamp(0, source.height - 1);
    final right = (box.right + padX).round().clamp(left + 1, source.width);
    final bottom = (box.bottom + padY).round().clamp(top + 1, source.height);

    final cropWidth = math.max(1, right - left);
    final cropHeight = math.max(1, bottom - top);

    final cropped = img.copyCrop(
      source,
      x: left,
      y: top,
      width: cropWidth,
      height: cropHeight,
    );

    return img.copyResize(
      cropped,
      width: inputSize,
      height: inputSize,
      interpolation: img.Interpolation.linear,
    );
  }

  /// Konversi citra 112x112 RGB menjadi tensor Float32 [1, 112, 112, 3] ternormalisasi [-1, 1].
  Object _imageToFloatInput(img.Image resized) {
    final buffer = Float32List(1 * inputSize * inputSize * 3);
    var idx = 0;

    for (var y = 0; y < inputSize; y++) {
      for (var x = 0; x < inputSize; x++) {
        final pixel = resized.getPixel(x, y);
        buffer[idx++] = (pixel.r - 127.5) / 128.0;
        buffer[idx++] = (pixel.g - 127.5) / 128.0;
        buffer[idx++] = (pixel.b - 127.5) / 128.0;
      }
    }

    return buffer.reshape([1, inputSize, inputSize, 3]);
  }

  /// Normalisasi vektor L2 agar jarak cosine similarity konsisten.
  static List<double> l2Normalize(List<double> vector) {
    var sumSq = 0.0;
    for (final v in vector) {
      sumSq += v * v;
    }
    final norm = math.sqrt(sumSq);
    if (norm < 1e-8) {
      throw const FaceEmbeddingException(
        'Vektor biometrik wajah tidak valid. Ulangi pemindaian pada tempat yang terang.',
      );
    }

    return vector
        .map((v) => double.parse((v / norm).toStringAsFixed(6)))
        .toList(growable: false);
  }

  /// Hitung Cosine Similarity antara dua vektor wajah (-1.0 s/d 1.0).
  static double cosineSimilarity(List<double> a, List<double> b) {
    final len = math.min(a.length, b.length);
    if (len == 0) return 0.0;

    var dot = 0.0;
    var normA = 0.0;
    var normB = 0.0;
    for (var i = 0; i < len; i++) {
      dot += a[i] * b[i];
      normA += a[i] * a[i];
      normB += b[i] * b[i];
    }
    if (normA <= 0 || normB <= 0) return 0.0;
    return (dot / (math.sqrt(normA) * math.sqrt(normB))).clamp(-1.0, 1.0);
  }
}
