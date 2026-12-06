<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable; // メール通知のトレイトを使うなら必要
use Laravel\Sanctum\HasApiTokens; // 公開APIにするなら必要

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable; // 最終的なインポートに合わせて調整

    // モデル内に定数を定義する（Enumの代わり）
    public const ROLE_USER = 0;

    public const ROLE_ADMIN = 1;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'scheduled_work_start',
        'scheduled_work_end',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'role' => 'integer',
    ];

    /**
     * 1つのユーザーは複数の勤怠実績を持つ
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * 1つのユーザーは複数の申請を出す
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * 1つのユーザーは複数の月次集計を持つ
     */
    public function monthlyAttendances(): HasMany
    {
        return $this->hasMany(MonthlyAttendance::class);
    }

    /**
     * 1つのユーザーは複数のサマリーを持つ
     */
    public function summaryReports(): HasMany
    {
        return $this->hasMany(SummaryReport::class);
    }

    /**
     * 【追加リレーション】本日の勤怠実績
     */
    public function todayAttendanceRecord(): HasOne
    {
        return $this->hasOne(AttendanceRecord::class)->whereDate('date', now());
    }

    /**
     * 【経由リレーション】ユーザーが持つ全ての休憩実績を取得（User -> AttendanceRecord -> AttendanceBreak）
     */
    public function breaks(): HasManyThrough
    {
        return $this->hasManyThrough(AttendanceBreak::class, AttendanceRecord::class);
    }

    /**
     * ユーザーか管理者かどうか判定
     */
    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Bladeで管理者の判定をisAdmin()で行う為にアクセサを設定
     */
    protected function adminStatus(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->isAdmin(),
        );
    }

    /**
     * ユーザーの勤務状態を判定
     */
    protected function attendanceStatus(): Attribute
    {
        return Attribute::make(
            get: function () {
                $todayRecord = $this->todayAttendanceRecord;

                if (! $todayRecord) {
                    return '勤務外';
                }

                if ($todayRecord->clock_out !== null) {
                    return '退勤済';
                }

                $isBreaking = $todayRecord->breaks
                    ? $todayRecord->breaks->contains(fn ($break) => $break->break_out === null)
                    : false;

                if ($isBreaking) {
                    return '休憩中';
                }

                return '出勤中';
            }
        );
    }
}
