<?php

namespace App\Services;

use App\Support\Colour;

/**
 * The shop's colours, as the stylesheet's tokens.
 *
 * Each colour comes from, in order:
 *  1. the colour the shop picked in the Banij admin panel (website settings);
 *  2. the shop's logo, when the colour was left at the panel's default;
 *  3. the storefront's own red.
 *
 * Whatever the colour, text on it and text in it stay readable: button labels
 * turn dark on a pale colour, and coloured text is darkened until it reads on white.
 */
class Theme
{
    public const DEFAULT_PRIMARY = '#e5252a';

    /**
     * A colour still at one of these was never picked: the ERP's column defaults,
     * and the fallbacks Site::normalise() puts in when a value is missing.
     */
    private const UNCHOSEN_PRIMARY = ['#111111', '#1f2937'];

    private const UNCHOSEN_SECONDARY = ['#f97316', '#c2410c'];

    public function __construct(private readonly LogoPalette $logo) {}

    /**
     * @param  array<string, mixed>  $site  as Site::get() returns it
     * @return array{primary:string,secondary:string,source:string,css:string}
     */
    public function for(array $site): array
    {
        $branding = is_array($site['branding'] ?? null) ? $site['branding'] : [];
        $picked = static function (mixed $value, array $unchosen): ?string {
            return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 && ! in_array(strtolower($value), $unchosen, true)
                ? strtolower($value)
                : null;
        };

        $primary = $picked($branding['primary_color'] ?? null, self::UNCHOSEN_PRIMARY);
        $secondary = $picked($branding['secondary_color'] ?? null, self::UNCHOSEN_SECONDARY);
        $source = $primary !== null ? 'admin' : 'default';

        if ($primary === null) {
            $logoUrl = safe_url($branding['logo_url'] ?? null);
            $fromLogo = $logoUrl !== '' ? $this->logo->forUrl($logoUrl) : null;

            if ($fromLogo !== null) {
                $primary = $fromLogo['primary'];
                $secondary ??= $fromLogo['secondary'];
                $source = 'logo';
            }
        }

        $primary ??= self::DEFAULT_PRIMARY;
        $secondary ??= $primary;

        return ['primary' => $primary, 'secondary' => $secondary, 'source' => $source, 'css' => self::css($primary, $secondary)];
    }

    /** The storefront's own colours, for pages drawn without a shop (an unknown address). */
    public static function fallback(): array
    {
        return ['primary' => self::DEFAULT_PRIMARY, 'secondary' => self::DEFAULT_PRIMARY, 'source' => 'default', 'css' => self::css(self::DEFAULT_PRIMARY, self::DEFAULT_PRIMARY)];
    }

    /** The `:root` block overriding the stylesheet's brand tokens. Only computed hex values go in. */
    public static function css(string $primary, string $secondary): string
    {
        [, , $l] = Colour::hsl(Colour::rgb($primary));
        // The hover / pressed shade: darker, or lighter when the colour is already near black.
        $deeper = $l < 0.22 ? Colour::shade($primary, 0.12) : Colour::shade($primary, -0.08);
        [$r, $g, $b] = Colour::rgb($primary);

        $tokens = [
            '--red' => $primary,
            '--red2' => $deeper,
            '--red-l' => Colour::mix($primary, '#ffffff', 0.07),
            '--red-m' => Colour::mix($primary, '#ffffff', 0.25),
            '--brand-rgb' => "{$r},{$g},{$b}",
            '--on-red' => Colour::textOn($primary),
            '--red-ink' => Colour::readableOn($primary, '#ffffff', 4.5),
            '--accent' => $secondary,
            '--on-accent' => Colour::textOn($secondary),
        ];

        $body = '';

        foreach ($tokens as $name => $value) {
            $body .= $name.':'.$value.';';
        }

        return ':root{'.$body.'}';
    }
}
