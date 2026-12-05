@extends('layouts.app')

@section('content')
@php
    $status = (string) ($order['status'] ?? $local['status']);
    $labelFor = static function (string $prefix, string $value): string {
        $key = $prefix.$value;

        return t($key) !== $key ? t($key) : ucfirst(str_replace('_', ' ', $value));
    };
    $statusLabel = $labelFor('status.', $status);
    $payment = is_array($order['payment'] ?? null) ? $order['payment'] : [];
    $method = (string) ($payment['method'] ?? $local['payment_method']);
    $totals = is_array($order['totals'] ?? null) ? $order['totals'] : [];
    $items = array_values(array_filter((array) ($order['items'] ?? []), 'is_array'));
    $timeline = array_values(array_filter((array) ($order['timeline'] ?? []), 'is_array'));
    $confirmation = is_array($order['confirmation'] ?? null) ? $order['confirmation'] : null;
    $returns = array_values(array_filter((array) ($order['returns'] ?? []), 'is_array'));
    $reservation = is_array($order['stock_reservation'] ?? null) ? $order['stock_reservation'] : null;

    $awaitingPayment = $status === 'payment_pending';
    $awaitingCode = $status === 'customer_verification_pending';
    $routeParams = ['id' => (string) $local['public_id'], 't' => (string) $local['access_token']];
@endphp
<header class="pg-head">
    <p class="pg-eyebrow">{{ t('order.placed', ['date' => gmdate('j M Y, H:i', (int) strtotime((string) ($order['placed_at'] ?? 'now'))).' UTC']) }}</p>
    <h1 class="pg-title">{{ t('order.title', ['ref' => (string) ($order['reference'] ?? '')]) }}</h1>
    <p class="status status-{{ preg_replace('/[^a-z_]/', '', $status) ?? '' }}">{{ $statusLabel }}</p>
</header>

@php $progress = \App\Support\OrderProgress::for($order); @endphp
{{-- Order progress: the eleven steps, the ones done ticked and the current one marked. --}}
<section class="op-track op-{{ $progress['state'] }}" aria-labelledby="op-title">
    <div class="op-head">
        <h2 id="op-title" class="op-title">{{ t('progress.title') }}</h2>
        <span class="op-now">{{ t('progress.'.$progress['steps'][$progress['current']]) }}</span>
    </div>
    @if (in_array($progress['state'], ['cancelled', 'on_hold', 'failed', 'returned'], true))
        <p class="op-alert op-alert-{{ $progress['state'] }}" role="status">{{ t('progress.state.'.$progress['state']) }}</p>
    @endif
    <ol class="op-steps" data-op-steps>
        @foreach ($progress['steps'] as $index => $step)
            @php $phase = $index < $progress['current'] || $progress['state'] === 'done' ? 'done' : ($index === $progress['current'] ? 'now' : 'todo'); @endphp
            <li class="op-step is-{{ $phase }}"@if ($phase === 'now') aria-current="step"@endif>
                <span class="op-dot" aria-hidden="true">
                    @if ($phase === 'done')
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    @else
                        {{ num((string) ($index + 1)) }}
                    @endif
                </span>
                <span class="op-label">{{ t('progress.'.$step) }}</span>
            </li>
        @endforeach
    </ol>

    {{-- Cancelling: open until the order is dispatched (pay / code screens below carry their own). --}}
    @php $dispatchedStep = array_search('dispatched', $progress['steps'], true); @endphp
    @if ($progress['state'] === 'active' && $progress['current'] < $dispatchedStep && ! $awaitingPayment && ! $awaitingCode)
        <div class="op-foot">
            <p class="op-hint">{{ t('order.cancel_until') }}</p>
            <form action="{{ route('orders.cancel', $routeParams) }}" method="post" data-confirm="{{ t('order.cancel_confirm') }}">
                @csrf
                @include('partials.cancel-reason')
                <button class="op-cancel" type="submit">
                    {{ t('order.cancel') }}
                </button>
            </form>
        </div>
    @elseif ($progress['state'] === 'active' && $progress['current'] >= $dispatchedStep)
        <div class="op-foot"><p class="op-hint">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            {{ t('order.cancel_locked') }}
        </p></div>
    @endif
</section>

@if ($stale)<p class="flash flash-warning" role="status">{{ t('order.stale') }}</p>@endif

@php
    // Where the payment stands by Banij's own word (never the query string).
    $paymentState = is_string($payment['state'] ?? null) ? $payment['state'] : null;
    $paymentEnded = in_array($paymentState, ['failed', 'cancelled'], true)
        || in_array($paymentReturn, ['cancel', 'cancelled', 'fail', 'failed'], true);
@endphp
@if ($paymentReturn !== '' && $paymentState === 'paid')
    <p class="flash flash-success" role="status">{{ t('order.payment_received') }}</p>
@elseif ($paymentReturn === 'expired')
    <p class="flash flash-warning" role="status">{{ t('order.payment_link_expired') }}</p>
@elseif ($paymentReturn !== '' && $paymentEnded)
    {{-- Not completed: with Pay now below while the order still waits, or closed if its time ran out. --}}
    <p class="flash flash-warning" role="status">{{ t($awaitingPayment ? 'order.payment_not_completed' : 'order.payment_not_completed_closed') }}</p>
@elseif ($paymentReturn !== '' && $awaitingPayment)
    {{-- Back from the gateway, not yet confirmed by Banij: the page follows the order and reloads once it settles. --}}
    <p class="flash flash-info" role="status" data-order-poll="{{ route('orders.status', ['id' => (string) $local['public_id']]) }}" data-order-status="{{ $status }}" data-still="{{ t('order.payment_still_processing') }}">{{ t('order.payment_processing') }}</p>
@endif

@if ($awaitingPayment)
    <section class="panel highlight" aria-labelledby="pay">
        <h2 id="pay">{{ t('order.pay_title') }}</h2>
        <p>{{ t('order.pay_body') }}</p>
        @if ($reservation !== null && ! empty($reservation['expires_at']))
            <p class="muted small">{{ t('order.held_until', ['time' => gmdate('j M Y, H:i', (int) strtotime((string) $reservation['expires_at'])).' UTC']) }}</p>
        @endif
        <div class="actions">
            <form action="{{ route('orders.pay', $routeParams) }}" method="post">@csrf<button class="btn" type="submit">{{ t('order.pay_now') }}</button></form>
            <form action="{{ route('orders.cancel', $routeParams) }}" method="post" data-confirm="{{ t('order.cancel_confirm') }}">@csrf @include('partials.cancel-reason')<button class="btn btn-quiet" type="submit">{{ t('order.cancel') }}</button></form>
        </div>
    </section>
@endif

@if ($awaitingCode)
    <section class="panel highlight" aria-labelledby="cod">
        <h2 id="cod">{{ t('order.cod_title') }}</h2>
        <p>{{ t('order.cod_body') }}</p>
        @if ($confirmation !== null && ! empty($confirmation['expires_at']))
            <p class="muted small">{{ t('order.cod_expires', ['time' => gmdate('j M Y, H:i', (int) strtotime((string) $confirmation['expires_at'])).' UTC']) }}</p>
        @endif

        <form class="inline" action="{{ route('orders.confirm', $routeParams) }}" method="post" data-once>
            @csrf
            <label for="code">{{ t('order.code') }}</label>
            <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="8" required>
            <button class="btn" type="submit">{{ t('order.confirm') }}</button>
        </form>

        <div class="actions">
            <form action="{{ route('orders.code', $routeParams) }}" method="post">@csrf<button class="btn btn-quiet" type="submit">{{ t('order.send_code') }}</button></form>
            <form action="{{ route('orders.cancel', $routeParams) }}" method="post" data-confirm="{{ t('order.cancel_confirm') }}">@csrf @include('partials.cancel-reason')<button class="btn btn-quiet" type="submit">{{ t('order.cancel') }}</button></form>
        </div>
    </section>
@endif

<div class="co-grid">
    <div>
        @php
            // A delivered order of the signed-in customer: each item can be reviewed on its product page.
            $reviewLinks = [];
            $viewer = auth()->user();
            if ($viewer && in_array($status, \App\Services\Reviews::DELIVERED, true) && (int) ($local['customer_id'] ?? 0) === (int) $viewer->getAuthIdentifier()) {
                $reviewLinks = app(\App\Services\Reviews::class)->slugsFor($local);
            }
        @endphp
        @if ($items !== [])
            <section class="panel" aria-labelledby="items">
                <h2 id="items">{{ t('review.items') }}</h2>
                <ul class="lines compact">
                    @foreach ($items as $item)
                        <li class="line">
                            <div class="line-body">
                                <strong>{{ $item['name'] ?? $item['sku'] ?? '' }}</strong>
                                @if (! empty($item['variant']))<p class="muted small">{{ $item['variant'] }}</p>@endif
                                <p class="muted small">{{ t('review.qty', ['n' => num((int) ($item['quantity'] ?? 0))]) }}{{ is_array($item['unit_price'] ?? null) ? ' × '.money($item['unit_price']) : '' }}</p>
                            </div>
                            <div class="line-total">
                                @php $lineMoney = $item['line_subtotal'] ?? $item['line_total'] ?? null; @endphp
                                @if (is_array($lineMoney)){{ money($lineMoney) }}@endif
                                @if (isset($reviewLinks[(string) ($item['sku'] ?? '')]))
                                    <a class="line-review" href="{{ route('products.show', ['slug' => $reviewLinks[(string) $item['sku']]]) }}#reviews">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                                        {{ t('reviews.rate_item') }}
                                    </a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($timeline !== [])
            <section class="panel" aria-labelledby="tl">
                <h2 id="tl">{{ t('order.timeline') }}</h2>
                <ol class="timeline">
                    @foreach (array_reverse($timeline) as $entry)
                        <li>
                            <strong>{{ $labelFor('status.', (string) ($entry['status'] ?? '')) }}</strong>
                            <span class="muted small">{{ gmdate('j M Y, H:i', (int) strtotime((string) ($entry['at'] ?? 'now'))) }} UTC</span>
                            @if (! empty($entry['note']))<p>{{ $entry['note'] }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @if (! empty($order['tracking_number']))
            <section class="panel"><h2>{{ t('order.tracking') }}</h2><p>{{ $order['tracking_number'] }}</p></section>
        @endif

        @if ($returns !== [])
            <section class="panel" aria-labelledby="rets">
                <h2 id="rets">{{ t('return.yours') }}</h2>
                <ul>
                    @foreach ($returns as $return)
                        <li>{{ $labelFor('return.status.', (string) ($return['status'] ?? '')) }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

    </div>

    <aside class="summary-box" aria-labelledby="sum">
        <h2 id="sum">{{ t('cart.summary') }}</h2>
        <dl class="totals">
            @if (is_array($totals['subtotal'] ?? null))<div><dt>{{ t('totals.subtotal') }}</dt><dd>{{ money($totals['subtotal']) }}</dd></div>@endif
            @if (is_array($totals['discount'] ?? null) && ! \App\Support\Money::isZero($totals['discount']))<div><dt>{{ t('totals.discount') }}</dt><dd>− {{ money($totals['discount']) }}</dd></div>@endif
            @if (is_array($totals['shipping'] ?? null))<div><dt>{{ t('totals.shipping') }}</dt><dd>{{ money($totals['shipping']) }}</dd></div>@endif
            @if (is_array($totals['tax'] ?? null) && ! \App\Support\Money::isZero($totals['tax']))<div><dt>{{ t('totals.tax') }}</dt><dd>{{ money($totals['tax']) }}</dd></div>@endif
            <div class="grand"><dt>{{ t('totals.total') }}</dt><dd>{{ money(is_array($totals['grand_total'] ?? null) ? $totals['grand_total'] : null) }}</dd></div>
        </dl>
        <p class="muted small">{{ t('payment.'.$method) }}</p>
        <p class="muted small">{{ t('order.placed', ['date' => gmdate('j M Y, H:i', (int) strtotime((string) ($order['placed_at'] ?? 'now'))).' UTC']) }}</p>
    </aside>
</div>
@endsection
