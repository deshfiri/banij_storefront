@extends('layouts.app')

@section('content')
@php
    $profileErrors = $errors->getBag('profile');
    $passwordErrors = $errors->getBag('password');
    $err = static function ($bag, string $name, string $id): string {
        return $bag->has($name) ? '<p class="co-error" id="err-'.$id.'" role="alert">'.e($bag->first($name)).'</p>' : '';
    };
@endphp
<div class="acc-wrap">
    @include('account.partials.hero', ['tab' => 'settings'])

    <div class="acc-grid">
        <section class="acc-card" aria-labelledby="account-profile-title">
            <details class="acc-profile-editor" data-profile-editor{{ $profileErrors->any() ? ' open' : '' }}>
                <summary class="acc-card-head acc-profile-head">
                    <h2 id="account-profile-title" class="acc-card-title">
                        {{ t('account.profile') }}
                        <span class="ol-act ol-act-ghost">
                            <span class="acc-profile-edit">{{ t('account.edit_profile') }}</span>
                            <span class="acc-profile-cancel">{{ t('account.cancel_edit') }}</span>
                        </span>
                    </h2>
                </summary>
                <div class="acc-profile-body">
                    <form method="post" action="{{ route('account.profile.update') }}" class="acc-form" data-once>
                        @csrf
                        <div class="auth-field">
                            <label class="auth-label" for="name">{{ t('checkout.name') }}</label>
                            <input id="name" name="name" class="input{{ $profileErrors->has('name') ? ' is-invalid' : '' }}" required maxlength="160" autocomplete="name" value="{{ old('name', $customer->name) }}" data-saved-value="{{ $customer->name }}">
                            {!! $err($profileErrors, 'name', 'name') !!}
                        </div>
                        <div class="auth-field">
                            <label class="auth-label" for="email">{{ t('checkout.email') }}</label>
                            <input id="email" name="email" type="email" class="input{{ $profileErrors->has('email') ? ' is-invalid' : '' }}" required maxlength="254" autocomplete="email" value="{{ old('email', $customer->email) }}" data-saved-value="{{ $customer->email }}">
                            {!! $err($profileErrors, 'email', 'email') !!}
                        </div>
                        <div class="auth-field">
                            <label class="auth-label" for="phone">{{ t('checkout.phone') }}</label>
                            <input id="phone" name="phone" type="tel" inputmode="numeric" class="input{{ $profileErrors->has('phone') ? ' is-invalid' : '' }}" required maxlength="17" autocomplete="tel" value="{{ old('phone', $customer->mobile) }}" data-saved-value="{{ $customer->mobile }}" data-bd-phone pattern="(\+?88)?01[3-9][0-9]{8}" title="{{ t('checkout.phone_hint') }}" data-msg-phone="{{ t('checkout.error.phone') }}">
                            {!! $err($profileErrors, 'phone', 'phone') !!}
                        </div>
                        <div class="auth-field acc-confirm">
                            <label class="auth-label" for="profile_current_password">{{ t('auth.current_password') }}</label>
                            <input id="profile_current_password" name="current_password" type="password" class="input{{ $profileErrors->has('current_password') ? ' is-invalid' : '' }}" autocomplete="current-password" aria-describedby="profile-confirm-hint">
                            <p id="profile-confirm-hint" class="acc-hint">{{ t('account.confirm_hint') }}</p>
                            {!! $err($profileErrors, 'current_password', 'profile_current_password') !!}
                        </div>
                        <button type="submit" class="auth-cta">{{ t('account.save_changes') }}</button>
                    </form>
                </div>
            </details>
            <div class="acc-profile-preview">
                <dl class="acc-profile-values">
                    <dt>{{ t('checkout.name') }}</dt>
                    <dd>{{ $customer->name }}</dd>
                    <dt>{{ t('checkout.email') }}</dt>
                    <dd>{{ $customer->email ?: '—' }}</dd>
                    <dt>{{ t('checkout.phone') }}</dt>
                    <dd>{{ num($customer->mobile) }}</dd>
                </dl>
            </div>
        </section>

        <section class="acc-card">
            <header class="acc-card-head">
                <h2 class="acc-card-title">{{ t('account.change_password') }}</h2>
            </header>
            <form method="post" action="{{ route('account.password.update') }}" class="acc-form" data-once>
                @csrf
                <div class="auth-field">
                    <label class="auth-label" for="current_password">{{ t('auth.current_password') }}</label>
                    <input id="current_password" name="current_password" type="password" class="input{{ $passwordErrors->has('current_password') ? ' is-invalid' : '' }}" required autocomplete="current-password">
                    {!! $err($passwordErrors, 'current_password', 'current_password') !!}
                </div>
                <div class="auth-field">
                    <label class="auth-label" for="new_password">{{ t('auth.new_password') }}</label>
                    <input id="new_password" name="password" type="password" class="input{{ $passwordErrors->has('password') ? ' is-invalid' : '' }}" required autocomplete="new-password" placeholder="{{ t('auth.password_hint') }}">
                    {!! $err($passwordErrors, 'password', 'new_password') !!}
                </div>
                <div class="auth-field">
                    <label class="auth-label" for="new_password_confirmation">{{ t('auth.password_confirm') }}</label>
                    <input id="new_password_confirmation" name="password_confirmation" type="password" class="input{{ $passwordErrors->has('password_confirmation') ? ' is-invalid' : '' }}" required autocomplete="new-password">
                    {!! $err($passwordErrors, 'password_confirmation', 'new_password_confirmation') !!}
                </div>
                <button type="submit" class="auth-cta">{{ t('account.update_password') }}</button>
            </form>

            <form method="post" action="{{ route('logout') }}" class="acc-signout">
                @csrf
                <button type="submit" class="ol-act ol-act-ghost ol-act-lg">
                    {{ t('auth.sign_out') }}
                </button>
            </form>
        </section>
    </div>
</div>
@endsection
