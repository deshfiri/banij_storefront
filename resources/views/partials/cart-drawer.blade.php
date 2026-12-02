{{-- The cart sidebar's inside (the DFCOMMERCE cart drawer): lines, then the total and the way on.
     Fetched by app.js from /cart/drawer; never part of a page's first paint. --}}
@php $trash = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>'; @endphp
<div class="cs-body">
    @if ($items === [])
        <div class="cs-empty">
            <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.3" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
            <p class="cs-empty-title">{{ t('cart.empty') }}</p>
            <p class="cs-empty-sub">{{ t('cart.drawer_empty_hint') }}</p>
            <a href="{{ route('products.index') }}" class="btn" data-cart-close>{{ t('cart.continue') }}</a>
        </div>
    @else
        <ul class="cs-lines">
            @foreach ($items as $line)
                @php $price = $prices[$line['sku']] ?? null; @endphp
                <li class="cs-line" data-sku="{{ $line['sku'] }}">
                    <a class="cs-img" href="{{ route('products.show', ['slug' => $line['slug']]) }}" tabindex="-1" aria-hidden="true">
                        @if (safe_url($line['image']) !== '')<img src="{{ safe_url($line['image']) }}" alt="" width="68" height="68" loading="lazy">@else<span class="placeholder">{{ mb_substr($line['name'], 0, 1) }}</span>@endif
                    </a>
                    <div class="cs-info">
                        @if ($line['variant'] !== null)<p class="cs-variant">{{ $line['variant'] }}</p>@endif
                        <a class="cs-name t2" href="{{ route('products.show', ['slug' => $line['slug']]) }}">{{ $line['name'] }}</a>
                        <div class="cs-row">
                            <div class="cs-qty" role="group" aria-label="{{ t('product.quantity') }}">
                                <button type="button" data-cart-step="minus" data-cart-qty="{{ $line['quantity'] - 1 }}" aria-label="{{ t('cart.decrease') }}" @disabled($line['quantity'] <= 1)>
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                </button>
                                <span>{{ num((string) $line['quantity']) }}</span>
                                <button type="button" data-cart-step="plus" data-cart-qty="{{ $line['quantity'] + 1 }}" aria-label="{{ t('cart.increase') }}">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                </button>
                            </div>
                            <div class="cs-end">
                                @if ($price !== null && $price['line_total'] !== null)<span class="cs-price">{{ money($price['line_total']) }}</span>@endif
                                <button type="button" class="cs-trash" data-cart-remove aria-label="{{ t('cart.remove') }}: {{ $line['name'] }}" title="{{ t('cart.remove') }}">{!! $trash !!}</button>
                            </div>
                        </div>
                        @if ($price !== null && (! ($price['in_stock'] ?? true) || ! ($price['reservable'] ?? true)))<p class="cs-warn" role="alert">{{ t('cart.out_of_stock') }}</p>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>

@if ($items !== [])
    <div class="cs-foot">
        <div class="cs-total-row">
            <span>{{ t('totals.subtotal') }}</span>
            <span class="cs-total">{{ $quote !== null && ($quote['subtotal'] ?? null) !== null ? money($quote['subtotal']) : '—' }}</span>
        </div>
        <p class="cs-del-msg">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M3 6.5h11v9H3zM14 9.5h4l3 3v3h-7"/><circle cx="7.5" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/></svg>
            {{ t('cart.drawer_delivery') }}
        </p>
        <div class="drawer-actions cs-actions">
            <a href="{{ route('cart.show') }}" class="btn btn-quiet drawer-action" aria-label="{{ t('cart.view_full') }}" title="{{ t('cart.view_full') }}">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
            </a>
            <a href="{{ route('checkout.form') }}" class="btn drawer-action">{{ t('cart.checkout') }}</a>
        </div>
    </div>
@endif
