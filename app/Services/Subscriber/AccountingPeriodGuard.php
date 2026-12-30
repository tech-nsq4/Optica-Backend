<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\AccountingPeriodLock;
use App\Support\BusinessTime;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Blocks operations dated inside a locked accounting period or a closed fiscal year,
 * whether or not auto journal posting is active.
 */
class AccountingPeriodGuard
{
    public function __construct(private FiscalYearGuard $fiscalYearGuard) {}

    public function lockedUntil(int $subscriberId): ?string
    {
        $date = AccountingPeriodLock::query()
            ->where('subscriber_id', $subscriberId)
            ->value('locked_until');

        return $date !== null ? Carbon::parse($date)->toDateString() : null;
    }

    public function assertOpen(int $subscriberId, string $date, string $field = 'period'): void
    {
        $date = Carbon::parse($date)->toDateString();
        $lockedUntil = $this->lockedUntil($subscriberId);

        if ($lockedUntil !== null && $date <= $lockedUntil) {
            throw ValidationException::withMessages([
                $field => ['Accounting period is locked until '.$lockedUntil.'.'],
            ]);
        }

        $this->fiscalYearGuard->assertOpen($subscriberId, $date, $field);
    }

    /**
     * For operations that are always recorded on the current Riyadh business day.
     */
    public function assertTodayOpen(int $subscriberId, string $field = 'period'): void
    {
        $this->assertOpen($subscriberId, Carbon::now(BusinessTime::TIMEZONE)->toDateString(), $field);
    }
}
