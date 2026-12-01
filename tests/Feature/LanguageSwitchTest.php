<?php

use App\Http\Middleware\LoadStorefront;
use Tests\Support\FakeErp;

it('switches to Bangla and returns to the very page, query and all', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    $response = storefrontPost($this, '/locale', ['locale' => 'bn', 'back' => '/products?sort=newest'])
        ->assertRedirect('/products?sort=newest');

    $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === LoadStorefront::LOCALE_COOKIE);
    expect($cookie?->getValue())->toBe('bn');

    $html = storefrontGet($this, '/products?sort=newest', [], [LoadStorefront::LOCALE_COOKIE => 'bn'])->assertOk()->getContent();
    expect($html)->toContain('<html lang="bn">')->toContain('সব পণ্য');
});

it('names the page being viewed in the switch, so it works without a Referer', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    expect($this->get('/products?sort=newest')->assertOk()->getContent())
        ->toContain('name="back" value="/products?sort=newest"');
});

it('never sends the visitor to another site from the switch', function (string $back) {
    FakeErp::shop();

    $location = storefrontPost($this, '/locale', ['locale' => 'bn', 'back' => $back])->headers->get('Location');

    expect(parse_url((string) $location, PHP_URL_HOST))->toBe(parse_url((string) config('app.url'), PHP_URL_HOST));
})->with(['//evil.test/x', '/\\evil.test', 'https://evil.test/', 'javascript:alert(1)', "/ok\r\nSet-Cookie: x=1", '/locale']);

it('switches language even while the shop is closed or its ERP cannot be reached', function (string $status) {
    FakeErp::shop([], ['status' => $status]);

    $response = storefrontPost($this, '/locale', ['locale' => 'bn', 'back' => '/'])->assertRedirect('/');

    $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === LoadStorefront::LOCALE_COOKIE);
    expect($cookie?->getValue())->toBe('bn');

    // And the closed page itself then speaks Bangla.
    storefrontGet($this, '/', [], [LoadStorefront::LOCALE_COOKIE => 'bn'])->assertStatus(503)->assertSee('<html lang="bn">', false);
})->with(['maintenance', 'preparing', 'unavailable']);
