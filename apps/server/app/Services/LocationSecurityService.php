<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class LocationSecurityService
{
    /**
     * Sinyal keras dari klien/OS yang menandakan lokasi dipalsukan (Fake GPS / Mock Location).
     */
    public const BLOCKING_SIGNALS = [
        'MOCK_PROVIDER',
        'IS_MOCKED_FLAG',
        'FAKE_GPS_APP_INSTALLED',
        'FAKE_GPS_MOCK_APP_SET',
        'ALLOW_MOCK_LOCATION_ENABLED',
        'IMPOSSIBLE_ACCURACY',
        'STALE_LOCATION',
        'COORDINATE_FREEZE',
    ];

    public const MAX_REALISTIC_SPEED_KMH = 300.0;

    public function getMaxGpsAccuracyMeters(): int
    {
        return max(20, min(1000, (int) Setting::getValue('max_gps_accuracy_meters', '150')));
    }

    /**
     * Validasi keaslian koordinat lokasi untuk memblokir Fake GPS / Mock Location.
     *
     * @param  array<int, string>|string|null  $signalsRaw
     * @return array{verified: bool, gps_accuracy: ?float, signals: array<int, string>}
     *
     * @throws ValidationException
     */
    public function validateLocationIntegrity(
        User $user,
        float $latitude,
        float $longitude,
        bool $isMockLocation,
        ?float $gpsAccuracy = null,
        array|string|null $signalsRaw = null,
        ?Attendance $referenceAttendance = null
    ): array {
        $signals = $this->parseSignals($signalsRaw);

        // 1. Cek Null Island (0, 0) yang umum pada GPS gagal/spoof rusak
        if (abs($latitude) < 0.0001 && abs($longitude) < 0.0001) {
            throw ValidationException::withMessages([
                'location' => 'Koordinat GPS tidak valid (0, 0). Pastikan GPS perangkat aktif di ruang terbuka dan tidak menggunakan lokasi palsu.',
            ]);
        }

        // 2. Blokir langsung jika perangkat melaporkan mock location
        if ($isMockLocation) {
            throw ValidationException::withMessages([
                'location' => 'Presensi ditolak: terdeteksi penggunaan Lokasi Palsu (Fake GPS / Mock Location). Nonaktifkan aplikasi Fake GPS dan matikan opsi Mock Location pada perangkat Anda.',
            ]);
        }

        // 3. Blokir jika terdapat sinyal spoofing keras dari lapisan deteksi native Android/iOS
        $blockingDetected = array_values(array_intersect($signals, self::BLOCKING_SIGNALS));
        if (! empty($blockingDetected)) {
            $detail = $this->describeSignal($blockingDetected[0]);

            throw ValidationException::withMessages([
                'location' => "Presensi ditolak: {$detail}",
            ]);
        }

        // 4. Validasi akurasi GPS (jika dikirim oleh klien mobile)
        if ($gpsAccuracy !== null) {
            if ($gpsAccuracy < 0 || $gpsAccuracy === 0.0) {
                throw ValidationException::withMessages([
                    'location' => 'Presensi ditolak: pembacaan akurasi GPS tidak wajar (0 m), terindikasi lokasi palsu. Gunakan sinyal GPS asli perangkat.',
                ]);
            }

            $maxAccuracy = $this->getMaxGpsAccuracyMeters();
            if ($gpsAccuracy > $maxAccuracy) {
                throw ValidationException::withMessages([
                    'location' => "Akurasi GPS terlalu rendah ({$gpsAccuracy} meter, batas maksimal {$maxAccuracy} meter). Silakan pindah ke area yang mendapat sinyal GPS lebih jelas lalu coba lagi.",
                ]);
            }
        }

        // 5. Deteksi teleportasi lokasi tidak wajar (misal check-in di Bandung, 5 menit kemudian check-out di Jakarta)
        if ($referenceAttendance && $referenceAttendance->latitude !== null && $referenceAttendance->longitude !== null && ! empty($referenceAttendance->time_in)) {
            $this->checkImpossibleTravel(
                $referenceAttendance,
                $latitude,
                $longitude
            );
        }

        return [
            'verified' => true,
            'gps_accuracy' => $gpsAccuracy !== null ? round($gpsAccuracy, 2) : null,
            'signals' => $signals,
        ];
    }

    /**
     * Cek kecepatan perpindahan tidak masuk akal antara check-in dan check-out pada hari yang sama.
     *
     * @throws ValidationException
     */
    private function checkImpossibleTravel(Attendance $attendance, float $newLat, float $newLon): void
    {
        $attDate = $attendance->date ? Carbon::parse($attendance->date)->toDateString() : now()->toDateString();
        $normIn = strlen(trim((string) $attendance->time_in)) === 5
            ? trim((string) $attendance->time_in).':00'
            : trim((string) $attendance->time_in);

        $checkInTime = Carbon::parse($attDate.' '.$normIn);
        $elapsedSeconds = max(1, (int) $checkInTime->diffInSeconds(now(), false));

        // Hanya periksa jika check-out dilakukan dalam rentang 2 jam dari check-in
        if ($elapsedSeconds <= 0 || $elapsedSeconds > 7200) {
            return;
        }

        $distanceMeters = app(AttendanceService::class)->calculateDistance(
            (float) $attendance->latitude,
            (float) $attendance->longitude,
            $newLat,
            $newLon
        );

        // Abaikan perpindahan kecil (< 5 km) agar jitter GPS atau perjalanan lokal singkat tidak false-positive
        if ($distanceMeters < 5000) {
            return;
        }

        $speedKmh = ($distanceMeters / 1000.0) / ($elapsedSeconds / 3600.0);
        if ($speedKmh > self::MAX_REALISTIC_SPEED_KMH) {
            $distKm = round($distanceMeters / 1000.0, 1);

            throw ValidationException::withMessages([
                'location' => "Presensi ditolak: terdeteksi perpindahan lokasi tidak wajar ({$distKm} km dalam waktu terlalu singkat), terindikasi penggunaan Fake GPS.",
            ]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function parseSignals(array|string|null $raw): array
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

        return array_values(array_unique(array_filter(array_map(
            fn ($item) => strtoupper(trim((string) $item)),
            $raw
        ))));
    }

    private function describeSignal(string $signal): string
    {
        return match ($signal) {
            'FAKE_GPS_APP_INSTALLED' => 'terdeteksi aplikasi Fake GPS terpasang di perangkat. Hapus aplikasi pemalsu lokasi terlebih dahulu.',
            'FAKE_GPS_MOCK_APP_SET', 'ALLOW_MOCK_LOCATION_ENABLED' => 'pengaturan Mock Location aktif pada perangkat. Nonaktifkan aplikasi mock location di Opsi Pengembang.',
            'IMPOSSIBLE_ACCURACY' => 'data akurasi GPS tidak wajar dan terindikasi dimanipulasi.',
            'STALE_LOCATION' => 'data lokasi GPS kedaluwarsa. Silakan perbarui sinyal GPS perangkat Anda.',
            'COORDINATE_FREEZE' => 'koordinat lokasi terdeteksi dibekukan oleh aplikasi pemalsu lokasi.',
            default => 'terdeteksi penggunaan Lokasi Palsu (Fake GPS / Mock Location). Gunakan GPS asli perangkat Anda.',
        };
    }
}
