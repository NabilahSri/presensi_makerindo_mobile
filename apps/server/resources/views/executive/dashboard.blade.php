@extends('layouts.app')

@section('title', 'Dasbor Eksekutif - ' . ($appBrandName ?? 'Presensi Makerindo'))
@section('page_title', 'Dasbor Eksekutif')
@section('page_subtitle', 'Selamat datang, ' . auth()->user()->name . ' · Pemantauan kehadiran, keterlambatan, dan tugas harian.')

@section('content')
    <div class="space-y-6">
        @include('partials.executive_overview_sections')
    </div>
@endsection
