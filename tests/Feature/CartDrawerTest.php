<?php

use App\Services\Basket;
use Tests\Support\FakeErp;

beforeEach(function () {
    $this->cartErp = FakeErp::shop([FakeErp::productBody('cotton-panjabi'), FakeErp::productBody('sold-out', 'SO-1', false)])
        ->on('POST /checkout/quote', fn ($body) => [200, [
            'data' => FakeErp::quoteData((int) $body['items'][0]['quantity'], [], null),
        ]]);
});

function storefrontJsonPost($test, string $uri, array $data = [], array $cookies = [])
{
    return $test->withSession(['_token' => 'tok'])->withUnencryptedCookies($cookies)
        ->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
        ->post($uri, ['_token' => 'tok'] + $data);
}

it('adds to the cart and answers the page with the cart sidebar', function () {
    $response = storefrontJsonPost($this, '/cart/add', ['product' => 'cotton-panjabi', 'sku' => 'FW-1-M', 'quantity' => '2'])->assertOk();

    expect($response->json('ok'))->toBeTrue()
        ->and($response->json('count'))->toBe(2)
        ->and($response->json('html'))->toContain('Cotton Panjabi')->toContain('৳4,980.00')->toContain(route('checkout.form'))
        ->and(session('storefront_messages'))->toBeNull();
});

it('says why not, without adding, when the item is out of stock', function () {
    $response = storefrontJsonPost($this, '/cart/add', ['product' => 'sold-out', 'sku' => 'SO-1', 'quantity' => '1'])->assertStatus(422);

    expect($response->json('ok'))->toBeFalse()
        ->and($response->json('messages.0'))->toBe(['type' => 'error', 'message' => 'Not enough stock for this item.'])
        ->and($response->json('count'))->toBe(0);
});

it('shows the sidebar on request, and an empty one for an empty cart', function () {
    expect($this->getJson('/cart/drawer')->assertOk()->json('html'))->toContain('Your cart is empty');

    $token = storefrontBasket([['FW-1-M', 2]]);
    $body = $this->withUnencryptedCookies([Basket::COOKIE => $token])->withHeaders(['Accept' => 'application/json'])->get('/cart/drawer')->assertOk();

    expect($body->json('count'))->toBe(2)->and($body->json('html'))->toContain('data-sku="FW-1-M"');
});

it('returns the updated drawer using the quantity change quote', function () {
    $token = storefrontBasket();

    $response = storefrontJsonPost($this, '/cart/quantity', [
        'sku' => 'FW-1-M', 'quantity' => '3', 'drawer' => '1',
    ], [Basket::COOKIE => $token])->assertOk()->assertJsonPath('count', 3);

    expect($response->json('html'))->toContain('৳7,470.00')->toContain('data-cart-step="plus" data-cart-qty="4"')
        ->and($this->cartErp->calls('POST', '/checkout/quote'))->toHaveCount(1);
});

it('removes a line from the sidebar', function () {
    $token = storefrontBasket([['FW-1-M', 2]]);

    $body = storefrontJsonPost($this, '/cart/remove', ['sku' => 'FW-1-M'], [Basket::COOKIE => $token])->assertOk();

    expect($body->json('count'))->toBe(0)->and(Basket::forToken($token)->items())->toBe([]);
});

it('empties the whole cart with Remove all', function () {
    $token = storefrontBasket([['FW-1-M', 2]]);

    storefrontPost($this, '/cart/clear', [], [], [Basket::COOKIE => $token])->assertRedirect(route('cart.show'));

    expect(Basket::forToken($token)->items())->toBe([]);
});

it('draws the cart page and checkout in the DFCOMMERCE layout', function () {
    $token = storefrontBasket([['FW-1-M', 2]]);

    expect($this->withUnencryptedCookies([Basket::COOKIE => $token])->get('/cart')->assertOk()->getContent())
        ->toContain('ck-toolbar')->toContain('Remove all')->toContain('ck-mob-bar')->not->toContain('class="steps"');

    expect($this->withUnencryptedCookies([Basket::COOKIE => $token])->get('/checkout')->assertOk()->getContent())
        ->toContain('ck-step-circle')->toContain('pay-opt')->toContain('Your order')->toContain('ck-mob-bar');
});

it('keeps the cart sidebar in every page, closed', function () {
    expect($this->get('/')->getContent())->toContain('id="cs"')->toContain('data-cart-open');
});
