<?php

namespace App\Enums\Subscriber;

enum ClaimStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case PartiallyApproved = 'partially_approved';
    case Rejected = 'rejected';
    case Paid = 'paid';

    public function labelAr(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::Submitted => 'مُرسلة',
            self::Approved => 'موافق عليها',
            self::PartiallyApproved => 'موافقة جزئية',
            self::Rejected => 'مرفوضة',
            self::Paid => 'مدفوعة',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Approved, self::PartiallyApproved, self::Rejected, self::Paid], true);
    }

    public function canSubmit(): bool
    {
        return $this === self::Draft;
    }
}
