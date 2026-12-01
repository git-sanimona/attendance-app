<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAttendanceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    // バリデーション直前に入力された時刻に日付を結合
    protected function prepareForValidation(): void
    {
        $attendance = $this->route('attendance');
        $date = $attendance->date->format('Y-m-d');
        $clockIn = $this->input('new_clock_in');
        $clockOut = $this->input('new_clock_out');

        $breakIns = $this->input('new_break_in', []);
        $breakOuts = $this->input('new_break_out', []);

        $formattedBreakIns = array_map(function ($time) use ($date) {
            return $time ? "{$date} {$time}" : null;
        }, $breakIns);
        $formattedBreakOuts = array_map(function ($time) use ($date) {
            return $time ? "{$date} {$time}" : null;
        }, $breakOuts);

        $this->merge([
            'clock_in' => "{$date} {$clockIn}",
            'clock_out' => "{$date} {$clockOut}",
            'break_in' => $formattedBreakIns,
            'break_out' => $formattedBreakOuts,
        ]);
    }

    public function rules(): array
    {
        return [
            'clock_in' => ['required', 'date'],
            'clock_out' => ['required', 'date', 'after:clock_in'],
            'break_in.*' => [
                'nullable',
                'date',
                'after:clock_in',
                'before:clock_out',
            ],
            'break_out.*' => [
                'nullable',
                'date',
                'after:clock_in',
                'before:clock_out',
            ],
            'comment' => ['required', 'string'],
        ];
    }

    // バリデーションメッセージ
    public function messages(): array
    {
        return [
            'clock_out.after' => '出勤時間もしくは退勤時間が不適切な値です',
            'break_in.*.after' => '休憩時間が不適切な値です',
            'break_in.*.before' => '休憩時間が不適切な値です',
            'break_out.*.before' => '休憩時間もしくは退勤時間が不適切な値です',
            'comment.required' => '備考を記入してください',
        ];
    }
}
