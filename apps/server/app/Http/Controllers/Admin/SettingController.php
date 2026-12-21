<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Setting;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(Request $request): View
    {
        $settings = Setting::pluck('value', 'key')->toArray();
        $holidayYear = (int) $request->input('holiday_year', now()->year);

        $allYearHolidays = Holiday::whereYear('date', $holidayYear)
            ->orderBy('date', 'asc')
            ->get();

        $holidays = Holiday::whereYear('date', $holidayYear)
            ->orderBy('date', 'asc')
            ->paginate(10, ['*'], 'holiday_page')
            ->withQueryString();

        $calendarHolidays = $allYearHolidays->map(fn (Holiday $h) => [
            'id' => $h->id,
            'date' => $h->date->format('Y-m-d'),
            'name' => $h->name,
            'type' => $h->type,
            'destroy_url' => route('admin.settings.holidays.destroy', $h->id),
        ])->values()->all();

        $attendanceService = app(AttendanceService::class);
        $workSchedule = $attendanceService->getWorkScheduleSettings();
        $policy = $attendanceService->getAttendancePolicySettings();

        return view('admin.settings.index', [
            'appName' => ! empty($settings['app_name']) ? $settings['app_name'] : 'Presensi Makerindo',
            'appSlogan' => ! empty($settings['app_slogan']) ? $settings['app_slogan'] : 'Sistem Presensi GPS & Foto Makerindo',
            'appLogoPath' => ! empty($settings['app_logo_path']) ? $settings['app_logo_path'] : null,
            'mobileApiBaseUrl' => trim((string) ($settings['mobile_api_base_url'] ?? '')),
            'workStartTime' => $workSchedule['work_start_time'],
            'workEndTime' => $workSchedule['work_end_time'],
            'breakDurationMinutes' => $workSchedule['break_duration_minutes'],
            'configuredDailyWorkTargetMinutes' => $workSchedule['configured_daily_work_target_minutes'],
            'dailyWorkTargetMinutes' => $workSchedule['daily_work_target_minutes'],
            'lateTolerance' => $settings['late_tolerance_minutes'] ?? '15',
            'overtimeTolerance' => $settings['overtime_tolerance_minutes'] ?? '30',
            'officeName' => $settings['office_name'] ?? 'Kantor PT Makerindo Prima Solusi',
            'officeAddress' => $settings['office_address'] ?? 'Kantor PT Makerindo Prima Solusi, Bandung',
            'officeLatitude' => $settings['office_latitude'] ?? '-6.20880000',
            'officeLongitude' => $settings['office_longitude'] ?? '106.84560000',
            'officeRadiusMeters' => $settings['office_radius_meters'] ?? '100',
            'policy' => $policy,
            'holidays' => $holidays,
            'calendarHolidays' => $calendarHolidays,
            'holidayYear' => $holidayYear,
        ]);
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'name' => 'required|string|max:255',
            'type' => 'required|in:NASIONAL,CUTI_BERSAMA,INTERNAL',
        ]);

        Holiday::updateOrCreate(
            ['date' => $validated['date']],
            [
                'name' => $validated['name'],
                'type' => $validated['type'],
            ]
        );

        return back()->with('success', "Hari libur '{$validated['name']}' pada tanggal {$validated['date']} berhasil disimpan ke kalender kerja.");
    }

    public function destroyHoliday(Holiday $holiday): RedirectResponse
    {
        $name = $holiday->name;
        $year = $holiday->date->year;
        $holiday->delete();

        return redirect()
            ->route('admin.settings.index', ['holiday_year' => $year])
            ->with('success', "Hari libur '{$name}' berhasil dihapus dari kalender kerja.");
    }

    /**
     * Sinkronkan Hari Libur Nasional & Cuti Bersama Indonesia otomatis dari API kalender publik
     * dengan fallback data lokal bila server tidak terhubung ke internet.
     */
    public function syncHolidays(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2035',
        ]);
        $year = (int) $validated['year'];

        $fetched = [];
        $sourceLabel = '';

        // 1. Sumber utama: API Kalender Hari Libur Nasional Indonesia (api-harilibur)
        try {
            $res = Http::timeout(8)->acceptJson()->get("https://api-harilibur.vercel.app/api?year={$year}");
            if ($res->successful() && is_array($res->json())) {
                foreach ($res->json() as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $rawDate = $row['holiday_date'] ?? null;
                    $rawName = trim((string) ($row['holiday_name'] ?? ''));
                    $isNational = $row['is_national_holiday'] ?? true;
                    if (! $rawDate || $rawName === '' || ! $isNational) {
                        continue;
                    }
                    $parsedDate = Carbon::parse($rawDate)->format('Y-m-d');
                    if ((int) substr($parsedDate, 0, 4) !== $year) {
                        continue;
                    }
                    // Kebijakan kantor: hanya meliburkan Hari Libur Nasional, Cuti Bersama tidak diliburkan
                    if (str_contains(strtolower($rawName), 'cuti bersama')) {
                        continue;
                    }
                    $fetched[$parsedDate] = [
                        'date' => $parsedDate,
                        'name' => $rawName,
                        'type' => 'NASIONAL',
                    ];
                }
                if (! empty($fetched)) {
                    $sourceLabel = 'Kalender Libur Nasional Indonesia (online)';
                }
            }
        } catch (\Throwable) {
            // Lanjut ke sumber cadangan
        }

        // 2. Sumber cadangan: dayoffapi.vercel.app
        if (empty($fetched)) {
            try {
                $res = Http::timeout(8)->acceptJson()->get("https://dayoffapi.vercel.app/api?year={$year}");
                if ($res->successful() && is_array($res->json())) {
                    foreach ($res->json() as $row) {
                        if (! is_array($row)) {
                            continue;
                        }
                        $rawDate = $row['tanggal'] ?? null;
                        $rawName = trim((string) ($row['keterangan'] ?? ''));
                        if (! $rawDate || $rawName === '') {
                            continue;
                        }
                        $parsedDate = Carbon::parse($rawDate)->format('Y-m-d');
                        if ((int) substr($parsedDate, 0, 4) !== $year) {
                            continue;
                        }
                        $isCuti = (bool) ($row['is_cuti'] ?? false) || str_contains(strtolower($rawName), 'cuti bersama');
                        if ($isCuti) {
                            continue;
                        }
                        $fetched[$parsedDate] = [
                            'date' => $parsedDate,
                            'name' => $rawName,
                            'type' => 'NASIONAL',
                        ];
                    }
                    if (! empty($fetched)) {
                        $sourceLabel = 'Kalender Hari Libur Indonesia (dayoffapi)';
                    }
                }
            } catch (\Throwable) {
                // Lanjut ke fallback lokal
            }
        }

        // 3. Fallback data bawaan Indonesia jika offline
        if (empty($fetched)) {
            $fallback = $this->getBuiltInIndonesianHolidays($year);
            foreach ($fallback as $item) {
                $fetched[$item['date']] = $item;
            }
            if (! empty($fetched)) {
                $sourceLabel = 'data kalender nasional bawaan sistem (offline)';
            }
        }

        if (empty($fetched)) {
            return redirect()
                ->route('admin.settings.index', ['holiday_year' => $year])
                ->with('error', "Gagal mengambil data hari libur nasional tahun {$year}. Pastikan koneksi internet aktif atau tambahkan tanggal libur langsung pada kalender.");
        }

        // Bersihkan entri Cuti Bersama pada tahun tersebut sesuai kebijakan kantor (hanya Libur Nasional)
        Holiday::whereYear('date', $year)
            ->where('type', 'CUTI_BERSAMA')
            ->delete();

        $syncedCount = 0;
        foreach ($fetched as $item) {
            $existing = Holiday::whereDate('date', $item['date'])->first();
            // Jangan timpa hari libur INTERNAL perusahaan yang dibuat khusus oleh admin
            if ($existing && $existing->type === 'INTERNAL') {
                continue;
            }
            Holiday::updateOrCreate(
                ['date' => $item['date']],
                [
                    'name' => $item['name'],
                    'type' => 'NASIONAL',
                ]
            );
            $syncedCount++;
        }

        return redirect()
            ->route('admin.settings.index', ['holiday_year' => $year])
            ->with('success', "Berhasil menyinkronkan {$syncedCount} hari libur nasional tahun {$year} dari {$sourceLabel} (Cuti Bersama dikecualikan sesuai kebijakan kantor).");
    }

    /**
     * Data cadangan hari libur nasional Indonesia ketika perangkat offline.
     *
     * @return array<int, array{date: string, name: string, type: string}>
     */
    private function getBuiltInIndonesianHolidays(int $year): array
    {
        $catalog = [
            2025 => [
                ['date' => '2025-01-01', 'name' => 'Tahun Baru 2025 Masehi', 'type' => 'NASIONAL'],
                ['date' => '2025-01-27', 'name' => 'Isra Mikraj Nabi Muhammad SAW', 'type' => 'NASIONAL'],
                ['date' => '2025-01-29', 'name' => 'Tahun Baru Imlek 2576 Kongzili', 'type' => 'NASIONAL'],
                ['date' => '2025-03-29', 'name' => 'Hari Suci Nyepi Tahun Baru Saka 1947', 'type' => 'NASIONAL'],
                ['date' => '2025-03-31', 'name' => 'Hari Raya Idul Fitri 1446 H', 'type' => 'NASIONAL'],
                ['date' => '2025-04-01', 'name' => 'Hari Raya Idul Fitri 1446 H', 'type' => 'NASIONAL'],
                ['date' => '2025-04-18', 'name' => 'Wafat Yesus Kristus', 'type' => 'NASIONAL'],
                ['date' => '2025-05-01', 'name' => 'Hari Buruh Internasional', 'type' => 'NASIONAL'],
                ['date' => '2025-05-12', 'name' => 'Hari Raya Waisak 2569 BE', 'type' => 'NASIONAL'],
                ['date' => '2025-05-29', 'name' => 'Kenaikan Yesus Kristus', 'type' => 'NASIONAL'],
                ['date' => '2025-06-01', 'name' => 'Hari Lahir Pancasila', 'type' => 'NASIONAL'],
                ['date' => '2025-06-06', 'name' => 'Hari Raya Idul Adha 1446 H', 'type' => 'NASIONAL'],
                ['date' => '2025-06-27', 'name' => 'Tahun Baru Islam 1447 H', 'type' => 'NASIONAL'],
                ['date' => '2025-08-17', 'name' => 'Hari Kemerdekaan Republik Indonesia', 'type' => 'NASIONAL'],
                ['date' => '2025-09-05', 'name' => 'Maulid Nabi Muhammad SAW', 'type' => 'NASIONAL'],
                ['date' => '2025-12-25', 'name' => 'Hari Raya Natal', 'type' => 'NASIONAL'],
            ],
            2026 => [
                ['date' => '2026-01-01', 'name' => 'Tahun Baru 2026 Masehi', 'type' => 'NASIONAL'],
                ['date' => '2026-01-16', 'name' => 'Isra Mikraj Nabi Muhammad SAW', 'type' => 'NASIONAL'],
                ['date' => '2026-02-17', 'name' => 'Tahun Baru Imlek 2577 Kongzili', 'type' => 'NASIONAL'],
                ['date' => '2026-03-19', 'name' => 'Hari Suci Nyepi Tahun Baru Saka 1948', 'type' => 'NASIONAL'],
                ['date' => '2026-03-20', 'name' => 'Hari Raya Idul Fitri 1447 H', 'type' => 'NASIONAL'],
                ['date' => '2026-03-21', 'name' => 'Hari Raya Idul Fitri 1447 H', 'type' => 'NASIONAL'],
                ['date' => '2026-04-03', 'name' => 'Wafat Yesus Kristus', 'type' => 'NASIONAL'],
                ['date' => '2026-05-01', 'name' => 'Hari Buruh Internasional', 'type' => 'NASIONAL'],
                ['date' => '2026-05-14', 'name' => 'Kenaikan Yesus Kristus', 'type' => 'NASIONAL'],
                ['date' => '2026-05-27', 'name' => 'Hari Raya Idul Adha 1447 H', 'type' => 'NASIONAL'],
                ['date' => '2026-05-31', 'name' => 'Hari Raya Waisak 2570 BE', 'type' => 'NASIONAL'],
                ['date' => '2026-06-01', 'name' => 'Hari Lahir Pancasila', 'type' => 'NASIONAL'],
                ['date' => '2026-06-16', 'name' => 'Tahun Baru Islam 1448 H', 'type' => 'NASIONAL'],
                ['date' => '2026-08-17', 'name' => 'Hari Kemerdekaan Republik Indonesia', 'type' => 'NASIONAL'],
                ['date' => '2026-08-25', 'name' => 'Maulid Nabi Muhammad SAW', 'type' => 'NASIONAL'],
                ['date' => '2026-12-25', 'name' => 'Hari Raya Natal', 'type' => 'NASIONAL'],
            ],
            2027 => [
                ['date' => '2027-01-01', 'name' => 'Tahun Baru 2027 Masehi', 'type' => 'NASIONAL'],
                ['date' => '2027-01-05', 'name' => 'Isra Mikraj Nabi Muhammad SAW', 'type' => 'NASIONAL'],
                ['date' => '2027-02-06', 'name' => 'Tahun Baru Imlek 2578 Kongzili', 'type' => 'NASIONAL'],
                ['date' => '2027-03-09', 'name' => 'Hari Suci Nyepi Tahun Baru Saka 1949', 'type' => 'NASIONAL'],
                ['date' => '2027-03-10', 'name' => 'Hari Raya Idul Fitri 1448 H', 'type' => 'NASIONAL'],
                ['date' => '2027-03-11', 'name' => 'Hari Raya Idul Fitri 1448 H', 'type' => 'NASIONAL'],
                ['date' => '2027-03-26', 'name' => 'Wafat Yesus Kristus', 'type' => 'NASIONAL'],
                ['date' => '2027-05-01', 'name' => 'Hari Buruh Internasional', 'type' => 'NASIONAL'],
                ['date' => '2027-05-06', 'name' => 'Kenaikan Yesus Kristus', 'type' => 'NASIONAL'],
                ['date' => '2027-05-17', 'name' => 'Hari Raya Idul Adha 1448 H', 'type' => 'NASIONAL'],
                ['date' => '2027-05-20', 'name' => 'Hari Raya Waisak 2571 BE', 'type' => 'NASIONAL'],
                ['date' => '2027-06-01', 'name' => 'Hari Lahir Pancasila', 'type' => 'NASIONAL'],
                ['date' => '2027-06-06', 'name' => 'Tahun Baru Islam 1449 H', 'type' => 'NASIONAL'],
                ['date' => '2027-08-15', 'name' => 'Maulid Nabi Muhammad SAW', 'type' => 'NASIONAL'],
                ['date' => '2027-08-17', 'name' => 'Hari Kemerdekaan Republik Indonesia', 'type' => 'NASIONAL'],
                ['date' => '2027-12-25', 'name' => 'Hari Raya Natal', 'type' => 'NASIONAL'],
            ],
        ];

        return $catalog[$year] ?? [];
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'app_name' => 'nullable|string|max:60',
            'app_slogan' => 'nullable|string|max:120',
            'mobile_api_base_url' => 'nullable|url|max:255',
            'app_logo' => 'nullable|file|mimes:png,jpg,jpeg,webp,svg|max:2048',
            'reset_app_logo' => 'nullable|boolean',
            'work_start_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'work_end_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'break_duration_minutes' => 'nullable|integer|min:0|max:240',
            'daily_work_target_minutes' => 'nullable|integer|min:0|max:960',
            'late_tolerance_minutes' => 'required|integer|min:0|max:120',
            'overtime_tolerance_minutes' => 'required|integer|min:0|max:180',
            'office_name' => 'nullable|string|max:255',
            'office_address' => 'nullable|string|max:500',
            'office_latitude' => 'nullable|numeric|between:-90,90',
            'office_longitude' => 'nullable|numeric|between:-180,180',
            'office_radius_meters' => 'nullable|integer|min:10|max:50000',
            'wfh_monthly_quota_days' => 'nullable|integer|min:0|max:31',
            'wfh_min_lead_days' => 'nullable|integer|min:0|max:30',
            'izin_min_lead_days' => 'nullable|integer|min:0|max:30',
            'cuti_min_lead_days' => 'nullable|integer|min:0|max:60',
            'wfh_enabled' => 'nullable|boolean',
            'wfo_require_geofence' => 'nullable|boolean',
            'intern_require_geofence' => 'nullable|boolean',
            'wfo_require_photo' => 'nullable|boolean',
            'wfh_require_photo' => 'nullable|boolean',
            'face_recognition_enabled' => 'nullable|boolean',
            'face_liveness_required' => 'nullable|boolean',
            'face_match_threshold' => 'nullable|numeric|min:0.50|max:0.95',
            'anti_fake_gps_enabled' => 'nullable|boolean',
            'max_gps_accuracy_meters' => 'nullable|integer|min:20|max:1000',
            'sakit_auto_approve' => 'nullable|boolean',
        ]);

        $booleanPolicyKeys = [
            'wfh_enabled',
            'wfo_require_geofence',
            'intern_require_geofence',
            'wfo_require_photo',
            'wfh_require_photo',
            'face_recognition_enabled',
            'face_liveness_required',
            'anti_fake_gps_enabled',
            'sakit_auto_approve',
        ];
        $excludedKeys = array_merge(['app_logo', 'reset_app_logo', 'mobile_api_base_url'], $booleanPolicyKeys);

        foreach ($validated as $key => $value) {
            if (! in_array($key, $excludedKeys, true) && $value !== null) {
                Setting::updateOrCreate(['key' => $key], ['value' => (string) $value]);
            }
        }

        if ($request->exists('mobile_api_base_url')) {
            $rawApiUrl = rtrim(trim((string) $request->input('mobile_api_base_url', '')), '/');
            if ($rawApiUrl !== '' && ! str_ends_with(strtolower($rawApiUrl), '/api')) {
                $rawApiUrl .= '/api';
            }
            Setting::updateOrCreate(['key' => 'mobile_api_base_url'], ['value' => $rawApiUrl]);
        }

        $policySectionSubmitted = $request->boolean('policy_section_present');
        foreach ($booleanPolicyKeys as $boolKey) {
            if ($policySectionSubmitted || $request->has($boolKey)) {
                Setting::updateOrCreate(
                    ['key' => $boolKey],
                    ['value' => $request->boolean($boolKey) ? '1' : '0']
                );
            }
        }

        if (! empty($validated['reset_app_logo'])) {
            $this->deleteOldBrandLogo();
            Setting::updateOrCreate(['key' => 'app_logo_path'], ['value' => '']);
        }

        if ($request->hasFile('app_logo')) {
            $file = $request->file('app_logo');
            $destinationDir = public_path('uploads/branding');
            if (! is_dir($destinationDir)) {
                mkdir($destinationDir, 0755, true);
            }
            $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
            $filename = 'logo_'.time().'_'.substr(md5(uniqid('', true)), 0, 6).'.'.$ext;

            if ($ext === 'svg') {
                $rawSvg = file_get_contents($file->getRealPath());
                $sanitizedSvg = $this->sanitizeSvg($rawSvg ?: '');
                if ($sanitizedSvg === null) {
                    return back()->withErrors([
                        'app_logo' => 'Berkas SVG tidak valid atau mengandung elemen berbahaya.',
                    ]);
                }
                $this->deleteOldBrandLogo();
                file_put_contents($destinationDir.DIRECTORY_SEPARATOR.$filename, $sanitizedSvg);
            } else {
                $this->deleteOldBrandLogo();
                $file->move($destinationDir, $filename);
            }

            Setting::updateOrCreate(['key' => 'app_logo_path'], ['value' => 'uploads/branding/'.$filename]);
        }

        Setting::clearBrandCache();

        return back()->with('success', 'Pengaturan identitas aplikasi, jam kerja, parameter toleransi, dan titik lokasi GPS kantor berhasil disimpan.');
    }

    private function deleteOldBrandLogo(): void
    {
        $oldPath = Setting::getValue('app_logo_path', '');
        if (! empty($oldPath) && str_starts_with($oldPath, 'uploads/branding/')) {
            $fullPath = public_path($oldPath);
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    private function sanitizeSvg(string $content): ?string
    {
        $trimmed = trim($content);
        if ($trimmed === '') {
            return null;
        }

        $dom = new \DOMDocument;
        $loaded = @$dom->loadXML($trimmed, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if (! $loaded || ! $dom->documentElement || strtolower($dom->documentElement->localName ?? '') !== 'svg') {
            return null;
        }

        $blockedTags = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'audio', 'video'];
        foreach ($blockedTags as $tag) {
            $nodes = [];
            foreach ($dom->getElementsByTagName('*') as $el) {
                if (strtolower($el->localName ?? '') === $tag) {
                    $nodes[] = $el;
                }
            }
            foreach ($nodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        foreach ($dom->getElementsByTagName('*') as $el) {
            $toRemove = [];
            foreach ($el->attributes as $attr) {
                $name = strtolower($attr->nodeName);
                $val = strtolower(trim($attr->nodeValue));
                if (str_starts_with($name, 'on')) {
                    $toRemove[] = $attr->nodeName;
                } elseif (in_array($name, ['href', 'xlink:href', 'src'], true)) {
                    if (str_starts_with($val, 'javascript:') || str_starts_with($val, 'vbscript:') || (str_starts_with($val, 'data:') && ! str_starts_with($val, 'data:image/'))) {
                        $toRemove[] = $attr->nodeName;
                    }
                }
            }
            foreach ($toRemove as $attrName) {
                $el->removeAttribute($attrName);
            }
        }

        $output = $dom->saveXML($dom->documentElement);

        return is_string($output) && $output !== '' ? $output : null;
    }
}
