<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\StaffSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StaffSchedule
 */
class StaffScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $dayOfWeek = (int) $this->day_of_week;

        return [
            'id' => $this->id,
            'day_of_week' => $dayOfWeek,
            'day_label' => match ($dayOfWeek) {
                0 => 'Sunday',
                1 => 'Monday',
                2 => 'Tuesday',
                3 => 'Wednesday',
                4 => 'Thursday',
                5 => 'Friday',
                6 => 'Saturday',
                default => (string) $dayOfWeek,
            },
            'starts_at' => substr((string) $this->starts_at, 0, 5),
            'ends_at' => substr((string) $this->ends_at, 0, 5),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'examiner' => $this->whenLoaded('examiner', fn () => [
                'id' => $this->examiner?->id,
                'name' => $this->examiner?->name,
            ]),
        ];
    }
}
