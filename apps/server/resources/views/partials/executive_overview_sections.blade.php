        <!-- 4 Kartu Metrik Utama -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- 1. Total Tenaga Kerja -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between text-slate-500 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Total Tenaga Kerja</span>
                    </div>
                    <div class="text-3xl font-extrabold text-slate-900 font-mono">{{ $stats['total_employees'] }}</div>
                </div>
                <div class="pt-3 mt-3 border-t border-slate-100 flex items-center gap-1.5 text-xs font-mono flex-wrap">
                    <span class="text-emerald-800 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">{{ $stats['kartap_count'] }} Kartap</span>
                    <span class="text-amber-900 font-bold bg-amber-50 px-2 py-0.5 rounded border border-amber-200">{{ $stats['pkwt_count'] }} PKWT</span>
                    <span class="text-sky-900 font-bold bg-sky-50 px-2 py-0.5 rounded border border-sky-200">{{ $stats['intern_count'] }} Magang</span>
                </div>
            </div>

            <!-- 2. Kehadiran Hari Ini (WFO & WFH Terpisah) -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between text-slate-500 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Hadir Hari Ini</span>
                    </div>
                    <div class="text-3xl font-extrabold text-slate-900 font-mono">
                        {{ $stats['today_present_total'] }} <span class="text-sm font-normal text-slate-400">/ {{ $stats['obligated_employees'] }}</span>
                    </div>
                </div>
                <div class="pt-3 mt-3 border-t border-slate-100 text-xs text-slate-600 flex items-center justify-between gap-2 flex-wrap">
                    <span class="text-emerald-700 font-semibold">WFO: <strong class="font-mono">{{ $stats['today_onsite'] }}</strong></span>
                    <span class="text-sky-700 font-semibold">WFH: <strong class="font-mono">{{ $stats['today_wfa'] }}</strong></span>
                    <span class="text-indigo-700 font-semibold">Tugas Luar: <strong class="font-mono">{{ $stats['today_tugas_luar'] }}</strong></span>
                </div>
            </div>

            <!-- 3. Tingkat Kedisiplinan Waktu -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between text-slate-500 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Kedisiplinan Tepat Waktu</span>
                    </div>
                    <div class="text-3xl font-extrabold text-emerald-700 font-mono">
                        {{ $attendanceAnalytics['discipline_pct'] ?? 100 }}%
                    </div>
                </div>
                <div class="pt-3 mt-3 border-t border-slate-100 text-xs text-slate-600 flex items-center justify-between">
                    <span>Terlambat: <strong class="text-rose-700 font-mono">{{ $attendanceAnalytics['late_pct'] ?? 0 }}%</strong></span>
                    <span class="font-mono text-slate-500">({{ $attendanceAnalytics['late_count'] ?? 0 }} log)</span>
                </div>
            </div>

            <!-- 4. Rasio Penyelesaian Tugas (Produktivitas) -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between text-slate-500 mb-2 gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Rasio Penyelesaian Tugas</span>
                        <span class="text-[10px] font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded">{{ $taskAnalytics['period_label'] ?? now()->translatedFormat('d M Y') }}</span>
                    </div>
                    <div class="text-3xl font-extrabold text-sky-700 font-mono">
                        {{ $taskAnalytics['completion_rate_pct'] ?? 0 }}%
                    </div>
                </div>
                <div class="pt-3 mt-3 border-t border-slate-100 text-xs text-slate-600 flex items-center justify-between">
                    <span>Selesai: <strong class="text-emerald-700 font-mono">{{ $taskAnalytics['completed_items'] ?? 0 }}</strong></span>
                    <span>Tertunda: <strong class="text-amber-800 font-mono">{{ $taskAnalytics['pending_items'] ?? 0 }}</strong></span>
                </div>
            </div>
        </div>

        <!-- RINGKASAN KEHADIRAN HARIAN: KELOMPOK HADIR (WFO, WFH, TUGAS LUAR) vs KETIDAKHADIRAN -->
        @php
            $obligatedCountRaw = (int) ($dailySummary['obligated_staff'] ?? 0);
            $obligatedTotal = max(1, $obligatedCountRaw);
            $pct = fn (int $val): string => $obligatedCountRaw > 0 ? round(($val / $obligatedTotal) * 100, 1) . '%' : '0%';

            $hadirPctToday = $obligatedCountRaw > 0
                ? round((($dailySummary['total_hadir'] ?? 0) / $obligatedTotal) * 100, 1)
                : 0;
            $barWfo = round((($dailySummary['wfo'] ?? 0) / $obligatedTotal) * 100, 2);
            $barWfh = round((($dailySummary['wfh'] ?? 0) / $obligatedTotal) * 100, 2);
            $barTl = round((($dailySummary['tugas_luar'] ?? 0) / $obligatedTotal) * 100, 2);
            $barLeave = round(((($dailySummary['cuti'] ?? 0) + ($dailySummary['sakit'] ?? 0) + ($dailySummary['izin'] ?? 0)) / $obligatedTotal) * 100, 2);
            $barAlpha = round((($dailySummary['alpha'] ?? 0) / $obligatedTotal) * 100, 2);
            $notCheckedInNames = $dailySummary['not_checked_in_names'] ?? [];
        @endphp
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-5 sm:px-6 pt-5 pb-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900 tracking-tight">Ringkasan Kehadiran Harian ({{ now()->translatedFormat('d M Y') }})</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Memantau sebaran karyawan yang sudah hadir (WFO, WFH, Tugas Luar) vs yang berizin atau belum presensi hari ini.</p>
                </div>
                <div class="flex items-center gap-2 shrink-0 flex-wrap">
                    <span class="px-2.5 py-1 rounded-lg text-xs font-mono font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/80">
                        {{ $dailySummary['total_hadir'] }}/{{ $obligatedCountRaw }} Hadir ({{ $hadirPctToday }}%)
                    </span>
                    <span class="px-2.5 py-1 rounded-lg text-xs font-mono font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                        Wajib Presensi: {{ $obligatedCountRaw }} Orang
                    </span>
                </div>
            </div>

            <!-- Bar Proporsi + Legenda Warna yang Jelas -->
            <div class="px-5 sm:px-6 py-3.5 bg-slate-50/70 border-b border-slate-100 space-y-2">
                <div class="w-full h-2.5 rounded-full bg-slate-200 overflow-hidden flex">
                    @if ($barWfo > 0)
                        <div class="bg-emerald-600 h-full" style="width: {{ $barWfo }}%" title="Hadir WFO: {{ $dailySummary['wfo'] }} ({{ $pct($dailySummary['wfo']) }})"></div>
                    @endif
                    @if ($barWfh > 0)
                        <div class="bg-sky-500 h-full" style="width: {{ $barWfh }}%" title="Hadir WFH: {{ $dailySummary['wfh'] }} ({{ $pct($dailySummary['wfh']) }})"></div>
                    @endif
                    @if ($barTl > 0)
                        <div class="bg-indigo-500 h-full" style="width: {{ $barTl }}%" title="Tugas Luar: {{ $dailySummary['tugas_luar'] }} ({{ $pct($dailySummary['tugas_luar']) }})"></div>
                    @endif
                    @if ($barLeave > 0)
                        <div class="bg-amber-400 h-full" style="width: {{ $barLeave }}%" title="Cuti / Sakit / Izin: {{ ($dailySummary['cuti'] ?? 0) + ($dailySummary['sakit'] ?? 0) + ($dailySummary['izin'] ?? 0) }}"></div>
                    @endif
                    @if ($barAlpha > 0)
                        <div class="bg-rose-500 h-full" style="width: {{ $barAlpha }}%" title="Alpa: {{ $dailySummary['alpha'] }}"></div>
                    @endif
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                        <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-emerald-600"></span> WFO {{ $pct($dailySummary['wfo'] ?? 0) }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-sky-500"></span> WFH {{ $pct($dailySummary['wfh'] ?? 0) }}</span>
                        @if (($dailySummary['tugas_luar'] ?? 0) > 0)
                            <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-indigo-500"></span> Tugas Luar {{ $pct($dailySummary['tugas_luar']) }}</span>
                        @endif
                        @if (($dailySummary['total_tidak_hadir'] ?? 0) > 0)
                            <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-amber-400"></span> Izin/Cuti/Sakit {{ $pct(($dailySummary['cuti'] ?? 0) + ($dailySummary['sakit'] ?? 0) + ($dailySummary['izin'] ?? 0)) }}</span>
                        @endif
                        <span class="inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-slate-300"></span> Belum Absen {{ $pct($dailySummary['belum_presensi'] ?? 0) }}</span>
                    </div>
                    @if (($dailySummary['late_today'] ?? 0) > 0)
                        <a href="{{ route('reports.late-history', ['start_date' => $dailySummary['date'], 'end_date' => $dailySummary['date']]) }}"
                            class="font-mono font-semibold text-rose-700 hover:underline">
                            {{ $dailySummary['late_today'] }} karyawan terlambat hari ini &rarr;
                        </a>
                    @endif
                </div>
            </div>

            <!-- Dua Kelompok Sejajar Tanpa Kotak Bertumpuk -->
            <div class="grid grid-cols-1 xl:grid-cols-12 divide-y xl:divide-y-0 xl:divide-x divide-slate-200">
                <!-- Kelompok Hadir Bekerja (5/12) -->
                <div class="xl:col-span-5 p-5 sm:px-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Hadir Bekerja</span>
                            <span class="text-xs font-mono font-bold text-slate-900">{{ $dailySummary['total_hadir'] }} Orang</span>
                        </div>
                        <div class="grid grid-cols-3 divide-x divide-slate-100">
                            <div class="pr-3">
                                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                    <span class="w-2 h-2 rounded-full bg-emerald-600 shrink-0"></span>
                                    <span>Hadir WFO</span>
                                </div>
                                <div class="flex items-baseline gap-1.5 mt-1.5">
                                    <span class="text-2xl font-extrabold font-mono text-slate-900 tabular-nums">{{ $dailySummary['wfo'] }}</span>
                                    <span class="text-[10px] font-mono text-emerald-700 font-semibold">{{ $pct($dailySummary['wfo'] ?? 0) }}</span>
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">Di kantor</div>
                            </div>
                            <div class="px-3">
                                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                    <span class="w-2 h-2 rounded-full bg-sky-500 shrink-0"></span>
                                    <span>Hadir WFH</span>
                                </div>
                                <div class="flex items-baseline gap-1.5 mt-1.5">
                                    <span class="text-2xl font-extrabold font-mono text-slate-900 tabular-nums">{{ $dailySummary['wfh'] }}</span>
                                    <span class="text-[10px] font-mono text-sky-700 font-semibold">{{ $pct($dailySummary['wfh'] ?? 0) }}</span>
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">Jarak jauh</div>
                            </div>
                            <div class="pl-3">
                                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                    <span class="w-2 h-2 rounded-full bg-indigo-500 shrink-0"></span>
                                    <span>Tugas Luar</span>
                                </div>
                                <div class="flex items-baseline gap-1.5 mt-1.5">
                                    <span class="text-2xl font-extrabold font-mono {{ $dailySummary['tugas_luar'] > 0 ? 'text-slate-900' : 'text-slate-400' }} tabular-nums">{{ $dailySummary['tugas_luar'] }}</span>
                                    @if ($dailySummary['tugas_luar'] > 0)
                                        <span class="text-[10px] font-mono text-indigo-700 font-semibold">{{ $pct($dailySummary['tugas_luar'] ?? 0) }}</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">Dinas luar</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kelompok Ketidakhadiran & Belum Presensi (7/12) -->
                <div class="xl:col-span-7 p-5 sm:px-6 flex flex-col justify-between gap-4">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Ketidakhadiran &amp; Belum Presensi</span>
                            <span class="text-xs font-mono font-semibold text-slate-600">
                                Izin/Cuti/Alpa: <strong class="text-slate-900">{{ $dailySummary['total_tidak_hadir'] }}</strong> &middot; Belum Absen: <strong class="text-slate-900">{{ $dailySummary['belum_presensi'] }}</strong>
                            </span>
                        </div>
                        <div class="grid grid-cols-3 sm:grid-cols-5 gap-y-4 sm:gap-y-0 sm:divide-x divide-slate-100">
                            <div class="sm:pr-3">
                                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                    <span class="w-2 h-2 rounded-full bg-violet-500 shrink-0"></span>
                                    <span>Cuti</span>
                                </div>
                                <div class="text-2xl font-extrabold font-mono {{ $dailySummary['cuti'] > 0 ? 'text-slate-900' : 'text-slate-400' }} mt-1.5 tabular-nums">{{ $dailySummary['cuti'] }}</div>
                                <div class="text-[11px] text-slate-400 mt-0.5">Disetujui</div>
                            </div>
                            <div class="sm:px-3">
                                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                    <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
                                    <span>Sakit</span>
                                </div>
                                <div class="text-2xl font-extrabold font-mono {{ $dailySummary['sakit'] > 0 ? 'text-slate-900' : 'text-slate-400' }} mt-1.5 tabular-nums">{{ $dailySummary['sakit'] }}</div>
                                <div class="text-[11px] text-slate-400 mt-0.5">Izin sakit</div>
                            </div>
                            <div class="sm:px-3">
                                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                    <span class="w-2 h-2 rounded-full bg-cyan-500 shrink-0"></span>
                                    <span>Izin</span>
                                </div>
                                <div class="text-2xl font-extrabold font-mono {{ $dailySummary['izin'] > 0 ? 'text-slate-900' : 'text-slate-400' }} mt-1.5 tabular-nums">{{ $dailySummary['izin'] }}</div>
                                <div class="text-[11px] text-slate-400 mt-0.5">Keperluan lain</div>
                            </div>
                            <div class="sm:px-3">
                                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                    <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span>
                                    <span>Alpa</span>
                                </div>
                                <div class="text-2xl font-extrabold font-mono {{ $dailySummary['alpha'] > 0 ? 'text-rose-700' : 'text-slate-400' }} mt-1.5 tabular-nums">{{ $dailySummary['alpha'] }}</div>
                                <div class="text-[11px] text-slate-400 mt-0.5">Tanpa kabar</div>
                            </div>
                            <div class="sm:pl-3">
                                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                    <span class="w-2 h-2 rounded-full bg-slate-400 shrink-0"></span>
                                    <span>Belum Absen</span>
                                </div>
                                <div class="flex items-baseline gap-1.5 mt-1.5">
                                    <span class="text-2xl font-extrabold font-mono {{ $dailySummary['belum_presensi'] > 0 ? 'text-slate-900' : 'text-slate-400' }} tabular-nums">{{ $dailySummary['belum_presensi'] }}</span>
                                    @if ($dailySummary['belum_presensi'] > 0)
                                        <span class="text-[10px] font-mono text-slate-500 font-semibold">{{ $pct($dailySummary['belum_presensi'] ?? 0) }}</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">Belum masuk</div>
                            </div>
                        </div>
                    </div>

                    @if (!empty($notCheckedInNames))
                        <div class="pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2 text-[11px]">
                            <div class="text-slate-500 truncate">
                                <span class="font-semibold text-slate-700">Belum check-in:</span>
                                {{ implode(', ', array_slice($notCheckedInNames, 0, 4)) }}@if (count($notCheckedInNames) > 4), +{{ count($notCheckedInNames) - 4 }} lainnya @endif
                            </div>
                            <a href="{{ route('reports.attendances', ['start_date' => $dailySummary['date'], 'end_date' => $dailySummary['date']]) }}"
                                class="font-semibold text-sky-700 hover:underline shrink-0">
                                Cek Log &rarr;
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- PILAR 1: TREN KEHADIRAN & KEDISIPLINAN 6 BULAN TERAKHIR -->
        <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 mb-5 border-b border-slate-100">
                <div>
                    <h2 class="text-base font-bold text-slate-900 tracking-tight">1. Tren Kehadiran &amp; Kedisiplinan 6 Bulan Terakhir</h2>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Perbandingan volume kehadiran <strong>WFO (Kantor)</strong>, <strong>WFH (Jarak Jauh)</strong>, <strong>Tugas Luar</strong>, serta <strong>Ketidakhadiran</strong> dalam 6 bulan terakhir.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3.5 text-xs">
                    <div class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm bg-emerald-600"></span>
                        <span class="font-semibold text-slate-700">WFO (Kantor)</span>
                    </div>
                    <div class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm bg-sky-500"></span>
                        <span class="font-semibold text-slate-700">WFH / WFA</span>
                    </div>
                    <div class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm bg-indigo-500"></span>
                        <span class="font-semibold text-slate-700">Tugas Luar</span>
                    </div>
                    <div class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-sm bg-amber-500"></span>
                        <span class="font-semibold text-slate-700">Cuti / Sakit / Izin / Alpa</span>
                    </div>
                </div>
            </div>

            <div class="space-y-3.5">
                @foreach ($attendanceTrend ?? [] as $item)
                    @php
                        $wfoPct = ($maxMonthlyTotal ?? 1) > 0 ? min(100, round(($item['wfo'] / $maxMonthlyTotal) * 100)) : 0;
                        $wfhPct = ($maxMonthlyTotal ?? 1) > 0 ? min(100, round(($item['wfh'] / $maxMonthlyTotal) * 100)) : 0;
                        $tlPct = ($maxMonthlyTotal ?? 1) > 0 ? min(100, round(($item['tugas_luar'] / $maxMonthlyTotal) * 100)) : 0;
                        $absPct = ($maxMonthlyTotal ?? 1) > 0 ? min(100, round(($item['absence'] / $maxMonthlyTotal) * 100)) : 0;
                    @endphp
                    <div class="p-3.5 rounded-xl border border-slate-200 hover:bg-slate-50 transition">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                            <div class="flex items-center gap-2.5">
                                <span class="text-xs font-extrabold text-slate-900 font-mono w-24">{{ $item['label'] }}</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                    Disiplin {{ $item['discipline_pct'] }}%
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-3.5 text-xs font-mono">
                                <span class="text-emerald-700 font-semibold">WFO: {{ $item['wfo'] }}</span>
                                <span class="text-sky-700 font-semibold">WFH: {{ $item['wfh'] }}</span>
                                <span class="text-indigo-700 font-semibold">Tugas Luar: {{ $item['tugas_luar'] }}</span>
                                <span class="text-amber-800 font-semibold">Tidak Hadir: {{ $item['absence'] }}</span>
                                <span class="text-rose-700 font-semibold">Terlambat: {{ $item['late'] }}</span>
                                <span class="text-slate-900 font-extrabold">Total: {{ $item['total'] }} log</span>
                            </div>
                        </div>

                        <div class="w-full bg-slate-100 h-2.5 rounded-full overflow-hidden flex gap-0.5 p-0.5">
                            @if ($item['wfo'] > 0)
                                <div class="bg-emerald-600 h-full rounded-l-full transition-all" style="width: {{ max(4, $wfoPct) }}%"></div>
                            @endif
                            @if ($item['wfh'] > 0)
                                <div class="bg-sky-500 h-full transition-all" style="width: {{ max(3, $wfhPct) }}%"></div>
                            @endif
                            @if ($item['tugas_luar'] > 0)
                                <div class="bg-indigo-500 h-full transition-all" style="width: {{ max(3, $tlPct) }}%"></div>
                            @endif
                            @if ($item['absence'] > 0)
                                <div class="bg-amber-500 h-full rounded-r-full transition-all" style="width: {{ max(3, $absPct) }}%"></div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- PILAR 2 & 2B: EVALUASI PRODUKTIVITAS & RIWAYAT KETERLAMBATAN TERPERINCI -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
            <!-- Evaluasi Produktivitas & Tugas Harian -->
            @php
                $tScope = $taskAnalytics['scope'] ?? 'daily';
                $isMonthlyScope = $tScope === 'monthly';
                $plannedTotal = ($taskAnalytics['completed_items'] ?? 0) + ($taskAnalytics['pending_items'] ?? 0);
                $baseRoute = request()->url();
                $preservedQuery = request()->except(['task_scope', 'task_date', 'task_month']);
                $dailyToggleUrl = $baseRoute . '?' . http_build_query(array_merge($preservedQuery, [
                    'task_scope' => 'daily',
                    'task_date' => $taskAnalytics['selected_date'] ?? now()->toDateString(),
                ])) . '#task-productivity-card';
                $monthlyToggleUrl = $baseRoute . '?' . http_build_query(array_merge($preservedQuery, [
                    'task_scope' => 'monthly',
                    'task_month' => $taskAnalytics['selected_month'] ?? now()->format('Y-m'),
                ])) . '#task-productivity-card';
                $prevPeriodUrl = $baseRoute . '?' . http_build_query(array_merge($preservedQuery, $isMonthlyScope
                    ? ['task_scope' => 'monthly', 'task_month' => $taskAnalytics['prev_month']]
                    : ['task_scope' => 'daily', 'task_date' => $taskAnalytics['prev_date']]
                )) . '#task-productivity-card';
                $nextPeriodUrl = $baseRoute . '?' . http_build_query(array_merge($preservedQuery, $isMonthlyScope
                    ? ['task_scope' => 'monthly', 'task_month' => $taskAnalytics['next_month']]
                    : ['task_scope' => 'daily', 'task_date' => $taskAnalytics['next_date']]
                )) . '#task-productivity-card';
                $resetPeriodUrl = $baseRoute . '?' . http_build_query(array_merge($preservedQuery, $isMonthlyScope
                    ? ['task_scope' => 'monthly', 'task_month' => now()->format('Y-m')]
                    : ['task_scope' => 'daily', 'task_date' => now()->toDateString()]
                )) . '#task-productivity-card';
            @endphp
            <div id="task-productivity-card" class="bg-white rounded-2xl border border-slate-200 shadow-xs flex flex-col justify-between overflow-hidden">
                <div>
                    <div class="px-5 sm:px-6 pt-5 pb-4 border-b border-slate-100 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-bold text-slate-900 tracking-tight">2. Evaluasi Produktivitas &amp; Tugas Harian</h2>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    Ketuntasan rencana kerja pagi terhadap evaluasi sore karyawan pada periode terpilih.
                                </p>
                            </div>
                            <a href="{{ $taskAnalytics['detail_url'] ?? route('reports.daily-tasks') }}" class="text-xs font-bold text-sky-700 hover:underline shrink-0 pt-0.5">
                                Detail Tugas &rarr;
                            </a>
                        </div>

                        <!-- Bar Filter Ringkas: Toggle Harian vs Bulanan + Navigasi Periode Sebelumnya / Selanjutnya -->
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <!-- Segmented Toggle -->
                            <div class="inline-flex p-0.5 rounded-xl bg-slate-100 border border-slate-200/80">
                                <a href="{{ $dailyToggleUrl }}"
                                    class="px-3 py-1 rounded-lg text-xs font-bold transition {{ ! $isMonthlyScope ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                                    Harian
                                </a>
                                <a href="{{ $monthlyToggleUrl }}"
                                    class="px-3 py-1 rounded-lg text-xs font-bold transition {{ $isMonthlyScope ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900' }}">
                                    Bulanan
                                </a>
                            </div>

                            <!-- Navigator Tanggal / Bulan -->
                            <form method="GET" action="{{ $baseRoute }}#task-productivity-card" class="flex items-center gap-1.5">
                                @foreach ($preservedQuery as $qKey => $qVal)
                                    @if (is_scalar($qVal))
                                        <input type="hidden" name="{{ $qKey }}" value="{{ $qVal }}">
                                    @endif
                                @endforeach
                                <input type="hidden" name="task_scope" value="{{ $tScope }}">

                                <a href="{{ $prevPeriodUrl }}"
                                    title="{{ $isMonthlyScope ? 'Bulan sebelumnya' : 'Hari sebelumnya' }}"
                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition">
                                    &lsaquo;
                                </a>

                                @if ($isMonthlyScope)
                                    <input type="month" name="task_month" value="{{ $taskAnalytics['selected_month'] }}"
                                        onchange="this.form.submit()"
                                        class="h-7 px-2 rounded-lg border border-slate-200 bg-slate-50 text-xs font-mono font-semibold text-slate-800 focus:bg-white focus:outline-none focus:border-slate-400">
                                @else
                                    <input type="date" name="task_date" value="{{ $taskAnalytics['selected_date'] }}"
                                        onchange="this.form.submit()"
                                        class="h-7 px-2 rounded-lg border border-slate-200 bg-slate-50 text-xs font-mono font-semibold text-slate-800 focus:bg-white focus:outline-none focus:border-slate-400">
                                @endif

                                <a href="{{ $nextPeriodUrl }}"
                                    title="{{ $isMonthlyScope ? 'Bulan selanjutnya' : 'Hari selanjutnya' }}"
                                    class="w-7 h-7 inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition">
                                    &rsaquo;
                                </a>

                                @if (($isMonthlyScope && ! ($taskAnalytics['is_current_month_selected'] ?? true)) || (! $isMonthlyScope && ! ($taskAnalytics['is_today_selected'] ?? true)))
                                    <a href="{{ $resetPeriodUrl }}"
                                        class="ml-1 px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-bold text-slate-700 transition">
                                        {{ $isMonthlyScope ? 'Bulan Ini' : 'Hari Ini' }}
                                    </a>
                                @endif
                            </form>
                        </div>
                    </div>

                    <!-- Progress Ketuntasan -->
                    <div class="px-5 sm:px-6 py-4 border-b border-slate-100">
                        <div class="flex items-center justify-between text-xs mb-2 gap-2">
                            <span class="font-semibold text-slate-700">Ketuntasan Rencana Kerja ({{ $taskAnalytics['period_label'] ?? '-' }})</span>
                            <span class="font-mono font-bold text-slate-900">
                                {{ $taskAnalytics['completed_items'] ?? 0 }} / {{ $plannedTotal }} butir
                                <span class="text-emerald-700">({{ $taskAnalytics['completion_rate_pct'] ?? 0 }}%)</span>
                            </span>
                        </div>
                        <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                            <div class="bg-emerald-600 h-full rounded-full" style="width: {{ $taskAnalytics['completion_rate_pct'] ?? 0 }}%"></div>
                        </div>
                    </div>

                    <!-- 3 Metrik Hairline-Divided -->
                    <div class="grid grid-cols-3 divide-x divide-slate-100 px-5 sm:px-6 py-4 border-b border-slate-100">
                        <div class="pr-3">
                            <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                <span class="w-2 h-2 rounded-full bg-emerald-600 shrink-0"></span>
                                <span>Tugas Selesai</span>
                            </div>
                            <div class="text-2xl font-extrabold font-mono text-slate-900 mt-1 tabular-nums">{{ $taskAnalytics['completed_items'] ?? 0 }}</div>
                            <p class="text-[11px] text-slate-400 mt-0.5 leading-snug">Tuntas di laporan sore</p>
                        </div>
                        <div class="px-3">
                            <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
                                <span>Tugas Tertunda</span>
                            </div>
                            <div class="text-2xl font-extrabold font-mono {{ ($taskAnalytics['pending_items'] ?? 0) > 0 ? 'text-slate-900' : 'text-slate-400' }} mt-1 tabular-nums">{{ $taskAnalytics['pending_items'] ?? 0 }}</div>
                            <p class="text-[11px] text-slate-400 mt-0.5 leading-snug">Dibawa ke hari berikutnya</p>
                        </div>
                        <div class="pl-3">
                            <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
                                <span class="w-2 h-2 rounded-full bg-sky-500 shrink-0"></span>
                                <span>Tugas Tambahan</span>
                            </div>
                            <div class="text-2xl font-extrabold font-mono {{ ($taskAnalytics['additional_items'] ?? 0) > 0 ? 'text-slate-900' : 'text-slate-400' }} mt-1 tabular-nums">{{ $taskAnalytics['additional_items'] ?? 0 }}</div>
                            <p class="text-[11px] text-slate-400 mt-0.5 leading-snug">Di luar rencana pagi</p>
                        </div>
                    </div>

                    <!-- Ringkasan Kepatuhan Periode Terpilih -->
                    <div class="px-5 sm:px-6 py-3.5 bg-slate-50/60">
                        <div class="flex items-center justify-between text-[11px] mb-2">
                            <span class="font-bold uppercase tracking-wider text-slate-500">
                                {{ $isMonthlyScope ? 'Rekap Laporan Bulan ' : 'Kepatuhan Tanggal ' }}({{ $taskAnalytics['period_label'] ?? '-' }})
                            </span>
                            <span class="font-mono text-slate-500">{{ $taskAnalytics['obligated_staff'] ?? 0 }} Staf Wajib Lapor</span>
                        </div>
                        <div class="grid grid-cols-3 gap-4 text-xs">
                            <div class="flex items-baseline justify-between">
                                <span class="text-slate-600">{{ $isMonthlyScope ? 'Laporan Masuk' : 'Lapor Pagi' }}</span>
                                <span class="font-mono font-bold text-slate-900">{{ $taskAnalytics['submitted_count'] ?? 0 }}</span>
                            </div>
                            <div class="flex items-baseline justify-between">
                                <span class="text-slate-600">Selesai Sore</span>
                                <span class="font-mono font-bold text-emerald-700">{{ $taskAnalytics['completed_reports_count'] ?? 0 }}</span>
                            </div>
                            <div class="flex items-baseline justify-between">
                                <span class="text-slate-600">{{ $isMonthlyScope ? 'Menunggu Sore' : 'Belum Lapor' }}</span>
                                <span class="font-mono font-bold {{ ($taskAnalytics['pending_or_unreported_count'] ?? 0) > 0 ? 'text-slate-900' : 'text-slate-400' }}">{{ $taskAnalytics['pending_or_unreported_count'] ?? 0 }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-5 sm:px-6 py-3.5 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                    <span>Tanda "-" otomatis diabaikan dari hitungan butir.</span>
                    <a href="{{ $taskAnalytics['export_url'] ?? route('reports.daily-tasks.export') }}" class="font-bold text-slate-900 hover:underline">Unduh Rekap Excel &rarr;</a>
                </div>
            </div>

            <!-- Riwayat Keterlambatan Terperinci Terbaru -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="pb-4 mb-4 border-b border-slate-100 flex items-center justify-between gap-2">
                        <div>
                            <h2 class="text-base font-bold text-slate-900 tracking-tight">Riwayat Keterlambatan Terperinci</h2>
                            <p class="text-xs text-slate-600 mt-0.5">Catatan keterlambatan terbaru lengkap dengan jam masuk &amp; durasi keterlambatan.</p>
                        </div>
                        <a href="{{ route('reports.late-history') }}" class="text-xs font-bold text-rose-700 hover:underline shrink-0">
                            Lihat Semua &rarr;
                        </a>
                    </div>

                    <div class="divide-y divide-slate-100 max-h-[260px] overflow-y-auto pr-1">
                        @forelse ($recentLateAttendances ?? [] as $lateAtt)
                            @php
                                $lateMetrics = $lateAtt->computed_metrics ?? ['late_minutes' => (int) ($lateAtt->late_minutes ?? 0), 'shortage_minutes' => (int) ($lateAtt->shortage_minutes ?? 0)];
                            @endphp
                            <div class="py-2.5 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900 truncate">{{ $lateAtt->user->name ?? 'Karyawan' }}</div>
                                    <div class="text-[11px] text-slate-500 font-mono">
                                        {{ $lateAtt->date ? \Carbon\Carbon::parse($lateAtt->date)->translatedFormat('d M Y') : '-' }}
                                        &middot; Masuk {{ $lateAtt->time_in ? substr($lateAtt->time_in, 0, 5) : '-' }}
                                        &middot; {{ $lateAtt->status === 'HADIR_ON_SITE' ? 'WFO' : ($lateAtt->status === 'WFA' ? 'WFH' : $lateAtt->status) }}
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    <span class="inline-flex px-2 py-0.5 rounded-md text-[11px] font-mono font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                        +{{ $lateMetrics['late_minutes'] }}m telat
                                    </span>
                                    @if (($lateMetrics['shortage_minutes'] ?? 0) > 0)
                                        <div class="text-[10px] font-mono text-amber-700 mt-0.5">
                                            Kurang {{ \App\Models\Attendance::formatMinutes($lateMetrics['shortage_minutes']) }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="py-8 text-center text-xs text-slate-500">
                                Belum ada catatan keterlambatan karyawan.
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                    <span class="text-[11px] text-slate-500">Total akumulasi keterlambatan: <strong class="font-mono text-rose-700">{{ $attendanceAnalytics['late_count'] ?? 0 }} log</strong></span>
                    <a href="{{ route('reports.late-history.export') }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold transition">
                        Unduh Excel Keterlambatan
                    </a>
                </div>
            </div>
        </div>

        <!-- PILAR 3: AKSES LAPORAN KOMPREHENSIF & UNDUH EXCEL -->
        <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs">
            <div class="pb-4 mb-4 border-b border-slate-100">
                <h2 class="text-base font-bold text-slate-900 tracking-tight">3. Pusat Laporan Komprehensif &amp; Unduhan Excel</h2>
                <p class="text-xs text-slate-600 mt-0.5">
                    Akses cepat untuk meninjau laporan lengkap atau mengunduh berkas rekapitulasi Excel (<code>.xlsx</code>) presensi, keterlambatan, tugas harian, dan pengajuan cuti/izin.
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Laporan 1: Presensi & Jam Kerja -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col justify-between gap-3">
                    <div>
                        <div class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Presensi &amp; Jam Kerja</div>
                        <p class="text-xs text-slate-600 mt-1">Rincian WFO, WFH, durasi kerja bersih, kekurangan/kelebihan jam, dan lembur.</p>
                    </div>
                    <div class="flex items-center gap-2 pt-2 border-t border-slate-200/80">
                        <a href="{{ route('reports.attendances') }}"
                            class="flex-1 h-8 inline-flex items-center justify-center rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 text-xs font-bold transition">
                            Lihat
                        </a>
                        <a href="{{ route('reports.attendances.export') }}"
                            class="h-8 px-3 inline-flex items-center justify-center rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                            Unduh Excel
                        </a>
                    </div>
                </div>

                <!-- Laporan 2: Riwayat Keterlambatan -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col justify-between gap-3">
                    <div>
                        <div class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Riwayat Keterlambatan</div>
                        <p class="text-xs text-slate-600 mt-1">Detail tanggal, jam masuk, menit keterlambatan, dan peringkat per karyawan.</p>
                    </div>
                    <div class="flex items-center gap-2 pt-2 border-t border-slate-200/80">
                        <a href="{{ route('reports.late-history') }}"
                            class="flex-1 h-8 inline-flex items-center justify-center rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 text-xs font-bold transition">
                            Lihat
                        </a>
                        <a href="{{ route('reports.late-history.export') }}"
                            class="h-8 px-3 inline-flex items-center justify-center rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                            Unduh Excel
                        </a>
                    </div>
                </div>

                <!-- Laporan 3: Produktivitas Tugas Harian -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col justify-between gap-3">
                    <div>
                        <div class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Kinerja &amp; Tugas Harian</div>
                        <p class="text-xs text-slate-600 mt-1">Rekap rencana kerja pagi, capaian sore, tugas tertunda, dan tugas tambahan.</p>
                    </div>
                    <div class="flex items-center gap-2 pt-2 border-t border-slate-200/80">
                        <a href="{{ route('reports.daily-tasks') }}"
                            class="flex-1 h-8 inline-flex items-center justify-center rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 text-xs font-bold transition">
                            Lihat
                        </a>
                        <a href="{{ route('reports.daily-tasks.export') }}"
                            class="h-8 px-3 inline-flex items-center justify-center rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                            Unduh Excel
                        </a>
                    </div>
                </div>

                <!-- Laporan 4: Pengajuan Cuti, Izin & WFH -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-col justify-between gap-3">
                    <div>
                        <div class="text-xs font-extrabold text-slate-900 uppercase tracking-wider">Rekap Cuti, Izin &amp; WFH</div>
                        <p class="text-xs text-slate-600 mt-1">Distribusi permohonan cuti, tugas luar, WFH, sakit, dan izin pegawai.</p>
                    </div>
                    <div class="flex items-center gap-2 pt-2 border-t border-slate-200/80">
                        <a href="{{ route('reports.leaves') }}"
                            class="flex-1 h-8 inline-flex items-center justify-center rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 text-xs font-bold transition">
                            Lihat
                        </a>
                        <a href="{{ route('reports.leaves.export') }}"
                            class="h-8 px-3 inline-flex items-center justify-center rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                            Unduh Excel
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Pemantauan Aktivitas Presensi Hari Ini -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900 tracking-tight">Riwayat Aktivitas Presensi Karyawan Terbaru</h2>
                    <p class="text-xs text-slate-600 mt-0.5">Menampilkan aktivitas presensi khusus hari ini ({{ now()->translatedFormat('d M Y') }}) beserta durasi kerja aktual.</p>
                </div>
                <span class="text-xs font-mono font-bold text-slate-700 bg-slate-100 px-3 py-1.5 rounded-lg border border-slate-200">
                    Hari Ini: {{ $recentAttendances->total() }} Catatan
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-slate-700">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-wider font-bold text-slate-600 border-b border-slate-200">
                        <tr>
                            <th class="px-5 py-3.5">Karyawan</th>
                            <th class="px-4 py-3.5">Tanggal</th>
                            <th class="px-4 py-3.5">Jam Masuk / Pulang</th>
                            <th class="px-4 py-3.5">Durasi &amp; Selisih Jam</th>
                            <th class="px-4 py-3.5">Status Kehadiran</th>
                            <th class="px-5 py-3.5 text-right">Lembur</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($recentAttendances as $attendance)
                            @php
                                $m = $attendance->computed_metrics ?? [
                                    'late_minutes' => (int) ($attendance->late_minutes ?? 0),
                                    'work_duration_minutes' => (int) ($attendance->work_duration_minutes ?? 0),
                                    'shortage_minutes' => (int) ($attendance->shortage_minutes ?? 0),
                                    'overtime_minutes' => (int) ($attendance->overtime_minutes ?? 0),
                                    'overtime_hours' => (int) ($attendance->overtime_hours ?? 0),
                                ];
                                $execAttLabel = match ($attendance->status) {
                                    'HADIR_ON_SITE' => 'WFO (Kantor)',
                                    'WFA' => 'WFH / WFA',
                                    'TUGAS_LUAR' => 'Tugas Luar',
                                    'CUTI' => 'Cuti',
                                    default => $attendance->status,
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        @include('partials.user-avatar', ['user' => $attendance->user, 'size' => 34, 'shape' => 'rounded-full', 'dark' => true])
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900">{{ $attendance->user->name ?? '-' }}</div>
                                            <div class="text-xs text-slate-500 font-mono">{{ $attendance->user->email ?? '' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-4 font-mono text-xs text-slate-700">
                                    {{ $attendance->date ? \Carbon\Carbon::parse($attendance->date)->translatedFormat('d M Y') : '-' }}
                                </td>
                                <td class="px-4 py-4 font-mono text-xs font-bold text-slate-900">
                                    {{ $attendance->time_in ? substr($attendance->time_in, 0, 5) : '-' }}
                                    <span class="text-slate-400 font-normal">&rarr;</span>
                                    {{ $attendance->time_out ? substr($attendance->time_out, 0, 5) : '-' }}
                                </td>
                                <td class="px-4 py-4 font-mono text-xs">
                                    @if ($m['work_duration_minutes'] > 0)
                                        <span class="font-bold text-slate-900">{{ \App\Models\Attendance::formatMinutes($m['work_duration_minutes']) }}</span>
                                        @if ($m['shortage_minutes'] > 0)
                                            <span class="ml-1 text-[11px] font-bold text-rose-700">(-{{ \App\Models\Attendance::formatMinutes($m['shortage_minutes']) }})</span>
                                        @elseif ($m['overtime_minutes'] > 0)
                                            <span class="ml-1 text-[11px] font-bold text-sky-700">(+{{ \App\Models\Attendance::formatMinutes($m['overtime_minutes']) }})</span>
                                        @endif
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4">
                                    @if ($attendance->is_late)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-xs font-bold bg-rose-50 text-rose-800 border border-rose-200">
                                            {{ $execAttLabel }} (Telat {{ $m['late_minutes'] }}m)
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            {{ $execAttLabel }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 font-mono text-xs font-bold text-slate-900 text-right">
                                    {{ $m['overtime_minutes'] > 0 ? '+' . \App\Models\Attendance::formatMinutes($m['overtime_minutes']) : ($attendance->overtime_hours > 0 ? '+' . $attendance->overtime_hours . 'j' : '-') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-slate-500 text-xs">
                                    Belum ada catatan presensi yang terekam pada hari ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @include('partials.pagination', ['paginator' => $recentAttendances])
        </div>
