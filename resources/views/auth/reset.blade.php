@extends('layouts.app')

@section('content')
@php $isEmail = $pending['channel'] === 'email'; @endphp
<div class="auth-wrap">
    <div class="auth-card">
        <header class="auth-head">
            <h1 class="auth-title">{{ t('auth.reset_heading') }}</h1>
            {{-- Worded the same whether or not an account uses the number or email. --}}
            <p class="auth-sub">{{ t($isEmail ? 'auth.reset_code_sent_email' : 'auth.reset_code_sent_sms') }} <strong class="vc-to">{{ $isEmail ? $pending['to'] : num($pending['to']) }}</strong></p>
        </header>

        <div class="auth-body">
            @include('auth._code', [
                'action' => route('password.update'),
                'resend' => route('password.resend'),
                'wait' => $wait,
                'newPassword' => true,
            ])
        </div>

        <footer class="auth-foot">
            {{ t($isEmail ? 'verify.wrong_email' : 'verify.wrong_number') }} <a href="{{ route('password.request') }}" class="auth-link">{{ t('verify.change_number') }}</a>
        </footer>
    </div>
</div>
@endsection
