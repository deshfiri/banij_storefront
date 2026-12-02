@extends('layouts.app')

{{-- The DFCOMMERCE contact page (without the map): contact details and quick help on the left, the message form on the right. --}}
@section('content')
@php
    $contact = $site['contact'] ?? [];
    $phone = trim((string) ($contact['phone'] ?? ''));
    $email = trim((string) ($contact['email'] ?? ''));
    $address = trim((string) ($contact['address'] ?? ''));
    $socialLinks = \App\Support\Social::links($site ?? null);
    $socialNames = \App\Support\Social::NAMES;
    $socialIcons = \App\Support\Social::ICONS;
    $whatsapp = trim((string) config('storefront.social.whatsapp', ''));
    $whatsappLink = $socialLinks['whatsapp'] ?? '';
    $me = auth()->user();
    $field = static fn (string $name) => $errors->has($name) ? ' is-invalid' : '';
    $rows = [];
    if ($phone !== '') { $rows[] = ['href' => 'tel:'.preg_replace('/[^0-9+]/', '', $phone), 'label' => t('contact.hotline'), 'value' => $phone, 'icon' => 'phone']; }
    if ($whatsappLink !== '') { $rows[] = ['href' => $whatsappLink, 'label' => 'WhatsApp', 'value' => preg_match('#^https?://#i', $whatsapp) === 1 ? t('contact.chat') : $whatsapp, 'icon' => 'wa', 'external' => true]; }
    if ($email !== '') { $rows[] = ['href' => 'mailto:'.$email, 'label' => t('contact.email'), 'value' => $email, 'icon' => 'mail']; }
    if ($address !== '') { $rows[] = ['href' => null, 'label' => t('contact.address'), 'value' => $address, 'icon' => 'pin']; }
    $icons = [
        'phone' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>',
        'wa' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M20.52 3.48A11.93 11.93 0 0 0 12.05 0C5.46 0 .1 5.36.1 11.95c0 2.1.55 4.15 1.6 5.95L0 24l6.27-1.64a11.94 11.94 0 0 0 5.78 1.47h.01c6.58 0 11.94-5.36 11.95-11.95a11.86 11.86 0 0 0-3.49-8.4Zm-8.47 18.39h-.01a9.95 9.95 0 0 1-5.05-1.38l-.36-.21-3.72.97 1-3.62-.23-.37a9.92 9.92 0 0 1-1.52-5.31C2.16 6.5 6.6 2.06 12.06 2.06c2.65 0 5.14 1.04 7.01 2.92a9.85 9.85 0 0 1 2.91 7.02c-.01 5.47-4.46 9.87-9.93 9.87Zm5.45-7.4c-.3-.15-1.77-.87-2.04-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.47-2.4-1.48a9.05 9.05 0 0 1-1.67-2.07c-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51l-.57-.01a1.1 1.1 0 0 0-.8.37c-.27.3-1.05 1.03-1.05 2.5 0 1.48 1.07 2.91 1.22 3.11.15.2 2.1 3.21 5.09 4.5.71.31 1.27.5 1.7.64.71.23 1.36.2 1.88.12.57-.08 1.77-.72 2.02-1.42.25-.7.25-1.3.17-1.42-.07-.13-.27-.2-.57-.35Z"/></svg>',
        'mail' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>',
        'pin' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>',
    ];
    $quick = [
        ['href' => route('track.form'), 'label' => t('nav.track'), 'sub' => t('contact.track_hint'), 'svg' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/><circle cx="18.5" cy="15.5" r="2.5"/><path d="M20.27 17.27 22 19"/></svg>'],
        ['href' => route('policy.delivery'), 'label' => t('page.delivery_returns'), 'sub' => t('contact.returns_hint'), 'svg' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>'],
        ['href' => $me ? route('account.orders') : route('login'), 'label' => t('account.orders'), 'sub' => t('contact.orders_hint'), 'svg' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>'],
    ];
@endphp
<div class="cn-wrap">
    <header class="cn-head">
        <div class="cn-head-body">
            <h1 class="cn-title">{{ t('contact.title') }}</h1>
            <p class="cn-sub">{{ t('contact.sub') }}</p>
        </div>
    </header>

    <div class="cn-grid">
        {{-- LEFT: contact information + quick help --}}
        <div class="cn-col">
            <div class="cn-card">
                <h2 class="cn-h">{{ t('contact.info') }}</h2>
                @if ($rows === [])
                    <p class="cn-empty">{{ t('page.contact_empty') }}</p>
                @else
                    <div class="cn-pair">
                        @foreach ($rows as $row)
                            @if ($row['href'] !== null)
                                <a href="{{ $row['href'] }}" class="cn-row"@if (! empty($row['external'])) target="_blank" rel="noopener noreferrer"@endif>
                            @else
                                <div class="cn-row">
                            @endif
                                <span class="cn-ico{{ $row['icon'] === 'wa' ? ' cn-ico-wa' : '' }}" aria-hidden="true">{!! $icons[$row['icon']] !!}</span>
                                <span class="cn-row-body"><span class="cn-row-label">{{ $row['label'] }}</span><span class="cn-row-value">{{ $row['value'] }}</span></span>
                            @if ($row['href'] !== null)</a>@else</div>@endif
                        @endforeach
                    </div>
                @endif

                @if (array_diff_key($socialLinks, ['whatsapp' => true]) !== [])
                    <div class="cn-socials">
                        <div class="cn-social-row">
                            @foreach (array_diff_key($socialLinks, ['whatsapp' => true]) as $network => $link)
                                <a href="{{ $link }}" target="_blank" rel="noopener noreferrer" class="social-icon-btn" aria-label="{{ $socialNames[$network] }}" title="{{ $socialNames[$network] }}">{!! $socialIcons[$network] !!}</a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- Where the map was: the quickest answers, one tap away. --}}
            <div class="cn-card cn-quick">
                <h2 class="cn-h">{{ t('contact.quick') }}</h2>
                <div class="cn-quick-list">
                    @foreach ($quick as $item)
                        <a href="{{ $item['href'] }}" class="cn-row cn-quick-row">
                            <span class="cn-ico" aria-hidden="true">{!! $item['svg'] !!}</span>
                            <span class="cn-row-body"><span class="cn-quick-label">{{ $item['label'] }}</span><span class="cn-quick-sub">{{ $item['sub'] }}</span></span>
                            <svg class="cn-quick-go" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- RIGHT: the message form --}}
        <div class="cn-col">
            <div class="cn-card cn-form-card">
                <h2 class="cn-h">{{ t('contact.form_title') }}</h2>
                <p class="cn-form-sub">{{ t('contact.form_sub') }}</p>

                <form method="post" action="{{ route('contact.send') }}" class="cn-form" data-once>
                    @csrf
                    {{-- Left empty by people; bots fill it in. --}}
                    <div class="ct-trap" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>

                    <div class="cn-row2">
                        <div class="cn-field">
                            <label class="cn-label" for="cn-name">{{ t('checkout.name') }}</label>
                            <input id="cn-name" class="input{{ $field('name') }}" name="name" value="{{ old('name', $me?->name) }}" placeholder="{{ t('auth.name_placeholder') }}" required maxlength="160" autocomplete="name">
                            @include('auth._error', ['field' => 'name'])
                        </div>
                        <div class="cn-field">
                            <label class="cn-label" for="cn-email">{{ t('checkout.email') }}</label>
                            <input id="cn-email" class="input{{ $field('email') }}" type="email" name="email" value="{{ old('email', $me?->email) }}" placeholder="you@example.com" required maxlength="254" autocomplete="email">
                            @include('auth._error', ['field' => 'email'])
                        </div>
                    </div>

                    <div class="cn-row2">
                        <div class="cn-field">
                            <label class="cn-label" for="cn-phone">{{ t('checkout.phone') }}</label>
                            <input id="cn-phone" class="input{{ $field('phone') }}" type="tel" name="phone" value="{{ old('phone', $me?->mobile) }}" placeholder="01XXXXXXXXX" inputmode="numeric" maxlength="17" autocomplete="tel" required data-bd-phone pattern="(\+?88)?01[3-9][0-9]{8}" title="{{ t('checkout.phone_hint') }}" data-msg-phone="{{ t('checkout.error.phone') }}">
                            @include('auth._error', ['field' => 'phone'])
                        </div>
                        <div class="cn-field">
                            <label class="cn-label" for="cn-subject">{{ t('contact.subject') }}</label>
                            <input id="cn-subject" class="input{{ $field('subject') }}" name="subject" value="{{ old('subject') }}" placeholder="{{ t('contact.subject_hint') }}" maxlength="200" required>
                            @include('auth._error', ['field' => 'subject'])
                        </div>
                    </div>

                    <div class="cn-field">
                        <label class="cn-label" for="cn-message">{{ t('contact.message') }}</label>
                        <textarea id="cn-message" class="input{{ $field('message') }}" name="message" rows="4" placeholder="{{ t('contact.message_hint') }}" required minlength="10" maxlength="5000">{{ old('message') }}</textarea>
                        @include('auth._error', ['field' => 'message'])
                    </div>

                    <button type="submit" class="cn-cta">{{ t('contact.send') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
