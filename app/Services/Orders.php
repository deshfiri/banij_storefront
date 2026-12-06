<?php

namespace App\Services;

use App\Erp\Client;
use App\Erp\ErpException;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\Order;

/**
 * Orders as this storefront keeps and reads them.
 *
 * The local row exists so a customer can find their order again and so access
 * can be checked without asking the ERP. What an order *is* — its status, its
 * payment, its timeline — is always read back from the ERP, which is the only
 * place that knows (contract §5.3).
 *
 * **Possessing a mobile number grants nothing** (§6.2). An order is reached
 * through its own unguessable access token, or through a lookup that needs the
 * order reference *and* the number it was placed with, rate-limited.
 */
final class Orders
{
    public function __construct(private readonly Client $erp) {}

    /**
     * Keep what the ERP said about an order just placed.
     *
     * @param  array<string, mixed>  $order  the ERP's order payload
     */
    public function remember(array $order, Checkout $checkout): Order
    {
        $publicId = (string) ($order['id'] ?? '');
        $customer = $checkout->customer_json;
        $total = is_array($order['totals']['grand_total'] ?? null) ? $order['totals']['grand_total'] : [];

        $existing = Order::query()->where('public_id', $publicId)->first();

        if ($existing !== null) {
            $existing->update([
                'status' => (string) ($order['status'] ?? 'unknown'),
                'grand_total' => (string) ($total['amount'] ?? '0'),
            ]);

            return $existing;
        }

        return Order::query()->create([
            'public_id' => $publicId,
            'reference' => (string) ($order['reference'] ?? ''),
            'storefront_order_reference' => (string) $checkout->reference,
            'access_token' => bin2hex(random_bytes(20)),
            'customer_name' => (string) $customer['name'],
            'customer_mobile' => self::mobile((string) $customer['phone']),
            'customer_email' => Customer::normaliseEmail(is_string($customer['email'] ?? null) ? $customer['email'] : null),
            'status' => (string) ($order['status'] ?? 'unknown'),
            'payment_method' => $checkout->payment_method,
            'grand_total' => (string) ($total['amount'] ?? '0'),
            'currency' => (string) ($total['currency'] ?? 'BDT'),
            'placed_at' => self::timestamp($order['placed_at'] ?? null),
            'customer_id' => isset($customer['account']) && is_numeric($customer['account']) ? (int) $customer['account'] : null,
        ]);
    }

    /**
     * Keep an order Banij listed as this account's (D53), so the signed-in owner
     * can open it here. A new row gets its own fresh access token; a row that
     * is already another account's is never handed over, and null says so —
     * that order is not shown.
     *
     * @param  array<string, mixed>  $order  the ERP's order payload, as `GET /orders/{id}` reads
     */
    public function adopt(array $order, Customer $customer): ?Order
    {
        $publicId = mb_substr((string) ($order['id'] ?? ''), 0, 40);

        if ($publicId === '') {
            return null;
        }

        $total = is_array($order['totals']['grand_total'] ?? null) ? $order['totals']['grand_total'] : [];
        $existing = Order::query()->where('public_id', $publicId)->first();

        if ($existing !== null) {
            if ($existing->customer_id !== null && (int) $existing->customer_id !== (int) $customer->id) {
                return null;
            }

            $existing->update([
                'status' => (string) ($order['status'] ?? $existing->status),
                'grand_total' => isset($total['amount']) ? (string) $total['amount'] : $existing->grand_total,
                'customer_id' => $customer->id,
            ]);

            return $existing;
        }

        $buyer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        $reference = mb_substr((string) ($order['storefront_order_reference'] ?? ''), 0, 64);

        // The storefront reference is unique here; one this shop does not hold names the Banij order instead.
        if ($reference === '' || Order::query()->where('storefront_order_reference', $reference)->exists()) {
            $reference = 'banij-'.$publicId;
        }

        return Order::query()->create([
            'public_id' => $publicId,
            'reference' => mb_substr((string) ($order['reference'] ?? $publicId), 0, 64),
            'storefront_order_reference' => $reference,
            'access_token' => bin2hex(random_bytes(20)),
            'customer_name' => mb_substr((string) ($buyer['name'] ?? $customer->name), 0, 160),
            'customer_mobile' => is_string($buyer['phone'] ?? null) ? self::mobile($buyer['phone']) : '',
            'customer_email' => Customer::normaliseEmail(is_string($buyer['email'] ?? null) ? mb_substr($buyer['email'], 0, 254) : null),
            'status' => (string) ($order['status'] ?? 'unknown'),
            'payment_method' => mb_substr((string) (is_array($order['payment'] ?? null) ? ($order['payment']['method'] ?? '') : ''), 0, 20),
            'grand_total' => (string) ($total['amount'] ?? '0'),
            'currency' => mb_substr((string) ($total['currency'] ?? 'BDT'), 0, 3),
            'placed_at' => self::timestamp($order['placed_at'] ?? null),
            'customer_id' => $customer->id,
        ]);
    }

    public function find(string $publicId): ?Order
    {
        return Order::query()->where('public_id', $publicId)->first();
    }

    /**
     * The order the visitor may see, or null: they hold its token, or placed it in this session.
     */
    public function authorised(string $publicId, ?string $token, ?string $sessionGrant): ?Order
    {
        $order = $this->find($publicId);

        if ($order === null) {
            return null;
        }

        $byToken = $token !== null && $token !== '' && hash_equals($order->access_token, $token);
        $bySession = $sessionGrant !== null && hash_equals($order->access_token, $sessionGrant);

        return $byToken || $bySession ? $order : null;
    }

    /**
     * Find an order by its reference and the mobile number it was placed with.
     *
     * A miss and a wrong number are indistinguishable.
     */
    public function lookup(string $reference, string $mobile): ?Order
    {
        $reference = trim($reference);
        $digits = self::digits($mobile);

        if ($reference === '' || strlen($digits) < 10) {
            return null;
        }

        $order = Order::query()
            ->where('reference', $reference)
            ->orWhere('storefront_order_reference', $reference)
            ->first();

        if ($order === null) {
            return null;
        }

        // The last ten digits are what identifies a Bangladeshi number whether
        // it was typed +8801…, 8801… or 01….
        $stored = substr($order->customer_mobile, -10);

        return hash_equals($stored, substr($digits, -10)) ? $order : null;
    }

    /**
     * The order as the ERP has it now; the local copy follows.
     *
     * @return array<string, mixed>|null null when the ERP does not know it
     *
     * @throws ErpException when the ERP cannot be asked
     */
    public function fetch(string $publicId): ?array
    {
        try {
            $response = $this->erp->get('/orders/'.rawurlencode($publicId));
        } catch (ErpException $exception) {
            if ($exception->status === 404) {
                return null;
            }

            throw $exception;
        }

        $order = is_array($response['data'] ?? null) ? $response['data'] : $response;

        if (isset($order['status']) && is_string($order['status'])) {
            $this->noteStatus($publicId, $order['status']);
        }

        return $order;
    }

    /**
     * An ERP status change arrived by webhook: the local copy follows.
     */
    public function noteStatus(string $publicId, string $status): void
    {
        Order::query()->where('public_id', $publicId)->update(['status' => $status, 'updated_at' => now()]);
    }

    /** A number as kept on an order: 01XXXXXXXXX, or its digits when it is not a Bangladeshi mobile. */
    public static function mobile(string $typed): string
    {
        $mobile = Customer::normaliseMobile($typed);

        return mb_substr($mobile !== '' ? $mobile : self::digits($typed), 0, 32);
    }

    public static function digits(string $mobile): string
    {
        return preg_replace('/\D/', '', $mobile) ?? '';
    }

    private static function timestamp(mixed $value): string
    {
        $time = is_string($value) ? strtotime($value) : false;

        return gmdate('Y-m-d H:i:s', $time === false ? time() : $time);
    }
}
