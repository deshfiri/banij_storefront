@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ versioned_asset('css/pages.css') }}">
@endpush

@section('content')
@php
    $shop = (string) ($site['name'] ?? config('app.name'));
    $contactBits = array_values(array_filter([(string) ($site['contact']['email'] ?? ''), (string) ($site['contact']['phone'] ?? '')]));
    $contact = $contactBits !== [] ? implode(' · ', $contactBits) : route('contact');
    $others = array_diff_key(['privacy' => 'page.privacy', 'terms' => 'page.terms', 'delivery' => 'page.delivery_returns'], [$policy => true]);
    // Only the wording Banij keeps for every website, in this visitor's language:
    // rich text, cleaned again here, with this shop's name and contact filled in
    // (escaped, as they go into HTML). Older plain text reads as paragraphs.
    // Nothing from Banij: the page says it is coming, never made-up wording.
    $ownRaw = (string) \App\Services\Site::policy($site ?? [], ['privacy' => 'privacy_policy', 'terms' => 'terms_of_service', 'delivery' => 'delivery_return_policy'][$policy], app()->getLocale());
    $ownHtml = \App\Support\SafeHtml::clean(strtr(
        \App\Support\SafeHtml::looksLikeHtml($ownRaw) ? $ownRaw : \App\Support\SafeHtml::fromPlainText($ownRaw),
        [':shop' => e($shop), ':contact' => e($contact)],
    ));
    $page = trim(strip_tags($ownHtml)) === '' ? null : \App\Support\RichPage::prepare($ownHtml);
@endphp
<header class="pg-head">
    <p class="pg-eyebrow">{{ $shop }}</p>
    <h1 class="pg-title">{{ $title }}</h1>
</header>

@if ($page !== null)
    @include('pages.partials.rich-page', ['page' => $page])
@else
    <article class="ck-card doc-empty">
        <div class="doc-empty-icon">@include('pages.partials.page-icon', ['name' => $policy, 'size' => 28])</div>
        <h2 class="doc-empty-title">{{ __('policies.empty_title') }}</h2>
        <p class="doc-empty-body">{{ __('policies.empty_body', ['shop' => $shop]) }}</p>
        <a href="{{ route('contact') }}" class="btn">{{ __('policies.help_button') }}</a>
    </article>
@endif

@if ($page !== null)
    <aside class="doc-help">
        <span class="doc-help-icon">@include('pages.partials.page-icon', ['name' => 'help'])</span>
        <div class="doc-help-text">
            <p class="doc-help-title">{{ __('policies.help_title') }}</p>
            <p class="doc-help-body">{{ __('policies.help_body', ['shop' => $shop]) }}</p>
        </div>
        <a href="{{ route('contact') }}" class="btn">{{ __('policies.help_button') }}</a>
    </aside>
@endif

<nav class="doc-more" aria-label="{{ t('footer.policies') }}">
    <p class="doc-more-title">{{ __('policies.more') }}</p>
    <div class="doc-more-list">
        @foreach ($others as $key => $label)
            <a href="{{ route('policy.'.$key) }}">
                <span class="doc-more-icon">@include('pages.partials.page-icon', ['name' => $key, 'size' => 18])</span>
                <span>{{ t($label) }}</span>
                <svg class="doc-more-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
            </a>
        @endforeach
        <a href="{{ route('about') }}">
            <span class="doc-more-icon">@include('pages.partials.page-icon', ['name' => 'about', 'size' => 18])</span>
            <span>{{ t('page.about') }}</span>
            <svg class="doc-more-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
        </a>
    </div>
</nav>
@endsection
