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

/**
 * Banij's own `tracking` (D50): its seven steps, `$at` the step reached and
 * `$state` how it stands there, and the exception standing, if any.
 *
 * @return array<string, mixed>
 */
function banijTracking(int $at, string $state = 'current', ?string $exception = null): array
{
    $keys = ['pending', 'confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered'];

    return ['status' => 'whatever', 'tracking' => [
        'steps' => array_map(static fn (string $key, int $index) => ['key' => $key, 'label' => ucfirst($key), 'state' => $index < $at ? 'done' : ($index === $at ? $state : 'upcoming')], $keys, array_keys($keys)),
        'exception' => $exception === null ? null : ['key' => $exception, 'label' => ucfirst($exception), 'tone' => 'warning'],
    ]];
}

it('follows Banij\'s own seven steps when Banij sends them', function () {
    $progress = OrderProgress::for(banijTracking(3));

    expect($progress['steps'])->toBe(['pending', 'confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered'])
        ->and($progress['steps'][$progress['current']])->toBe('packed')
        ->and($progress['state'])->toBe('active')
        // Still cancellable while packed; not once shipped.
        ->and($progress['current'] < $progress['locked_from'])->toBeTrue()
        ->and(OrderProgress::for(banijTracking(4))['current'] >= $progress['locked_from'])->toBeTrue();
});

it('shows a delivered order done, and an exception Banij sends above the steps', function (array $order, string $step, string $state) {
    $progress = OrderProgress::for($order);

    expect($progress['steps'][$progress['current']])->toBe($step)->and($progress['state'])->toBe($state);
})->with([
    'delivered' => [banijTracking(6, 'done'), 'delivered', 'done'],
    'on hold while processing' => [banijTracking(2, 'done', 'on_hold'), 'processing', 'on_hold'],
    'cancelled before anything' => [banijTracking(0, 'done', 'cancelled'), 'pending', 'cancelled'],
    'a failed attempt' => [banijTracking(4, 'done', 'delivery_failed'), 'shipped', 'failed'],
    'returned' => [banijTracking(6, 'done', 'returned'), 'delivered', 'returned'],
    'exchange asked for' => [banijTracking(6, 'done', 'exchange_requested'), 'delivered', 'exchange_requested'],
]);

it('works the old steps out for a Banij that sends none of its own', function () {
    $progress = OrderProgress::for(['status' => 'packing']);

    expect($progress['steps'])->toBe(OrderProgress::LEGACY_STEPS)
        ->and($progress['steps'][$progress['current']])->toBe('packing');
});
