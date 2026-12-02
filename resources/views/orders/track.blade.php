@extends('layouts.app')

@section('content')
<div class="narrow">
    <header class="pg-head">
        <p class="pg-eyebrow">{{ t('nav.track') }}</p>
        <h1 class="pg-title">{{ t('track.title') }}</h1>
        <p class="pg-sub">{{ t('track.help') }}</p>
    </header>

    <div class="ck-card" style="padding:24px">
        <span class="tk-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/><circle cx="18.5" cy="15.5" r="2.5"/><path d="M20.27 17.27 22 19"/></svg>
        </span>

        <form class="tk-form" action="{{ route('track.submit') }}" method="post">
            @csrf

            <div class="co-field">
                <label for="reference">{{ t('track.reference') }}</label>
                <input id="reference" name="reference" required maxlength="64" autocomplete="off" placeholder="ORD-… / SF-…">
            </div>

            <div class="co-field">
                <label for="mobile">{{ t('track.mobile') }}</label>
                <input id="mobile" name="mobile" type="tel" inputmode="numeric" required maxlength="17" autocomplete="tel" placeholder="01XXXXXXXXX" data-bd-phone pattern="(\+?88)?01[3-9][0-9]{8}" title="{{ t('checkout.phone_hint') }}" data-msg-phone="{{ t('checkout.error.phone') }}">
            </div>

            <button class="btn tk-cta" type="submit">{{ t('track.find') }}</button>
        </form>
    </div>
</div>
@endsection
