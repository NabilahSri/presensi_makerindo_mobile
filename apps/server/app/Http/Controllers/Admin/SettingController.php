<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Setting;
use App\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function index(Request $request): View
    {
        $settings = Setting::pluck('value', 'key')->toArray();
        $holidayYear = (int) $request->input('holiday_year', now()->year);

        $holidays = Holiday::whereYear('date', $holidayYear)
            ->orderBy('date', 'asc')
            ->paginate(10, ['*'], 'holiday_page')
            ->withQueryString();

        $attendanceService = app(AttendanceService::class);
        $workSchedule = $attendanceService->getWorkScheduleSettings();
        $policy = $attendanceService->getAttendancePolicySettings();

        return view('admin.settings.index', [
            'appName' => ! empty($settings['app_name']) ? $settings['app_name'] : 'Presensi Makerindo',
            'appSlogan' => ! empty($settings['app_slogan']) ? $settings['app_slogan'] : 'Sistem Presensi GPS & Foto Makerindo',
            'appLogoPath' => ! empty($settings['app_logo_path']) ? $settings['app_logo_path'] : null,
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
        $holiday->delete();

        return back()->with('success', "Hari libur '{$name}' berhasil dihapus dari kalender kerja.");
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'app_name' => 'nullable|string|max:60',
            'app_slogan' => 'nullable|string|max:120',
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
            'sakit_auto_approve' => 'nullable|boolean',
        ]);

        $booleanPolicyKeys = [
            'wfh_enabled',
            'wfo_require_geofence',
            'intern_require_geofence',
            'wfo_require_photo',
            'wfh_require_photo',
            'sakit_auto_approve',
        ];
        $excludedKeys = array_merge(['app_logo', 'reset_app_logo'], $booleanPolicyKeys);

        foreach ($validated as $key => $value) {
            if (! in_array($key, $excludedKeys, true) && $value !== null) {
                Setting::updateOrCreate(['key' => $key], ['value' => (string) $value]);
            }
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
