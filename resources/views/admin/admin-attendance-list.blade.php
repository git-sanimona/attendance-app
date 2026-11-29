@extends('layouts.admin-app')

@section('css')
    @vite('resources/css/admin/admin-attendance-list.css')
@endsection

@section('content')
    <div class="attendance-list__content">
        <div class="content__header">
            <h1 class="content__header--item">{{ $date->format('Y年m月d日') }}の勤怠</h1>
        </div>
        <div class="content__menu">
            <a class="previous-day" href="?date={{ $previousDay }}">前日</a>
            <p class="current-day">{{ $date->format('Y/m/d') }}</p>
            <a class="next-day" href="?date={{ $nextDay }}">翌日</a>
        </div>
        <table class="table">
            <tr class="table__row">
                <th class="table__header">
                    <p class="table__header--item">名前</p>
                </th>
                <th class="table__header">
                    <p class="table__header--item">出勤</p>
                </th>
                <th class="table__header">
                    <p class="table__header--item">退勤</p>
                </th>
                <th class="table__header">
                    <p class="table__header--item">休憩</p>
                </th>
                <th class="table__header">
                    <p class="table__header--item">合計</p>
                </th>
                <th class="table__header">
                    <p class="table__header--item">詳細</p>
                </th>
            </tr>
            @foreach ($users as $user)
                @php
                    $attendance = $attendanceRecords->where('user_id', $user->id)->first();
                @endphp
                @if ($attendance)
                    <tr class="table__row">
                        <td class="table__description">
                            <p class="table__description--item">{{ $user->name }}</p>
                        </td>
                        <td class="table__description">
                            <p class="table__description--item">
                                {{ $attendance->clock_in ? Carbon\Carbon::parse($attendance->clock_in)->format('H:i') : '' }}
                            </p>
                        </td>
                        <td class="table__description">
                            <p class="table__description--item">
                                {{ $attendance->clock_out ? Carbon\Carbon::parse($attendance->clock_out)->format('H:i') : '' }}
                            </p>
                        </td>
                        <td class="table__description">
                            <!--休憩時間のカラムを分数で設定した為、時刻形式で表示するようアクセサの呼び出しに $attendance->total_break_time ? Carbon\Carbon::parse($attendance->total_break_time)->format('G:i') : '' を変更-->
                            <p class="table__description--item">
                                {{ $attendance->total_break_time ? $attendance->total_break_time_formatted : '' }}
                            </p>
                        </td>
                        <td class="table__description">
                            <!--労働時間のカラムを分数で設定した為、時刻形式で表示するようアクセサの呼び出しに $attendance->total__time ? Carbon\Carbon::parse($attendance->total_time)->format('G:i') : '' を変更-->
                            <p class="table__description--item">
                                {{ $attendance->total_time ? $attendance->total_time_formatted : '' }}
                            </p>
                        </td>
                        <td class="table__description">
                            <!--url()の'/attendance/'をパスに合わせて変更-->
                            <a class="table__item--detail-link" href="{{ url('admin/attendance/' . $attendance['id']) }}">詳細</a>
                        </td>
                    </tr>
                @endif
            @endforeach
        </table>
    </div>
@endsection