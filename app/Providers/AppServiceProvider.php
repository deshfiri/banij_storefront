<?php

namespace App\Providers;

use App\Erp\Client;
use App\Support\Tracking;
use App\Support\TrustedProxies;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, fn (): Client => Client::fromConfig());
        // This request's tracking: the shop's tags, the page's events, the CSP nonce.
        $this->app->scoped(Tracking::class);
    }

    public function boot(): void
    {
        // Behind a load balancer or proxy you control: believe X-Forwarded-For and -Proto,
        // never a forwarded host or path, which nothing in front of a shop needs to send.
        $proxies = TrustedProxies::from(config('storefront.trusted_proxy'));

        if ($proxies !== null) {
            TrustProxies::at($proxies);
            TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
        }

        // The messages queued by flash_message(), shown once by the layout.
        View::composer('layouts.app', function (ViewInstance $view): void {
            $view->with('flash', (array) session()->pull('storefront_messages', []));
        });
    }
}
