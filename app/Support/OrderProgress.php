<?php

namespace App\Support;

/**
 * Where an order stands, as the eleven steps a customer follows:
 *
 *   Pending → Confirmed → Processing → Packing → Packed → Dispatched →
 *   Courier booked → Picked up → In transit → Out for delivery → Delivered
 *
 * Read from the order the ERP sends, the way the ERP itself groups its statuses
 * into steps (StoreOrderStep): the order's own status for the steps up to
 * Dispatched, and its courier and delivery statuses for the steps after.
 * Nothing here is stored; it is worked out each time from the ERP's answer.
 */
final class OrderProgress
{
    public const STEPS = ['pending', 'confirmed', 'processing', 'packing', 'packed', 'dispatched', 'courier_booked', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered'];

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
     * @return array{steps: list<string>, current: int, state: string}
     *                                                                 state: 'active', 'done', or why it stopped ('cancelled', 'on_hold', 'failed', 'returned')
     */
    public static function for(array $order): array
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

        return ['steps' => self::STEPS, 'current' => $current, 'state' => $state];
    }
}
