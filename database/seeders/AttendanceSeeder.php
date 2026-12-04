<?php

namespace Database\Seeders;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\MonthlyAttendance;
use App\Models\User;
use App\Services\AttendanceService;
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
        $service = app(AttendanceService::class);

        $user1 = User::find(1);

        // user1のテストデータ作成
        if ($user1) {

            $targetMonths = collect();

            for ($i = 5; $i >= 1; $i--) {
                $targetMonth = Carbon::now()->subMonths($i)->startOfMonth();
                $targetMonths->push($targetMonth->copy());

                $workDays = $this->getWorkDays($targetMonth, 15);
                $this->createAttendanceForMonth($user1, $workDays, 'normal', $service);

            }

            $currentMonth = Carbon::now()->startOfMonth();
            $targetMonths->push($currentMonth->copy());
            $workDaysCurrent = collect($this->getWorkDays($currentMonth, 17))->shuffle();

            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 10)->toArray(), 'normal', $service);
            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 3)->toArray(), 'overtime', $service);
            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 2)->toArray(), 'late', $service);
            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 1)->toArray(), 'earlyLeave', $service);
            $this->createAttendanceForMonth($user1, $workDaysCurrent->splice(0, 1)->toArray(), 'longWorking', $service);

            foreach ($targetMonths as $month) {
                $monthly = MonthlyAttendance::firstOrCreate([
                    'user_id' => $user1->id,
                    'target_month' => $month->toDateString(),
                ]);

                $service->monthlyTotals($monthly);
            }
        }

        // 他userのテストデータ作成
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

            $lastDate = $today->copy()->startOfMonth();

            foreach ([$startDate->copy(), $lastDate] as $month) {
                $monthly = MonthlyAttendance::firstOrCreate([
                    'user_id' => $user->id,
                    'target_month' => $month->toDateString(),
                ]);

                $service->monthlyTotals($monthly);
            }
        }
    }

    /*
     *１ヶ月の平日から指定日数分を取得する
     */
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
    private function createAttendanceForMonth(User $user, array $workDays, string $state, AttendanceService $service): void
    {
        if (empty($workDays)) {
            return;
        }

        foreach ($workDays as $date) {
            $attendance = AttendanceRecord::factory()
                ->for($user)
                ->{$state}($date)
                ->has(AttendanceBreak::factory()->sequenceBreak(1), 'breaks')
                ->create(['date' => $date]);

            $service->calculateTimeSave($attendance);
        }
    }
}
