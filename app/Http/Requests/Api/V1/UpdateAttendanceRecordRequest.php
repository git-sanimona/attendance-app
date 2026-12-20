<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAttendanceRecordRequest extends FormRequest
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
        // "PUT / PATCH /api/v1/attendance-records/{attendanceRecord} で正常データ送信時に 200 が返り、レコードが更新される。
        // 存在しない ID で 404、不正データで 422 が返る（エラーメッセージは FN060 と同等。ただし date の unique は自身を除外）。
        // ※更新は部分更新に対応：送信された項目のみを FN060 と同等に検証・更新し、未送信の項目は既存値を保持する（date / clock_in は sometimes|required）。未送信は不正データに含まないため 422 にはしない。"

        $userId = $this->user()?->id;

        return [
            'date' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                Rule::unique('attendance_records')
                    ->ignore($this->route('attendanceRecord'))
                    ->where('user_id', $this->user_id),
            ],
            'clock_in' => ['sometimes', 'required', 'date_format:H:i:s'],
            'clock_out' => ['date_format:H:i:s', 'after:clock_in'],
            'comment' => ['max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => '勤怠日は必須です。',
            'date.date_format' => '勤怠日は YYYY-MM-DD 形式で指定してください。',
            'date.unique' => 'この日付の勤怠は既に登録されています。',
            'clock_in.required' => '出勤時刻は必須です。',
            'clock_in.date_format' => '出勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.date_format' => '出勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.after' => '退勤時刻は出勤時刻より後の時刻を指定してください。',
            'comment.max' => '備考は 255 文字以内で入力してください',
        ];
    }
}
