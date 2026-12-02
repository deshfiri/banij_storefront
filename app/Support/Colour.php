<?php

namespace App\Support;

/**
 * Small colour maths for theming: hex <-> RGB <-> HSL, WCAG contrast, mixing.
 * Every colour here is a `#rrggbb` string or an `[r, g, b]` list of 0–255 ints.
 */
final class Colour
{
    /** @return array{0:int,1:int,2:int} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** @param  array{0:int|float,1:int|float,2:int|float}  $rgb */
    public static function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...array_map(static fn ($c) => max(0, min(255, (int) round($c))), $rgb));
    }

    /**
     * @param  array{0:int|float,1:int|float,2:int|float}  $rgb
     * @return array{0:float,1:float,2:float} hue 0–360, saturation and lightness 0–1
     */
    public static function hsl(array $rgb): array
    {
        [$r, $g, $b] = [$rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255];
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $d = $max - $min;

        if ($d < 1e-9) {
            return [0.0, 0.0, $l];
        }

        $s = $d / (1 - abs(2 * $l - 1));
        $h = match ($max) {
            $r => 60 * fmod(($g - $b) / $d + 6, 6),
            $g => 60 * (($b - $r) / $d + 2),
            default => 60 * (($r - $g) / $d + 4),
        };

        return [$h, min(1.0, $s), $l];
    }

    /** @return array{0:int,1:int,2:int} */
    public static function fromHsl(float $h, float $s, float $l): array
    {
        $s = max(0.0, min(1.0, $s));
        $l = max(0.0, min(1.0, $l));
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;

        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0],
            $h < 120 => [$x, $c, 0],
            $h < 180 => [0, $c, $x],
            $h < 240 => [0, $x, $c],
            $h < 300 => [$x, 0, $c],
            default => [$c, 0, $x],
        };

        return [(int) round(($r + $m) * 255), (int) round(($g + $m) * 255), (int) round(($b + $m) * 255)];
    }

    /** WCAG relative luminance, 0 (black) to 1 (white). */
    public static function luminance(string $hex): float
    {
        $linear = static function (int $channel): float {
            $v = $channel / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        };

        [$r, $g, $b] = self::rgb($hex);

        return 0.2126 * $linear($r) + 0.7152 * $linear($g) + 0.0722 * $linear($b);
    }

    /** WCAG contrast ratio between two colours, 1 to 21. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** `$amount` of `$a` over `$b` (0 = all `$b`, 1 = all `$a`). */
    public static function mix(string $a, string $b, float $amount): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);

        return self::hex([
            $x[0] * $amount + $y[0] * (1 - $amount),
            $x[1] * $amount + $y[1] * (1 - $amount),
            $x[2] * $amount + $y[2] * (1 - $amount),
        ]);
    }

    /** The colour with its HSL lightness moved by `$delta` (-1 to 1). */
    public static function shade(string $hex, float $delta): string
    {
        [$h, $s, $l] = self::hsl(self::rgb($hex));

        return self::hex(self::fromHsl($h, $s, $l + $delta));
    }

    /** The colour, darkened only as far as it takes to read at `$ratio` against `$background`. */
    public static function readableOn(string $hex, string $background, float $ratio): string
    {
        [$h, $s, $l] = self::hsl(self::rgb($hex));
        $out = $hex;

        while (self::contrast($out, $background) < $ratio && $l > 0) {
            $l -= 0.02;
            $out = self::hex(self::fromHsl($h, $s, $l));
        }

        return $out;
    }

    /** White or near-black text, whichever reads on this colour (white while it still reads at 3:1). */
    public static function textOn(string $hex): string
    {
        $white = self::contrast($hex, '#ffffff');

        return $white >= 3.0 || $white >= self::contrast($hex, '#111111') ? '#ffffff' : '#111111';
    }
}
