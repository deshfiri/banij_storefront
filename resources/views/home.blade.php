@extends('layouts.app')

{{-- The banner, the category tiles and the featured products are drawn by the layout on the home page. --}}
@section('content')
    @php
        $chevron = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>';
    @endphp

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
