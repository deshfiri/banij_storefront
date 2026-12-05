@php
    $brand = $site['branding'] ?? [];
    // The shop's colours (LoadStorefront); the storefront's own on pages drawn without a shop.
    $theme = $theme ?? \App\Services\Theme::fallback();
    $shopName = (string) ($site['name'] ?? config('app.name'));
    // The home page's title is the shop and its tagline ("ektto – Bringing unity…"); any other page, "Page · Shop".
    $tagline = trim((string) ($brand['tagline'] ?? ''));
    $pageTitle = isset($title) && $title !== '' && $title !== $shopName
        ? $title . ' · ' . $shopName
        : ($tagline !== '' ? $shopName . ' – ' . $tagline : $shopName);
    // A page with no description of its own is described by the tagline.
    $description = ! empty($description) ? $description : ($tagline !== '' ? $tagline : null);
    $logo = safe_url($brand['logo_url'] ?? null);
    $initial = mb_strtoupper(mb_substr(trim($shopName) === '' ? '?' : trim($shopName), 0, 1));
    $locale = $locale ?? 'en';
    $other = $locale === 'bn' ? 'en' : 'bn';
    $otherLabel = $other === 'en' ? 'English' : 'বাংলা';
    // Where the language switch returns to: this very page (a GET's path and query).
    // Path within the app (no base folder), so redirect() can add the base back itself.
    $backQuery = request()->isMethod('GET') ? (string) request()->getQueryString() : '';
    $backPath = request()->getPathInfo().($backQuery !== '' ? '?'.$backQuery : '');
    $cartCount = $cartCount ?? 0;
    $homeCategories = $homeCategories ?? [];
    // The home page's own view (it hands over $deals); a closed or error page on "/" is not it.
    $isHome = request()->routeIs('home') && isset($deals);
    $pageClass = $isHome ? 'page page-home' : (request()->routeIs('products.show') ? 'page page-product' : 'page');
    // Screens with their own sticky action bar on a phone hide the tab bar.
    $hasActionBar = request()->routeIs('products.show', 'checkout.form');
    $tab = match (true) {
        $isHome => 'home',
        request()->routeIs('products.*', 'categories.show', 'search') => 'shop',
        request()->routeIs('cart.*', 'checkout.*') => 'cart',
        request()->routeIs('track.*', 'orders.*') => 'track',
        request()->routeIs('account', 'account.*', 'login', 'register', 'password.*') => 'account',
        request()->routeIs('contact', 'about') => 'help',
        default => '',
    };
    $me = auth()->user();
    $meInitials = $me ? mb_strtoupper(implode('', array_map(static fn ($part) => mb_substr($part, 0, 1), array_slice(preg_split('/\s+/u', trim($me->name)) ?: [], 0, 2)))) : '';
    $userIco = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';
    $ordersIco = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>';
    $pinIco = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
    $gearIco = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>';
@endphp
<!doctype html>
<html lang="{{ $locale }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $pageTitle }}</title>
    @if (!empty($description))
        <meta name="description" content="{{ $description }}">
    @endif
    @if (!empty($noindex))
        <meta name="robots" content="noindex, nofollow">
    @endif
    @php $favicon = safe_url($brand['favicon_url'] ?? null) ?: $logo; @endphp
    @if ($favicon !== '')
        <link rel="icon" href="{{ $favicon }}">
        <link rel="apple-touch-icon" href="{{ $favicon }}">
    @endif
    <meta name="theme-color" content="{{ $theme['primary'] }}">
    <meta name="color-scheme" content="light">
    @php
        $tracking = app(\App\Support\Tracking::class);
        $tagsOn = $tracking->active();
        $nonceAttr = $tagsOn ? ' nonce="'.e($tracking->nonce()).'"' : '';
    @endphp
    @if ($tracking->google('search_console_verification'))
        <meta name="google-site-verification" content="{{ $tracking->google('search_console_verification') }}">
    @endif
    @if (!empty($tracking->config()['meta']['domain_verification']))
        <meta name="facebook-domain-verification" content="{{ $tracking->config()['meta']['domain_verification'] }}">
    @endif
    @if ($tagsOn)
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @php
            $trackingConfig = [
                ...$tracking->config(),
                'currency' => (string) ($site['currency'] ?? 'BDT'),
                'relay_url' => route('tracking.relay'),
                'user' => \App\Support\Tracking::user(auth()->user() instanceof \App\Models\Customer ? auth()->user() : null),
            ];
        @endphp
        <script type="application/json" id="sf-tracking-config">{!! json_encode($trackingConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
        <script src="{{ versioned_asset('js/tracking.js') }}"{!! $nonceAttr !!}></script>
    @endif
    @if (!empty($image))
        <meta property="og:image" content="{{ safe_url($image) }}">
        <meta property="og:title" content="{{ $title ?? '' }}">
    @endif
    <link rel="preload" href="{{ asset('assets/fonts/poppins-400.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('assets/fonts/poppins-600.woff2') }}" as="font" type="font/woff2" crossorigin>
    @if ($locale === 'bn')
        <link rel="preload" href="{{ asset('assets/fonts/noirrit-400.ttf') }}" as="font" type="font/ttf" crossorigin>
    @endif
    <link rel="stylesheet" href="{{ versioned_asset('css/app.css') }}">
    @stack('styles')
    <style>{!! $theme['css'] !!}</style>
    <script src="{{ versioned_asset('js/theme.js') }}"{!! $nonceAttr !!}></script>
</head>

<body class="{{ $hasActionBar ? 'has-action-bar' : 'has-tabbar' }}">
    <a class="skip" href="#main">{{ t('nav.skip') }}</a>

    {{-- Top loading bar while the next page loads (driven by app.js). --}}
    <div id="pageloader" aria-hidden="true"><div id="pageloader-fill"></div></div>
    @include('partials.page-skeletons')

    {{-- Messages for the visitor, as DFCOMMERCE toasts: a title and the message. A form's
         first error is shown here too, beside the field it belongs to. --}}
    @php
        $toasts = $flash ?? [];
        if (isset($errors) && $errors->any() && ! in_array('error', array_column($toasts, 'type'), true)) {
            $toasts[] = ['type' => 'error', 'message' => $errors->first()];
        }
    @endphp
    <div id="df-toasts" class="df-toasts" aria-live="polite" aria-atomic="true"
        data-titles="{{ json_encode(['success' => t('toast.success'), 'warning' => t('toast.warning'), 'error' => t('toast.error'), 'info' => t('toast.info')], JSON_UNESCAPED_UNICODE) }}">
        @foreach ($toasts as $message)
            @php $kind = in_array($message['type'], ['success', 'warning', 'error', 'info'], true) ? $message['type'] : 'info'; @endphp
            <div class="flash flash-{{ $kind }} df-toast df-toast-{{ $kind }}" role="{{ $kind === 'error' ? 'alert' : 'status' }}">
                <span class="df-toast-accent" aria-hidden="true"></span>
                <span class="df-toast-ico" aria-hidden="true">
                    @if ($kind === 'success')
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    @elseif ($kind === 'warning')
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    @elseif ($kind === 'error')
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    @else
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    @endif
                </span>
                <span class="df-toast-body">
                    <span class="df-toast-title">{{ t('toast.'.$kind) }}</span>
                    <span class="df-toast-msg">{{ $message['message'] }}</span>
                </span>
                <button type="button" class="df-toast-x" data-toast-close aria-label="{{ t('toast.dismiss') }}">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
                <span class="df-toast-prog" aria-hidden="true"></span>
            </div>
        @endforeach
    </div>

    {{-- ================================================================ HEADER --}}
    @php
        // The search box's suggestions (app.js): where to ask, the category chips, and its words.
        $searchLabels = [
            'recent' => t('search.recent'), 'trending' => t('search.trending'), 'products' => t('search.products'),
            'categories' => t('search.categories'), 'brands' => t('search.brands'), 'all' => t('search.see_all'),
            'none' => t('search.no_match'), 'start' => t('search.start'), 'searching' => t('search.searching'),
            'everything' => t('search.all_products'), 'error' => t('error.generic'),
        ];
        $searchChips = array_values(array_filter(array_map(static fn ($c) => (string) ($c['name'] ?? ''), array_slice($categories ?? [], 0, 8))));
    @endphp
    <header class="site-header" data-suggest-url="{{ route('search.suggest') }}" data-search-url="{{ route('search') }}"
        data-trending="{{ json_encode($searchChips, JSON_UNESCAPED_UNICODE) }}" data-search-labels="{{ json_encode($searchLabels, JSON_UNESCAPED_UNICODE) }}">
        <div class="mw hdr-main">
            <a href="{{ route('home') }}" class="hdr-logo" aria-label="{{ $shopName }}">
                @if ($logo !== '')
                    <img src="{{ $logo }}" alt="{{ $shopName }}" width="200" height="42" data-fallback="hdr-brand-fallback">
                @endif
                <span class="hdr-brand-fallback" style="display:contents" {!! $logo !== '' ? 'hidden' : '' !!}>
                    <span class="brand-mark" aria-hidden="true">{{ $initial }}</span>
                    <span class="brand-name">{{ $shopName }}</span>
                </span>
            </a>

            <form class="search-bar hdr-search" action="{{ route('search') }}" method="get" role="search">
                <label class="sr-only" for="q">{{ t('nav.search') }}</label>
                <input id="q" name="q" type="search" maxlength="100" value="{{ $searchTerm ?? '' }}" placeholder="{{ t('nav.search_placeholder') }}" autocomplete="off" enterkeyhint="search">
                <button class="search-bar-btn" type="submit" aria-label="{{ t('nav.search') }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                </button>
            </form>

            <div class="hdr-spacer"></div>

            <nav class="hdr-icons" aria-label="{{ t('nav.account') }}">
                <a href="{{ route('track.form') }}" class="hdr-ibtn hdr-track" title="{{ t('nav.track') }}">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/><circle cx="18.5" cy="15.5" r="2.5"/><path d="M20.27 17.27 22 19"/></svg>
                    <span class="sr-only">{{ t('nav.track') }}</span>
                </a>

                <form action="{{ route('locale.update') }}" method="post">
                    @csrf
                    <input type="hidden" name="locale" value="{{ $other }}">
                    <input type="hidden" name="back" value="{{ $backPath }}">
                    <button type="submit" lang="{{ $other }}" class="hdr-ibtn hdr-locale" title="{{ t('nav.language') }}: {{ $otherLabel }}" aria-label="{{ t('nav.language') }}: {{ $otherLabel }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                        <span class="hdr-lang-badge" lang="{{ $locale }}" aria-hidden="true">{{ $locale === 'bn' ? 'বাং' : 'EN' }}</span>
                    </button>
                </form>

                <a href="{{ route('cart.show') }}" class="hdr-ibtn hdr-cart" title="{{ t('nav.cart') }}" data-cart-open>
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                    <span class="sr-only">{{ t('nav.cart') }}</span>
                    @if ($cartCount > 0)
                        <span class="hdr-badge" aria-label="{{ t('nav.cart_items', ['n' => (string) $cartCount]) }}">{{ num($cartCount) }}</span>
                    @endif
                </a>

                {{-- Account: sign in, or the signed-in customer's own menu (desktop; phones use the menu and tab bar). --}}
                @if ($me)
                    <details class="hdr-acct">
                        <summary class="hdr-ibtn hdr-acct-btn" title="{{ t('account.title') }}">
                            <span class="hdr-avatar" aria-hidden="true">{{ $meInitials }}</span>
                            <span class="sr-only">{{ t('account.title') }}</span>
                        </summary>
                        <div class="hdr-menu-panel">
                            <p class="hdr-acct-who"><strong>{{ $me->name }}</strong><span>{{ $me->email ?: $me->mobile }}</span></p>
                            <a href="{{ route('account.orders') }}">{!! $ordersIco !!}{{ t('account.orders') }}</a>
                            <a href="{{ route('account.addresses') }}">{!! $pinIco !!}{{ t('account.addresses') }}</a>
                            <a href="{{ route('account.settings') }}">{!! $gearIco !!}{{ t('account.settings') }}</a>
                            <form action="{{ route('logout') }}" method="post">@csrf<button type="submit">{{ t('auth.sign_out') }}</button></form>
                        </div>
                    </details>
                @else
                    <a href="{{ route('login') }}" class="hdr-ibtn hdr-signin" title="{{ t('auth.sign_in') }}">
                        {!! $userIco !!}
                        <span class="sr-only">{{ t('auth.sign_in') }}</span>
                    </a>
                @endif

                <details class="hdr-menu">
                    <summary class="hdr-ibtn" aria-label="{{ t('nav.menu_open') }}">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                        <span class="sr-only">{{ t('nav.menu') }}</span>
                    </summary>
                    <div class="hdr-menu-panel">
                        @if ($me)
                            <p class="hdr-acct-who"><strong>{{ $me->name }}</strong><span>{{ $me->email ?: $me->mobile }}</span></p>
                            <a href="{{ route('account.orders') }}">{!! $ordersIco !!}{{ t('account.orders') }}</a>
                            <a href="{{ route('account.addresses') }}">{!! $pinIco !!}{{ t('account.addresses') }}</a>
                            <a href="{{ route('account.settings') }}">{!! $gearIco !!}{{ t('account.settings') }}</a>
                        @else
                            <a href="{{ route('login') }}">{!! $userIco !!}{{ t('auth.sign_in') }}</a>
                            <a href="{{ route('register') }}">{!! $userIco !!}{{ t('auth.create_account') }}</a>
                        @endif
                        <span class="hdr-menu-sep" aria-hidden="true"></span>
                        <a href="{{ route('track.form') }}">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/><circle cx="18.5" cy="15.5" r="2.5"/><path d="M20.27 17.27 22 19"/></svg>
                            {{ t('nav.track') }}
                        </a>
                        <a href="{{ route('about') }}">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                            {{ t('page.about') }}
                        </a>
                        <a href="{{ route('contact') }}">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                            {{ t('page.contact') }}
                        </a>
                        @if ($me)
                            <form action="{{ route('logout') }}" method="post">@csrf<button type="submit">{{ t('auth.sign_out') }}</button></form>
                        @endif
                    </div>
                </details>
            </nav>
        </div>

        {{-- Phone: the search gets a row of its own. --}}
        <div class="hdr-search-row">
            <form class="mw" action="{{ route('search') }}" method="get" role="search">
                <div class="search-bar">
                    <label class="sr-only" for="q-m">{{ t('nav.search') }}</label>
                    <input id="q-m" name="q" type="search" maxlength="100" value="{{ $searchTerm ?? '' }}" placeholder="{{ t('nav.search_placeholder') }}" autocomplete="off" enterkeyhint="search">
                    <button class="search-bar-btn" type="submit" aria-label="{{ t('nav.search') }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                    </button>
                </div>
            </form>
        </div>

        @include('partials.category_navigation')
    </header>

    @if (!($site['accepting_orders'] ?? true))
        <div class="notice" role="status"><div class="mw">{{ t('site.not_accepting') }}</div></div>
    @endif

    <main id="main">
        @if ($isHome)
            @php
                // The slides (or the single banner) are the shop's own, from Banij; nothing is drawn
                // over the picture. Slides come first; a shop without any keeps its one banner.
                $slides = is_array($brand['slides'] ?? null) ? $brand['slides'] : [];
                $banner = $slides === [] ? safe_url($brand['banner_url'] ?? null) : '';
                $bannerLink = is_array($brand['banner_link'] ?? null) ? $brand['banner_link'] : null;
                $bannerLabel = t('home.banner_label', ['name' => $shopName]);
                $hasHero = $slides !== [] || $banner !== '';
            @endphp
            <section class="mw home-top" aria-label="{{ $bannerLabel }}">
                @if ($slides !== [])
                    <div class="hero-slider{{ count($slides) > 1 ? ' is-multi' : '' }}" data-hero-slider data-fallback-id="banner-fallback" aria-roledescription="carousel">
                        @foreach ($slides as $index => $slide)
                            <div class="hero-slide{{ $index === 0 ? ' is-active' : '' }}" role="group" aria-roledescription="slide" aria-label="{{ t('home.slide_label', ['n' => num((string) ($index + 1)), 'total' => num((string) count($slides))]) }}"{!! $index > 0 ? ' aria-hidden="true"' : '' !!}>
                                @if ($slide['link'] !== null)<a href="{{ $slide['link']['url'] }}"{!! $slide['link']['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' !!}@if ($slide['alt'] === '') aria-label="{{ $bannerLabel }}"@endif>@endif
                                <picture>
                                    <img src="{{ $slide['image'] }}" alt="{{ $slide['alt'] }}" width="1280" height="400" decoding="async" {!! $index === 0 ? 'fetchpriority="high"' : 'loading="lazy"' !!}>
                                </picture>
                                @if ($slide['link'] !== null)</a>@endif
                            </div>
                        @endforeach
                        @if (count($slides) > 1)
                            <div class="hero-dots" role="group" aria-label="{{ t('home.slides') }}">
                                @foreach ($slides as $index => $slide)
                                    <button type="button" class="hero-dot" data-slide="{{ $index }}" aria-label="{{ t('home.slide_go', ['n' => num((string) ($index + 1))]) }}"{!! $index === 0 ? ' aria-current="true"' : '' !!}></button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @elseif ($banner !== '')
                    <div class="hero-slider">
                        @if ($bannerLink !== null)
                            <a href="{{ $bannerLink['url'] }}"{!! $bannerLink['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' !!} aria-label="{{ $bannerLabel }}">
                                <img src="{{ $banner }}" alt="" width="1280" height="400" fetchpriority="high" decoding="async" data-fallback="banner-fallback">
                            </a>
                        @else
                            <img src="{{ $banner }}" alt="" width="1280" height="400" fetchpriority="high" decoding="async" data-fallback="banner-fallback">
                        @endif
                    </div>
                @endif
                <div id="banner-fallback" class="v2-hero" {!! $hasHero ? 'hidden' : '' !!}>
                    <div class="v2-hero-body">
                        <p class="v2-eyebrow">{{ t('home.welcome', ['name' => $shopName]) }}</p>
                        <h1>{{ $shopName }}</h1>
                        @if (!empty($brand['tagline']))
                            <p>{{ $brand['tagline'] }}</p>
                        @endif
                        <a class="btn" href="{{ route('products.index') }}">{{ t('home.shop_now') }}</a>
                    </div>
                </div>
            </section>
        @endif

        <div class="mw {{ $pageClass }}">
            {{-- The home page's own lists, unless the shop arranged its sections in Banij (home.blade.php draws those). --}}
            @if ($isHome && empty($sections))
                @include('partials.categorybyproduct')
                @include('partials.trending')
            @endif

            @yield('content')
        </div>
    </main>

    {{-- ================================================================ FOOTER
         Everything here is the shop's own, as the ERP sends it (name, logo, tagline,
         about, contact, payment methods). A detail the shop has not filled in is left out. --}}
    @php
        $contact = $site['contact'] ?? [];
        $acceptedGateways = array_values(array_filter((array) ($site['gateways'] ?? []), 'is_array'));
        $acceptsCod = !empty($site['cod']['enabled']);
        $acceptsOnline = in_array('online', (array) ($site['payment_methods'] ?? []), true);
        $footerCategories = array_slice(array_values(array_filter((array) ($categories ?? []), static fn ($c) => is_array($c) && ($c['slug'] ?? '') !== '')), 0, 5);
        // Social pages (config/storefront.php → SOCIAL_* in .env).
        $socialLinks = \App\Support\Social::links($site ?? null);
        $socialNames = \App\Support\Social::NAMES;
        $socialIcons = \App\Support\Social::ICONS;
        $hasContact = !empty($contact['phone']) || !empty($contact['email']) || !empty($contact['address']);
        [$creditBefore, $creditAfter] = explode(':banij', t('footer.powered'), 2);

    @endphp
    <footer class="ft">
        <div class="mw ft-main">
            {{-- Brand --}}
            <div class="ft-brand">
                <a href="{{ route('home') }}" class="ft-logo" aria-label="{{ $shopName }}">
                    @if ($logo !== '')
                        <img src="{{ $logo }}" alt="" loading="lazy" data-fallback="footer-brand-name">
                    @endif
                    <span class="footer-brand-name" style="display:contents" {!! $logo !== '' ? 'hidden' : '' !!}>
                        <span class="brand-mark" aria-hidden="true">{{ $initial }}</span>
                        <span class="brand-name">{{ $shopName }}</span>
                    </span>
                </a>
                @if (!empty($brand['tagline']))
                    <p class="ft-tagline">{{ $brand['tagline'] }}</p>
                @endif
                @if ($hasContact || $socialLinks !== [])
                    <div class="ft-brand-contact ft-acc">
                        <button type="button" class="ft-h ft-acc-head" aria-expanded="false" aria-controls="footer-contact" data-ft-acc>
                            <span>{{ t('contact.title') }}</span><span class="ft-acc-sign" aria-hidden="true"></span>
                        </button>
                        <div class="ft-acc-body" id="footer-contact">
                            <div class="ft-acc-content">
                                @if ($hasContact)
                                    <ul class="ft-contact">
                                        @if (!empty($contact['phone']))
                                            <li>
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $contact['phone']) }}">{{ $contact['phone'] }}</a>
                                            </li>
                                        @endif
                                        @if (!empty($contact['email']))
                                            <li>
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                                                <a href="mailto:{{ $contact['email'] }}">{{ $contact['email'] }}</a>
                                            </li>
                                        @endif
                                        @if (!empty($contact['address']))
                                            <li>
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                                <span>{{ $contact['address'] }}</span>
                                            </li>
                                        @endif
                                    </ul>
                                @endif

                                {{-- Social pages (config/storefront.php → SOCIAL_* in .env): only the ones set. --}}
                                @if ($socialLinks !== [])
                                    <ul class="ft-social" aria-label="{{ t('footer.follow') }}">
                                        @foreach ($socialLinks as $network => $link)
                                            <li><a href="{{ $link }}" target="_blank" rel="noopener noreferrer" class="social-icon-btn ft-social-{{ $network }}" aria-label="{{ $socialNames[$network] }}" title="{{ $socialNames[$network] }}">{!! $socialIcons[$network] !!}</a></li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            {{-- Shop --}}
            <div class="ft-col ft-acc">
                <button type="button" class="ft-h ft-acc-head" aria-expanded="false" data-ft-acc><span>{{ t('footer.shop') }}</span><span class="ft-acc-sign" aria-hidden="true"></span></button>
                <div class="ft-acc-body">
                    <ul>
                        <li><a href="{{ route('products.index') }}">{{ t('nav.all') }}</a></li>
                        <li><a href="{{ route('products.index', ['sort' => 'newest']) }}">{{ t('home.new_arrivals') }}</a></li>
                        <li><a href="{{ route('products.index', ['sort' => 'best_selling']) }}">{{ t('home.best_sellers') }}</a></li>
                    </ul>
                </div>
            </div>

            {{-- Categories (the ERP's) --}}
            @if ($footerCategories !== [])
                <div class="ft-col ft-acc">
                    <button type="button" class="ft-h ft-acc-head" aria-expanded="false" data-ft-acc><span>{{ t('nav.categories') }}</span><span class="ft-acc-sign" aria-hidden="true"></span></button>
                    <div class="ft-acc-body">
                        <ul>
                            @foreach ($footerCategories as $footerCategory)
                                <li><a href="{{ route('categories.show', ['slug' => (string) $footerCategory['slug']]) }}">{{ $footerCategory['name'] ?? '' }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            {{-- Help --}}
            <div class="ft-col ft-acc">
                <button type="button" class="ft-h ft-acc-head" aria-expanded="false" data-ft-acc><span>{{ t('footer.help') }}</span><span class="ft-acc-sign" aria-hidden="true"></span></button>
                <div class="ft-acc-body">
                    <ul>
                        <li><a href="{{ route('track.form') }}">{{ t('nav.track') }}</a></li>
                        <li><a href="{{ route('contact') }}">{{ t('page.contact') }}</a></li>
                        <li><a href="{{ route('about') }}">{{ t('page.about') }}</a></li>
                        <li><a href="{{ $me ? route('account.orders') : route('login') }}">{{ t('account.title') }}</a></li>
                    </ul>
                </div>
            </div>

            {{-- Policies --}}
            <div class="ft-col ft-acc">
                <button type="button" class="ft-h ft-acc-head" aria-expanded="false" data-ft-acc><span>{{ t('footer.policies') }}</span><span class="ft-acc-sign" aria-hidden="true"></span></button>
                <div class="ft-acc-body">
                    <ul>
                        <li><a href="{{ route('policy.privacy') }}">{{ t('page.privacy') }}</a></li>
                        <li><a href="{{ route('policy.terms') }}">{{ t('page.terms') }}</a></li>
                        <li><a href="{{ route('policy.delivery') }}">{{ t('page.delivery_returns') }}</a></li>
                    </ul>
                </div>
            </div>

        </div>

        {{-- Bottom bar --}}
        <div class="ft-bottom">
            <div class="mw ft-bottom-inner">
                <p class="ft-copy">
                    {{ t('footer.rights', ['year' => gmdate('Y'), 'name' => $shopName]) }}
                    <span class="ft-powered">· {{ $creditBefore }}<a class="ft-powered-link" href="https://www.banij.co"><img src="{{ versioned_asset('img/banij-footer-logo.png') }}" alt="Banij" width="2602" height="910" loading="lazy" decoding="async"></a>{{ $creditAfter }}</span>
                </p>
                {{-- Ways to pay: the card and mobile-banking badges (one line on a computer, two on a phone). --}}
                <div class="ft-pay">
                    <span class="ft-pay-label">{{ t('footer.we_accept') }}</span>
                    <picture class="ft-paywith">
                        <source media="(max-width: 768px)" srcset="{{ versioned_asset('img/pay-with-mobile.webp') }}" width="1100" height="250">
                        <img src="{{ versioned_asset('img/pay-with.webp') }}" width="1800" height="128" alt="{{ t('footer.pay_with_alt') }}" loading="lazy" decoding="async">
                    </picture>
                </div>
            </div>
        </div>
    </footer>

    {{-- Phone: an app-style tab bar. --}}
    <nav class="tabbar" aria-label="{{ t('nav.account') }}">
        <a href="{{ route('home') }}" class="tab{{ $tab === 'home' ? ' is-on' : '' }}" @if ($tab === 'home') aria-current="page" @endif>
            <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9.5 12 3l9 6.5V20a1.5 1.5 0 0 1-1.5 1.5H15V15H9v6.5H4.5A1.5 1.5 0 0 1 3 20Z"/></svg>
            <span>{{ t('nav.home') }}</span>
        </a>
        <a href="{{ route('products.index') }}" class="tab{{ $tab === 'shop' ? ' is-on' : '' }}" @if ($tab === 'shop') aria-current="page" @endif>
            <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7.5" height="7.5" rx="2"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="2"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="2"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="2"/></svg>
            <span>{{ t('nav.shop') }}</span>
        </a>
        <a href="{{ route('cart.show') }}" data-cart-open class="tab tab-cart{{ $tab === 'cart' ? ' is-on' : '' }}" @if ($tab === 'cart') aria-current="page" @endif>
            <span class="tab-cart-ico">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                @if ($cartCount > 0)<span class="tab-badge" aria-label="{{ t('nav.cart_items', ['n' => (string) $cartCount]) }}">{{ num($cartCount) }}</span>@endif
            </span>
            <span>{{ t('nav.cart') }}</span>
        </a>
        <a href="{{ route('track.form') }}" class="tab{{ $tab === 'track' ? ' is-on' : '' }}" @if ($tab === 'track') aria-current="page" @endif>
            <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/><circle cx="18.5" cy="15.5" r="2.5"/><path d="M20.27 17.27 22 19"/></svg>
            <span>{{ t('nav.track') }}</span>
        </a>
        <a href="{{ $me ? route('account.orders') : route('login') }}" class="tab{{ $tab === 'account' ? ' is-on' : '' }}" @if ($tab === 'account') aria-current="page" @endif>
            @if ($me)
                <span class="tab-avatar" aria-hidden="true">{{ $meInitials }}</span>
            @else
                <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            @endif
            <span>{{ $me ? t('account.title') : t('auth.sign_in') }}</span>
        </a>
    </nav>

    {{-- Cart sidebar (the DFCOMMERCE drawer): opened by app.js; without script the cart links go to the cart page. --}}
    <div class="cs-overlay" id="cs-overlay" data-cart-close hidden></div>
    <aside class="cs" id="cs" role="dialog" aria-modal="true" aria-labelledby="cs-title" hidden
        data-drawer-url="{{ route('cart.drawer') }}" data-add-url="{{ route('cart.add') }}"
        data-qty-url="{{ route('cart.quantity') }}" data-remove-url="{{ route('cart.remove') }}" data-cart-error="{{ t('error.generic') }}"
        data-count-label="{{ t('nav.cart_items', ['n' => ':n']) }}">
        <form hidden aria-hidden="true">@csrf</form>
        <div class="cs-head">
            <div class="cs-head-l">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                <h2 id="cs-title">{{ t('cart.drawer_title') }}</h2>
                <span class="cs-count" data-cart-count>{{ num((string) $cartCount) }}</span>
            </div>
            <button type="button" class="cs-close" data-cart-close aria-label="{{ t('cart.close') }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="cs-error" data-cart-fallback hidden>
            <p role="alert">{{ t('error.generic') }}</p>
            <a href="{{ route('cart.show') }}" class="btn btn-quiet drawer-action">{{ t('cart.view_full') }}</a>
        </div>
        <div class="cs-content" data-cart-content aria-live="polite"></div>
        <div class="cs-skeleton" aria-hidden="true">
            <div class="cs-body sk-pulse">@include('partials.skeleton-parts', ['part' => 'items', 'count' => 3])</div>
            <div class="cs-foot sk-stack sk-pulse">
                @include('partials.skeleton-parts', ['part' => 'totals'])
                <span class="sk-block sk-control sk-action"></span>
            </div>
        </div>
    </aside>

    <span id="cart-add-status" class="sr-only" role="status"></span>
    <dialog class="product-options" id="product-options" aria-labelledby="product-options-title" aria-describedby="product-options-name">
        <header class="product-options-head">
            <h2 id="product-options-title">{{ t('product.view_options') }}</h2>
            <p id="product-options-name" data-options-name></p>
        </header>
        <form method="post" action="{{ route('cart.add') }}" data-options-form>
            @csrf
            <input type="hidden" name="product">
            <input type="hidden" name="quantity">
            <fieldset class="product-options-field">
                <legend class="sr-only">{{ t('product.option') }}</legend>
                <div class="product-options-list" data-options-list></div>
            </fieldset>
            <p class="product-options-error" role="alert" data-options-error hidden></p>
            <div class="product-options-actions">
                <button type="button" class="btn btn-quiet" data-options-cancel>{{ t('ui.cancel') }}</button>
                <button type="submit" class="btn" disabled>{{ t('product.add') }}</button>
            </div>
        </form>
    </dialog>

    @if ($tagsOn)
        @foreach ($tracking->events() as $trackEvent)
            <script type="application/json" class="sf-ev">{!! json_encode($trackEvent, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
        @endforeach
        @if (($tracking->config()['consent_mode'] ?? 'granted') === 'ask' && ! in_array(request()->cookie(\App\Support\Tracking::CONSENT_COOKIE), ['granted', 'denied'], true))
            <div class="consent" role="dialog" aria-live="polite" aria-label="{{ t('consent.title') }}" data-consent hidden>
                <p class="consent-text">{{ t('consent.text') }} <a href="{{ route('policy.privacy') }}">{{ t('page.privacy') }}</a></p>
                <div class="consent-actions">
                    <button type="button" class="btn btn-quiet" data-consent-choice="denied">{{ t('consent.reject') }}</button>
                    <button type="button" class="btn" data-consent-choice="granted">{{ t('consent.accept') }}</button>
                </div>
            </div>
        @endif
    @endif
    <script src="{{ versioned_asset('js/app.js') }}" defer{!! $nonceAttr !!}></script>
</body>

</html>
