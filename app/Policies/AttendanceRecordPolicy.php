<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AttendanceRecordPolicy
{
    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, AttendanceRecord $attendance): bool
    {

        // 管理者は全てのユーザー、一般ユーザーは自身の勤怠の詳細が表示できる
        if ($user->role === User::ROLE_ADMIN) {
            return true;
        }

        return $attendance->user_id === $user->id;
    }

    // 一般ユーザーは自身の勤怠修正を申請できる。
    public function requestApp(User $user, AttendanceRecord $attendance): Response
    {
        // 一般ユーザーであること
        if ($user->role !== User::ROLE_USER) {
            return Response::deny('自身の勤怠のみ修正申請が可能です');
        }

        // 自身の勤怠であること
        if ($attendance->user_id !== $user->id) {
            return Response::deny('自身の勤怠データのみ修正申請が可能です');
        }

        // 承認待ちの申請か
        $pending = $attendance->applications()
            ->where('approval_status', Application::STATUS_PENDING)
            ->exists();

        if ($pending) {
            return Response::deny('承認待ちのため修正申請ができません');
        }

        return Response::allow();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, AttendanceRecord $attendance): bool
    {
        // 管理者は勤怠を修正できる
        return $user->role === User::ROLE_ADMIN;
    }
}
