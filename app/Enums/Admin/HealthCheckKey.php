<?php

namespace App\Enums\Admin;

enum HealthCheckKey: string
{
    case Application = 'application';
    case Database = 'database';
    case Queue = 'queue';
    case ZatcaProduction = 'zatca_production';
    case ZatcaSimulation = 'zatca_simulation';
    case Sms = 'sms';
    case Whatsapp = 'whatsapp';
    case Payment = 'payment';
    case Backup = 'backup';

    public function label(): string
    {
        return match ($this) {
            self::Application => 'Application',
            self::Database => 'MySQL database',
            self::Queue => 'Queue (Horizon)',
            self::ZatcaProduction => 'ZATCA gateway · production',
            self::ZatcaSimulation => 'ZATCA gateway · simulation',
            self::Sms => 'SMS provider',
            self::Whatsapp => 'WhatsApp Business',
            self::Payment => 'Payment gateway',
            self::Backup => 'Backups',
        };
    }

    /**
     * @return list<string>
     */
    public function actions(): array
    {
        return match ($this) {
            self::Queue => ['retry_failed'],
            self::Sms => ['top_up'],
            self::Backup => ['run_now'],
            default => [],
        };
    }
}
