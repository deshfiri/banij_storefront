<?php

use App\Support\OrderProgress;

it('places an order on the eleven steps from what the ERP sends', function (array $order, string $step, string $state) {
    $progress = OrderProgress::for($order);

    expect($progress['steps'][$progress['current']])->toBe($step)->and($progress['state'])->toBe($state);
})->with([
    'new' => [['status' => 'new'], 'pending', 'active'],
    'awaiting the COD code' => [['status' => 'customer_verification_pending'], 'pending', 'active'],
    'paid' => [['status' => 'paid'], 'confirmed', 'active'],
    'picking' => [['status' => 'picking'], 'processing', 'active'],
    'packing' => [['status' => 'packing'], 'packing', 'active'],
    'packed, waiting for the courier' => [['status' => 'ready_for_pickup'], 'packed', 'active'],
    'packed by fulfilment' => [['status' => 'processing', 'fulfillment_status' => 'ready_for_dispatch'], 'packed', 'active'],
    'handed over' => [['status' => 'shipped', 'courier_status' => 'unassigned', 'delivery_status' => 'not_shipped'], 'dispatched', 'active'],
    'courier booked' => [['status' => 'courier_assigned', 'courier_status' => 'assigned'], 'courier_booked', 'active'],
    'picked up' => [['status' => 'shipped', 'courier_status' => 'picked_up'], 'picked_up', 'active'],
    'in transit' => [['status' => 'in_transit', 'courier_status' => 'in_transit'], 'in_transit', 'active'],
    'out for delivery' => [['status' => 'in_transit', 'delivery_status' => 'out_for_delivery'], 'out_for_delivery', 'active'],
    'delivered' => [['status' => 'delivered'], 'delivered', 'done'],
    'completed' => [['status' => 'completed'], 'delivered', 'done'],
    'cancelled early' => [['status' => 'cancelled'], 'pending', 'cancelled'],
    'on hold' => [['status' => 'on_hold'], 'pending', 'on_hold'],
    'a failed attempt' => [['status' => 'delivery_failed', 'delivery_status' => 'failed_delivery'], 'dispatched', 'failed'],
    'returned' => [['status' => 'returned'], 'delivered', 'returned'],
]);

it('ignores courier news before the order has left the warehouse', function () {
    $progress = OrderProgress::for(['status' => 'packing', 'courier_status' => 'picked_up', 'delivery_status' => 'out_for_delivery']);

    expect($progress['steps'][$progress['current']])->toBe('packing');
});
