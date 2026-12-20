<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceRecordResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isDetail = $this->relationLoaded('breaks') || $this->relationLoaded('applications');

        $data = [
            'id' => $this->id,
            'user_id' => $this->when(! $isDetail, $this->user_id),
            'date' => $this->date?->format('Y-m-d'),
            'user_name' => $this->when(! $isDetail, $this->user->name),
            'clock_in' => $this->clock_in?->format('H:i:s'),
            'clock_out' => $this->clock_out?->format('H:i:s'),
            'comment' => $this->comment,
            'total_break_time' => $this->when(! $isDetail, $this->total_break_time_formatted),
            'total_time' => $this->when(! $isDetail, $this->total_time_formatted),
        ];

        if ($isDetail) {
            $data['user'] = [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ];
            $data['breaks'] = $this->breaks->map(fn ($break) => [
                'id' => $break->id,
                'break_in' => $break->break_in?->format('H:i:s'),
                'break_out' => $break->break_out?->format('H:i:s'),
            ]);

            if ($this->relationLoaded('applications')) {
                $data['applications'] = $this->applications;
            }
        }

        return $data;
    }
}
