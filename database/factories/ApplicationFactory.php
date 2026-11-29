<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\ProposalBreak;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // 申請を行うユーザーの取得
            'user_id' => User::factory(),
            // 対象勤怠の取得
            'attendance_record_id' => AttendanceRecord::factory(),
            // 承認ステータスのデフォルトを承認待ち(０)に設定
            'approval_status' => Application::STATUS_PENDING,
            // 修正後の日付(親勤怠の日付があればその日付を、なければ今日の日付を返す)
            'new_date' => function (array $attributes) {
                $attendance = AttendanceRecord::find($attributes['attendance_record_id']);

                return $attendance ? $attendance->date : Carbon::today()->format('Y-m-d');
            },
            // 修正後の出勤時間(定時前の　8:30)
            'new_clock_in' => function (array $attributes) {
                $date = $attributes['new_date'] instanceof Carbon
                    ? $attributes['new_date']->format('Y-m-d')
                    : $attributes['new_date'];

                return Carbon::parse("{$date} 08:30:00");
            },
            // 修正後の退勤時間
            'new_clock_out' => function (array $attributes) {
                $date = $attributes['new_date'] instanceof Carbon
                    ? $attributes['new_date']->format('Y-m-d')
                    : $attributes['new_date'];

                return Carbon::parse("{$date} 18:30:00");
            },
            // 修正理由のコメント
            'comment' => fn () => fake()->realText(30),
            // 申請日時
            'application_date' => fn () => Carbon::instance(fake()->dateTimeBetween('-7 days', 'now')),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Application $application) {
            // 親（Application）に紐づく元々の勤怠データの休憩を取得してループ
            if ($application->attendanceRecord) {
                $application->attendanceRecord->breaks->each(function ($break, $index) use ($application) {

                    $date = Carbon::parse($application->new_date)->format('Y-m-d');
                    $breakIn = $break->break_in ? Carbon::parse($break->break_in) : null;
                    $breakOut = $break->break_out ? Carbon::parse($break->break_out) : null;

                    ProposalBreak::factory()
                        ->sequenceBreak($index + 1)
                        ->create([
                            'application_id' => $application->id,
                            'attendance_break_id' => $break->id,
                            'new_break_in' => $breakIn ? Carbon::parse("{$date} ".$breakIn->format('H:i:s')) : Carbon::parse("{$date} 12:00:00"),
                            'new_break_out' => $breakOut ? Carbon::parse("{$date} ".$breakOut->format('H:i:s')) : Carbon::parse("{$date} 12:50:00"),
                        ]);
                });
            }
        });
    }

    // 承認待ちのState
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'approval_status' => Application::STATUS_PENDING,
        ]);
    }

    // 承認済みのState
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'approval_status' => Application::STATUS_APPROVED,
        ])->afterCreating(function (Application $application) {
            $application->attendanceRecord->update([
                'clock_in' => $application->new_clock_in,
                'clock_out' => $application->new_clock_out,
                'comment' => $application->comment,
            ]);
        });
    }
}
