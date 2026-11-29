<?php

namespace Database\Factories;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceBreak>
 */
class AttendanceBreakFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // 1回目の基本休憩(12:00~13:00)
        return [
            'attendance_record_id' => AttendanceRecord::factory(),
            'break_in' => Carbon::today()->setTime(12, 0, 0),
            'break_out' => Carbon::today()->setTime(13, 0, 0),
        ];
    }

    // 休憩の順番に応じて時間をずらすState
    public function sequenceBreak(int $index = 1, ?int $minutes = null): static
    {
        return $this->state(function (array $attributes, ?AttendanceRecord $attendance) use ($index, $minutes) {

            $date = ($attendance instanceof AttendanceRecord && $attendance->date)
                ? Carbon::parse($attendance->date)->format('Y-m-d')
                : Carbon::today()->format('Y-m-d');

            // 開始時刻
            $startBreakTime = [1 => '12:00:00', 2 => '15:00:00', 3 => '17:00:00'];
            $time = $startBreakTime[$index] ?? '17:00:00';
            // 休憩時間
            $breakMinutes = $minutes ?? ($index === 1 ? 60 : 15);

            $breakIn = Carbon::parse("{$date} {$time}");

            return [
                'break_in' => $breakIn,
                'break_out' => $breakIn->copy()->addMinutes($breakMinutes),
            ];
        });
    }

    // 休憩中の状態を生成するStateメソッド
    public function breaking(): static
    {
        return $this->state(fn (array $attributes) => [
            'break_out' => null,
        ]);
    }

    // 休憩データ作成後に勤怠レコードの休憩時間と労働時間を更新
    public function configure(): static
    {
        return $this->afterCreating(function (AttendanceBreak $break) {

            // 休憩に紐づく勤怠データを取得
            $attendance = $break->attendanceRecord;

            // 勤怠データがなかったら処理を終了する。
            if (! $attendance) {
                return;
            }

            // サービスクラスをコンテナから取得して実行
            app(AttendanceService::class)->calculateTimeSave($attendance);
        });
    }
}
