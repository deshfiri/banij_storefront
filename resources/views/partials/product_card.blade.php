@php
    /** $product: array<string, mixed> */
    $cardImage = safe_url(\App\Services\Catalog::primaryImage($product));
    $price = \App\Services\Catalog::startingPrice($product);
    $compare = null;
    $variants = array_values(array_filter((array) ($product['variants'] ?? []), 'is_array'));

    foreach ($variants as $variant) {
        if (is_array($variant['compare_at_price'] ?? null)) {
            $compare = $variant['compare_at_price'];
            break;
        }
    }

    $inStock = \App\Services\Catalog::inStock($product);
    $left = \App\Services\Catalog::unitsLeft($product);
    $lowStock = $inStock && $left > 0 && $left <= \App\Services\Catalog::LOW_STOCK;
    $slug = (string) ($product['slug'] ?? '');
    $name = (string) ($product['name'] ?? '');
    $url = route('products.show', ['slug' => $slug]);
    $quickAdd = $inStock && count($variants) === 1 && ($variants[0]['sku'] ?? '') !== '';
    $min = max(1, (int) ($product['min_order_quantity'] ?? 1));
    $fallbackClass = 'card-fallback';
    $plus = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
@endphp
<article class="v2-card{{ $inStock ? '' : ' card-sold-out' }}">
    <a class="img-wrap" href="{{ $url }}" tabindex="-1" aria-hidden="true">
        @if ($cardImage !== '')
            <img src="{{ $cardImage }}" alt="" loading="lazy" decoding="async" width="400" height="400" data-fallback="{{ $fallbackClass }}">
        @endif
        <span class="placeholder {{ $fallbackClass }}"{!! $cardImage !== '' ? ' hidden' : '' !!}>{{ mb_substr($name, 0, 1) }}</span>

        @if ($inStock && ($compare !== null || $lowStock))
            <span class="v2-badges">
                @if ($compare !== null)<span class="v2-badge v2-badge-disc">{{ t('product.sale') }}</span>@endif
                @if ($lowStock)<span class="v2-badge v2-badge-low"><i></i>{{ t('product.low_stock', ['n' => num((string) $left)]) }}</span>@endif
            </span>
        @endif

        @unless ($inStock)
            <span class="v2-oos"><span>{{ t('product.out_of_stock') }}</span></span>
        @endunless
    </a>

    <div class="body">
        @if (! empty($product['brand']['name']))<p class="v2-brand">{{ $product['brand']['name'] }}</p>@endif
        <h3 class="v2-name t2"><a href="{{ $url }}">{{ $name }}</a></h3>
        @if (count($variants) > 1)<p class="v2-meta">{{ t('product.options_count', ['n' => num((string) count($variants))]) }}</p>@endif

        <div class="v2-foot">
            @if ($price !== null)
                <p class="v2-price">
                    @if (count($variants) > 1)<small>{{ t('product.from') }}</small>@endif
                    <strong>{{ money($price) }}</strong>
                    @if ($compare !== null)<s>{{ money($compare) }}</s>@endif
                </p>
            @else
                <span></span>
            @endif

            @if ($quickAdd)
                <form action="{{ route('cart.add') }}" method="post" data-once>
                    @csrf
                    <input type="hidden" name="product" value="{{ $slug }}">
                    <input type="hidden" name="sku" value="{{ $variants[0]['sku'] }}">
                    <input type="hidden" name="quantity" value="{{ (string) $min }}">
                    <button class="v2-add" type="submit" aria-label="{{ t('product.quick_add') }}: {{ $name }}" title="{{ t('product.quick_add') }}">{!! $plus !!}</button>
                </form>
            @elseif ($inStock)
                <a class="v2-add" href="{{ $url }}" aria-label="{{ t('product.view_options') }}: {{ $name }}" title="{{ t('product.view_options') }}">{!! $plus !!}</a>
            @else
                <button class="v2-add" type="button" disabled aria-label="{{ t('product.out_of_stock') }}: {{ $name }}">{!! $plus !!}</button>
            @endif
        </div>
    </div>
</article>
