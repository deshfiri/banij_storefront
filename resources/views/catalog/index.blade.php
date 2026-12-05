@extends('layouts.app')

@use('App\Support\Money')

@php
    // The current query, minus paging, so "load more" and sort keep every filter.
    $keep = static function (array $replace = []) use ($filters): array {
        $query = array_filter(
            [
                'q' => $filters['q'] ?? '',
                'sort' => $filters['sort'] ?? '',
                'price_min' => $filters['price_min'] ?? '',
                'price_max' => $filters['price_max'] ?? '',
                'brand' => $filters['brand'] ?? '',
                'in_stock' => ($filters['in_stock'] ?? '') === 'true' ? '1' : '',
                'featured' => ($filters['featured'] ?? '') === 'true' ? '1' : '',
                'flash_deal' => ($filters['flash_deal'] ?? '') === 'true' ? '1' : '',
                'category' => ($filters['category'] ?? '') !== '' ? $filters['category'] : '',
                'attributes' => $filters['attributes'] ?? [],
            ],
            static fn($v) => $v !== '' && $v !== [],
        );

        foreach ($replace as $key => $value) {
            if ($value === null) {
                unset($query[$key]);
            } else {
                $query[$key] = $value;
            }
        }

        return $query;
    };

    $isCategoryPage = $categorySlug !== null;
    $isSearchPage = !$isCategoryPage && ($filters['q'] ?? '') !== '';

    $baseUrl = static function (array $query = []) use ($isCategoryPage, $isSearchPage, $categorySlug): string {
        if ($isCategoryPage) {
            return route('categories.show', ['slug' => $categorySlug] + $query);
        }

        return route($isSearchPage ? 'search' : 'products.index', $query);
    };

    $keepWithoutCategory = $isCategoryPage
        ? static fn(array $r = []): array => $keep($r + ['category' => null])
        : $keep;

    $resetUrl = $isSearchPage ? route('search', ['q' => (string) $filters['q']]) : $baseUrl();

    $sorts = [
        '' => 'catalog.sort.default',
        'newest' => 'catalog.sort.newest',
        'price_asc' => 'catalog.sort.price_asc',
        'price_desc' => 'catalog.sort.price_desc',
        'name' => 'catalog.sort.name',
        'best_selling' => 'catalog.sort.best_selling',
    ];
    $currentSort = (string) ($filters['sort'] ?? '');

    $range = is_array($facets['price_range'] ?? null) ? $facets['price_range'] : null;

    // Filters in force, each with a link that drops just that one.
    $brandNames = [];
    foreach ((array) ($facets['brands'] ?? []) as $facetBrand) {
        if (is_array($facetBrand) && isset($facetBrand['slug'])) {
            $brandNames[(string) $facetBrand['slug']] = (string) ($facetBrand['name'] ?? $facetBrand['slug']);
        }
    }
    $active = [];
    if (($filters['brand'] ?? '') !== '') {
        $active[] = [$brandNames[$filters['brand']] ?? $filters['brand'], $baseUrl($keepWithoutCategory(['brand' => null]))];
    }
    if (($filters['price_min'] ?? '') !== '' || ($filters['price_max'] ?? '') !== '') {
        $active[] = [trim(($filters['price_min'] ?? '') . ' – ' . ($filters['price_max'] ?? ''), ' –'), $baseUrl($keepWithoutCategory(['price_min' => null, 'price_max' => null]))];
    }
    if (($filters['in_stock'] ?? '') === 'true') {
        $active[] = [t('catalog.in_stock_only'), $baseUrl($keepWithoutCategory(['in_stock' => null]))];
    }
    foreach ((array) ($filters['attributes'] ?? []) as $attrSlug => $attrValue) {
        if ($attrValue === '' || $attrValue === null) {
            continue;
        }
        $rest = (array) $filters['attributes'];
        unset($rest[$attrSlug]);
        $active[] = [(string) $attrValue, $baseUrl($keepWithoutCategory(['attributes' => $rest === [] ? null : $rest]))];
    }

    $x = '<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
@endphp

@section('content')
    @if ($isCategoryPage)
        <nav aria-label="{{ t('product.breadcrumb') }}" class="crumbs">
            <a href="{{ route('home') }}">{{ t('nav.home') }}</a>
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
            <a href="{{ route('products.index') }}">{{ t('nav.shop') }}</a>
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
            <span aria-current="page">{{ $title }}</span>
        </nav>
    @endif

    <header class="pg-head{{ $isCategoryPage ? ' pg-head--cat' : '' }}">
        @if ($isCategoryPage)
            {{-- The category's own icon; a subcategory names the category it sits in. --}}
            <span class="pg-cat-ico">{!! \App\Support\CategoryIcon::svg((string) ($category['name'] ?? $title)) !!}</span>
            <div class="pg-head-text">
                <p class="pg-eyebrow">{{ ($category['parent']['name'] ?? '') !== '' ? $category['parent']['name'] : t('catalog.category_label') }}</p>
                <h1 class="pg-title">{{ $title }}</h1>
                <p class="pg-sub">{{ t('catalog.product_count', ['n' => num((string) ($total ?? count($products)))]) }}</p>
            </div>
        @else
            <h1 class="pg-title">{{ $title }}</h1>
        @endif
    </header>

    {{-- Sort chips on the left, the filter sheet's button on the right. --}}
    <div class="sh-toolbar">
        <nav class="sh-sorts" aria-label="{{ t('catalog.sort') }}">
            @foreach ($sorts as $value => $label)
                <a href="{{ $baseUrl($keepWithoutCategory(['sort' => $value === '' ? null : $value])) }}"
                    class="sh-sort{{ $currentSort === (string) $value ? ' is-on' : '' }}"
                    @if ($currentSort === (string) $value) aria-current="true" @endif>{{ t($label) }}</a>
            @endforeach
        </nav>

        <details class="sh-filters" data-sheet>
            <summary class="btn btn-quiet sh-filter-btn">
                <span>{{ t('catalog.filters') }}</span>
                @if ($active !== [])<span class="sh-filter-badge">{{ num((string) count($active)) }}</span>@endif
            </summary>

            <div class="sh-sheet" role="dialog" aria-modal="true" aria-label="{{ t('catalog.filters') }}">
                <div class="sh-sheet-overlay" data-sheet-close></div>
                <div class="sh-sheet-panel">
                    <div class="sh-sheet-head">
                        <h2 class="sh-sheet-title">{{ t('catalog.filters') }}</h2>
                        <button type="button" class="sh-sheet-close" data-sheet-close hidden aria-label="{{ t('catalog.close_filters') }}">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="get" action="{{ $baseUrl() }}">
                        @if (($filters['q'] ?? '') !== '')
                            <input type="hidden" name="q" value="{{ $filters['q'] }}">
                        @endif
                        @if ($categorySlug === null && ($filters['category'] ?? '') !== '')
                            <input type="hidden" name="category" value="{{ $filters['category'] }}">
                        @endif
                        @foreach (['featured', 'flash_deal'] as $flag)
                            @if (($filters[$flag] ?? '') === 'true')
                                <input type="hidden" name="{{ $flag }}" value="1">
                            @endif
                        @endforeach

                        <div class="sh-sheet-body">
                            <section class="sh-sect">
                                <p class="sh-sect-h">{{ t('catalog.sort') }}</p>
                                @foreach ($sorts as $value => $label)
                                    <label class="sh-opt">
                                        <input type="radio" name="sort" value="{{ $value }}" {{ $currentSort === (string) $value ? 'checked' : '' }}>
                                        <span>{{ t($label) }}</span>
                                    </label>
                                @endforeach
                            </section>

                            <fieldset class="sh-sect" style="border-left:0;border-right:0;border-bottom:0">
                                <legend class="sh-sect-h" style="float:left;width:100%">{{ t('catalog.price') }}</legend>
                                <div class="sh-two" style="clear:both">
                                    <input name="price_min" inputmode="decimal" aria-label="{{ t('catalog.price_min') }}"
                                        placeholder="{{ $range !== null ? Money::group((string) ($range['minimum']['amount'] ?? '')) : t('catalog.price_min') }}"
                                        value="{{ $filters['price_min'] ?? '' }}">
                                    <input name="price_max" inputmode="decimal" aria-label="{{ t('catalog.price_max') }}"
                                        placeholder="{{ $range !== null ? Money::group((string) ($range['maximum']['amount'] ?? '')) : t('catalog.price_max') }}"
                                        value="{{ $filters['price_max'] ?? '' }}">
                                </div>
                            </fieldset>

                            @if (!empty($facets['brands']))
                                <section class="sh-sect">
                                    <p class="sh-sect-h">{{ t('catalog.brand') }}</p>
                                    <label class="sh-opt">
                                        <input type="radio" name="brand" value="" {{ ($filters['brand'] ?? '') === '' ? 'checked' : '' }}>
                                        <span>{{ t('catalog.any') }}</span>
                                    </label>
                                    @foreach ($facets['brands'] as $brand)
                                        <label class="sh-opt">
                                            <input type="radio" name="brand" value="{{ $brand['slug'] ?? '' }}" {{ ($filters['brand'] ?? '') === ($brand['slug'] ?? null) ? 'checked' : '' }}>
                                            <span>{{ $brand['name'] ?? '' }}@if (isset($brand['count']))<small>({{ num((string) $brand['count']) }})</small>@endif</span>
                                        </label>
                                    @endforeach
                                </section>
                            @endif

                            @foreach ((array) ($facets['attributes'] ?? []) as $attribute)
                                @php $slug = (string) ($attribute['slug'] ?? ''); @endphp
                                @continue($slug === '')
                                <section class="sh-sect">
                                    <p class="sh-sect-h">{{ $attribute['name'] ?? $slug }}</p>
                                    <label class="sh-opt">
                                        <input type="radio" name="attributes[{{ $slug }}]" value="" {{ ($filters['attributes'][$slug] ?? '') === '' ? 'checked' : '' }}>
                                        <span>{{ t('catalog.any') }}</span>
                                    </label>
                                    @foreach ((array) ($attribute['values'] ?? []) as $value)
                                        @php $label = (string) (is_array($value) ? ($value['value'] ?? $value['name'] ?? '') : $value); @endphp
                                        <label class="sh-opt">
                                            <input type="radio" name="attributes[{{ $slug }}]" value="{{ $label }}" {{ ($filters['attributes'][$slug] ?? '') === $label ? 'checked' : '' }}>
                                            <span>{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </section>
                            @endforeach

                            <section class="sh-sect">
                                <label class="sh-opt is-check">
                                    <input type="checkbox" name="in_stock" value="1" {{ ($filters['in_stock'] ?? '') === 'true' ? 'checked' : '' }}>
                                    <span>{{ t('catalog.in_stock_only') }}</span>
                                </label>
                            </section>
                        </div>

                        <div class="sh-sheet-foot drawer-actions">
                            <a class="btn btn-quiet drawer-action" href="{{ $resetUrl }}">{{ t('catalog.reset') }}</a>
                            <button class="btn drawer-action" type="submit">{{ t('catalog.apply') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </details>
    </div>

    @if ($active !== [])
        <div class="sh-active-chips">
            @foreach ($active as [$chipLabel, $chipUrl])
                <a href="{{ $chipUrl }}" class="sh-chip"><span>{{ $chipLabel }}</span>{!! $x !!}</a>
            @endforeach
            <a href="{{ $resetUrl }}" class="sh-chip sh-chip-clear">{{ t('catalog.reset') }}</a>
        </div>
    @endif

    <section aria-live="polite">
        @if ($error !== null)
            <div class="flash flash-error" role="alert">{{ t($error) }}</div>
        @elseif ($products === [])
            <div class="sh-empty">
                <span class="sh-empty-ico" aria-hidden="true">
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                </span>
                <h2>{{ t('catalog.no_results') }}</h2>
                <p>{{ t('catalog.category_empty') }}</p>
                <a href="{{ route('products.index') }}" class="btn">{{ t('catalog.browse_all') }}</a>
            </div>
        @else
            <div class="sh-products">
                @foreach ($products as $product)
                    @include('partials.product_card', ['product' => $product])
                @endforeach
            </div>

            @if ($lastPage !== null && $pageNumber !== null)
                @if ($lastPage > 1)
                    @php
                        // The first and last page, the ones beside this one, and a gap for the rest.
                        $shown = [1, $lastPage];
                        foreach (range(max(1, $pageNumber - 1), min($lastPage, $pageNumber + 1)) as $n) {
                            $shown[] = $n;
                        }
                        if ($pageNumber <= 3) {
                            $shown = array_merge($shown, range(1, min($lastPage, 4)));
                        }
                        if ($pageNumber >= $lastPage - 2) {
                            $shown = array_merge($shown, range(max(1, $lastPage - 3), $lastPage));
                        }
                        $shown = array_values(array_unique($shown));
                        sort($shown);
                        $pageUrl = static fn (int $n): string => $baseUrl($keepWithoutCategory(['page' => $n > 1 ? $n : null]));
                        $chevron = static fn (string $points): string => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="'.$points.'"/></svg>';
                    @endphp
                    {{-- One small box like the sort bar: arrows, the pages as chips, the current one in the shop's colour. --}}
                    <nav class="pager-wrap" aria-label="{{ t('catalog.pagination') }}">
                        <div class="pager">
                            @if ($pageNumber > 1)
                                <a class="pager-btn pager-step" rel="prev" href="{{ $pageUrl($pageNumber - 1) }}" aria-label="{{ t('catalog.previous') }}">{!! $chevron('15 18 9 12 15 6') !!}</a>
                            @else
                                <span class="pager-btn pager-step" aria-disabled="true">{!! $chevron('15 18 9 12 15 6') !!}<span class="sr-only">{{ t('catalog.previous') }}</span></span>
                            @endif

                            @foreach ($shown as $index => $n)
                                @if ($index > 0 && $n - $shown[$index - 1] > 1)
                                    <span class="pager-gap" aria-hidden="true">…</span>
                                @endif
                                @if ($n === $pageNumber)
                                    <span class="pager-btn is-on" aria-current="page" aria-label="{{ t('catalog.page_n', ['n' => num((string) $n)]) }}">{{ num((string) $n) }}</span>
                                @else
                                    <a class="pager-btn" href="{{ $pageUrl($n) }}" aria-label="{{ t('catalog.page_n', ['n' => num((string) $n)]) }}">{{ num((string) $n) }}</a>
                                @endif
                            @endforeach

                            @if ($pageNumber < $lastPage)
                                <a class="pager-btn pager-step" rel="next" href="{{ $pageUrl($pageNumber + 1) }}" aria-label="{{ t('catalog.next_page') }}">{!! $chevron('9 18 15 12 9 6') !!}</a>
                            @else
                                <span class="pager-btn pager-step" aria-disabled="true">{!! $chevron('9 18 15 12 9 6') !!}<span class="sr-only">{{ t('catalog.next_page') }}</span></span>
                            @endif
                        </div>
                        <p class="pager-of">{{ t('catalog.page_of', ['page' => num((string) $pageNumber), 'last' => num((string) $lastPage)]) }}</p>
                    </nav>
                @endif
            @else
                {{-- A Banij that does not number its pages yet: more by cursor, as before. --}}
                <nav class="sh-pager" aria-label="{{ t('catalog.pagination') }}">
                    @if ($hasCursor)
                        <a class="btn btn-quiet" href="{{ $baseUrl($keepWithoutCategory()) }}">{{ t('catalog.first_page') }}</a>
                    @endif
                    @if ($hasMore && $nextCursor !== null)
                        <a class="btn" rel="next" href="{{ $baseUrl($keepWithoutCategory(['cursor' => $nextCursor])) }}">{{ t('catalog.next') }}</a>
                    @endif
                </nav>
            @endif
        @endif
    </section>
@endsection
