@extends('layouts.app')

@section('content')
@php
    $key = match ($closedStatus) {
        'maintenance' => 'closed.maintenance',
        'preparing' => 'closed.preparing',
        'unreachable' => 'closed.unreachable',
        'not_connected' => 'closed.not_connected',
        default => 'closed.unavailable',
    };
@endphp
<div class="nf">
    <div class="empty-ico" aria-hidden="true">
        <svg width="50" height="50" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v11h16V9"/><path d="M3 9h18M9 20v-6h6v6"/></svg>
    </div>
    <h1>{{ t($key.'_title') }}</h1>
    <p>{{ $message !== null && $message !== '' ? $message : t($key.'_body') }}</p>
    @if ($closedStatus === 'not_connected' && (config('app.debug') || app()->environment('local')))
        {{-- For whoever is installing the shop; a customer never sees the setting names. --}}
        <p data-test="missing-settings">{{ t('closed.not_connected_settings', ['settings' => implode(', ', \App\Erp\Client::missingSettings())]) }}</p>
    @endif
    @if ($closedStatus === 'unreachable')<div class="nf-cta"><a class="btn" href="{{ url()->current() }}">{{ t('error.retry') }}</a></div>@endif
</div>
@endsection
