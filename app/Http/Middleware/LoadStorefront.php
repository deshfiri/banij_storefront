<?php

namespace App\Http\Middleware;

use App\Erp\Client;
use App\Services\Basket;
use App\Services\Catalog;
use App\Services\Site;
use App\Services\Theme;
use App\Support\Tracking;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * What every shop page needs before it runs: the visitor's language, the shop's
 * own status (an unavailable shop answers every page with that, and nothing
 * else), and the figures the layout shows — the shop, the basket count, the menu.
 */
class LoadStorefront
{
    public const LOCALE_COOKIE = 'sf_locale';

    public function __construct(private readonly Site $siteReader, private readonly Catalog $catalog, private readonly Theme $theme) {}

    public function handle(Request $request, Closure $next): Response
    {
        $site = $this->siteReader->get();
        app(Tracking::class)->load($site);

        app()->setLocale($this->locale($request, (string) $site['default_locale']));

        $status = (string) ($site['status'] ?? 'unavailable');

        // The shop's colours (picked in the admin panel, or read from its logo); never fails a page.
        try {
            View::share('theme', $this->theme->for($site));
        } catch (Throwable $e) {
            report($e);
            View::share('theme', Theme::fallback());
        }

        if (! (($site['known'] ?? false) && $status === 'open')) {
            View::share(['site' => $site, 'cartCount' => 0, 'categories' => [], 'homeCategories' => [], 'locale' => app()->getLocale()]);

            return response()
                ->view('errors.closed', [
                    'closedStatus' => ($site['known'] ?? false) ? $status : (Client::missingSettings() !== [] ? 'not_connected' : 'unreachable'),
                    'message' => $site['maintenance_message'] ?? null,
                ], 503)
                ->header('Retry-After', '120');
        }

        $basket = Basket::forToken($request->cookie(Basket::COOKIE));

        $categories = $this->catalog->categories();

        View::share([
            'site' => $site,
            'cartCount' => $basket->count(),
            'categories' => array_slice($categories, 0, 10),
            'homeCategories' => array_slice(array_filter($categories, static fn (array $category): bool => ! empty($category['slug'])), 0, 12),
            'locale' => app()->getLocale(),
            'currentPath' => '/'.ltrim($request->path(), '/'),
            'searchTerm' => request_string($request, 'q'),
        ]);

        return $next($request);
    }

    private function locale(Request $request, string $shopDefault): string
    {
        $supported = (array) config('storefront.locales');
        $cookie = $request->cookie(self::LOCALE_COOKIE);

        if (is_string($cookie) && in_array($cookie, $supported, true)) {
            return $cookie;
        }

        return in_array($shopDefault, $supported, true) ? $shopDefault : 'en';
    }
}
