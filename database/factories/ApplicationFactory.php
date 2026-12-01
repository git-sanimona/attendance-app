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
        $date = Carbon::today()->format('Y-m-d');

        return [
            'user_id' => User::factory(),
            'attendance_record_id' => AttendanceRecord::factory(),
            'approval_status' => Application::STATUS_PENDING,
            'new_date' => function (array $attributes) {
                $attendance = AttendanceRecord::find($attributes['attendance_record_id']);

                return $attendance ? $attendance->date : Carbon::today()->format('Y-m-d');
            },
            'new_clock_in' => function (array $attributes) {
                $date = $attributes['new_date'] instanceof Carbon
                    ? $attributes['new_date']->format('Y-m-d')
                    : $attributes['new_date'];

                return Carbon::parse("{$date} 08:30:00");
            },
            'new_clock_out' => function (array $attributes) {
                $date = $attributes['new_date'] instanceof Carbon
                    ? $attributes['new_date']->format('Y-m-d')
                    : $attributes['new_date'];

                return Carbon::parse("{$date} 18:30:00");
            },
            'comment' => fn () => fake()->realText(30),
            'application_date' => fn () => Carbon::instance(fake()->dateTimeBetween('-7 days', 'now')),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Application $application) {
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
