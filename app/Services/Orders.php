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
                'grand_total' => (string) ($total['amount'] ?? '0'),
                ...self::newerStatus($existing, $order, 'unknown'),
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
            'erp_updated_at' => self::utc(is_string($order['updated_at'] ?? null) ? $order['updated_at'] : null),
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
                'grand_total' => isset($total['amount']) ? (string) $total['amount'] : $existing->grand_total,
                'customer_id' => $customer->id,
                ...self::newerStatus($existing, $order, $existing->status),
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
            'erp_updated_at' => self::utc(is_string($order['updated_at'] ?? null) ? $order['updated_at'] : null),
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
        $askedAt = now()->utc()->toDateTimeString();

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
            $this->noteRead($publicId, $order['status'], is_string($order['updated_at'] ?? null) ? $order['updated_at'] : null, $askedAt);
        }

        // The mark a webhook left is cleared, unless another arrived while Banij was asked
        // (the same second counts as "while": one extra read costs less than a missed change).
        Order::query()->where('public_id', $publicId)->where('refresh_due_at', '<', $askedAt)->update(['refresh_due_at' => null]);

        return $order;
    }

    /**
     * An ERP status change this shop made itself (a cancellation): the local copy follows.
     */
    public function noteStatus(string $publicId, string $status): void
    {
        // Read again shortly, so Banij's own time for the move is kept and a late webhook cannot undo it.
        Order::query()->where('public_id', $publicId)->update(['status' => $status, 'updated_at' => now(), 'refresh_due_at' => now()->utc()->toDateTimeString()]);
    }

    /**
     * An order's move as a webhook carried it. Kept when it is newer than what
     * is held, so deliveries arriving out of order cannot set an order back.
     *
     * @return bool true when the copy here is now at least that new; false when
     *              it cannot be told (no time, or the same second), and the order should be read again
     */
    public function follow(string $publicId, string $status, ?string $changedAt): bool
    {
        $at = self::utc($changedAt);

        if ($at === null) {
            return false;
        }

        $kept = Order::query()
            ->where('public_id', $publicId)
            ->where(fn ($query) => $query->whereNull('erp_updated_at')->orWhere('erp_updated_at', '<', $at))
            ->update(['status' => mb_substr($status, 0, 64), 'erp_updated_at' => $at, 'updated_at' => now()]);

        if ($kept > 0) {
            return true;
        }

        // Not kept: already newer here (nothing to do), the same second (read again), or not an order of this shop.
        $held = Order::query()->where('public_id', $publicId)->value('erp_updated_at');

        return $held === null || (string) $held > $at;
    }

    /** A webhook said the order changed without saying how: it is read from Banij shortly. */
    public function markForRefresh(string $publicId): void
    {
        Order::query()->where('public_id', $publicId)->update(['refresh_due_at' => now()->utc()->toDateTimeString()]);
    }

    /**
     * Read again the orders webhooks marked, a few at a time. Stops at the
     * first sign Banij cannot be reached, and tries again on the next run; an
     * order still unread after a day is left to its own page, which always
     * reads Banij.
     *
     * @return array{refreshed: int, left: int}
     */
    public function refreshDue(int $limit = 25): array
    {
        Order::query()
            ->whereNotNull('refresh_due_at')
            ->where('refresh_due_at', '<', now()->utc()->subDay()->toDateTimeString())
            ->update(['refresh_due_at' => null]);

        $due = Order::query()->whereNotNull('refresh_due_at')->orderBy('refresh_due_at')->limit($limit)->pluck('public_id');
        $refreshed = 0;

        foreach ($due as $publicId) {
            try {
                if ($this->fetch((string) $publicId) === null) {
                    // Banij does not know it: nothing more to read.
                    Order::query()->where('public_id', $publicId)->update(['refresh_due_at' => null]);
                }

                $refreshed++;
            } catch (ErpException $exception) {
                if ($exception->isUnavailable() || $exception->status === 0) {
                    break;
                }
            }
        }

        return ['refreshed' => $refreshed, 'left' => Order::query()->whereNotNull('refresh_due_at')->count()];
    }

    /**
     * What Banij answered when asked about an order: kept unless something newer is held.
     */
    private function noteRead(string $publicId, string $status, ?string $updatedAt, string $askedAt): void
    {
        $at = self::utc($updatedAt) ?? $askedAt;

        Order::query()
            ->where('public_id', $publicId)
            ->where(fn ($query) => $query->whereNull('erp_updated_at')->orWhere('erp_updated_at', '<=', $at))
            ->update(['status' => mb_substr($status, 0, 64), 'erp_updated_at' => $at, 'updated_at' => now()]);
    }

    /**
     * The status (and its time) Banij's answer gives an order already kept,
     * or nothing when what is kept is newer.
     *
     * @param  array<string, mixed>  $order
     * @return array{status?: string, erp_updated_at?: string}
     */
    private static function newerStatus(Order $existing, array $order, string $fallback): array
    {
        $at = self::utc(is_string($order['updated_at'] ?? null) ? $order['updated_at'] : null);
        $held = $existing->erp_updated_at === null ? null : (string) $existing->erp_updated_at;

        if ($at !== null && $held !== null && $at < $held) {
            return [];
        }

        return array_filter([
            'status' => mb_substr((string) ($order['status'] ?? $fallback), 0, 64),
            'erp_updated_at' => $at,
        ], fn ($value) => $value !== null);
    }

    private static function utc(?string $value): ?string
    {
        $time = is_string($value) && $value !== '' ? strtotime($value) : false;

        return $time === false ? null : gmdate('Y-m-d H:i:s', $time);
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
