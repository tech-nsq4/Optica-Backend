<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Business days are Riyadh days while instants (created_at, issued_at, paid_at from now()) are stored in UTC.
 * Use these bounds whenever a Riyadh date or period filters an instant column.
 */
class BusinessTime
{
    public const TIMEZONE = 'Asia/Riyadh';

    /**
     * First UTC instant of the Riyadh day.
     */
    public static function dayStart(CarbonInterface|string $date): Carbon
    {
        return self::localDay($date)->startOfDay()->utc();
    }

    /**
     * Last UTC instant of the Riyadh day.
     */
    public static function dayEnd(CarbonInterface|string $date): Carbon
    {
        return self::localDay($date)->endOfDay()->utc();
    }

    /**
     * UTC bounds of the whole Riyadh day, ready for whereBetween on an instant column.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function day(CarbonInterface|string $date): array
    {
        return [self::dayStart($date), self::dayEnd($date)];
    }

    /**
     * The same instant expressed in UTC, ready to compare with an instant column.
     */
    public static function utc(CarbonInterface $moment): Carbon
    {
        return Carbon::instance($moment)->utc();
    }

    /**
     * The same instants expressed in UTC, ready for whereBetween on an instant column.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function between(CarbonInterface $from, CarbonInterface $to): array
    {
        return [self::utc($from), self::utc($to)];
    }

    /**
     * SQL expression yielding the Riyadh calendar date (Y-m-d) of a UTC instant column.
     */
    public static function localDateSql(string $column): string
    {
        $minutes = Carbon::now(self::TIMEZONE)->utcOffset();

        return match (DB::connection()->getDriverName()) {
            'sqlite' => sprintf("date(%s, '%+d minutes')", $column, $minutes),
            'pgsql' => sprintf("DATE(%s + INTERVAL '%d minutes')", $column, $minutes),
            default => sprintf('DATE(DATE_ADD(%s, INTERVAL %d MINUTE))', $column, $minutes),
        };
    }

    private static function localDay(CarbonInterface|string $date): Carbon
    {
        if ($date instanceof CarbonInterface) {
            return Carbon::parse($date->format('Y-m-d'), self::TIMEZONE);
        }

        return Carbon::parse($date, self::TIMEZONE);
    }
}
