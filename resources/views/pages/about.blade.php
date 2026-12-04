@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ versioned_asset('css/pages.css') }}">
@endpush

@section('content')
@php
    // Formatted in Banij and cleaned again here; an older Banij sends plain words.
    $aboutHtml = \App\Support\SafeHtml::clean((string) ($site['branding']['about_html'] ?? ''));

    if (trim(strip_tags($aboutHtml)) === '') {
        $aboutHtml = \App\Support\SafeHtml::fromPlainText((string) ($site['branding']['about'] ?? ''));
    }

    $page = trim(strip_tags($aboutHtml)) === '' ? null : \App\Support\RichPage::prepare($aboutHtml);
@endphp
<header class="pg-head">
    <p class="pg-eyebrow">{{ (string) $site['name'] }}</p>
    <h1 class="pg-title">{{ t('page.about') }}</h1>
    @if (! empty($site['branding']['tagline']))<p class="pg-sub">{{ $site['branding']['tagline'] }}</p>@endif
</header>

@if ($page !== null)
    @include('pages.partials.rich-page', ['page' => $page])
@else
    <article class="ck-card doc-empty">
        <div class="doc-empty-icon">@include('pages.partials.page-icon', ['name' => 'about', 'size' => 28])</div>
        <h2 class="doc-empty-title">{{ t('page.about_empty', ['name' => (string) $site['name']]) }}</h2>
        <p class="doc-empty-body">{{ __('policies.help_body', ['shop' => (string) $site['name']]) }}</p>
        <a href="{{ route('contact') }}" class="btn">{{ __('policies.help_button') }}</a>
    </article>
@endif
@endsection
