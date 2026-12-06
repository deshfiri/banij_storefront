@extends('layouts.app')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <header class="auth-head">
            <h1 class="auth-title">{{ t('auth.forgot_heading') }}</h1>
            <p class="auth-sub">{{ t('auth.forgot_sub') }}</p>
        </header>

        <div class="auth-body">
            <form method="post" action="{{ route('password.email') }}" class="auth-form" data-once>
                @csrf
                <div class="auth-field">
                    <label class="auth-label" for="login">{{ t('auth.mobile_or_email') }}</label>
                    <input id="login" name="login" class="input{{ $errors->has('login') ? ' is-invalid' : '' }}" value="{{ old('login', $login ?? '') }}" required autofocus maxlength="254" autocomplete="username" autocapitalize="off" spellcheck="false" placeholder="01XXXXXXXXX / you@example.com"@if ($errors->has('login')) aria-invalid="true" aria-describedby="err-login"@endif>
                    @include('auth._error', ['field' => 'login'])
                </div>
                <button type="submit" class="auth-cta">{{ t('auth.send_code') }}</button>
            </form>
        </div>

        <footer class="auth-foot">
            <a href="{{ route('login') }}" class="auth-link">{{ t('auth.back_to_sign_in') }}</a>
        </footer>
    </div>
</div>
@endsection
