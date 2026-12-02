@foreach ($items as $line)
    @php $price = $prices[$line['sku']] ?? null; @endphp
    <li class="ck-order-row">
        <span class="ck-order-img">
            @if (safe_url($line['image']) !== '')<img src="{{ safe_url($line['image']) }}" alt="" width="42" height="42" loading="lazy">@else<span class="co-thumb-blank">{{ mb_substr($line['name'], 0, 1) }}</span>@endif
            <span class="ck-order-qty">{{ num((string) $line['quantity']) }}</span>
        </span>
        <span class="ck-order-meta">
            <span class="ck-order-name">{{ $line['name'] }}</span>
            <span class="ck-order-each">@if ($line['variant'] !== null){{ $line['variant'] }} · @endif @if ($price !== null && $price['unit_price'] !== null){{ money($price['unit_price']) }} {{ t('cart.each') }}@endif</span>
        </span>
        @if ($price !== null && $price['line_total'] !== null)<span class="ck-order-line">{{ money($price['line_total']) }}</span>@endif
    </li>
@endforeach
