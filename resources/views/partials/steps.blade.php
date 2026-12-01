@php
    /** $current: 1 = cart, 2 = your details, 3 = review */
    $steps = [1 => 'steps.cart', 2 => 'steps.details', 3 => 'steps.review'];
    $tick = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
@endphp
<ol class="steps" aria-label="{{ t('steps.label') }}">
    @foreach ($steps as $number => $label)
        <li{!! $number === $current ? ' aria-current="step"' : '' !!} class="{{ $number < $current ? 'done' : ($number === $current ? 'now' : '') }}">
            <span class="step-dot" aria-hidden="true">{!! $number < $current ? $tick : e(num((string) $number)) !!}</span>
            <span>{{ t($label) }}</span>
        </li>
    @endforeach
</ol>
