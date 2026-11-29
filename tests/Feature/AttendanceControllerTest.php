<?php

namespace Tests\Feature;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceControllerTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    use RefreshDatabase;

    /** @test */
    public function 勤怠打刻画面で現在の日時情報が_u_iと同じ形式で出力されている(): void
    {
        $user = User::factory()->create();
        $now = Carbon::now();
        $formattedDate = $now->isoFormat('YYYY年M月D日(ddd)');
        $formattedTime = $now->format('H:i');

        $response = $this->actingAs($user)->get(route('attendance.create'));

        $response->assertStatus(200);
        $response->assertSee($formattedDate);
        $response->assertSee($formattedTime);
    }

    /** @test */
    public function 勤務外の場合、勤怠ステータスが正しく表示される(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('attendance.create'));

        $response->assertStatus(200);
        $response->assertSee('勤務外');
    }

    /** @test */
    public function 出勤中の場合、勤怠ステータスが正しく表示される(): void
    {
        $user = User::factory()->has(AttendanceRecord::factory()->working())->create();

        $response = $this->actingAs($user)->get(route('attendance.create'));

        $response->assertStatus(200);
        $response->assertSee('出勤中');
    }

    /** @test */
    public function 休憩中の場合、勤怠ステータスが正しく表示される(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()->working()->create([
            'user_id' => $user->id,
        ]);
        AttendanceBreak::factory()->breaking()->create([
            'attendance_record_id' => $attendance->id,
        ]);

        $response = $this->actingAs($user)->get(route('attendance.create'));

        $response->assertStatus(200);
        $response->assertSee('休憩中');
    }

    /** @test */
    public function 退勤済の場合、勤怠ステータスが正しく表示される(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->get(route('attendance.create'));

        $response->assertStatus(200);
        $response->assertSee('退勤済');
    }

    /** @test */
    public function 出勤ボタンが正しく機能する(): void
    {
        $user = User::factory()->create();
        $now = Carbon::now();

        $response = $this->actingAs($user)
            ->from(route('attendance.create'))
            ->post(route('attendance.store'), [
                'action' => 'clock_in',
            ]);

        $response->assertRedirect(route('attendance.create'));
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => $now->format('Y-m-d 00:00:00'),
            'clock_in' => $now->format('Y-m-d H:i:s'),
        ]);

        $response = $this->actingAs($user)
            ->get(route('attendance.create'));

        $response->assertStatus(200);
        $response->assertSee('出勤中');
    }

    /** @test */
    public function 出勤は一日一回のみできる(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->from(route('attendance.create'))
            ->post(route('attendance.store'), [
                'action' => 'clock_in',
            ]);

        $response->assertRedirect(route('attendance.create'));
        $this->assertDatabaseCount('attendance_records', 1);

        $response = $this->actingAs($user)
            ->get(route('attendance.create'));
        $response->assertStatus(200);
        $response->assertDontSee('出勤');
    }

    /** @test */
    public function 出勤時刻が勤怠一覧画面で確認できる(): void
    {
        $user = User::factory()->create();
        $date = Carbon::today()->format('Y-m-d');
        $clockIn = Carbon::parse("$date 9:00:00");
        $attendance = AttendanceRecord::factory()->working()
            ->create([
                'user_id' => $user->id,
                'date' => $date,
                'clock_in' => $clockIn,
            ]);

        $response = $this->actingAs($user)
            ->get(route('attendance.index'));
        $response->assertStatus(200);
        $response->assertSee($clockIn->format('H:i'));
    }

    /** @test */
    public function 休憩ボタンが正しく機能する(): void
    {
        $user = User::factory()->create();

        $attendance = AttendanceRecord::factory()
            ->working()
            ->create([
                'user_id' => $user->id,
            ]);

        $breakIn = Carbon::today()->setTime(12, 0, 0);
        Carbon::setTestNow($breakIn);

        try {

            $response = $this->actingAs($user)
                ->from(route('attendance.create'))
                ->post(route('attendance.store'), [
                    'action' => 'break_in',
                ]);

            $response->assertRedirect(route('attendance.create'));
            $this->assertDatabaseHas('attendance_breaks', [
                'attendance_record_id' => $attendance->id,
                'break_in' => $breakIn,
            ]);

            $response = $this->actingAs($user)
                ->get(route('attendance.create'));

            $response->assertStatus(200);
            $response->assertSee('休憩中');
        } finally {
            Carbon::setTestNow();
        }
    }

    /** @test */
    public function 休憩は1日に何回でもできる(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->working()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->get(route('attendance.create'));

        $response->assertStatus(200);
        $response->assertSee('休憩入');
    }

    /** @test */
    public function 休憩時刻が勤怠一覧画面で確認できる(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()->working()
            ->create([
                'user_id' => $user->id,
            ]);
        $break = AttendanceBreak::factory()->create([
            'attendance_record_id' => $attendance->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('attendance.index'));

        $response->assertStatus(200);
        $response->assertSee($attendance->date->format('Y/m/d'));
        $response->assertSee('1:00');
    }

    /** @test */
    public function 退勤ボタンが正しく機能する(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()->working()->create(['user_id' => $user->id]);

        $clockOut = Carbon::today()->setTime(18, 0, 0);
        Carbon::setTestNow($clockOut);

        try {
            $response = $this->actingAs($user)
                ->from(route('attendance.create'))
                ->post(route('attendance.store'), [
                    'action' => 'clock_out',
                ]);

            $response->assertRedirect(route('attendance.create'));
            $this->assertDatabaseHas('attendance_records', [
                'user_id' => $user->id,
                'date' => Carbon::today(),
                'clock_out' => $clockOut,
            ]);

            $response = $this->actingAs($user)
                ->get(route('attendance.create'));

            $response->assertStatus(200);
            $response->assertSee('退勤済');
        } finally {
            Carbon::setTestNow();
        }
    }

    /** @test */
    public function 退勤時刻が勤怠一覧画面で確認できる(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->get(route('attendance.index'));

        $response->assertStatus(200);
        $response->assertSee($attendance->clock_out->format('H:i'));
    }
}
