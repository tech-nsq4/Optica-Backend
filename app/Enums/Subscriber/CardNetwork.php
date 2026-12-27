<?php

namespace App\Enums\Subscriber;

enum CardNetwork: string
{
    case Mada = 'mada';
    case Card = 'card';

    public function labelAr(): string
    {
        return match ($this) {
            self::Mada => 'مدى',
            self::Card => 'فيزا وماستركارد',
        };
    }

    public function paymentMethod(): PaymentMethod
    {
        return match ($this) {
            self::Mada => PaymentMethod::Mada,
            self::Card => PaymentMethod::Card,
        };
    }

    public function ledgerRole(): LedgerAccountRole
    {
        return match ($this) {
            self::Mada => LedgerAccountRole::CardMada,
            self::Card => LedgerAccountRole::CardVisa,
        };
    }
}
