<?php

namespace App\Enums\Subscriber;

enum OrderStage: string
{
    case New = 'new';
    case Lab = 'lab';
    case Qc = 'qc';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public static function boardStages(): array
    {
        return [
            self::New,
            self::Lab,
            self::Qc,
            self::Ready,
            self::Delivered,
        ];
    }

    public function labelAr(): string
    {
        return match ($this) {
            self::New => 'طلب جديد',
            self::Lab => 'في المعمل',
            self::Qc => 'الجودة والتركيب',
            self::Ready => 'جاهزة للتسليم',
            self::Delivered => 'سُلّمت',
            self::Cancelled => 'ملغي',
        };
    }

    public function isBeforeReady(): bool
    {
        return in_array($this, [self::New, self::Lab, self::Qc], true);
    }

    public function nextForward(): ?self
    {
        return match ($this) {
            self::New => self::Lab,
            self::Lab => self::Qc,
            self::Qc => self::Ready,
            self::Ready => self::Delivered,
            default => null,
        };
    }
}
