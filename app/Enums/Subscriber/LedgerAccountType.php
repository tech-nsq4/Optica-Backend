<?php

namespace App\Enums\Subscriber;

enum LedgerAccountType: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Revenue = 'revenue';
    case Expense = 'expense';

    public function labelAr(): string
    {
        return match ($this) {
            self::Asset => 'أصول',
            self::Liability => 'خصوم',
            self::Equity => 'حقوق ملكية',
            self::Revenue => 'إيرادات',
            self::Expense => 'مصروفات',
        };
    }

    public function normalDebitPositive(): bool
    {
        return match ($this) {
            self::Asset, self::Expense => true,
            default => false,
        };
    }
}
