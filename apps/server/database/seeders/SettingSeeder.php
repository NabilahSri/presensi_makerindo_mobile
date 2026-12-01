<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Setting::firstOrCreate(['key' => 'app_name'], ['value' => 'Presensi Makerindo']);
        Setting::firstOrCreate(['key' => 'app_slogan'], ['value' => 'Sistem Presensi GPS & Foto Makerindo']);
        Setting::firstOrCreate(['key' => 'app_logo_path'], ['value' => '']);
        Setting::firstOrCreate(['key' => 'work_start_time'], ['value' => '08:00']);
        Setting::firstOrCreate(['key' => 'work_end_time'], ['value' => '17:00']);
        Setting::firstOrCreate(['key' => 'break_duration_minutes'], ['value' => '60']);
        Setting::firstOrCreate(['key' => 'daily_work_target_minutes'], ['value' => '0']);
        Setting::firstOrCreate(['key' => 'late_tolerance_minutes'], ['value' => '15']);
        Setting::firstOrCreate(['key' => 'overtime_tolerance_minutes'], ['value' => '30']);
        Setting::firstOrCreate(['key' => 'wfh_enabled'], ['value' => '1']);
        Setting::firstOrCreate(['key' => 'wfh_monthly_quota_days'], ['value' => '0']);
        Setting::firstOrCreate(['key' => 'wfo_require_geofence'], ['value' => '1']);
        Setting::firstOrCreate(['key' => 'intern_require_geofence'], ['value' => '0']);
        Setting::firstOrCreate(['key' => 'wfo_require_photo'], ['value' => '1']);
        Setting::firstOrCreate(['key' => 'wfh_require_photo'], ['value' => '1']);
        Setting::firstOrCreate(['key' => 'wfh_min_lead_days'], ['value' => '1']);
        Setting::firstOrCreate(['key' => 'izin_min_lead_days'], ['value' => '1']);
        Setting::firstOrCreate(['key' => 'cuti_min_lead_days'], ['value' => '7']);
        Setting::firstOrCreate(['key' => 'sakit_auto_approve'], ['value' => '1']);
        Setting::firstOrCreate(['key' => 'office_name'], ['value' => 'Kantor PT Makerindo Prima Solusi']);
        Setting::firstOrCreate(['key' => 'office_address'], ['value' => 'Kantor PT Makerindo Prima Solusi, Bandung']);
        Setting::firstOrCreate(['key' => 'office_latitude'], ['value' => '-6.20880000']);
        Setting::firstOrCreate(['key' => 'office_longitude'], ['value' => '106.84560000']);
        Setting::firstOrCreate(['key' => 'office_radius_meters'], ['value' => '100']);
    }
}
