{{--
    Where an order goes, chosen the same way everywhere: District, then Area,
    both searchable (contract §5.5). Nothing else is asked: Banij fills in the
    division, the postcode and the country from the area. The postcode the
    area suggests is shown in one line; "Change" opens a small box for the
    rare address that needs another.

    $areaId    the area chosen before, if any
    $areaPath  the ids that led to it, in order
    $postcode  the postcode kept with it before, if any
--}}
<div data-place hidden data-area-path="{{ json_encode($areaPath) }}" data-search="{{ t('place.search') }}" data-none="{{ t('place.none') }}" data-loading="{{ t('place.loading') }}" data-district-first="{{ t('place.district_first') }}">
    <div class="co-row">
        @foreach (['district', 'area'] as $level)
            <div class="co-field co-combo" data-combo="{{ $level }}">
                <label for="place-{{ $level }}">{{ t('place.'.$level) }} <span class="co-req" aria-hidden="true">*</span></label>
                <input id="place-{{ $level }}" type="text" role="combobox" aria-expanded="false" aria-controls="place-{{ $level }}-list" aria-autocomplete="list" autocomplete="off" spellcheck="false" placeholder="{{ t('checkout.choose') }}" @disabled($level === 'area')>
                <svg class="co-combo-i" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>
                <ul id="place-{{ $level }}-list" role="listbox" aria-label="{{ t('place.'.$level) }}" hidden></ul>
            </div>
        @endforeach
    </div>
    <p class="co-postcode" data-postcode-line hidden>
        <span>{{ t('place.postcode') }} <b data-postcode-value></b></span>
        <button type="button" class="co-postcode-change" data-postcode-change>{{ t('place.postcode_change') }}</button>
    </p>
    <div class="co-field co-postcode-edit" data-postcode-edit hidden>
        <label for="postcode-edit">{{ t('place.postcode') }}</label>
        <input id="postcode-edit" type="text" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" autocomplete="postal-code" list="postcode-options" data-msg="{{ t('place.postcode_invalid') }}">
        <datalist id="postcode-options"></datalist>
    </div>
</div>
<input type="hidden" name="area_id" id="area_id" value="{{ $areaId }}">
<input type="hidden" name="area_path" id="area_path" value="{{ $areaPath ? json_encode($areaPath) : '' }}">
<input type="hidden" name="postcode" id="postcode" value="{{ $postcode ?? '' }}">
