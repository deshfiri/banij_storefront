@extends('layouts.app')

@section('content')
@php
    $shop = (string) ($site['name'] ?? config('app.name'));
    $contactBits = array_values(array_filter([(string) ($site['contact']['email'] ?? ''), (string) ($site['contact']['phone'] ?? '')]));
    $contact = $contactBits !== [] ? implode(' · ', $contactBits) : route('contact');
    $text = trans('policies.'.$policy);
    $fill = static fn (string $line): string => strtr($line, [':shop' => $shop, ':contact' => $contact]);
    $others = array_diff_key(['privacy' => 'page.privacy', 'terms' => 'page.terms', 'delivery' => 'page.delivery_returns'], [$policy => true]);
    // The wording Banij keeps for every website, in this visitor's language; the standard text when it has none.
    // The wording Banij keeps for every website, in this visitor's language: rich
    // text, cleaned again here, with this shop's name and contact filled in
    // (escaped, as they go into HTML). Older plain text reads as paragraphs.
    $ownRaw = (string) \App\Services\Site::policy($site ?? [], ['privacy' => 'privacy_policy', 'terms' => 'terms_of_service', 'delivery' => 'delivery_return_policy'][$policy], app()->getLocale());
    $ownHtml = \App\Support\SafeHtml::clean(strtr(
        \App\Support\SafeHtml::looksLikeHtml($ownRaw) ? $ownRaw : \App\Support\SafeHtml::fromPlainText($ownRaw),
        [':shop' => e($shop), ':contact' => e($contact)],
    ));
    $own = trim(strip_tags($ownHtml)) === '' ? [] : [$ownHtml];
@endphp
<header class="pg-head">
    <p class="pg-eyebrow">{{ $shop }}</p>
    <h1 class="pg-title">{{ $title }}</h1>
    @if ($own === [])
        <p class="pg-sub">{{ $fill((string) ($text['intro'] ?? '')) }}</p>
    @endif
</header>

<article class="ck-card policy">
    @if ($own !== [])
        <section class="policy-sect policy-own">
            {!! $ownHtml !!}
        </section>
    @else
        @foreach ((array) ($text['sections'] ?? []) as $index => [$heading, $body])
            <section class="policy-sect">
                <h2><span class="policy-num" aria-hidden="true">{{ num((string) ($index + 1)) }}</span>{{ $heading }}</h2>
                <p>{{ $fill($body) }}</p>
            </section>
        @endforeach
    @endif
</article>

<nav class="policy-more" aria-label="{{ t('footer.policies') }}">
    @foreach ($others as $key => $label)
        <a href="{{ route('policy.'.$key) }}" class="ck-link">{{ t($label) }} <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg></a>
    @endforeach
</nav>
@endsection
