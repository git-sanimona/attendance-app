<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\ProposalBreak;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceRecordControllerTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    use RefreshDatabase;

    /** @test */
    public function 自分が行った勤怠情報が全て表示されている(): void
    {
        $user = User::factory()->create();
        AttendanceRecord::factory()
            ->count(3)
            ->state(new Sequence(
                ['date' => Carbon::today()->subDays(2)->format('Y-m-d')],
                ['date' => Carbon::today()->subDay()->format('Y-m-d')],
                ['date' => Carbon::today()->format('Y-m-d')],
            ))
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($user)
            ->get(route('attendance.index'));

        $response->assertStatus(200);
        $response->assertViewHas('formattedAttendanceRecords');
    }

    /** @test */
    public function 勤怠一覧画面に遷移した際に現在の月が表示される(): void
    {
        $user = User::factory()->create();
        $current = Carbon::today();

        $response = $this->actingAs($user)
            ->get(route('attendance.index'));

        $response->assertStatus(200);
        $response->assertViewHas('date', $current);
    }

    /** @test */
    public function 「前月」を押下した時に表示月の前月の情報が表示される(): void
    {
        $user = User::factory()->create();
        $previousMonth = Carbon::today()->subMonth();
        AttendanceRecord::factory()
            ->count(3)
            ->state(new Sequence(
                ['date' => $previousMonth->copy()->subDays(2)->format('Y-m-d')],
                ['date' => $previousMonth->copy()->subDay()->format('Y-m-d')],
                ['date' => $previousMonth->copy()->format('Y-m-d')],
            ))
            ->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->get(route('attendance.index', [
                'date' => $previousMonth->format('Y-m-d'),
            ]));

        $response->assertStatus(200);
        $response->assertViewHas('date', $previousMonth);
        $response->assertViewHas('formattedAttendanceRecords');
    }

    public function 「翌月」を押下した時に表示月の前月の情報が表示される(): void
    {
        $user = User::factory()->create();
        $nextMonth = Carbon::today()->addMonth();
        AttendanceRecord::factory()
            ->count(3)
            ->state(new Sequence(
                ['date' => $nextMonth->copy()->subDays(2)->format('Y-m-d')],
                ['date' => $nextMonth->copy()->subDay()->format('Y-m-d')],
                ['date' => $nextMonth->copy()->format('Y-m-d')],
            ))
            ->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->get(route('attendance.index', [
                'date' => $nextMonth->format('Y-m-d'),
            ]));

        $response->assertStatus(200);
        $response->assertViewHas('date', $nextMonth);
        $response->assertViewHas('formattedAttendanceRecords');
    }

    /** @test */
    public function 「詳細」を押下すると、その日の勤怠詳細画面に遷移する(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($user)
            ->get(route('attendance.show', $attendance->id));

        $response->assertStatus(200);
        $response->assertViewIs('user.user-detail');
        $response->assertViewHas('data');
    }

    /** @test */
    public function 勤怠詳細画面の「名前」がログインユーザーの氏名になっている(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($user)
            ->get(route('attendance.show', $attendance->id));

        $response->assertStatus(200);
        $response->assertSee($attendance->name);
    }

    /** @test */
    public function 勤怠詳細画面の「日付」が選択した日付になっている(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($user)
            ->get(route('attendance.show', $attendance->id));

        $response->assertStatus(200);
        $response->assertSee(Carbon::parse($attendance->date)->format('m月d日'));
    }

    /** @test */
    public function 「出勤・退勤」にて記されている時間がログインユーザーの打刻と一致している(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($user)
            ->get(route('attendance.show', $attendance->id));

        $response->assertStatus(200);
        $response->assertSee($attendance->clock_in->format('H:i'));
        $response->assertSee($attendance->clock_out->format('H:i'));
    }

    /** @test */
    public function 「休憩」にて記されている時間がログインユーザーの打刻と一致している(): void
    {
        $user = User::factory()->create();
        $date = Carbon::today();
        $attendance = AttendanceRecord::factory()->create(['user_id' => $user->id]);
        $break = AttendanceBreak::factory()
            ->state([
                'break_in' => $date->copy()->setTime(12, 0, 0),
                'break_out' => $date->copy()->setTime(13, 0, 0),
            ])->create([
                'attendance_record_id' => $attendance->id,
            ]);

        $response = $this->actingAs($user)
            ->get(route('attendance.show', $attendance->id));

        $response->assertStatus(200);
        $response->assertSee($break->break_in->format('H:i'));
        $response->assertSee($break->break_out->format('H:i'));
    }

    /** @test */
    public function 出勤時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $user = User::factory()->create();
        $date = Carbon::today()->format('Y-m-d');
        $clockIn = "$date 19:30:00";
        $attendance = AttendanceRecord::factory()
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($user)
            ->post(route('detail.store', $attendance->id), [
                'new_clock_in' => $clockIn,
            ]);

        $response->assertSessionHasErrors('new_clock_in');
    }

    /** @test */
    public function 休憩開始時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $user = User::factory()->create();

        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($user)
            ->post(route('detail.store', $attendance->id), [
                'new_clock_in' => '09:00',
                'new_clock_out' => '18:00',
                'new_break_in' => ['18:30'],
                'new_break_out' => ['18:45'],
                'comment' => '打刻修正の申請',
            ]);

        $response->assertSessionHasErrors('new_break_in.*');
    }

    /** @test */
    public function 休憩終了時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $user = User::factory()->create();

        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($user)
            ->post(route('detail.store', $attendance->id), [
                'new_clock_in' => '09:00',
                'new_clock_out' => '18:00',
                'new_break_in' => ['12:00'],
                'new_break_out' => ['19:30'],
                'comment' => '打刻修正の申請',
            ]);

        $response->assertSessionHasErrors('new_break_out.*');
    }

    /** @test */
    public function 備考欄が未入力の場合のエラーメッセージが表示される(): void
    {
        $user = User::factory()->create();

        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($user)
            ->post(route('detail.store', $attendance->id), [
                'new_clock_in' => '09:00',
                'new_clock_out' => '18:00',
                'new_break_in' => ['12:00'],
                'new_break_out' => ['19:30'],
                'comment' => '',
            ]);

        $response->assertSessionHasErrors('comment');
    }

    /** @test */
    public function 修正申請処理が実行される(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()->create(['user_id' => $user->id]);
        $application = Application::factory()
            ->create([
                'user_id' => $user->id,
                'attendance_record_id' => $attendance->id,
            ]);
        $break = ProposalBreak::factory()->create([
            'application_id' => $application->id,
            'new_break_in' => '13:00',
            'new_break_out' => '14:00',
        ]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)
            ->post(route('application.update', $application), [
                'clock_in' => $application->new_clock_in,
                'clock_out' => $application->new_clock_out,
                'break_in' => [$break->new_break_in],
                'break_out' => [$break->new_break_out],
                'comment' => $application->comment,
            ]);

        $response->assertRedirect(route('stamp.requestIndex'));

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendance->id,
            'clock_in' => $application->new_clock_in,
            'clock_out' => $application->new_clock_out,
            'comment' => $application->comment,
        ]);

        $this->assertDatabaseHas('attendance_breaks', [
            'attendance_record_id' => $attendance->id,
            'break_in' => $break->new_break_in,
            'break_out' => $break->new_break_out,
        ]);
    }

    /** @test */
    public function 「承認待ち」にログインユーザーが行った申請が全て表示されている(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->post(route('detail.store', $attendance), [
                'new_clock_in' => '07:00',
                'new_clock_out' => '16:30',
                'comment' => 'テスト',
            ]);

        $response->assertRedirect(route('stamp.requestIndex'));

        $this->assertDatabaseHas('applications', [
            'user_id' => $user->id,
            'attendance_record_id' => $attendance->id,
            'approval_status' => Application::STATUS_PENDING,
            'comment' => 'テスト',
        ]);
    }

    /** @test */
    public function 「承認済み」に管理者が承認した修正申請が全て表示されている(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()->create(['user_id' => $user->id]);
        $application = Application::factory()
            ->create([
                'user_id' => $user->id,
                'attendance_record_id' => $attendance->id,
                'approval_status' => Application::STATUS_PENDING,
                'comment' => '承認テストコメント',
            ]);
        $break = ProposalBreak::factory()->create([
            'application_id' => $application->id,
            'new_break_in' => '13:00',
            'new_break_out' => '14:00',
        ]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)
            ->post(route('application.update', $application), [
                'clock_in' => $application->new_clock_in,
                'clock_out' => $application->new_clock_out,
                'break_in' => [$break->new_break_in],
                'break_out' => [$break->new_break_out],
                'comment' => $application->comment,
            ]);

        $response->assertRedirect(route('stamp.requestIndex'));

        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'user_id' => $user->id,
            'attendance_record_id' => $attendance->id,
            'approval_status' => Application::STATUS_APPROVED,
            'comment' => $application->comment,
        ]);
    }

    /** @test */
    public function 各申請の「詳細」を押下すると勤怠詳細画面に遷移する(): void
    {
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create(['user_id' => $user->id]);
        $application = Application::factory()
            ->create([
                'user_id' => $user->id,
                'attendance_record_id' => $attendance->id,
                'comment' => '詳細テストコメント',
            ]);

        $response = $this->actingAs($user)
            ->get(route('application.show', $application));

        $response->assertStatus(200);
        $response->assertViewIs('user.user-detail');
        $response->assertViewHas('data');
    }
}
