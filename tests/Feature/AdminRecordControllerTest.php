<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRecordControllerTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    use RefreshDatabase;

    /** @test */
    public function その日になされた全ユーザーの勤怠情報が正確に確認できる(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $users = User::factory()->count(3)->create();
        foreach ($users as $user) {
            $attendance = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                    'date' => Carbon::today(),
                ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('admin.index'));

        $response->assertStatus(200);
        $response->assertViewHas(['date', 'users', 'attendanceRecords']);
    }

    /** @test */
    public function 遷移した際に現在の日付が表示される(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $users = User::factory()->count(3)->create();
        $today = Carbon::today();
        foreach ($users as $user) {
            $attendance = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                    'date' => $today,
                ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('admin.index'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-attendance-list');
        $response->assertSee($today->format('Y/m/d'));
    }

    /** @test */
    public function 「前日」を押下した時に前の日の勤怠情報が表示される(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $users = User::factory()->count(3)->create();
        $today = Carbon::today();
        $previousDay = $today->copy()->subDay();
        foreach ($users as $user) {
            $attendance1 = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                    'date' => $today,
                ]);
            $attendance2 = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                    'date' => $previousDay,
                ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('admin.index', ['previousDay' => $previousDay->format('Y/m/d')]));

        $response->assertStatus(200);
        $response->assertViewHas(['previousDay', 'users', 'attendanceRecords']);
    }

    /** @test */
    public function 「翌日」を押下した時に前の日の勤怠情報が表示される(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $users = User::factory()->count(3)->create();
        $today = Carbon::today();
        $nextDay = $today->copy()->addDay();
        foreach ($users as $user) {
            $attendance1 = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                    'date' => $today,
                ]);
            $attendance2 = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                    'date' => $nextDay,
                ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('admin.index', ['nextDay' => $nextDay->format('Y/m/d')]));

        $response->assertStatus(200);
        $response->assertViewHas(['nextDay', 'users', 'attendanceRecords']);
    }

    /** @test */
    public function 勤怠詳細画面に表示されるデータが選択したものになっている(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
                'date' => Carbon::today(),
            ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.show', $attendance));

        $response->assertStatus(200);
        $response->assertViewHas(['user', 'attendanceRecord']);
        $response->assertSee([
            $user->name,
            Carbon::parse($attendance->date)->format('m月d日'),
        ]);
    }

    /** @test */
    public function 出勤時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($admin)
            ->post(route('admin.show', $attendance), [
                'new_clock_in' => '18:00',
                'new_clock_out' => '17:00',
                'new_break_in' => ['12:00'],
                'new_break_out' => ['13:00'],
                'comment' => 'テスト',
            ]);

        $response->assertSessionHasErrors('clock_out');
    }

    /** @test */
    public function 休憩開始時間が退勤時間より後になっている場合、エラーメッセージが表示されるが退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($admin)
            ->post(route('admin.show', $attendance), [
                'new_clock_in' => '9:00',
                'new_clock_out' => '17:00',
                'new_break_in' => ['17:30'],
                'new_break_out' => ['17:45'],
                'comment' => 'テスト',
            ]);

        $response->assertSessionHasErrors('break_in.0');
    }

    /** @test */
    public function 休憩修了時間が退勤時間より後になっている場合、エラーメッセージが表示されるが退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($admin)
            ->post(route('admin.show', $attendance), [
                'new_clock_in' => '9:00',
                'new_clock_out' => '17:00',
                'new_break_in' => ['12:00'],
                'new_break_out' => ['18:00'],
                'comment' => 'テスト',
            ]);

        $response->assertSessionHasErrors('break_out.0');
    }

    /** @test */
    public function 備考欄が未入力の場合のエラーメッセージが表示される(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create();
        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);

        $response = $this->actingAs($admin)
            ->post(route('admin.show', $attendance), [
                'new_clock_in' => '9:00',
                'new_clock_out' => '17:00',
                'new_break_in' => ['12:00'],
                'new_break_out' => ['18:00'],
                'comment' => '',
            ]);

        $response->assertSessionHasErrors('comment');
    }

    /** @test */
    public function 管理者ユーザーが全一般ユーザーの「氏名」「メールアドレス」を確認できる(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
        $users = User::factory()->count(3)->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.staffList'));

        $response->assertStatus(200);
        $response->assertViewHas('users');
        foreach ($users as $user) {
            $response->assertSee([$user->name, $user->email]);
        }
    }

    /** @test */
    public function ユーザーの勤怠情報が正しく表示される(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
        $users = User::factory()->count(3)->create();

        foreach ($users as $user) {
            $attendance = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create(['user_id' => $user->id]);
        }

        $target = $users->first();

        $response = $this->actingAs($admin)
            ->get(route('admin.staffShow', $target));

        $response->assertStatus(200);
        $response->assertViewHas(['user', 'formattedAttendanceRecords']);
        $response->assertSee($target->name);
    }

    /** @test */
    public function 「前月」を押下した時に表示月の前月の情報が表示される(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
        $user = User::factory()->create();
        $today = Carbon::today();
        $previousMonth = $today->copy()->subMonth();

        AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
                'date' => $today,
            ]);

        AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
                'date' => $previousMonth,
            ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.staffShow', [
                'user' => $user,
                'date' => $previousMonth->format('Y-m-d'),
            ]));

        $response->assertStatus(200);
        $response->assertViewHas(['user', 'formattedAttendanceRecords', 'previousMonth']);
        $response->assertSee($previousMonth->format('Y/m'));
    }

    /** @test */
    public function 「翌月」を押下した時に表示月の前月の情報が表示される(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
        $user = User::factory()->create();
        $today = Carbon::today();
        $nextMonth = $today->copy()->addMonth();

        AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
                'date' => $today,
            ]);

        AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
                'date' => $nextMonth,
            ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.staffShow', [
                'user' => $user,
                'date' => $nextMonth->format('Y-m-d'),
            ]));

        $response->assertStatus(200);
        $response->assertViewHas(['user', 'formattedAttendanceRecords', 'nextMonth']);
        $response->assertSee($nextMonth->format('Y/m'));
    }

    /** @test */
    public function 「詳細」を押下すると、その日の勤怠詳細画面に遷移する(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
        $user = User::factory()->create();
        $today = Carbon::today();
        $previousDay = $today->copy()->subDay();

        $todayAttendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
                'date' => $today,
            ]);

        AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
                'date' => $previousDay,
            ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.show', $todayAttendance));

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-detail');
        $response->assertViewHas(['attendanceRecord', 'user']);
        $response->assertSee($today->format('m月d日'));
    }

    /** @test */
    public function 承認待ちの修正申請が全て表示されている(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
        $otherUsers = User::factory()->count(5)->create();
        $targetUsers = User::factory()->count(3)->create();

        foreach ($otherUsers as $user) {
            $attendance = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                ]);
            Application::factory()
                ->create([
                    'user_id' => $user->id,
                    'attendance_record_id' => $attendance->id,
                    'approval_status' => Application::STATUS_APPROVED,
                    'comment' => '承認済みコメント',
                ]);
        }

        foreach ($targetUsers as $user) {
            $attendance = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                ]);
            Application::factory()
                ->create([
                    'user_id' => $user->id,
                    'attendance_record_id' => $attendance->id,
                    'approval_status' => Application::STATUS_PENDING,
                    'comment' => '承認待ちコメント',
                ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('stamp.requestIndex'));

        $response->assertStatus(200);
        $response->assertViewHas(['user', 'applications']);
        $response->assertSee('承認待ちコメント');
        $this->assertSame(3, Application::where('approval_status', Application::STATUS_PENDING)->count());
    }

    /** @test */
    public function 承認済みの修正申請が全て表示されている(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
        $otherUsers = User::factory()->count(5)->create();
        $targetUsers = User::factory()->count(3)->create();

        foreach ($otherUsers as $user) {
            $attendance = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                ]);
            Application::factory()
                ->create([
                    'user_id' => $user->id,
                    'attendance_record_id' => $attendance->id,
                    'approval_status' => Application::STATUS_APPROVED,
                    'comment' => '承認済みコメント',
                ]);
        }

        foreach ($targetUsers as $user) {
            $attendance = AttendanceRecord::factory()
                ->has(AttendanceBreak::factory(), 'breaks')
                ->create([
                    'user_id' => $user->id,
                ]);
            Application::factory()
                ->create([
                    'user_id' => $user->id,
                    'attendance_record_id' => $attendance->id,
                    'approval_status' => Application::STATUS_PENDING,
                    'comment' => '承認待ちコメント',
                ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('stamp.requestIndex'));

        $response->assertStatus(200);
        $response->assertViewHas(['user', 'applications']);
        $response->assertSee('承認済みコメント');
        $this->assertSame(5, Application::where('approval_status', Application::STATUS_APPROVED)->count());
    }

    /** @test */
    public function 修正申請の詳細内容が正しく表示されている(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
        $user = User::factory()->create();

        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);
        $application = Application::factory()
            ->create([
                'user_id' => $user->id,
                'attendance_record_id' => $attendance->id,
                'comment' => '修正申請詳細コメント',
            ]);

        $response = $this->actingAs($admin)
            ->get(route('adminApp.show', $application));

        $response->assertStatus(200);
        $response->assertViewHas(['user', 'application']);
        $response->assertSee('修正申請詳細コメント');
    }

    /** @test */
    public function 修正申請の承認処理が正しく行われる(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
        ]);
        $user = User::factory()->create();

        $attendance = AttendanceRecord::factory()
            ->has(AttendanceBreak::factory(), 'breaks')
            ->create([
                'user_id' => $user->id,
            ]);
        $application = Application::factory()
            ->create([
                'user_id' => $user->id,
                'attendance_record_id' => $attendance->id,
                'comment' => '承認コメント',
            ]);
        $break = $application->proposalBreaks()->first();

        $response = $this->actingAs($admin)
            ->post(route('adminApp.update', $application));

        $response->assertRedirect(route('stamp.requestIndex'));
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendance->id,
            'comment' => '承認コメント',
        ]);
        $this->assertDatabaseHas('attendance_breaks', [
            'attendance_record_id' => $attendance->id,
            'break_in' => $break->new_break_in,
            'break_out' => $break->new_break_out,
        ]);
    }
}
