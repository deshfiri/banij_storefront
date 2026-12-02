{{-- A password box with a show / hide eye (app.js wires [data-pw-toggle]). --}}
<div class="auth-pw">
    <input id="{{ $id }}" type="password" name="{{ $name }}" class="input{{ $errors->has($name) ? ' is-invalid' : '' }}" required placeholder="{{ $placeholder ?? '••••••••' }}" autocomplete="{{ $autocomplete }}"@if ($errors->has($name)) aria-invalid="true" aria-describedby="err-{{ $id }}"@endif>
    <button type="button" class="auth-eye" data-pw-toggle="{{ $id }}" aria-label="{{ t('auth.show_password') }}" data-label-show="{{ t('auth.show_password') }}" data-label-hide="{{ t('auth.hide_password') }}" hidden>
        <span class="eye-icon eye-icon-closed"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg></span>
        <span class="eye-icon eye-icon-open"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></span>
    </button>
</div>
@if ($errors->has($name))<p class="co-error" id="err-{{ $id }}" role="alert">{{ $errors->first($name) }}</p>@endif
