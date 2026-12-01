@extends('layouts.app')

@section('content')
<div class="nf">
    <div class="nf-mark" aria-hidden="true">404</div>
    <h1>{{ t('error.not_found') }}</h1>
    <div class="nf-cta">
        <a class="btn" href="{{ route('home') }}">{{ t('nav.home') }}</a>
        <a class="btn btn-quiet" href="{{ route('products.index') }}">{{ t('nav.all') }}</a>
    </div>
</div>
@endsection
