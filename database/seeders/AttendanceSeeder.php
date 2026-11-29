<?php

namespace Database\Seeders;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;

class AttendanceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // user1の固定テストデータ作成。
        $user1 = User::find(1);
        if ($user1) {
            // 過去５ヶ月分のデータ作成(各月で平日の15日分)
            for ($i = 5; $i >= 1; $i--) {
                $targetMonth = Carbon::now()->subMonths($i);
                $workDays = $this->getWorkDays($targetMonth, 15);

                foreach ($workDays as $date) {
                    $attendance = AttendanceRecord::factory()
                        ->for($user1)
                        ->normal($date)
                        ->has(AttendanceBreak::factory()->sequenceBreak(1), 'breaks')
                        ->create(['date' => $date]);

                }
            }

            // 今月のデータを作成
            $currentMonth = Carbon::now();
            $workDaysCurrent = collect($this->getWorkDays($currentMonth, 17))->shuffle();

            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 10)->toArray(), 'normal');
            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 3)->toArray(), 'overtime');
            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 2)->toArray(), 'late');
            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 1)->toArray(), 'earlyLeave');
            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 1)->toArray(), 'longWorking');
        }

        // 他ユーザーのテストデータ

        $users = User::where('id', '!=', 1)->get();

        foreach ($users as $user) {
            $startDate = Carbon::now()->subMonth()->startOfMonth();
            $endDate = Carbon::now()->subDay();
            $period = CarbonPeriod::create($startDate, $endDate);

            $workDays = [];
            foreach ($period as $date) {
                if ($date->isWeekday()) {
                    $workDays[] = $date->format('Y-m-d');
                }
            }

            foreach ($workDays as $date) {
                $factory = AttendanceRecord::factory()
                    ->for($user)
                    ->has(AttendanceBreak::factory()->sequenceBreak(1), 'breaks');

                if (fake()->boolean(20)) {
                    $factory = $factory->has(AttendanceBreak::factory()->sequenceBreak(2), 'breaks');
                }

                $factory->create(['date' => $date]);
            }

            $today = Carbon::today();
            if ($today->isWeekday()) {
                AttendanceRecord::factory()
                    ->working()
                    ->create(['user_id' => $user->id]);
            }
        }
    }

    // １ヶ月の平日から指定日数分を取得する
    private function getWorkDays(Carbon $month, int $limit): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $period = CarbonPeriod::create($start, $end);

        $weekdays = [];

        foreach ($period as $date) {
            if ($date->isWeekday()) {
                $weekdays[] = $date->format('Y-m-d');
            }
        }

        return collect($weekdays)->take($limit)->toArray();
    }

    // 平日配列を元に勤怠と休憩を作成するメソッド
    private function createAttendanceForMonth(User $user, array $workDays, string $state): void
    {
        if (empty($workDays)) {
            return;
        }

        foreach ($workDays as $date) {
            AttendanceRecord::factory()
                ->for($user)
                ->{$state}($date)
                ->has(AttendanceBreak::factory()->sequenceBreak(1), 'breaks')
                ->create(['date' => $date]);
        }
    }
}
