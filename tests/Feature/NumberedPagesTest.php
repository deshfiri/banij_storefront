<?php

use Tests\Support\FakeErp;

/*
 * The product lists go by numbered pages when Banij numbers them, and keep the
 * "Show more" button with a Banij that does not yet.
 */

/** A shop whose Banij answers page `$page` of `$last`, with `$total` products in all. */
function numberedShop(int $page, int $last, int $total): FakeErp
{
    $products = [FakeErp::productBody('cotton-panjabi')];

    return FakeErp::shop($products)->on('GET /products', fn () => [200, ['data' => $products, 'meta' => [
        'has_more' => $page < $last, 'next_cursor' => null, 'page' => $page, 'per_page' => 24, 'total' => $total, 'last_page' => $last,
    ]]]);
}

it('asks Banij for the page in the address and numbers the pages, with the gaps between', function () {
    $erp = numberedShop(5, 12, 280);

    $html = $this->get('/category/panjabi?page=5&sort=newest')->assertOk()->getContent();

    expect($erp->calls('GET', '/products')[0]['query'])->toContain('page=5')
        ->and($html)->toContain('aria-current="page" aria-label="Page 5"')
        ->toContain('Page 5 of 12')
        ->toContain('280 products')
        // The first and last, the neighbours, and a gap either side.
        ->toContain('>1</a>')->toContain('>4</a>')->toContain('>6</a>')->toContain('>12</a>')
        ->not->toContain('>3</a>')->not->toContain('>9</a>')
        ->toContain('pager-gap')
        // Each link keeps the sort; page one has no number in its address.
        ->toContain('sort=newest')
        ->toContain('rel="prev"')->toContain('rel="next"')
        ->not->toContain('Show more');
});

it('shows no page numbers when everything fits on one page', function () {
    numberedShop(1, 1, 3);

    expect($this->get('/products')->assertOk()->getContent())->not->toContain('class="sh-pager pager"')->not->toContain('Show more');
});

it('keeps "Show more" with a Banij that does not number its pages', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')])
        ->on('GET /products', fn () => [200, ['data' => [FakeErp::productBody('cotton-panjabi')], 'meta' => ['has_more' => true, 'next_cursor' => 'abc']]]);

    expect($this->get('/products')->assertOk()->getContent())->toContain('Show more')->toContain('cursor=abc')->not->toContain('pager-btn');
});

it('still opens an old "Show more" link by its cursor', function () {
    $erp = numberedShop(1, 3, 60);

    $this->get('/products?cursor=abc')->assertOk();

    expect($erp->calls('GET', '/products')[0]['query'])->toContain('cursor=abc')->not->toContain('page=');
});
