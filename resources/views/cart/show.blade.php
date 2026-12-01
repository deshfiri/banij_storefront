@extends('layouts.app')

@use('App\Support\Money')

@php
    $blocked = $lineProblems !== [] || $problem === 'cart.not_accepting';
@endphp

@section('content')
@if ($items === [])
    <div class="empty">
        <div class="empty-ico" aria-hidden="true">
            <svg width="54" height="54" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
        </div>
        <h1>{{ t('cart.empty') }}</h1>
        <p>{{ t('cart.empty_hint') }}</p>
        <a class="btn" href="{{ route('products.index') }}">{{ t('cart.continue') }}</a>
    </div>
@else
    <div class="ck-page-head">
        <h1 class="ck-h1">{{ t('cart.title') }}</h1>
        <a href="{{ route('products.index') }}" class="ck-link">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
            {{ t('cart.continue') }}
        </a>
    </div>
    @include('partials.steps', ['current' => 1])

    @if ($problem !== null)<p class="flash flash-warning" role="status">{{ t($problem) }}</p>@endif

    <div class="co-grid" data-cart data-quantity-url="{{ route('cart.quantity') }}">
        <ul class="lines">
            @foreach ($items as $line)
                @php $price = $prices[$line['sku']] ?? null; @endphp
                <li class="ck-card ck-item line" data-line="{{ $line['sku'] }}">
                    <a class="ck-item-img" href="{{ route('products.show', ['slug' => $line['slug']]) }}" tabindex="-1" aria-hidden="true">
                        @if (safe_url($line['image']) !== '')<img src="{{ safe_url($line['image']) }}" alt="" width="96" height="96" loading="lazy">@else<span class="placeholder">{{ mb_substr($line['name'], 0, 1) }}</span>@endif
                    </a>
                    <div class="ck-main">
                        <div class="ck-item-info">
                            <a class="ck-item-name t2" href="{{ route('products.show', ['slug' => $line['slug']]) }}">{{ $line['name'] }}</a>
                            @if ($line['variant'] !== null)<p class="ck-unit">{{ $line['variant'] }}</p>@endif
                            <p class="ck-unit" data-line-unit>{{ $price !== null ? money($price['unit_price']) : '' }}</p>
                            @if (isset($lineProblems[$line['sku']]))<p class="error small" role="alert">{{ t($lineProblems[$line['sku']]) }}</p>@endif
                            <p class="error small" role="alert" data-line-error hidden></p>
                        </div>

                        <div class="ck-controls">
                            {{-- Without script this posts and reloads; with it, every change is saved and priced at once. --}}
                            <form action="{{ route('cart.update') }}" method="post" class="qty" data-live-qty>
                                @csrf
                                <input type="hidden" name="sku" value="{{ $line['sku'] }}">
                                <label class="sr-only" for="q-{{ $line['sku'] }}">{{ t('product.quantity') }}</label>
                                <span class="ck-qty" data-stepper>
                                    <button type="button" data-step="-1" aria-label="{{ t('cart.decrease') }}" hidden>−</button>
                                    <input id="q-{{ $line['sku'] }}" name="quantity" type="number" min="1" max="1000" inputmode="numeric" value="{{ (string) $line['quantity'] }}" data-confirmed="{{ (string) $line['quantity'] }}">
                                    <button type="button" data-step="1" aria-label="{{ t('cart.increase') }}" hidden>+</button>
                                </span>
                                <button type="submit" class="btn btn-quiet btn-small" data-qty-fallback>{{ t('cart.update') }}</button>
                            </form>

                            <div class="ck-price-col">
                                <p class="ck-line-total" data-line-total>{{ $price !== null ? money($price['line_total']) : '' }}</p>
                            </div>

                            <form action="{{ route('cart.remove') }}" method="post">
                                @csrf
                                <input type="hidden" name="sku" value="{{ $line['sku'] }}">
                                <button type="submit" class="ck-trash" aria-label="{{ t('cart.remove') }}: {{ $line['name'] }}" title="{{ t('cart.remove') }}">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                                </button>
                            </form>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        <aside class="ck-side" aria-labelledby="sum">
            <div class="ck-card ck-side-card">
                <div class="ck-side-sect">
                    <h2 id="sum" class="ck-sum-h">{{ t('cart.summary') }}</h2>
                    @if ($quote !== null)
                        {{-- Replaced with the ERP's fresh figures when a quantity changes. --}}
                        <div data-quote-totals aria-live="polite">@include('partials.quote-totals', ['quote' => $quote, 'variant' => 'cart'])</div>
                        <p class="ck-note">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            {{ t('cart.price_note') }}
                        </p>
                    @else
                        <p class="muted small" style="margin-bottom:16px">{{ t('cart.no_quote') }}</p>
                    @endif

                    @if ($blocked)
                        <button class="ck-cta" disabled>{{ t('cart.checkout') }}</button>
                    @else
                        <a class="ck-cta" href="{{ route('checkout.form') }}" data-checkout-link>
                            {{ t('cart.checkout') }}
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                        </a>
                    @endif
                    <a class="ck-cta ck-cta-ghost" href="{{ route('products.index') }}">{{ t('cart.continue') }}</a>
                </div>
            </div>
        </aside>
    </div>
@endif
@endsection
