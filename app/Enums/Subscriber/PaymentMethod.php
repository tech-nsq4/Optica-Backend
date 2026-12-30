<?php

namespace App\Enums\Subscriber;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Mada = 'mada';
    case Card = 'card';
    case Transfer = 'transfer';
    case Insurance = 'insurance';
    case Tamara = 'tamara';
    case Tabby = 'tabby';

    /**
     * Older screens sent mada as "card" and Tamara/Tabby as "transfer", naming the real method in meta.provider.
     *
     * @param  array<string, mixed>  $payment
     * @return array<string, mixed>
     */
    public static function withProviderMethod(array $payment): array
    {
        $provider = is_array($payment['meta'] ?? null) ? ($payment['meta']['provider'] ?? null) : null;

        if (in_array($payment['method'] ?? null, [self::Card->value, self::Transfer->value], true)
            && in_array($provider, [self::Mada->value, self::Tamara->value, self::Tabby->value], true)) {
            $payment['method'] = $provider;
        }

        return $payment;
    }
}
