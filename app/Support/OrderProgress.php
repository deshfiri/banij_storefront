<?php

namespace App\Support;

/**
 * Where an order stands, as the steps a customer follows.
 *
 * Banij's own steps when Banij sends them (its `tracking`, D50) — the same
 * seven everybody sees, staff and Partners alike:
 *
 *   Pending → Confirmed → Processing → Packed → Shipped → Out for delivery → Delivered
 *
 * with an exception (on hold, cancelled, delivery failed, partly delivered,
 * returned, exchange asked for or done) shown above them. From a Banij that
 * does not send them yet, the eleven steps worked out here from the order's
 * own, courier and delivery statuses, as before. Nothing here is stored.
 */
final class OrderProgress
{
    /** Banij's steps (D50), in order. */
    public const STEPS = ['pending', 'confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered'];

    /** The eleven steps worked out for a Banij that does not send its own. */
    public const LEGACY_STEPS = ['pending', 'confirmed', 'processing', 'packing', 'packed', 'dispatched', 'courier_booked', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered'];

    /** Banij's exception → the state this page shows for it. */
    private const EXCEPTIONS = [
        'on_hold' => 'on_hold', 'cancelled' => 'cancelled', 'delivery_failed' => 'failed',
        'partially_delivered' => 'partially_delivered', 'returned' => 'returned',
        'exchange_requested' => 'exchange_requested', 'exchanged' => 'exchanged',
    ];

    /** The order's own status → step (the ERP's StoreOrderStep). */
    private const BY_STATUS = [
        'draft' => 0, 'new' => 0, 'pending_confirmation' => 0, 'customer_verification_pending' => 0, 'payment_pending' => 0,
        'confirmed' => 1, 'paid' => 1,
        'processing' => 2, 'stock_reserved' => 2, 'ready_for_fulfillment' => 2, 'picking' => 2,
        'packing' => 3,
        'ready_for_pickup' => 4,
        'courier_assigned' => 5, 'shipped' => 5, 'in_transit' => 8, 'delivery_failed' => 5,
        'delivered' => 10, 'completed' => 10,
    ];

    /** Fulfilment status → step (how far packing has got). */
    private const BY_FULFILMENT = ['processing' => 2, 'picking' => 2, 'packing' => 3, 'ready_for_dispatch' => 4, 'fulfilled' => 4];

    /** Courier status → step (only once dispatched). */
    private const BY_COURIER = ['assigned' => 6, 'pickup_requested' => 6, 'picked_up' => 7, 'in_transit' => 8, 'delivered' => 10];

    /** Delivery status → step (only once dispatched). */
    private const BY_DELIVERY = ['courier_assigned' => 6, 'shipped' => 7, 'in_transit' => 8, 'out_for_delivery' => 9, 'delivered' => 10];

    /** States that take an order off the road. */
    private const STOPPED = [
        'cancelled' => 'cancelled', 'on_hold' => 'on_hold', 'delivery_failed' => 'failed',
        'return_requested' => 'returned', 'return_approved' => 'returned', 'returning' => 'returned',
        'returned' => 'returned', 'refund_pending' => 'returned', 'partially_refunded' => 'returned', 'refunded' => 'returned',
    ];

    /**
     * @param  array<string, mixed>  $order  the ERP's order payload
     * @return array{steps: list<string>, current: int, state: string, locked_from: int}
     *                                                                                   state: 'active', 'done', or why it stopped ('cancelled', 'on_hold', 'failed', 'returned', 'partially_delivered', 'exchange_requested', 'exchanged');
     *                                                                                   locked_from: the step from which the customer can no longer cancel
     */
    public static function for(array $order): array
    {
        return self::fromBanij($order) ?? self::worked($order);
    }

    /**
     * Banij's own steps, when it sends them.
     *
     * @param  array<string, mixed>  $order
     * @return array{steps: list<string>, current: int, state: string, locked_from: int}|null
     */
    private static function fromBanij(array $order): ?array
    {
        $tracking = is_array($order['tracking'] ?? null) ? $order['tracking'] : null;
        $sent = is_array($tracking['steps'] ?? null) ? array_values(array_filter($tracking['steps'], 'is_array')) : [];
        $keys = array_map(static fn (array $step): string => (string) ($step['key'] ?? ''), $sent);

        // Only the steps this page knows how to draw; anything else, the old way.
        if ($keys !== self::STEPS) {
            return null;
        }

        $current = 0;

        foreach ($sent as $index => $step) {
            if (in_array($step['state'] ?? null, ['done', 'current'], true)) {
                $current = $index;
            }
        }

        $exception = is_array($tracking['exception'] ?? null) ? (string) ($tracking['exception']['key'] ?? '') : '';
        $delivered = ($sent[count($sent) - 1]['state'] ?? null) === 'done';

        return [
            'steps' => self::STEPS,
            'current' => $current,
            'state' => self::EXCEPTIONS[$exception] ?? ($exception !== '' ? 'on_hold' : ($delivered ? 'done' : 'active')),
            'locked_from' => (int) array_search('shipped', self::STEPS, true),
        ];
    }

    /**
     * The eleven steps, worked out from the order's statuses.
     *
     * @param  array<string, mixed>  $order
     * @return array{steps: list<string>, current: int, state: string, locked_from: int}
     */
    private static function worked(array $order): array
    {
        $status = (string) ($order['status'] ?? '');
        $current = self::BY_STATUS[$status] ?? 0;
        $current = max($current, self::BY_FULFILMENT[(string) ($order['fulfillment_status'] ?? '')] ?? 0);

        // The courier and delivery steps only count once the order has left the warehouse.
        if ($current >= 5 || in_array($status, ['shipped', 'in_transit', 'delivered', 'completed'], true)) {
            $current = max(
                $current,
                self::BY_COURIER[(string) ($order['courier_status'] ?? '')] ?? 0,
                self::BY_DELIVERY[(string) ($order['delivery_status'] ?? '')] ?? 0,
            );
        }

        $state = self::STOPPED[$status] ?? (self::STOPPED[(string) ($order['delivery_status'] ?? '')] ?? ($current === 10 ? 'done' : 'active'));

        // Cancelled before dispatch after being paid: Banij sends it to a refund.
        if ($state === 'returned' && is_string($order['cancelled_at'] ?? null) && $order['cancelled_at'] !== '' && $current < 5) {
            $state = 'cancelled';
        }

        // A returned or refunded order had been delivered.
        if ($state === 'returned') {
            $current = 10;
        }

        return ['steps' => self::LEGACY_STEPS, 'current' => $current, 'state' => $state, 'locked_from' => (int) array_search('dispatched', self::LEGACY_STEPS, true)];
    }
}
