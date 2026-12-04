<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyAttendance extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'target_month',
        'work_minutes',
        'overtime',
        'late_count',
        'early_leave_count',
        'long_work_count',
    ];

    protected $casts = [
        'target_month' => 'date',
        'work_minutes' => 'integer',
        'overtime' => 'integer',
        'late_count' => 'integer',
        'early_leave_count' => 'integer',
        'long_work_count' => 'integer',
    ];

    /**
     * 対象月(１ヶ月に１レコード)に自動でその月の１日揃えて保存するミューテタ
     */
    protected function targetMonth(): Attribute
    {
        return Attribute::make(
            set: fn ($value) => filled($value)
                ? Carbon::parse($value)->startOfMonth()->format('Y-m-d')
                : null,
        );
    }

    /**
     *  一月の勤怠は1人のユーザーに紐づく
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
