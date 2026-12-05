<?php

use App\Services\Catalog;
use Tests\Support\FakeErp;

/*
| The home page as the shop arranged it in Banij (`GET /home`): its sections in
| the shop's order, and the labels on product cards. An older Banij has no such
| page, and the home page keeps its own lists.
*/

/**
 * Products named "<prefix> 1" … "<prefix> n", each with its own slug.
 *
 * @param  array<string, mixed>  $overrides
 * @return list<array<string, mixed>>
 */
function homeSectionProducts(string $prefix, int $count, array $overrides = []): array
{
    return array_map(static fn (int $n): array => FakeErp::productBody(
        strtolower(str_replace(' ', '-', $prefix)).'-'.$n,
        'SKU-'.$n,
        true,
        ['name' => $prefix.' '.$n] + $overrides,
    ), range(1, $count));
}

/**
 * A shop whose Banij answers `GET /home` with these sections.
 *
 * @param  list<array<string, mixed>>  $sections
 */
function homeSectionShop(array $sections): FakeErp
{
    return FakeErp::shop([FakeErp::productBody('fallback-product', 'FB-1', true, ['name' => 'Fallback Product'])])
        ->on('GET /home', fn () => [200, ['data' => ['sections' => $sections]]]);
}

it('draws the sections in the order Banij sends them, with their titles, View all links and products', function () {
    $erp = homeSectionShop([
        ['key' => 'trending', 'kind' => 'products', 'title' => 'Hot this week', 'limit' => 12, 'browse' => null, 'products' => homeSectionProducts('Trend', 2)],
        ['key' => 'new_arrivals', 'kind' => 'products', 'title' => 'Fresh in', 'limit' => 12, 'browse' => ['sort' => 'newest', 'utm' => 'x'], 'products' => homeSectionProducts('Fresh', 3)],
        ['key' => 'sale', 'kind' => 'products', 'title' => 'On sale', 'limit' => 12, 'browse' => ['flash_deal' => true], 'products' => homeSectionProducts('Deal', 1)],
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        ->toContain('>Hot this week</h2>')
        ->toContain('>Fresh in</h2>')
        ->toContain('>On sale</h2>')
        ->toContain('Trend 2')->toContain('Fresh 3')->toContain('Deal 1')
        // Only what the listing understands goes into "View all".
        ->toContain('href="'.route('products.index', ['sort' => 'newest']).'"')
        ->toContain('href="'.route('products.index', ['flash_deal' => '1']).'"')
        ->toContain('aria-label="View all: Fresh in"')
        ->not->toContain('utm=')
        ->toContain('class="grid-products grid-six"')
        // The sections take the place of the home page's own lists.
        ->not->toContain('Fallback Product')
        ->not->toContain('id="trending-title"')
        ->not->toContain('id="shop-by-category-title"');

    expect(strpos($html, 'Hot this week'))->toBeLessThan(strpos($html, 'Fresh in'))
        ->and(strpos($html, 'Fresh in'))->toBeLessThan(strpos($html, 'On sale'));

    // A section without a browse link has no "View all".
    $trending = substr($html, strpos($html, 'data-home-section="trending"'), strpos($html, 'data-home-section="new_arrivals"') - strpos($html, 'data-home-section="trending"'));
    expect($trending)->not->toContain('class="see-all"');

    // One read of the home page, and none of the lists it replaces.
    expect($erp->calls('GET', '/home'))->toHaveCount(1)
        ->and($erp->calls('GET', '/products'))->toBe([]);
});

it('draws a categories section as tiles linking to each category', function () {
    homeSectionShop([
        ['key' => 'featured_categories', 'kind' => 'categories', 'title' => 'Browse our range', 'limit' => 8, 'browse' => null, 'categories' => [
            ['id' => '01C1', 'slug' => 'panjabi', 'name' => 'Panjabi', 'image_url' => 'https://cdn.test/panjabi.png'],
            ['id' => '01C2', 'slug' => 'saree', 'name' => 'Saree'],
            ['id' => '01C3', 'slug' => '', 'name' => 'No slug'],
        ]],
        ['key' => 'featured', 'kind' => 'products', 'title' => 'Picked for you', 'limit' => 12, 'browse' => ['featured' => true], 'products' => homeSectionProducts('Pick', 1)],
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        ->toContain('id="home-featured_categories-title" class="rail-title">Browse our range</h2>')
        ->toContain('href="'.route('categories.show', ['slug' => 'panjabi']).'" class="cat-tile"')
        ->toContain('href="'.route('categories.show', ['slug' => 'saree']).'" class="cat-tile"')
        ->toContain('src="https://cdn.test/panjabi.png"')
        ->not->toContain('No slug')
        ->toContain('href="'.route('products.index', ['featured' => '1']).'"');

    expect(substr_count($html, '" class="cat-tile"'))->toBe(2)
        ->and(strpos($html, 'Browse our range'))->toBeLessThan(strpos($html, 'Picked for you'));
});

it('shows twelve products in a section at most', function () {
    homeSectionShop([
        ['key' => 'best_sellers', 'kind' => 'products', 'title' => 'Best sellers', 'limit' => 20, 'browse' => ['sort' => 'best_selling'], 'products' => homeSectionProducts('Seller', 15)],
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect(substr_count($html, '<article class="v2-card'))->toBe(Catalog::HOME_LIMIT)
        ->and($html)->toContain('Seller 12')->not->toContain('Seller 13');
});

it('draws the shop\'s labels on a card in their colours, and a neutral pill for a colour that is not #rrggbb', function () {
    homeSectionShop([
        ['key' => 'featured', 'kind' => 'products', 'title' => 'Featured', 'limit' => 12, 'browse' => null, 'products' => [
            FakeErp::productBody('labelled', 'L-1', true, ['name' => 'Labelled', 'labels' => [
                ['key' => 'new', 'name' => 'New', 'background' => '#16A34A', 'color' => '#ffffff'],
                ['key' => null, 'name' => '<b>Eid</b>', 'background' => 'red;background-image:url(x)', 'color' => '#000000'],
                ['key' => 'hot', 'name' => 'Hot', 'background' => '#dc2626', 'color' => 'white'],
                ['key' => 'more', 'name' => 'Fourth', 'background' => '#000000', 'color' => '#ffffff'],
            ]]),
        ]],
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        ->toContain('<span class="v2-badge v2-badge-label" style="background-color:#16A34A;border-color:#16A34A;color:#ffffff">New</span>')
        // Escaped, and the bad colour never reaches the page: the neutral style instead.
        ->toContain('<span class="v2-badge v2-badge-label">&lt;b&gt;Eid&lt;/b&gt;</span>')
        ->not->toContain('<b>Eid</b>')
        ->not->toContain('background-image:url(x)')
        ->toContain('<span class="v2-badge v2-badge-label">Hot</span>')
        // Three pills at most.
        ->not->toContain('Fourth');
});

it('keeps three pills at most with the sale badge first', function () {
    $product = FakeErp::productBody('on-sale', 'S-1', true, ['name' => 'On Sale', 'labels' => [
        ['key' => 'a', 'name' => 'First', 'background' => '#111111', 'color' => '#ffffff'],
        ['key' => 'b', 'name' => 'Second', 'background' => '#111111', 'color' => '#ffffff'],
        ['key' => 'c', 'name' => 'Third', 'background' => '#111111', 'color' => '#ffffff'],
    ]]);
    $product['variants'][0]['compare_at_price'] = FakeErp::moneyBody('2990.00');

    homeSectionShop([['key' => 'sale', 'kind' => 'products', 'title' => 'Sale', 'limit' => 12, 'browse' => null, 'products' => [$product]]]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('v2-badge-disc')->toContain('>First</span>')->toContain('>Second</span>')->not->toContain('>Third</span>')
        ->and(substr_count($html, 'class="v2-badge '))->toBe(3);
});

it('draws products without labels as before', function () {
    homeSectionShop([
        ['key' => 'new_arrivals', 'kind' => 'products', 'title' => 'New Arrivals', 'limit' => 12, 'browse' => ['sort' => 'newest'], 'products' => homeSectionProducts('Plain', 2)],
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('Plain 1')->toContain('Plain 2')->not->toContain('v2-badge-label')
        ->and(Catalog::labels(['labels' => 'nonsense']))->toBe([])
        ->and(Catalog::labels([]))->toBe([]);
});

it('keeps the home page\'s own lists when Banij has no home page (404)', function () {
    $erp = FakeErp::shop([FakeErp::productBody('fallback-product', 'FB-1', true, ['name' => 'Fallback Product'])]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        ->toContain('id="shop-by-category-title"')
        ->toContain('id="trending-title"')
        ->toContain('id="newest"')
        ->toContain('Fallback Product')
        ->not->toContain('grid-six');

    // The 404 is remembered for a while: the next visit does not ask again.
    $this->get('/')->assertOk();
    expect($erp->calls('GET', '/home'))->toHaveCount(1);
});

it('keeps the home page\'s own lists when Banij sends no sections', function () {
    homeSectionShop([]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('id="trending-title"')->toContain('id="shop-by-category-title"')->toContain('Fallback Product');
});

it('keeps the home page\'s own lists when every section is empty or unknown', function () {
    homeSectionShop([
        ['key' => 'trending', 'kind' => 'products', 'title' => 'Empty', 'limit' => 12, 'browse' => null, 'products' => []],
        ['key' => 'mystery', 'kind' => 'banner', 'title' => 'Unknown kind', 'limit' => 12, 'browse' => null],
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('id="trending-title"')->toContain('Fallback Product')->not->toContain('Unknown kind');
});

it('keeps the home page\'s own lists when Banij fails', function () {
    FakeErp::shop([FakeErp::productBody('fallback-product', 'FB-1', true, ['name' => 'Fallback Product'])])
        ->on('GET /home', fn () => [500, ['error' => ['code' => 'server_error', 'message' => 'Boom']]]);

    expect($this->get('/')->assertOk()->getContent())->toContain('id="trending-title"')->toContain('Fallback Product');
});

it('lists featured products and flash deals when a View all asks for them', function () {
    $erp = FakeErp::shop([FakeErp::productBody()]);

    $html = $this->get('/products?featured=1&flash_deal=1&sort=newest')->assertOk()->getContent();

    $query = $erp->calls('GET', '/products')[0]['query'];
    expect($query)->toContain('featured=true')->toContain('flash_deal=true')->toContain('sort=newest')
        // Sorting or filtering keeps them.
        ->and($html)->toContain('<input type="hidden" name="featured" value="1">')->toContain('<input type="hidden" name="flash_deal" value="1">');
});
