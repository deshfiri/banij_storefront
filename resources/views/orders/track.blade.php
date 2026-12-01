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
            <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>
        </span>

        <form class="tk-form" action="{{ route('track.submit') }}" method="post">
            @csrf

            <div class="co-field">
                <label for="reference">{{ t('track.reference') }}</label>
                <input id="reference" name="reference" required maxlength="64" autocomplete="off" placeholder="ORD-… / SF-…">
            </div>

            <div class="co-field">
                <label for="mobile">{{ t('track.mobile') }}</label>
                <input id="mobile" name="mobile" type="tel" inputmode="tel" required maxlength="32" autocomplete="tel" placeholder="01XXXXXXXXX">
            </div>

            <button class="btn tk-cta" type="submit">{{ t('track.find') }}</button>
        </form>
    </div>
</div>
@endsection
