<?php

use App\Models\Checkout;
use App\Services\ApiCache;
use App\Services\Basket;
use Tests\Support\FakeErp;

/**
 * @return array{data: list<array{id: string, type: string, name: array{en: string, bn: string}, has_children: bool}>}
 */
function storefrontAreaBody(string $id, string $type): array
{
    return ['data' => [['id' => $id, 'type' => $type, 'name' => ['en' => 'Dhaka', 'bn' => 'ঢাকা'], 'has_children' => true]]];
}

it('hands the ERP a division id, whose parent is written as a dash, to list its districts', function () {
    $erp = FakeErp::shop()
        ->on('GET /delivery/areas', fn () => [200, storefrontAreaBody('district:3:26', 'district')]);

    $this->getJson('/api/areas?parent='.urlencode('division:-:3'))
        ->assertOk()
        ->assertJsonPath('data.0.id', 'district:3:26');

    expect($erp->calls('GET', '/delivery/areas')[0]['query'])->toContain('parent=division%3A-%3A3');
});

it('lists the districts, upazilas and divisions, one level at a time', function (string $parent) {
    FakeErp::shop()
        ->on('GET /delivery/areas', fn () => [200, storefrontAreaBody('upazila:26:301', 'upazila')]);

    $this->getJson('/api/areas'.($parent === '' ? '' : '?parent='.urlencode($parent)))->assertOk()->assertJsonCount(1, 'data');
})->with(['', 'division:-:3', 'district:3:26']);

it('refuses a parent that is not an area id, without asking the ERP', function (string $parent) {
    $erp = FakeErp::shop();

    $this->getJson('/api/areas?parent='.urlencode($parent))->assertStatus(422)->assertJson(['data' => []]);

    expect($erp->calls('GET', '/delivery/areas'))->toBe([]);
})->with(['../etc', 'division:-', 'division:-:3:9', 'DIVISION:-:3', "district:3:26'--"]);

it('lists the districts, and the areas of one of them, asking the ERP once', function () {
    $erp = FakeErp::shop()
        ->on('GET /delivery/districts', fn () => [200, ['data' => [['id' => 'district:30:26', 'name' => ['en' => 'Dhaka', 'bn' => 'ঢাকা'], 'aliases' => []]]]])
        ->on('GET /delivery/district-areas', fn () => [200, ['data' => [['id' => 'area:26:1', 'name' => ['en' => 'Savar', 'bn' => 'Savar'], 'aliases' => [], 'replaces' => 'upazila:26:301']]]]);

    foreach ([1, 2] as $_) {
        $this->getJson('/api/districts')->assertOk()->assertJsonPath('data.0.id', 'district:30:26');
        $this->getJson('/api/district-areas?district='.urlencode('district:30:26'))->assertOk()->assertJsonPath('data.0.replaces', 'upazila:26:301');
    }

    expect($erp->calls('GET', '/delivery/districts'))->toHaveCount(1)
        ->and($erp->calls('GET', '/delivery/district-areas'))->toHaveCount(1)
        ->and($erp->calls('GET', '/delivery/district-areas')[0]['query'])->toContain('district=district%3A30%3A26');
});

it('answers with no districts for an older Banij that has no such list, so the older selects are used', function () {
    FakeErp::shop()->on('GET /delivery/districts', fn () => [404, ['error' => ['code' => 'not_found', 'message' => 'x']]]);

    $this->getJson('/api/districts')->assertOk()->assertExactJson(['data' => []]);
});

it('does not keep a failed district list', function () {
    $up = false;
    FakeErp::shop()->on('GET /delivery/districts', function () use (&$up) {
        return $up ? [200, ['data' => [['id' => 'district:30:26', 'name' => ['en' => 'Dhaka']]]]] : [503, ['error' => ['code' => 'unavailable', 'message' => 'down']]];
    });

    $this->getJson('/api/districts')->assertStatus(503);
    $up = true;
    $this->getJson('/api/districts')->assertOk()->assertJsonCount(1, 'data');
});

it('refuses a district that is not a district id, without asking the ERP', function (string $district) {
    $erp = FakeErp::shop();

    $this->getJson('/api/district-areas?district='.urlencode($district))->assertStatus(422)->assertJson(['data' => []]);

    expect($erp->calls('GET', '/delivery/district-areas'))->toBe([]);
})->with(['', '../etc', 'division:-:3', "district:3:26'--", 'area:26:1']);

it('reads the places again after Banij says the delivery settings changed', function () {
    $erp = FakeErp::shop()->on('GET /delivery/districts', fn () => [200, ['data' => [['id' => 'district:30:26', 'name' => ['en' => 'Dhaka']]]]]);
    $this->getJson('/api/districts')->assertOk();

    app(ApiCache::class)->forgetTag(ApiCache::AREAS);
    $this->getJson('/api/districts')->assertOk();
    expect($erp->calls('GET', '/delivery/districts'))->toHaveCount(2);

    $body = json_encode(['event' => 'website.updated', 'occurred_at' => gmdate('c'), 'website_id' => 'wsk_TEST', 'data' => []]);
    $this->call('POST', '/webhooks/banij-api', [], [], [], storefrontSignedWebhook($body, secret: (string) config('storefront.webhook_secret'), event: 'website.updated')[1] + ['CONTENT_TYPE' => 'application/json'], $body)->assertSuccessful();
    $this->getJson('/api/districts')->assertOk();
    expect($erp->calls('GET', '/delivery/districts'))->toHaveCount(3);
});

it('draws the checkout page with its District and Area boxes, the older three selects kept and the ERP\'s own figures', function () {
    FakeErp::shop()->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2)]]);

    $html = storefrontGet($this, '/checkout', [], [Basket::COOKIE => storefrontBasket()])->assertOk()->getContent();

    expect($html)
        ->toContain('id="place-district"')
        ->toContain('id="place-area"')
        ->toContain('id="area-division"')
        ->toContain('id="area-district"')
        ->toContain('id="area-upazila"')
        ->toContain('co-summary')
        ->toContain('Cotton Panjabi')
        ->toContain('M / Navy')
        ->toContain('৳4,980.00')   // subtotal and line total, as the ERP sent them
        ->toContain('৳5,040.00')   // grand total
        ->toContain('৳60.00');   // the delivery charge, in the summary
});

it('asks for the district, and shows no total, while the ERP has no area to price delivery for', function () {
    FakeErp::shop()->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2, area: null)]]);

    $html = storefrontGet($this, '/checkout', [], [Basket::COOKIE => storefrontBasket()])->assertOk()->getContent();

    expect($html)
        ->toContain('৳4,980.00')
        ->toContain('Please select your District and Area')
        ->not->toContain('co-grand')
        ->not->toContain('৳5,040.00');
});

it('leaves out the discount line when there is no discount', function () {
    FakeErp::shop()->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2)]]);

    expect(storefrontGet($this, '/checkout', [], [Basket::COOKIE => storefrontBasket()])->getContent())->not->toContain('co-discount');
});

it('shows the discount line, and the total after it, when the ERP applies one', function () {
    FakeErp::shop()->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2, [
        'discount' => FakeErp::moneyBody('100.00'), 'grand_total' => FakeErp::moneyBody('4940.00'),
    ])]]);

    expect(storefrontGet($this, '/checkout', [], [Basket::COOKIE => storefrontBasket()])->getContent())
        ->toContain('co-discount')
        ->toContain('৳4,940.00');
});
it('still draws a working form, with the total deferred, when the ERP cannot quote', function () {
    FakeErp::shop()->on('POST /checkout/quote', fn () => [503, ['error' => ['code' => 'unavailable', 'message' => 'down']]]);

    $html = storefrontGet($this, '/checkout', [], [Basket::COOKIE => storefrontBasket()])->assertOk()->getContent();

    expect($html)
        ->toContain('name="payment_method"')
        ->toContain('The total is confirmed on the next step.')
        ->not->toContain('co-grand');
});

it('keeps what the customer typed when a field is wrong, and says what to fix', function () {
    FakeErp::shop()->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2)]]);

    $response = storefrontPost($this, '/checkout', storefrontDetails(['phone' => '123', 'name' => 'Nusrat Jahan']), [], [Basket::COOKIE => storefrontBasket()]);

    $response->assertRedirect('/checkout')->assertSessionHasErrors('phone');

    $html = $this->followingRedirects()->withSession(['_old_input' => ['name' => 'Nusrat Jahan', 'phone' => '123'], 'errors' => $response->baseResponse->getSession()->get('errors')])
        ->withUnencryptedCookies([Basket::COOKIE => storefrontBasket()])->get('/checkout')->getContent();

    expect($html)->toContain('value="Nusrat Jahan"')->toContain('Enter a valid Bangladeshi mobile number, e.g. 01712345678.');
});

it('confirms the total on checkout itself when the form has no displayed quote', function () {
    $erp = FakeErp::shop()
        ->on('POST /checkout/quote', fn () => [200, ['data' => FakeErp::quoteData(2)]])
        ->on('POST /orders', fn () => [201, ['data' => FakeErp::orderBody()]]);
    $cookies = [Basket::COOKIE => storefrontBasket()];

    $response = storefrontPost($this, '/checkout', storefrontDetails(), [], $cookies);
    $checkout = Checkout::query()->sole();
    $url = route('checkout.form', ['confirm' => $checkout->token]);

    $response->assertRedirect($url)->assertSessionHasNoErrors();
    expect($erp->calls('POST', '/orders'))->toBe([]);
    storefrontGet($this, '/checkout/'.$checkout->token, [], $cookies)->assertRedirect($url);
    storefrontGet($this, $url, [], $cookies)->assertOk()->assertSee('Place order')->assertDontSee('Review your order');
    $this->withUnencryptedCookies([Basket::COOKIE => storefrontBasket()])->get($url)->assertNotFound();
});
