<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AttendanceRecordPolicy
{
    /**
     * 管理者は勤怠の全ての認可がある。
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->role === User::ROLE_ADMIN) {
            return true;
        }

        return null;
    }

    /**
     * 一般ユーザーは自身の勤怠の詳細が表示できる
     */
    public function view(User $user, AttendanceRecord $attendance): bool
    {
        return $attendance->user_id === $user->id;
    }

    /**
     * 一般ユーザーは自身の勤怠修正を申請できる。
     */
    public function requestApp(User $user, AttendanceRecord $attendance): Response
    {
        if ($user->role !== User::ROLE_USER) {
            return Response::deny('自身の勤怠のみ修正申請が可能です');
        }

        if ($attendance->user_id !== $user->id) {
            return Response::deny('自身の勤怠データのみ修正申請が可能です');
        }

        $pending = $attendance->applications()
            ->where('approval_status', Application::STATUS_PENDING)
            ->exists();

        if ($pending) {
            return Response::deny('承認待ちのため修正申請ができません');
        }

        return Response::allow();
    }

    /**
     * 管理者は勤怠を修正できる。
     * 【Api: 自身の勤怠なら修正できる。】
     */
    public function update(User $user, AttendanceRecord $attendance): Response
    {
        if (! request()->is('api/*') || $user->id !== $attendance->user_id) {
            return Response::deny('この操作を実行する権限がありません。');
        }

        return Response::allow();
    }

    /**
     * 【Api: 自身の勤怠なら修正できる。】
     */
    public function delete(User $user, AttendanceRecord $attendance): Response
    {
        if (! request()->is('api/*') || $user->id !== $attendance->user_id) {
            return Response::deny('この操作を実行する権限がありません。');
        }

        return Response::allow();
    }
}
