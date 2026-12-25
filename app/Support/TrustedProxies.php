<?php

namespace App\Support;

/**
 * Which machines in front of the shop are believed when they say who the
 * visitor is (TRUSTED_PROXY).
 *
 * "1" (or "true") believes whichever machine connects, as before. That is
 * right only when nothing can reach the shop except through the proxy. The
 * proxy's own addresses or ranges, comma separated, are believed alone, so a
 * visitor who finds the server's own address cannot pick their own IP.
 */
final class TrustedProxies
{
    /**
     * @return '*'|list<string>|null null when no proxy is believed
     */
    public static function from(mixed $setting): string|array|null
    {
        if ($setting === true) {
            return '*';
        }

        if (! is_string($setting)) {
            return null;
        }

        $setting = trim($setting);

        if (in_array(strtolower($setting), ['1', 'true', 'yes', 'on', '*'], true)) {
            return '*';
        }

        $proxies = array_values(array_filter(
            array_map('trim', explode(',', $setting)),
            static fn (string $proxy): bool => self::isAddressOrRange($proxy),
        ));

        return $proxies === [] ? null : $proxies;
    }

    public static function configured(): bool
    {
        return self::from(config('storefront.trusted_proxy')) !== null;
    }

    private static function isAddressOrRange(string $proxy): bool
    {
        [$address, $bits] = array_pad(explode('/', $proxy, 2), 2, null);

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if ($bits === null) {
            return true;
        }

        $most = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? 128 : 32;

        return ctype_digit($bits) && (int) $bits <= $most;
    }
}
