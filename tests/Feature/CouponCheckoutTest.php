<?php

use App\Models\Checkout;
use App\Models\Order;
use App\Services\Basket;
use Tests\Support\FakeErp;

/*
| The coupon box at checkout. Banij alone decides whether a code is taken and
| what it takes off; the shop carries the code, shows the answer and sends it
| with the order.
*/

function couponShop(bool $offered = true): FakeErp
{
    return FakeErp::shop(site: ['checkout' => ['coupons' => $offered]]);
}

/** A quote with 490 off, as Banij answers it for EID10. */
function couponQuoted(string $code = 'EID10'): array
{
    return FakeErp::quoteData(2, [
        'discount' => FakeErp::moneyBody('490.00'),
        'grand_total' => FakeErp::moneyBody('4550.00'),
        'coupon' => ['code' => $code, 'discount' => FakeErp::moneyBody('490.00')],
    ]);
}

function couponRefusedAnswer(string $reason, array $details = []): array
{
    return [422, ['error' => ['code' => 'coupon_not_applicable', 'message' => 'No', 'details' => ['coupon_code' => 'EID10', 'reason' => $reason] + $details]]];
}

it('always shows the coupon box, even while the shop has no coupon running', function (bool $offered) {
    couponShop($offered)->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2)]]);

    $this->withUnencryptedCookies([Basket::COOKIE => storefrontBasket()])->get('/checkout')->assertOk()
        ->assertSee('name="coupon_code"', false);
})->with([true, false]);

it('asks Banij about a code even while the shop has no coupon running', function () {
    couponShop(false)->on('POST /checkout/quote', fn ($body) => isset($body['coupon_code']) ? couponRefusedAnswer('unknown') : [200, ['data' => FakeErp::quoteData(2)]]);

    storefrontPostJson($this, '/checkout/quote', ['area_id' => storefrontDetails()['area_id'], 'payment_method' => 'cod', 'coupon_code' => 'EID10'], storefrontBasket())
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('coupon', null)
        ->assertJsonPath('coupon_error', t('coupon.refused.unknown'));
});

it('works with an older Banij that says nothing about coupons', function () {
    $erp = FakeErp::shop()->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2)]]);
    $basket = storefrontBasket();

    $this->withUnencryptedCookies([Basket::COOKIE => $basket])->get('/checkout')->assertOk()->assertDontSee('name="coupon_code"', false);
    storefrontPostJson($this, '/checkout/quote', ['area_id' => storefrontDetails()['area_id'], 'payment_method' => 'cod', 'coupon_code' => 'EID10'], $basket)
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('coupon', null);

    expect(collect($erp->calls('POST', '/checkout/quote'))->pluck('body')->filter(fn ($body) => array_key_exists('coupon_code', $body)))->toBeEmpty();
});

it('applies a coupon and places the order with the code and the discounted total', function () {
    $erp = couponShop()
        ->on('POST /checkout/quote', fn ($body) => [200, ['data' => ($body['coupon_code'] ?? '') === 'EID10' ? couponQuoted() : FakeErp::quoteData(2)]])
        ->on('POST /orders', fn () => [201, ['data' => FakeErp::orderBody()]]);
    $basket = storefrontBasket();
    $details = storefrontDetails(['coupon_code' => ' eid10 ']);

    $live = storefrontPostJson($this, '/checkout/quote', ['area_id' => $details['area_id'], 'payment_method' => 'cod', 'coupon_code' => ' eid10 ', 'phone' => '01712345678'], $basket)
        ->assertOk()->assertJsonPath('ready', true)->assertJsonPath('coupon', 'EID10')->assertJsonPath('coupon_error', null);

    expect($live->json('totals_html'))->toContain('EID10')->toContain('490')
        ->and($erp->calls('POST', '/checkout/quote')[0]['body']['customer_mobile'])->toBe('01712345678');

    storefrontPost($this, '/checkout', $details + ['checkout_intent' => str_repeat('a', 40), 'checkout_offer' => $live->json('offer')], [], [Basket::COOKIE => $basket])
        ->assertRedirectContains('/order/01ORDER');

    $body = $erp->calls('POST', '/orders')[0]['body'];
    expect($body['coupon_code'])->toBe('EID10')
        ->and($body['totals']['discount']['amount'])->toBe('490.00')
        ->and($body['totals']['grand_total']['amount'])->toBe('4550.00')
        ->and(Checkout::query()->sole()->coupon_code)->toBe('EID10');
});

it('says why a coupon is refused, and still prices the cart without it', function (string $reason, array $details, string $says) {
    $erp = couponShop()->on('POST /checkout/quote', fn ($body) => isset($body['coupon_code']) ? couponRefusedAnswer($reason, $details) : [200, ['data' => FakeErp::quoteData(2)]]);

    storefrontPostJson($this, '/checkout/quote', ['area_id' => storefrontDetails()['area_id'], 'payment_method' => 'cod', 'coupon_code' => 'EID10'], storefrontBasket())
        ->assertOk()
        ->assertJsonPath('ready', true)
        ->assertJsonPath('coupon', null)
        ->assertJsonPath('coupon_error', $says);

    expect($erp->calls('POST', '/checkout/quote'))->toHaveCount(2);
})->with([
    'unknown' => ['unknown', [], 'This coupon code is not valid.'],
    'switched off' => ['inactive', [], 'This coupon code is not valid.'],
    'not started' => ['not_started', [], 'This coupon has not started yet.'],
    'ended' => ['expired', [], 'This coupon has ended.'],
    'used up' => ['used_up', [], 'This coupon has been fully used.'],
    'customer limit' => ['customer_limit', [], 'You have already used this coupon.'],
    'other products' => ['no_matching_items', [], 'This coupon is not for the products in your cart.'],
    'too large' => ['too_large', [], 'This coupon cannot be used on this order.'],
    'minimum' => ['minimum_order', ['minimum' => ['amount' => '6000.00', 'currency' => 'BDT', 'formatted' => '৳6,000.00']], 'This coupon needs an order of at least ৳6,000.00.'],
    'something new' => ['later_reason', [], 'That coupon cannot be used.'],
]);

it('does not hide any other refusal behind the coupon', function () {
    couponShop()->on('POST /checkout/quote', fn () => [422, ['error' => ['code' => 'product_unavailable', 'message' => 'Gone', 'details' => []]]]);

    storefrontPostJson($this, '/checkout/quote', ['area_id' => storefrontDetails()['area_id'], 'payment_method' => 'cod', 'coupon_code' => 'EID10'], storefrontBasket())
        ->assertStatus(409)->assertJsonPath('ready', false)->assertJsonPath('coupon_error', null);
});

it('sends a refused code back to the form with the reason, and places nothing', function () {
    $erp = couponShop()->on('POST /checkout/quote', fn ($body) => isset($body['coupon_code']) ? couponRefusedAnswer('expired') : [200, ['data' => FakeErp::quoteData(2)]]);
    $basket = storefrontBasket();

    storefrontPost($this, '/checkout', storefrontDetails(['coupon_code' => 'EID10']) + ['checkout_intent' => str_repeat('c', 40), 'checkout_offer' => ''], [], [Basket::COOKIE => $basket])
        ->assertRedirect(route('checkout.form'))
        ->assertSessionHasErrors(['coupon_code' => 'This coupon has ended.']);

    $this->withCookie(config('session.cookie'), session()->getId())->get('/checkout')->assertOk()
        ->assertSeeInOrder(['id="df-toasts"', 'class="df-toast-msg">This coupon has ended.</span>', 'id="coupon_code"'], false)
        ->assertDontSee('coupon-status', false);

    expect(Checkout::query()->count())->toBe(0)->and($erp->calls('POST', '/orders'))->toBe([]);
});

it('asks the customer to confirm the new total when the coupon ends before the order is placed', function () {
    $orders = 0;
    $erp = couponShop()
        ->on('POST /checkout/quote', fn ($body) => [200, ['data' => isset($body['coupon_code']) ? couponQuoted() : FakeErp::quoteData(2)]])
        ->on('POST /orders', function () use (&$orders) {
            return ++$orders === 1 ? couponRefusedAnswer('used_up') : [201, ['data' => FakeErp::orderBody()]];
        });
    $basket = storefrontBasket();
    $details = storefrontDetails(['coupon_code' => 'EID10']);
    $live = storefrontPostJson($this, '/checkout/quote', ['area_id' => $details['area_id'], 'payment_method' => 'cod', 'coupon_code' => 'EID10'], $basket);
    $post = storefrontPost($this, '/checkout', $details + ['checkout_intent' => str_repeat('d', 40), 'checkout_offer' => $live->json('offer')], [], [Basket::COOKIE => $basket]);
    $draft = Checkout::query()->sole();

    $post->assertRedirect(route('checkout.form', ['confirm' => $draft->token]));
    expect($draft->coupon_code)->toBeNull()
        ->and($draft->status)->toBe(Checkout::DRAFT)
        ->and($draft->quote_json['grand_total']['amount'])->toBe('5040.00');

    $html = $this->withUnencryptedCookies([Basket::COOKIE => $basket])->get(route('checkout.form', ['confirm' => $draft->token]))->assertOk()->getContent();
    preg_match('/name="checkout_offer" value="([a-f0-9]{64})"/', $html, $offer);
    storefrontPost($this, route('checkout.place', ['token' => $draft->token]), ['checkout_offer' => $offer[1]], [], [Basket::COOKIE => $basket])
        ->assertRedirectContains('/order/01ORDER');

    [$first, $second] = $erp->calls('POST', '/orders');
    expect($second['body']['coupon_code'])->toBeNull()
        ->and($second['body']['totals']['discount']['amount'])->toBe('0.00')
        ->and($first['body']['coupon_code'])->toBe('EID10')
        ->and(Order::query()->count())->toBe(1);
});

it('keeps the coupon when only the price changes while placing', function () {
    $orders = 0;
    $erp = couponShop()
        ->on('POST /checkout/quote', fn () => [200, ['data' => couponQuoted()]])
        ->on('POST /orders', function () use (&$orders) {
            return ++$orders === 1
                ? [422, ['error' => ['code' => 'price_mismatch', 'message' => 'Changed', 'details' => ['authoritative' => array_diff_key(couponQuoted(), ['coupon' => 1])]]]]
                : [201, ['data' => FakeErp::orderBody()]];
        });
    $basket = storefrontBasket();
    $details = storefrontDetails(['coupon_code' => 'EID10']);
    $live = storefrontPostJson($this, '/checkout/quote', ['area_id' => $details['area_id'], 'payment_method' => 'cod', 'coupon_code' => 'EID10'], $basket);
    storefrontPost($this, '/checkout', $details + ['checkout_intent' => str_repeat('e', 40), 'checkout_offer' => $live->json('offer')], [], [Basket::COOKIE => $basket]);

    $draft = Checkout::query()->sole();
    expect($draft->coupon_code)->toBe('EID10')->and($draft->quote_json['coupon']['code'])->toBe('EID10');
});

it('words every coupon message in Bangla too', function () {
    $keys = fn (string $file) => collect(json_decode((string) file_get_contents(base_path("lang/{$file}.json")), true))->keys()->filter(fn ($key) => str_starts_with($key, 'coupon.'))->sort()->values()->all();

    expect($keys('bn'))->toBe($keys('en'))->toHaveCount(15);
});

it('shows each line before the discount, so the discount is taken off once', function () {
    $quote = couponQuoted();
    $quote['items'][0]['line_total'] = FakeErp::moneyBody('4490.00');
    $quote['items'][0]['line_subtotal'] = FakeErp::moneyBody('4980.00');
    couponShop()->on('POST /checkout/quote', fn () => [200, ['data' => $quote]]);

    $answer = storefrontPostJson($this, '/checkout/quote', ['area_id' => storefrontDetails()['area_id'], 'payment_method' => 'cod', 'coupon_code' => 'EID10'], storefrontBasket())->assertOk();

    expect($answer->json('coupon_saves'))->toContain('490.00');
    expect($answer->json('items_html'))->toContain('4,980.00')->not->toContain('4,490.00');
});
