<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    /**
     * Hitung jarak antara dua koordinat latitude/longitude menggunakan rumus Haversine (hasil dalam meter).
     */
    public function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000; // Radius bumi dalam meter

        $latFrom = deg2rad($lat1);
        $lonFrom = deg2rad($lon1);
        $latTo = deg2rad($lat2);
        $lonTo = deg2rad($lon2);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(
            pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)
        ));

        return round($angle * $earthRadius, 2);
    }

    /**
     * Ambil koordinat acuan kantor dan radius geofence dari Setting.
     */
    public function getOfficeSettings(): array
    {
        return [
            'name' => Setting::getValue('office_name', 'Kantor PT Makerindo Prima Solusi'),
            'address' => Setting::getValue('office_address', 'Kantor PT Makerindo Prima Solusi, Bandung'),
            'latitude' => (float) Setting::getValue('office_latitude', -6.20880000),
            'longitude' => (float) Setting::getValue('office_longitude', 106.84560000),
            'radius' => (int) Setting::getValue('office_radius_meters', 100),
        ];
    }

    /**
     * Ambil pengaturan jam masuk, jam pulang, istirahat, target kerja, dan toleransi secara dinamis dari tabel settings.
     */
    public function getWorkScheduleSettings(): array
    {
        $workStart = $this->normalizeTime(Setting::getValue('work_start_time', '08:00'), '08:00');
        $workEnd = $this->normalizeTime(Setting::getValue('work_end_time', '17:00'), '17:00');
        $breakMinutes = max(0, (int) Setting::getValue('break_duration_minutes', 60));
        $configuredTarget = max(0, (int) Setting::getValue('daily_work_target_minutes', 0));

        $startDt = Carbon::parse('2026-01-01 '.$workStart.':00');
        $endDt = Carbon::parse('2026-01-01 '.$workEnd.':00');
        if ($endDt->lessThanOrEqualTo($startDt)) {
            $endDt->addDay();
        }
        $grossScheduledMinutes = (int) $startDt->diffInMinutes($endDt);
        $autoTargetMinutes = max(60, $grossScheduledMinutes - $breakMinutes);
        $targetWorkMinutes = $configuredTarget > 0 ? $configuredTarget : $autoTargetMinutes;

        return [
            'work_start_time' => $workStart,
            'work_end_time' => $workEnd,
            'break_duration_minutes' => $breakMinutes,
            'configured_daily_work_target_minutes' => $configuredTarget,
            'daily_work_target_minutes' => $targetWorkMinutes,
            'late_tolerance_minutes' => max(0, (int) Setting::getValue('late_tolerance_minutes', 15)),
            'overtime_tolerance_minutes' => max(0, (int) Setting::getValue('overtime_tolerance_minutes', 30)),
        ];
    }

    /**
     * Ambil kebijakan operasional WFO, WFH, dan aturan batas waktu pengajuan secara dinamis.
     */
    public function getAttendancePolicySettings(): array
    {
        $thresholdRaw = (float) Setting::getValue('face_match_threshold', '0.75');
        $faceMatchThreshold = round(max(0.50, min(0.95, $thresholdRaw)), 2);

        return [
            'wfh_enabled' => Setting::getValue('wfh_enabled', '1') !== '0',
            'wfh_monthly_quota_days' => max(0, (int) Setting::getValue('wfh_monthly_quota_days', 0)),
            'wfo_require_geofence' => Setting::getValue('wfo_require_geofence', '1') !== '0',
            'intern_require_geofence' => Setting::getValue('intern_require_geofence', '0') === '1',
            'wfo_require_photo' => Setting::getValue('wfo_require_photo', '1') !== '0',
            'wfh_require_photo' => Setting::getValue('wfh_require_photo', '1') !== '0',
            'face_recognition_enabled' => Setting::getValue('face_recognition_enabled', '1') !== '0',
            'face_liveness_required' => Setting::getValue('face_liveness_required', '1') !== '0',
            'face_match_threshold' => $faceMatchThreshold,
            'anti_fake_gps_enabled' => Setting::getValue('anti_fake_gps_enabled', '1') !== '0',
            'max_gps_accuracy_meters' => max(20, min(1000, (int) Setting::getValue('max_gps_accuracy_meters', 150))),
            'wfh_min_lead_days' => max(0, (int) Setting::getValue('wfh_min_lead_days', 1)),
            'izin_min_lead_days' => max(0, (int) Setting::getValue('izin_min_lead_days', 1)),
            'cuti_min_lead_days' => max(0, (int) Setting::getValue('cuti_min_lead_days', 7)),
            'sakit_auto_approve' => Setting::getValue('sakit_auto_approve', '1') !== '0',
        ];
    }

    private function normalizeTime(?string $value, string $fallback): string
    {
        $clean = trim((string) $value);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)/', $clean, $matches)) {
            return $matches[1].':'.$matches[2];
        }

        return $fallback;
    }

    public function isLateAt(Carbon $timestamp): bool
    {
        $schedule = $this->getWorkScheduleSettings();
        $standardIn = Carbon::parse($timestamp->toDateString().' '.$schedule['work_start_time'].':00');
        $lateCutoff = $standardIn->copy()->addMinutes($schedule['late_tolerance_minutes']);

        return $timestamp->greaterThan($lateCutoff);
    }

    public function calculateLateMinutes(?string $timeIn, ?string $baseDate = null): int
    {
        if (empty($timeIn)) {
            return 0;
        }

        $dateStr = $baseDate ? Carbon::parse($baseDate)->toDateString() : now()->toDateString();
        $normalizedIn = strlen(trim($timeIn)) === 5 ? trim($timeIn).':00' : trim($timeIn);
        $checkIn = Carbon::parse($dateStr.' '.$normalizedIn);

        if (! $this->isLateAt($checkIn)) {
            return 0;
        }

        $schedule = $this->getWorkScheduleSettings();
        $standardIn = Carbon::parse($dateStr.' '.$schedule['work_start_time'].':00');

        return max(0, (int) $standardIn->diffInMinutes($checkIn));
    }

    public function calculateOvertimeHours(Carbon $timestamp, ?string $baseDate = null): int
    {
        $schedule = $this->getWorkScheduleSettings();
        $dateStr = $baseDate ? Carbon::parse($baseDate)->toDateString() : $timestamp->toDateString();
        $standardOut = Carbon::parse($dateStr.' '.$schedule['work_end_time'].':00');
        $overtimeThreshold = $standardOut->copy()->addMinutes($schedule['overtime_tolerance_minutes']);

        if ($timestamp->lessThan($overtimeThreshold)) {
            return 0;
        }

        return max(0, (int) floor($standardOut->diffInMinutes($timestamp) / 60));
    }

    /**
     * Hitung rincian jam kerja bersih aktual, kekurangan jam kerja, dan kelebihan jam kerja secara adil (dalam menit).
     */
    public function calculateWorkHoursMetrics(
        ?string $timeIn,
        ?string $timeOut,
        ?string $baseDate = null,
        ?Carbon $checkoutTimestamp = null
    ): array {
        $schedule = $this->getWorkScheduleSettings();
        $dateStr = $baseDate ? Carbon::parse($baseDate)->toDateString() : now()->toDateString();
        $lateMinutes = $this->calculateLateMinutes($timeIn, $dateStr);
        $targetWorkMinutes = (int) $schedule['daily_work_target_minutes'];

        if (empty($timeIn) || (empty($timeOut) && ! $checkoutTimestamp)) {
            return [
                'late_minutes' => $lateMinutes,
                'target_work_minutes' => $targetWorkMinutes,
                'gross_minutes' => 0,
                'break_deducted_minutes' => 0,
                'work_duration_minutes' => 0,
                'shortage_minutes' => 0,
                'overtime_minutes' => 0,
                'overtime_hours' => 0,
            ];
        }

        $normIn = strlen(trim($timeIn)) === 5 ? trim($timeIn).':00' : trim($timeIn);
        $inDt = Carbon::parse($dateStr.' '.$normIn);

        if ($checkoutTimestamp) {
            $outDt = $checkoutTimestamp->copy();
            if ($outDt->lessThan($inDt)) {
                $outDt = $inDt->copy();
            }
        } else {
            $normOut = strlen(trim((string) $timeOut)) === 5 ? trim((string) $timeOut).':00' : trim((string) $timeOut);
            $outDt = Carbon::parse($dateStr.' '.$normOut);
            if ($outDt->lessThan($inDt)) {
                $outDt->addDay();
            }
        }

        $grossMinutes = max(0, (int) $inDt->diffInMinutes($outDt));
        $breakSetting = (int) $schedule['break_duration_minutes'];
        // Potongan istirahat hanya berlaku bila durasi hadir cukup panjang agar tidak merugikan karyawan setengah hari
        $breakDeducted = ($breakSetting > 0 && $grossMinutes > ($breakSetting + 120)) ? $breakSetting : 0;
        $workDurationMinutes = max(0, $grossMinutes - $breakDeducted);

        $shortageMinutes = max(0, $targetWorkMinutes - $workDurationMinutes);
        $overtimeMinutes = max(0, $workDurationMinutes - $targetWorkMinutes);
        $overtimeHours = $this->calculateOvertimeHours($outDt, $dateStr);

        return [
            'late_minutes' => $lateMinutes,
            'target_work_minutes' => $targetWorkMinutes,
            'gross_minutes' => $grossMinutes,
            'break_deducted_minutes' => $breakDeducted,
            'work_duration_minutes' => $workDurationMinutes,
            'shortage_minutes' => $shortageMinutes,
            'overtime_minutes' => $overtimeMinutes,
            'overtime_hours' => $overtimeHours,
        ];
    }

    /**
     * Ambil metrik jam kerja dari record Attendance (mendukung record lama dengan fallback hitung dinamis).
     */
    public function resolveWorkMetrics(Attendance $attendance): array
    {
        $schedule = $this->getWorkScheduleSettings();
        $dateStr = $attendance->date ? Carbon::parse($attendance->date)->toDateString() : now()->toDateString();

        $lateMinutes = (int) ($attendance->late_minutes ?? 0);
        if ($lateMinutes === 0 && $attendance->is_late && ! empty($attendance->time_in)) {
            $lateMinutes = $this->calculateLateMinutes($attendance->time_in, $dateStr);
        }

        if (! empty($attendance->time_in) && ! empty($attendance->time_out)) {
            if ((int) ($attendance->work_duration_minutes ?? 0) > 0) {
                return [
                    'late_minutes' => $lateMinutes,
                    'target_work_minutes' => (int) $schedule['daily_work_target_minutes'],
                    'work_duration_minutes' => (int) $attendance->work_duration_minutes,
                    'shortage_minutes' => (int) ($attendance->shortage_minutes ?? 0),
                    'overtime_minutes' => (int) ($attendance->overtime_minutes ?? 0),
                    'overtime_hours' => (int) ($attendance->overtime_hours ?? 0),
                ];
            }

            $computed = $this->calculateWorkHoursMetrics($attendance->time_in, $attendance->time_out, $dateStr);
            $computed['late_minutes'] = $lateMinutes;
            if ((int) ($attendance->overtime_hours ?? 0) > 0 && $computed['overtime_minutes'] === 0) {
                $computed['overtime_hours'] = (int) $attendance->overtime_hours;
            }

            return $computed;
        }

        return [
            'late_minutes' => $lateMinutes,
            'target_work_minutes' => (int) $schedule['daily_work_target_minutes'],
            'work_duration_minutes' => 0,
            'shortage_minutes' => 0,
            'overtime_minutes' => (int) ($attendance->overtime_minutes ?? 0),
            'overtime_hours' => (int) ($attendance->overtime_hours ?? 0),
        ];
    }

    /**
     * Catat presensi berbasis lokasi GPS & Foto:
     * - Magang: presensi harian via GPS & Foto.
     * - Karyawan WFA / Tugas Luar: via GPS & Foto (bebas radius).
     * - Karyawan On-Site: via GPS & Foto dengan validasi radius kantor.
     *
     * @param  string  $presenceType  ('ON_SITE', 'WFA', 'TUGAS_LUAR', 'INTERN_MOBILE', 'AUTO')
     *
     * @throws ValidationException
     */
    public function recordLocationAttendance(
        User $user,
        float $latitude,
        float $longitude,
        string $presenceType = 'AUTO',
        ?string $notes = null,
        ?Carbon $timestamp = null
    ): array {
        $now = $timestamp ? $timestamp->copy() : now();
        $today = $now->toDateString();
        $timeString = $now->format('H:i:s');

        $office = $this->getOfficeSettings();
        $policy = $this->getAttendancePolicySettings();
        $distance = $this->calculateDistance($latitude, $longitude, $office['latitude'], $office['longitude']);
        $isWithinRadius = ($distance <= $office['radius']);

        $isIntern = ($user->employment_type === 'INTERN');

        // Penentuan Status Kehadiran (HADIR_ON_SITE, WFA, atau TUGAS_LUAR)
        $determinedStatus = 'HADIR_ON_SITE';

        if ($presenceType === 'TUGAS_LUAR') {
            $determinedStatus = 'TUGAS_LUAR';
        } elseif ($isIntern) {
            if ($presenceType === 'WFA') {
                $determinedStatus = 'WFA';
            } elseif ($presenceType === 'INTERN_MOBILE') {
                if ($policy['intern_require_geofence'] && ! $isWithinRadius) {
                    throw ValidationException::withMessages([
                        'location' => "Presensi Kantor Magang ditolak: Anda terdeteksi berada di luar area kantor ({$distance} meter dari kantor, batas radius {$office['radius']} meter).",
                    ]);
                }
                $determinedStatus = 'HADIR_ON_SITE';
            } elseif ($presenceType === 'ON_SITE') {
                if ($policy['wfo_require_geofence'] && ! $isWithinRadius) {
                    throw ValidationException::withMessages([
                        'location' => "Presensi Kantor ditolak: Anda terdeteksi berada di luar area kantor ({$distance} meter dari kantor, batas radius {$office['radius']} meter). Silakan lakukan presensi saat tiba di kantor atau pilih WFA.",
                    ]);
                }
                $determinedStatus = 'HADIR_ON_SITE';
            } else {
                // Mode AUTO
                $determinedStatus = $isWithinRadius ? 'HADIR_ON_SITE' : 'WFA';
            }
        } else {
            // Karyawan (KARTAP / PKWT)
            if ($presenceType === 'WFA') {
                $determinedStatus = 'WFA';
            } elseif ($presenceType === 'ON_SITE') {
                if ($policy['wfo_require_geofence'] && ! $isWithinRadius) {
                    throw ValidationException::withMessages([
                        'location' => "Presensi Kantor ditolak: Posisi Anda berada di luar radius kantor ({$distance} meter dari kantor, batas toleransi {$office['radius']} meter). Pastikan Anda berada di area kantor atau pilih opsi WFA jika bekerja dari luar kantor.",
                    ]);
                }
                $determinedStatus = 'HADIR_ON_SITE';
            } else {
                // Mode AUTO
                if ($isWithinRadius) {
                    $determinedStatus = 'HADIR_ON_SITE';
                } else {
                    $determinedStatus = 'WFA';
                }
            }
        }

        // Cek record kehadiran hari ini
        $attendance = Attendance::where('user_id', $user->id)
            ->whereDate('date', $today)
            ->first();

        if ($attendance && ! $attendance->time_in && in_array($attendance->status, ['CUTI', 'SAKIT', 'IZIN'], true)) {
            throw ValidationException::withMessages([
                'attendance' => "Pengguna tercatat sedang {$attendance->status} pada tanggal {$today} sehingga tidak dapat melakukan presensi masuk.",
            ]);
        }

        if (! $attendance || ! $attendance->time_in) {
            // --- PROSES PRESENSI MASUK ---
            $isLate = $this->isLateAt($now);
            $lateMinutes = $isLate ? $this->calculateLateMinutes($timeString, $today) : 0;

            $attendance = Attendance::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'date' => $today,
                ],
                [
                    'time_in' => $timeString,
                    'status' => $determinedStatus,
                    'method' => 'FACIAL_LOCATION',
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'is_late' => $isLate,
                    'late_minutes' => $lateMinutes,
                    'work_duration_minutes' => 0,
                    'shortage_minutes' => 0,
                    'overtime_minutes' => 0,
                    'overtime_hours' => 0,
                ]
            );

            $typeLabel = $determinedStatus === 'TUGAS_LUAR'
                ? 'Tugas Luar'
                : ($isIntern ? 'Magang' : ($determinedStatus === 'HADIR_ON_SITE' ? 'Karyawan On-Site (GPS & Foto)' : 'Karyawan WFA'));
            $radiusLabel = $determinedStatus === 'TUGAS_LUAR'
                ? 'Tugas Luar'
                : ($isWithinRadius ? 'Dalam Radius' : 'Luar Radius / WFA');
            $message = "Presensi Masuk {$typeLabel} berhasil dicatat pada {$timeString} WIB. Jarak ke kantor: {$distance}m ({$radiusLabel}).";

            return [
                'status' => 'success',
                'action' => 'check_in',
                'attendance' => $attendance,
                'distance' => $distance,
                'is_within_radius' => $isWithinRadius,
                'message' => $message,
            ];
        }

        if ($attendance->time_out === null) {
            // --- PROSES PRESENSI PULANG ---
            $attDate = $attendance->date ? Carbon::parse($attendance->date)->toDateString() : $today;
            $metrics = $this->calculateWorkHoursMetrics($attendance->time_in, $timeString, $attDate, $now);

            $attendance->update([
                'time_out' => $timeString,
                'work_duration_minutes' => $metrics['work_duration_minutes'],
                'shortage_minutes' => $metrics['shortage_minutes'],
                'overtime_minutes' => $metrics['overtime_minutes'],
                'overtime_hours' => $metrics['overtime_hours'],
            ]);

            $durationText = Attendance::formatMinutes($metrics['work_duration_minutes']);
            $extraInfo = " Durasi kerja: {$durationText}.";
            if ($metrics['shortage_minutes'] > 0) {
                $extraInfo .= ' Kurang: '.Attendance::formatMinutes($metrics['shortage_minutes']).'.';
            } elseif ($metrics['overtime_minutes'] > 0) {
                $extraInfo .= ' Kelebihan: '.Attendance::formatMinutes($metrics['overtime_minutes']).'.';
            }

            $message = "Presensi Pulang berhasil dicatat pada {$timeString} WIB.{$extraInfo}";

            return [
                'status' => 'success',
                'action' => 'check_out',
                'attendance' => $attendance->fresh(),
                'distance' => $distance,
                'is_within_radius' => $isWithinRadius,
                'message' => $message,
            ];
        }

        // Sudah pernah check-in dan check-out hari ini
        throw ValidationException::withMessages([
            'attendance' => "Anda sudah menyelesaikan presensi masuk ({$attendance->time_in}) dan pulang ({$attendance->time_out}) untuk hari ini ({$today}).",
        ]);
    }
}
