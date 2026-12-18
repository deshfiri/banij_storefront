<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Receiving the ERP's webhooks (contract §7).
 *
 * A webhook is a hint that something changed, not a source of truth (§7.5): all
 * it does here is drop what is cached about it, or note an order's newer
 * status, so the next read is fresh. That is why a lost, late or duplicated
 * delivery costs freshness and never correctness.
 *
 * **Answering never waits on Banij.** Since 1.5.0 nothing here asks Banij
 * anything back while Banij waits for the answer: an order's move carries its
 * status and time, and anything less marks the order to be read again by the
 * scheduled `storefront:refresh-orders`. A shop whose hosting is slow to reach
 * Banij therefore still answers every delivery at once.
 *
 * Verified in constant time against every secret in use (WebhookSecrets),
 * which this shop learns from Banij itself when a delivery does not verify;
 * rejected when older than five minutes, with the reason; deduplicated on the
 * delivery id.
 */
final class Webhooks
{
    public function __construct(private readonly ApiCache $cache, private readonly Orders $orders, private readonly WebhookSecrets $secrets) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function receive(string $rawBody, ?string $signature, ?string $timestamp, ?string $deliveryId, ?string $event): array
    {
        $refused = $this->refusal($rawBody, $signature, $timestamp);

        if ($refused !== null) {
            return ['status' => 401, 'body' => ['error' => 'invalid_signature', 'reason' => $refused]];
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return ['status' => 400, 'body' => ['error' => 'malformed']];
        }

        $deliveryId = $deliveryId !== null && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $deliveryId) === 1 ? $deliveryId : null;

        if ($deliveryId === null) {
            return ['status' => 400, 'body' => ['error' => 'missing_delivery_id']];
        }

        $event = is_string($payload['event'] ?? null) ? $payload['event'] : (string) $event;

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        /*
         * A repeat is acknowledged and not processed again, and a delivery
         * counts as received only once it has been applied: the two are one
         * transaction, so a delivery that could not be recorded fails and
         * Banij's retry is processed, not dropped as a duplicate.
         */
        $outcome = DB::transaction(function () use ($deliveryId, $event, $payload, $data): string {
            $fresh = DB::table('webhook_deliveries')->insertOrIgnore([
                'delivery_id' => $deliveryId,
                'event' => substr($event, 0, 64),
                'occurred_at' => self::time($payload['occurred_at'] ?? null),
                'received_at' => now()->utc()->toDateTimeString(),
            ]);

            if ($fresh === 0) {
                return 'duplicate';
            }

            $this->apply($event, $data);

            return 'ok';
        });

        return ['status' => 200, 'body' => ['status' => $outcome]];
    }

    public function verify(string $rawBody, ?string $signature, ?string $timestamp): bool
    {
        return $this->refusal($rawBody, $signature, $timestamp) === null;
    }

    /**
     * Why a delivery is refused, or null when it is genuine: `missing_signature`,
     * `stale_timestamp`, `no_secret` (none is known here, and Banij could not
     * say one), or `signature_mismatch`. Banij shows the reason to its staff.
     */
    public function refusal(string $rawBody, ?string $signature, ?string $timestamp): ?string
    {
        if ($signature === null || $timestamp === null || ! ctype_digit($timestamp)) {
            return 'missing_signature';
        }

        if (abs(time() - (int) $timestamp) > (int) config('storefront.webhook_tolerance_seconds')) {
            return 'stale_timestamp';
        }

        $given = strtolower(str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature);
        $signed = $timestamp.'.'.$rawBody;
        $known = $this->secrets->current();

        if (self::signedWithAny($signed, $given, $known)) {
            return null;
        }

        // Banij may have rotated, or this shop never held the right one: ask it.
        $learned = $this->secrets->learn();

        if ($learned !== [] && self::signedWithAny($signed, $given, $learned)) {
            return null;
        }

        return $known === [] && $learned === [] ? 'no_secret' : 'signature_mismatch';
    }

    /**
     * Every secret is tried whatever the first answered, so timing says
     * nothing about which one was nearly right.
     *
     * @param  list<string>  $secrets
     */
    private static function signedWithAny(string $signed, string $given, array $secrets): bool
    {
        $matched = false;

        foreach ($secrets as $secret) {
            if (hash_equals(hash_hmac('sha256', $signed, $secret), $given)) {
                $matched = true;
            }
        }

        return $matched;
    }

    public static function prune(int $days = 14): int
    {
        return DB::table('webhook_deliveries')->where('received_at', '<', now()->subDays($days)->utc()->toDateTimeString())->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function apply(string $event, array $data): void
    {
        if (str_starts_with($event, 'product.') || str_starts_with($event, 'inventory.') || $event === 'category.updated') {
            // Lists and facets are cheap to refetch; one product entry is dropped by id and slug.
            $this->cache->forgetTag(Catalog::TAG);

            return;
        }

        if (str_starts_with($event, 'website.')) {
            $this->cache->forgetTag(Site::TAG);
            // Delivery zones and areas are announced the same way.
            $this->cache->forgetTag(ApiCache::AREAS);
            $this->cache->forgetTag(Catalog::TAG);

            return;
        }

        /*
         * An order's or a payment's move. An order's own event carries its
         * status and when it changed: that is kept when it is newer than what
         * this shop holds, so a late retry cannot set an order back. Anything
         * else (a payment, or a move without a time) marks the order to be read
         * from Banij shortly. Nothing here asks Banij while it waits.
         */
        if (str_starts_with($event, 'order.') || str_starts_with($event, 'payment.')) {
            $order = is_array($data['order'] ?? null) ? $data['order'] : [];
            $id = is_string($order['id'] ?? null) ? $order['id'] : (is_string($data['order_id'] ?? null) ? $data['order_id'] : null);

            if ($id === null || preg_match('/^[0-9A-Za-z]{1,64}$/', $id) !== 1) {
                return;
            }

            $status = is_string($order['status'] ?? null) ? $order['status'] : null;
            $changedAt = is_string($order['updated_at'] ?? null) ? $order['updated_at'] : null;

            if (! str_starts_with($event, 'order.') || $status === null || ! $this->orders->follow($id, $status, $changedAt)) {
                $this->orders->markForRefresh($id);
            }

            return;
        }

        // Unknown events are tolerated: acknowledged and ignored (§8.2).
    }

    private static function time(mixed $value): ?string
    {
        $time = is_string($value) ? strtotime($value) : false;

        return $time === false ? null : gmdate('Y-m-d H:i:s', $time);
    }
}
