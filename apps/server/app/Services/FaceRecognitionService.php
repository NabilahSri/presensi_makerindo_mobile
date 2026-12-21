<?php

namespace App\Services;

use App\Models\FaceVerificationChallenge;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FaceRecognitionService
{
    public const EMBEDDING_DIMENSION = 192;

    public const MODEL_VERSION = 'mobilefacenet-v1';

    public const CHALLENGE_TTL_SECONDS = 180;

    public const REPLAY_EXACT_MATCH_EPSILON = 0.000001;

    public const VALID_CHALLENGES = ['BLINK', 'TURN_LEFT', 'TURN_RIGHT', 'SMILE'];

    public const VALID_PURPOSES = ['ENROLL', 'CHECK_IN', 'CHECK_OUT'];

    /**
     * Ambil ambang batas cosine similarity pengenalan wajah (0.50 - 0.95).
     */
    public function getMatchThreshold(): float
    {
        $raw = (float) Setting::getValue('face_match_threshold', '0.75');

        return max(0.50, min(0.95, $raw));
    }

    /**
     * Ambang batas anti-duplikasi 1 wajah = 1 akun lintas karyawan.
     */
    public function getDuplicateThreshold(): float
    {
        return max($this->getMatchThreshold(), 0.78);
    }

    /**
     * Terbitkan tantangan liveness acak & token nonce sekali pakai (berlaku 3 menit).
     */
    public function issueChallenge(User $user, string $purpose): FaceVerificationChallenge
    {
        $normalizedPurpose = strtoupper(trim($purpose));
        if (! in_array($normalizedPurpose, self::VALID_PURPOSES, true)) {
            throw ValidationException::withMessages([
                'purpose' => 'Tujuan verifikasi wajah tidak valid.',
            ]);
        }

        // Bersihkan challenge lama milik user yang sudah kedaluwarsa atau belum dipakai untuk tujuan yang sama
        FaceVerificationChallenge::where('user_id', $user->id)
            ->where(function ($query) use ($normalizedPurpose) {
                $query->where('expires_at', '<', now())
                    ->orWhere(function ($q) use ($normalizedPurpose) {
                        $q->where('purpose', $normalizedPurpose)
                            ->whereNull('used_at');
                    });
            })
            ->delete();

        $headTurn = random_int(0, 1) === 0 ? 'TURN_LEFT' : 'TURN_RIGHT';

        if ($normalizedPurpose === 'ENROLL') {
            $challenges = ['BLINK', $headTurn, 'SMILE'];
        } else {
            $secondaryPool = ['TURN_LEFT', 'TURN_RIGHT', 'SMILE'];
            $secondary = $secondaryPool[random_int(0, count($secondaryPool) - 1)];
            $challenges = ['BLINK', $secondary];
        }

        shuffle($challenges);

        return FaceVerificationChallenge::create([
            'user_id' => $user->id,
            'token' => Str::random(64),
            'purpose' => $normalizedPurpose,
            'challenges' => array_values($challenges),
            'expires_at' => now()->addSeconds(self::CHALLENGE_TTL_SECONDS),
        ]);
    }

    /**
     * Validasi dan konsumsikan challenge token liveness agar tidak dapat di-replay.
     *
     * @param  array<int, string>|string|null  $completedChallengesRaw
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateAndConsumeChallenge(
        User $user,
        ?string $challengeToken,
        array|string|null $completedChallengesRaw,
        bool $livenessVerified,
        string $expectedPurpose,
        array|string|null $livenessMetadataRaw = null
    ): array {
        if (! $livenessVerified) {
            throw ValidationException::withMessages([
                'liveness_verified' => 'Verifikasi wajah asli (liveness detection) gagal. Pastikan Anda mengikuti instruksi gerakan wajah secara langsung, bukan menggunakan foto atau layar.',
            ]);
        }

        if (empty($challengeToken)) {
            throw ValidationException::withMessages([
                'liveness_challenge_token' => 'Sesi verifikasi wajah bergerak tidak valid. Silakan ulangi pemindaian wajah langsung di kamera.',
            ]);
        }

        $challenge = FaceVerificationChallenge::where('token', $challengeToken)
            ->where('user_id', $user->id)
            ->where('purpose', strtoupper($expectedPurpose))
            ->first();

        if (! $challenge) {
            throw ValidationException::withMessages([
                'liveness_challenge_token' => 'Token tantangan liveness tidak ditemukan atau tidak sesuai dengan akun ini. Silakan ulangi pemindaian wajah.',
            ]);
        }

        if ($challenge->isUsed()) {
            throw ValidationException::withMessages([
                'liveness_challenge_token' => 'Sesi verifikasi wajah sudah pernah digunakan. Silakan lakukan pemindaian wajah baru.',
            ]);
        }

        if ($challenge->isExpired()) {
            throw ValidationException::withMessages([
                'liveness_challenge_token' => 'Sesi pemindaian wajah telah kedaluwarsa. Silakan ulangi pemindaian wajah.',
            ]);
        }

        $completed = $this->parseStringList($completedChallengesRaw);
        $required = array_map('strtoupper', (array) $challenge->challenges);
        $completedUpper = array_map('strtoupper', $completed);

        foreach ($required as $step) {
            if (! in_array($step, $completedUpper, true)) {
                throw ValidationException::withMessages([
                    'liveness_completed_challenges' => 'Semua tantangan gerakan wajah wajib diselesaikan untuk membuktikan kehadiran wajah asli.',
                ]);
            }
        }

        $metadata = $this->parseJsonObject($livenessMetadataRaw);
        $frameCount = isset($metadata['frames_analyzed']) ? (int) $metadata['frames_analyzed'] : null;
        if ($frameCount !== null && $frameCount < 3) {
            throw ValidationException::withMessages([
                'liveness_verified' => 'Gerakan wajah tidak cukup terdeteksi. Pastikan wajah Anda bergerak secara alami di depan kamera.',
            ]);
        }

        $challenge->update(['used_at' => now()]);

        return [
            'challenge_id' => $challenge->id,
            'purpose' => $challenge->purpose,
            'required_challenges' => $required,
            'completed_challenges' => array_values(array_unique($completedUpper)),
            'verified_at' => now()->toIso8601String(),
            'client_metadata' => $metadata,
        ];
    }

    /**
     * Parse dan validasi vektor face embedding (192 angka float finite, L2-normalized).
     *
     * @param  array<int, mixed>|string|null  $raw
     * @return array<int, float>
     *
     * @throws ValidationException
     */
    public function parseAndNormalizeEmbedding(array|string|null $raw, string $field = 'face_embedding'): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }

        if (! is_array($raw) || count($raw) !== self::EMBEDDING_DIMENSION) {
            throw ValidationException::withMessages([
                $field => 'Data biometrik wajah tidak valid atau tidak lengkap. Silakan ulangi pemindaian wajah melalui kamera aplikasi.',
            ]);
        }

        $vector = [];
        $sumSq = 0.0;
        foreach ($raw as $value) {
            if (! is_numeric($value)) {
                throw ValidationException::withMessages([
                    $field => 'Format vektor biometrik wajah tidak valid.',
                ]);
            }
            $f = (float) $value;
            if (! is_finite($f)) {
                throw ValidationException::withMessages([
                    $field => 'Nilai vektor biometrik wajah tidak valid.',
                ]);
            }
            $vector[] = $f;
            $sumSq += $f * $f;
        }

        $norm = sqrt($sumSq);
        if ($norm < 0.0001) {
            throw ValidationException::withMessages([
                $field => 'Wajah tidak terbaca dengan jelas. Pastikan pencahayaan cukup dan ulangi pemindaian.',
            ]);
        }

        return array_map(fn (float $v) => round($v / $norm, 6), $vector);
    }

    /**
     * Ambil embedding tersimpan milik user (jika sudah terdaftar).
     *
     * @return array<int, float>|null
     */
    public function getStoredEmbedding(User $user): ?array
    {
        if (empty($user->face_embedding)) {
            return null;
        }

        $decoded = is_array($user->face_embedding)
            ? $user->face_embedding
            : json_decode((string) $user->face_embedding, true);

        if (! is_array($decoded) || count($decoded) !== self::EMBEDDING_DIMENSION) {
            return null;
        }

        return array_map('floatval', $decoded);
    }

    /**
     * Hitung Cosine Similarity antara 2 vektor embedding yang sudah dinormalisasi (-1.0 s/d 1.0).
     *
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    public function cosineSimilarity(array $a, array $b): float
    {
        $len = min(count($a), count($b));
        if ($len === 0) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $len; $i++) {
            $va = (float) $a[$i];
            $vb = (float) $b[$i];
            $dot += $va * $vb;
            $normA += $va * $va;
            $normB += $vb * $vb;
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return max(-1.0, min(1.0, $dot / (sqrt($normA) * sqrt($normB))));
    }

    /**
     * Pastikan wajah belum terdaftar pada akun karyawan lain (aturan ketat: 1 wajah = 1 akun).
     *
     * @param  array<int, float>  $candidateEmbedding
     *
     * @throws ValidationException
     */
    public function ensureFaceNotOwnedByAnotherUser(User $user, array $candidateEmbedding): void
    {
        $duplicateThreshold = $this->getDuplicateThreshold();

        $otherUsers = User::where('id', '!=', $user->id)
            ->whereNotNull('face_embedding')
            ->select('id', 'name', 'face_embedding')
            ->cursor();

        foreach ($otherUsers as $other) {
            $otherEmbedding = $this->getStoredEmbedding($other);
            if ($otherEmbedding === null) {
                continue;
            }

            $similarity = $this->cosineSimilarity($candidateEmbedding, $otherEmbedding);
            if ($similarity >= $duplicateThreshold) {
                throw ValidationException::withMessages([
                    'face_embedding' => 'Pendaftaran ditolak: wajah ini sudah terdaftar pada akun karyawan lain. Satu wajah hanya dapat didaftarkan pada satu akun.',
                ]);
            }
        }
    }

    /**
     * Verifikasi kecocokan wajah kandidat terhadap wajah terdaftar milik pemilik akun.
     *
     * @param  array<int, float>  $candidateEmbedding
     * @return array{matched: bool, score: float, threshold: float}
     *
     * @throws ValidationException
     */
    public function verifyFaceMatchesUser(User $user, array $candidateEmbedding, bool $rejectExactReplay = true): array
    {
        $registeredEmbedding = $this->getStoredEmbedding($user);
        if ($registeredEmbedding === null) {
            throw ValidationException::withMessages([
                'face_registration' => 'Wajah Anda belum terdaftar di sistem. Silakan lakukan pendaftaran wajah terlebih dahulu sebelum melakukan presensi.',
            ]);
        }

        $similarity = $this->cosineSimilarity($candidateEmbedding, $registeredEmbedding);
        $threshold = $this->getMatchThreshold();

        // Proteksi anti-replay: wajah live dari kamera tidak pernah menghasilkan 192 float identik 100.000000% bit-per-bit
        if ($rejectExactReplay && $this->isExactVectorMatch($candidateEmbedding, $registeredEmbedding)) {
            throw ValidationException::withMessages([
                'face_embedding' => 'Deteksi anomali biometrik: data wajah identik dengan rekaman sebelumnya (indikasi replay). Silakan lakukan pemindaian wajah langsung melalui kamera.',
            ]);
        }

        if ($similarity < $threshold) {
            $percent = round(max(0, $similarity) * 100, 1);
            $requiredPercent = round($threshold * 100, 0);

            throw ValidationException::withMessages([
                'face_embedding' => "Verifikasi wajah gagal: wajah yang dipindai tidak cocok dengan pemilik akun terdaftar (kemiripan {$percent}%, minimal {$requiredPercent}%). Presensi tidak dapat diwakilkan orang lain.",
            ]);
        }

        return [
            'matched' => true,
            'score' => round($similarity, 4),
            'threshold' => $threshold,
        ];
    }

    /**
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    private function isExactVectorMatch(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }

        for ($i = 0; $i < count($a); $i++) {
            if (abs($a[$i] - $b[$i]) > self::REPLAY_EXACT_MATCH_EPSILON) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    private function parseStringList(array|string|null $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $raw = $decoded;
            } else {
                $raw = array_filter(array_map('trim', explode(',', $raw)));
            }
        }

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $raw)));
    }

    /**
     * @return array<string, mixed>
     */
    private function parseJsonObject(array|string|null $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($raw) ? $raw : [];
    }
}
