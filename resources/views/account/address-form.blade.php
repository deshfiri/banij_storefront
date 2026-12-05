@extends('layouts.app')

@section('content')
@php
    $value = static fn (string $field, ?string $fallback = '') => old($field, $address?->{$field} ?? $fallback);
    $field = static fn (string $name) => $errors->has($name) ? ' is-invalid' : '';
@endphp
<div class="acc-wrap">
    @include('account.partials.hero', ['tab' => 'addresses'])

    <section class="acc-card">
        <header class="acc-card-head">
            <h2 class="acc-card-title">{{ $title }}</h2>
            <a href="{{ route('account.addresses') }}" class="acc-back">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
                {{ t('account.back') }}
            </a>
        </header>

        <form method="post" action="{{ $address ? route('account.addresses.update', ['address' => $address->id]) : route('account.addresses.store') }}" class="acc-form" data-once>
            @csrf

            <div class="auth-field">
                <label class="auth-label" for="label">{{ t('account.address_label') }} <span class="co-opt">{{ t('checkout.optional') }}</span></label>
                <input id="label" name="label" class="input" maxlength="40" value="{{ $value('label') }}" placeholder="{{ t('account.address_label_hint') }}">
            </div>

            <div class="auth-row2">
                <div class="auth-field">
                    <label class="auth-label" for="name">{{ t('checkout.name') }}</label>
                    <input id="name" name="name" class="input{{ $field('name') }}" required maxlength="160" autocomplete="name" value="{{ $value('name', $customer->name) }}">
                    @include('auth._error', ['field' => 'name'])
                </div>
                <div class="auth-field">
                    <label class="auth-label" for="phone">{{ t('checkout.phone') }}</label>
                    <input id="phone" name="phone" type="tel" inputmode="numeric" class="input{{ $field('phone') }}" required maxlength="17" autocomplete="tel" value="{{ $value('phone', $customer->mobile) }}" placeholder="01XXXXXXXXX" data-bd-phone pattern="(\+?88)?01[3-9][0-9]{8}" title="{{ t('checkout.phone_hint') }}" data-msg-phone="{{ t('checkout.error.phone') }}">
                    @include('auth._error', ['field' => 'phone'])
                </div>
            </div>

            {{-- Chosen as at checkout. --}}
            @include('partials.place-picker', [
                'areaId' => old('area_id', $address?->area_id),
                'areaPath' => old('area_path') ? (\App\Models\CustomerAddress::areaPath(old('area_path')) ?? []) : ($address?->area_path ?? []),
                'postcode' => old('postcode', $address?->postcode),
            ])
            @include('auth._error', ['field' => 'city'])

            <div class="auth-field">
                <label class="auth-label" for="line1">{{ t('checkout.address') }}</label>
                <input id="line1" name="line1" class="input{{ $field('line1') }}" required maxlength="255" autocomplete="address-line1" value="{{ $value('line1') }}" placeholder="{{ t('account.line1_hint') }}">
                @include('auth._error', ['field' => 'line1'])
            </div>

            {{-- Filled in from the area chosen above; shown only when there is no area list to choose from. --}}
            <div class="auth-row2" data-area-fallback>
                <div class="auth-field">
                    <label class="auth-label" for="city">{{ t('checkout.city') }}</label>
                    <input id="city" name="city" class="input{{ $field('city') }}" maxlength="120" autocomplete="address-level2" value="{{ $value('city') }}">
                </div>
                <div class="auth-field">
                    <label class="auth-label" for="district">{{ t('checkout.district_text') }}</label>
                    <input id="district" name="district" class="input" maxlength="120" autocomplete="address-level1" value="{{ $value('district') }}">
                </div>
            </div>

            <label class="auth-remember">
                <input type="checkbox" name="is_default" value="1"{{ old('is_default', $address?->is_default) ? ' checked' : '' }}>
                <span>{{ t('account.use_as_default') }}</span>
            </label>

            <button type="submit" class="auth-cta">{{ t('account.save_address') }}</button>
        </form>
    </section>
</div>
@endsection
