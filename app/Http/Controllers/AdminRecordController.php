<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAttendanceRequest;
use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon; // 打刻でのバリデーション
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminRecordController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService
    ) {}

    // 全スタッフの日次勤怠一覧表示
    public function index(Request $request)
    {
        // 表示する日付の取得
        $date = $request->query('date')
            ? Carbon::parse($request->query('date'))
            : Carbon::today();

        $previousDay = $date->copy()->subDay()->format('Y-m-d');
        $nextDay = $date->copy()->addDay()->format('Y-m-d');

        $users = User::all();

        $attendanceRecords = AttendanceRecord::whereDate('date', $date->format('Y-m-d'))
            ->get();

        return view('admin.admin-attendance-list', compact(
            'date',
            'previousDay',
            'nextDay',
            'users',
            'attendanceRecords',
        ));

    }

    // 勤怠詳細表示
    public function show(AttendanceRecord $attendance)
    {
        // 管理者かPolicyでチェック
        $this->authorize('view', $attendance);

        // 元となる勤怠データ
        $user = $attendance->user;
        $attendanceRecord = [
            'id' => $attendance->id,
            'year' => Carbon::parse($attendance->date)->format('Y年'),
            'date' => Carbon::parse($attendance->date)->format('m月d日'),
            'clock_in' => $attendance->clock_in->format('G:i') ?? '',
            'clock_out' => $attendance->clock_out->format('G:i') ?? '',
            'breaks' => $attendance->breaks->map(function ($break) {
                return [
                    'break_in' => $break->break_in ? Carbon::parse($break->break_in)->format('H:i') : '',
                    'break_out' => $break->break_out ? Carbon::parse($break->break_out)->format('H:i') : '',
                ];
            })->toArray(),
            'comment' => $attendance->comment,
        ];

        return view('admin.admin-detail', compact('attendanceRecord', 'user'));
    }

    public function update(UpdateAttendanceRequest $request, AttendanceRecord $attendance)
    {
        // 管理者かPolicyでチェック
        $this->authorize('update', $attendance);

        $validated = $request->validated();

        DB::transaction(function () use ($attendance, $validated) {
            $attendance->update([
                'clock_in' => $validated['clock_in'],
                'clock_out' => $validated['clock_out'],
                'comment' => $validated['comment'],
            ]);

            $existingBreaks = $attendance->breaks()->orderBy('id')->get();

            $breakIns = $validated['break_in'] ?? [];
            $breakOuts = $validated['break_out'] ?? [];

            $validBreaks = [];
            foreach ($breakIns as $index => $breakIn) {
                $breakOut = $breakOuts[$index] ?? null;

                if (! empty($breakIn) || ! empty($breakOut)) {
                    $validBreaks[] = [
                        'break_in' => $breakIn,
                        'break_out' => $breakOut,
                    ];
                }
            }

            foreach ($validBreaks as $i => $breakData) {
                if (isset($existingBreaks[$i])) {
                    $existingBreaks[$i]->update($breakData);
                } else {
                    $attendance->breaks()->create($breakData);
                }
            }

            if ($existingBreaks->count() > count($validBreaks)) {
                $deleteId = $existingBreaks->slice(count($validBreaks))->pluck('id');
                $attendance->breaks()->whereIn('id', $deleteId)->delete();
            }

            $attendance->load('breaks');
            $this->attendanceService->calculateTimeSave($attendance);
        });

        return redirect()->route('admin.index');
    }

    // スタッフ一覧表示
    public function staffList(User $user)
    {
        $users = User::all();

        return view('admin.staff-list', compact('users'));
    }

    // 特定のスタッフの月次勤怠勤怠一覧表示
    public function staffShow(Request $request, User $user)
    {
        //
        $inputDate = $request->input('date');
        $date = $inputDate ? Carbon::parse($inputDate) : Carbon::today();

        $previousMonth = $date->copy()->subMonth();
        $nextMonth = $date->copy()->addMonth();

        $startOfMonth = $date->copy()->startOfMonth();
        $endOfMonth = $date->copy()->endOfMonth();

        $attendances = AttendanceRecord::where('user_id', $user->id)
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->get()
            ->keyBy(function ($record) {
                return Carbon::parse($record->date)->format('Y-m-d');
            });

        // 指定の日数(１ヶ月)をループ
        $formattedAttendanceRecords = [];
        $period = $startOfMonth->daysUntil($endOfMonth);

        foreach ($period as $date) {
            $dateKey = $date->format('Y-m-d');
            $record = $attendances->get($dateKey);

            $formattedAttendanceRecords[] = [
                'id' => $record?->id,
                'date' => $date->format('Y-m-d'),
                'clock_in' => $record?->clock_in->format('G:i'),
                'clock_out' => $record?->clock_out->format('G:i'),
                'total_break_time' => $record?->total_break_time_formatted ?? null,
                'total_time' => $record?->total_time_formatted ?? null,
            ];
        }

        return view('admin.staff-attendance-list', compact(
            'date',
            'previousMonth',
            'nextMonth',
            'user',
            'formattedAttendanceRecords'
        ));
    }

    public function appShow(Request $request, Application $application)
    {
        $this->authorize('view', $application);

        $user = $application->user;
        $application->load('proposalBreaks');
        foreach ($application->proposalBreaks as $break) {
            $break->break_in = $break->new_break_in;
            $break->break_out = $break->new_break_out;
        }

        return view('admin.admin-application-detail', compact('user', 'application'));
    }

    public function appUpdate(Request $request, Application $application)
    {
        $this->authorize('update', $application);
        $attendance = $application->attendanceRecord;

        DB::transaction(function () use ($application, $attendance) {
            $attendance->update([
                'date' => $application->new_date,
                'clock_in' => $application->new_clock_in,
                'clock_out' => $application->new_clock_out,
                'comment' => $application->comment,
            ]);

            foreach ($application->proposalBreaks as $break) {
                if ($break->attendance_break_id) {

                    $existingBreak = $attendance->breaks()->find($break->attendance_break_id);

                    if ($existingBreak) {
                        $existingBreak->update([
                            'break_in' => $break->new_break_in,
                            'break_out' => $break->new_break_out,
                        ]);

                        continue;
                    }
                }
                $createdBreak = $attendance->breaks()->create([
                    'break_in' => $break->new_break_in,
                    'break_out' => $break->new_break_out,
                ]);

                $break->update([
                    'attendance_break_id' => $createdBreak->id,
                ]);
            }

            $attendance->load('breaks');
            $this->attendanceService->calculateTimeSave($attendance);

            $application->update([
                'approval_status' => Application::STATUS_APPROVED,
            ]);
        });

        return redirect()->route('stamp_correction_request.requestIndex');
    }
}
