@switch($part)
    @case('line')
        <div class="sk-row">
            <span class="sk-block sk-thumb"></span>
            <div class="sk-stack sk-flex"><span class="sk-block sk-medium"></span><span class="sk-block sk-short"></span></div>
            <span class="sk-block sk-number"></span>
        </div>
        @break
    @case('items')
        @for ($i = 0; $i < ($count ?? 3); $i++)
            @include('partials.skeleton-parts', ['part' => 'line'])
        @endfor
        @break
    @case('totals')
        @for ($i = 0; $i < 3; $i++)
            <div class="sk-total"><span class="sk-block sk-medium"></span><span class="sk-block sk-number"></span></div>
        @endfor
        @break
    @case('fields')
        @for ($i = 0; $i < ($count ?? 3); $i++)
            @include('partials.skeleton-parts', ['part' => 'field'])
        @endfor
        <span class="sk-block sk-control sk-action"></span>
        @break
    @case('field')
        <div class="sk-field"><span class="sk-block sk-short"></span><span class="sk-block sk-control"></span></div>
        @break
    @case('account-head')
        <div class="acc-hero">
            <div class="acc-hero-main">
                <span class="acc-avatar sk-block"></span>
                <div class="acc-id sk-stack sk-flex"><span class="sk-block sk-heading sk-medium"></span><span class="sk-block sk-wide"></span><span class="sk-block sk-short"></span></div>
                <div class="acc-stats"><span class="sk-block sk-stat"></span><span class="sk-block sk-stat"></span></div>
            </div>
            <div class="acc-tabs">
                @for ($i = 0; $i < 3; $i++)
                    <div class="acc-tab"><span class="sk-block sk-medium"></span></div>
                @endfor
            </div>
        </div>
        @break
    @case('products')
        @for ($i = 0; $i < ($count ?? 6); $i++)
            <div class="v2-card">
                <div class="img-wrap"><span class="sk-block sk-product-image"></span></div>
                <div class="body sk-stack">
                    <span class="sk-block sk-wide"></span>
                    <div class="v2-foot sk-row"><span class="sk-block sk-short"></span><span class="sk-block sk-add"></span></div>
                </div>
            </div>
        @endfor
        @break
@endswitch
