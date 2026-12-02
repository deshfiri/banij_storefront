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
                    <label class="auth-label" for="email">{{ t('auth.email_or_mobile') }}</label>
                    <input id="email" name="email" type="text" inputmode="email" class="input{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email') }}" required autofocus autocomplete="username" autocapitalize="off" spellcheck="false" placeholder="you@example.com / 01XXXXXXXXX">
                    @include('auth._error', ['field' => 'email'])
                </div>
                <button type="submit" class="auth-cta">{{ t('auth.send_link') }}</button>
            </form>
        </div>

        <footer class="auth-foot">
            <a href="{{ route('login') }}" class="auth-link">{{ t('auth.back_to_sign_in') }}</a>
        </footer>
    </div>
</div>
@endsection
