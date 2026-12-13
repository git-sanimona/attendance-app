<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAttendanceRequest;
use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminRecordController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService
    ) {}

    /*
     * 全スタッフの日次勤怠一覧表示
     */
    public function index(Request $request): View
    {
        $date = $request->query('date')
            ? Carbon::parse($request->query('date'))
            : Carbon::today();

        $previousDay = $date->copy()->subDay()->format('Y-m-d');
        $nextDay = $date->copy()->addDay()->format('Y-m-d');

        $users = User::all();

        $attendanceRecords = AttendanceRecord::with(['user', 'breaks'])
            ->whereDate('date', $date->format('Y-m-d'))
            ->get()
            ->map(function ($attendance) {
                $attendance->mergeCasts([
                    'total_break_time' => 'string',
                    'total_time' => 'string',
                ]);

                $attendance->total_break_time = $attendance->total_break_time_formatted ?? '';
                $attendance->total_time = $attendance->total_time_formatted ?? '';

                return $attendance;
            });

        return view('admin.admin-attendance-list', compact(
            'date',
            'previousDay',
            'nextDay',
            'users',
            'attendanceRecords',
        ));

    }

    /*
     *勤怠詳細表示
     */
    public function show(AttendanceRecord $attendance): View
    {
        $this->authorize('view', $attendance);

        $user = $attendance->user;
        $attendance->load(['breaks']);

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

    /*
     * 勤怠の更新
     */
    public function update(UpdateAttendanceRequest $request, AttendanceRecord $attendance): RedirectResponse
    {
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

    /*
     * スタッフ一覧表示
     */
    public function staffList(): View
    {
        $users = User::all();

        return view('admin.staff-list', compact('users'));
    }

    /*
     * 特定のスタッフの月次勤怠の一覧表示
     */
    public function staffShow(Request $request, User $user): View
    {
        $inputDate = $request->input('date');
        $date = $inputDate ? Carbon::parse($inputDate) : Carbon::today();

        $previousMonth = $date->copy()->subMonth();
        $nextMonth = $date->copy()->addMonth();

        $startOfMonth = $date->copy()->startOfMonth();
        $endOfMonth = $date->copy()->endOfMonth();

        $attendances = AttendanceRecord::where('user_id', $user->id)
            ->whereBetween('date', [$startOfMonth->format('Y-m-d'), $endOfMonth->format('Y-m-d')])
            ->get()
            ->keyBy(function ($record) {
                return Carbon::parse($record->date)->format('Y-m-d');
            });

        $formattedAttendanceRecords = [];
        $period = $startOfMonth->daysUntil($endOfMonth);

        foreach ($period as $day) {
            $dateKey = $day->format('Y-m-d');
            $record = $attendances->get($dateKey);

            $formattedAttendanceRecords[] = [
                'id' => $record?->id,
                'date' => $day->format('Y-m-d'),
                'clock_in' => $record?->clock_in?->format('G:i'),
                'clock_out' => $record?->clock_out?->format('G:i'),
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

    /**
     * CSV出力機能
     */
    public function staffShowCsv(Request $request): Response
    {
        $user = User::findOrFail($request->input('user_id'));
        $targetMonth = Carbon::createFromFormat('Y-m', $request->input('year_month'));
        $records = AttendanceRecord::with('breaks')
            ->where('user_id', $user->id)
            ->whereYear('date', $targetMonth->year)
            ->whereMonth('date', $targetMonth->month)
            ->orderBy('date')
            ->get();

        $csvHeader = [
            'ID',
            'お名前',
            '年',
            '月',
            '日付',
            '出勤',
            '退勤',
            '休憩',
            '合計',
        ];

        $rows = [$csvHeader];

        foreach ($records as $record) {
            $date = Carbon::parse($record->date);

            $rows[] = [
                $user->id,
                $user->name,
                $date->format('Y'),
                $date->format('n'),
                $date->format('Y-m-d'),
                $record->clock_in?->format('G:i') ?? '',
                $record->clock_out?->format('G:i') ?? '',
                $record->total_break_time_formatted
                ? Carbon::parse($record->total_break_time_formatted)->format('G:i')
                : '',
                $record->total_time_formatted
                ? Carbon::parse($record->total_time_formatted)->format('G:i')
                : '',
            ];
        }

        $stream = fopen('php://temp', 'r+b');

        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);

        $csv = str_replace("\n", "\r\n", stream_get_contents($stream));
        fclose($stream);

        $csv = mb_convert_encoding($csv, 'SJIS-win', 'UTF-8');
        $filename = "{$user->name}_{$targetMonth->format('Y年m月')}_勤怠一覧.csv";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=Shift_JIS',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * 修正申請の詳細
     */
    public function appShow(Application $application): View
    {
        $this->authorize('view', $application);

        $user = $application->user;

        $application->load('proposalBreaks');
        foreach ($application->proposalBreaks as $break) {
            $break->break_in = $break->new_break_in;
            $break->break_out = $break->new_break_out;
        }

        $clockIn = filled($application->new_clock_in)
            ? Carbon::parse($application->new_clock_in)->format('H:i')
            : '';

        $clockOut = filled($application->new_clock_out)
            ? Carbon::parse($application->new_clock_out)->format('H:i')
            : '';

        $application->mergeCasts([
            'new_clock_in' => 'string',
            'new_clock_out' => 'string',
        ]);

        $application->new_clock_in = $clockIn;
        $application->new_clock_out = $clockOut;

        return view('admin.admin-application-detail', compact('user', 'application'));
    }

    /*
     * 修正申請の承認
     */
    public function appUpdate(Application $application): RedirectResponse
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

        return redirect()->route('stamp.requestIndex');
    }
}
