<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateApplicationRequest;
use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\MonthlyAttendance;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceRecordController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService
    ) {}

    /*
     * 自身の月次勤怠を表示
     */
    public function index(Request $request): View
    {
        $user = auth()->user();

        $dateInput = $request->input('date');
        $date = $dateInput ? Carbon::parse($dateInput) : Carbon::today();

        $previousMonth = $date->copy()->subMonth()->format('Y-m-d');
        $nextMonth = $date->copy()->addMonth()->format('Y-m-d');

        $startOfMonth = $date->copy()->startOfMonth();
        $endOfMonth = $date->copy()->endOfMonth();

        $monthlyAttendance = MonthlyAttendance::firstOrCreate([
            'user_id' => $user->id,
            'target_month' => $startOfMonth->format('Y-m-d'),
        ]);

        $attendances = AttendanceRecord::where('user_id', $user->id)
            ->whereBetween('date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
            ->get()
            ->keyBy(function ($record) {
                return Carbon::parse($record->date)->format('Y-m-d');
            });

        $formattedAttendanceRecords = [];
        $period = $startOfMonth->daysUntil($endOfMonth);

        foreach ($period as $day) {
            $attendance = $attendances->get($day->toDateString());

            $formattedAttendanceRecords[] = [
                'id' => $attendance ? $attendance->id : null,
                'date' => $day->format('Y/m/d'),
                'clock_in' => $attendance && $attendance->clock_in ? $attendance->clock_in->format('H:i') : '',
                'clock_out' => $attendance && $attendance->clock_out ? $attendance->clock_out->format('H:i') : '',
                'total_break_time' => $attendance && $attendance->total_break_time !== null ? $attendance->total_break_time_formatted : null,
                'total_time' => $attendance && $attendance->total_time !== null ? $attendance->total_time_formatted : null,
            ];
        }

        return view('user.user-attendance-list', compact(
            'date',
            'previousMonth',
            'nextMonth',
            'formattedAttendanceRecords'
        ));
    }

    /**
     * 自身の日次勤怠(詳細)を表示
     */
    public function show(AttendanceRecord $attendance): View
    {
        $this->authorize('view', $attendance);

        $attendance->load(['breaks', 'applications']);
        $user = auth()->user();

        $data = [
            'id' => $attendance->id,
            'year' => Carbon::parse($attendance->date)->format('Y年'),
            'date' => Carbon::parse($attendance->date)->format('m月d日'),
            'clock_in' => $attendance->clock_in?->format('H:i') ?? '',
            'clock_out' => $attendance->clock_out?->format('H:i') ?? '',
            'breaks' => $attendance->breaks->map(function ($break) {
                return [
                    'break_in' => $break->break_in ? Carbon::parse($break->break_in)->format('H:i') : '',
                    'break_out' => $break->break_out ? Carbon::parse($break->break_out)->format('H:i') : '',
                ];
            })->toArray(),
            'comment' => $attendance->comment,
            'application' => $attendance->applications->where('approval_status', Application::STATUS_PENDING)->first(),
        ];

        return view('user.user-detail', compact('data', 'user'));
    }

    /**
     * 勤怠の修正申請を保存
     */
    public function store(CreateApplicationRequest $request, AttendanceRecord $attendance): RedirectResponse
    {
        $this->authorize('requestApp', $attendance);

        $validated = $request->validated();

        DB::transaction(function () use ($attendance, $validated) {
            $application = $attendance->applications()->create([
                'user_id' => auth()->id(),
                'attendance_record_id' => $attendance->id,
                'new_date' => $attendance->date,
                'new_clock_in' => $validated['new_clock_in'],
                'new_clock_out' => $validated['new_clock_out'],
                'comment' => $validated['comment'],
                'approval_status' => Application::STATUS_PENDING,
            ]);

            if (! empty($validated['new_break_in'])) {
                foreach ($validated['new_break_in'] as $index => $breakIn) {
                    if (! empty($breakIn) && ! empty($validated['new_break_out'][$index])) {
                        $application->proposalBreaks()->create([
                            'new_break_in' => $breakIn,
                            'new_break_out' => $validated['new_break_out'][$index],
                        ]);
                    }
                }
            }
        });

        return redirect()->route('stamp.requestIndex');
    }

    /**
     * 勤怠の修正申請一覧
     */
    public function requestIndex(): View
    {
        $user = auth()->user();

        $formattedApplications = $user->applications->map(function ($application) {
            return [
                'id' => $application->id,
                'approval_status' => $application->approval_status,
                'date' => $application->new_date->format('Y/m/d'),
                'comment' => $application->comment,
                'application_date' => $application->created_at->format('Y/m/d'),
            ];
        });

        return view('user.user-application-list', compact('user', 'formattedApplications'));
    }

    /**
     * 申請詳細の表示
     */
    public function requestShow(Application $application): View
    {
        $this->authorize('view', $application);

        $application->load(['proposalBreaks']);
        $user = auth()->user();

        $data = [
            'id' => $application->id,
            'year' => Carbon::parse($application->new_date)->format('Y年'),
            'date' => Carbon::parse($application->new_date)->format('m月d日'),
            'clock_in' => $application->new_clock_in?->format('H:i') ?? '',
            'clock_out' => $application->new_clock_out?->format('H:i') ?? '',
            'breaks' => $application->proposalBreaks->map(function ($break) {
                return [
                    'break_in' => $break->new_break_in ? Carbon::parse($break->new_break_in)->format('H:i') : '',
                    'break_out' => $break->new_break_out ? Carbon::parse($break->new_break_out)->format('H:i') : '',
                ];
            })->toArray(),
            'comment' => $application->comment,
            'application' => $application->isPending() ? $application : null,
        ];

        return view('user.user-detail', compact('data', 'user'));
    }

    /**
     * サマリーの表示機能
     */
    public function reportIndex(): View
    {
        $user = auth()->user();

        $startMonth = Carbon::today()->subMonths(5)->startOfMonth()->startOfDay();
        $endMonth = Carbon::today()->endOfMonth()->endOfDay();

        $report = $this->attendanceService->createSummaryReport($user, $startMonth, $endMonth);

        $summary = [
            'total_work_minutes' => $report->total_work_minutes,
            'total_overtime_minutes' => $report->total_overtime_minutes,
            'avg_work_minutes' => $report->avg_work_minutes,
        ];

        $monthlyRecords = $user->monthlyAttendances()
            ->whereBetween('target_month', [$startMonth->toDateString(), $endMonth->toDateString()])
            ->orderBy('target_month')
            ->get();

        $monthlyTrend = $monthlyRecords->map(fn (MonthlyAttendance $row) => [
            'month' => Carbon::parse($row->target_month)->format('Y-m-d'),
            'work_minutes' => $row->work_minutes,
            'overtime_minutes' => $row->overtime,
        ]);

        $latestMonth = $monthlyRecords->last();

        $anomalies = [
            'late_count' => $latestMonth?->late_count ?? 0,
            'early_leave_count' => $latestMonth?->early_leave_count ?? 0,
            'long_work_count' => $latestMonth?->long_work_count ?? 0,
        ];

        return view('reports.index', compact(
            'summary',
            'monthlyTrend',
            'anomalies',
        ));
    }
}
