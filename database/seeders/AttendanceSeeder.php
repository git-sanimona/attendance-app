<?php

namespace Database\Seeders;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;

class AttendanceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 先月の一日から今日までの日付を取得
        $firstDay = now()->subMonth()->startOfMonth();
        $today = Carbon::today()->format('Y-m-d');
        // 勤務日のリストを空のコレクションで用意
        $workDays = collect();

        // 先月の一日から、$dateが昨日まで、1日ずつ進めながら繰り返す
        for ($date = $firstDay->copy(); $date->lt(Carbon::today()); $date->addDay()) {
            // もし週末でなければ勤務日のリストに日付を追加
            if (! $date->isWeekend()) {
                $workDays->push($date->format('Y-m-d'));
            }
        }

        // 平日のみの勤怠レコードを作成。休憩回数が2回のレコードを20％の確率で発生。
        User::all()->each(function ($user) use ($workDays, $today) {
            AttendanceRecord::factory()
                ->count($workDays->count())
                ->sequence(fn (Sequence $sequence) => [
                    'date' => $workDays[$sequence->index],
                ])
                ->has(AttendanceBreak::factory()->sequenceBreak(1), 'breaks')
                ->afterCreating(function (AttendanceRecord $attendance) {
                    if (fake()->boolean(20)) {
                        AttendanceBreak::factory()
                            ->sequenceBreak(2)
                            ->for($attendance)
                            ->create();
                    }
                })
                ->recycle($user)
                ->create();

            // 今日のデータを勤務中で作成
            if (! Carbon::today()->isWeekend()) {
                AttendanceRecord::factory()
                    ->working()
                    ->recycle($user)
                    ->create([
                        'date' => $today,
                    ]);
            }
        });
    }
}
