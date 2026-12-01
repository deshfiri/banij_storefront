@extends('layouts.app')

@section('content')
@php
    $lines = array_values(array_filter((array) ($returnable['lines'] ?? []), static fn ($l) => is_array($l) && (int) ($l['returnable'] ?? 0) > 0));
    $names = [];

    foreach ((array) ($order['items'] ?? []) as $item) {
        if (is_array($item) && isset($item['sku'])) {
            $names[(string) $item['sku']] = (string) ($item['name'] ?? $item['sku']);
        }
    }

    $reasons = ['damaged', 'wrong_item', 'not_as_described', 'missing_parts', 'changed_mind', 'other'];
    $routeParams = ['id' => (string) $local['public_id'], 't' => (string) $local['access_token']];
@endphp
<div class="narrow" style="max-width:680px">
    <header class="pg-head">
        <p class="pg-eyebrow">{{ t('order.title', ['ref' => (string) ($order['reference'] ?? '')]) }}</p>
        <h1 class="pg-title">{{ t('return.title') }}</h1>
    </header>

    @if ($errors->has('form'))<p class="flash flash-error" role="alert">{{ $errors->first('form') }}</p>@endif

    <form class="co-form" action="{{ route('orders.return.submit', $routeParams) }}" method="post">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotency }}">

        <fieldset class="co-card">
            <legend>
                <span class="co-card-icon" aria-hidden="true"><svg class="co-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9Z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg></span>
                <span class="co-card-title">{{ t('return.what') }}</span>
            </legend>
            @foreach ($lines as $line)
                @php
                    $sku = (string) $line['sku'];
                @endphp
                <div class="return-line">
                    <label for="qty-{{ $sku }}">{{ $names[$sku] ?? $sku }}</label>
                    <input id="qty-{{ $sku }}" name="qty[{{ $sku }}]" type="number" min="0" max="{{ (string) (int) $line['returnable'] }}" value="0">
                    <span class="muted small">{{ t('return.up_to', ['n' => num((int) $line['returnable'])]) }}</span>
                </div>
            @endforeach
        </fieldset>

        <fieldset class="co-card">
            <legend>
                <span class="co-card-icon" aria-hidden="true"><svg class="co-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>
                <span class="co-card-title">{{ t('return.why') }}</span>
            </legend>
            <div class="co-field">
                <label for="reason">{{ t('return.reason') }}</label>
                <select id="reason" name="reason" required>
                    <option value="">{{ t('checkout.choose') }}</option>
                    @foreach ($reasons as $reason)<option value="{{ $reason }}">{{ t('return.reason.'.$reason) }}</option>@endforeach
                </select>
            </div>

            <div class="co-field">
                <label for="note">{{ t('return.note') }} <span class="co-opt">{{ t('checkout.optional') }}</span></label>
                <textarea id="note" name="note" rows="4" maxlength="1000"></textarea>
            </div>
        </fieldset>

        <div class="form-actions">
            <a class="btn btn-quiet" href="{{ route('orders.show', $routeParams) }}">{{ t('return.back') }}</a>
            <button class="btn" type="submit" data-once>{{ t('return.submit') }}</button>
        </div>
    </form>
</div>
@endsection
