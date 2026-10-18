<?php

use App\Http\Controllers\Admin\ApplicationController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceRecordController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/
// 一般ユーザー用ログイン画面
Route::get('/login', [AuthenticatedSessionController::class, 'create'])
    ->middleware('guest')
    ->name('login');

// 管理者用ログイン画面のルーティング
Route::prefix('admin')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->middleware(['guest'])
        ->name('admin.login');

    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware(['guest']);

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('admin.logout');

    // 管理者用一覧表示
    /**
     * Route::get('/attendance/list',[Admin\AttendanceController::class, 'index'])->name('admin.index');
     *
     *Route::get('/attendance/{id}', [Admin\AttendanceController::class, 'show']);
     *Route::post('/attendance/{id}', [Admin\AttendanceController::class, 'update']);
     *
     *Route::get('/staff/list', [Admin\AttendanceController::class, 'staffList']);
     *
     *Route::post('/attendance/staff/{id}', [Admin\AttendanceController::class, 'staffShow']);
     */
});

// 管理者用修正申請一覧、承認画面へのルーティング
/**
 *Route::get('/stamp_correction_request/list', [ApplicationController::class, 'index']);
 *
 *Route::get('/stamp_correction_request/approve/{attendance_correct_request_id}', [ApplicationController::class, 'show']);
 *Route::post('/stamp_correction_request/approve/{attendance_correct_request_id}', [ApplicationController::class, 'update']);
 */

// 勤怠打刻画面へのルーティング
Route::middleware('auth')->group(function () {
    Route::get('/attendance', [AttendanceController::class, 'create'])->name('attendance.create');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');

    Route::get('/attendance/list', [AttendanceRecordController::class, 'index']);

    Route::get('/attendance/detail/{id}', [AttendanceRecordController::class, 'show']);
    Route::post('/attendance/detail/{id}', [AttendanceRecordController::class, 'store']);

    Route::get('/stamp_correction_request/list', [AttendanceRecordController::class, 'requestIndex']);
});
