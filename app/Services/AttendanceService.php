<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\MonthlyAttendance;
use App\Models\SummaryReport;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    /**
     * 本日の打刻チェックと出勤データの登録
     */
    public function clockIn(int $userId): bool
    {
        return DB::transaction(function () use ($userId) {
            $today = Carbon::today()->format('Y-m-d');

            $exists = AttendanceRecord::where('user_id', $userId)
                ->whereDate('date', $today)
                ->exists();

            if ($exists) {
                return false;
            }

            AttendanceRecord::create([
                'user_id' => $userId,
                'date' => Carbon::today(),
                'clock_in' => Carbon::now(),
            ]);

            return true;
        });
    }

    /**
     * 退勤打刻処理（労働時間・休憩時間を計算して保存）
     */
    public function clockOut(AttendanceRecord $attendance, ?Carbon $clockOutTime = null): AttendanceRecord
    {
        return DB::transaction(function () use ($attendance, $clockOutTime) {

            if ($attendance->clock_out !== null) {
                return $attendance;
            }

            $now = $clockOutTime ?? now();

            $latestBreak = $attendance->breaks()
                ->whereNull('break_out')
                ->first();

            if ($latestBreak) {
                $latestBreak->update(['break_out' => $now]);
            }

            $attendance->clock_out = $now;

            $attendance->load('breaks');

            return $this->calculateTimeSave($attendance);
        });
    }

    /**
     * 休憩開始の打刻処理(休憩の打刻チェックとデータ登録)
     */
    public function breakIn(AttendanceRecord $attendance): bool
    {
        return DB::transaction(function () use ($attendance): bool {
            $hasBreak = $attendance->breaks()
                ->whereNull('break_out')
                ->exists();

            if ($hasBreak) {
                return false;
            }

            $attendance->breaks()->create([
                'break_in' => Carbon::now(),
            ]);

            return true;
        });
    }

    /**
     * 休憩終わりの打刻処理(休憩の打刻チェックとデータ登録)
     */
    public function breakOut(AttendanceRecord $attendance): bool
    {
        return DB::transaction(function () use ($attendance) {
            $latestBreak = $attendance->breaks()
                ->whereNull('break_out')
                ->first();

            if (! $latestBreak) {
                return false;
            }

            $latestBreak->update([
                'break_out' => Carbon::now(),
            ]);

            return true;
        });
    }

    /**
     * 紐づく休憩レコードから合計休憩時間を算出
     */
    public function calculateTotalBreakTime(AttendanceRecord $attendance): int
    {
        return $attendance->breaks->sum(function ($break) {
            if ($break->break_in && $break->break_out) {
                return $break->break_in->diffInMinutes($break->break_out);
            }

            return 0;
        });
    }

    /**
     * 出退勤時刻と合計休憩時間から実働時間を算出
     */
    public function calculateTotalTime(AttendanceRecord $attendance, int $totalBreakTime): ?int
    {
        if (! $attendance->clock_in || ! $attendance->clock_out) {
            return null;
        }

        $grossMinutes = $attendance->clock_in->diffInMinutes($attendance->clock_out);

        return max(0, $grossMinutes - $totalBreakTime);
    }

    /**
     * 勤怠の合計休憩時間と実労働時間の保存
     */
    public function calculateTimeSave(AttendanceRecord $attendance): AttendanceRecord
    {
        $totalBreakTime = $this->calculateTotalBreakTime($attendance);

        $totalTime = $this->calculateTotalTime($attendance, $totalBreakTime);

        $attendance->fill([
            'total_break_time' => $totalBreakTime,
            'total_time' => $totalTime,
        ]);

        $attendance->save();

        return $attendance;
    }

    /**
     * 一月の勤怠をコレクションで取得
     */
    public function getMonthlyAttendanceRecords(MonthlyAttendance $monthly): Collection
    {
        $startOfMonth = Carbon::parse($monthly->target_month);
        $endOfMonth = $startOfMonth->copy()->endOfMonth()->endOfDay();

        $monthlyRecords = $monthly->user
            ->attendanceRecords()
            ->with('user')
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->get();

        return $monthlyRecords;
    }

    /**
     * 残業時間（分）を算出する。
     */
    private function calculateOvertimeMinutes(Collection $records, MonthlyAttendance $monthly): int
    {
        $standardMinutes = 480;

        return $records->sum(function (AttendanceRecord $record) use ($standardMinutes) {
            $totalTime = $record->total_time ?? 0;

            return max(0, $totalTime - $standardMinutes);
        });
    }

    /**
     * 一月の勤怠の集計値(労働時間、残業時間、遅刻回数、早退回数、長時間労働勤務日数)の算出、保存
     */
    public function monthlyTotals(MonthlyAttendance $monthly): MonthlyAttendance
    {
        $records = $this->getMonthlyAttendanceRecords($monthly);

        $workMinutes = $records->sum('total_time');
        $overtime = $this->calculateOvertimeMinutes($records, $monthly);

        $lateCount = $records->filter(
            fn (AttendanceRecord $record): bool => $record->isLate()
        )->count();

        $earlyLeaveCount = $records->filter(
            fn (AttendanceRecord $record): bool => $record->isEarlyLeave()
        )->count();

        $longWorkCount = $records->filter(
            fn (AttendanceRecord $record): bool => ($record->total_time ?? 0) > 600
        )->count();

        $monthly->update([
            'work_minutes' => $workMinutes,
            'overtime' => $overtime,
            'late_count' => $lateCount,
            'early_leave_count' => $earlyLeaveCount,
            'long_work_count' => $longWorkCount,
        ]);

        return $monthly;
    }

    /**
     * 指定期間のサマリーレポートを集計・保存する
     */
    public function createSummaryReport(User $user, Carbon $startDate, Carbon $endDate): SummaryReport
    {
        $start = $startDate->copy()->startOfMonth()->format('Y-m-d');
        $end = $endDate->copy()->endOfMonth()->format('Y-m-d');

        $monthlyAttendances = $user->monthlyAttendances()
            ->whereBetween('target_month', [$start, $end])
            ->get();

        $totalWorkMinutes = (int) $monthlyAttendances->sum('work_minutes');
        $totalOvertimeMinutes = (int) $monthlyAttendances->sum('overtime');

        $workDaysCount = $user->attendanceRecords()
            ->whereBetween('date', [$start, $end])
            ->count();

        $avgWorkMinutes = $workDaysCount > 0
            ? (int) round($totalWorkMinutes / $workDaysCount)
            : 0;

        return SummaryReport::updateOrCreate(
            [
                'user_id' => $user->id,
                'start_date' => $start,
                'end_date' => $end,
            ],
            [
                'total_work_minutes' => $totalWorkMinutes,
                'total_overtime_minutes' => $totalOvertimeMinutes,
                'avg_work_minutes' => $avgWorkMinutes,
            ]
        );
    }
}
