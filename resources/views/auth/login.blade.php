@extends('layouts.app')

@section('content')
@php $shop = (string) ($site['name'] ?? config('app.name')); @endphp
<div class="auth-wrap">
    <div class="auth-card">
        <header class="auth-head">
            <h1 class="auth-title">{{ t('auth.login_heading') }}</h1>
            <p class="auth-sub">{{ t('auth.login_sub', ['shop' => $shop]) }}</p>
        </header>

        <div class="auth-body">
            <form method="post" action="{{ route('login.submit') }}" class="auth-form" data-once>
                @csrf

                <div class="auth-field">
                    <label class="auth-label" for="login">{{ t('auth.mobile_or_email') }}</label>
                    <input id="login" name="login" class="input{{ $errors->has('login') ? ' is-invalid' : '' }}" value="{{ old('login') }}" required autofocus autocomplete="username" placeholder="01XXXXXXXXX / you@example.com"@if ($errors->has('login')) aria-invalid="true" aria-describedby="err-login"@endif>
                    @include('auth._error', ['field' => 'login'])
                </div>

                <div class="auth-field">
                    <label class="auth-label" for="password">{{ t('auth.password') }}</label>
                    @include('auth._password', ['id' => 'password', 'name' => 'password', 'autocomplete' => 'current-password'])
                </div>

                <div class="auth-row">
                    <label class="auth-remember">
                        <input type="checkbox" name="remember" value="1" checked>
                        <span>{{ t('auth.remember') }}</span>
                    </label>
                    <a href="{{ route('password.request') }}" class="auth-link">{{ t('auth.forgot') }}</a>
                </div>

                <button type="submit" class="auth-cta">{{ t('auth.sign_in') }}</button>
            </form>
        </div>

        <footer class="auth-foot">
            {{ t('auth.new_here', ['shop' => $shop]) }} <a href="{{ route('register') }}" class="auth-link">{{ t('auth.create_account') }}</a>
        </footer>
    </div>
</div>
@endsection
