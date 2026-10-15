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
            'date' => fn () => Carbon::today()->format('Y-m-d'),

            // 定時付近(8:45~9:15)の出勤時間
            'clock_in' => function (array $attributes) {
                return Carbon::instance(fake()->dateTimeBetween("{$attributes['date']} 08:45:00", "{$attributes['date']} 09:15:00"));
            },

            // 定時付近(17:30~19:00)の退勤時間
            'clock_out' => function (array $attributes) {
                return Carbon::instance(fake()->dateTimeBetween("{$attributes['date']} 17:30:00", "{$attributes['date']} 19:00:00"));
            },

            // 休憩時間(デフォルト)
            'total_break_time' => 60,

            // 労働時間
            'total_time' => function (array $attributes) {
                if (! isset($attributes['clock_in']) || ! isset($attributes['clock_out'])) {
                    return null;
                }
                $breakTime = $attributes['total_break_time'] ?? 60;

                return $attributes['clock_in']->diffInMinutes($attributes['clock_out']) - $breakTime;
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
            $clockIn = Carbon::instance(fake()->dateTimeBetween("{$today} 08:45:00", "{$today} 09:15:00"));

            return [
                'date' => $today,
                'clock_in' => $clockIn,
                'clock_out' => null,
                'total_break_time' => 0,
                'total_time' => null,
            ];
        });
    }
}
