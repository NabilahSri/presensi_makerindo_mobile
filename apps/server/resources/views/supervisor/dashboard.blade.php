@extends('layouts.app')

@section('title', 'Dasbor Atasan - ' . ($appBrandName ?? 'Presensi Makerindo'))
@section('page_title', 'Dasbor Atasan')
@section('page_subtitle', 'Selamat datang, ' . auth()->user()->name . ' · Pemantauan kehadiran tim dan persetujuan pengajuan.')

@section('page_actions')
    <span class="hidden sm:inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-white text-slate-600 border border-slate-200 shadow-2xs">
        <span class="w-1.5 h-1.5 rounded-full {{ ($stats['pending_leaves'] ?? 0) > 0 ? 'bg-amber-500' : 'bg-emerald-500' }}"></span>
        <span>Portal Atasan &middot; {{ $stats['pending_leaves'] ?? 0 }} Menunggu</span>
    </span>
    <a href="{{ route('approval.index') }}"
        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-xs transition">
        <span>Kelola Persetujuan</span>
        <span>&rarr;</span>
    </a>
@endsection

@section('content')
    <div class="space-y-6">
        @if (($pendingApprovals ?? collect())->isNotEmpty())
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                <div class="px-5 sm:px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Antrean Persetujuan Terbaru</h2>
                        <p class="text-xs text-slate-500">Pengajuan WFH, Izin, Cuti, atau Tugas Luar yang menunggu keputusan.</p>
                    </div>
                    <a href="{{ route('approval.index') }}" class="text-xs font-bold text-sky-700 hover:underline shrink-0">Buka Semua &rarr;</a>
                </div>
                <div class="divide-y divide-slate-100">
                    @foreach ($pendingApprovals as $lv)
                        <div class="px-5 sm:px-6 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 hover:bg-slate-50/70 transition">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-slate-900">{{ $lv->user->name ?? 'Karyawan' }}</span>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        {{ $lv->type === 'WFA' ? 'WFH / WFA' : $lv->type }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 truncate mt-0.5">"{{ $lv->reason }}"</p>
                            </div>
                            <span class="text-[11px] font-mono font-semibold text-slate-600 shrink-0">{{ $lv->start_date }} s/d {{ $lv->end_date }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @include('partials.executive_overview_sections')
    </div>
@endsection
