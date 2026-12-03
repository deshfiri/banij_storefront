{{--
    Where an order goes, chosen the same way everywhere: District, then Area,
    both searchable (contract §5.5). An older Banij has no such list; then the
    division → district → upazila selects it does have are shown instead.

    $areaId    the area chosen before, if any
    $areaPath  the ids that led to it, in order
--}}
<div data-place hidden data-search="{{ t('place.search') }}" data-none="{{ t('place.none') }}" data-loading="{{ t('place.loading') }}" data-district-first="{{ t('place.district_first') }}">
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
</div>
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
<input type="hidden" name="area_id" id="area_id" value="{{ $areaId }}">
<input type="hidden" name="area_path" id="area_path" value="{{ $areaPath ? json_encode($areaPath) : '' }}">
