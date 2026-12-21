<?php

use App\Http\Controllers\Api\MobileApiController;
use Illuminate\Support\Facades\Route;

// 1. Endpoint Publik: Branding Aplikasi & Login Mobile
Route::get('/branding', [MobileApiController::class, 'branding'])->name('api.mobile.branding');
Route::post('/login', [MobileApiController::class, 'login'])->name('api.mobile.login');

// Endpoint Terproteksi Token (Bearer Token / Sanctum Compatible)
Route::middleware('auth.api')->name('api.mobile.')->group(function () {

    // 1. Autentikasi & Profil (Auth & Profile)
    Route::post('/logout', [MobileApiController::class, 'logout'])->name('logout');
    Route::get('/profile', [MobileApiController::class, 'profile'])->name('profile');
    Route::post('/profile/photo', [MobileApiController::class, 'updateProfilePhoto'])->name('profile.photo.update');
    Route::delete('/profile/photo', [MobileApiController::class, 'deleteProfilePhoto'])->name('profile.photo.delete');
    Route::put('/profile/password', [MobileApiController::class, 'updatePassword'])->name('profile.password');

    // 1B. Biometrik Wajah & Liveness Detection (1 Akun = 1 Wajah)
    Route::get('/face/status', [MobileApiController::class, 'faceStatus'])->name('face.status');
    Route::post('/face/challenge', [MobileApiController::class, 'faceChallenge'])->name('face.challenge');
    Route::post('/face/enroll', [MobileApiController::class, 'faceEnroll'])->name('face.enroll');

    // 2. Presensi GPS & Foto serta Riwayat Kehadiran (Attendances)
    Route::get('/attendance/today', [MobileApiController::class, 'attendanceToday'])->name('attendance.today');
    Route::post('/attendance/wfh', [MobileApiController::class, 'attendanceWfaCheckIn'])->name('attendance.wfh');
    Route::post('/attendance/wfa', [MobileApiController::class, 'attendanceWfaCheckIn'])->name('attendance.wfa');
    Route::post('/attendance/checkout', [MobileApiController::class, 'attendanceCheckout'])->name('attendance.checkout');
    Route::get('/attendance/history', [MobileApiController::class, 'attendanceHistory'])->name('attendance.history');

    // 3. Daily Report - Tugas Pagi & Sore (Daily Reports)
    Route::get('/reports/today', [MobileApiController::class, 'reportToday'])->name('reports.today');
    Route::post('/reports/morning', [MobileApiController::class, 'reportMorning'])->name('reports.morning');
    Route::post('/reports/evening', [MobileApiController::class, 'reportEvening'])->name('reports.evening');
    Route::get('/reports/history', [MobileApiController::class, 'reportHistory'])->name('reports.history');

    // 4. Manajemen Perizinan & Dynamic Approval (Leave Requests)
    Route::get('/leaves', [MobileApiController::class, 'leavesIndex'])->name('leaves.index');
    Route::post('/leaves', [MobileApiController::class, 'leavesStore'])->name('leaves.store');
    Route::get('/leaves/approvals', [MobileApiController::class, 'leavesApprovals'])->name('leaves.approvals');
    Route::post('/leaves/{leaveRequest}/update', [MobileApiController::class, 'leavesUpdate'])->name('leaves.update');
    Route::put('/leaves/{leaveRequest}', [MobileApiController::class, 'leavesUpdate'])->name('leaves.put');
    Route::delete('/leaves/{leaveRequest}', [MobileApiController::class, 'leavesDestroy'])->name('leaves.destroy');
    Route::post('/leaves/{leaveRequest}/action', [MobileApiController::class, 'leavesAction'])->name('leaves.action');

    // 5. Sanksi & Evaluasi Kedisiplinan (Sanctions)
    Route::get('/sanctions', [MobileApiController::class, 'sanctionsIndex'])->name('sanctions.index');
    Route::get('/sanctions/{employeeSanction}', [MobileApiController::class, 'sanctionsShow'])->name('sanctions.show');
    Route::get('/sanctions/{employeeSanction}/download', [MobileApiController::class, 'sanctionsDownload'])->name('sanctions.download');
});
