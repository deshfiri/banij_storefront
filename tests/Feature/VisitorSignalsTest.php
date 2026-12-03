<?php

use App\Models\Checkout;
use App\Services\Basket;
use App\Support\Visitor;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeErp;

/*
| D47: where an order comes from is told to Banij with the order, and what its
| fraud protection refuses is said in words the customer understands.
*/

/**
 * @param  array<string, string>  $headers
 * @param  array<string, string>  $cookies
 */
function visitorPlaces(TestCase $test, array $headers = [], array $cookies = []): TestResponse
{
    $basket = storefrontBasket();
    $details = storefrontDetails();
    $live = $test->withSession(['_token' => 'tok'])->withCredentials()->withUnencryptedCookies([Basket::COOKIE => $basket])
        ->postJson('/checkout/quote', ['area_id' => $details['area_id'], 'payment_method' => 'cod'], ['X-CSRF-TOKEN' => 'tok']);

    return $test->withHeaders($headers + ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/130'])
        ->withSession(['_token' => 'tok'])
        ->withCookies($cookies)
        ->withUnencryptedCookies([Basket::COOKIE => $basket])
        ->post('/checkout', ['_token' => 'tok', 'checkout_intent' => str_repeat('a', 40), 'checkout_offer' => $live->json('offer')] + $details);
}

function visitorShop(?array $answer = null): FakeErp
{
    return FakeErp::shop()
        ->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2)]])
        ->on('POST /orders', fn () => $answer ?? [201, ['data' => FakeErp::orderBody(['payment' => ['method' => 'cod']])]]);
}

it('sends the address, the browser and a device code no script can read', function () {
    $erp = visitorShop();
    $response = visitorPlaces($this)->assertRedirect();

    $client = $erp->calls('POST', '/orders')[0]['body']['client'];
    $cookie = $response->getCookie(Visitor::DEVICE_COOKIE);

    expect($client['ip'])->toBe('127.0.0.1')
        ->and($client['user_agent'])->toContain('Android')
        ->and($client['device_id'])->toMatch('/^[A-Za-z0-9]{40}$/')
        ->and($cookie->getValue())->toBe($client['device_id'])
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax');
});

it('keeps the device code of a visitor who was here before, and replaces one that is not ours', function () {
    $erp = visitorShop();
    visitorPlaces($this, cookies: [Visitor::DEVICE_COOKIE => str_repeat('d', 40)])->assertRedirect();
    expect($erp->calls('POST', '/orders')[0]['body']['client']['device_id'])->toBe(str_repeat('d', 40));
});

it('replaces a device code that is not ours', function () {
    $erp = visitorShop();
    visitorPlaces($this, cookies: [Visitor::DEVICE_COOKIE => '<script>'])->assertRedirect();
    expect($erp->calls('POST', '/orders')[0]['body']['client']['device_id'])->toMatch('/^[A-Za-z0-9]{40}$/');
});

it('sends no address from behind a proxy it was not told about', function () {
    $erp = visitorShop();
    visitorPlaces($this, ['X-Forwarded-For' => '103.4.145.20'])->assertRedirect();

    expect($erp->calls('POST', '/orders')[0]['body']['client'])->not->toHaveKey('ip');
});

it('says in plain words why an order was not taken, and keeps what was filled in', function (int $status, string $code) {
    visitorShop([$status, ['error' => ['code' => $code, 'message' => 'Internal words']]]);
    $response = visitorPlaces($this);

    $response->assertRedirect(route('checkout.form', ['edit' => Checkout::query()->sole()->token]));
    expect(session('storefront_messages'))->toBe([['type' => 'error', 'message' => t('error.'.$code)]])
        ->and(t('error.'.$code))->not->toBe('error.'.$code);
})->with([[422, 'order_not_accepted'], [409, 'repeated_order'], [422, 'too_many_orders']]);

it('shows a cash on delivery order that is on hold, with no code to enter', function () {
    visitorShop([201, ['data' => FakeErp::orderBody(['status' => 'on_hold', 'payment' => ['method' => 'cod']])]])
        ->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody(['status' => 'on_hold', 'payment' => ['method' => 'cod']])]);
    $placed = visitorPlaces($this)->assertRedirect();

    $this->get($placed->headers->get('Location'))->assertOk()
        ->assertSee(t('progress.state.on_hold'));
});
