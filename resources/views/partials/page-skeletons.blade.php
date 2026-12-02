<div id="page-skeleton" data-base="{{ route('home') }}" hidden inert aria-hidden="true"></div>
<span id="page-loading-status" class="sr-only" role="status" data-message="{{ t('ui.working') }}"></span>

<template data-page-skeleton="home">
    <div class="sk-pulse">
        <div class="mw home-top">
            @if (safe_url($brand['banner_url'] ?? null) !== '')
                <div class="sk-hero"></div>
            @else
                <div class="sk-hero sk-hero-text">
                    <div class="v2-hero-body sk-stack">
                        <span class="sk-block sk-short"></span><span class="sk-block sk-heading sk-medium"></span>
                        <span class="sk-block sk-wide"></span><span class="sk-block sk-control sk-action sk-short"></span>
                    </div>
                </div>
            @endif
        </div>
        <div class="mw page page-home">
            @if ($homeCategories !== [])
                <div class="home-sect">
                    <span class="sk-block sk-title"></span>
                    <div class="cat-grid">
                        @foreach ($homeCategories as $category)
                            <div class="cat-tile"><span class="cat-badge"></span><span class="sk-block sk-medium"></span></div>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="rail-section">
                <span class="sk-block sk-title"></span>
                <div class="grid-products">@include('partials.skeleton-parts', ['part' => 'products'])</div>
            </div>
        </div>
    </div>
</template>

<template data-page-skeleton="catalogue">
    <div class="mw page sk-pulse">
        <span class="sk-block sk-title"></span>
        <div class="sh-toolbar sk-toolbar">
            <span class="sk-block sk-control"></span><span class="sk-block sk-control"></span><span class="sk-block sk-control"></span>
            <span class="sk-block sk-control sk-toolbar-last"></span>
        </div>
        <div class="sh-products">@include('partials.skeleton-parts', ['part' => 'products', 'count' => 8])</div>
    </div>
</template>

<template data-page-skeleton="product">
    <div class="mw page sk-pulse">
        <span class="sk-block sk-crumb"></span>
        <div class="pd-grid">
            <div class="sk-stack">
                <span class="sk-block sk-photo"></span>
                <div class="sk-thumbs"><span class="sk-block sk-thumb"></span><span class="sk-block sk-thumb"></span><span class="sk-block sk-thumb"></span></div>
            </div>
            <div class="sk-card sk-stack">
                <span class="sk-block sk-short"></span><span class="sk-block sk-heading sk-wide"></span>
                <div class="sk-price sk-stack"><span class="sk-block sk-heading sk-short"></span><span class="sk-block sk-medium"></span></div>
                <span class="sk-block sk-wide"></span><span class="sk-block sk-medium"></span>
                @include('partials.skeleton-parts', ['part' => 'fields', 'count' => 2])
            </div>
        </div>
    </div>
</template>

@foreach (['cart', 'checkout', 'order'] as $kind)
    <template data-page-skeleton="{{ $kind }}">
        <div class="mw page sk-pulse">
            <span class="sk-block sk-title"></span>
            @if ($kind === 'order')
                <div class="op-track">
                    <div class="op-head"><span class="sk-block sk-short"></span><span class="sk-block sk-number"></span></div>
                    <div class="op-steps">
                        @foreach (\App\Support\OrderProgress::STEPS as $step)
                            <div class="op-step"><span class="op-dot sk-block"></span><span class="sk-block sk-medium"></span></div>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="co-grid">
                <div class="sk-stack">
                    @if ($kind === 'checkout')
                        <div class="sk-card sk-stack">
                            <span class="sk-block sk-heading sk-medium"></span>
                            @include('partials.skeleton-parts', ['part' => 'fields', 'count' => 4])
                        </div>
                        <div class="sk-card sk-stack"><span class="sk-block sk-heading sk-short"></span><span class="sk-block sk-control"></span></div>
                    @else
                        @if ($kind === 'cart')
                            <div class="sk-card sk-total"><span class="sk-block sk-short"></span><span class="sk-block sk-number"></span></div>
                        @endif
                        @for ($i = 0; $i < 3; $i++)
                            <div class="sk-card">@include('partials.skeleton-parts', ['part' => 'line'])</div>
                        @endfor
                    @endif
                </div>
                <div class="sk-card sk-stack">
                    <span class="sk-block sk-heading sk-medium"></span>
                    @if ($kind === 'checkout')
                        @include('partials.skeleton-parts', ['part' => 'items', 'count' => 2])
                    @endif
                    @include('partials.skeleton-parts', ['part' => 'totals'])
                    <span class="sk-block sk-control sk-action"></span>
                </div>
            </div>
        </div>
    </template>
@endforeach

@foreach (['auth' => 2, 'register' => 5, 'forgot' => 1, 'reset' => 3] as $kind => $count)
    <template data-page-skeleton="{{ $kind }}">
        <div class="mw page sk-pulse">
            <div class="auth-wrap">
                <div class="auth-card">
                    <div class="auth-head sk-auth-head"><span class="sk-block sk-heading sk-medium"></span><span class="sk-block sk-wide"></span></div>
                    <div class="auth-body sk-stack">
                        @include('partials.skeleton-parts', ['part' => 'fields', 'count' => $count])
                    </div>
                    <div class="auth-foot sk-auth-head"><span class="sk-block sk-medium"></span></div>
                </div>
            </div>
        </div>
    </template>
@endforeach

@foreach (['account', 'settings', 'addresses', 'address-form'] as $kind)
    <template data-page-skeleton="{{ $kind }}">
        <div class="mw page sk-pulse">
            <div class="acc-wrap">
                @include('partials.skeleton-parts', ['part' => 'account-head'])
                @if ($kind === 'settings')
                    <div class="acc-grid">
                        <div class="sk-card sk-stack"><span class="sk-block sk-heading sk-medium"></span>@include('partials.skeleton-parts', ['part' => 'totals'])</div>
                        <div class="sk-card sk-stack"><span class="sk-block sk-heading sk-medium"></span>@include('partials.skeleton-parts', ['part' => 'fields', 'count' => 3])</div>
                    </div>
                @elseif ($kind === 'address-form')
                    <div class="sk-card sk-stack">
                        <span class="sk-block sk-heading sk-medium"></span>
                        @include('partials.skeleton-parts', ['part' => 'field'])
                        <div class="auth-row2">
                            @include('partials.skeleton-parts', ['part' => 'field'])
                            @include('partials.skeleton-parts', ['part' => 'field'])
                        </div>
                        @include('partials.skeleton-parts', ['part' => 'fields', 'count' => 2])
                    </div>
                @elseif ($kind === 'addresses')
                    <div class="ad-list">
                        <div class="sk-card sk-stack"><span class="sk-block sk-heading sk-medium"></span><span class="sk-block sk-wide"></span><span class="sk-block sk-short"></span></div>
                        <div class="sk-card sk-stack"><span class="sk-block sk-heading sk-medium"></span><span class="sk-block sk-wide"></span><span class="sk-block sk-short"></span></div>
                    </div>
                @else
                    <div class="sk-card sk-stack">@include('partials.skeleton-parts', ['part' => 'items', 'count' => 3])</div>
                @endif
            </div>
        </div>
    </template>
@endforeach

<template data-page-skeleton="track">
    <div class="mw page sk-pulse">
        <div class="narrow">
            <div class="pg-head sk-stack"><span class="sk-block sk-short"></span><span class="sk-block sk-heading sk-medium"></span><span class="sk-block sk-wide"></span></div>
            <div class="sk-card sk-stack sk-track-card">
                <span class="sk-block sk-thumb"></span>
                @include('partials.skeleton-parts', ['part' => 'fields', 'count' => 2])
            </div>
        </div>
    </div>
</template>

<template data-page-skeleton="return">
    <div class="mw page sk-pulse">
        <div class="narrow sk-return sk-stack">
            <span class="sk-block sk-title"></span>
            <div class="sk-card sk-stack">@include('partials.skeleton-parts', ['part' => 'line'])</div>
            <div class="sk-card sk-stack">@include('partials.skeleton-parts', ['part' => 'fields', 'count' => 2])</div>
        </div>
    </div>
</template>

<template data-page-skeleton="contact">
    <div class="mw page sk-pulse">
        <div class="cn-wrap">
            <div class="cn-head"><div class="cn-head-body sk-stack"><span class="sk-block sk-heading sk-medium"></span><span class="sk-block sk-wide"></span></div></div>
            <div class="cn-grid">
                <div class="cn-col">
                    <div class="cn-card sk-stack"><span class="sk-block sk-heading sk-medium"></span>@include('partials.skeleton-parts', ['part' => 'items', 'count' => 2])</div>
                    <div class="cn-card sk-stack"><span class="sk-block sk-heading sk-medium"></span>@include('partials.skeleton-parts', ['part' => 'line'])</div>
                </div>
                <div class="cn-col"><div class="cn-card cn-form-card sk-stack">
                    <span class="sk-block sk-heading sk-medium"></span>
                    @for ($i = 0; $i < 2; $i++)
                        <div class="cn-row2">
                            @include('partials.skeleton-parts', ['part' => 'field'])
                            @include('partials.skeleton-parts', ['part' => 'field'])
                        </div>
                    @endfor
                    <div class="sk-field"><span class="sk-block sk-short"></span><span class="sk-block sk-control sk-message"></span></div>
                    <span class="sk-block sk-control sk-action"></span>
                </div></div>
            </div>
        </div>
    </div>
</template>

<template data-page-skeleton="content">
    <div class="mw page sk-pulse">
        <span class="sk-block sk-title"></span>
        <div class="sk-card sk-stack">
            <span class="sk-block sk-heading sk-short"></span>
            <span class="sk-block sk-wide"></span><span class="sk-block"></span><span class="sk-block sk-medium"></span>
            <span class="sk-block sk-heading sk-short"></span>
            <span class="sk-block"></span><span class="sk-block sk-wide"></span><span class="sk-block sk-medium"></span>
        </div>
    </div>
</template>

<template id="search-loading-template">
    <div class="srch-loading" role="status">
        <span class="sr-only">{{ t('search.searching') }}</span>
        <div class="sk-pulse" aria-hidden="true">@include('partials.skeleton-parts', ['part' => 'items', 'count' => 3])</div>
    </div>
</template>
