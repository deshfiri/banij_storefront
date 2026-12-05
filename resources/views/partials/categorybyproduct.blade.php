@if ($homeCategories !== [])
    <section class="home-sect" aria-labelledby="shop-by-category-title">
        <div class="rail-head">
            <div class="rail-title-wrap">
                <span class="rail-bar" aria-hidden="true"></span>
                <h2 id="shop-by-category-title" class="rail-title">{{ t('home.shop_by_category') }}</h2>
            </div>
            <a href="{{ route('products.index') }}" class="see-all">{{ t('home.view_all') }}
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
            </a>
        </div>

        <div class="cat-grid">
            @foreach ($homeCategories as $item)
                @php
                    $itemName = (string) ($item['name'] ?? '');
                    $itemImage = safe_url($item['image_url'] ?? ($item['image']['url'] ?? null));
                @endphp
                <a href="{{ route('categories.show', ['slug' => (string) $item['slug']]) }}" class="cat-tile">
                    <span class="cat-badge">
                        @if ($itemImage !== '')
                            <img src="{{ $itemImage }}" alt="" width="120" height="120" loading="lazy" decoding="async" data-fallback="cat-icon">
                        @endif
                        <span class="cat-icon" style="display:contents" {!! $itemImage !== '' ? 'hidden' : '' !!}>{{-- A category without a picture gets an icon drawn from its name. --}}{!! \App\Support\CategoryIcon::svg($itemName) !!}</span>
                    </span>
                    <span class="cat-name">{{ $itemName }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endif
