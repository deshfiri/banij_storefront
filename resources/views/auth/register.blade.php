@extends('layouts.app')

@section('content')
@php
    $shop = (string) ($site['name'] ?? config('app.name'));
    // Back from the code screen to change something: what was typed is kept (never the password).
    $pending = $pending ?? null;
@endphp
<div class="auth-wrap">
    <div class="auth-card">
        <header class="auth-head">
            <h1 class="auth-title">{{ t('auth.register_heading') }}</h1>
            <p class="auth-sub">{{ t('auth.register_sub', ['shop' => $shop]) }}</p>
        </header>

        <div class="auth-body">
            <form method="post" action="{{ route('register.submit') }}" class="auth-form" data-once>
                @csrf

                {{-- The mobile number comes first: the account signs in with it and it is checked with a texted code. --}}
                <div class="auth-row2">
                    <div class="auth-field">
                        <label class="auth-label" for="phone">{{ t('checkout.phone') }}</label>
                        <input id="phone" name="phone" type="tel" inputmode="numeric" class="input{{ $errors->has('phone') ? ' is-invalid' : '' }}" value="{{ old('phone', $pending['mobile'] ?? '') }}" required autofocus maxlength="17" autocomplete="tel" placeholder="01XXXXXXXXX" data-bd-phone pattern="(\+?88)?01[3-9][0-9]{8}" title="{{ t('checkout.phone_hint') }}" data-msg-phone="{{ t('checkout.error.phone') }}">
                        @include('auth._error', ['field' => 'phone'])
                        <p class="acc-hint">{{ t('verify.register_hint') }}</p>
                    </div>
                    <div class="auth-field">
                        <label class="auth-label" for="email">{{ t('checkout.email') }} <span class="co-opt">{{ t('checkout.optional') }}</span></label>
                        <input id="email" name="email" type="email" class="input{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email', $pending['email'] ?? '') }}" maxlength="254" autocomplete="email" placeholder="you@example.com">
                        @include('auth._error', ['field' => 'email'])
                    </div>
                </div>

                <div class="auth-field">
                    <label class="auth-label" for="name">{{ t('checkout.name') }}</label>
                    <input id="name" name="name" class="input{{ $errors->has('name') ? ' is-invalid' : '' }}" value="{{ old('name', $pending['name'] ?? '') }}" required maxlength="160" autocomplete="name" placeholder="{{ t('auth.name_placeholder') }}">
                    @include('auth._error', ['field' => 'name'])
                </div>

                <div class="auth-field">
                    <label class="auth-label" for="password">{{ t('auth.password') }}</label>
                    @include('auth._password', ['id' => 'password', 'name' => 'password', 'autocomplete' => 'new-password', 'placeholder' => t('auth.password_hint')])
                    <div class="pw-meter" data-pw-meter="password" data-score="0" aria-live="polite" hidden>
                        <div class="pw-bars"><span></span><span></span><span></span><span></span></div>
                        <p class="pw-label" data-labels="{{ json_encode([t('auth.strength.0'), t('auth.strength.1'), t('auth.strength.2'), t('auth.strength.3'), t('auth.strength.4')], JSON_UNESCAPED_UNICODE) }}">{{ t('auth.strength.0') }}</p>
                    </div>
                </div>

                <div class="auth-field">
                    <label class="auth-label" for="password_confirmation">{{ t('auth.password_confirm') }}</label>
                    @include('auth._password', ['id' => 'password_confirmation', 'name' => 'password_confirmation', 'autocomplete' => 'new-password', 'placeholder' => t('auth.password_again')])
                </div>

                <button type="submit" class="auth-cta">{{ t('auth.create_account') }}</button>
            </form>
        </div>

        <footer class="auth-foot">
            {{ t('auth.have_account') }} <a href="{{ route('login') }}" class="auth-link">{{ t('auth.sign_in') }}</a>
        </footer>
    </div>
</div>
@endsection
