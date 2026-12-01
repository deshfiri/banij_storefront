@php
    $brand = $site['branding'] ?? [];
    $shopName = (string) ($site['name'] ?? config('app.name'));
    $pageTitle = isset($title) && $title !== '' && $title !== $shopName ? $title . ' · ' . $shopName : $shopName;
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
    // The home page's own view (it hands over $deals); a closed or error page on "/" is not it.
    $isHome = request()->routeIs('home') && isset($deals);
    $pageClass = $isHome ? 'page page-home' : (request()->routeIs('products.show') ? 'page page-product' : 'page');
    // Screens with their own sticky action bar on a phone (Add to cart, Review order) hide the tab bar.
    $hasActionBar = request()->routeIs('products.show', 'checkout.form');
    $tab = match (true) {
        $isHome => 'home',
        request()->routeIs('products.*', 'categories.show', 'search') => 'shop',
        request()->routeIs('cart.*', 'checkout.*') => 'cart',
        request()->routeIs('track.*', 'orders.*') => 'track',
        request()->routeIs('contact', 'about') => 'help',
        default => '',
    };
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
    <meta name="theme-color" content="#E5252A">
    <meta name="color-scheme" content="light">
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
    <script src="{{ versioned_asset('js/theme.js') }}"></script>
</head>

<body class="{{ $hasActionBar ? 'has-action-bar' : 'has-tabbar' }}">
    <a class="skip" href="#main">{{ t('nav.skip') }}</a>

    {{-- Top loading bar while the next page loads (driven by app.js). --}}
    <div id="pageloader" aria-hidden="true"><div id="pageloader-fill"></div></div>

    {{-- Messages queued for the visitor, shown as toasts. --}}
    <div id="df-toasts" class="df-toasts" aria-live="polite">
        @foreach ($flash ?? [] as $message)
            <div class="flash flash-{{ $message['type'] }}" role="{{ $message['type'] === 'error' ? 'alert' : 'status' }}">
                <span class="df-toast-accent" aria-hidden="true"></span>
                <span class="df-toast-ico" aria-hidden="true">
                    @if ($message['type'] === 'success')
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    @elseif ($message['type'] === 'warning')
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    @elseif ($message['type'] === 'error')
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    @else
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    @endif
                </span>
                <span class="df-toast-msg">{{ $message['message'] }}</span>
                <button type="button" class="df-toast-x" data-toast-close hidden aria-label="×">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
                <span class="df-toast-prog" aria-hidden="true"></span>
            </div>
        @endforeach
    </div>

    {{-- ================================================================ HEADER --}}
    <header class="site-header">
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
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>
                    <span class="hdr-ibtn-label">{{ t('nav.track') }}</span>
                </a>

                <form action="{{ route('locale.update') }}" method="post">
                    @csrf
                    <input type="hidden" name="locale" value="{{ $other }}">
                    <input type="hidden" name="back" value="{{ $backPath }}">
                    <button type="submit" lang="{{ $other }}" class="hdr-ibtn hdr-locale" title="{{ t('nav.language') }}: {{ $otherLabel }}" aria-label="{{ t('nav.language') }}: {{ $otherLabel }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                        <span class="hdr-lang-badge" lang="{{ $locale }}" aria-hidden="true">{{ $locale === 'bn' ? 'বাং' : 'EN' }}</span>
                    </button>
                </form>

                <a href="{{ route('cart.show') }}" class="hdr-ibtn" title="{{ t('nav.cart') }}">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                    <span class="sr-only">{{ t('nav.cart') }}</span>
                    @if ($cartCount > 0)
                        <span class="hdr-badge" aria-label="{{ t('nav.cart_items', ['n' => (string) $cartCount]) }}">{{ num($cartCount) }}</span>
                    @endif
                </a>

                <details class="hdr-menu">
                    <summary class="hdr-ibtn" aria-label="{{ t('nav.menu_open') }}">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                        <span class="sr-only">{{ t('nav.menu') }}</span>
                    </summary>
                    <div class="hdr-menu-panel">
                        <a href="{{ route('track.form') }}">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>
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
                // The banner is the shop's own, from the ERP; nothing is drawn over the picture.
                $banner = safe_url($brand['banner_url'] ?? null);
                $bannerLink = is_array($brand['banner_link'] ?? null) ? $brand['banner_link'] : null;
                $bannerLabel = t('home.banner_label', ['name' => $shopName]);
            @endphp
            <section class="mw home-top" aria-label="{{ $bannerLabel }}">
                @if ($banner !== '')
                    <div class="hero-slider">
                        @if ($bannerLink !== null)
                            <a href="{{ $bannerLink['url'] }}"{!! $bannerLink['external'] ? ' target="_blank" rel="noopener noreferrer"' : '' !!} aria-label="{{ $bannerLabel }}">
                                <img src="{{ $banner }}" alt="" width="1600" height="560" fetchpriority="high" decoding="async" data-fallback="banner-fallback">
                            </a>
                        @else
                            <img src="{{ $banner }}" alt="" width="1600" height="560" fetchpriority="high" decoding="async" data-fallback="banner-fallback">
                        @endif
                    </div>
                @endif
                <div id="banner-fallback" class="v2-hero" {!! $banner !== '' ? 'hidden' : '' !!}>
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
            @if ($isHome)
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
        $footerCategories = array_slice(array_values(array_filter((array) ($categories ?? []), static fn ($c) => is_array($c) && ($c['slug'] ?? '') !== '')), 0, 3);
        $hasContact = !empty($contact['phone']) || !empty($contact['email']) || !empty($contact['address']);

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
            </div>

            {{-- Shop --}}
            <div class="ft-col ft-acc">
                <button type="button" class="ft-h ft-acc-head" aria-expanded="false" data-ft-acc><span>{{ t('footer.shop') }}</span><span class="ft-acc-sign" aria-hidden="true"></span></button>
                <ul class="ft-acc-body">
                    <li><a href="{{ route('products.index') }}">{{ t('nav.all') }}</a></li>
                    <li><a href="{{ route('products.index', ['sort' => 'newest']) }}">{{ t('home.new_arrivals') }}</a></li>
                    <li><a href="{{ route('products.index', ['sort' => 'best_selling']) }}">{{ t('home.best_sellers') }}</a></li>
                </ul>
            </div>

            {{-- Categories (the ERP's) --}}
            @if ($footerCategories !== [])
                <div class="ft-col ft-acc">
                    <button type="button" class="ft-h ft-acc-head" aria-expanded="false" data-ft-acc><span>{{ t('nav.categories') }}</span><span class="ft-acc-sign" aria-hidden="true"></span></button>
                    <ul class="ft-acc-body">
                        @foreach ($footerCategories as $footerCategory)
                            <li><a href="{{ route('categories.show', ['slug' => (string) $footerCategory['slug']]) }}">{{ $footerCategory['name'] ?? '' }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Help --}}
            <div class="ft-col ft-acc">
                <button type="button" class="ft-h ft-acc-head" aria-expanded="false" data-ft-acc><span>{{ t('footer.help') }}</span><span class="ft-acc-sign" aria-hidden="true"></span></button>
                <ul class="ft-acc-body">
                    <li><a href="{{ route('track.form') }}">{{ t('nav.track') }}</a></li>
                    <li><a href="{{ route('about') }}">{{ t('page.about') }}</a></li>
                    <li><a href="{{ route('contact') }}">{{ t('page.contact') }}</a></li>
                </ul>
            </div>

        </div>

        {{-- Bottom bar --}}
        <div class="ft-bottom">
            <div class="mw ft-bottom-inner">
                <p class="ft-copy">{{ t('footer.rights', ['year' => gmdate('Y'), 'name' => $shopName]) }} <span class="ft-powered">· {{ t('footer.powered') }}</span></p>
                {{-- Payment methods: what the ERP has switched on, not a picture. --}}
                @if ($acceptedGateways !== [] || $acceptsCod)
                    <div class="ft-pay">
                        <span class="ft-pay-label">{{ t('footer.we_accept') }}</span>
                        @foreach ($acceptedGateways as $gateway)
                            <span class="ft-pay-chip">@include('partials.gateway', ['gateway' => $gateway])</span>
                        @endforeach
                        @if ($acceptsCod)
                            <span class="ft-pay-chip">{{ t('payment.cod') }}</span>
                        @endif
                    </div>
                @endif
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
        <a href="{{ route('cart.show') }}" class="tab tab-cart{{ $tab === 'cart' ? ' is-on' : '' }}" @if ($tab === 'cart') aria-current="page" @endif>
            <span class="tab-cart-ico">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                @if ($cartCount > 0)<span class="tab-badge" aria-label="{{ t('nav.cart_items', ['n' => (string) $cartCount]) }}">{{ num($cartCount) }}</span>@endif
            </span>
            <span>{{ t('nav.cart') }}</span>
        </a>
        <a href="{{ route('track.form') }}" class="tab{{ $tab === 'track' ? ' is-on' : '' }}" @if ($tab === 'track') aria-current="page" @endif>
            <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>
            <span>{{ t('nav.track') }}</span>
        </a>
        <a href="{{ route('contact') }}" class="tab{{ $tab === 'help' ? ' is-on' : '' }}" @if ($tab === 'help') aria-current="page" @endif>
            <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
            <span>{{ t('footer.help') }}</span>
        </a>
    </nav>

    <script src="{{ versioned_asset('js/app.js') }}" defer></script>
</body>

</html>
