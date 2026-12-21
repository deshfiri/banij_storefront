<?php

namespace App\Http\Controllers;

use App\Erp\ErpException;
use App\Http\Requests\CheckoutDetailsRequest;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Services\BasketQuote;
use App\Services\Checkouts;
use App\Services\Coupons;
use App\Services\Orders;
use App\Services\Site;
use App\Support\Tracking;
use App\Support\Visitor;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly Checkouts $checkouts,
        private readonly Orders $orders,
        private readonly Site $site,
        private readonly BasketQuote $quotes,
    ) {}

    public function form(Request $request): View|RedirectResponse
    {
        $basket = CartController::basket($request);
        $pendingToken = request_string($request, 'confirm');
        $pending = $pendingToken === '' ? null : $this->checkouts->find($pendingToken);
        abort_if($pendingToken !== '' && ($pending === null || $pending->cart_id !== $basket->id()), 404);

        if ($pending?->status === Checkout::PLACED) {
            return $this->toOrder((string) $pending->placed_order_id);
        }

        if ($basket->isEmpty()) {
            flash_message('info', t('checkout.empty'));

            return redirect()->route('cart.show');
        }

        $site = $this->site->get(fresh: true);
        $items = $basket->items();

        if ($pending !== null && self::basketLines($items) !== self::basketLines($pending->items_json)) {
            flash_message('info', t('checkout.cart_changed'));

            return redirect()->route('checkout.form');
        }

        try {
            $quote = $pending === null
                ? $this->quotes->for($items)
                : ($pending->quote_json ?? $this->checkouts->quote($pending));
        } catch (ErpException $exception) {
            if (! $exception->isUnavailable() && ! $exception->is('product_unavailable') && ! $exception->is('website_not_accepting_orders')) {
                report($exception);
            }

            $quote = null;
        }

        $prices = array_column($quote['items'] ?? [], null, 'sku');

        // A signed-in customer starts from their details and a saved address (the
        // default, or the one they picked); anything typed and sent back wins.
        $customer = $request->user();
        $addresses = [];
        $prefill = [];

        if ($customer instanceof Customer) {
            $addresses = $customer->addresses()->orderByDesc('is_default')->orderByDesc('id')->get();
            // "new" = deliver somewhere else: start from an empty address.
            $chosen = $request->query('address') === 'new'
                ? null
                : ($addresses->firstWhere('id', (int) $request->query('address')) ?? $addresses->first());
            $prefill = ['name' => $customer->name, 'phone' => $customer->mobile, 'email' => (string) $customer->email];

            if ($chosen !== null) {
                $prefill = [
                    'name' => $chosen->name, 'phone' => $chosen->phone, 'email' => (string) $customer->email,
                    'line1' => $chosen->line1, 'line2' => (string) $chosen->line2, 'city' => $chosen->city,
                    'district' => (string) $chosen->district, 'postcode' => (string) $chosen->postcode,
                    'area_id' => (string) $chosen->area_id, 'area_path' => $chosen->area_path ?? [],
                ];
            }

            $prefill['address_id'] = $chosen?->id;
        }

        $edit = $this->checkouts->find(request_string($request, 'edit'));
        if ($edit !== null && $edit->cart_id === $basket->id() && $edit->status === Checkout::DRAFT) {
            $prefill = $edit->customer_json + $edit->shipping_json + [
                'payment_method' => $edit->payment_method, 'gateway' => $edit->gateway,
                'note' => $edit->customer_note, 'coupon_code' => $edit->coupon_code,
            ];
            $savedPath = (array) $request->session()->get('checkout_area_path', []);
            $prefill['area_path'] = ($savedPath['token'] ?? null) === $edit->token ? ($savedPath['path'] ?? []) : [];
        }

        $trackItems = Tracking::basketItems($items, $prices);

        if ($items !== [] && $pending === null) {
            app(Tracking::class)->push('begin_checkout', ['items' => $trackItems]);
        }

        return view('checkout.form', [
            'title' => t('checkout.title'),
            'trackItems' => $trackItems,
            'prefill' => $prefill,
            'addresses' => $addresses,
            'items' => $items,
            'quote' => $quote,
            'prices' => $prices,
            'methods' => (array) $site['payment_methods'],
            'gateways' => (array) $site['gateways'],
            'coupons' => (bool) $site['coupons'],
            'keepsUnfinished' => (bool) $site['unfinished_orders'],
            'pending' => $pending,
            'blocked' => $pending === null ? null : self::placementBlock($quote, $pending->payment_method, $items),
            'offer' => $pending === null || $quote === null
                ? ''
                : self::offer($quote, (string) ($pending->shipping_json['area_id'] ?? ''), $pending->payment_method),
        ]);
    }

    /** Render the ERP's figures for the selected area and sign the offer shown on checkout. */
    public function quote(Request $request): JsonResponse
    {
        $items = CartController::basket($request)->items();
        $areaId = request_string($request, 'area_id');
        $payment = request_string($request, 'payment_method');
        $methods = (array) $this->site->get()['payment_methods'];
        $payment = $payment === '' ? (string) ($methods[0] ?? 'online') : $payment;

        if ($items === []) {
            return $this->quoteAnswer(null, t('checkout.empty'), 422);
        }

        if ($areaId !== '' && preg_match('/^(area|division|district|upazila|union):[A-Za-z0-9-]{1,32}:[A-Za-z0-9]{1,32}$/', $areaId) !== 1) {
            return $this->quoteAnswer(null, t('delivery.invalid_area'), 422);
        }

        if ($methods !== [] && ! in_array($payment, $methods, true)) {
            return $this->quoteAnswer(null, t('checkout.error.payment_method'), 422);
        }

        // Only a division picked so far: no district yet, so no delivery
        // charge -- the goods are priced and the customer is asked for more.
        if (str_starts_with($areaId, 'division:')) {
            $areaId = '';
        }

        $coupon = Coupons::clean(request_string($request, 'coupon_code'));
        $area = $areaId === '' ? null : $areaId;
        $refused = null;

        try {
            try {
                $quote = $this->quotes->for($items, $area, $payment, $coupon, request_string($request, 'phone'));
            } catch (ErpException $exception) {
                if ($coupon === '' || ! $exception->is('coupon_not_applicable')) {
                    throw $exception;
                }

                // The code is not taken: say why, and price the cart without it.
                $refused = Coupons::refusal($exception);
                $quote = $this->quotes->for($items, $area, $payment);
            }
        } catch (ErpException $exception) {
            return $this->quoteAnswer(null, match (true) {
                $exception->is('delivery_address_required', 'validation_failed') => t('delivery.invalid_area'),
                $exception->is('website_not_accepting_orders') => t('delivery.not_configured'),
                $exception->isUnavailable() => t('cart.quote_unavailable'),
                default => t('cart.quote_failed'),
            }, $exception->is('delivery_address_required', 'validation_failed') ? 422 : 409);
        }

        $blocked = $areaId === '' ? null : self::placementBlock($quote, $payment, $items);

        return $this->quoteAnswer(
            $quote, $blocked === null ? null : t($blocked), 200,
            $areaId !== '' && $blocked === null ? self::offer($quote, $areaId, $payment) : null,
            $items, $refused,
        );
    }

    /**
     * @param  array<string, mixed>|null  $quote
     */
    private function quoteAnswer(?array $quote, ?string $message, int $status, ?string $offer = null, array $items = [], ?string $couponError = null): JsonResponse
    {
        return response()->json([
            'ready' => $offer !== null,
            'message' => $message,
            'offer' => $offer,
            'items_html' => $quote === null ? null : view('checkout.order-items', [
                'items' => $items, 'prices' => array_column($quote['items'], null, 'sku'),
            ])->render(),
            'totals_html' => $quote === null ? null : view('partials.quote-totals', ['quote' => $quote, 'variant' => 'checkout'])->render(),
            'note_html' => $quote === null ? null : trim(view('partials.delivery-note', ['quote' => $quote])->render()),
            'grand_total' => $quote === null || $quote['grand_total'] === null ? null : money($quote['grand_total']),
            'coupon' => $quote['coupon']['code'] ?? null,
            'coupon_saves' => isset($quote['coupon']['code']) ? money($quote['discount']) : null,
            'coupon_error' => $couponError,
        ], $status, ['Cache-Control' => 'no-store, private']);
    }

    public function submit(CheckoutDetailsRequest $request): RedirectResponse|Response
    {
        $basket = CartController::basket($request);
        $intent = request_string($request, 'checkout_intent');
        $token = preg_match('/^[0-9a-f]{40}$/', $intent) === 1
            ? substr(hash_hmac('sha256', $intent, $request->session()->token()), 0, 40)
            : null;

        if ($token !== null && ($previous = $this->checkouts->find($token)) !== null) {
            return $this->confirmOrPlace($request, $previous);
        }

        if ($basket->isEmpty()) {
            return redirect()->route('cart.show');
        }

        if (! $this->site->get()['accepting_orders']) {
            flash_message('error', t('cart.not_accepting'));

            return redirect()->route('cart.show');
        }

        $details = $request->details();

        try {
            $quote = $this->quotes->for($basket->items(), $details['area_id'], $details['payment_method'], $details['coupon_code'], $details['phone']);
            $shown = request_string($request, 'checkout_offer');
            if ($shown !== '' && ! hash_equals(self::offer($quote, $details['area_id'], $details['payment_method']), $shown)) {
                $quote['repriced'] = true;
            }
            $checkout = $this->checkouts->create($basket, $details, $token, $quote);
        } catch (ErpException $exception) {
            return $this->refuse($exception, $details + $request->only('area_path', 'checkout_intent'));
        } catch (DomainException) {
            return redirect()->route('cart.show');
        }

        // A customer's first delivery address is kept for next time.
        $customer = $request->user();

        if ($checkout->wasRecentlyCreated && $customer instanceof Customer && ! $customer->addresses()->exists()) {
            $customer->addresses()->create([
                'name' => $details['name'], 'phone' => $details['phone'], 'line1' => $details['line1'],
                'line2' => $details['line2'] !== '' ? $details['line2'] : null, 'city' => $details['city'],
                'district' => $details['district'] !== '' ? $details['district'] : null,
                'postcode' => $details['postcode'] !== '' ? $details['postcode'] : null, 'is_default' => true,
                'area_id' => $details['area_id'] !== '' ? $details['area_id'] : null,
                'area_path' => CustomerAddress::areaPath(request_string($request, 'area_path')),
            ]);
        }

        $request->session()->put('checkout_area_path', [
            'token' => $checkout->token,
            'path' => CustomerAddress::areaPath(request_string($request, 'area_path')),
        ]);

        return $this->confirmOrPlace($request, $checkout);
    }

    public function resume(Request $request, string $token): RedirectResponse
    {
        $checkout = $this->checkouts->find($token);
        abort_if($checkout === null || $checkout->cart_id !== CartController::basket($request)->id(), 404);

        return $this->confirmation($checkout);
    }

    public function place(Request $request, string $token): RedirectResponse
    {
        $checkout = $this->checkouts->find($token);

        abort_if($checkout === null, 404);

        return $this->confirmOrPlace($request, $checkout);
    }

    private function confirmOrPlace(Request $request, Checkout $checkout): RedirectResponse
    {
        $basket = CartController::basket($request);
        abort_unless($checkout->cart_id === $basket->id(), 404);

        if ($checkout->status === Checkout::PLACED) {
            return $this->toOrder((string) $checkout->placed_order_id);
        }

        if (self::basketLines($checkout->items_json) !== self::basketLines($basket->items())) {
            flash_message('info', t('checkout.cart_changed'));

            return redirect()->route('checkout.form');
        }

        $quote = $checkout->quote_json;
        $area = (string) ($checkout->shipping_json['area_id'] ?? '');
        if (self::placementBlock($quote, $checkout->payment_method, $checkout->items_json) !== null
            || ! hash_equals(self::offer($quote, $area, $checkout->payment_method), request_string($request, 'checkout_offer'))) {
            return $this->confirmation($checkout);
        }

        if (! $this->site->get()['accepting_orders']) {
            flash_message('error', t('cart.not_accepting'));

            return redirect()->route('cart.show');
        }

        try {
            $tracking = app(Tracking::class);
            $result = $this->checkouts->place($checkout, Checkouts::returnUrl(), $tracking->active() ? Tracking::context($request, route('checkout.form')) : [], Visitor::context($request));
        } catch (DomainException $exception) {
            flash_message('info', t($exception->getMessage() === 'already_placing' ? 'review.already_placing' : 'review.not_ready'));

            return $this->confirmation($checkout);
        } catch (ErpException $exception) {
            return $this->refuseAtPlacement($exception, $checkout);
        }

        // Prices moved: the customer sees the new total and confirms again, on a new key.
        if ($result['outcome'] === 'repriced') {
            flash_message('warning', t('review.repriced'));

            return $this->confirmation($checkout);
        }

        $order = $result['order'];
        $local = $result['local'];

        foreach (app(Tracking::class)->orderEvents($order, 'placed') as $event) {
            Tracking::flash($event['event'], $event);
        }

        // The basket is spent; this storefront keeps no copy of what was bought.
        if (self::basketLines($basket->items()) === self::basketLines($checkout->items_json)) {
            $basket->clear();
        }

        $grants = (array) session('orders', []);
        $grants[$local->public_id] = $local->access_token;
        session(['orders' => $grants]);

        $redirect = is_string($order['payment']['redirect_url'] ?? null) ? $order['payment']['redirect_url'] : null;

        // Straight to the gateway, but only to a real https address.
        if ($redirect !== null && str_starts_with($redirect, 'https://') && ($order['payment']['method'] ?? '') === 'online') {
            return redirect()->away($redirect);
        }

        return $this->toOrder($local->public_id);
    }

    private function confirmation(Checkout $checkout): RedirectResponse
    {
        return redirect()->route('checkout.form', ['confirm' => $checkout->token]);
    }

    private static function placementBlock(?array $quote, string $method, array $items): ?string
    {
        if ($quote === null || ($quote['grand_total'] ?? null) === null || ($quote['items'] ?? []) === []) {
            return 'checkout.price_unavailable';
        }

        foreach ($quote['items'] as $line) {
            if (! ($line['in_stock'] ?? true) || ! ($line['reservable'] ?? true)) {
                return 'error.insufficient_stock';
            }
        }

        if (self::basketLines($quote['items']) !== self::basketLines($items)) {
            return 'checkout.cart_changed';
        }

        return $method === 'cod' && ! ($quote['cod_eligible'] ?? true) ? 'review.cod_blocked' : null;
    }

    private static function basketLines(array $items): array
    {
        $lines = array_column($items, 'quantity', 'sku');
        ksort($lines);

        return $lines;
    }

    private static function offer(array $quote, string $area, string $method): string
    {
        $money = static fn (?array $value): ?array => $value === null ? null : [
            str_contains($value['amount'], '.') ? rtrim(rtrim($value['amount'], '0'), '.') : $value['amount'],
            $value['currency'],
        ];
        $totals = array_map(fn (string $key) => $money($quote[$key] ?? null), ['subtotal', 'shipping', 'discount', 'tax', 'tax_included', 'grand_total']);
        $lines = [];

        foreach ($quote['items'] as $line) {
            $lines[$line['sku']] = [(int) $line['quantity'], $money($line['unit_price']), $money($line['line_total'])];
        }
        ksort($lines);

        return hash_hmac('sha256', json_encode([$area, $method, $totals, $lines], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function toOrder(string $publicId): RedirectResponse
    {
        $order = $this->orders->find($publicId);

        return redirect()->route('orders.show', ['id' => $publicId] + ($order !== null ? ['t' => $order->access_token] : []));
    }

    /**
     * A refusal while checking details out: back to the cart or the form, in words.
     *
     * @param  array<string, string>  $data
     */
    private function refuse(ErpException $exception, array $data): RedirectResponse|Response
    {
        if ($exception->is('invalid_mobile_number')) {
            return $this->backToForm(['phone' => t('checkout.error.phone')], $data);
        }

        if ($exception->is('coupon_not_applicable')) {
            return $this->backToForm(['coupon_code' => Coupons::refusal($exception)], ['coupon_code' => ''] + $data);
        }

        if ($exception->isUnavailable()) {
            throw $exception;
        }

        if ($exception->is('payment_method_unavailable')) {
            return $this->backToPaymentChoice($exception, $data);
        }

        flash_message('error', t(self::messageKey($exception)));

        return redirect()->route('cart.show')->withInput($data);
    }

    /**
     * The ERP no longer offers what the customer chose: forget the stale options
     * and send them back to the form, which now shows what is actually available.
     *
     * @param  array<string, string>  $data
     */
    private function backToPaymentChoice(ErpException $exception, array $data = []): RedirectResponse
    {
        $this->site->get(fresh: true);
        flash_message('error', t(self::messageKey($exception)));

        return redirect()->route('checkout.form')->withInput($data);
    }

    /**
     * @param  array<string, string>  $errors
     * @param  array<string, string>  $data
     */
    private function backToForm(array $errors, array $data): RedirectResponse
    {
        return redirect()->route('checkout.form')->withInput($data)->withErrors($errors);
    }

    private function refuseAtPlacement(ErpException $exception, Checkout $checkout): RedirectResponse
    {
        if ($exception->isUnavailable()) {
            flash_message('error', t('review.try_again'));

            return $this->confirmation($checkout);
        }

        if ($exception->is('invalid_mobile_number')) {
            return redirect()->route('checkout.form', ['edit' => $checkout->token])
                ->withErrors(['phone' => t('checkout.error.phone')]);
        }

        // Ended or used up since the total was shown: the order is priced again
        // without it, and the customer confirms that total.
        if ($exception->is('coupon_not_applicable') && $checkout->coupon_code !== null) {
            flash_message('warning', Coupons::refusal($exception));

            try {
                $this->checkouts->withoutCoupon($checkout);
            } catch (ErpException) {
                return redirect()->route('checkout.form', ['edit' => $checkout->token]);
            }

            return $this->confirmation($checkout);
        }

        if ($exception->is('payment_method_unavailable')) {
            $this->site->get(fresh: true);
            flash_message('error', t(self::messageKey($exception)));

            return redirect()->route('checkout.form', ['edit' => $checkout->token]);
        }

        // Not taken by the shop's own rules: the customer keeps what they filled in.
        if (in_array($exception->errorCode, ['order_not_accepted', 'repeated_order', 'too_many_orders'], true)) {
            flash_message('error', t(self::messageKey($exception)));

            return redirect()->route('checkout.form', ['edit' => $checkout->token]);
        }

        flash_message('error', t(self::messageKey($exception)));

        return redirect()->route('cart.show');
    }

    /**
     * The customer-facing sentence for an ERP refusal code. The ERP's own
     * message is for logs: it is English and may name internals.
     */
    private static function messageKey(ErpException $exception): string
    {
        return match ($exception->errorCode) {
            'insufficient_stock' => 'error.insufficient_stock',
            'product_unavailable' => 'error.product_unavailable',
            'quantity_not_allowed' => 'error.quantity_not_allowed',
            'website_not_accepting_orders' => 'cart.not_accepting',
            'payment_method_unavailable' => 'error.payment_method_unavailable',
            'cod_not_available', 'cod_limit_exceeded' => 'error.cod_unavailable',
            'coupon_not_applicable' => 'error.coupon',
            'return_url_not_allowed' => 'error.return_url',
            'duplicate_storefront_order' => 'error.duplicate',
            'order_not_accepted' => 'error.order_not_accepted',
            'repeated_order' => 'error.repeated_order',
            'too_many_orders' => 'error.too_many_orders',
            default => 'error.generic',
        };
    }
}
