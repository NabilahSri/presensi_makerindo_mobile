<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\DailyReport;
use App\Models\Setting;
use App\Models\User;
use App\Services\FaceRecognitionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FaceRecognitionAndAntiFakeGpsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan kebijakan default keamanan biometrik & anti-fake-GPS aktif
        Setting::updateOrCreate(['key' => 'face_recognition_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'face_liveness_required'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'face_match_threshold'], ['value' => '0.75']);
        Setting::updateOrCreate(['key' => 'anti_fake_gps_enabled'], ['value' => '1']);
        Setting::updateOrCreate(['key' => 'max_gps_accuracy_meters'], ['value' => '150']);
        Setting::updateOrCreate(['key' => 'intern_require_geofence'], ['value' => '0']);
    }

    /**
     * Buat vektor 192-dimensi deterministik berdasarkan seed (mensimulasikan embedding wajah).
     *
     * @return array<int, float>
     */
    private function makeEmbedding(int $seed, float $noiseAmplitude = 0.0): array
    {
        $vec = [];
        for ($i = 0; $i < FaceRecognitionService::EMBEDDING_DIMENSION; $i++) {
            $base = sin(($i + 1) * ($seed + 1) * 0.37) + cos(($i + 3) * ($seed + 2) * 0.19);
            $noise = $noiseAmplitude > 0
                ? sin(($i + 7) * 1.91) * $noiseAmplitude
                : 0.0;
            $vec[] = round($base + $noise, 6);
        }

        return $vec;
    }

    private function enrollUserFace(string $token, array $embedding): array
    {
        $challengeRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/face/challenge', ['purpose' => 'ENROLL']);

        $challengeRes->assertOk();
        $challengeToken = $challengeRes->json('data.token');
        $challenges = $challengeRes->json('data.challenges');

        $enrollRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/face/enroll', [
                'face_embedding' => $embedding,
                'liveness_verified' => true,
                'liveness_challenge_token' => $challengeToken,
                'liveness_completed_challenges' => $challenges,
                'liveness_metadata' => ['frames_analyzed' => 14, 'duration_ms' => 3200],
            ]);

        return [$enrollRes, $challengeToken, $challenges];
    }

    public function test_face_enrollment_enforces_one_account_one_face_and_blocks_duplicate_face_across_accounts(): void
    {
        Storage::fake('public');

        $intern = User::where('employment_type', 'INTERN')->firstOrFail();
        $employee = User::where('email', 'karyawan@test.com')->firstOrFail();

        $internToken = $intern->createToken('test-intern')->plainTextToken;
        $employeeToken = $employee->createToken('test-employee')->plainTextToken;

        $personAEmbedding = $this->makeEmbedding(seed: 11);

        // 1. Pendaftaran wajah pertama kali oleh intern berhasil
        [$enrollRes] = $this->enrollUserFace($internToken, $personAEmbedding);
        $enrollRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.has_registered_face', true);

        // 2. Intern tidak boleh mendaftar ulang sendiri setelah wajah terkunci
        $secondChallenge = $this->withHeader('Authorization', 'Bearer '.$internToken)
            ->postJson('/api/face/challenge', ['purpose' => 'ENROLL']);
        $secondChallenge->assertStatus(422)
            ->assertJsonPath('error_code', 'FACE_ALREADY_REGISTERED');

        // 3. Karyawan lain mencoba mendaftarkan wajah orang yang sama (titip/double account) -> Ditolak 422!
        $samePersonSlightlyDifferentFrame = $this->makeEmbedding(seed: 11, noiseAmplitude: 0.03);
        [$dupRes] = $this->enrollUserFace($employeeToken, $samePersonSlightlyDifferentFrame);
        $dupRes->assertStatus(422)
            ->assertJsonPath('error_code', 'FACE_ENROLLMENT_FAILED');
    }

    public function test_checkin_requires_registered_face_matching_owner_and_valid_liveness(): void
    {
        Storage::fake('public');

        $intern = User::where('employment_type', 'INTERN')->firstOrFail();
        $today = now()->toDateString();
        Attendance::where('user_id', $intern->id)->whereDate('date', $today)->delete();
        DailyReport::where('user_id', $intern->id)->whereDate('date', $today)->delete();

        $token = $intern->createToken('test-intern-face')->plainTextToken;

        // 1. Belum daftar wajah -> check-in wajib ditolak dengan FACE_NOT_REGISTERED
        $unregisteredRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/wfa', [
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'gps_accuracy' => 12.5,
                'is_mock_location' => '0',
                'face_image' => UploadedFile::fake()->image('selfie.jpg'),
            ]);
        $unregisteredRes->assertStatus(422)
            ->assertJsonPath('error_code', 'FACE_NOT_REGISTERED');

        // 2. Daftarkan wajah pemilik akun
        $ownerEmbedding = $this->makeEmbedding(seed: 23);
        [$enrollRes] = $this->enrollUserFace($token, $ownerEmbedding);
        $enrollRes->assertStatus(201);

        // 3. Coba diwakilkan orang lain (wajah berbeda) -> Ditolak FACE_MISMATCH!
        $challenge1 = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/face/challenge', ['purpose' => 'CHECK_IN'])->assertOk();

        $impostorEmbedding = $this->makeEmbedding(seed: 99);
        $impostorRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/wfa', [
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'gps_accuracy' => 12.0,
                'is_mock_location' => '0',
                'face_image' => UploadedFile::fake()->image('impostor.jpg'),
                'face_embedding' => json_encode($impostorEmbedding),
                'liveness_verified' => '1',
                'liveness_challenge_token' => $challenge1->json('data.token'),
                'liveness_completed_challenges' => json_encode($challenge1->json('data.challenges')),
                'liveness_metadata' => json_encode(['frames_analyzed' => 10]),
            ]);
        $impostorRes->assertStatus(422)
            ->assertJsonPath('error_code', 'FACE_MISMATCH');

        // 4. Coba replay attack vektor 100.0000% identik bit-for-bit -> Ditolak FACE_MISMATCH!
        $replayRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/wfa', [
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'gps_accuracy' => 12.0,
                'is_mock_location' => '0',
                'face_image' => UploadedFile::fake()->image('replay.jpg'),
                'face_embedding' => json_encode($ownerEmbedding),
                'liveness_verified' => '1',
                'liveness_challenge_token' => $challenge1->json('data.token'),
                'liveness_completed_challenges' => json_encode($challenge1->json('data.challenges')),
                'liveness_metadata' => json_encode(['frames_analyzed' => 10]),
            ]);
        $replayRes->assertStatus(422)
            ->assertJsonPath('error_code', 'FACE_MISMATCH');

        // 5. Coba pakai foto statis (liveness_verified = false) -> Ditolak LIVENESS_VERIFICATION_FAILED!
        $liveOwnerEmbedding = $this->makeEmbedding(seed: 23, noiseAmplitude: 0.04);
        $noLivenessRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/wfa', [
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'gps_accuracy' => 12.0,
                'is_mock_location' => '0',
                'face_image' => UploadedFile::fake()->image('static_photo.jpg'),
                'face_embedding' => json_encode($liveOwnerEmbedding),
                'liveness_verified' => '0',
                'liveness_challenge_token' => $challenge1->json('data.token'),
                'liveness_completed_challenges' => json_encode($challenge1->json('data.challenges')),
            ]);
        $noLivenessRes->assertStatus(422)
            ->assertJsonPath('error_code', 'LIVENESS_VERIFICATION_FAILED');

        // 6. Check-in valid: wajah pemilik asli + liveness lulus + GPS asli (tanpa unggah gambar) -> 201 Created!
        $validRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/attendance/wfa', [
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'gps_accuracy' => 11.4,
                'is_mock_location' => false,
                'face_embedding' => $liveOwnerEmbedding,
                'liveness_verified' => true,
                'liveness_challenge_token' => $challenge1->json('data.token'),
                'liveness_completed_challenges' => $challenge1->json('data.challenges'),
                'liveness_metadata' => ['frames_analyzed' => 12, 'duration_ms' => 2800],
            ]);

        $validRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('liveness_verified', true);

        $this->assertGreaterThan(0.90, $validRes->json('face_match_score'));

        $attendance = Attendance::where('user_id', $intern->id)->whereDate('date', $today)->firstOrFail();
        $this->assertTrue($attendance->liveness_verified);
        $this->assertNotNull($attendance->face_match_score);
        $this->assertNull($attendance->face_image_path);
        $this->assertNull($intern->fresh()->face_reference_photo_path);
        $this->assertEmpty(Storage::disk('public')->allFiles());
        $this->assertEquals(11.4, $attendance->gps_accuracy);
    }

    public function test_anti_fake_location_blocks_mock_gps_signals_and_impossible_travel(): void
    {
        Storage::fake('public');

        $intern = User::where('employment_type', 'INTERN')->firstOrFail();
        $today = now()->toDateString();
        Attendance::where('user_id', $intern->id)->whereDate('date', $today)->delete();
        DailyReport::where('user_id', $intern->id)->whereDate('date', $today)->delete();

        $token = $intern->createToken('test-gps-guard')->plainTextToken;
        $ownerEmbedding = $this->makeEmbedding(seed: 41);
        [$enrollRes] = $this->enrollUserFace($token, $ownerEmbedding);
        $enrollRes->assertStatus(201);

        $challenge = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/face/challenge', ['purpose' => 'CHECK_IN'])->assertOk();
        $liveEmbedding = $this->makeEmbedding(seed: 41, noiseAmplitude: 0.03);

        // 1. Flag is_mock_location = true -> Ditolak FAKE_LOCATION_DETECTED
        $mockFlagRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/wfa', [
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'gps_accuracy' => 10.0,
                'is_mock_location' => '1',
                'face_image' => UploadedFile::fake()->image('selfie.jpg'),
                'face_embedding' => json_encode($liveEmbedding),
                'liveness_verified' => '1',
                'liveness_challenge_token' => $challenge->json('data.token'),
                'liveness_completed_challenges' => json_encode($challenge->json('data.challenges')),
            ]);
        $mockFlagRes->assertStatus(422)
            ->assertJsonPath('error_code', 'FAKE_LOCATION_DETECTED');

        // 2. Aplikasi Fake GPS terdeteksi via sinyal native -> Ditolak FAKE_LOCATION_DETECTED
        $appSignalRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/wfa', [
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'gps_accuracy' => 10.0,
                'is_mock_location' => '0',
                'location_security_signals' => json_encode(['FAKE_GPS_APP_INSTALLED']),
                'face_image' => UploadedFile::fake()->image('selfie.jpg'),
                'face_embedding' => json_encode($liveEmbedding),
                'liveness_verified' => '1',
                'liveness_challenge_token' => $challenge->json('data.token'),
                'liveness_completed_challenges' => json_encode($challenge->json('data.challenges')),
            ]);
        $appSignalRes->assertStatus(422)
            ->assertJsonPath('error_code', 'FAKE_LOCATION_DETECTED');

        // 3. Koordinat Null Island (0, 0) -> Ditolak FAKE_LOCATION_DETECTED
        $nullIslandRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/wfa', [
                'latitude' => 0.0,
                'longitude' => 0.0,
                'gps_accuracy' => 10.0,
                'is_mock_location' => '0',
                'face_image' => UploadedFile::fake()->image('selfie.jpg'),
                'face_embedding' => json_encode($liveEmbedding),
                'liveness_verified' => '1',
                'liveness_challenge_token' => $challenge->json('data.token'),
                'liveness_completed_challenges' => json_encode($challenge->json('data.challenges')),
            ]);
        $nullIslandRes->assertStatus(422)
            ->assertJsonPath('error_code', 'FAKE_LOCATION_DETECTED');

        // 4. Akurasi 0m palsu -> Ditolak FAKE_LOCATION_DETECTED
        $zeroAccRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/wfa', [
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'gps_accuracy' => 0.0,
                'is_mock_location' => '0',
                'face_image' => UploadedFile::fake()->image('selfie.jpg'),
                'face_embedding' => json_encode($liveEmbedding),
                'liveness_verified' => '1',
                'liveness_challenge_token' => $challenge->json('data.token'),
                'liveness_completed_challenges' => json_encode($challenge->json('data.challenges')),
            ]);
        $zeroAccRes->assertStatus(422)
            ->assertJsonPath('error_code', 'FAKE_LOCATION_DETECTED');

        // 5. Check-in valid di Bandung, lalu coba check-out instan di Surabaya (teleportasi > 300 km/jam) -> Ditolak!
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/wfa', [
                'latitude' => -6.9175,
                'longitude' => 107.6191,
                'gps_accuracy' => 14.0,
                'is_mock_location' => '0',
                'face_image' => UploadedFile::fake()->image('selfie_in.jpg'),
                'face_embedding' => json_encode($liveEmbedding),
                'liveness_verified' => '1',
                'liveness_challenge_token' => $challenge->json('data.token'),
                'liveness_completed_challenges' => json_encode($challenge->json('data.challenges')),
            ])->assertStatus(201);

        DailyReport::updateOrCreate(
            ['user_id' => $intern->id, 'date' => $today],
            [
                'morning_submitted_at' => now()->format('H:i:s'),
                'morning_planned_tasks' => 'Kerja harian',
                'evening_submitted_at' => now()->format('H:i:s'),
                'evening_completed_tasks' => 'Selesai',
                'status' => 'COMPLETED',
            ]
        );

        $outChallenge = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/face/challenge', ['purpose' => 'CHECK_OUT'])->assertOk();

        $teleportCheckoutRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->post('/api/attendance/checkout', [
                'latitude' => -7.2575, // Surabaya (~570 km dari Bandung dalam < 1 menit!)
                'longitude' => 112.7521,
                'gps_accuracy' => 15.0,
                'is_mock_location' => '0',
                'face_image' => UploadedFile::fake()->image('selfie_out.jpg'),
                'face_embedding' => json_encode($this->makeEmbedding(seed: 41, noiseAmplitude: 0.05)),
                'liveness_verified' => '1',
                'liveness_challenge_token' => $outChallenge->json('data.token'),
                'liveness_completed_challenges' => json_encode($outChallenge->json('data.challenges')),
            ]);
        $teleportCheckoutRes->assertStatus(422)
            ->assertJsonPath('error_code', 'FAKE_LOCATION_DETECTED');
    }

    public function test_super_admin_can_reset_employee_face_biometrics(): void
    {
        Storage::fake('public');

        $admin = User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->firstOrFail();
        $intern = User::where('employment_type', 'INTERN')->firstOrFail();
        $token = $intern->createToken('test-reset')->plainTextToken;

        [$enrollRes] = $this->enrollUserFace($token, $this->makeEmbedding(seed: 77));
        $enrollRes->assertStatus(201);
        $this->assertTrue($intern->fresh()->hasRegisteredFace());

        $resetRes = $this->actingAs($admin)
            ->delete(route('admin.users.reset-face', $intern));
        $resetRes->assertRedirect();

        $intern->refresh();
        $this->assertFalse($intern->hasRegisteredFace());
        $this->assertNull($intern->face_embedding);
    }
}
