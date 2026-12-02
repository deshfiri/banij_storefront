@extends('layouts.app')

@use('App\Support\Money')

@section('content')
@php
    $preferred = $prefill['payment_method'] ?? '';
    $chosen = old('payment_method', in_array($preferred, $methods, true) ? $preferred : ($methods[0] ?? ''));
    $unitCount = array_sum(array_column($items, 'quantity'));
    // A quote without an area prices the goods only; the delivery charge and
    // total arrive once the customer picks their district (D37).
    $hasQuote = $quote !== null;
    $hasOnline = in_array('online', $methods, true);
    $repriced = $pending !== null && ($quote['repriced'] ?? false);
    $placeLabel = t($repriced ? 'review.confirm_new_total' : 'review.place');
    $disabled = $pending === null ? $methods === [] : $blocked !== null;
    $areaPath = \App\Models\CustomerAddress::areaPath(old('area_path', json_encode($prefill['area_path'] ?? [])));

    /** Field error: the server's sentence, kept beside the field it belongs to. */
    $invalid = static fn (string $field): string => $errors->has($field) ? ' aria-invalid="true" aria-describedby="err-'.$field.'"' : '';
@endphp

{{-- Icons, drawn once and referenced by the cards below. --}}
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
    <symbol id="co-i-user" viewBox="0 0 24 24"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="co-i-pin" viewBox="0 0 24 24"><path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11Z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="12" cy="10" r="2.3" fill="none" stroke="currentColor" stroke-width="1.7"/></symbol>
    <symbol id="co-i-card" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="13" width="49" height="35" rx="6"/><path d="M5 24h49M13 36h11M13 41h6"/><circle cx="48" cy="45" r="12" fill="currentColor" stroke="none"/><path d="m42 45 4 4 8-8" stroke="#fff"/></g></symbol>
    <symbol id="co-i-cash" viewBox="0 0 64 64"><g fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><rect x="20" y="7" width="37" height="23" rx="4"/><circle cx="38.5" cy="18.5" r="5"/><path d="M26 18.5h2m21 0h2M6 43h8l10-8c2-1.5 4-2 6-2h9a4 4 0 0 1 0 8H28m15-2 9-5a4 4 0 0 1 5 6L39 53c-3 2-6 3-10 2l-15-4H6z"/></g></symbol>
    <symbol id="co-i-truck" viewBox="0 0 24 24"><path d="M3 6.5h11v9H3zM14 9.5h4l3 3v3h-7" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><circle cx="7.5" cy="17.5" r="1.8" fill="var(--surface)" stroke="currentColor" stroke-width="1.7"/><circle cx="17" cy="17.5" r="1.8" fill="var(--surface)" stroke="currentColor" stroke-width="1.7"/></symbol>
    <symbol id="co-i-lock" viewBox="0 0 24 24"><rect x="5" y="10.5" width="14" height="9.5" rx="2.2" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></symbol>
    <symbol id="co-i-check" viewBox="0 0 24 24"><path d="m5 12.5 4.2 4.2L19 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="co-i-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    <symbol id="co-i-bag" viewBox="0 0 24 24"><path d="M5 8h14l-1 12H6L5 8Zm4 0V6.5a3 3 0 0 1 6 0V8" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"/></symbol>
</svg>

<div class="co">
    <div class="ck-page-head">
        <h1 class="ck-h1">{{ t('checkout.title') }}</h1>
        <a href="{{ route('cart.show') }}" class="ck-link">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
            {{ t('checkout.back') }}
        </a>
    </div>

    @if ($repriced)
        <div class="flash flash-warning" role="alert">
            <strong>{{ t('review.repriced_title') }}</strong>
            <p>{{ t('review.repriced_body') }}</p>
        </div>
    @endif

    <div class="co-grid">
        {{-- ============================================================ form --}}
        @if ($pending !== null)
            <form id="checkout-form" class="co-form" action="{{ route('checkout.place', ['token' => $pending->token]) }}" method="post" data-once>
                @csrf
                <input type="hidden" name="checkout_offer" value="{{ $offer }}">
                <section class="co-card co-confirm">
                    <h2 class="ck-section-title">{{ t('checkout.delivery_details') }}</h2>
                    <p><strong>{{ $pending->customer_json['name'] }}</strong> · {{ num($pending->customer_json['phone']) }}</p>
                    @if (! empty($pending->customer_json['email']))<p>{{ $pending->customer_json['email'] }}</p>@endif
                    <p>{{ implode(', ', array_unique(array_filter(array_intersect_key($pending->shipping_json, array_flip(['line1', 'line2', 'city', 'district', 'postcode']))))) }}</p>
                    @if ($pending->customer_note)<p class="muted">{{ $pending->customer_note }}</p>@endif
                    <a class="ck-link" href="{{ route('checkout.form', ['edit' => $pending->token]) }}">{{ t('review.change') }}</a>
                </section>
                <section class="co-card co-confirm">
                    <h2 class="ck-section-title">{{ t('checkout.payment') }}</h2>
                    <p><strong>{{ t('payment.'.$pending->payment_method) }}</strong></p>
                    @if ($pending->gateway)
                        @php $gateway = collect($gateways)->firstWhere('name', $pending->gateway) ?? ['name' => $pending->gateway, 'label' => $pending->gateway]; @endphp
                        <p>@include('partials.gateway', ['gateway' => $gateway])</p>
                    @endif
                    <p class="muted small">{{ t($pending->payment_method === 'cod' ? 'review.cod_note' : 'review.online_note') }}</p>
                </section>
            </form>
        @else
        <form id="checkout-form" class="co-form" action="{{ route('checkout.submit') }}" method="post" novalidate data-once data-checkout data-quote-url="{{ route('checkout.quote') }}"@if (app(\App\Support\Tracking::class)->active()) data-track-checkout="{{ json_encode($trackItems ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"@endif>
            @csrf
            <input type="hidden" name="checkout_intent" value="{{ old('checkout_intent', bin2hex(random_bytes(20))) }}">
            <input type="hidden" name="checkout_offer" value="">

            @guest
                <p class="co-signin">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <span>{{ t('checkout.have_account') }} <a href="{{ route('login') }}">{{ t('auth.sign_in') }}</a></span>
                </p>
            @endguest


            {{-- 1 · Delivery details (who it is for, and where) --}}
            <fieldset class="co-card ck-sect">
                <legend class="ck-section-head">
                    <span class="ck-step-circle" aria-hidden="true">{{ num('1') }}</span>
                    <span class="ck-section-title">{{ t('checkout.delivery_details') }}</span>
                </legend>

                {{-- A signed-in customer's saved addresses, chosen like the payment options; choosing one fills the form in. --}}
                @if (count($addresses ?? []) > 0)
                    @php $chosenAddress = $prefill['address_id'] ?? null; @endphp
                    <div class="addr-pick" role="radiogroup" aria-label="{{ t('checkout.saved_addresses') }}">
                        <p class="addr-pick-title">{{ t('checkout.deliver_to') }}</p>
                        <div class="addr-grid">
                            @foreach ($addresses as $saved)
                                <a href="{{ route('checkout.form', ['address' => $saved->id]) }}" class="addr-opt{{ $chosenAddress === $saved->id ? ' is-on' : '' }}" role="radio" aria-checked="{{ $chosenAddress === $saved->id ? 'true' : 'false' }}">
                                    <span class="addr-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg></span>
                                    <span class="addr-meta">
                                        <span class="addr-name">{{ $saved->label ?: $saved->name }}@if ($saved->is_default)<span class="addr-badge">{{ t('account.default') }}</span>@endif</span>
                                        <span class="addr-line">{{ $saved->oneLine() }}</span>
                                    </span>
                                    <span class="pay-radio" aria-hidden="true"></span>
                                </a>
                            @endforeach
                            <a href="{{ route('checkout.form', ['address' => 'new']) }}" class="addr-opt addr-new{{ $chosenAddress === null ? ' is-on' : '' }}" role="radio" aria-checked="{{ $chosenAddress === null ? 'true' : 'false' }}">
                                <span class="addr-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg></span>
                                <span class="addr-meta"><span class="addr-name">{{ t('checkout.new_address') }}</span><span class="addr-line">{{ t('checkout.new_address_sub') }}</span></span>
                                <span class="pay-radio" aria-hidden="true"></span>
                            </a>
                        </div>
                    </div>
                    <div class="ck-sect-sep" role="presentation"></div>
                @endif

                <div class="co-field">
                    <label for="name">{{ t('checkout.name') }} <span class="co-req" aria-hidden="true">*</span></label>
                    <input id="name" name="name" autocomplete="name" required maxlength="160" value="{{ old('name', $prefill['name'] ?? '') }}" data-msg="{{ t('checkout.error.name') }}"{!! $invalid('name') !!}>
                    @if ($errors->has('name'))<p class="co-error" id="err-name" role="alert">{{ $errors->first('name') }}</p>@endif
                </div>

                <div class="co-row">
                    <div class="co-field">
                        <label for="phone">{{ t('checkout.phone') }} <span class="co-req" aria-hidden="true">*</span></label>
                        <input id="phone" name="phone" type="tel" inputmode="numeric" autocomplete="tel" required maxlength="17" placeholder="01XXXXXXXXX" value="{{ old('phone', $prefill['phone'] ?? '') }}" data-msg="{{ t('checkout.error.phone') }}"{!! $invalid('phone') !!} data-bd-phone pattern="(\+?88)?01[3-9][0-9]{8}" title="{{ t('checkout.phone_hint') }}" data-msg-phone="{{ t('checkout.error.phone') }}">
                        @if ($errors->has('phone'))<p class="co-error" id="err-phone" role="alert">{{ $errors->first('phone') }}</p>@endif
                    </div>
                    <div class="co-field">
                        <label for="email">{{ t('checkout.email') }} <span class="co-opt">{{ t('checkout.optional') }}</span></label>
                        <input id="email" name="email" type="email" autocomplete="email" maxlength="254" value="{{ old('email', $prefill['email'] ?? '') }}" data-msg="{{ t('checkout.error.email') }}"{!! $invalid('email') !!}>
                        @if ($errors->has('email'))<p class="co-error" id="err-email" role="alert">{{ $errors->first('email') }}</p>@endif
                    </div>
                </div>
                <div class="ck-sect-sep" role="presentation"></div>

                <div class="co-areas" data-areas data-area-path="{{ json_encode($areaPath) }}" hidden>
                    <div class="co-row co-row-3">
                        <div class="co-field co-select">
                            <label for="area-division">{{ t('checkout.division') }}</label>
                            <select id="area-division" data-level="0"><option value="">{{ t('checkout.choose') }}</option></select>
                        </div>
                        <div class="co-field co-select">
                            <label for="area-district">{{ t('checkout.district') }}</label>
                            <select id="area-district" data-level="1" disabled><option value="">{{ t('checkout.choose') }}</option></select>
                        </div>
                        <div class="co-field co-select">
                            <label for="area-upazila">{{ t('checkout.upazila') }}</label>
                            <select id="area-upazila" data-level="2" disabled><option value="">{{ t('checkout.choose') }}</option></select>
                        </div>
                    </div>
                </div>
                <input type="hidden" name="area_id" id="area_id" value="{{ old('area_id', $prefill['area_id'] ?? '') }}">
                <input type="hidden" name="area_path" id="area_path" value="{{ $areaPath ? json_encode($areaPath) : '' }}">
                <p class="co-error" id="err-area_id" role="alert" data-area-error data-required="{{ t('checkout.error.area') }}" @if (! $errors->has('area_id')) hidden @endif>{{ $errors->first('area_id') }}</p>

                <div class="co-field">
                    <label for="line1">{{ t('checkout.address') }} <span class="co-req" aria-hidden="true">*</span></label>
                    <input id="line1" name="line1" autocomplete="address-line1" required maxlength="255" value="{{ old('line1', $prefill['line1'] ?? '') }}" data-msg="{{ t('checkout.error.address') }}"{!! $invalid('line1') !!}>
                    @if ($errors->has('line1'))<p class="co-error" id="err-line1" role="alert">{{ $errors->first('line1') }}</p>@endif
                </div>

                {{-- Filled in from the area chosen above; shown only when there is no area list to choose from. --}}
                <div class="co-row" data-area-fallback>
                    <div class="co-field">
                        <label for="city">{{ t('checkout.city') }} <span class="co-req" aria-hidden="true">*</span></label>
                        <input id="city" name="city" autocomplete="address-level2" required maxlength="120" value="{{ old('city', $prefill['city'] ?? '') }}" data-msg="{{ t('checkout.error.city') }}"{!! $invalid('city') !!}>
                        @if ($errors->has('city'))<p class="co-error" id="err-city" role="alert">{{ $errors->first('city') }}</p>@endif
                    </div>
                    <div class="co-field">
                        <label for="district">{{ t('checkout.district_text') }}</label>
                        <input id="district" name="district" autocomplete="address-level1" maxlength="120" value="{{ old('district', $prefill['district'] ?? '') }}">
                    </div>
                </div>

                <div class="co-field">
                    <label for="note">{{ t('checkout.note') }} <span class="co-opt">{{ t('checkout.optional') }}</span></label>
                    <textarea id="note" name="note" rows="3" maxlength="1000">{{ old('note', $prefill['note'] ?? '') }}</textarea>
                </div>
            </fieldset>

            {{-- 2 · Payment --}}
            <fieldset class="co-card ck-sect">
                <legend class="ck-section-head">
                    <span class="ck-step-circle" aria-hidden="true">{{ num('2') }}</span>
                    <span class="ck-section-title">{{ t('checkout.payment_method') }}</span>
                </legend>

                @if ($methods === [])
                    <p class="co-error" role="alert">{{ t('checkout.no_methods') }}</p>
                @endif

                {{-- The two ways to pay (the ERP says which this shop takes): cash on delivery and online. --}}
                <div class="pay-grid pay-grid-{{ count(array_intersect($methods, ['cod', 'online'])) }}">
                @foreach (array_values(array_intersect(['cod', 'online'], $methods)) as $method)
                    <label class="pay-opt">
                        <input type="radio" name="payment_method" value="{{ $method }}" {{ $chosen === $method ? 'checked' : '' }}>
                        <span class="pay-icon"><svg class="pay-svg" aria-hidden="true"><use href="#{{ $method === 'cod' ? 'co-i-cash' : 'co-i-card' }}"/></svg></span>
                        <span class="pay-meta">
                            <strong class="pay-name">{{ t('payment.'.$method.'_title') }}</strong>
                            <small class="pay-desc">{{ t('payment.'.$method.'_short') }}</small>
                        </span>
                        <span class="pay-radio" aria-hidden="true"></span>
                    </label>
                @endforeach
                </div>

                @foreach ($methods as $method)

                    @if ($method === 'online' && count($gateways) > 1)
                        <div class="co-gateways" data-gateways{{ $chosen === 'online' ? '' : ' hidden' }}>
                            @php
                                $chosenGateway = old('gateway', $prefill['gateway'] ?? (string) $gateways[0]['name']);
                            @endphp
                            @foreach ($gateways as $gateway)
                                <label class="pay-opt pay-opt-small">
                                    <input type="radio" name="gateway" value="{{ $gateway['name'] }}" {{ $chosenGateway === $gateway['name'] ? 'checked' : '' }}>
                                    <span class="pay-meta">@include('partials.gateway', ['gateway' => $gateway])</span>
                                    <span class="pay-radio" aria-hidden="true"></span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                @endforeach

                @if ($errors->has('payment_method'))<p class="co-error" id="err-payment_method" role="alert">{{ $errors->first('payment_method') }}</p>@endif
                @if ($errors->has('gateway'))<p class="co-error" role="alert">{{ $errors->first('gateway') }}</p>@endif
                <p class="co-error" role="status" data-checkout-block hidden></p>
            </fieldset>

        </form>
        @endif

        {{-- ======================================================== summary --}}
        <aside class="ck-side co-summary" aria-labelledby="co-sum-title">
            <div class="ck-card ck-side-card">
                {{-- Your order --}}
                <div class="ck-side-sect">
                    <div class="ck-side-top">
                        <h2 class="ck-sum-h" id="co-sum-title">{{ t('checkout.your_order') }} <span class="ck-sum-count">({{ t($unitCount === 1 ? 'checkout.items_count_one' : 'checkout.items_count', ['n' => num((string) $unitCount)]) }})</span></h2>
                        <a href="{{ route('cart.show') }}" class="ck-link ck-link-sm">{{ t('account.edit') }}</a>
                    </div>
                    <ul class="ck-order-items" data-checkout-items>
                        @include('checkout.order-items')
                    </ul>
                </div>

                {{-- Coupon: a section of its own, as DF Commerce draws it. With a code
                     taken, the box gives way to the code, what it saves and an ✕. --}}
                @if ($coupons && $pending === null && $items !== [])
                    @php($couponValue = (string) old('coupon_code', $prefill['coupon_code'] ?? ''))
                    <div class="ck-side-sect co-coupon" data-coupon data-empty="{{ t('coupon.empty') }}" data-applied="{{ t('coupon.applied') }}" data-removed="{{ t('coupon.removed') }}">
                        <label class="ck-coupon-h" for="coupon_code">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7" stroke-width="3"/></svg>
                            {{ t('coupon.label') }}
                        </label>
                        <div class="ck-coupon-row" data-coupon-row>
                            <input id="coupon_code" name="coupon_code" form="checkout-form" type="text" value="{{ $couponValue }}" maxlength="64" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="{{ t('coupon.placeholder') }}" aria-describedby="coupon-status">
                            <button type="button" class="ck-apply" data-coupon-apply hidden>{{ t('coupon.apply') }}</button>
                        </div>
                        <div class="ck-coupon-on" data-coupon-on hidden>
                            <span class="ck-coupon-tag" data-coupon-tag></span>
                            <span class="ck-coupon-save" data-coupon-save></span>
                            <button type="button" class="ck-coupon-x" data-coupon-remove aria-label="{{ t('coupon.remove') }}">✕</button>
                        </div>
                        <p id="coupon-status" class="co-coupon-status @error('coupon_code') is-error @enderror" role="status" data-coupon-status @if (! $errors->has('coupon_code')) hidden @endif>{{ $errors->first('coupon_code') }}</p>
                    </div>
                @endif

                {{-- Order summary: replaced with the ERP's fresh figures when the area changes. --}}
                <div class="ck-side-sect">
                    <h3 class="ck-sum-h">{{ t('cart.summary') }}</h3>
                    <div class="sk-region">
                        <div data-quote-totals aria-live="polite">
                            @if ($hasQuote)
                                @include('partials.quote-totals', ['quote' => $quote, 'variant' => 'checkout'])
                            @else
                                <p class="co-help">{{ t('checkout.price_unavailable') }}</p>
                            @endif
                        </div>
                        <div class="sk-quote" aria-hidden="true"><div class="sk-pulse">@include('partials.skeleton-parts', ['part' => 'totals'])</div></div>
                    </div>

                    @if ($blocked !== null)<p class="co-error" role="alert">{{ t($blocked) }}</p>@endif
                    @if ($blocked === 'review.cod_blocked' && ! empty($quote['cod_maximum']))
                        <p class="co-help">{{ t('review.cod_max', ['amount' => money($quote['cod_maximum'])]) }}</p>
                    @endif

                    <div class="co-submit">
                        <button class="ck-cta" type="submit" form="checkout-form" @disabled($disabled) data-submit data-busy="{{ t('checkout.submitting') }}">
                            <span class="co-btn-label">{{ $placeLabel }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </aside>
    </div>

    {{-- Phone: the total and the button stay in reach while the form scrolls (DFCOMMERCE sticky bar). --}}
    <div class="ck-mob-bar">
        <div class="ck-mob-total">
            <span>{{ t('totals.total') }}</span>
            <strong data-quote-grand>{{ $hasQuote && $quote['grand_total'] !== null ? money($quote['grand_total']) : '—' }}</strong>
        </div>
        <button class="ck-cta" type="submit" form="checkout-form" @disabled($disabled) data-submit data-busy="{{ t('checkout.submitting') }}">
            <span class="co-btn-label">{{ $placeLabel }}</span>
        </button>
    </div>
</div>
@endsection
