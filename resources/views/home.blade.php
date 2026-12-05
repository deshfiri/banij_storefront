@extends('layouts.app')

{{-- The banner is drawn by the layout on the home page. Below it: the sections the shop arranged in
     Banij, in its order (Catalog::home()); or, from an older Banij, the layout's category tiles and
     featured products and the lists here. --}}
@section('content')
    @php
        $chevron = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>';
        $sections = $sections ?? [];
    @endphp

    @foreach ($sections as $section)
        @if ($section['kind'] === 'categories')
            @include('partials.categorybyproduct', ['catSection' => $section])
        @else
            @php $sectionTitleId = 'home-' . $section['key'] . '-title'; @endphp
            <section class="rail-section" data-home-section="{{ $section['key'] }}"@if ($section['title'] !== '') aria-labelledby="{{ $sectionTitleId }}"@endif>
                <div class="rail-head">
                    @if ($section['title'] !== '')
                        <div class="rail-title-wrap">
                            <span class="rail-bar" aria-hidden="true"></span>
                            <h2 id="{{ $sectionTitleId }}" class="rail-title">{{ $section['title'] }}</h2>
                        </div>
                    @endif
                    @if ($section['browse'] !== null)
                        <a href="{{ route('products.index', $section['browse']) }}" class="see-all"@if ($section['title'] !== '') aria-label="{{ t('home.view_all_of', ['title' => $section['title']]) }}"@endif>{{ t('home.view_all') }} {!! $chevron !!}</a>
                    @endif
                </div>
                {{-- Two rows of six at most on a wide screen (Catalog::HOME_LIMIT). --}}
                <div class="grid-products grid-six">
                    @foreach ($section['products'] as $product)
                        @include('partials.product_card', ['product' => $product])
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach

    @if ($deals !== [])
        <section class="rail-section" aria-labelledby="deals">
            <div class="rail-head">
                <div class="rail-title-wrap">
                    <span class="rail-bar" aria-hidden="true"></span>
                    <h2 id="deals" class="rail-title">{{ t('home.deals') }}</h2>
                </div>
            </div>
            <div class="grid-products">
                @foreach ($deals as $product)
                    @include('partials.product_card', ['product' => $product])
                @endforeach
            </div>
        </section>
    @endif

    @if ($newest !== [])
        <section class="rail-section" aria-labelledby="newest">
            <div class="rail-head">
                <div class="rail-title-wrap">
                    <span class="rail-bar" aria-hidden="true"></span>
                    <h2 id="newest" class="rail-title">{{ t('home.new_arrivals') }}</h2>
                </div>
                <a href="{{ route('products.index', ['sort' => 'newest']) }}" class="see-all">{{ t('home.view_all') }} {!! $chevron !!}</a>
            </div>
            <div class="grid-products">
                @foreach ($newest as $product)
                    @include('partials.product_card', ['product' => $product])
                @endforeach
            </div>
        </section>
    @endif

@endsection
