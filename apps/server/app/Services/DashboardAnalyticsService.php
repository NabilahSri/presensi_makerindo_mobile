<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\DailyReport;
use App\Models\EmployeeSanction;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;

class DashboardAnalyticsService
{
    public function __construct(protected AttendanceService $attendanceService) {}

    /**
     * Susun metrik analitik terpusat untuk Dashboard Atasan dan CEO.
     */
    public function buildOverview(
        int $perPage = 10,
        string $taskScope = 'daily',
        ?string $taskDate = null,
        ?string $taskMonth = null
    ): array {
        $today = now()->toDateString();
        $currentMonth = (int) now()->month;
        $currentYear = (int) now()->year;

        // 1. TREN KEHADIRAN & KEDISIPLINAN 6 BULAN TERAKHIR (WFO, WFH, TUGAS LUAR & KETIDAKHADIRAN TERPISAH)
        $attendanceTrend = [];
        $maxMonthlyTotal = 1;

        for ($i = 5; $i >= 0; $i--) {
            $datePoint = Carbon::create($currentYear, $currentMonth, 1)->subMonths($i);
            $m = (int) $datePoint->month;
            $y = (int) $datePoint->year;

            $periodAtt = Attendance::whereMonth('date', $m)
                ->whereYear('date', $y)
                ->get();

            $wfo = $periodAtt->where('status', 'HADIR_ON_SITE')->count();
            $wfh = $periodAtt->where('status', 'WFA')->count();
            $tugasLuar = $periodAtt->where('status', 'TUGAS_LUAR')->count();
            $cuti = $periodAtt->where('status', 'CUTI')->count();
            $sakit = $periodAtt->where('status', 'SAKIT')->count();
            $izin = $periodAtt->where('status', 'IZIN')->count();
            $alpha = $periodAtt->where('status', 'ALPHA')->count();
            $absence = $cuti + $sakit + $izin + $alpha;
            $late = $periodAtt->where('is_late', true)->count();
            $present = $wfo + $wfh + $tugasLuar;
            $total = $periodAtt->count();

            if ($total > $maxMonthlyTotal) {
                $maxMonthlyTotal = $total;
            }

            $attendanceTrend[] = [
                'label' => $datePoint->translatedFormat('M Y'),
                'month' => $m,
                'year' => $y,
                'total' => $total,
                'wfo' => $wfo,
                'wfh' => $wfh,
                'tugas_luar' => $tugasLuar,
                'onsite' => $wfo,
                'wfa' => $wfh,
                'cuti' => $cuti,
                'sakit' => $sakit,
                'izin' => $izin,
                'alpha' => $alpha,
                'absence' => $absence,
                'late' => $late,
                'discipline_pct' => $present > 0 ? round((($present - $late) / $present) * 100, 1) : 100.0,
            ];
        }

        // 2. ANALITIK KEDISIPLINAN & TINGKAT KEHADIRAN KESELURUHAN
        $agg = Attendance::selectRaw("
            COUNT(*) as total_records,
            SUM(CASE WHEN status = 'HADIR_ON_SITE' THEN 1 ELSE 0 END) as wfo_count,
            SUM(CASE WHEN status = 'WFA' THEN 1 ELSE 0 END) as wfh_count,
            SUM(CASE WHEN status = 'TUGAS_LUAR' THEN 1 ELSE 0 END) as tugas_luar_count,
            SUM(CASE WHEN status IN ('CUTI', 'SAKIT', 'IZIN', 'ALPHA') THEN 1 ELSE 0 END) as absence_count,
            SUM(CASE WHEN is_late = 1 THEN 1 ELSE 0 END) as late_count
        ")->first();

        $totalRawRecords = (int) ($agg->total_records ?? 0);
        $totalAttendanceRecords = max(1, $totalRawRecords);
        $wfoCount = (int) ($agg->wfo_count ?? 0);
        $wfhCount = (int) ($agg->wfh_count ?? 0);
        $tugasLuarCount = (int) ($agg->tugas_luar_count ?? 0);
        $sakitIzinAlphaCount = (int) ($agg->absence_count ?? 0);
        $lateCount = (int) ($agg->late_count ?? 0);
        $presentCount = max(1, $wfoCount + $wfhCount + $tugasLuarCount);

        $attendanceAnalytics = [
            'total_records' => $totalRawRecords,
            'wfo_count' => $wfoCount,
            'wfo_pct' => $totalRawRecords > 0 ? round(($wfoCount / $totalAttendanceRecords) * 100, 1) : 0,
            'wfh_count' => $wfhCount,
            'wfh_pct' => $totalRawRecords > 0 ? round(($wfhCount / $totalAttendanceRecords) * 100, 1) : 0,
            'tugas_luar_count' => $tugasLuarCount,
            'tugas_luar_pct' => $totalRawRecords > 0 ? round(($tugasLuarCount / $totalAttendanceRecords) * 100, 1) : 0,
            'onsite_count' => $wfoCount,
            'onsite_pct' => $totalRawRecords > 0 ? round(($wfoCount / $totalAttendanceRecords) * 100, 1) : 0,
            'wfa_count' => $wfhCount,
            'wfa_pct' => $totalRawRecords > 0 ? round(($wfhCount / $totalAttendanceRecords) * 100, 1) : 0,
            'absence_count' => $sakitIzinAlphaCount,
            'absence_pct' => $totalRawRecords > 0 ? round(($sakitIzinAlphaCount / $totalAttendanceRecords) * 100, 1) : 0,
            'late_count' => $lateCount,
            'discipline_pct' => ($wfoCount + $wfhCount + $tugasLuarCount) > 0
                ? round((($presentCount - $lateCount) / $presentCount) * 100, 1)
                : 100,
            'late_pct' => ($wfoCount + $wfhCount + $tugasLuarCount) > 0
                ? round(($lateCount / $presentCount) * 100, 1)
                : 0,
            'active_sanctions_count' => EmployeeSanction::where('status', 'ACTIVE')->count(),
            'active_sp_count' => EmployeeSanction::where('status', 'ACTIVE')->whereIn('level', ['SP1', 'SP2', 'SP3'])->count(),
        ];

        // 3. EVALUASI PRODUKTIVITAS & TUGAS HARIAN (HARIAN / BULANAN + NAVIGASI TANGGAL/BULAN)
        $obligatedUserIds = User::whereDoesntHave('roles', function ($q) {
            $q->where('is_attendance_required', false);
        })->pluck('id');
        $obligatedEmployeesCount = $obligatedUserIds->count();

        $normalizedScope = $taskScope === 'monthly' ? 'monthly' : 'daily';

        try {
            $selectedDateCarbon = $taskDate ? Carbon::parse($taskDate)->startOfDay() : Carbon::parse($today)->startOfDay();
        } catch (\Throwable) {
            $selectedDateCarbon = Carbon::parse($today)->startOfDay();
        }

        try {
            $selectedMonthCarbon = $taskMonth
                ? Carbon::createFromFormat('Y-m', $taskMonth)->startOfMonth()
                : Carbon::create($currentYear, $currentMonth, 1)->startOfMonth();
        } catch (\Throwable) {
            $selectedMonthCarbon = Carbon::create($currentYear, $currentMonth, 1)->startOfMonth();
        }

        $selectedDateStr = $selectedDateCarbon->toDateString();
        $selectedMonthStr = $selectedMonthCarbon->format('Y-m');

        if ($normalizedScope === 'monthly') {
            $scopedReports = DailyReport::whereMonth('date', $selectedMonthCarbon->month)
                ->whereYear('date', $selectedMonthCarbon->year)
                ->get();
            $periodLabel = $selectedMonthCarbon->translatedFormat('F Y');
            $submittedCount = $scopedReports->count();
            $completedReportsCount = $scopedReports->where('status', 'COMPLETED')->count();
            $pendingOrUnreportedCount = max(0, $submittedCount - $completedReportsCount);
            $detailUrl = route('reports.daily-tasks');
            $exportUrl = route('reports.daily-tasks.export');
        } else {
            $scopedReports = DailyReport::whereDate('date', $selectedDateStr)->get();
            $periodLabel = $selectedDateCarbon->translatedFormat('d M Y');
            $submittedCount = $scopedReports->pluck('user_id')->unique()->count();
            $completedReportsCount = $scopedReports->where('status', 'COMPLETED')->pluck('user_id')->unique()->count();
            $pendingOrUnreportedCount = max(0, $obligatedEmployeesCount - $submittedCount);
            $detailUrl = route('reports.daily-tasks', ['date' => $selectedDateStr]);
            $exportUrl = route('reports.daily-tasks.export', ['date' => $selectedDateStr]);
        }

        $completedTaskItems = 0;
        $pendingTaskItems = 0;
        $additionalTaskItems = 0;

        foreach ($scopedReports as $dr) {
            $completedTaskItems += $this->countTaskItems($dr->evening_completed_tasks);
            $pendingTaskItems += $this->countTaskItems($dr->evening_pending_tasks);
            $additionalTaskItems += $this->countTaskItems($dr->evening_additional_tasks);
        }

        $totalTrackedTasks = max(1, $completedTaskItems + $pendingTaskItems);
        $taskCompletionPct = ($completedTaskItems + $pendingTaskItems) > 0
            ? round(($completedTaskItems / $totalTrackedTasks) * 100, 1)
            : 0;

        $taskAnalytics = [
            'scope' => $normalizedScope,
            'period_label' => $periodLabel,
            'selected_date' => $selectedDateStr,
            'prev_date' => $selectedDateCarbon->copy()->subDay()->toDateString(),
            'next_date' => $selectedDateCarbon->copy()->addDay()->toDateString(),
            'is_today_selected' => $selectedDateStr === $today,
            'selected_month' => $selectedMonthStr,
            'prev_month' => $selectedMonthCarbon->copy()->subMonth()->format('Y-m'),
            'next_month' => $selectedMonthCarbon->copy()->addMonth()->format('Y-m'),
            'is_current_month_selected' => $selectedMonthStr === now()->format('Y-m'),
            'obligated_staff' => $obligatedEmployeesCount,
            'today_submitted' => $submittedCount,
            'today_completed_reports' => $completedReportsCount,
            'submitted_count' => $submittedCount,
            'completed_reports_count' => $completedReportsCount,
            'pending_or_unreported_count' => $pendingOrUnreportedCount,
            'completed_items' => $completedTaskItems,
            'pending_items' => $pendingTaskItems,
            'additional_items' => $additionalTaskItems,
            'completion_rate_pct' => $taskCompletionPct,
            'detail_url' => $detailUrl,
            'export_url' => $exportUrl,
        ];

        // 4. RINGKASAN KEHADIRAN HARIAN (TERKELOMPOK & TERPISAH WFO vs WFH vs TUGAS LUAR vs KETIDAKHADIRAN)
        $todayRecords = Attendance::whereDate('date', $today)->get();
        $todayWfo = $todayRecords->where('status', 'HADIR_ON_SITE')->count();
        $todayWfh = $todayRecords->where('status', 'WFA')->count();
        $todayTugasLuar = $todayRecords->where('status', 'TUGAS_LUAR')->count();
        $todayCuti = $todayRecords->where('status', 'CUTI')->count();
        $todaySakit = $todayRecords->where('status', 'SAKIT')->count();
        $todayIzin = $todayRecords->where('status', 'IZIN')->count();
        $todayAlpha = $todayRecords->where('status', 'ALPHA')->count();
        $todayLate = $todayRecords->where('is_late', true)->count();

        $recordedUserIdsToday = $todayRecords->whereIn('user_id', $obligatedUserIds)->pluck('user_id')->unique();
        $recordedObligatedToday = $recordedUserIdsToday->count();
        $todayNotCheckedIn = max(0, $obligatedEmployeesCount - $recordedObligatedToday);
        $notCheckedInNames = User::whereIn('id', $obligatedUserIds->diff($recordedUserIdsToday))
            ->orderBy('name')
            ->pluck('name')
            ->values()
            ->all();

        $dailySummary = [
            'date' => $today,
            'obligated_staff' => $obligatedEmployeesCount,
            'wfo' => $todayWfo,
            'wfh' => $todayWfh,
            'tugas_luar' => $todayTugasLuar,
            'total_hadir' => $todayWfo + $todayWfh + $todayTugasLuar,
            'cuti' => $todayCuti,
            'sakit' => $todaySakit,
            'izin' => $todayIzin,
            'alpha' => $todayAlpha,
            'total_tidak_hadir' => $todayCuti + $todaySakit + $todayIzin + $todayAlpha,
            'belum_presensi' => $todayNotCheckedIn,
            'not_checked_in_names' => $notCheckedInNames,
            'late_today' => $todayLate,
        ];

        $stats = [
            'total_employees' => User::count(),
            'obligated_employees' => $obligatedEmployeesCount,
            'kartap_count' => User::where('employment_type', 'KARTAP')->count(),
            'pkwt_count' => User::where('employment_type', 'PKWT')->count(),
            'intern_count' => User::where('employment_type', 'INTERN')->count(),
            'today_onsite' => $todayWfo,
            'today_wfa' => $todayWfh,
            'today_tugas_luar' => $todayTugasLuar,
            'today_present_total' => $todayWfo + $todayWfh + $todayTugasLuar,
            'today_leave' => $todayCuti + $todaySakit + $todayIzin,
            'today_alpha' => $todayAlpha,
            'today_not_checked_in' => $todayNotCheckedIn,
            'today_late' => $todayLate,
            'pending_leaves' => LeaveRequest::where('status', 'PENDING')->count(),
            'total_month_overtime_hours' => (int) Attendance::whereMonth('date', $currentMonth)->whereYear('date', $currentYear)->sum('overtime_hours'),
        ];

        $recentAttendances = Attendance::with('user')
            ->whereDate('date', $today)
            ->orderBy('time_in', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        $recentAttendances->getCollection()->transform(function (Attendance $att) {
            $att->setAttribute('computed_metrics', $this->attendanceService->resolveWorkMetrics($att));

            return $att;
        });

        // 5. RIWAYAT KETERLAMBATAN TERPERINCI TERBARU (UNTUK PANEL DASHBOARD)
        $recentLateAttendances = Attendance::with('user')
            ->where('is_late', true)
            ->orderBy('date', 'desc')
            ->orderBy('time_in', 'desc')
            ->limit(10)
            ->get()
            ->map(function (Attendance $att) {
                $att->setAttribute('computed_metrics', $this->attendanceService->resolveWorkMetrics($att));

                return $att;
            });

        return compact(
            'stats',
            'dailySummary',
            'attendanceTrend',
            'maxMonthlyTotal',
            'attendanceAnalytics',
            'taskAnalytics',
            'recentAttendances',
            'recentLateAttendances'
        );
    }

    /**
     * Hitung jumlah butir tugas aktual dari teks multi-baris, abaikan placeholder kosong seperti "-" atau "nihil".
     */
    private function countTaskItems(?string $rawText): int
    {
        if (empty($rawText)) {
            return 0;
        }

        $placeholders = [
            '-',
            '--',
            '---',
            '—',
            'nihil',
            'none',
            'tidak ada',
            'tidak ada task yang diselesaikan',
            'tidak ada tugas tertunda',
        ];

        $count = 0;
        foreach (preg_split('/\r?\n/', $rawText) as $line) {
            $clean = trim((string) $line);
            if ($clean === '') {
                continue;
            }
            $normalized = mb_strtolower($clean);
            if (in_array($normalized, $placeholders, true)) {
                continue;
            }
            $count++;
        }

        return $count;
    }
}
