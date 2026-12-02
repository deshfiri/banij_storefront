<?php

use Tests\Support\FakeErp;

/*
| Online payment through Banij's payment hub: the storefront sends the customer
| to the address Banij gives (its own /pay link, or a gateway's), and on the
| way back shows only what Banij says — never the browser's word for it.
*/

beforeEach(function () {
    $this->erp = FakeErp::shop();
    $this->order = storefrontRememberedOrder();
    $this->order->update(['payment_method' => 'online', 'status' => 'payment_pending']);
    $this->grant = ['orders' => [$this->order->public_id => $this->order->access_token]];
});

function pendingOnlineOrder(array $payment = []): array
{
    return FakeErp::orderBody(['status' => 'payment_pending', 'payment' => ['method' => 'online', 'status' => 'initiated', ...$payment]]);
}

it('follows the order while Banij confirms a payment the customer came back from', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, pendingOnlineOrder()]);

    $html = storefrontGet($this, '/order/01ORDER?payment=return', $this->grant)->assertOk()->getContent();

    expect($html)->toContain('data-order-poll="'.route('orders.status', ['id' => '01ORDER']).'"')
        ->toContain('data-order-status="payment_pending"')
        ->toContain('we are confirming your payment');
});

it('says a cancelled or failed payment charged nothing, and offers to pay again', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, pendingOnlineOrder()]);

    foreach (['cancel', 'fail'] as $outcome) {
        expect(storefrontGet($this, '/order/01ORDER?payment='.$outcome, $this->grant)->getContent())
            ->toContain('The payment was not completed, and nothing was charged.')
            ->toContain(route('orders.pay', ['id' => '01ORDER']))
            ->not->toContain('data-order-poll');
    }
});

it('says an expired payment link has expired', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, pendingOnlineOrder()]);

    expect(storefrontGet($this, '/order/01ORDER?payment=expired', $this->grant)->getContent())
        ->toContain('That payment link has expired.');
});

it('answers the order and payment status to the visitor it was granted to, from Banij, uncached', function () {
    $this->erp->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody(['status' => 'paid', 'payment' => ['method' => 'online', 'status' => 'paid']])]);

    storefrontGet($this, '/order/01ORDER/status', $this->grant)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['status' => 'paid', 'payment_status' => 'paid']);

    // Somebody else, without the grant: nothing.
    $this->flushSession();
    storefrontGet($this, '/order/01ORDER/status')->assertNotFound();
});

it('sends the customer to Banij\'s payment link when the order answers with one', function () {
    $this->erp->on('POST /orders/01ORDER/payment-session', fn () => [200, ['redirect_url' => 'https://banij.test/pay/opaque-token', 'payment_url' => 'https://banij.test/pay/opaque-token', 'payment_status' => 'pending', 'expires_in' => 900]]);

    storefrontPost($this, '/order/01ORDER/pay', [], $this->grant)->assertRedirect('https://banij.test/pay/opaque-token');
});

it('takes a payment webhook as a hint, leaving the order\'s status to the order\'s own event', function () {
    $body = json_encode([
        'event' => 'payment.confirmed',
        'occurred_at' => gmdate('c'),
        'website_id' => 'wsk_TEST',
        'data' => [
            'order_id' => '01ORDER', 'payment_id' => '01PAY', 'payment_method' => 'online', 'payment_status' => 'paid',
            'gateway' => 'sslcommerz', 'amount' => '5040.00', 'currency' => 'BDT',
            'order' => ['id' => '01ORDER', 'reference' => 'ORD-260901-ABCD', 'storefront_order_reference' => 'SF-2026-000001'],
        ],
    ]);
    [$raw, $headers] = storefrontSignedWebhook($body, delivery: '01HOOKPAY0001', event: 'payment.confirmed');

    $this->call('POST', '/webhooks/banij-api', [], [], [], $headers + ['CONTENT_TYPE' => 'application/json'], $raw)
        ->assertOk()->assertJsonPath('status', 'ok');
    expect($this->order->fresh()->status)->toBe('payment_pending');

    $moved = json_encode(['event' => 'order.status_changed', 'occurred_at' => gmdate('c'), 'website_id' => 'wsk_TEST', 'data' => ['order' => ['id' => '01ORDER', 'status' => 'paid']]]);
    [$raw, $headers] = storefrontSignedWebhook($moved, delivery: '01HOOKPAY0002', event: 'order.status_changed');
    $this->call('POST', '/webhooks/banij-api', [], [], [], $headers + ['CONTENT_TYPE' => 'application/json'], $raw)->assertOk();

    expect($this->order->fresh()->status)->toBe('paid');
});

it('ships the polling in the shop script, bounded, not inline', function () {
    expect(file_get_contents(public_path('assets/js/app.js')))->toContain('[data-order-poll]')->toContain('var MAX = 20;');
});
