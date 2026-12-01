@extends('layouts.app')

@section('content')
<div class="nf">
    <div class="empty-ico" aria-hidden="true">
        <svg width="50" height="50" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    </div>
    <h1>{{ t('error.unavailable_title') }}</h1>
    <p>{{ t('error.unavailable_body') }}</p>
    <div class="nf-cta"><a class="btn" href="{{ url()->current() }}">{{ t('error.retry') }}</a></div>
</div>
@endsection
