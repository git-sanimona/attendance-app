<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAttendanceRecordRequest extends FormRequest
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
    public function rules(): array
    {
        $userId = $this->user()?->id;

        return [
            'date' => [
                'required',
                'date_format:Y-m-d',
                Rule::unique('attendance_records', 'date')
                    ->where('user_id', $userId),
            ],
            'clock_in' => ['required', 'date_format:H:i:s'],
            'clock_out' => ['date_format:H:i:s', 'after:clock_in'],
            'comment' => ['max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => '勤怠日は必須です。',
            'date.date_format:Y-m-d' => '勤怠日は YYYY-MM-DD 形式で指定してください。',
            'date.unique' => 'この日付の勤怠は既に登録されています。',
            'clock_in.required' => '出勤時刻は必須です。',
            'clock_in.date_format:H:i:s' => '出勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.after:clock_in' => '退勤時刻は出勤時刻より後の時刻を指定してください。',
            'clock_out.date_format:H:i:s' => '出勤時刻は HH:MM:SS 形式で指定してください。',
            'comment.max:255' => '備考は 255 文字以内で入力してください',
        ];
    }
}
