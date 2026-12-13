<?php

namespace App\Http\Controllers;

use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(
        protected AttendanceService $attendanceService
    ) {}

    /**
     * 勤怠打刻画面の表示
     */
    public function create(): View
    {
        $user = auth()->user();

        $user->load('todayAttendanceRecord.breaks');

        $now = Carbon::now();
        $formattedDate = $now->isoFormat('YYYY年M月D日(ddd)');
        $formattedTime = $now->format('H:i');

        return view('user.attendance-register', compact('user', 'formattedDate', 'formattedTime'));
    }

    /**
     * 打刻処理の振り分け
     */
    public function store(Request $request): RedirectResponse
    {
        $action = $request->input('action');

        return match ($action) {
            'clock_in' => $this->clockIn(),
            'clock_out' => $this->clockOut(),
            'break_in' => $this->breakIn(),
            'break_out' => $this->breakOut(),
            default => redirect()->back(),
        };
    }

    /**
     * 出勤打刻データの受け取り
     */
    protected function clockIn(): RedirectResponse
    {

        $this->attendanceService->clockIn(auth()->id());

        return redirect()->back();
    }

    /**
     * 退勤打刻データの受け取り
     */
    protected function clockOut(): RedirectResponse
    {
        $user = auth()->user();
        $attendance = $user->todayAttendanceRecord;

        if (! $attendance || $attendance->clock_out !== null) {
            return redirect()->back();
        }

        $this->attendanceService->clockOut($attendance);

        return redirect()->back();
    }

    /**
     * 休憩開始打刻データの受け取り
     */
    protected function breakIn(): RedirectResponse
    {
        $user = auth()->user();
        $user->load('todayAttendanceRecord.breaks');
        $attendance = $user->todayAttendanceRecord;

        if (! $attendance || $user->attendance_status !== '出勤中') {
            return redirect()->back();
        }

        $this->attendanceService->breakIn($attendance);

        return redirect()->back();
    }

    /**
     * 休憩終了打刻データの受け取り
     */
    protected function breakOut(): RedirectResponse
    {

        $user = auth()->user();
        $user->load('todayAttendanceRecord.breaks');

        $attendance = $user->todayAttendanceRecord;

        if (! $attendance || $user->attendance_status !== '休憩中') {
            return redirect()->back();
        }

        $this->attendanceService->breakOut($attendance);

        return redirect()->back();
    }
}
