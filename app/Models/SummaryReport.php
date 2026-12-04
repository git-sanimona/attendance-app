<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SummaryReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'start_date',
        'end_date',
        'total_work_minutes',
        'total_overtime_minutes',
        'avg_work_minutes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'total_work_minutes' => 'integer',
        'total_overtime_minutes' => 'integer',
        'avg_work_minutes' => 'integer',
    ];

    // 一つのサマリーは1人のユーザーに紐づく
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
