@extends('layouts.app')

@use('App\Services\Catalog')

@php
    $variants = array_values(array_filter((array) ($product['variants'] ?? []), 'is_array'));
    $media = array_values(array_filter(
        (array) ($product['media'] ?? []),
        static fn ($m) => is_array($m) && ($m['type'] ?? 'image') === 'image' && safe_url($m['url'] ?? null) !== '',
    ));
    usort($media, static fn (array $a, array $b): int => (int) ($a['position'] ?? 0) <=> (int) ($b['position'] ?? 0));

    $min = max(1, (int) ($product['min_order_quantity'] ?? 1));
    $max = (int) ($product['max_order_quantity'] ?? 0);

    $firstInStock = null;
    foreach ($variants as $variant) {
        if ($variant['availability']['in_stock'] ?? false) {
            $firstInStock = $variant;
            break;
        }
    }
    $selected = $firstInStock ?? ($variants[0] ?? null);
    $anyStock = $firstInStock !== null;
    $selectedQty = (int) ($selected['availability']['quantity'] ?? 0);
    $low = Catalog::LOW_STOCK;
    $brand = is_array($product['brand'] ?? null) ? $product['brand'] : null;
    $productCategories = array_values(array_filter((array) ($product['categories'] ?? []), 'is_array'));
    $firstCategory = $productCategories[0] ?? null;
    $paras = paragraphs((string) ($product['description'] ?? ''));
    $hasCompare = $selected !== null && is_array($selected['compare_at_price'] ?? null);
    $productName = (string) ($product['name'] ?? '');
    $chevron = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>';
    $offersCod = !empty($site['cod']['enabled']);
    $offersOnline = in_array('online', (array) ($site['payment_methods'] ?? []), true);
@endphp

@section('content')
<nav class="crumbs" aria-label="{{ t('product.breadcrumb') }}">
    <a href="{{ route('home') }}">{{ t('nav.home') }}</a> {!! $chevron !!}
    <a href="{{ route('products.index') }}">{{ t('nav.all') }}</a>
    @if ($firstCategory !== null) {!! $chevron !!} <a href="{{ route('categories.show', ['slug' => (string) ($firstCategory['slug'] ?? '')]) }}">{{ $firstCategory['name'] ?? '' }}</a>@endif
    {!! $chevron !!} <span class="t1" aria-current="page">{{ $productName }}</span>
</nav>

<div class="pd-grid">
    {{-- Gallery --}}
    <div class="pd-gallery">
        <div class="pd-stage">
            <div class="pd-main-img">
                @if ($media !== [])
                    <img id="hero-image" class="hero-image" src="{{ safe_url($media[0]['url']) }}" alt="{{ $media[0]['alt'] ?? $productName }}" width="800" height="800" data-fallback="hero-fallback">
                    <div id="hero-fallback" class="hero-image placeholder" role="img" aria-label="{{ t('ui.image_missing') }}" hidden><span>{{ mb_substr($productName, 0, 1) }}</span></div>
                @else
                    <div class="hero-image placeholder" role="img" aria-label="{{ t('ui.image_missing') }}"><span>{{ mb_substr($productName, 0, 1) }}</span></div>
                @endif
                @if ($hasCompare && $anyStock)
                    <div class="pd-flags"><span class="pd-flag pd-flag-disc">{{ t('product.sale') }}</span></div>
                @endif
            </div>

            @if (count($media) > 1)
                <ul class="pd-thumbs">
                    @foreach ($media as $index => $item)
                        <li>
                            <a href="{{ safe_url($item['url']) }}" data-gallery="{{ safe_url($item['url']) }}" data-alt="{{ $item['alt'] ?? '' }}" {!! $index === 0 ? 'aria-current="true"' : '' !!}>
                                <img src="{{ safe_url($item['url']) }}" alt="{{ $item['alt'] ?? t('product.photo', ['n' => (string) ($index + 1)]) }}" loading="lazy" width="96" height="96">
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    {{-- Buy box --}}
    <div class="pd-info">
        <div class="pd-card pd-buybox">
            @if (($brand !== null && ! empty($brand['name'])) || $firstCategory !== null)
                <div class="pd-eyebrow">
                    @if ($brand !== null && ! empty($brand['name']))<span class="pd-brand">{{ $brand['name'] }}</span>@endif
                    @if ($brand !== null && ! empty($brand['name']) && $firstCategory !== null)<span class="pd-dot"></span>@endif
                    @if ($firstCategory !== null)<a class="pd-cat" href="{{ route('categories.show', ['slug' => (string) ($firstCategory['slug'] ?? '')]) }}">{{ $firstCategory['name'] ?? '' }}</a>@endif
                </div>
            @endif
            <h1 class="pd-title">{{ $productName }}</h1>

            @if ($selected !== null)
                <div class="pd-pricebox">
                    <p class="pd-pricerow price big" id="price" aria-live="polite">
                        <strong>{{ money($selected['price'] ?? null) }}</strong>
                        @if ($hasCompare)<s class="muted">{{ money($selected['compare_at_price']) }}</s>@endif
                    </p>
                </div>
            @endif

            @if (! empty($product['short_description']))
                <p class="pd-lead">{{ plain_text((string) $product['short_description']) }}</p>
            @endif

            @if ($variants === [])
                <p class="flash flash-warning" style="margin-top:16px">{{ t('product.unavailable') }}</p>
            @else
                <form class="buy" id="buy-form" action="{{ route('cart.add') }}" method="post">
                    @csrf
                    <input type="hidden" name="product" value="{{ $product['slug'] ?? '' }}">

                    <p id="stock" class="stock {{ ! $anyStock ? 'out' : ($selectedQty > 0 && $selectedQty <= $low ? 'low' : 'in') }}" aria-live="polite"
                       data-in="{{ t('product.in_stock') }}" data-out="{{ t('product.out_of_stock') }}" data-low="{{ t('product.low_stock', ['n' => ':n']) }}" data-threshold="{{ (string) $low }}">
                        @if (! $anyStock){{ t('product.out_of_stock') }}
                        @elseif ($selectedQty > 0 && $selectedQty <= $low){{ t('product.low_stock', ['n' => num((string) $selectedQty)]) }}
                        @else{{ t('product.in_stock') }}@endif
                    </p>

                    @if (count($variants) > 1)
                        <div class="pd-field">
                            <label for="sku">{{ t('product.option') }}</label>
                            <select id="sku" name="sku" data-variants>
                                @foreach ($variants as $variant)
                                    @php
                                        $in = (bool) ($variant['availability']['in_stock'] ?? false);
                                        $label = \App\Http\Controllers\CartController::variantLabel($variant) ?? (string) ($variant['sku'] ?? '');
                                    @endphp
                                    <option value="{{ $variant['sku'] ?? '' }}"
                                            data-price="{{ money($variant['price'] ?? null) }}"
                                            data-compare="{{ money(is_array($variant['compare_at_price'] ?? null) ? $variant['compare_at_price'] : null) }}"
                                            data-stock="{{ $in ? '1' : '0' }}"
                                            data-qty="{{ (string) (int) ($variant['availability']['quantity'] ?? 0) }}"
                                            {{ ($selected['sku'] ?? null) === ($variant['sku'] ?? null) ? 'selected' : '' }}>
                                        {{ $label }}{{ $in ? '' : ' — '.t('product.out_of_stock') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="sku" value="{{ $variants[0]['sku'] ?? '' }}">
                    @endif

                    <div class="pd-field">
                        <label for="quantity">{{ t('product.quantity') }}</label>
                        <div class="pd-qty" data-stepper>
                            <button type="button" class="step" data-step="-1" aria-label="{{ t('product.qty_less') }}" hidden>−</button>
                            <input id="quantity" name="quantity" type="number" inputmode="numeric" min="{{ (string) $min }}" {!! $max > 0 ? 'max="'.e((string) $max).'"' : '' !!} data-max="{{ (string) $max }}" value="{{ (string) $min }}">
                            <button type="button" class="step" data-step="1" aria-label="{{ t('product.qty_more') }}" hidden>+</button>
                        </div>
                        @if ($min > 1 || $max > 0)
                            <p class="pd-hint">{{ t('product.quantity_range', ['min' => (string) $min, 'max' => $max > 0 ? (string) $max : '∞']) }}</p>
                        @endif
                    </div>

                    <div class="pd-actions">
                        <button class="pd-btn pd-btn-cart" type="submit" id="add" data-add {{ $anyStock ? '' : 'disabled' }}>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                            {{ t('product.add') }}
                        </button>
                        <button class="pd-btn pd-btn-buy" type="submit" name="buy_now" value="1" data-add {{ $anyStock ? '' : 'disabled' }}>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/></svg>
                            {{ t('product.buy_now') }}
                        </button>
                    </div>
                </form>
            @endif

            @if ($offersCod || $offersOnline)
                <ul class="pd-deliver">
                    @if ($offersCod)
                        <li>
                            <span class="pd-dico" aria-hidden="true"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 12h.01M18 12h.01"/></svg></span>
                            <span class="pd-dtext"><b>{{ t('payment.cod') }}</b><small>{{ t('payment.cod_help') }}</small></span>
                        </li>
                    @endif
                    @if ($offersOnline)
                        <li>
                            <span class="pd-dico" aria-hidden="true"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5.5" width="18" height="13" rx="2.5"/><path d="M3 10h18M7 15h3"/></svg></span>
                            <span class="pd-dtext"><b>{{ t('payment.online') }}</b><small>{{ t('payment.online_help') }}</small></span>
                        </li>
                    @endif
                </ul>
            @endif

            @if (! empty($product['sku']) || $firstCategory !== null || ($brand !== null && ! empty($brand['name'])))
                <div class="pd-chips">
                    @if (! empty($product['sku']))<span class="pd-chip">{{ t('product.code') }}: <b>{{ $product['sku'] }}</b></span>@endif
                    @if ($firstCategory !== null)<span class="pd-chip">{{ t('catalog.category_label') }}: <b><a href="{{ route('categories.show', ['slug' => (string) ($firstCategory['slug'] ?? '')]) }}">{{ $firstCategory['name'] ?? '' }}</a></b></span>@endif
                    @if ($brand !== null && ! empty($brand['name']))<span class="pd-chip">{{ t('catalog.brand') }}: <b>{{ $brand['name'] }}</b></span>@endif
                </div>
            @endif
        </div>
    </div>
</div>

@if ($paras !== [])
    <section class="pd-card pd-tabs-wrap description" aria-labelledby="desc">
        <div class="pd-tabs-bar"><h2 id="desc" class="pd-tab">{{ t('product.description') }}</h2></div>
        <div class="tab-panel pd-prose">
            @foreach ($paras as $paragraph)<p>{{ $paragraph }}</p>@endforeach
        </div>
    </section>
@endif

@if ($variants !== [])
    {{-- Phone: the price and the button stay in reach. --}}
    <div class="pd-mob-bar">
        <div class="pd-mob-price">
            <p class="pd-mob-label">{{ t('catalog.price') }}</p>
            <p class="pd-mob-amt" data-price-mirror>{{ $selected !== null ? money($selected['price'] ?? null) : '' }}</p>
        </div>
        <button class="pd-btn pd-btn-cart pd-mob-cart" type="submit" form="buy-form" data-add {{ $anyStock ? '' : 'disabled' }} aria-label="{{ t('product.add') }}" title="{{ t('product.add') }}">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
        </button>
        <button class="pd-btn pd-btn-buy" type="submit" form="buy-form" name="buy_now" value="1" data-add {{ $anyStock ? '' : 'disabled' }}>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/></svg>
            {{ t('product.buy_now') }}
        </button>
    </div>
@endif
@endsection
