<?php

use App\Models\Cart;
use App\Services\Basket;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeErp;

/*
| Orders a shopper began and did not place: what they typed goes to Banij while
| Banij asks for it, and the link the shop sends them opens their goods again.
*/

function unfinishedShop(mixed $wanted = true): FakeErp
{
    return FakeErp::shop(site: ['checkout' => $wanted === null ? [] : ['unfinished_orders' => $wanted]])
        ->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2)]])
        ->on('POST /checkout/unfinished', fn () => [202, ['data' => ['kept' => true]]]);
}

/** @param  array<string, string>  $typed */
function unfinishedTyped(TestCase $test, string $basket, array $typed = []): TestResponse
{
    return storefrontPost($test, '/checkout/unfinished', $typed + ['phone' => '01712-345678'], [], [Basket::COOKIE => $basket]);
}

it('says beside the number that the shop may be in touch, only while Banij wants it', function (mixed $wanted, bool $says) {
    unfinishedShop($wanted);
    $page = $this->withUnencryptedCookies([Basket::COOKIE => storefrontBasket()])->get('/checkout')->assertOk();

    $says
        ? $page->assertSee(t('checkout.phone_note'))->assertSee('data-unfinished-url="'.route('unfinished.keep').'"', false)
        : $page->assertDontSee(t('checkout.phone_note'))->assertDontSee('data-unfinished-url', false);
})->with(['wanted' => [true, true], 'switched off' => [false, false], 'an older Banij' => [null, false]]);

it('passes on what was typed, with a link that opens the goods again', function () {
    $erp = unfinishedShop();
    $basket = storefrontBasket();

    unfinishedTyped($this, $basket, ['name' => ' Nusrat Jahan ', 'email' => 'nusrat@example.com', 'line1' => 'House 1, Road 2', 'area_id' => 'district:30:26'])->assertNoContent();

    $sent = $erp->calls('POST', '/checkout/unfinished')[0]['body'];
    $token = Cart::query()->sole()->resume_token;

    expect($token)->toMatch('/^[a-z0-9]{12}$/')
        ->and($sent)->toMatchArray([
            'customer' => ['mobile' => '01712345678', 'name' => 'Nusrat Jahan', 'email' => 'nusrat@example.com'],
            'delivery' => ['area_id' => 'district:30:26', 'line1' => 'House 1, Road 2'],
            'items' => [['sku' => 'FW-1-M', 'quantity' => 2]],
            'resume_url' => url('/c/'.$token),
            'locale' => 'en',
        ])
        ->and($sent['reference'])->toMatch('/^[0-9a-f]{40}$/')
        // Neither the cookie nor the link can be read from it.
        ->and($sent['reference'])->not->toBe($basket)->not->toContain($token);

    unfinishedTyped($this, $basket, ['name' => 'Nusrat']);
    expect($erp->calls('POST', '/checkout/unfinished')[1]['body']['reference'])->toBe($sent['reference']);
});

it('leaves out what is half typed, and sends nothing without a real number', function () {
    $erp = unfinishedShop();
    $basket = storefrontBasket();

    unfinishedTyped($this, $basket, ['phone' => '01712'])->assertNoContent();
    expect($erp->calls('POST', '/checkout/unfinished'))->toBe([]);

    unfinishedTyped($this, $basket, ['email' => 'nusrat@', 'area_id' => 'division:3:1'])->assertNoContent();
    expect($erp->calls('POST', '/checkout/unfinished')[0]['body'])
        ->customer->toBe(['mobile' => '01712345678', 'name' => null, 'email' => null])
        ->delivery->toBe(['area_id' => null, 'line1' => null]);
});

it('sends nothing for an empty basket, or to a Banij that does not want it', function (mixed $wanted, bool $emptied) {
    $erp = unfinishedShop($wanted);
    $basket = storefrontBasket();

    if ($emptied) {
        Basket::forToken($basket)->clear();
    }

    unfinishedTyped($this, $basket)->assertNoContent();
    expect($erp->calls('POST', '/checkout/unfinished'))->toBe([]);
})->with(['emptied' => [true, true], 'switched off' => [false, false], 'an older Banij' => [null, false]]);

it('never shows the shopper that it failed, and asks only once', function () {
    $erp = unfinishedShop()->on('POST /checkout/unfinished', fn () => [503, ['error' => ['code' => 'unavailable', 'message' => 'No']]]);

    unfinishedTyped($this, storefrontBasket())->assertNoContent();
    expect($erp->calls('POST', '/checkout/unfinished'))->toHaveCount(1);
});

it('opens the goods on another device, with nothing about the person, and never twice', function () {
    unfinishedShop();
    $basket = storefrontBasket([['FW-1-M', 2], ['FW-2', 1]]);
    unfinishedTyped($this, $basket, ['name' => 'Nusrat Jahan', 'phone' => '01898765432']);
    $link = '/c/'.Basket::forToken($basket)->resumeToken();

    // Theirs already holds one of the two.
    $mine = storefrontBasket([['FW-1-M', 5]]);
    $this->withUnencryptedCookies([Basket::COOKIE => $mine])->get($link)->assertRedirect('/checkout');
    $this->withUnencryptedCookies([Basket::COOKIE => $mine])->get($link)->assertRedirect('/checkout');

    expect(array_column(Basket::forToken($mine)->items(), 'quantity', 'sku'))->toBe(['FW-1-M' => 5, 'FW-2' => 1]);
    $this->withUnencryptedCookies([Basket::COOKIE => $mine])->get('/checkout')->assertOk()->assertDontSee('Nusrat Jahan')->assertDontSee('01898765432');
});

it('gives a visitor with no basket one of their own, not the one left behind', function () {
    unfinishedShop();
    $basket = storefrontBasket();
    $link = '/c/'.Basket::forToken($basket)->resumeToken();

    $given = $this->get($link)->assertRedirect('/checkout')->getCookie(Basket::COOKIE, false)->getValue();

    expect($given)->not->toBe($basket)
        ->and(Basket::forToken($given)->items())->toHaveCount(1);
});

it('says so when the goods were ordered or are gone', function () {
    unfinishedShop();
    $basket = storefrontBasket();
    $link = '/c/'.Basket::forToken($basket)->resumeToken();
    Basket::forToken($basket)->clear();

    $this->get($link)->assertRedirect('/');
    expect(storefrontFlashes())->toBe([t('checkout.basket_gone')]);
    $this->get('/c/nothing')->assertRedirect('/');

    // What is put in next is another basket, under another name.
    Basket::forToken($basket)->add('FW-2', 1, ['product_id' => '01P', 'slug' => 's', 'name' => 'n', 'variant' => null, 'image' => null]);
    expect('/c/'.Basket::forToken($basket)->resumeToken())->not->toBe($link);
});
