@extends('layouts.app')

@section('content')
<div class="acc-wrap">
    @include('account.partials.hero', ['tab' => 'addresses'])

    <div class="ad-list">
        @forelse ($addresses as $address)
            <article class="ad-card{{ $address->is_default ? ' is-default' : '' }}">
                <div class="ad-head">
                    <div class="ad-title">
                        <span class="ad-ico" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg></span>
                        <span class="ad-label">{{ $address->label ?: t('account.address') }}</span>
                        @if ($address->is_default)<span class="ad-badge">{{ t('account.default') }}</span>@endif
                    </div>
                    <div class="ad-actions">
                        @unless ($address->is_default)
                            <form method="post" action="{{ route('account.addresses.default', ['address' => $address->id]) }}">@csrf<button type="submit" class="ol-act ol-act-ghost">{{ t('account.make_default') }}</button></form>
                        @endunless
                        <a href="{{ route('account.addresses.edit', ['address' => $address->id]) }}" class="ol-act ol-act-ghost">{{ t('account.edit') }}</a>
                        <form method="post" action="{{ route('account.addresses.delete', ['address' => $address->id]) }}" data-confirm="{{ t('account.address_delete_confirm') }}">@csrf<button type="submit" class="ol-act ol-act-danger">{{ t('account.delete') }}</button></form>
                    </div>
                </div>
                <p class="ad-body"><strong>{{ $address->name }}</strong> · {{ num($address->phone) }}<br>{{ $address->oneLine() }}</p>
            </article>
        @empty
            <div class="acc-empty">
                <span class="acc-empty-ico" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg></span>
                <p class="acc-empty-title">{{ t('account.no_addresses') }}</p>
                <p class="acc-empty-sub">{{ t('account.no_addresses_sub') }}</p>
            </div>
        @endforelse

        @if ($addresses->count() < $max)
            <a href="{{ route('account.addresses.create') }}" class="ad-add">+ {{ t('account.address_add') }}</a>
        @endif
    </div>
</div>
@endsection
