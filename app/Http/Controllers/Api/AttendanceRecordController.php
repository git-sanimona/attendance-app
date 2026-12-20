<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
// use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

class AttendanceRecordController extends Controller
{
    /**
     * 勤怠一覧の取得
     */
    public function index(IndexAttendanceRecordRequest $request)// : AnonymousResourceCollection
    {
        $validated = $request->validated();
        $perPage = $validated['per_page'] ?? 20;

        $attendanceRecord_records = AttendanceRecord::with('user', 'breaks')
            ->when($validated['user_id'] ?? null, fn ($q, $userId) => $q->where('user_id', $userId))
            ->when($validated['date'] ?? null, fn ($q, $date) => $q->whereDate('date', $date))
            ->when($validated['month'] ?? null, function ($q, $month) {
                $targetMonth = Carbon::createFromFormat('Y-m', $month);

                return $q->whereYear('date', $targetMonth->year)
                    ->whereMonth('date', $targetMonth->month);
            })
            ->latest('date')
            ->paginate($perPage);

        return AttendanceRecordResource::collection($attendanceRecord_records);
    }

    /**
     * 勤怠を新規登録
     */
    public function store(StoreAttendanceRecordRequest $request)
    {
        $validated = $request->validated();
        $user = $request->user();

        // リクエストの内容をログに出力
        Log::info('勤怠新規登録リクエスト', [
            'user_id' => $user->id,
            'date' => $validated['date'],
            'clock_in' => $validated['clock_in'],
            'clock_out' => $validated['clock_out'] ?? null,
            'comment' => $validated['comment'] ?? null,
        ]);

        $attendanceRecord = $request->user()->attendanceRecords()->create($validated);
        $attendanceRecord->load(['user', 'breaks']);

        return (new AttendanceRecordResource($attendanceRecord))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * 勤怠詳細を取得
     */
    public function show(AttendanceRecord $attendanceRecord)
    {
        $attendanceRecord->load(['user', 'breaks', 'applications']);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * 勤怠の更新
     */
    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $attendanceRecord)
    {
        // 認可必須
        $this->authorize('update', $attendanceRecord);

        $validated = $request->validated();
        $attendanceRecord->update($validated);
        $attendanceRecord->load(['user', 'breaks']);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * 勤怠の削除
     */
    public function destroy(AttendanceRecord $attendanceRecord)
    {
        $this->authorize('delete', $attendanceRecord);

        $attendanceRecord->delete();

        return response()->noContent();
    }
}
