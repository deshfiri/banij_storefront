<?php

namespace App\Services;

use App\Erp\Client;
use App\Erp\ErpException;
use App\Erp\Signature;
use App\Models\Checkout;
use App\Models\Order;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * From a basket to an order the ERP has accepted (contract §6.0, §6.1).
 *
 * The storefront decides nothing about money. A *quote* asks the ERP what the
 * cart costs; the order is then submitted with exactly those figures as the
 * storefront's claim, and the ERP prices it again and refuses any difference
 * with `price_mismatch` (§6.1.1). When that happens the customer is shown the
 * revised total and must confirm it again, under a **new** idempotency key — a
 * price is never silently accepted on their behalf.
 */
final class Checkouts
{
    public function __construct(private readonly Client $erp, private readonly Orders $orders) {}

    /**
     * Start a checkout from the basket and the details given.
     *
     * @param  array<string, string>  $data  validated by CheckoutDetailsRequest
     *
     * @throws DomainException when the basket is empty
     */
    public function create(Basket $basket, array $data, ?string $token = null, ?array $quote = null): Checkout
    {
        $items = array_map(static fn (array $line): array => [
            'sku' => $line['sku'],
            'quantity' => $line['quantity'],
            'name' => $line['name'],
            'variant' => $line['variant'],
            'image' => $line['image'],
            'slug' => $line['slug'],
        ], $basket->items());

        if ($items === []) {
            throw new DomainException('empty_cart');
        }

        $shipping = [
            'line1' => $data['line1'],
            'line2' => $data['line2'] !== '' ? $data['line2'] : null,
            'city' => $data['city'],
            'district' => $data['district'] !== '' ? $data['district'] : null,
            'postcode' => $data['postcode'] !== '' ? $data['postcode'] : null,
            'country' => 'BD',
        ];

        if ($data['area_id'] !== '') {
            $shipping['area_id'] = $data['area_id'];
        }

        $attributes = [
            'cart_id' => $basket->id(),
            'idempotency_key' => Signature::nonce(),
            'status' => Checkout::DRAFT,
            // `account` is the signed-in customer's own id on this storefront, when there is one.
            'customer_json' => ['name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'] !== '' ? $data['email'] : null, 'account' => auth()->id()],
            'shipping_json' => $shipping,
            'items_json' => $items,
            'payment_method' => $data['payment_method'],
            'gateway' => ($data['gateway'] ?? '') !== '' ? $data['gateway'] : null,
            'customer_note' => $data['note'] !== '' ? $data['note'] : null,
            'coupon_code' => $quote['coupon']['code'] ?? null,
            'quote_json' => $quote,
        ];
        $token ??= bin2hex(random_bytes(20));

        // A counter alone would repeat itself if this database were ever restored
        // from a backup, and the ERP refuses a reference it has already seen. A
        // short random tail makes a restored counter harmless.
        return DB::transaction(function () use ($token, $attributes): Checkout {
            $checkout = Checkout::query()->createOrFirst(['token' => $token], $attributes);

            if ($checkout->wasRecentlyCreated) {
                $checkout->update(['reference' => sprintf('SF-%s-%06d-%s', gmdate('Y'), $checkout->id, strtoupper(bin2hex(random_bytes(2))))]);
            }

            return $checkout;
        }, attempts: 3);
    }

    public function find(string $token): ?Checkout
    {
        if (preg_match('/^[0-9a-f]{40}$/', $token) !== 1) {
            return null;
        }

        return Checkout::query()->where('token', $token)->first();
    }

    /**
     * Ask the ERP what this cart costs now, and keep the answer.
     *
     * @return array<string, mixed> the normalised quote
     *
     * @throws ErpException
     */
    public function quote(Checkout $checkout): array
    {
        $shipping = $checkout->shipping_json;

        $response = $this->erp->post('/checkout/quote', [
            'items' => array_map(static fn (array $line): array => ['sku' => $line['sku'], 'quantity' => (int) $line['quantity']], $checkout->items_json),
            'payment_method' => $checkout->payment_method,
            'delivery' => ['area_id' => $shipping['area_id'] ?? null],
        ] + self::couponBody((string) $checkout->coupon_code, (string) ($checkout->customer_json['phone'] ?? '')));

        $quote = self::normaliseQuote(is_array($response['data'] ?? null) ? $response['data'] : []);

        $checkout->update(['quote_json' => $quote]);

        return $quote;
    }

    /**
     * Submit the order with the figures the customer was shown.
     *
     * @return array{outcome: 'placed', order: array<string, mixed>, local: Order}|array{outcome: 'repriced', quote: array<string, mixed>}
     *
     * @throws ErpException any refusal other than a price change
     * @throws DomainException `not_quoted` or `already_placing`
     */
    /**
     * @param  array<string, mixed>  $tracking  the visit behind the order (consent, click ids, cookies), for its conversions
     * @param  array<string, string>  $client  where the order comes from, for Banij's fraud protection
     */
    public function place(Checkout $checkout, ?string $returnUrl, array $tracking = [], array $client = []): array
    {
        $quote = $checkout->quote_json;

        if (! is_array($quote) || ($quote['items'] ?? []) === []) {
            throw new DomainException('not_quoted');
        }

        // A request that died mid-placement must not wedge the checkout for
        // ever: a claim older than two minutes is taken as abandoned and may be
        // retried under the same key, which the ERP answers idempotently.
        $claimed = Checkout::query()
            ->whereKey($checkout->id)
            ->where('idempotency_key', $checkout->idempotency_key)
            ->where(fn ($query) => $query
                ->where('status', Checkout::DRAFT)
                ->orWhere(fn ($query) => $query->where('status', Checkout::PLACING)->where('updated_at', '<', now()->subSeconds(120))))
            ->update(['status' => Checkout::PLACING, 'updated_at' => now()]);

        if ($claimed === 0) {
            throw new DomainException('already_placing');
        }

        // The claim was a bare UPDATE; reload so later saves see the status it set.
        $checkout->refresh();

        try {
            $body = self::orderBody($checkout, $quote, self::returnUrlFor($returnUrl, (string) $checkout->reference));

            if ($tracking !== []) {
                $body['tracking'] = $tracking;
            }

            if ($client !== []) {
                $body['client'] = $client;
            }

            $response = $this->erp->post('/orders', $body, $checkout->idempotency_key);
        } catch (ErpException $exception) {
            // Back to a draft either way: a price change is reconfirmed under a
            // new key, and a refusal or an outage is retried under the same one
            // (so an order the ERP did take is never taken twice).
            if ($exception->is('price_mismatch')) {
                $revised = self::fromAuthoritative($exception->details, (string) ($quote['currency'] ?? 'BDT'), $quote);

                $checkout->forceFill([
                    'status' => Checkout::DRAFT,
                    'idempotency_key' => Signature::nonce(),
                    'quote_json' => $revised,
                ])->save();

                return ['outcome' => 'repriced', 'quote' => $revised];
            }

            $checkout->forceFill(['status' => Checkout::DRAFT])->save();

            throw $exception;
        }

        $order = is_array($response['data'] ?? null) ? $response['data'] : $response;

        return DB::transaction(function () use ($checkout, $order): array {
            $local = $this->orders->remember($order, $checkout);
            $checkout->forceFill(['status' => Checkout::PLACED, 'placed_order_id' => $local->public_id])->save();

            return ['outcome' => 'placed', 'order' => $order, 'local' => $local];
        }, attempts: 3);
    }

    /**
     * Whether a return URL is one the ERP will accept: https, standard port.
     * Anything else is not sent, and the customer lands on the shop's home.
     */
    public static function returnUrl(): ?string
    {
        $base = rtrim((string) config('app.url'), '/');

        return str_starts_with($base, 'https://') ? $base.'/payment/return' : null;
    }

    /**
     * The return address for one checkout: the shop's, carrying an opaque,
     * signed reference to the checkout. A customer who finishes paying in
     * another browser — a bank app's, or on another of the shop's addresses —
     * comes back without this session, and the reference is how the shop
     * still knows the order is theirs. It names no person and no amount.
     */
    public static function returnUrlFor(?string $base, string $reference): ?string
    {
        if ($base === null) {
            return null;
        }

        return $base.'?'.http_build_query(['r' => $reference, 's' => self::returnSignature($reference)]);
    }

    public static function returnSignature(string $reference): string
    {
        return substr(hash_hmac('sha256', 'payment-return|'.$reference, (string) config('app.key')), 0, 32);
    }

    public static function prune(int $draftDays = 14): int
    {
        return Checkout::query()
            ->where('status', '!=', Checkout::PLACED)
            ->where('updated_at', '<', now()->subDays($draftDays))
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $quote
     * @return array<string, mixed>
     */
    private static function orderBody(Checkout $checkout, array $quote, ?string $returnUrl): array
    {
        $customer = $checkout->customer_json;
        $currency = (string) ($quote['currency'] ?? 'BDT');

        $payment = ['method' => $checkout->payment_method];

        if ($returnUrl !== null && $payment['method'] === 'online') {
            $payment['return_url'] = $returnUrl;
        }

        if ($payment['method'] === 'online' && is_string($checkout->gateway) && $checkout->gateway !== '') {
            $payment['gateway'] = $checkout->gateway;
        }

        $buyer = [
            'name' => (string) $customer['name'],
            'phone' => (string) $customer['phone'],
            'email' => $customer['email'] ?? null,
            'is_guest' => true,
        ];

        // An order placed while signed in is the account's, in the ERP too.
        if (isset($customer['account']) && is_numeric($customer['account'])) {
            $buyer['is_guest'] = false;
            $buyer['storefront_customer_reference'] = 'sf-customer-'.(int) $customer['account'];
        }

        return [
            'storefront_order_reference' => (string) $checkout->reference,
            'placed_at' => gmdate('c'),
            'customer' => $buyer,
            'shipping_address' => $checkout->shipping_json,
            'items' => array_map(static fn (array $line): array => [
                'sku' => (string) $line['sku'],
                'quantity' => (int) $line['quantity'],
                'unit_price' => self::claim($line['unit_price'] ?? null, $currency),
            ], (array) $quote['items']),
            'totals' => [
                'subtotal' => self::claim($quote['subtotal'] ?? null, $currency),
                'discount' => self::claim($quote['discount'] ?? null, $currency),
                'shipping' => self::claim($quote['shipping'] ?? null, $currency),
                'tax' => self::claim($quote['tax'] ?? null, $currency),
                'grand_total' => self::claim($quote['grand_total'] ?? null, $currency),
            ],
            'payment' => $payment,
            'coupon_code' => $checkout->coupon_code,
            'customer_note' => $checkout->customer_note,
        ];
    }

    /**
     * Forget a coupon the ERP no longer takes, and price the order without it.
     * The customer sees the new total and confirms it, under a new key.
     *
     * @throws ErpException
     */
    public function withoutCoupon(Checkout $checkout): void
    {
        $checkout->forceFill(['coupon_code' => null, 'idempotency_key' => Signature::nonce(), 'quote_json' => null])->save();

        $checkout->update(['quote_json' => ['repriced' => true] + $this->quote($checkout)]);
    }

    /**
     * What a quote says about a coupon: nothing at all without one.
     *
     * @return array{coupon_code?: string, customer_mobile?: string}
     */
    public static function couponBody(string $coupon, string $mobile): array
    {
        return $coupon === '' ? [] : array_filter(['coupon_code' => $coupon, 'customer_mobile' => mb_substr(trim($mobile), 0, 32)]);
    }

    /**
     * A money claim in the one shape the contract wants for anything new:
     * `{amount, currency}` — flat Taka, never `minor_units`.
     *
     * @return array{amount: string, currency: string}
     */
    private static function claim(mixed $money, string $currency): array
    {
        $amount = is_array($money) ? (string) ($money['amount'] ?? '0') : '0';

        return ['amount' => $amount, 'currency' => is_array($money) && is_string($money['currency'] ?? null) ? $money['currency'] : $currency];
    }

    /**
     * How the ERP priced delivery (D37): Inside or Outside Dhaka by the chosen
     * area's district, or that an area is still needed. Never worked out here.
     *
     * @return array{status: string, area: string|null, is_free: bool}
     */
    public static function normaliseDelivery(mixed $delivery): array
    {
        $delivery = is_array($delivery) ? $delivery : [];
        $area = is_array($delivery['area'] ?? null) ? ($delivery['area']['code'] ?? null) : null;
        // What a heavy order adds, when it adds anything; an older Banij does not say.
        $weight = is_array($delivery['weight'] ?? null) && is_array($delivery['weight']['charge'] ?? null) ? $delivery['weight'] : null;

        return [
            'status' => ($delivery['status'] ?? null) === 'priced' ? 'priced' : 'address_required',
            'area' => in_array($area, ['inside_dhaka', 'sub_dhaka', 'outside_dhaka'], true) ? $area : null,
            'is_free' => (bool) ($delivery['is_free'] ?? false),
            'weight' => $weight === null ? null : [
                'kg' => self::kilograms((int) ($weight['grams'] ?? 0)),
                'charge' => ['amount' => (string) ($weight['charge']['amount'] ?? '0.00'), 'currency' => (string) ($weight['charge']['currency'] ?? 'BDT'), 'formatted' => is_string($weight['charge']['formatted'] ?? null) ? $weight['charge']['formatted'] : null],
            ],
        ];
    }

    /** Whole grams as kilograms: 2600 is "2.6". */
    private static function kilograms(int $grams): string
    {
        return rtrim(rtrim(sprintf('%d.%03d', intdiv(max(0, $grams), 1000), max(0, $grams) % 1000), '0'), '.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normaliseQuote(array $data): array
    {
        $money = static fn (mixed $value): ?array => is_array($value) && isset($value['amount'])
            ? ['amount' => (string) $value['amount'], 'currency' => (string) ($value['currency'] ?? 'BDT'), 'formatted' => is_string($value['formatted'] ?? null) ? $value['formatted'] : null]
            : null;

        $items = [];

        foreach (is_array($data['items'] ?? null) ? $data['items'] : [] as $line) {
            if (! is_array($line)) {
                continue;
            }

            $availability = is_array($line['availability'] ?? null) ? $line['availability'] : [];

            $items[] = [
                'sku' => (string) ($line['sku'] ?? ''),
                'quantity' => (int) ($line['quantity'] ?? 0),
                'unit_price' => $money($line['unit_price'] ?? null),
                'line_total' => $money($line['line_total'] ?? null),
                // Before any discount; an older Banij does not say.
                'line_subtotal' => $money($line['line_subtotal'] ?? null),
                'in_stock' => (bool) ($availability['in_stock'] ?? true),
                'reservable' => (bool) ($availability['reservable'] ?? true),
            ];
        }

        $coupon = is_array($data['coupon'] ?? null) && is_string($data['coupon']['code'] ?? null) ? $data['coupon'] : null;
        $payment = is_array($data['payment'] ?? null) ? $data['payment'] : [];
        $cod = is_array($payment['cod'] ?? null) ? $payment['cod'] : [];

        return [
            'currency' => (string) ($data['currency'] ?? 'BDT'),
            'items' => $items,
            'subtotal' => $money($data['subtotal'] ?? null),
            'discount' => $money($data['discount'] ?? null),
            'coupon' => $coupon === null ? null : ['code' => $coupon['code']],
            'shipping' => $money($data['shipping'] ?? null),
            'tax' => $money($data['tax'] ?? null),
            'tax_included' => $money($data['tax_included'] ?? null),
            'grand_total' => $money($data['grand_total'] ?? null),
            'delivery' => self::normaliseDelivery($data['delivery'] ?? null),
            'cod_eligible' => (bool) ($cod['eligible'] ?? true),
            'cod_maximum' => $money($cod['maximum'] ?? null),
            'quoted_at' => is_string($data['quoted_at'] ?? null) ? $data['quoted_at'] : gmdate('c'),
            'valid_until' => is_string($data['valid_until'] ?? null) ? $data['valid_until'] : null,
        ];
    }

    /**
     * The figures a `price_mismatch` error carries, as a quote.
     *
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $previous
     * @return array<string, mixed>
     */
    private static function fromAuthoritative(array $details, string $currency, array $previous): array
    {
        $authoritative = is_array($details['authoritative'] ?? null) ? $details['authoritative'] : [];
        $quote = self::normaliseQuote(['currency' => $currency] + $authoritative);

        // What the revision does not carry (the COD terms, availability, the coupon) is kept.
        foreach (['cod_eligible', 'cod_maximum', 'tax_included', 'coupon'] as $keep) {
            if ($quote[$keep] === null || $quote[$keep] === true) {
                $quote[$keep] = $previous[$keep] ?? $quote[$keep];
            }
        }

        $quote['repriced'] = true;

        return $quote;
    }
}
