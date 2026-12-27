<?php

namespace App\Enums\Subscriber;

enum ExpenseCategory: string
{
    case Rent = 'rent';
    case Salaries = 'salaries';
    case Utilities = 'utilities';
    case Maintenance = 'maintenance';
    case Marketing = 'marketing';
    case Supplies = 'supplies';
    case Other = 'other';

    public function labelAr(): string
    {
        return match ($this) {
            self::Rent => 'إيجار',
            self::Salaries => 'رواتب',
            self::Utilities => 'كهرباء ومياه',
            self::Maintenance => 'صيانة',
            self::Marketing => 'تسويق',
            self::Supplies => 'مستلزمات',
            self::Other => 'أخرى',
        };
    }

    public static function tryFromLabel(string $value): ?self
    {
        $trimmed = trim($value);

        foreach (self::cases() as $case) {
            if ($case->value === $trimmed || $case->labelAr() === $trimmed) {
                return $case;
            }
        }

        return null;
    }
}
