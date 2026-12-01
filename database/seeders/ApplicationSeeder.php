<?php

namespace Database\Seeders;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\ProposalBreak;
use Illuminate\Database\Seeder;

class ApplicationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $attendances = AttendanceRecord::whereNotNull('clock_out')->get();
        if ($attendances->isEmpty()) {
            return;
        }

        foreach ($attendances as $attendance) {
            if (fake()->boolean(10)) {
                $application = Application::factory()
                    ->pending()
                    ->create([
                        'user_id' => $attendance->user_id,
                        'attendance_record_id' => $attendance->id,
                        'new_date' => $attendance->date,
                    ]);

                if (fake()->boolean(40)) {
                    ProposalBreak::factory()
                        ->newBreak()
                        ->sequenceBreak(2, 15)
                        ->create([
                            'application_id' => $application->id,
                        ]);
                }
            } elseif (fake()->boolean(10)) {
                $application = Application::factory()
                    ->approved()
                    ->create([
                        'user_id' => $attendance->user_id,
                        'attendance_record_id' => $attendance->id,
                        'new_date' => $attendance->date,
                    ]);
            }
        }
    }
}
