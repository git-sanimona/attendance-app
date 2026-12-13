<?php

use App\Http\Controllers\AdminRecordController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceRecordController;
use Illuminate\Http\Request;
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

// 管理者用ログイン画面のルーティング
Route::prefix('admin')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->middleware(['guest'])
        ->name('admin.login');

    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware(['guest']);

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('admin.logout');
});

Route::prefix('admin')->middleware('admin')->group(function () {
    Route::get('/attendance/list', [AdminRecordController::class, 'index'])->name('admin.index');

    Route::get('/attendance/{attendance}', [AdminRecordController::class, 'show'])->name('admin.show');
    Route::post('/attendance/{attendance}', [AdminRecordController::class, 'update'])->name('admin.update');

    Route::get('/staff/list', [AdminRecordController::class, 'staffList'])->name('admin.staffList');

    Route::get('/attendance/staff/{user}', [AdminRecordController::class, 'staffShow'])->name('admin.staffShow');
});

// 管理者用承認画面とCSV出力機能へのルーティング
Route::middleware('admin')->group(function () {
    Route::get('/stamp_correction_request/approve/{application}', [AdminRecordController::class, 'appShow'])->name('adminApp.show');
    Route::post('/stamp_correction_request/approve/{application}', [AdminRecordController::class, 'appUpdate'])->name('adminApp.update');

    Route::post('/export', [AdminRecordController::class, 'staffShowCsv'])->name('admin.staffShowCsv');
});

// 再送認証メール
Route::post('/email/verification-notification', function (Request $request) {
    if ($request->user()->hasVerifiedEmail()) {
        return redirect()->intended(config('fortify.home', '/attendance'));
    }

    $request->user()->sendEmailVerificationNotification();

    return back()->with('message', '認証メールを再送しました。');
})->middleware(['auth', 'throttle:6,1'])->name('verification.send');

// 一般ユーザー用ログイン画面
Route::get('/login', [AuthenticatedSessionController::class, 'create'])
    ->middleware('guest')
    ->name('login');

// 一般ユーザー用のルーティング
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/attendance', [AttendanceController::class, 'create'])->name('attendance.create');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');

    Route::get('/attendance/list', [AttendanceRecordController::class, 'index'])->name('attendance.index');

    Route::get('/attendance/detail/{attendance}', [AttendanceRecordController::class, 'show'])->name('attendance.show');
    Route::get('/application/{application}', [AttendanceRecordController::class, 'requestShow'])->name('application.show');

    Route::post('/attendance/detail/{attendance}', [AttendanceRecordController::class, 'store'])->name('detail.store');

    Route::get('/attendance/report', [AttendanceRecordController::class, 'reportIndex'])->name('report.index');

});
// 一般ユーザー、管理者共通の申請一覧画面へのルーティング
Route::middleware(['auth', 'stamp.correction'])->group(function () {
    Route::get('/stamp_correction_request/list', [AttendanceRecordController::class, 'requestIndex'])->name('stamp.requestIndex');
});
