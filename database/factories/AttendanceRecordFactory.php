<?php

namespace Database\Factories;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {

        return [
            'user_id' => User::factory(),

            // 指定がなければ今日を出勤日として取得
            'date' => Carbon::today()->format('Y-m-d'),

            // 定時付近(8:45~9:00)の出勤時間
            'clock_in' => function (array $attributes) {
                return Carbon::instance(fake()->dateTimeBetween("{$attributes['date']} 08:45:00", "{$attributes['date']} 09:00:00"));
            },

            // 定時付近(18:00~18:15)の退勤時間
            'clock_out' => function (array $attributes) {
                return Carbon::instance(fake()->dateTimeBetween("{$attributes['date']} 18:00:00", "{$attributes['date']} 18:15:00"));
            },

            // 休憩時間(デフォルト)
            'total_break_time' => 60,

            // 労働時間
            'total_time' => function (array $attributes) {
                if (! isset($attributes['clock_in']) || ! isset($attributes['clock_out'])) {
                    return null;
                }
                $breakTime = $attributes['total_break_time'] ?? 60;

                $clockIn = $attributes['clock_in'] instanceof Carbon
                    ? $attributes['clock_in']
                    : Carbon::parse($attributes['clock_in']);

                $clockOut = $attributes['clock_out'] instanceof Carbon
                    ? $attributes['clock_out']
                    : Carbon::parse($attributes['clock_out']);

                return $clockIn->diffInMinutes($clockOut) - $breakTime;
            },

            // コメント
            'comment' => null,
        ];
    }

    // 勤務中のStateメソッド
    public function working(): static
    {
        return $this->state(function (array $attributes) {
            $today = Carbon::today()->format('Y-m-d');
            $clockIn = Carbon::instance(fake()->dateTimeBetween("{$today} 08:45:00", "{$today} 09:00:00"));

            return [
                'date' => $today,
                'clock_in' => $clockIn,
                'clock_out' => null,
                'total_break_time' => 0,
                'total_time' => null,
            ];
        });
    }

    // 通常業務(時間固定　9:00~18:00)
    public function normal(?string $date = null): static
    {
        $targetDate = $date ?? Carbon::today()->format('Y-m-d');

        return $this->state(fn (array $attributes) => [
            'date' => $targetDate,
            'clock_in' => "{$targetDate} 09:00:00",
            'clock_out' => "{$targetDate} 18:00:00",
        ]);
    }

    // 残業(9:00~20:00)
    public function overtime(?string $date = null): static
    {
        $targetDate = $date ?? Carbon::today()->format('Y-m-d');

        return $this->state(fn (array $attributes) => [
            'date' => $targetDate,
            'clock_in' => "{$targetDate} 09:00:00",
            'clock_out' => "{$targetDate} 20:00:00",
        ]);
    }

    // 遅刻(9:30~18:00)
    public function late(?string $date = null): static
    {
        $targetDate = $date ?? Carbon::today()->format('Y-m-d');

        return $this->state(fn (array $attributes) => [
            'date' => $targetDate,
            'clock_in' => "{$targetDate} 09:30:00",
            'clock_out' => "{$targetDate} 18:00:00",
        ]);
    }

    // 早退(9:00~17:00)
    public function earlyLeave(?string $date = null): static
    {
        $targetDate = $date ?? Carbon::today()->format('Y-m-d');

        return $this->state(fn (array $attributes) => [
            'date' => $targetDate,
            'clock_in' => "{$targetDate} 09:00:00",
            'clock_out' => "{$targetDate} 17:00:00",
        ]);
    }

    // 長時間労働(8:00~21:00)
    public function longWorking(?string $date = null): static
    {
        $targetDate = $date ?? Carbon::today()->format('Y-m-d');

        return $this->state(fn (array $attributes) => [
            'date' => $targetDate,
            'clock_in' => "{$targetDate} 08:00:00",
            'clock_out' => "{$targetDate} 21:00:00",
        ]);
    }
}
