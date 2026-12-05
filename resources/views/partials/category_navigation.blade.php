{{-- Category navigation: the ERP's categories, none drawn when it has none. --}}
@if (!empty($categories))
    @php
        // A long list has a second set available for looping when it overflows.
        $marquee = count($categories) >= 8;
        $currentSlug = request()->routeIs('categories.show') ? (string) request()->route('slug') : null;
        $allActive = request()->routeIs('home', 'products.index');
    @endphp
    <nav class="category-navigation cat-nav-wrap" aria-label="{{ t('nav.categories') }}">
        <div class="mw">
            <div class="cat-nav-inner">
                <a href="{{ route('products.index') }}" class="cat-link category-navigation__all{{ $allActive ? ' is-active' : '' }}">{{ t('nav.all') }}</a>

                <div class="category-marquee{{ $marquee ? '' : ' category-marquee--static' }}">
                    <div class="category-marquee__track{{ $marquee ? '' : ' category-marquee__track--static' }}">
                        @foreach ($marquee ? [false, true] : [false] as $isDuplicate)
                            {{-- The second group repeats the first so the marquee loops without a gap. --}}
                            <div class="category-marquee__group" @if ($isDuplicate) aria-hidden="true" @endif>
                                @foreach ($categories as $category)
                                    @continue(($category['slug'] ?? '') === '')
                                    <a @if ($isDuplicate) tabindex="-1" @endif
                                        href="{{ route('categories.show', ['slug' => (string) $category['slug']]) }}"
                                        class="cat-link category-navigation__link{{ $currentSlug === (string) $category['slug'] ? ' is-active' : '' }}"
                                        @if (! $isDuplicate && $currentSlug === (string) $category['slug']) aria-current="page" @endif><span class="cat-link-ico">{!! \App\Support\CategoryIcon::svg((string) ($category['name'] ?? '')) !!}</span>{{ $category['name'] ?? '' }}</a>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </nav>
@endif
