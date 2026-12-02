{{-- Five stars, filled to $rating (halves count); $size in px. --}}
@php $rating = (float) ($rating ?? 0); $size = (int) ($size ?? 14); @endphp
<span class="stars" aria-hidden="true" style="--star:{{ $size }}px">
    @for ($i = 1; $i <= 5; $i++)
        @php $fill = $rating >= $i ? 100 : ($rating >= $i - 0.5 ? 50 : 0); @endphp
        <span class="star" style="--fill:{{ $fill }}%"><svg viewBox="0 0 24 24" width="{{ $size }}" height="{{ $size }}"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
    @endfor
</span>
