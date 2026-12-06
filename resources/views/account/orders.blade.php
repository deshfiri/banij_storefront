@extends('layouts.app')

@section('content')
@php
    $labelFor = static function (string $prefix, string $value): string {
        $key = $prefix.$value;

        return t($key) !== $key ? t($key) : ucfirst(str_replace('_', ' ', $value));
    };
    // Still on its way: the order can be followed.
    $open = ['payment_pending', 'customer_verification_pending', 'pending_confirmation', 'confirmed', 'paid', 'processing', 'ready_for_fulfillment', 'picking', 'packing', 'ready_for_pickup', 'courier_assigned', 'shipped', 'in_transit', 'on_hold'];
@endphp
<div class="acc-wrap">
    @include('account.partials.hero', ['tab' => 'orders'])

    @if ($orders->isEmpty() && $page === 1)
        <div class="acc-empty">
            <span class="acc-empty-ico" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg></span>
            <p class="acc-empty-title">{{ t('account.no_orders') }}</p>
            <p class="acc-empty-sub">{{ t('account.no_orders_sub') }}</p>
            <a href="{{ route('products.index') }}" class="ol-act ol-act-primary ol-act-lg">{{ t('account.start_shopping') }}</a>
        </div>
    @else
        <ul class="ol-list">
            @foreach ($orders as $order)
                @php $status = (string) $order->status; @endphp
                <li class="ol-card">
                    <div class="ol-top">
                        <div class="ol-id">
                            <p class="ol-ref">{{ t('account.order_ref', ['ref' => $order->reference]) }}</p>
                            <p class="ol-meta">{{ num(gmdate('j M Y', (int) strtotime((string) $order->placed_at))) }}@if ($order->payment_method !== '') · {{ t('payment.'.$order->payment_method) }}@endif</p>
                        </div>
                        <span class="status status-{{ preg_replace('/[^a-z_]/', '', $status) ?? '' }} ol-status">{{ $labelFor('status.', $status) }}</span>
                    </div>
                    <div class="ol-bottom">
                        <span class="ol-total">{{ t('account.total') }}: <strong>{{ money(['amount' => $order->grand_total, 'currency' => $order->currency]) }}</strong></span>
                        <div class="ol-actions">
                            @if (in_array($status, $open, true))
                                <span class="ol-live">{{ t('account.in_progress') }}</span>
                            @endif
                            <a href="{{ route('account.orders.show', ['id' => $order->public_id]) }}" class="ol-act ol-act-primary">{{ t('account.view') }}</a>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        @if ($pages > 1)
            @php
                // As the catalogue numbers its pages: the first and last, the ones beside this one, a gap for the rest.
                $shown = [1, $pages];
                foreach (range(max(1, $page - 1), min($pages, $page + 1)) as $n) {
                    $shown[] = $n;
                }
                if ($page <= 3) {
                    $shown = array_merge($shown, range(1, min($pages, 4)));
                }
                if ($page >= $pages - 2) {
                    $shown = array_merge($shown, range(max(1, $pages - 3), $pages));
                }
                $shown = array_values(array_unique(array_filter($shown, static fn (int $n): bool => $n >= 1 && $n <= $pages)));
                sort($shown);
                $pageUrl = static fn (int $n): string => route('account.orders', $n > 1 ? ['page' => $n] : []);
                $chevron = static fn (string $points): string => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="'.$points.'"/></svg>';
            @endphp
            <nav class="pager-wrap" aria-label="{{ t('account.pages') }}">
                <div class="pager">
                    @if ($page > 1)
                        <a class="pager-btn pager-step" rel="prev" href="{{ $pageUrl($page - 1) }}" aria-label="{{ t('account.newer') }}">{!! $chevron('15 18 9 12 15 6') !!}</a>
                    @else
                        <span class="pager-btn pager-step" aria-disabled="true">{!! $chevron('15 18 9 12 15 6') !!}<span class="sr-only">{{ t('account.newer') }}</span></span>
                    @endif
                    @foreach ($shown as $i => $n)
                        @if ($i > 0 && $n - $shown[$i - 1] > 1)
                            <span class="pager-gap" aria-hidden="true">…</span>
                        @endif
                        @if ($n === $page)
                            <span class="pager-btn is-on" aria-current="page" aria-label="{{ t('catalog.page_n', ['n' => num((string) $n)]) }}">{{ num((string) $n) }}</span>
                        @else
                            <a class="pager-btn" href="{{ $pageUrl($n) }}" aria-label="{{ t('catalog.page_n', ['n' => num((string) $n)]) }}">{{ num((string) $n) }}</a>
                        @endif
                    @endforeach
                    @if ($page < $pages)
                        <a class="pager-btn pager-step" rel="next" href="{{ $pageUrl($page + 1) }}" aria-label="{{ t('account.older') }}">{!! $chevron('9 18 15 12 9 6') !!}</a>
                    @else
                        <span class="pager-btn pager-step" aria-disabled="true">{!! $chevron('9 18 15 12 9 6') !!}<span class="sr-only">{{ t('account.older') }}</span></span>
                    @endif
                </div>
                <p class="pager-of">{{ t('account.page_of', ['n' => num((string) $page), 'total' => num((string) $pages)]) }}</p>
            </nav>
        @endif
    @endif

    {{-- An order placed before signing in joins the account with its reference and number. --}}
    <details class="acc-card acc-claim"{!! $errors->has('reference') ? ' open' : '' !!}>
        <summary>
            <span><strong>{{ t('account.add_order') }}</strong><small>{{ t('account.add_order_sub') }}</small></span>
        </summary>
        <form method="post" action="{{ route('account.orders.claim') }}" class="acc-claim-form" data-once>
            @csrf
            <div class="auth-field">
                <label class="auth-label" for="reference">{{ t('track.reference') }}</label>
                <input id="reference" name="reference" class="input{{ $errors->has('reference') ? ' is-invalid' : '' }}" value="{{ old('reference') }}" required maxlength="64" autocomplete="off" placeholder="ORD-… / SF-…">
            </div>
            <div class="auth-field">
                <label class="auth-label" for="mobile">{{ t('track.mobile') }}</label>
                <input id="mobile" name="mobile" type="tel" inputmode="numeric" class="input" value="{{ old('mobile', auth()->user()->mobile) }}" required maxlength="17" placeholder="01XXXXXXXXX" data-bd-phone pattern="(\+?88)?01[3-9][0-9]{8}" title="{{ t('checkout.phone_hint') }}" data-msg-phone="{{ t('checkout.error.phone') }}">
            </div>
            <button type="submit" class="ol-act ol-act-primary ol-act-lg">{{ t('account.add_order_button') }}</button>
            @include('auth._error', ['field' => 'reference'])
        </form>
    </details>
</div>
@endsection
