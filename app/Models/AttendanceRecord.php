<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'date',
        'clock_in',
        'clock_out',
        'total_break_time',
        'total_time',
        'comment',
    ];

    protected $casts = [
        'date' => 'date',
        'clock_in' => 'datetime',
        'clock_out' => 'datetime',
        'total_break_time' => 'integer',
        'total_time' => 'integer',
    ];

    // 合計休憩時間の分数から時間形式に計算して変換するアクセサ（例：60分から01:00）
    public function totalBreakTimeFormatted(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->total_break_time === null) {
                    return null;
                }

                $hours = floor($this->total_break_time / 60);
                $minutes = $this->total_break_time % 60;

                return sprintf('%02d:%02d', $hours, $minutes);
            }
        );
    }

    // 労働時間のフォーマット用(分数から時間形式に変換)
    protected function totalTimeFormatted(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->total_time === null) {
                    return null;
                }
                $hours = floor($this->total_time / 60);
                $minutes = $this->total_time % 60;

                return sprintf('%02d:%02d', $hours, $minutes);
            }
        );
    }

    // 一日の勤怠は1人のユーザーに紐づく
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // 一日の勤怠は複数の休憩実績を持つ
    public function breaks(): HasMany
    {
        return $this->hasMany(AttendanceBreak::class);
    }

    // 一日の勤怠に対して複数の修正申請が出される
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
