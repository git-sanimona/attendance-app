<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\ProposalBreak;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProposalBreak>
 */
class ProposalBreakFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // 紐づく申請と元の休憩実績の取得
            'application_id' => Application::factory(),
            'attendance_break_id' => AttendanceBreak::factory(),
            // 修正後の休憩開始時間
            'new_break_in' => function (array $attributes) {
                if (isset($attributes['new_break_in'])) {
                    return $attributes['new_break_in'];
                }

                $application = Application::find($attributes['application_id']);
                $date = $application ? Carbon::parse($application->new_date)->format('Y-m-d') : Carbon::today()->format('Y-m-d');

                return Carbon::parse("{$date} 12:00:00");
            },

            // 修正後の休憩終了時間
            'new_break_out' => function (array $attributes) {
                if (array_key_exists('new_break_out', $attributes)) {
                    return $attributes['new_break_out'];
                }

                $breakIn = $attributes['new_break_in'] instanceof Carbon
                    ? $attributes['new_break_in']
                    : Carbon::parse($attributes['new_break_in']);

                return $breakIn->copy()->addMinutes(60);
            },
        ];
    }

    // 休憩の順番に応じて修正案の時間をずらすState
    public function sequenceBreak(int $index = 1, ?int $minutes = null): static
    {
        return $this->state(function (array $attributes) use ($index, $minutes) {

            // Applicationのモデルインスタンスであればそのまま使う。なければnull。
            $application = $attributes['application_id'] instanceof Application
                ? $attributes['application_id']
                : null;

            $date = $application && $application->new_date
                ? Carbon::parse($application->new_date)->format('Y-m-d')
                : Carbon::today()->format('Y-m-d');

            $startBreak = [1 => '12:00:00', 2 => '15:00:00', 3 => '17:00:00'];
            $time = $startBreak[$index] ?? '17:00:00';
            $breakTime = $minutes ?? ($index === 1 ? 60 : 15);
            $breakIn = Carbon::parse("{$date} {$time}");

            return [
                'new_break_in' => $breakIn,
                'new_break_out' => $breakIn->copy()->addMinutes($breakTime),
            ];
        });
    }

    // 元となる休憩がなく新規で休憩案を追加
    public function newBreak(): static
    {
        return $this->state(fn () => [
            'attendance_break_id' => null,
        ]);
    }
}
