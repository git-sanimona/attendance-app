<?php

namespace Database\Factories;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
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
            'break_in' => function (array $attributes) {
                // セットされたbreak_inがあったらそのまま値を返す
                if (isset($attributes['break_in'])) {
                    return $attributes['break_in'];
                }
                // $attributesがID(数値)かオブジェクトか判定して取得
                $attendance = $this->resolveAttendanceRecord($attributes);

                // 親の勤怠のclock_inの日付を取得(存在しなければ今日)
                $date = $attendance?->clock_in
                    ? Carbon::parse($attendance->clock_in)->format('Y-m-d')
                    : Carbon::today()->format('Y-m-d');

                return Carbon::parse("{$date} 12:00:00");
            },
            'break_out' => function (array $attributes) {
                // break_outのキーが渡されているか（勤務中でnullもtrue)確認
                if (array_key_exists('break_out', $attributes)) {
                    return $attributes['break_out'];
                }
                // break_inがCarbonのオブジェクトか判定。オブジェクトだったらそのまま渡す。違ったらCarbonにして渡す。
                $breakIn = $attributes['break_in'] instanceof Carbon
                    ? $attributes['break_in']
                    : Carbon::parse($attributes['break_in']);

                return $breakIn->copy()->addMinutes(60);
            },
        ];
    }

    // 任意の日時・長さで休憩を指定
    public function customBreak(string $time = '15:00', int $minutes = 15): static
    {
        return $this->state(function (array $attributes) use ($time, $minutes) {
            // $attributesがID(数値)かオブジェクトか判定して取得
            $attendance = $this->resolveAttendanceRecord($attributes);

            // 勤怠があれば出勤日時から日付を取得。なければ今日の日付を取得
            $date = $attendance?->clock_in
                ? Carbon::parse($attendance->clock_in)->format('Y-m-d')
                : Carbon::today()->format('Y-m-d');

            // 休憩時間を作成
            $breakIn = Carbon::parse("{$date} {$time}");

            return [
                'break_in' => $breakIn,
                'break_out' => $breakIn->copy()->addMinutes($minutes),
            ];
        });
    }

    // 休憩の順番に応じて時間をずらすState
    public function sequenceBreak(int $index = 1, ?int $minutes = null): static
    {
        return $this->state(function (array $attributes) use ($index, $minutes) {
            $attendance = $this->resolveAttendanceRecord($attributes);

            $date = $attendance?->clock_in
                ? Carbon::parse($attendance->clock_in)->format('Y-m-d')
                : Carbon::today()->format('Y-m-d');

            // 開始時刻
            $startBreakTime = [1 => '12:00:00', 2 => '15:00:00', 3 => '17:00:00'];
            $time = $startBreakTime[$index] ?? '17:00:00';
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

            // DBから直接キャスト済みの最新休憩レコード一覧を取得
            $breaks = $attendance->breaks()->get();

            // 休憩時間の計算処理(休憩終わりのデータがあれば休憩終了時間と休憩開始時間の差分を取得、なければ０)
            $totalBreakTime = $breaks->sum(function ($b) {
                if (! $b->break_out) {
                    return 0;
                }

                $breakIn = $b->break_in instanceof Carbon ? $b->break_in : Carbon::parse($b->break_in);
                $breakOut = $b->break_out instanceof Carbon ? $b->break_out : Carbon::parse($b->break_out);

                return $breakIn->diffInMinutes($breakOut);
            });

            // 労働時間の計算処理(勤怠の退勤データがあれば出勤時間と退勤時間の差分から休憩時間を引いて取得。なければnull)
            $clockIn = $attendance->clock_in instanceof Carbon
                ? $attendance->clock_in
                : Carbon::parse($attendance->clock_in);

            $clockOut = $attendance->clock_out
                ? ($attendance->clock_out instanceof Carbon ? $attendance->clock_out : Carbon::parse($attendance->clock_out))
                : null;

            $totalTime = $attendance->clock_out
                ? $clockIn->diffInMinutes($clockOut) - $totalBreakTime
                : null;

            // 勤怠データを更新
            $attendance->update([
                'total_break_time' => $totalBreakTime,
                'total_time' => $totalTime,
            ]);
        });
    }

    // $attributes['attendance_record_id']がID(数値)かオブジェクト（モデルかファクトリ）か判定
    private function resolveAttendanceRecord(array $attributes): ?AttendanceRecord
    {
        // 'attendance_record_id'の中身がモデルオブジェクトの場合は取得（なかったらnull）
        return ($attributes['attendance_record_id'] ?? null) instanceof AttendanceRecord
            ? $attributes['attendance_record_id']
            : null;
    }
}
