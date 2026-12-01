@extends('layouts.app')

@section('title', 'Riwayat Keterlambatan Karyawan - Presensi Makerindo')
@section('page_title', 'Laporan Riwayat Keterlambatan Terperinci')
@section('page_subtitle', 'Rincian keterlambatan per karyawan, menit terlambat terhadap batas toleransi, serta dampaknya terhadap jam kerja bersih.')

@section('content')
    <div class="w-full space-y-6">

        <!-- KPI Summary Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="bg-white/95 p-5 rounded-2xl border border-slate-200/90 shadow-xs">
                <span class="text-[11px] font-bold uppercase tracking-wider text-rose-600">Total Kejadian Telat</span>
                <div class="text-2xl font-extrabold text-rose-700 font-mono mt-2">{{ $stats['total_late_events'] }}</div>
                <span class="text-[10px] text-slate-500 mt-1">Log presensi terlambat</span>
            </div>
            <div class="bg-white/95 p-5 rounded-2xl border border-slate-200/90 shadow-xs">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Karyawan Terlibat</span>
                <div class="text-2xl font-extrabold text-slate-900 font-mono mt-2">{{ $stats['unique_users'] }}</div>
                <span class="text-[10px] text-slate-500 mt-1">Personil unik</span>
            </div>
            <div class="bg-white/95 p-5 rounded-2xl border border-slate-200/90 shadow-xs">
                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-600">Akumulasi Telat</span>
                <div class="text-2xl font-extrabold text-amber-700 font-mono mt-2">{{ \App\Models\Attendance::formatMinutes($stats['total_late_minutes']) }}</div>
                <span class="text-[10px] text-slate-500 mt-1">Rata-rata {{ $stats['avg_late_minutes'] }} menit/kejadian</span>
            </div>
            <div class="bg-white/95 p-5 rounded-2xl border border-slate-200/90 shadow-xs">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Kekurangan Jam</span>
                <div class="text-2xl font-extrabold text-slate-900 font-mono mt-2">{{ \App\Models\Attendance::formatMinutes($stats['total_shortage_minutes']) }}</div>
                <span class="text-[10px] text-slate-500 mt-1">Jadwal {{ $schedule['work_start_time'] }} (+{{ $schedule['late_tolerance_minutes'] }}m tol.)</span>
            </div>
        </div>

        <!-- Filter Form -->
        <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs">
            <div class="flex items-center justify-between pb-3.5 mb-4 border-b border-slate-100">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Filter Riwayat Keterlambatan</h3>
                    <p class="text-xs text-slate-600">Saring berdasarkan rentang tanggal, personil, atau mode kehadiran (WFO / WFH / Tugas Luar).</p>
                </div>
                @if (request()->hasAny(['start_date', 'end_date', 'user_id', 'status']))
                    <a href="{{ route('reports.late-history') }}" class="text-xs text-sky-700 hover:text-sky-900 font-bold underline">Atur Ulang Filter</a>
                @endif
            </div>

            <form method="GET" action="{{ route('reports.late-history') }}">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5 items-end">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Dari Tanggal</label>
                        <input type="date" name="start_date" value="{{ $startDate }}"
                            class="w-full h-[42px] px-3 bg-slate-50 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-semibold">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Sampai Tanggal</label>
                        <input type="date" name="end_date" value="{{ $endDate }}"
                            class="w-full h-[42px] px-3 bg-slate-50 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-semibold">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Personil</label>
                        <select name="user_id" class="w-full h-[42px] px-3 bg-slate-50 border border-slate-300 rounded-xl text-slate-900 text-xs font-semibold">
                            <option value="">Semua Personil</option>
                            @foreach ($users as $u)
                                <option value="{{ $u->id }}" {{ $userId == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Mode Kehadiran</label>
                        <select name="status" class="w-full h-[42px] px-3 bg-slate-50 border border-slate-300 rounded-xl text-slate-900 text-xs font-semibold">
                            <option value="">Semua Mode</option>
                            <option value="HADIR_ON_SITE" {{ $status === 'HADIR_ON_SITE' ? 'selected' : '' }}>WFO (Kantor)</option>
                            <option value="WFA" {{ $status === 'WFA' ? 'selected' : '' }}>WFH / WFA</option>
                            <option value="TUGAS_LUAR" {{ $status === 'TUGAS_LUAR' ? 'selected' : '' }}>Tugas Luar</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="w-full h-[42px] px-4 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold cursor-pointer transition">
                            Terapkan Filter
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Rekap Per Karyawan -->
        @if (!empty($perUserSummary))
            <div class="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 shadow-xs">
                <h2 class="text-sm font-bold text-slate-900 mb-3">Rekap Akumulasi Keterlambatan per Karyawan</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach ($perUserSummary as $summaryItem)
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-900 truncate">{{ $summaryItem['user']->name ?? 'User Terhapus' }}</div>
                                <div class="text-[11px] font-mono text-slate-500">Terakhir: {{ $summaryItem['last_late_date'] }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                    {{ $summaryItem['late_count'] }}x ({{ \App\Models\Attendance::formatMinutes($summaryItem['total_late_minutes']) }})
                                </span>
                                @if ($summaryItem['total_shortage_minutes'] > 0)
                                    <div class="text-[10px] font-mono text-amber-700 mt-0.5">
                                        Kurang: {{ \App\Models\Attendance::formatMinutes($summaryItem['total_shortage_minutes']) }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Tabel Detail Kejadian Keterlambatan -->
        <div class="bg-white/95 rounded-3xl border border-slate-200/90 shadow-xs overflow-hidden">
            <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Detail Riwayat Keterlambatan</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Periode {{ \Carbon\Carbon::parse($startDate)->translatedFormat('d M Y') }} s/d {{ \Carbon\Carbon::parse($endDate)->translatedFormat('d M Y') }}</p>
                </div>
                <a href="{{ route('reports.late-history.export', request()->query()) }}"
                    class="inline-flex items-center gap-2 px-3.5 py-2 bg-rose-700 hover:bg-rose-800 text-white rounded-xl text-xs font-bold transition w-fit">
                    <span>Ekspor Riwayat Keterlambatan (.xlsx)</span>
                </a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-slate-600">
                    <thead class="bg-slate-50/75 border-b border-slate-200/80 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                        <tr>
                            <th class="pl-6 pr-4 py-3.5 whitespace-nowrap">Karyawan</th>
                            <th class="px-4 py-3.5 whitespace-nowrap">Tanggal</th>
                            <th class="px-4 py-3.5 whitespace-nowrap">Mode</th>
                            <th class="px-4 py-3.5 whitespace-nowrap">Jam Masuk</th>
                            <th class="px-4 py-3.5 whitespace-nowrap">Menit Terlambat</th>
                            <th class="px-4 py-3.5 whitespace-nowrap">Jam Pulang</th>
                            <th class="px-4 py-3.5 whitespace-nowrap">Durasi Kerja</th>
                            <th class="pl-4 pr-6 py-3.5 text-right whitespace-nowrap">Kekurangan Jam</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($lateAttendances as $att)
                            @php
                                $m = $att->computed_metrics ?? ['late_minutes' => 0, 'work_duration_minutes' => 0, 'shortage_minutes' => 0];
                            @endphp
                            <tr class="hover:bg-slate-50/60 transition">
                                <td class="pl-6 pr-4 py-3.5">
                                    <div class="font-bold text-slate-900 text-xs whitespace-nowrap">{{ $att->user->name ?? 'Pengguna Terhapus' }}</div>
                                    <div class="text-[11px] text-slate-400 font-mono whitespace-nowrap">{{ $att->user->email ?? '-' }}</div>
                                </td>
                                <td class="px-4 py-3.5 font-mono text-xs text-slate-700 whitespace-nowrap">
                                    {{ $att->date ? $att->date->translatedFormat('d M Y') : '-' }}
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ $att->status === 'HADIR_ON_SITE' ? 'WFO' : ($att->status === 'WFA' ? 'WFH' : $att->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 font-mono text-xs font-bold text-rose-700 whitespace-nowrap">
                                    {{ $att->time_in ? substr($att->time_in, 0, 5) : '-' }}
                                </td>
                                <td class="px-4 py-3.5 font-mono text-xs whitespace-nowrap">
                                    <span class="inline-flex items-center whitespace-nowrap px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                        +{{ $m['late_minutes'] }} menit
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 font-mono text-xs whitespace-nowrap">
                                    {{ $att->time_out ? substr($att->time_out, 0, 5) : '-' }}
                                </td>
                                <td class="px-4 py-3.5 font-mono text-xs font-semibold text-slate-800 whitespace-nowrap">
                                    {{ $m['work_duration_minutes'] > 0 ? \App\Models\Attendance::formatMinutes($m['work_duration_minutes']) : '-' }}
                                </td>
                                <td class="pl-4 pr-6 py-3.5 font-mono text-xs text-right whitespace-nowrap">
                                    @if ($m['shortage_minutes'] > 0)
                                        <span class="inline-flex items-center whitespace-nowrap font-bold text-amber-800 bg-amber-50 px-2 py-0.5 rounded border border-amber-200">
                                            -{{ \App\Models\Attendance::formatMinutes($m['shortage_minutes']) }}
                                        </span>
                                    @else
                                        <span class="text-emerald-700 font-semibold whitespace-nowrap">Terpenuhi</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center text-slate-400 text-xs">
                                    Tidak ada riwayat keterlambatan pada periode dan filter yang dipilih.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @include('partials.pagination', ['paginator' => $lateAttendances])
        </div>
    </div>
@endsection
