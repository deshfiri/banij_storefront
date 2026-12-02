<?php

use App\Support\OrderProgress;
use Tests\Support\FakeErp;

beforeEach(function () {
    $this->erp = FakeErp::shop();
    $this->order = storefrontRememberedOrder();
    $this->grant = ['orders' => [$this->order->public_id => $this->order->access_token]];
});

it('offers to cancel an order that is not yet dispatched', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody(['status' => 'packing'])]);

    expect(storefrontGet($this, '/order/01ORDER', $this->grant)->assertOk()->getContent())
        ->toContain('You can cancel until your order is dispatched.')
        ->toContain(route('orders.cancel', ['id' => '01ORDER']));
});

it('cancels it through the ERP', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody(['status' => 'confirmed'])])
        ->on('POST /orders/01ORDER/cancellation', fn () => [200, FakeErp::orderBody(['status' => 'cancelled'])]);

    storefrontPost($this, '/order/01ORDER/cancel', [], $this->grant);

    expect(storefrontFlashes())->toContain('Your order was cancelled.')
        ->and($this->erp->calls('POST', '/orders/01ORDER/cancellation'))->toHaveCount(1)
        ->and($this->order->fresh()->status)->toBe('cancelled');
});

it('does not offer or allow cancelling once dispatched', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody(['status' => 'shipped', 'courier_status' => 'picked_up'])]);

    expect(storefrontGet($this, '/order/01ORDER', $this->grant)->getContent())
        ->toContain('Your order has been dispatched, so it can no longer be cancelled.')
        ->not->toContain('You can cancel until your order is dispatched.');

    storefrontPost($this, '/order/01ORDER/cancel', [], $this->grant);

    expect(storefrontFlashes())->toContain('Your order has been dispatched, so it can no longer be cancelled.')
        ->and($this->erp->calls('POST', '/orders/01ORDER/cancellation'))->toBeEmpty();
});

it('asks the customer to contact the shop when the ERP will not cancel it', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody(['status' => 'confirmed'])])
        ->on('POST /orders/01ORDER/cancellation', fn () => [409, ['error' => ['code' => 'order_not_cancellable', 'message' => 'No']]]);

    storefrontPost($this, '/order/01ORDER/cancel', [], $this->grant);

    expect(storefrontFlashes())->toContain('We could not cancel this order online. Please contact us and we will cancel it for you.');
});

it('says the refund is on its way when a paid order is cancelled', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody(['status' => 'processing'])])
        ->on('POST /orders/01ORDER/cancellation', fn () => [200, FakeErp::orderBody(['status' => 'refund_pending', 'cancelled_at' => gmdate('c')])]);

    storefrontPost($this, '/order/01ORDER/cancel', [], $this->grant);

    expect(storefrontFlashes())->toContain('Your order was cancelled. As it was already paid, your refund is on its way.')
        ->and($this->order->fresh()->status)->toBe('refund_pending');
});

it('shows a paid order cancelled before dispatch as cancelled, not returned', function () {
    expect(OrderProgress::for(['status' => 'refund_pending', 'cancelled_at' => gmdate('c'), 'fulfillment_status' => 'processing'])['state'])->toBe('cancelled')
        ->and(OrderProgress::for(['status' => 'refund_pending', 'cancelled_at' => null, 'delivery_status' => 'delivered'])['state'])->toBe('returned');
});

it('lets the customer say why they are cancelling, and sends Banij only a reason from its list', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody(['status' => 'confirmed'])])
        ->on('POST /orders/01ORDER/cancellation', fn () => [200, FakeErp::orderBody(['status' => 'cancelled'])]);

    expect(storefrontGet($this, '/order/01ORDER', $this->grant)->getContent())
        ->toContain('name="reason"')
        ->toContain('Why are you cancelling? (optional)')
        ->toContain('value="found_better_price"');

    storefrontPost($this, '/order/01ORDER/cancel', ['reason' => 'found_better_price'], $this->grant);
    storefrontPost($this, '/order/01ORDER/cancel', ['reason' => '<script>'], $this->grant);
    storefrontPost($this, '/order/01ORDER/cancel', [], $this->grant);

    $bodies = array_map(fn (array $call) => $call['body'] ?? [], $this->erp->calls('POST', '/orders/01ORDER/cancellation'));

    expect($bodies)->toHaveCount(3)
        ->and($bodies[0])->toBe(['reason' => 'found_better_price'])
        ->and($bodies[1])->toBe([])
        ->and($bodies[2])->toBe([]);
});
