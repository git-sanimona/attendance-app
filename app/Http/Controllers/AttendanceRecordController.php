<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateApplicationRequest;
use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\MonthlyAttendance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceRecordController extends Controller
{
    // 自身の月次勤怠を表示
    public function index(Request $request): View
    {
        $user = auth()->user();

        // クエリパラメータから指定の月を取得(指定がない場合は今日の日付で今月)
        $dateInput = $request->input('date');
        $date = $dateInput ? Carbon::parse($dateInput) : Carbon::today();

        // 先月・翌月の文字列を作成
        $previousMonth = $date->copy()->subMonth()->format('Y-m-d');
        $nextMonth = $date->copy()->addMonth()->format('Y-m-d');

        // 対象月の初日から末日の日付を取得
        $startOfMonth = $date->copy()->startOfMonth();
        $endOfMonth = $date->copy()->endOfMonth();

        // 月次勤怠の作成(モデルのミューテタが自動で1日に補正)
        $monthlyAttendance = MonthlyAttendance::firstOrCreate([
            'user_id' => $user->id,
            'target_month' => $startOfMonth->format('Y-m-d'),
        ]);

        // 該当の月のリレーションから日次勤怠データの取得。
        $attendances = AttendanceRecord::where('user_id', $user->id)
            ->whereBetween('date', [$startOfMonth, $endOfMonth])
            ->get()
            ->keyBy(function ($record) {
                return Carbon::parse($record->date)->format('Y-m-d');
            });

        // 指定の日数(１ヶ月)をループ
        $formattedAttendanceRecords = [];
        $period = $startOfMonth->daysUntil($endOfMonth); // 対象月の期間を指定。

        // 指定の期間をループして1日毎の配列を作成
        foreach ($period as $day) {
            $dayString = $day->format('Y-m-d');
            $attendance = $attendances->get($dayString);

            $formattedAttendanceRecords[] = [
                'id' => $attendance ? $attendance->id : null,
                'date' => $day->format('Y/m/d'),
                'clock_in' => $attendance && $attendance->clock_in ? Carbon::parse($attendance->clock_in)->format('H:i') : '',
                'clock_out' => $attendance && $attendance->clock_out ? Carbon::parse($attendance->clock_out)->format('H:i') : '',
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

    // 自身の日次勤怠(詳細)を表示
    public function show(AttendanceRecord $attendance): View
    {
        // 自身の日次勤怠なら詳細を表示　(認可)
        $this->authorize('view', $attendance);

        $user = auth()->user();

        // 更新するデータ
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

    // 勤怠の修正申請を保存
    public function store(CreateApplicationRequest $request, AttendanceRecord $attendance)
    {
        // 自身の勤怠なら修正申請できる
        $this->authorize('requestApp', $attendance);

        $validated = $request->validated();

        $application = $attendance->applications()->create([
            'user_id' => auth()->id(),
            'attendance_record_id' => $attendance->id,
            'new_date' => $attendance->date,
            'new_clock_in' => $validated['new_clock_in'],
            'new_clock_out' => $validated['new_clock_out'],
            'comment' => $validated['comment'],
            'approval_status' => Application::STATUS_PENDING,
        ]);

        // 紐づく休憩データを作成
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

        return redirect()->route('stamp_correction_request.requestIndex');
    }

    // 勤怠の修正申請一覧
    public function requestIndex(): View
    {
        // 自身の修正申請勤怠一覧なら見れる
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

    public function requestShow(Application $application): View
    {
        $this->authorize('view', $application);

        $user = auth()->user();

        // 更新するデータ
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
}
