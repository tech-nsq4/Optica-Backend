<?php

namespace App\Enums\Subscriber;

enum BnplProvider: string
{
    case Tamara = 'tamara';
    case Tabby = 'tabby';

    public function labelAr(): string
    {
        return match ($this) {
            self::Tamara => 'تمارا',
            self::Tabby => 'تابي',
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
