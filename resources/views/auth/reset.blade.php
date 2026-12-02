@extends('layouts.app')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <header class="auth-head">
            <h1 class="auth-title">{{ t('auth.reset_heading') }}</h1>
            <p class="auth-sub">{{ t('auth.reset_sub') }}</p>
        </header>

        <div class="auth-body">
            <form method="post" action="{{ route('password.update') }}" class="auth-form" data-once>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <div class="auth-field">
                    <label class="auth-label" for="email">{{ t('checkout.email') }}</label>
                    <input id="email" name="email" type="email" class="input{{ $errors->has('email') ? ' is-invalid' : '' }}" value="{{ old('email', $email) }}" required autocomplete="email">
                    @include('auth._error', ['field' => 'email'])
                </div>

                <div class="auth-field">
                    <label class="auth-label" for="password">{{ t('auth.new_password') }}</label>
                    @include('auth._password', ['id' => 'password', 'name' => 'password', 'autocomplete' => 'new-password', 'placeholder' => t('auth.password_hint')])
                </div>

                <div class="auth-field">
                    <label class="auth-label" for="password_confirmation">{{ t('auth.password_confirm') }}</label>
                    @include('auth._password', ['id' => 'password_confirmation', 'name' => 'password_confirmation', 'autocomplete' => 'new-password', 'placeholder' => t('auth.password_again')])
                </div>

                <button type="submit" class="auth-cta">{{ t('auth.reset_button') }}</button>
            </form>
        </div>

        <footer class="auth-foot">
            <a href="{{ route('login') }}" class="auth-link">{{ t('auth.back_to_sign_in') }}</a>
        </footer>
    </div>
</div>
@endsection
