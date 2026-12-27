<?php

namespace App\Enums\Subscriber;

enum ExpensePaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case Transfer = 'transfer';

    public function labelAr(): string
    {
        return match ($this) {
            self::Cash => 'نقدي (الصندوق)',
            self::Card => 'بطاقة (البنك)',
            self::Transfer => 'تحويل بنكي',
        };
    }
}
