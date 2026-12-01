@extends('layouts.app')

@section('content')
@php $contact = $site['contact'] ?? []; @endphp
<header class="pg-head">
    <p class="pg-eyebrow">{{ (string) $site['name'] }}</p>
    <h1 class="pg-title">{{ t('page.contact') }}</h1>
</header>
@if (empty($contact['phone']) && empty($contact['email']) && empty($contact['address']))
    <article class="ck-card prose" style="padding:28px"><p>{{ t('page.contact_empty') }}</p></article>
@else
    <div class="ct-grid contact">
        @if (! empty($contact['phone']))
            <a class="ct-card" href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $contact['phone']) }}">
                <span class="ct-ico" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg></span>
                <span><span class="ct-k" style="display:block">{{ t('contact.phone') }}</span><span class="ct-v" style="display:block">{{ $contact['phone'] }}</span></span>
            </a>
        @endif
        @if (! empty($contact['email']))
            <a class="ct-card" href="mailto:{{ $contact['email'] }}">
                <span class="ct-ico" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg></span>
                <span><span class="ct-k" style="display:block">{{ t('contact.email') }}</span><span class="ct-v" style="display:block">{{ $contact['email'] }}</span></span>
            </a>
        @endif
        @if (! empty($contact['address']))
            <div class="ct-card">
                <span class="ct-ico" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg></span>
                <span><span class="ct-k" style="display:block">{{ t('contact.address') }}</span><span class="ct-v" style="display:block">{{ $contact['address'] }}</span></span>
            </div>
        @endif
    </div>
@endif
@endsection
