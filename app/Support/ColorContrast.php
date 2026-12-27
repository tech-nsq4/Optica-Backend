<?php

namespace App\Support;

class ColorContrast
{
    /**
     * WCAG relative luminance contrast ratio of a hex color against white (#FFFFFF).
     */
    public static function againstWhite(string $hex): float
    {
        $rgb = self::hexToRgb($hex);
        $l1 = self::relativeLuminance($rgb);
        $l2 = 1.0;

        $lighter = max($l1, $l2);
        $darker = min($l1, $l2);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    public static function meetsWcagAa(string $hex, float $minimum = 4.5): bool
    {
        return self::againstWhite($hex) >= $minimum;
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private static function hexToRgb(string $hex): array
    {
        $hex = ltrim(strtoupper($hex), '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return [
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        ];
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    private static function relativeLuminance(array $rgb): float
    {
        $channels = array_map(static function (float $channel): float {
            return $channel <= 0.03928
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
