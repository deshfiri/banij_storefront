<?php

namespace App\Http\Middleware;

use App\Support\Tracking;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remember where a visitor came from: UTM parameters and the ad platforms'
 * click ids (gclid, gbraid, wbraid, fbclid, ttclid), in a first-party cookie
 * for 90 days. A new arrival with any of them replaces the last (last
 * non-direct click); a visit with none leaves it alone. Only for shops that
 * run tracking, and only what is named — never the rest of the query string.
 */
class CaptureAttribution
{
    private const KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'ttclid'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') || ! app(Tracking::class)->active()) {
            return $response;
        }

        $found = [];

        foreach (self::KEYS as $key) {
            $value = $request->query($key);

            if (is_string($value) && preg_match('/^[A-Za-z0-9_\-.~:%+]{1,255}$/', $value) === 1) {
                $found[$key] = mb_substr($value, 0, 255);
            }
        }

        if ($found === []) {
            return $response;
        }

        $referrer = (string) $request->headers->get('referer');

        $found['landing_url'] = mb_substr($request->url(), 0, 500);
        $found['referrer'] = preg_match('#^https?://#', $referrer) === 1 ? mb_substr($referrer, 0, 500) : null;
        $found['captured_at'] = (string) time();

        $response->headers->setCookie(Cookie::make(
            Tracking::ATTRIBUTION_COOKIE,
            (string) json_encode(array_filter($found)),
            60 * 24 * 90,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        ));

        return $response;
    }
}
