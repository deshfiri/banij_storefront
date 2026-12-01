@extends('layouts.app')

@section('content')
@php $about = paragraphs((string) ($site['branding']['about'] ?? '')); @endphp
<header class="pg-head">
    <p class="pg-eyebrow">{{ (string) $site['name'] }}</p>
    <h1 class="pg-title">{{ t('page.about') }}</h1>
    @if (! empty($site['branding']['tagline']))<p class="pg-sub">{{ $site['branding']['tagline'] }}</p>@endif
</header>
<article class="ck-card prose" style="padding:28px">
    @if ($about === [])
        <p>{{ t('page.about_empty', ['name' => (string) $site['name']]) }}</p>
    @else
        @foreach ($about as $paragraph)<p>{{ $paragraph }}</p>@endforeach
    @endif
</article>
@endsection
