{{-- Why the customer is cancelling: optional, one of Banij's fixed reasons (sent with the cancellation). --}}
<label class="cancel-reason">
    <span class="sr-only">{{ t('order.cancel_reason_label') }}</span>
    <select name="reason" aria-label="{{ t('order.cancel_reason_label') }}">
        <option value="">{{ t('order.cancel_reason_choose') }}</option>
        @foreach (\App\Http\Controllers\OrderController::CANCEL_REASONS as $reason)
            <option value="{{ $reason }}">{{ t('order.cancel_reason.'.$reason) }}</option>
        @endforeach
    </select>
</label>
