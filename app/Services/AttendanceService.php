<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    // 本日の打刻チェックと出勤データの登録
    public function clockIn(int $userId): bool
    {
        return DB::transaction(function () use ($userId) {
            $today = Carbon::today()->format('Y-m-d');

            $exists = AttendanceRecord::where('user_id', $userId)
                ->whereDate('date', $today)
                ->exists();

            // 今日の勤務データがあれば既に出勤済み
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

            // 退勤済みだったらそのまま返す
            if ($attendance->clock_out !== null) {
                return $attendance;
            }

            $now = $clockOutTime ?? now();

            // 休憩終了データがない(休憩中)で退勤を押したら休憩を自動終了
            $latestBreak = $attendance->breaks()
                ->whereNull('break_out')
                ->first();

            if ($latestBreak) {
                $latestBreak->update(['break_out' => $now]);
            }

            // 退勤時刻を設定
            $attendance->clock_out = $now;

            // 休憩データを再取得して実働勤務時間と休憩時間を計算、保存する。
            $attendance->load('breaks');

            return $this->calculateTimeSave($attendance);
        });
    }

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

    // 紐づく休憩レコードから合計休憩時間を算出
    public function calculateTotalBreakTime(AttendanceRecord $attendance): int
    {
        return $attendance->breaks->sum(function ($break) {
            if ($break->break_in && $break->break_out) {
                return $break->break_in->diffInMinutes($break->break_out);
            }

            return 0;
        });
    }

    // 出退勤時刻と合計休憩時間から実働時間を算出
    public function calculateTotalTime(AttendanceRecord $attendance, int $totalBreakTime): ?int
    {
        if (! $attendance->clock_in || ! $attendance->clock_out) {
            return null;
        }

        $grossMinutes = $attendance->clock_in->diffInMinutes($attendance->clock_out);

        return max(0, $grossMinutes - $totalBreakTime);
    }

    // 勤怠の合計休憩時間と実労働時間の保存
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
}
