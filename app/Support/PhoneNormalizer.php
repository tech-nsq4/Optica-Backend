<?php

namespace App\Support;

class PhoneNormalizer
{
    /**
     * Normalize Saudi mobile numbers to 5xxxxxxxx.
     */
    public static function saudiMobile(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '966') && strlen($digits) === 12) {
            $digits = substr($digits, 3);
        } elseif (str_starts_with($digits, '05') && strlen($digits) === 10) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }
}
