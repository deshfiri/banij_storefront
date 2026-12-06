{{--
    The 6-digit code Banij sent, and "send a new code" once the wait it asked
    for is over (app.js counts the seconds down on [data-wait]; without it the
    server says how long is left).
    Needs: $action, $resend, $wait (seconds). With $newPassword, the form also
    asks for a new password (a forgotten password is reset with the code).
--}}
<form method="post" action="{{ $action }}" class="auth-form" data-once>
    @csrf
    <div class="auth-field">
        <label class="auth-label" for="code">{{ t('verify.code') }}</label>
        <input id="code" name="code" class="input vc-code{{ $errors->has('code') ? ' is-invalid' : '' }}" required autofocus inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="••••••" title="{{ t('verify.error.code_format', ['n' => num('6')]) }}"@if ($errors->has('code')) aria-invalid="true" aria-describedby="err-code"@endif>
        @include('auth._error', ['field' => 'code'])
        <p class="acc-hint">{{ t('verify.expires') }}</p>
    </div>
    @if (! empty($newPassword))
        <div class="auth-field">
            <label class="auth-label" for="password">{{ t('auth.new_password') }}</label>
            @include('auth._password', ['id' => 'password', 'name' => 'password', 'autocomplete' => 'new-password', 'placeholder' => t('auth.password_hint')])
        </div>
        <div class="auth-field">
            <label class="auth-label" for="password_confirmation">{{ t('auth.password_confirm') }}</label>
            @include('auth._password', ['id' => 'password_confirmation', 'name' => 'password_confirmation', 'autocomplete' => 'new-password', 'placeholder' => t('auth.password_again')])
        </div>
    @endif
    <button type="submit" class="auth-cta">{{ t(! empty($newPassword) ? 'auth.reset_button' : 'verify.submit') }}</button>
</form>

<form method="post" action="{{ $resend }}" class="vc-resend">
    @csrf
    <span class="vc-resend-q">{{ t('verify.no_code') }}</span>
    <button type="submit" class="auth-link vc-resend-btn" data-wait="{{ (int) $wait }}" data-wait-text="{{ t('verify.resend_in', ['seconds' => ':s']) }}" data-ready-text="{{ t('verify.resend') }}" data-digits="{{ num('0123456789') }}">
        {{ $wait > 0 ? t('verify.resend_in', ['seconds' => (string) $wait]) : t('verify.resend') }}
    </button>
</form>
