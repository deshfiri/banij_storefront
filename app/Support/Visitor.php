<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Where an order comes from, told to Banij with the order so its fraud
 * protection can see many orders from one place: the visitor's internet
 * address, browser, and a random device code of this shop's own.
 *
 * The code says nothing about the visitor and no script can read it. Banij
 * keeps none of this as it is, and nothing at all while protection is off.
 */
final class Visitor
{
    public const DEVICE_COOKIE = 'sf_device';

    private const DAYS = 365;

    /**
     * @return array<string, string>
     */
    public static function context(Request $request): array
    {
        return array_filter([
            'ip' => self::ip($request),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'device_id' => self::device($request),
        ], static fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * Behind a proxy nobody told this shop about, every visitor seems to come
     * from the proxy: no address is better than one shared by everybody.
     */
    private static function ip(Request $request): ?string
    {
        if (! config('storefront.trusted_proxy') && $request->headers->has('X-Forwarded-For')) {
            return null;
        }

        return $request->ip();
    }

    private static function device(Request $request): string
    {
        $device = $request->cookie(self::DEVICE_COOKIE);

        if (! is_string($device) || preg_match('/^[A-Za-z0-9]{40}$/', $device) !== 1) {
            $device = Str::random(40);
        }

        Cookie::queue(Cookie::make(self::DEVICE_COOKIE, $device, self::DAYS * 1440, httpOnly: true, sameSite: 'lax'));

        return $device;
    }
}
