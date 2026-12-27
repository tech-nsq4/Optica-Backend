<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\FiscalYearClosing;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Blocks postings dated inside a closed fiscal year.
 */
class FiscalYearGuard
{
    public function closedThrough(int $subscriberId): ?string
    {
        $date = FiscalYearClosing::query()
            ->where('subscriber_id', $subscriberId)
            ->whereNull('reopened_at')
            ->max('closed_through');

        return $date !== null ? Carbon::parse($date)->toDateString() : null;
    }

    public function assertOpen(int $subscriberId, string $date, string $field = 'date'): void
    {
        $closedThrough = $this->closedThrough($subscriberId);

        if ($closedThrough !== null && $date !== '' && $date <= $closedThrough) {
            throw ValidationException::withMessages([
                $field => ['Fiscal year '.substr($date, 0, 4).' is closed.'],
            ]);
        }
    }
}
