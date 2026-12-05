<?php

use Tests\Support\FakeErp;

it('suggests products, categories and brands for what is typed', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    $body = $this->getJson('/search/suggest?q=panj')->assertOk()->json();

    expect($body['q'])->toBe('panj')
        ->and($body['products'][0])->toMatchArray(['name' => 'Cotton Panjabi', 'url' => route('products.show', ['slug' => 'cotton-panjabi']), 'price' => '৳2,490.00', 'brand' => 'Aarong'])
        // Each category with the shop's own icon for it.
        ->and($body['categories'][0])->toBe(['name' => 'Panjabi', 'url' => route('categories.show', ['slug' => 'panjabi']), 'icon' => \App\Support\CategoryIcon::svg('Panjabi')])
        ->and(\App\Support\CategoryIcon::key('Panjabi'))->toBe('kurta')
        ->and($body['all'])->toBe(route('search', ['q' => 'panj']));
});

it('asks for nothing until two letters are typed', function () {
    $erp = FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    expect($this->getJson('/search/suggest?q=p')->assertOk()->json('products'))->toBe([])
        ->and($erp->calls('GET', '/products'))->toBe([]);
});

it('gives the header what the suggestions need', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    expect($this->get('/')->getContent())
        ->toContain('data-suggest-url="'.route('search.suggest').'"')
        ->toContain('data-trending=');
});

it('shows the genuine-product mark beside the call card on a product', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    expect($this->get('/product/cotton-panjabi')->assertOk()->getContent())
        ->toContain('100% genuine')->toContain('Verified authentic product')->toContain('pd-trust-svg')
        ->not->toContain('Pay on arrival');
});
