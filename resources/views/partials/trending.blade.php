@php
    // Set by CatalogController::home(): the ERP's featured products, or its newest when none are featured.
    $trendingProducts = $featured ?? [];
    $trendingIsNewest = $featuredIsNewest ?? false;
@endphp

<section class="rail-section" aria-labelledby="trending-title">
    <div class="rail-head">
        <div class="rail-title-wrap">
            <span class="rail-bar" aria-hidden="true"></span>
            <h2 id="trending-title" class="rail-title">{{ t($trendingIsNewest ? 'home.new_arrivals' : 'home.featured') }}</h2>
        </div>
        <a href="{{ route('products.index') }}" class="see-all">{{ t('home.view_all') }}
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
    </div>

    @if ($trendingProducts === [])
        <div class="sh-empty">
            <span class="sh-empty-ico" aria-hidden="true">
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M4 8l8-4 8 4v8l-8 4-8-4V8zm0 0l8 4m8-4l-8 4m0 8v-8"/></svg>
            </span>
            <p>{{ t('catalog.empty') }}</p>
        </div>
    @else
        <div class="grid-products">
            @foreach ($trendingProducts as $product)
                @include('partials.product_card', ['product' => $product])
            @endforeach
        </div>
    @endif
</section>
