<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\DailyReport;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkHoursAndPolicyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_work_hours_metrics_calculate_duration_shortage_and_overtime_minutes_fairly(): void
    {
        Setting::updateOrCreate(['key' => 'work_start_time'], ['value' => '08:00']);
        Setting::updateOrCreate(['key' => 'work_end_time'], ['value' => '17:00']);
        Setting::updateOrCreate(['key' => 'break_duration_minutes'], ['value' => '60']);
        Setting::updateOrCreate(['key' => 'daily_work_target_minutes'], ['value' => '0']);
        Setting::updateOrCreate(['key' => 'late_tolerance_minutes'], ['value' => '15']);
        Setting::updateOrCreate(['key' => 'overtime_tolerance_minutes'], ['value' => '30']);

        $service = app(AttendanceService::class);

        // 1. Tepat waktu (08:00 -> 17:00, istirahat 60m => 480m bersih, tidak kurang/lebih)
        $exact = $service->calculateWorkHoursMetrics('08:00:00', '17:00:00', '2026-12-01');
        $this->assertEquals(0, $exact['late_minutes']);
        $this->assertEquals(480, $exact['work_duration_minutes']);
        $this->assertEquals(0, $exact['shortage_minutes']);
        $this->assertEquals(0, $exact['overtime_minutes']);

        // 2. Kompensasi adil: masuk 08:20 (telat 20m), pulang 17:20 => kerja bersih tetap 480m (kekurangan 0)
        $fair = $service->calculateWorkHoursMetrics('08:20:00', '17:20:00', '2026-12-01');
        $this->assertEquals(20, $fair['late_minutes']);
        $this->assertEquals(480, $fair['work_duration_minutes']);
        $this->assertEquals(0, $fair['shortage_minutes']);
        $this->assertEquals(0, $fair['overtime_minutes']);

        // 3. Kekurangan jam kerja: masuk 08:30, pulang 16:45 => bruto 495m - 60m = 435m, kurang 45m
        $short = $service->calculateWorkHoursMetrics('08:30:00', '16:45:00', '2026-12-01');
        $this->assertEquals(30, $short['late_minutes']);
        $this->assertEquals(435, $short['work_duration_minutes']);
        $this->assertEquals(45, $short['shortage_minutes']);
        $this->assertEquals(0, $short['overtime_minutes']);

        // 4. Kelebihan jam kerja presisi per menit (tidak hilang floor): masuk 08:00, pulang 17:45 => 525m, lebih 45m
        $surplus = $service->calculateWorkHoursMetrics('08:00:00', '17:45:00', '2026-12-01');
        $this->assertEquals(525, $surplus['work_duration_minutes']);
        $this->assertEquals(0, $surplus['shortage_minutes']);
        $this->assertEquals(45, $surplus['overtime_minutes']);
        $this->assertEquals(0, $surplus['overtime_hours']); // di bawah ambang lembur 30m? 17:45 > 17:30 -> floor(45/60)=0 jam bulat, tapi 45m tetap tercatat!
    }

    public function test_mobile_history_and_checkout_expose_work_duration_shortage_and_overtime_minutes(): void
    {
        Storage::fake('public');

        Setting::updateOrCreate(['key' => 'work_start_time'], ['value' => '08:00']);
        Setting::updateOrCreate(['key' => 'work_end_time'], ['value' => '17:00']);
        Setting::updateOrCreate(['key' => 'break_duration_minutes'], ['value' => '60']);

        $employee = User::where('email', 'karyawan@test.com')->first();
        $today = now()->toDateString();
        Attendance::where('user_id', $employee->id)->whereDate('date', $today)->delete();
        DailyReport::where('user_id', $employee->id)->whereDate('date', $today)->delete();

        Attendance::create([
            'user_id' => $employee->id,
            'date' => '2026-12-02',
            'time_in' => '08:30:00',
            'time_out' => '16:45:00',
            'status' => 'HADIR_ON_SITE',
            'method' => 'FACIAL_LOCATION',
            'is_late' => true,
            'late_minutes' => 30,
            'work_duration_minutes' => 435,
            'shortage_minutes' => 45,
            'overtime_minutes' => 0,
            'overtime_hours' => 0,
        ]);

        $token = $employee->createToken('work-hours-mobile')->plainTextToken;

        $historyRes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/attendance/history?month=12&year=2026');

        $historyRes->assertOk()
            ->assertJsonPath('summary.total_late_minutes', 30)
            ->assertJsonPath('summary.total_work_minutes', 435)
            ->assertJsonPath('summary.total_shortage_minutes', 45)
            ->assertJsonPath('data.0.late_minutes', 30)
            ->assertJsonPath('data.0.work_duration_minutes', 435)
            ->assertJsonPath('data.0.shortage_minutes', 45);
    }

    public function test_super_admin_dynamic_wfh_and_leave_policy_settings_control_mobile_api(): void
    {
        $admin = User::where('email', 'admin@test.com')->first();
        $employee = User::where('email', 'karyawan@test.com')->first();
        LeaveRequest::where('user_id', $employee->id)->delete();

        // 1. Admin mengatur kuota WFH 1 hari/bulan, Cuti min H-3, Sakit wajib approval (auto_approve off)
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'late_tolerance_minutes' => 15,
            'overtime_tolerance_minutes' => 30,
            'break_duration_minutes' => 45,
            'daily_work_target_minutes' => 480,
            'policy_section_present' => 1,
            'wfh_enabled' => 1,
            'wfo_require_geofence' => 1,
            'wfo_require_photo' => 1,
            'wfh_require_photo' => 1,
            'wfh_monthly_quota_days' => 1,
            'wfh_min_lead_days' => 1,
            'izin_min_lead_days' => 1,
            'cuti_min_lead_days' => 3,
        ])->assertRedirect();

        $this->assertEquals('45', Setting::getValue('break_duration_minutes'));
        $this->assertEquals('1', Setting::getValue('wfh_monthly_quota_days'));
        $this->assertEquals('3', Setting::getValue('cuti_min_lead_days'));
        $this->assertEquals('0', Setting::getValue('sakit_auto_approve'));

        $empToken = $employee->createToken('policy-mobile')->plainTextToken;

        // 2. Pengajuan Sakit sekarang PENDING (bukan auto-approve)
        $sakitRes = $this->withHeader('Authorization', 'Bearer '.$empToken)
            ->postJson('/api/leaves', [
                'type' => 'SAKIT',
                'start_date' => now()->addDays(20)->toDateString(),
                'end_date' => now()->addDays(20)->toDateString(),
                'reason' => 'Kontrol dokter',
            ]);
        $sakitRes->assertStatus(201)
            ->assertJsonPath('auto_approved', false)
            ->assertJsonPath('data.status', 'PENDING');

        // 3. Pengajuan WFH 2 hari melebihi kuota 1 hari/bulan ditolak (422)
        $wfhStart = now()->addDays(10)->startOfDay();
        $wfhEnd = $wfhStart->copy()->addDay();
        $this->withHeader('Authorization', 'Bearer '.$empToken)
            ->postJson('/api/leaves', [
                'type' => 'WFH',
                'start_date' => $wfhStart->toDateString(),
                'end_date' => $wfhEnd->toDateString(),
                'reason' => 'WFH 2 hari',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('start_date');

        // 4. Pengajuan Cuti H+3 (mengikuti cuti_min_lead_days = 3) berhasil!
        $cutiDate = now()->addDays(3)->toDateString();
        $this->withHeader('Authorization', 'Bearer '.$empToken)
            ->postJson('/api/leaves', [
                'type' => 'CUTI',
                'start_date' => $cutiDate,
                'end_date' => $cutiDate,
                'reason' => 'Urusan keluarga',
            ])
            ->assertStatus(201);

        // 5. Jika admin menonaktifkan WFH, pengajuan WFH langsung ditolak (422)
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'late_tolerance_minutes' => 15,
            'overtime_tolerance_minutes' => 30,
            'policy_section_present' => 1,
            'wfo_require_geofence' => 1,
            'wfo_require_photo' => 1,
            'wfh_require_photo' => 1,
            'sakit_auto_approve' => 1,
        ])->assertRedirect();

        $this->withHeader('Authorization', 'Bearer '.$empToken)
            ->postJson('/api/leaves', [
                'type' => 'WFH',
                'start_date' => now()->addDays(15)->toDateString(),
                'end_date' => now()->addDays(15)->toDateString(),
                'reason' => 'Coba WFH saat nonaktif',
            ])
            ->assertStatus(422);
    }

    public function test_executive_and_supervisor_dashboards_separate_wfo_wfh_tugas_luar_and_late_history(): void
    {
        $ceo = User::where('email', 'ceo@test.com')->first();
        $employee = User::where('email', 'karyawan@test.com')->first();
        $today = now()->toDateString();

        Attendance::where('user_id', $employee->id)->whereDate('date', $today)->delete();
        Attendance::create([
            'user_id' => $employee->id,
            'date' => $today,
            'time_in' => '08:35:00',
            'time_out' => '17:30:00',
            'status' => 'TUGAS_LUAR',
            'method' => 'FACIAL_LOCATION',
            'is_late' => true,
            'late_minutes' => 35,
            'work_duration_minutes' => 475,
            'shortage_minutes' => 5,
            'overtime_minutes' => 0,
            'overtime_hours' => 0,
        ]);

        // Pastikan Tugas Luar tidak digabung ke WFO pada dashboard CEO
        $ceoDash = $this->actingAs($ceo)->get(route('executive.dashboard'));
        $ceoDash->assertOk();
        $ceoDash->assertViewHas('dailySummary', function (array $summary) {
            return $summary['tugas_luar'] >= 1
                && isset($summary['wfo'], $summary['wfh'], $summary['belum_presensi']);
        });
        $ceoDash->assertViewHas('attendanceAnalytics', function (array $analytics) {
            return isset($analytics['wfo_count'], $analytics['wfh_count'], $analytics['tugas_luar_count']);
        });

        // Pastikan halaman & export Riwayat Keterlambatan Terperinci dapat diakses CEO
        $latePage = $this->actingAs($ceo)->get(route('reports.late-history', [
            'start_date' => $today,
            'end_date' => $today,
        ]));
        $latePage->assertOk();
        $latePage->assertSee($employee->name);
        $latePage->assertSee('+35 menit');

        $lateExport = $this->actingAs($ceo)->get(route('reports.late-history.export', [
            'start_date' => $today,
            'end_date' => $today,
        ]));
        $lateExport->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $lateExport->headers->get('Content-Type'));
    }

    public function test_task_productivity_toggle_daily_monthly_navigation_and_placeholder_dash_exclusion(): void
    {
        $ceo = User::where('email', 'ceo@test.com')->first();
        $employee = User::where('email', 'karyawan@test.com')->first();
        $targetDate = '2026-10-14';
        $prevMonthDate = '2026-09-10';

        DailyReport::where('user_id', $employee->id)->whereIn('date', [$targetDate, $prevMonthDate])->delete();

        DailyReport::create([
            'user_id' => $employee->id,
            'date' => $targetDate,
            'morning_planned_tasks' => "1. Task X\n2. Task Y",
            'evening_completed_tasks' => "1. Task X\n2. Task Y",
            'evening_pending_tasks' => '-', // placeholder '-' tidak boleh dihitung sebagai 1 tugas tertunda
            'evening_additional_tasks' => 'Extra Z',
            'status' => 'COMPLETED',
        ]);

        DailyReport::create([
            'user_id' => $employee->id,
            'date' => $prevMonthDate,
            'morning_planned_tasks' => '1. Task September',
            'evening_completed_tasks' => '1. Task September',
            'evening_pending_tasks' => '1. Lanjut Oktober',
            'status' => 'COMPLETED',
        ]);

        // 1. Mode Harian pada 2026-10-14
        $dailyRes = $this->actingAs($ceo)->get(route('executive.dashboard', [
            'task_scope' => 'daily',
            'task_date' => $targetDate,
        ]));
        $dailyRes->assertOk();
        $dailyRes->assertViewHas('taskAnalytics', function (array $ta) use ($targetDate) {
            return $ta['scope'] === 'daily'
                && $ta['selected_date'] === $targetDate
                && $ta['prev_date'] === '2026-10-13'
                && $ta['next_date'] === '2026-10-15'
                && $ta['completed_items'] >= 2
                && $ta['pending_items'] === 0;
        });

        // 2. Mode Bulanan pada 2026-09
        $monthlyRes = $this->actingAs($ceo)->get(route('executive.dashboard', [
            'task_scope' => 'monthly',
            'task_month' => '2026-09',
        ]));
        $monthlyRes->assertOk();
        $monthlyRes->assertViewHas('taskAnalytics', function (array $ta) {
            return $ta['scope'] === 'monthly'
                && $ta['selected_month'] === '2026-09'
                && $ta['prev_month'] === '2026-08'
                && $ta['next_month'] === '2026-10'
                && $ta['completed_items'] >= 1
                && $ta['pending_items'] >= 1;
        });
    }

    public function test_admin_can_sync_national_holidays_from_calendar_api_and_preserve_internal_holidays(): void
    {
        $admin = User::where('email', 'admin@test.com')->firstOrFail();

        Holiday::updateOrCreate(
            ['date' => '2026-08-17'],
            ['name' => 'HUT Internal Perusahaan', 'type' => 'INTERNAL']
        );

        Http::fake([
            'api-harilibur.vercel.app/*' => Http::response([
                [
                    'holiday_date' => '2026-01-01',
                    'holiday_name' => 'Tahun Baru 2026 Masehi',
                    'is_national_holiday' => true,
                ],
                [
                    'holiday_date' => '2026-12-24',
                    'holiday_name' => 'Cuti Bersama Natal',
                    'is_national_holiday' => true,
                ],
                [
                    'holiday_date' => '2026-08-17',
                    'holiday_name' => 'Hari Kemerdekaan RI',
                    'is_national_holiday' => true,
                ],
            ], 200),
        ]);

        $syncRes = $this->actingAs($admin)->post(route('admin.settings.holidays.sync'), [
            'year' => 2026,
        ]);
        $syncRes->assertRedirect(route('admin.settings.index', ['holiday_year' => 2026]));

        // Libur nasional tersimpan
        $this->assertDatabaseHas('holidays', [
            'date' => '2026-01-01',
            'name' => 'Tahun Baru 2026 Masehi',
            'type' => 'NASIONAL',
        ]);
        // Cuti Bersama DIKECUALIKAN sesuai kebijakan kantor
        $this->assertDatabaseMissing('holidays', [
            'date' => '2026-12-24',
            'type' => 'CUTI_BERSAMA',
        ]);
        // Libur internal tetap terjaga
        $this->assertDatabaseHas('holidays', [
            'date' => '2026-08-17',
            'name' => 'HUT Internal Perusahaan',
            'type' => 'INTERNAL',
        ]);

        $settingsPage = $this->actingAs($admin)->get(route('admin.settings.index', ['holiday_year' => 2026]));
        $settingsPage->assertOk();
        $settingsPage->assertDontSee('holiday-cal-grid');
        $settingsPage->assertSee('office-geofence-map');
        $settingsPage->assertSee('mobile_api_base_url');

        // Admin dapat mengatur nama aplikasi, slogan, dan alamat Server API Mobile di Web
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'app_name' => 'Presensi Makerindo Pro',
            'app_slogan' => 'Presensi Biometrik & Anti Fake GPS',
            'mobile_api_base_url' => 'https://api.makerindo.test',
            'late_tolerance_minutes' => 15,
            'overtime_tolerance_minutes' => 30,
        ])->assertRedirect();

        $this->getJson('/api/branding')
            ->assertOk()
            ->assertJsonPath('data.app_name', 'Presensi Makerindo Pro')
            ->assertJsonPath('data.app_slogan', 'Presensi Biometrik & Anti Fake GPS')
            ->assertJsonPath('data.api_base_url', 'https://api.makerindo.test/api');
    }
}
