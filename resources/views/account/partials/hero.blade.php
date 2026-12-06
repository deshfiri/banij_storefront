@php
    /** @var \App\Models\Customer $me */
    $me = auth()->user();
    $tab = $tab ?? 'orders';
    $initials = mb_strtoupper(implode('', array_map(static fn ($part) => mb_substr($part, 0, 1), array_slice(preg_split('/\s+/u', trim($me->name)) ?: [], 0, 2))));
    $orderCount = $me->orders()->count();
    // What the account has spent: every order but those that came to nothing.
    $spent = $me->orders()->whereNotIn('status', ['cancelled', 'refunded', 'payment_pending', 'customer_verification_pending'])->get(['grand_total', 'currency']);
    $spentTotal = 0.0;
    foreach ($spent as $row) { $spentTotal += (float) $row->grand_total; }
    $currency = (string) ($spent->first()->currency ?? 'BDT');
    $home = $me->defaultAddress();
    // An account whose number Banij has not checked is asked, once a visit, to verify it (D53).
    $askToVerify = ! ($hideVerifyBanner ?? false) && $me->mobile_verified_at === null
        && ! session(\App\Http\Controllers\VerificationController::BANNER_DISMISSED, false)
        && \App\Services\CustomerSync::verificationOffered();
    $tabs = [
        'orders' => ['route' => 'account.orders', 'label' => t('account.orders'), 'svg' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>'],
        'addresses' => ['route' => 'account.addresses', 'label' => t('account.addresses'), 'svg' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>'],
        'settings' => ['route' => 'account.settings', 'label' => t('account.settings'), 'svg' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>'],
    ];
@endphp
<section class="acc-hero" aria-label="{{ t('account.title') }}">
    <div class="acc-hero-main">
        <div class="acc-avatar" aria-hidden="true">{{ $initials }}</div>
        <div class="acc-id">
            <h1 class="acc-name">{{ $me->name }}</h1>
            @if ($me->email)<p class="acc-email">{{ $me->email }}</p>@endif
            <p class="acc-phone">{{ num($me->mobile) }}</p>
            <p class="acc-meta">{{ $home ? ($home->city.($home->district ? ', '.$home->district : '')) : t('account.no_address') }} · {{ t('account.since', ['year' => num((string) ($me->created_at?->format('Y') ?? gmdate('Y')))]) }}</p>
        </div>
        <div class="acc-stats">
            <div class="acc-stat">
                <p class="acc-stat-v">{{ num((string) $orderCount) }}</p>
                <p class="acc-stat-k">{{ t('account.stat_orders') }}</p>
            </div>
            <div class="acc-stat-sep" aria-hidden="true"></div>
            <div class="acc-stat">
                <p class="acc-stat-v">{{ money(['amount' => number_format($spentTotal, 0, '.', ''), 'currency' => $currency]) }}</p>
                <p class="acc-stat-k">{{ t('account.stat_spent') }}</p>
            </div>
        </div>
    </div>

    <nav class="acc-tabs" aria-label="{{ t('account.title') }}">
        @foreach ($tabs as $key => $item)
            <a href="{{ route($item['route']) }}" class="acc-tab{{ $tab === $key ? ' is-active' : '' }}"@if ($tab === $key) aria-current="page"@endif>
                <span class="acc-tab-ico" aria-hidden="true">{!! $item['svg'] !!}</span>
                <span class="acc-tab-label">{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>
</section>

@if ($askToVerify)
    <aside class="acc-verify" role="note" aria-labelledby="acc-verify-title">
        <span class="acc-verify-ico" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M9 12l2 2 4-4"/></svg></span>
        <div class="acc-verify-text">
            <p id="acc-verify-title" class="acc-verify-title">{{ t('verify.banner_title') }}</p>
            <p class="acc-verify-sub">{{ t('verify.banner_sub', ['mobile' => num($me->mobile)]) }}</p>
        </div>
        <div class="acc-verify-actions">
            <form method="post" action="{{ route('account.verify.start') }}" data-once>
                @csrf
                <input type="hidden" name="channel" value="mobile">
                <button type="submit" class="ol-act ol-act-primary">{{ t('verify.banner_button') }}</button>
            </form>
            <form method="post" action="{{ route('account.verify.dismiss') }}">
                @csrf
                <button type="submit" class="acc-verify-close" aria-label="{{ t('verify.banner_dismiss') }}" title="{{ t('verify.banner_dismiss') }}"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
            </form>
        </div>
    </aside>
@endif
