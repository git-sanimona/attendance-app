<?php

namespace Database\Seeders;

use App\Models\Application;
use App\Models\AttendanceBreak;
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
        // 過去の退勤済み勤怠データを取得
        $attendances = AttendanceRecord::whereNotNull('clock_out')->get();
        // 過去勤怠データが空の場合は処理をスキップ
        if ($attendances->isEmpty()) {
            return;
        }

        // 承認待ちの修正申請を作成
        foreach ($attendances as $attendance) {
            if (fake()->boolean(20)) {
                $application = Application::factory()
                    ->pending()
                    ->create([
                        'user_id' => $attendance->user_id,
                        'attendance_record_id' => $attendance->id,
                        'new_date' => $attendance->date,
                    ]);

                // 紐づく休憩データがあれば、その休憩の修正案も作成
                $attendance->breaks->each(function (AttendanceBreak $break, int $index) use ($application) {
                    ProposalBreak::factory()
                        ->sequenceBreak($index + 1)
                        ->for($application)
                        ->create([
                            'attendance_break_id' => $break->id,
                        ]);
                });
            }
            // さらに10％の確率で承認済みの申請を作成
            elseif (fake()->boolean(10)) {
                $application = Application::factory()
                    ->approved()
                    ->create([
                        'user_id' => $attendance->user_id,
                        'attendance_record_id' => $attendance->id,
                        'new_date' => $attendance->date,
                    ]);

                // 承認済みの休憩の提案を作成
                $attendance->breaks->each(function (AttendanceBreak $break, int $index) use ($application) {
                    ProposalBreak::factory()
                        ->sequenceBreak($index + 1)
                        ->for($application)
                        ->create([
                            'attendance_break_id' => $break->id,
                        ]);
                });
            }
        }
    }
}
