<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        // 管理者は申請承認画面を表示できる
        return $user->role === User::ROLE_ADMIN;
    }

    /**
     * Determine whether the user can view models.
     */
    public function view(User $user, Application $application): bool
    {
        // 管理者は全てのユーザー、一般ユーザーは自身の修正申請の詳細が表示できる
        if ($user->role === User::ROLE_ADMIN) {
            return true;
        }

        return $application->user_id === $user->id;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Application $application): bool
    {
        // 管理者は承認待ちの申請を承認できる。
        if ($user->role !== User::ROLE_ADMIN) {
            return false;
        }

        return $application->isPending();
    }
}
