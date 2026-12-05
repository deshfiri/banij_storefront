@extends('layouts.app')

@push('styles')
    {{-- The shared rich-text rules (.rt) the description is set in. --}}
    <link rel="stylesheet" href="{{ versioned_asset('css/pages.css') }}">
@endpush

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
    $descriptionHtml = product_description_html($product);
    $hasDescription = $descriptionHtml !== '';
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
                    <img id="hero-image" class="hero-image" src="{{ safe_url($media[0]['url']) }}" alt="{{ $media[0]['alt'] ?? $productName }}" width="800" height="800" fetchpriority="high" decoding="async" data-fallback="hero-fallback">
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
            <div class="pd-head">
                <h1 class="pd-title">{{ $productName }}</h1>
                {{-- Share (DFCOMMERCE): the phone's own share sheet, or the link copied. --}}
                <button type="button" class="pd-share" data-share data-share-title="{{ $productName }}" data-share-url="{{ route('products.show', ['slug' => (string) ($product['slug'] ?? '')]) }}" data-share-error="{{ t('error.generic') }}" aria-label="{{ t('product.share') }}" title="{{ t('product.share') }}">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12v7a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7"/><polyline points="16 6 12 2 8 6"/><line x1="12" y1="2" x2="12" y2="15"/></svg>
                    <span class="pd-share-tip" role="status">{{ t('product.link_copied') }}</span>
                </button>
            </div>

            @if (($reviews['count'] ?? 0) > 0)
                {{-- Rating (DFCOMMERCE): the average, and how many reviews — a link to them. --}}
                <p class="pd-metarow">
                    @include('partials.stars', ['rating' => $reviews['average'], 'size' => 14])
                    <span class="pd-rate">{{ num(number_format($reviews['average'], 1)) }}</span>
                    <a href="#reviews" class="pd-metalink">{{ t($reviews['count'] === 1 ? 'reviews.count_one' : 'reviews.count', ['n' => num((string) $reviews['count'])]) }}</a>
                </p>
            @endif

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
                            {{ t('product.add') }}
                        </button>
                        <button class="pd-btn pd-btn-buy" type="submit" name="buy_now" value="1" data-add {{ $anyStock ? '' : 'disabled' }}>
                            {{ t('product.buy_now') }}
                        </button>
                    </div>
                </form>
            @endif

            @php
                // Beside the ways to pay: help with this item — the shop's phone, or order tracking.
                $shopPhone = trim((string) ($site['contact']['phone'] ?? ''));
                $shopTel = preg_replace('/[^0-9+]/', '', $shopPhone) ?? '';
            @endphp
            @php
                // The DFCOMMERCE trust mark, in the shop's own colour.
                $authentic = preg_replace('/<\?xml[^>]*>\s*/', '', (string) @file_get_contents(resource_path('svg/trust/authentic.svg')));
                $authentic = preg_replace('/<svg /', '<svg class="pd-trust-svg" aria-hidden="true" focusable="false" ', $authentic, 1);
            @endphp
                <ul class="pd-deliver">
                    <li>
                        <span class="pd-dico pd-dico-mark" aria-hidden="true">{!! $authentic !!}</span>
                        <span class="pd-dtext"><b>{{ t('product.genuine') }}</b><small>{{ t('product.genuine_sub') }}</small></span>
                    </li>
                    <li class="pd-dhelp">
                        @if ($shopTel !== '')
                            <a href="tel:{{ $shopTel }}">
                                <span class="pd-dico" aria-hidden="true"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg></span>
                                <span class="pd-dtext"><b>{{ t('product.help_short', ['phone' => num($shopPhone)]) }}</b><small>{{ t('product.help_sub') }}</small></span>
                                <span class="pd-dgo" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></span>
                            </a>
                        @else
                            <a href="{{ route('track.form') }}">
                                <span class="pd-dico" aria-hidden="true"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/><circle cx="18.5" cy="15.5" r="2.5"/><path d="M20.27 17.27 22 19"/></svg></span>
                                <span class="pd-dtext"><b>{{ t('product.track_title') }}</b><small>{{ t('product.track_sub') }}</small></span>
                                <span class="pd-dgo" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></span>
                            </a>
                        @endif
                    </li>
                </ul>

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

{{-- Description and customer reviews (DFCOMMERCE): one card, two tabs side by side. --}}
@php
    $rv = $reviews ?? ['reviews' => [], 'count' => 0, 'average' => 0, 'stars' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]];
    $reviewErrors = $errors->getBag('review');
@endphp
<section class="pd-card pd-tabs-wrap pd-info-tabs" data-tabs>
    <div class="pd-tabs-bar" role="tablist">
        @if ($hasDescription)
            <a href="#description" id="tab-description" class="pd-tab is-on" role="tab" data-tab="description" aria-controls="description" aria-selected="true">{{ t('product.description') }}</a>
        @endif
        <a href="#reviews" id="tab-reviews" class="pd-tab{{ $hasDescription ? '' : ' is-on' }}" role="tab" data-tab="reviews" aria-controls="reviews" aria-selected="{{ $hasDescription ? 'false' : 'true' }}">{{ t('reviews.title') }} <span class="pd-tab-count">{{ num((string) $rv['count']) }}</span></a>
    </div>

    @if ($hasDescription)
        {{-- Cleaned with SafeHtml's formatted profile, whatever Banij sent. --}}
        <div id="description" class="tab-panel pd-prose rt" role="tabpanel" aria-labelledby="tab-description" data-panel="description">{!! $descriptionHtml !!}</div>
    @endif

    <div id="reviews" class="pd-rev-wrap" role="tabpanel" aria-labelledby="tab-reviews" data-panel="reviews"{!! $reviewErrors->any() ? ' data-open' : '' !!}>
        <div class="pd-rev-summary">
            <div class="pd-rev-score">
                <p class="pd-rev-big">{{ num(number_format($rv['average'], 1)) }}</p>
                <div class="pd-rev-stars">@include('partials.stars', ['rating' => $rv['average'], 'size' => 15])</div>
                <p class="pd-rev-count">{{ t($rv['count'] === 1 ? 'reviews.count_one' : 'reviews.count', ['n' => num((string) $rv['count'])]) }}</p>
            </div>
            <div class="pd-rev-bars">
                @foreach ($rv['stars'] as $star => $n)
                    @php $pct = $rv['count'] > 0 ? (int) round($n * 100 / $rv['count']) : 0; @endphp
                    <div class="pd-rev-bar">
                        <span class="pd-rev-num">{{ num((string) $star) }}</span>
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="#f59e0b" aria-hidden="true"><polygon points="12,2 15.09,8.26 22,9.27 17,14.14 18.18,21.02 12,17.77 5.82,21.02 7,14.14 2,9.27 8.91,8.26"/></svg>
                        <div class="pd-rev-track"><div style="width:{{ $pct }}%"></div></div>
                        <span class="pd-rev-pct">{{ num((string) $pct) }}%</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Writing a review: only a customer whose delivered order held this product. --}}
        @if ($canReview ?? false)
            <form method="post" action="{{ route('reviews.store', ['slug' => (string) ($product['slug'] ?? '')]) }}" class="pd-rev-form" enctype="multipart/form-data" data-once>
                @csrf
                <h3 class="pd-rev-form-h">{{ t('reviews.write') }}</h3>
                <p class="pd-rev-form-sub">{{ t('reviews.write_sub') }}</p>
                <fieldset class="pd-rate-pick">
                    <legend class="sr-only">{{ t('reviews.your_rating') }}</legend>
                    @for ($i = 5; $i >= 1; $i--)
                        <input type="radio" id="rate-{{ $i }}" name="rating" value="{{ $i }}" @checked((int) old('rating') === $i) required>
                        <label for="rate-{{ $i }}" title="{{ t('reviews.stars', ['n' => $i]) }}"><svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg><span class="sr-only">{{ t('reviews.stars', ['n' => $i]) }}</span></label>
                    @endfor
                </fieldset>
                @if ($reviewErrors->has('rating'))<p class="co-error" role="alert">{{ $reviewErrors->first('rating') }}</p>@endif
                <div class="auth-field">
                    <label class="auth-label" for="rev-title">{{ t('reviews.headline') }} <span class="co-opt">{{ t('checkout.optional') }}</span></label>
                    <input id="rev-title" name="title" class="input" maxlength="120" value="{{ old('title') }}" placeholder="{{ t('reviews.headline_hint') }}">
                </div>
                <div class="auth-field">
                    <label class="auth-label" for="rev-body">{{ t('reviews.body') }}</label>
                    <textarea id="rev-body" name="body" class="input{{ $reviewErrors->has('body') ? ' is-invalid' : '' }}" rows="3" required minlength="10" maxlength="2000" placeholder="{{ t('reviews.body_hint') }}">{{ old('body') }}</textarea>
                    @if ($reviewErrors->has('body'))<p class="co-error" role="alert">{{ $reviewErrors->first('body') }}</p>@endif
                </div>
                {{-- Up to five photos of 5 MB each; app.js shows them and makes them smaller before sending. --}}
                <div class="auth-field">
                    <span class="auth-label">{{ t('reviews.photos.label') }} <span class="co-opt">{{ t('checkout.optional') }}</span></span>
                    <div class="pd-rev-photo-pick" data-review-photos data-max="5" data-max-bytes="{{ 5 * 1024 * 1024 }}"
                        data-msg-many="{{ t('reviews.photos.too_many', ['n' => num('5')]) }}" data-msg-big="{{ t('reviews.photos.too_big') }}" data-msg-type="{{ t('reviews.photos.not_image') }}" data-msg-remove="{{ t('reviews.photos.remove') }}">
                        <div class="pd-rev-thumbs" data-review-thumbs></div>
                        <label class="pd-rev-add" for="rev-photos">
                            <span>{{ t('reviews.photos.add') }}</span>
                        </label>
                        <input id="rev-photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="pd-rev-file">
                    </div>
                    <p class="pd-rev-photo-hint">{{ t('reviews.photos.hint') }}</p>
                    @if ($reviewErrors->has('photos'))<p class="co-error" role="alert">{{ $reviewErrors->first('photos') }}</p>@endif
                    <p class="co-error" role="alert" data-review-photo-error hidden></p>
                </div>
                <button type="submit" class="pd-rev-submit">{{ t('reviews.submit') }}</button>
            </form>
        @elseif ($myReview ?? null)
            <p class="pd-rev-note">{{ t('reviews.posted') }}</p>
        @endif

        <div class="pd-rev-list">
            @forelse ($rv['reviews'] as $review)
                <article class="pd-rev-item">
                    <div class="pd-rev-head">
                        <div class="pd-rev-user">
                            <span class="pd-rev-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($review->author_name, 0, 1)) }}</span>
                            <div>
                                <p class="pd-rev-name">{{ $review->author_name }}</p>
                                <div class="pd-rev-when">@include('partials.stars', ['rating' => $review->rating, 'size' => 12])<span>{{ $review->created_at?->diffForHumans() }}</span></div>
                            </div>
                        </div>
                        <span class="pd-rev-verified">{{ t('reviews.verified') }}</span>
                    </div>
                    <div class="pd-rev-content">
                        <div class="pd-rev-text">
                            @if ($review->title)<p class="pd-rev-title">{{ $review->title }}</p>@endif
                            <p class="pd-rev-body">{{ $review->body }}</p>
                        </div>
                        @if (! empty($review->photos))
                            {{-- The customer's photos, on the right; one tap shows them full size. --}}
                            <div class="pd-rev-photos">
                                @foreach ($review->photos as $photo)
                                    <a href="{{ asset($photo) }}" class="pd-rev-photo" data-lightbox target="_blank" rel="noopener">
                                        <img src="{{ asset($photo) }}" alt="{{ t('reviews.photos.alt', ['name' => $review->author_name]) }}" loading="lazy" decoding="async">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </article>
            @empty
                <div class="pd-rev-empty">{{ t('reviews.none') }}</div>
            @endforelse
        </div>
    </div>
</section>

@if (($related ?? []) !== [])
    {{-- You may also like: more from the same category. --}}
    <section class="rail-section pd-related" aria-labelledby="related-title">
        <div class="rail-head">
            <div class="rail-title-wrap">
                <span class="rail-bar" aria-hidden="true"></span>
                <h2 id="related-title" class="rail-title">{{ t('product.related') }}</h2>
            </div>
            @if ($firstCategory !== null)
                <a href="{{ route('categories.show', ['slug' => (string) ($firstCategory['slug'] ?? '')]) }}" class="see-all">{{ t('home.view_all') }}
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                </a>
            @endif
        </div>
        <div class="grid-products">
            @foreach ($related as $relatedProduct)
                @include('partials.product_card', ['product' => $relatedProduct])
            @endforeach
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
        <button class="pd-btn pd-btn-cart pd-mob-cart" type="submit" form="buy-form" data-add {{ $anyStock ? '' : 'disabled' }} aria-label="{{ t('product.add') }}">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
        </button>
        <button class="pd-btn pd-btn-buy" type="submit" form="buy-form" name="buy_now" value="1" data-add {{ $anyStock ? '' : 'disabled' }}>
            {{ t('product.buy_now') }}
        </button>
    </div>
@endif
@endsection
