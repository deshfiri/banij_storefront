<?php

use App\Services\Basket;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\FakeErp;

/** The basket a response left in its cookie, as `sku => quantity`. */
function storefrontBasketFrom($response): array
{
    $cookie = collect($response->headers->getCookies())->first(fn (Cookie $c) => $c->getName() === Basket::COOKIE);
    $lines = [];

    foreach (Basket::forToken($cookie?->getValue())->items() as $line) {
        $lines[$line['sku']] = $line['quantity'];
    }

    return $lines;
}

it('shows Buy now beside Add to cart on a product', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    expect($this->get('/product/cotton-panjabi')->assertOk()->getContent())
        ->toContain('name="buy_now" value="1"')
        ->toContain('Buy now')
        ->toContain('Add to cart');
});

it('puts the item in the cart and goes straight to checkout', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    $response = storefrontPost($this, '/cart/add', ['product' => 'cotton-panjabi', 'sku' => 'FW-1-M', 'quantity' => '2', 'buy_now' => '1'])
        ->assertRedirect(route('checkout.form'));

    expect(storefrontBasketFrom($response))->toBe(['FW-1-M' => 2]);
});

it('still takes a plain Add to cart to the cart', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    $response = storefrontPost($this, '/cart/add', ['product' => 'cotton-panjabi', 'sku' => 'FW-1-M', 'quantity' => '1'])
        ->assertRedirect(route('cart.show'));

    expect(storefrontBasketFrom($response))->toBe(['FW-1-M' => 1])
        ->and(storefrontFlashes())->toContain('Cotton Panjabi was added to your cart.');
});

it('does not go to checkout with something that cannot be bought', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi', 'FW-1-M', false)]);

    storefrontPost($this, '/cart/add', ['product' => 'cotton-panjabi', 'sku' => 'FW-1-M', 'quantity' => '1', 'buy_now' => '1'])
        ->assertRedirect(route('products.show', ['slug' => 'cotton-panjabi']));

    expect(storefrontFlashes())->toContain('Not enough stock for this item.');
});

it('goes on to checkout when the cart already holds as many as can be ordered', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);
    $token = storefrontBasket([['FW-1-M', 10]]);

    storefrontPost($this, '/cart/add', ['product' => 'cotton-panjabi', 'sku' => 'FW-1-M', 'quantity' => '1', 'buy_now' => '1'], [], [Basket::COOKIE => $token])
        ->assertRedirect(route('checkout.form'));
});
