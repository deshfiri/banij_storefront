@extends('layouts.app')

@section('content')
@php $isEmail = $pending['channel'] === 'email'; @endphp
<div class="acc-wrap">
    @include('account.partials.hero', ['tab' => $tab, 'hideVerifyBanner' => true])

    <section class="acc-card vc-card" aria-labelledby="verify-title">
        <header class="acc-card-head">
            <h2 id="verify-title" class="acc-card-title">{{ t($isEmail ? 'verify.email_heading' : 'verify.mobile_heading') }}</h2>
            <a href="{{ route($pending['back']) }}" class="acc-back">{{ t('account.back') }}</a>
        </header>
        <p class="vc-lead">
            {{ t($isEmail ? 'verify.sent_to_email' : 'verify.sent_to_mobile') }}
            <strong class="vc-to">{{ $isEmail ? $pending['to'] : num($pending['to']) }}</strong>
        </p>
        <p class="acc-hint vc-why">{{ t($isEmail ? 'verify.email_why' : 'verify.mobile_why') }}</p>

        @include('auth._code', [
            'action' => route('account.verify.submit'),
            'resend' => route('account.verify.resend'),
            'wait' => $wait,
        ])
    </section>
</div>
@endsection
