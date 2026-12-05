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
    // Three pills at most on the picture: the sale and low-stock badges first, then the
    // shop's own labels from Banij in its order (colours already checked as #rrggbb).
    $saleBadge = $inStock && $compare !== null;
    $labels = \App\Services\Catalog::labels($product, 3 - (int) $saleBadge - (int) $lowStock);
    // For the shop's marketing tags (select_item), only when a tag runs.
    $trackAttr = app(\App\Support\Tracking::class)->active()
        ? ' data-track-item="'.e(json_encode(\App\Support\Tracking::item($product), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)).'"'
        : '';
@endphp
<article class="v2-card{{ $inStock ? '' : ' card-sold-out' }}">
    <a class="img-wrap" href="{{ $url }}" tabindex="-1" aria-hidden="true"{!! $trackAttr !!}>
        @if ($cardImage !== '')
            <img src="{{ $cardImage }}" alt="" loading="lazy" decoding="async" width="400" height="400" data-fallback="{{ $fallbackClass }}">
        @endif
        <span class="placeholder {{ $fallbackClass }}"{!! $cardImage !== '' ? ' hidden' : '' !!}>{{ mb_substr($name, 0, 1) }}</span>

        @if ($saleBadge || $lowStock || $labels !== [])
            <span class="v2-badges">
                @if ($saleBadge)<span class="v2-badge v2-badge-disc">{{ t('product.sale') }}</span>@endif
                @if ($lowStock)<span class="v2-badge v2-badge-low">{{ t('product.low_stock', ['n' => num((string) $left)]) }}</span>@endif
                @foreach ($labels as $label)
                    <span class="v2-badge v2-badge-label"@if ($label['background'] !== null) style="background-color:{{ $label['background'] }};border-color:{{ $label['background'] }};color:{{ $label['color'] }}"@endif>{{ $label['name'] }}</span>
                @endforeach
            </span>
        @endif

        @unless ($inStock)
            <span class="v2-oos"><span>{{ t('product.out_of_stock') }}</span></span>
        @endunless
    </a>

    <div class="body">
        @if (! empty($product['brand']['name']))<p class="v2-brand">{{ $product['brand']['name'] }}</p>@endif
        <h3 class="v2-name t2"><a href="{{ $url }}"{!! $trackAttr !!}>{{ $name }}</a></h3>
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
                    <button class="v2-add" type="submit" aria-label="{{ t('product.quick_add') }}: {{ $name }}">
                        @include('partials.product-card-add-icon')
                    </button>
                </form>
            @elseif ($inStock)
                <a class="v2-add" href="{{ $url }}" data-product-options="{{ $name }}" data-product="{{ $slug }}" data-quantity="{{ $min }}" aria-label="{{ t('product.view_options') }}: {{ $name }}">
                    @include('partials.product-card-add-icon')
                </a>
                <template data-variant-options>
                    @foreach ($variants as $variant)
                        @continue(empty($variant['sku']))
                        @php
                            $available = (bool) ($variant['availability']['in_stock'] ?? false);
                            $label = \App\Http\Controllers\CartController::variantLabel($variant) ?? $variant['sku'];
                            $variantPrice = money($variant['price'] ?? null);
                        @endphp
                        <label class="product-option">
                            <input type="radio" name="sku" value="{{ $variant['sku'] }}" required @disabled(! $available)>
                            <span class="product-option-name">
                                {{ $label }}
                                @unless ($available)<small>{{ t('product.out_of_stock') }}</small>@endunless
                            </span>
                            @if ($variantPrice !== '')<span class="product-option-price">{{ $variantPrice }}</span>@endif
                        </label>
                    @endforeach
                </template>
            @endif
        </div>
    </div>
</article>
