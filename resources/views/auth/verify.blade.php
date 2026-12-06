@extends('layouts.app')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <header class="auth-head">
            <h1 class="auth-title">{{ t('verify.heading') }}</h1>
            <p class="auth-sub">{{ t('verify.sent_to_mobile') }} <strong class="vc-to">{{ num($pending['mobile']) }}</strong></p>
        </header>

        <div class="auth-body">
            @include('auth._code', [
                'action' => route('register.verify.submit'),
                'resend' => route('register.verify.resend'),
                'wait' => $wait,
            ])
        </div>

        <footer class="auth-foot">
            {{ t('verify.wrong_number') }} <a href="{{ route('register') }}" class="auth-link">{{ t('verify.change_number') }}</a>
        </footer>
    </div>
</div>
@endsection
