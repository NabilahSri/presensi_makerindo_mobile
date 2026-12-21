@extends('layouts.app')

@section('title', 'Pengaturan Sistem - ' . ($appBrandName ?? 'Presensi Makerindo'))
@section('page_title', 'Pengaturan Sistem')
@section('page_subtitle', 'Kelola identitas merek aplikasi (logo, nama, slogan), titik acuan lokasi GPS kantor, jam kerja, kebijakan presensi, serta keamanan biometrik dan anti Fake GPS.')

@section('content')
    <div class="space-y-6">
        <form action="{{ route('admin.settings.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')

            <!-- SECTION 0: Identitas & Branding Aplikasi (Logo, Nama Aplikasi, & Slogan) -->
            <div class="bg-white/95 rounded-3xl border border-slate-200/90 p-6 sm:p-7 shadow-xs">
                <div class="flex items-center justify-between pb-4 mb-5 border-b border-slate-100 flex-wrap gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-slate-900 text-sky-400 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">Identitas, Branding &amp; Server API Mobile</h2>
                            <p class="text-xs text-slate-500">Logo, nama aplikasi, slogan, dan alamat Server API yang diatur di sini otomatis disinkronkan ke aplikasi mobile termasuk Splash Screen.</p>
                        </div>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-mono font-bold bg-slate-100 text-slate-700 border border-slate-200">
                        Aktif: {{ $appName ?? 'Presensi Makerindo' }}
                    </span>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <!-- Kolom Kiri: Pratinjau & Unggah Logo -->
                    <div class="lg:col-span-5 flex items-start gap-4 bg-slate-50/80 p-4 rounded-2xl border border-slate-200/80">
                        <div class="w-16 h-16 rounded-2xl bg-white border border-slate-200 shadow-2xs p-2 flex items-center justify-center shrink-0 overflow-hidden">
                            @if (!empty($appLogoPath))
                                <img id="brand-logo-preview-img" src="{{ asset($appLogoPath) }}" alt="{{ $appName ?? 'Logo' }}"
                                    class="w-full h-full object-contain">
                            @else
                                <img id="brand-logo-preview-img" src="" alt="Pratinjau Logo" class="w-full h-full object-contain hidden">
                                <svg id="brand-logo-default-svg" class="w-full h-full" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <circle cx="32" cy="32" r="23" stroke="#CBD5E1" stroke-width="1.8" stroke-dasharray="2 3" opacity="0.9" />
                                    <path d="M 32 9 A 23 23 0 0 1 55 32" stroke="#0284C7" stroke-width="2.6" stroke-linecap="round" />
                                    <circle cx="32" cy="9" r="2.2" fill="#0284C7" />
                                    <rect x="15" y="37" width="34" height="15" rx="3.5" fill="#0F172A" stroke="#0284C7" stroke-width="1.2" />
                                    <rect x="23" y="27" width="4.5" height="9" rx="1.5" fill="#0284C7" opacity="0.75" />
                                    <rect x="29.8" y="20.5" width="4.5" height="15.5" rx="1.5" fill="#0284C7" opacity="0.9" />
                                    <rect x="36.5" y="14" width="4.5" height="22" rx="1.5" fill="#0284C7" />
                                    <path d="M 21.5 27.5 L 29.5 35.5 L 45.5 15.5" stroke="#0F172A" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            @endif
                        </div>

                        <div class="flex-1 min-w-0 space-y-2">
                            <label for="app_logo" class="block text-xs font-semibold text-slate-800">Logo Aplikasi (Opsional)</label>
                            <input type="file" name="app_logo" id="app_logo" accept=".png,.jpg,.jpeg,.webp,.svg"
                                onchange="previewAppLogo(this)"
                                class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-900 file:text-white hover:file:bg-slate-800 file:cursor-pointer cursor-pointer">
                            <p class="text-[11px] text-slate-500 leading-tight">
                                Disarankan PNG, JPG, atau WEBP (Maks. 2MB, rasio 1:1) agar tampil optimal di Web dan Splash Screen aplikasi mobile.
                            </p>
                            @if (!empty($appLogoPath))
                                <label class="inline-flex items-center gap-2 pt-1 cursor-pointer">
                                    <input type="checkbox" name="reset_app_logo" value="1"
                                        class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                    <span class="text-[11px] font-semibold text-rose-700">Kembalikan ke logo vektor bawaan</span>
                                </label>
                            @endif
                        </div>
                    </div>

                    <!-- Kolom Kanan: Nama Aplikasi & Slogan -->
                    <div class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="app_name" class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Aplikasi</label>
                            <input type="text" name="app_name" id="app_name"
                                value="{{ old('app_name', $appName ?? 'Presensi Makerindo') }}" required maxlength="60"
                                placeholder="Contoh: Presensi Makerindo"
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <p class="text-[11px] text-slate-500 mt-1.5">
                                Tampil di sidebar, judul tab browser, halaman login, dan kop dokumen.
                            </p>
                        </div>

                        <div>
                            <label for="app_slogan" class="block text-xs font-semibold text-slate-700 mb-1.5">Slogan / Tagline Aplikasi</label>
                            <input type="text" name="app_slogan" id="app_slogan"
                                value="{{ old('app_slogan', $appSlogan ?? 'Sistem Presensi GPS & Foto Makerindo') }}" required maxlength="120"
                                placeholder="Contoh: Sistem Presensi GPS & Foto Makerindo"
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-medium focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <p class="text-[11px] text-slate-500 mt-1.5">
                                Sub-judul identitas sistem di bawah nama utama aplikasi dan Splash Screen mobile.
                            </p>
                        </div>

                        <div class="sm:col-span-2">
                            <div class="flex items-center justify-between gap-2 mb-1.5 flex-wrap">
                                <label for="mobile_api_base_url" class="block text-xs font-semibold text-slate-700">Alamat Server API Mobile</label>
                                <button type="button" onclick="fillCurrentOriginApiUrl()"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 transition cursor-pointer">
                                    Gunakan Alamat Server Ini
                                </button>
                            </div>
                            <input type="url" name="mobile_api_base_url" id="mobile_api_base_url"
                                value="{{ old('mobile_api_base_url', $mobileApiBaseUrl ?? '') }}" maxlength="255"
                                placeholder="Contoh: http://192.168.1.10:8000/api atau https://presensi.perusahaan.com/api"
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <p class="text-[11px] text-slate-500 mt-1.5">
                                Jika diisi, aplikasi mobile yang terhubung akan otomatis menyinkronkan alamat Server API ini. Kosongkan untuk mengikuti alamat host saat ini (<span class="font-mono text-slate-700">{{ rtrim(request()->getSchemeAndHttpHost(), '/') }}/api</span>).
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 1: Titik Acuan Lokasi Kantor & Radius Presensi -->
            <div class="bg-white/95 rounded-3xl border border-slate-200/90 p-6 sm:p-7 shadow-xs">
                <div class="flex items-center justify-between pb-4 mb-5 border-b border-slate-100 flex-wrap gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-sky-50 text-sky-600 border border-sky-100 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">Titik Acuan Lokasi Kantor (Radius Lokasi Presensi)</h2>
                            <p class="text-xs text-slate-500">Acuan radius geofence GPS untuk presensi kehadiran di kantor karyawan dan magang.</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" onclick="detectCurrentLocation()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 transition cursor-pointer active:scale-95">
                            <svg class="w-3.5 h-3.5 text-sky-600 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Deteksi GPS Saat Ini</span>
                        </button>
                        <a id="view-map-link"
                            href="https://www.google.com/maps?q={{ $officeLatitude }},{{ $officeLongitude }}"
                            target="_blank"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-semibold bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 transition">
                            <span>Buka di Peta</span>
                            <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                            </svg>
                        </a>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Gedung / Kantor</label>
                        <input type="text" name="office_name" id="office_name"
                            value="{{ old('office_name', $officeName) }}"
                            placeholder="Contoh: Kantor PT Makerindo Prima Solusi"
                            class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-medium focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Alamat Lengkap</label>
                        <input type="text" name="office_address" id="office_address"
                            value="{{ old('office_address', $officeAddress) }}"
                            placeholder="Contoh: Sudirman Central Business District (SCBD)"
                            class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-medium focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                    </div>

                    <div class="grid grid-cols-2 gap-3 md:col-span-1">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Garis Lintang (Latitude)</label>
                            <input type="number" step="any" name="office_latitude" id="office_latitude"
                                value="{{ old('office_latitude', $officeLatitude) }}" required
                                class="w-full px-3 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Garis Bujur (Longitude)</label>
                            <input type="number" step="any" name="office_longitude" id="office_longitude"
                                value="{{ old('office_longitude', $officeLongitude) }}" required
                                class="w-full px-3 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Radius Toleransi Kantor</label>
                        <div class="relative w-full">
                            <input type="number" name="office_radius_meters" id="office_radius_meters"
                                value="{{ old('office_radius_meters', $officeRadiusMeters) }}" min="10" max="50000" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Meter</span>
                        </div>
                    </div>
                </div>

                <div class="mt-5 space-y-2.5">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                            <span>Pratinjau Peta &amp; Area Radius Kantor</span>
                            <span id="map-radius-badge"
                                class="px-2 py-0.5 rounded-md text-[11px] font-mono font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                Radius {{ $officeRadiusMeters }} m
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] text-slate-500">Klik peta atau geser pin untuk mengubah titik kantor</span>
                            <button type="button" onclick="recenterOfficeMap()"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 transition cursor-pointer">
                                Pusatkan Peta
                            </button>
                        </div>
                    </div>

                    <div class="relative rounded-2xl overflow-hidden border border-slate-200 bg-slate-100">
                        <div id="office-geofence-map" class="w-full h-[320px] sm:h-[360px] z-0"></div>
                        <div id="office-map-fallback"
                            class="hidden p-6 text-center text-xs text-slate-600 bg-slate-50">
                            Peta interaktif tidak dapat dimuat saat ini. Periksa koneksi internet Anda atau gunakan tombol <strong>Buka di Peta</strong> di atas.
                        </div>
                    </div>

                    <div class="flex items-center justify-between flex-wrap gap-2 text-[11px] text-slate-500">
                        <span id="gps-status-text">Titik koordinat acuan kantor aktif tersimpan.</span>
                        <span id="map-coord-readout" class="font-mono font-semibold text-slate-600">
                            {{ $officeLatitude }}, {{ $officeLongitude }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: Jam Kerja & Toleransi Waktu -->
            <div class="bg-white/95 rounded-3xl border border-slate-200/90 p-6 sm:p-7 shadow-xs">
                <div class="flex items-center gap-3 pb-4 mb-5 border-b border-slate-100">
                    <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 border border-amber-100 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Jam Kerja, Toleransi Waktu & Ambang Lembur</h2>
                        <p class="text-xs text-slate-500">Patokan jam masuk dan jam pulang dinamis untuk menghitung keterlambatan serta durasi lembur otomatis.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="work_start_time" class="block text-xs font-semibold text-slate-700 mb-1.5">Jam Masuk Standar (WIB)</label>
                        <input type="time" name="work_start_time" id="work_start_time"
                            value="{{ old('work_start_time', $workStartTime ?? '08:00') }}" required
                            class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                        <p class="text-[11px] text-slate-500 mt-1">Acuan awal penghitungan keterlambatan presensi masuk.</p>
                    </div>

                    <div>
                        <label for="work_end_time" class="block text-xs font-semibold text-slate-700 mb-1.5">Jam Pulang Standar (WIB)</label>
                        <input type="time" name="work_end_time" id="work_end_time"
                            value="{{ old('work_end_time', $workEndTime ?? '17:00') }}" required
                            class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                        <p class="text-[11px] text-slate-500 mt-1">Acuan awal penghitungan jam lembur saat presensi pulang.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Toleransi Keterlambatan Masuk</label>
                        <div class="relative w-full">
                            <input type="number" name="late_tolerance_minutes"
                                value="{{ old('late_tolerance_minutes', $lateTolerance) }}" min="0" max="120" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Menit (setelah {{ $workStartTime ?? '08:00' }})</span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1.5">Ambang Mulai Lembur Pulang</label>
                        <div class="relative w-full">
                            <input type="number" name="overtime_tolerance_minutes"
                                value="{{ old('overtime_tolerance_minutes', $overtimeTolerance) }}" min="0" max="180" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Menit (setelah {{ $workEndTime ?? '17:00' }})</span>
                        </div>
                    </div>

                    <div>
                        <label for="break_duration_minutes" class="block text-xs font-semibold text-slate-700 mb-1.5">Durasi Istirahat Harian</label>
                        <div class="relative w-full">
                            <input type="number" name="break_duration_minutes" id="break_duration_minutes"
                                value="{{ old('break_duration_minutes', $breakDurationMinutes ?? 60) }}" min="0" max="240" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Menit</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-1">Dipotong otomatis dari durasi hadir &gt; 3 jam untuk perhitungan jam kerja bersih.</p>
                    </div>

                    <div>
                        <label for="daily_work_target_minutes" class="block text-xs font-semibold text-slate-700 mb-1.5">Target Jam Kerja Bersih / Hari (Opsional)</label>
                        <div class="relative w-full">
                            <input type="number" name="daily_work_target_minutes" id="daily_work_target_minutes"
                                value="{{ old('daily_work_target_minutes', $configuredDailyWorkTargetMinutes ?? 0) }}" min="0" max="960"
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Menit (0 = Otomatis {{ $dailyWorkTargetMinutes ?? 480 }}m)</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-1">
                            Target aktif saat ini: <strong class="font-mono text-slate-700">{{ \App\Models\Attendance::formatMinutes($dailyWorkTargetMinutes ?? 480) }}</strong> ({{ $dailyWorkTargetMinutes ?? 480 }} menit/hari) untuk menghitung kekurangan &amp; kelebihan jam.
                        </p>
                    </div>
                </div>
            </div>

            <!-- SECTION 2B: Pengaturan Presensi WFO, WFH & Aturan Pengajuan Dinamis -->
            <div class="bg-white/95 rounded-3xl border border-slate-200/90 p-6 sm:p-7 shadow-xs">
                <input type="hidden" name="policy_section_present" value="1">
                <div class="flex items-center justify-between pb-4 mb-5 border-b border-slate-100 flex-wrap gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-100 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">Pengaturan Presensi WFO, WFH &amp; Aturan Pengajuan</h2>
                            <p class="text-xs text-slate-500">Sesuaikan kebijakan operasional WFO/WFH, kuota bulanan, kewajiban geofencing/foto, serta batas hari pengajuan izin dan cuti.</p>
                        </div>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-mono font-bold {{ ($policy['wfh_enabled'] ?? true) ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                        WFH {{ ($policy['wfh_enabled'] ?? true) ? 'AKTIF' : 'NONAKTIF' }}
                    </span>
                </div>

                <!-- Switch / Checkbox Kebijakan WFO & WFH -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5 mb-5">
                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white transition cursor-pointer">
                        <input type="checkbox" name="wfh_enabled" value="1"
                            {{ old('wfh_enabled', ($policy['wfh_enabled'] ?? true) ? '1' : '') ? 'checked' : '' }}
                            class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <div>
                            <p class="text-xs font-bold text-slate-900">Aktifkan Mode WFH / WFA</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Izinkan karyawan mengajukan dan melakukan presensi kerja dari rumah/jarak jauh.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white transition cursor-pointer">
                        <input type="checkbox" name="wfo_require_geofence" value="1"
                            {{ old('wfo_require_geofence', ($policy['wfo_require_geofence'] ?? true) ? '1' : '') ? 'checked' : '' }}
                            class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <div>
                            <p class="text-xs font-bold text-slate-900">Wajib Radius GPS Kantor (WFO)</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Karyawan WFO hanya bisa masuk &amp; pulang jika berada di dalam radius geofencing kantor.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white transition cursor-pointer">
                        <input type="checkbox" name="intern_require_geofence" value="1"
                            {{ old('intern_require_geofence', ($policy['intern_require_geofence'] ?? false) ? '1' : '') ? 'checked' : '' }}
                            class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <div>
                            <p class="text-xs font-bold text-slate-900">Wajib Radius Kantor untuk Magang</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Jika aktif, peserta magang yang hadir di kantor wajib berada di dalam radius geofencing.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white transition cursor-pointer">
                        <input type="checkbox" name="wfo_require_photo" value="1"
                            {{ old('wfo_require_photo', ($policy['wfo_require_photo'] ?? true) ? '1' : '') ? 'checked' : '' }}
                            class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <div>
                            <p class="text-xs font-bold text-slate-900">Wajib Foto Selfie (WFO)</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Verifikasi foto wajah wajib dilampirkan saat presensi masuk &amp; pulang di kantor.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white transition cursor-pointer">
                        <input type="checkbox" name="wfh_require_photo" value="1"
                            {{ old('wfh_require_photo', ($policy['wfh_require_photo'] ?? true) ? '1' : '') ? 'checked' : '' }}
                            class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <div>
                            <p class="text-xs font-bold text-slate-900">Wajib Foto Selfie (WFH)</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Verifikasi foto wajah wajib dilampirkan saat presensi masuk &amp; pulang WFH.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white transition cursor-pointer">
                        <input type="checkbox" name="sakit_auto_approve" value="1"
                            {{ old('sakit_auto_approve', ($policy['sakit_auto_approve'] ?? true) ? '1' : '') ? 'checked' : '' }}
                            class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <div>
                            <p class="text-xs font-bold text-slate-900">Persetujuan Otomatis Pengajuan Sakit</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Jika nonaktif, pengajuan Sakit hari-H tetap menunggu persetujuan atasan.</p>
                        </div>
                    </label>
                </div>

                <!-- Parameter Kuota & Batas Hari Pengajuan -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label for="wfh_monthly_quota_days" class="block text-xs font-semibold text-slate-700 mb-1.5">Kuota WFH / Bulan</label>
                        <div class="relative w-full">
                            <input type="number" name="wfh_monthly_quota_days" id="wfh_monthly_quota_days"
                                value="{{ old('wfh_monthly_quota_days', $policy['wfh_monthly_quota_days'] ?? 0) }}" min="0" max="31" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Hari (0 = Bebas)</span>
                        </div>
                    </div>

                    <div>
                        <label for="wfh_min_lead_days" class="block text-xs font-semibold text-slate-700 mb-1.5">Minimal Pengajuan WFH</label>
                        <div class="relative w-full">
                            <input type="number" name="wfh_min_lead_days" id="wfh_min_lead_days"
                                value="{{ old('wfh_min_lead_days', $policy['wfh_min_lead_days'] ?? 1) }}" min="0" max="30" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Hari Sebelum (H-N)</span>
                        </div>
                    </div>

                    <div>
                        <label for="izin_min_lead_days" class="block text-xs font-semibold text-slate-700 mb-1.5">Minimal Pengajuan Izin</label>
                        <div class="relative w-full">
                            <input type="number" name="izin_min_lead_days" id="izin_min_lead_days"
                                value="{{ old('izin_min_lead_days', $policy['izin_min_lead_days'] ?? 1) }}" min="0" max="30" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Hari Sebelum (H-N)</span>
                        </div>
                    </div>

                    <div>
                        <label for="cuti_min_lead_days" class="block text-xs font-semibold text-slate-700 mb-1.5">Minimal Pengajuan Cuti</label>
                        <div class="relative w-full">
                            <input type="number" name="cuti_min_lead_days" id="cuti_min_lead_days"
                                value="{{ old('cuti_min_lead_days', $policy['cuti_min_lead_days'] ?? 7) }}" min="0" max="60" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Hari Sebelum (H-N)</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2C: Keamanan Biometrik Wajah, Liveness Detection & Anti Fake GPS -->
            <div class="bg-white/95 rounded-3xl border border-slate-200/90 p-6 sm:p-7 shadow-xs">
                <div class="flex items-center justify-between pb-4 mb-5 border-b border-slate-100 flex-wrap gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-slate-900 text-sky-400 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">Keamanan Biometrik Wajah &amp; Anti Fake Location</h2>
                            <p class="text-xs text-slate-500">Pastikan 1 akun hanya 1 wajah asli yang bergerak (anti foto/titip absen) dan blokir aplikasi Fake GPS.</p>
                        </div>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-mono font-bold {{ ($policy['face_recognition_enabled'] ?? true) ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                        BIOMETRIK {{ ($policy['face_recognition_enabled'] ?? true) ? 'AKTIF' : 'NONAKTIF' }}
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5 mb-5">
                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white transition cursor-pointer">
                        <input type="checkbox" name="face_recognition_enabled" value="1"
                            {{ old('face_recognition_enabled', ($policy['face_recognition_enabled'] ?? true) ? '1' : '') ? 'checked' : '' }}
                            class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <div>
                            <p class="text-xs font-bold text-slate-900">Wajib Pengenalan Wajah (1 Akun = 1 Wajah)</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Cocokkan vektor biometrik wajah saat presensi masuk dan pulang agar tidak dapat diwakilkan.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white transition cursor-pointer">
                        <input type="checkbox" name="face_liveness_required" value="1"
                            {{ old('face_liveness_required', ($policy['face_liveness_required'] ?? true) ? '1' : '') ? 'checked' : '' }}
                            class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <div>
                            <p class="text-xs font-bold text-slate-900">Wajib Liveness Detection (Anti Foto)</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Karyawan wajib menyelesaikan tantangan gerak (kedip mata, tengok kepala, atau senyum) secara langsung.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3.5 rounded-2xl border border-slate-200 bg-slate-50/60 hover:bg-white transition cursor-pointer">
                        <input type="checkbox" name="anti_fake_gps_enabled" value="1"
                            {{ old('anti_fake_gps_enabled', ($policy['anti_fake_gps_enabled'] ?? true) ? '1' : '') ? 'checked' : '' }}
                            class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <div>
                            <p class="text-xs font-bold text-slate-900">Blokir Fake Location / Mock GPS</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Tolak presensi jika terdeteksi Mock Location, aplikasi Fake GPS, akurasi palsu, atau perpindahan tidak wajar.</p>
                        </div>
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="face_match_threshold" class="block text-xs font-semibold text-slate-700 mb-1.5">Ambang Kemiripan Wajah (Cosine Similarity)</label>
                        <div class="relative w-full">
                            <input type="number" step="0.01" name="face_match_threshold" id="face_match_threshold"
                                value="{{ old('face_match_threshold', number_format((float) ($policy['face_match_threshold'] ?? 0.75), 2, '.', '')) }}"
                                min="0.50" max="0.95" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">0.50 - 0.95 (Disarankan 0.75)</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-1">Semakin tinggi nilai ambang, semakin ketat pencocokan wajah pemilik akun.</p>
                    </div>

                    <div>
                        <label for="max_gps_accuracy_meters" class="block text-xs font-semibold text-slate-700 mb-1.5">Batas Maksimal Akurasi GPS</label>
                        <div class="relative w-full">
                            <input type="number" name="max_gps_accuracy_meters" id="max_gps_accuracy_meters"
                                value="{{ old('max_gps_accuracy_meters', $policy['max_gps_accuracy_meters'] ?? 150) }}"
                                min="20" max="1000" required
                                class="w-full px-3.5 py-2.5 bg-slate-50/70 border border-slate-300 rounded-xl text-slate-900 text-xs font-mono font-bold focus:outline-none focus:bg-white focus:border-slate-900 transition-all">
                            <span class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-xs font-semibold text-slate-400 pointer-events-none">Meter (Disarankan 150)</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-1">Sinyal GPS dengan radius ketidakpastian melebihi batas ini akan ditolak untuk menjaga keakuratan lokasi.</p>
                    </div>
                </div>
            </div>

            <!-- Submit Button Bar -->
            <div class="flex items-center justify-end pt-3">
                <button type="submit"
                    class="px-6 py-2.5 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-bold shadow-xs hover:shadow transition cursor-pointer active:scale-95">
                    Simpan Perubahan Pengaturan
                </button>
            </div>
        </form>
    </div>

    <!-- Leaflet Map untuk Pratinjau Titik & Radius Geofence Kantor -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>

    <!-- JavaScript Deteksi GPS Geolocation, Peta Radius Kantor & Pratinjau Logo -->
    <script>
        let officeMap = null;
        let officeMarker = null;
        let officeCircle = null;

        function previewAppLogo(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const img = document.getElementById('brand-logo-preview-img');
                    const svg = document.getElementById('brand-logo-default-svg');
                    if (img) {
                        img.src = e.target.result;
                        img.classList.remove('hidden');
                    }
                    if (svg) {
                        svg.classList.add('hidden');
                    }
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        function fillCurrentOriginApiUrl() {
            const apiInput = document.getElementById('mobile_api_base_url');
            if (apiInput) {
                apiInput.value = `${window.location.origin}/api`;
            }
        }

        function updateOfficeMapPosition(lat, lon, radiusMeters, fitView = false) {
            const latNum = parseFloat(lat);
            const lonNum = parseFloat(lon);
            const radNum = Math.max(10, parseInt(radiusMeters, 10) || 100);
            if (!Number.isFinite(latNum) || !Number.isFinite(lonNum)) {
                return;
            }

            const mapLink = document.getElementById('view-map-link');
            if (mapLink) {
                mapLink.href = `https://www.google.com/maps?q=${latNum.toFixed(8)},${lonNum.toFixed(8)}`;
            }
            const radiusBadge = document.getElementById('map-radius-badge');
            if (radiusBadge) {
                radiusBadge.textContent = `Radius ${radNum} m`;
            }
            const coordReadout = document.getElementById('map-coord-readout');
            if (coordReadout) {
                coordReadout.textContent = `${latNum.toFixed(6)}, ${lonNum.toFixed(6)}`;
            }

            if (officeMap && officeMarker && officeCircle) {
                const latLng = [latNum, lonNum];
                officeMarker.setLatLng(latLng);
                officeCircle.setLatLng(latLng);
                officeCircle.setRadius(radNum);
                const officeName = document.getElementById('office_name')?.value || 'Lokasi Kantor';
                officeMarker.bindPopup(
                    `<div style="font-size:12px;"><strong>${officeName.replace(/</g, '&lt;')}</strong><br/>Radius: ${radNum} meter</div>`
                );

                if (fitView) {
                    const bounds = officeCircle.getBounds();
                    if (bounds && bounds.isValid()) {
                        officeMap.fitBounds(bounds, { padding: [36, 36], maxZoom: 18 });
                    } else {
                        officeMap.setView(latLng, 17);
                    }
                }
            }
        }

        function recenterOfficeMap() {
            const lat = document.getElementById('office_latitude')?.value;
            const lon = document.getElementById('office_longitude')?.value;
            const rad = document.getElementById('office_radius_meters')?.value;
            updateOfficeMapPosition(lat, lon, rad, true);
        }

        function detectCurrentLocation() {
            const statusText = document.getElementById('gps-status-text');
            const latInput = document.getElementById('office_latitude');
            const lonInput = document.getElementById('office_longitude');
            const radiusInput = document.getElementById('office_radius_meters');

            if (!navigator.geolocation) {
                chronoAlert('Browser Anda tidak mendukung deteksi lokasi otomatis.', 'Deteksi Lokasi');
                return;
            }

            if (statusText) statusText.textContent = 'Mendeteksi titik koordinat perangkat...';

            navigator.geolocation.getCurrentPosition(
                function(position) {
                    const lat = position.coords.latitude.toFixed(8);
                    const lon = position.coords.longitude.toFixed(8);

                    if (latInput) latInput.value = lat;
                    if (lonInput) lonInput.value = lon;
                    updateOfficeMapPosition(lat, lon, radiusInput ? radiusInput.value : 100, true);
                    if (statusText) {
                        statusText.textContent = `Koordinat terdeteksi (Akurasi: ±${Math.round(position.coords.accuracy)} m). Klik Simpan Perubahan Pengaturan untuk menerapkan.`;
                    }
                },
                function(error) {
                    chronoAlert('Gagal mengambil koordinat: ' + error.message, 'Deteksi Lokasi Gagal');
                    if (statusText) statusText.textContent = 'Gagal mendeteksi koordinat GPS.';
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
        }

        document.addEventListener('DOMContentLoaded', function() {
            const latInput = document.getElementById('office_latitude');
            const lonInput = document.getElementById('office_longitude');
            const radiusInput = document.getElementById('office_radius_meters');
            const statusText = document.getElementById('gps-status-text');
            const mapEl = document.getElementById('office-geofence-map');
            const fallbackEl = document.getElementById('office-map-fallback');

            const initLat = parseFloat(latInput?.value || '-6.2088');
            const initLon = parseFloat(lonInput?.value || '106.8456');
            const initRadius = Math.max(10, parseInt(radiusInput?.value || '100', 10) || 100);

            if (typeof L !== 'undefined' && mapEl) {
                officeMap = L.map(mapEl, {
                    zoomControl: true,
                    scrollWheelZoom: true,
                }).setView([initLat, initLon], 17);

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap contributors',
                }).addTo(officeMap);

                officeMarker = L.marker([initLat, initLon], { draggable: true }).addTo(officeMap);
                officeCircle = L.circle([initLat, initLon], {
                    radius: initRadius,
                    color: '#0284C7',
                    weight: 2,
                    fillColor: '#38BDF8',
                    fillOpacity: 0.22,
                }).addTo(officeMap);

                updateOfficeMapPosition(initLat, initLon, initRadius, true);

                function applyPickedLatLng(latLng, sourceLabel) {
                    const latStr = latLng.lat.toFixed(8);
                    const lonStr = latLng.lng.toFixed(8);
                    if (latInput) latInput.value = latStr;
                    if (lonInput) lonInput.value = lonStr;
                    updateOfficeMapPosition(latStr, lonStr, radiusInput ? radiusInput.value : 100, false);
                    if (statusText) {
                        statusText.textContent = `Titik lokasi diperbarui dari ${sourceLabel}. Klik Simpan Perubahan Pengaturan untuk menerapkan.`;
                    }
                }

                officeMarker.on('dragend', function(ev) {
                    applyPickedLatLng(ev.target.getLatLng(), 'geser pin peta');
                });

                officeMap.on('click', function(ev) {
                    applyPickedLatLng(ev.latlng, 'klik peta');
                });
            } else if (fallbackEl && mapEl) {
                mapEl.classList.add('hidden');
                fallbackEl.classList.remove('hidden');
            }

            function syncFromInputs() {
                updateOfficeMapPosition(
                    latInput?.value,
                    lonInput?.value,
                    radiusInput?.value,
                    true
                );
            }

            if (latInput) latInput.addEventListener('change', syncFromInputs);
            if (lonInput) lonInput.addEventListener('change', syncFromInputs);
            if (radiusInput) radiusInput.addEventListener('input', function() {
                updateOfficeMapPosition(latInput?.value, lonInput?.value, radiusInput.value, true);
            });
        });
    </script>
@endsection
