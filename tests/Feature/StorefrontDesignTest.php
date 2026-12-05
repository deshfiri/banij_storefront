<?php

use Tests\Support\FakeErp;

it('draws the home page from what the ERP sends', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')], [
        'branding' => ['logo_url' => 'https://cdn.shop.test/logo.png', 'banner_url' => 'https://cdn.shop.test/banner.png'],
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        ->toContain('https://cdn.shop.test/banner.png')
        ->toContain('https://cdn.shop.test/logo.png')
        ->toContain('Good things')
        ->toContain('Cotton Panjabi')
        ->toContain('/category/panjabi')
        ->toContain('hello@shop.test')
        ->toContain('01700000000')
        ->toContain('assets/img/pay-with.webp');   // the footer's payment badges
});

it('keeps nothing from the design that it was drawn on', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);

    expect($this->get('/')->assertOk()->getContent())
        ->not->toContain('minimindsplay')
        ->not->toContain('Mini Minds')
        ->not->toContain('Smart Education Board')
        ->not->toContain('STEM & Robotics');
});

it('shows no category navigation or tiles when neither the ERP nor its products have categories', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi', 'FW-1-M', true, ['categories' => []])])
        ->on('GET /categories', fn () => [200, ['data' => [], 'meta' => ['has_more' => false, 'next_cursor' => null]]]);

    expect($this->get('/')->assertOk()->getContent())
        ->not->toContain('category-navigation')
        ->not->toContain('shop-by-category-title');
});

it('takes the categories from the products when the ERP lists none of its own', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi', 'FW-1-M', true, ['categories' => [['id' => '01G', 'slug' => 'gadgets', 'name' => 'Gadgets']]])])
        ->on('GET /categories', fn () => [200, ['data' => [], 'meta' => ['has_more' => false, 'next_cursor' => null]]]);

    expect($this->get('/')->assertOk()->getContent())
        ->toContain('/category/gadgets')
        ->toContain('Gadgets');
});

it('shows related products in complete pairs up to six', function (int $available, int $shown) {
    $products = [FakeErp::productBody('cotton-panjabi')];
    for ($i = 1; $i <= $available; $i++) {
        $products[] = FakeErp::productBody('related-'.$i, 'RELATED-'.$i);
    }
    FakeErp::shop($products);

    $expected = array_slice(array_column($products, 'slug'), 1, $shown);
    $response = $this->get('/product/cotton-panjabi')->assertOk()
        ->assertViewHas('related', fn (array $related) => array_column($related, 'slug') === $expected);

    if ($shown === 0) {
        $response->assertDontSee('id="related-title"', false);
    } else {
        $response->assertSee('id="related-title"', false);
    }
})->with([[1, 0], [3, 2], [5, 4], [8, 6]]);

it('lets a short category list stay put', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')])
        ->on('GET /categories', fn () => [200, ['data' => storefrontCategories(3), 'meta' => ['has_more' => false, 'next_cursor' => null]]]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('category-marquee--static');
    expect(substr_count($html, 'class="category-marquee__group"'))->toBe(1);
});

it('loops a long category list', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')])
        ->on('GET /categories', fn () => [200, ['data' => storefrontCategories(9), 'meta' => ['has_more' => false, 'next_cursor' => null]]]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->not->toContain('category-marquee--static');
    expect(substr_count($html, 'class="category-marquee__group"'))->toBe(2);
});

it('shows up to twelve categories in the home grid and ten in the category menu', function () {
    FakeErp::shop()->on('GET /categories', fn () => [200, [
        'data' => storefrontCategories(15),
        'meta' => ['has_more' => false, 'next_cursor' => null],
    ]]);

    $html = $this->get('/')->assertOk()->getContent();
    $section = str($html)->after('aria-labelledby="shop-by-category-title"')->before('</section>')->toString();
    $menu = str($html)->after('class="category-navigation cat-nav-wrap"')->before('</nav>')->toString();

    expect(substr_count($section, 'class="cat-tile"'))->toBe(12);
    expect($section)->toContain('/category/category-12')->not->toContain('/category/category-13');
    expect($menu)->toContain('/category/category-10')->not->toContain('/category/category-11');
});

it('shows a message queued for the visitor', function () {
    FakeErp::shop();

    storefrontGet($this, '/cart', ['storefront_messages' => [['type' => 'success', 'message' => 'Added to your cart.']]])
        ->assertOk()
        ->assertSee('flash flash-success', false)
        ->assertSee('Added to your cart.');
});

it('shows existing return history without offering to start a return from the order page', function () {
    FakeErp::shop()->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody([
        'status' => 'delivered',
        'returnable' => ['eligible' => true],
        'returns' => [['status' => 'pending']],
    ])]);
    $order = storefrontRememberedOrder();

    storefrontGet($this, '/order/01ORDER', ['orders' => [$order->public_id => $order->access_token]])
        ->assertOk()
        ->assertSee('Your returns')
        ->assertDontSee('Start a return');
});

it('does not take Laravel\'s own flash data for a visitor message', function () {
    FakeErp::shop();

    storefrontGet($this, '/cart', ['_flash' => ['old' => ['status'], 'new' => []]])
        ->assertOk();
});

it('titles the home page with the shop and its tagline, and keeps other pages as "Page · Shop"', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')], ['branding' => ['tagline' => 'Bringing unity to your everyday needs!']]);

    expect($this->get('/')->assertOk()->getContent())
        ->toContain('<title>Test Shop – Bringing unity to your everyday needs!</title>')
        ->toContain('<meta name="description" content="Bringing unity to your everyday needs!">')
        ->and($this->get('/products')->assertOk()->getContent())->toContain('<title>All products · Test Shop</title>');
});

it('titles the home page with the shop alone when it has no tagline', function () {
    FakeErp::shop([], ['branding' => ['tagline' => null]]);

    expect($this->get('/')->assertOk()->getContent())->toContain('<title>Test Shop</title>')->not->toContain('<meta name="description"');
});
