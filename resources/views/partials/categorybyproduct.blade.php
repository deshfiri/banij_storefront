@php
    // The home page's category tiles: the shop's first categories, or a "categories"
    // section the shop arranged in Banij ($catSection, from Catalog::home()) with its own
    // title and, when it has one, its own "View all".
    $catSection = $catSection ?? null;
    $catTiles = $catSection !== null ? $catSection['categories'] : $homeCategories;
    $catTitle = $catSection !== null ? $catSection['title'] : t('home.shop_by_category');
    $catTitleId = $catSection !== null ? 'home-'.$catSection['key'].'-title' : 'shop-by-category-title';
    $catViewAll = $catSection !== null
        ? ($catSection['browse'] !== null ? route('products.index', $catSection['browse']) : null)
        : route('products.index');
@endphp
@if ($catTiles !== [])
    <section class="home-sect"@if ($catTitle !== '') aria-labelledby="{{ $catTitleId }}"@endif>
        <div class="rail-head">
            @if ($catTitle !== '')
                <div class="rail-title-wrap">
                    <span class="rail-bar" aria-hidden="true"></span>
                    <h2 id="{{ $catTitleId }}" class="rail-title">{{ $catTitle }}</h2>
                </div>
            @endif
            @if ($catViewAll !== null)
                <a href="{{ $catViewAll }}" class="see-all">{{ t('home.view_all') }}
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                </a>
            @endif
        </div>

        <div class="cat-grid">
            @foreach ($catTiles as $item)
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
