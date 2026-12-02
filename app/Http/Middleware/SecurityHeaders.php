<?php

namespace App\Http\Middleware;

use App\Support\Tracking;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on everything. The CSP allows images from anywhere https
 * because product media is served from the ERP's storage host (contract §5.1.0).
 * The ERP's own origin is allowed as well: on a development machine it is plain
 * http, which `https:` alone would block — every product image and the hero banner.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Content-Security-Policy' => $this->policy(),
        ];

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    /**
     * The page's own scripts only — unless the shop runs marketing tags, in
     * which case the page's scripts carry a per-request nonce and may load the
     * tags (GTM, gtag, the Meta and TikTok pixels) and what those load.
     */
    private function policy(): string
    {
        $tags = app()->resolved(Tracking::class) ? app(Tracking::class)->csp() : null;

        return "default-src 'self'; img-src 'self' https: data:".$this->erpOrigin()."; style-src 'self' 'unsafe-inline'; "
            .'script-src '.($tags['script'] ?? "'self'").'; '
            .($tags !== null ? 'connect-src '.$tags['connect'].'; frame-src '.$tags['frame'].'; ' : '')
            ."form-action 'self' https:; base-uri 'self'; frame-ancestors 'none'";
    }

    private function erpOrigin(): string
    {
        $parts = parse_url((string) config('erp.base_url'));

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return '';
        }

        return ' '.$parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
