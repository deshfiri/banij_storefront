<?php

use App\Services\Site;
use Tests\Support\FakeErp;

/*
| The home page slider: the slides Banij keeps for the shop, in its order.
*/

function sliderSlides(int $count): array
{
    return array_map(static fn (int $n): array => [
        'image_url' => 'https://cdn.shop.test/slide-'.$n.'.webp',
        'mobile_image_url' => $n === 1 ? 'https://cdn.shop.test/slide-1-phone.webp' : null,
        'link_url' => $n === 2 ? '/category/panjabi' : null,
        'title' => 'Eid sale '.$n,
    ], range(1, $count));
}

it('shows every slide in order, the first at once and the rest lazily, with dots to choose one', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')], [
        'branding' => ['banner_url' => 'https://cdn.shop.test/banner.png', 'slides' => sliderSlides(3)],
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        ->toContain('data-hero-slider')
        ->toContain('hero-slider is-multi')
        ->toContain('<source media="(max-width:600px)" srcset="https://cdn.shop.test/slide-1-phone.webp">')
        ->toContain('href="/category/panjabi"')
        ->toContain('alt="Eid sale 3"')
        ->toContain('aria-label="Slide 2 of 3"')
        ->toContain('aria-label="Show slide 3"')
        // Slides replace the single banner, never both.
        ->not->toContain('https://cdn.shop.test/banner.png');

    expect(strpos($html, 'slide-1.webp'))->toBeLessThan(strpos($html, 'slide-2.webp'))
        ->and(strpos($html, 'slide-2.webp'))->toBeLessThan(strpos($html, 'slide-3.webp'));

    preg_match_all('/<img src="https:\/\/cdn\.shop\.test\/slide-\d\.webp"[^>]*>/', $html, $images);
    expect($images[0])->toHaveCount(3)
        ->and($images[0][0])->toContain('fetchpriority="high"')->not->toContain('loading="lazy"')
        ->and($images[0][1])->toContain('loading="lazy"');

    expect(substr_count($html, 'class="hero-dot"'))->toBe(3);
});

it('shows one slide without dots', function () {
    FakeErp::shop([], ['branding' => ['banner_url' => 'https://cdn.shop.test/banner.png', 'slides' => sliderSlides(1)]]);
    $one = $this->get('/')->getContent();
    expect($one)->toContain('slide-1.webp')->not->toContain('hero-dot')->not->toContain('is-multi');
});

it('keeps the single banner when there are no slides', function () {
    FakeErp::shop([], ['branding' => ['banner_url' => 'https://cdn.shop.test/banner.png', 'slides' => []]]);
    expect($this->get('/')->getContent())->toContain('https://cdn.shop.test/banner.png')->not->toContain('data-hero-slider');
});

it('keeps the text banner for a shop with neither slides nor a banner', function () {
    FakeErp::shop([], ['branding' => ['slides' => null]]);

    expect($this->get('/')->getContent())->toMatch('/<div id="banner-fallback" class="v2-hero"\s*>/')->not->toContain('data-hero-slider');
});

it('takes only safe slides: an image address on the web, a vetted link, ten at most', function () {
    $slides = Site::slides([
        ['image_url' => 'javascript:alert(1)', 'title' => 'bad image'],
        ['image_url' => 'https://cdn.shop.test/a.webp', 'mobile_image_url' => 'data:image/png;base64,AAAA', 'link_url' => 'javascript:alert(1)', 'title' => '  Spring  '],
        ['image_url' => 'https://cdn.shop.test/b.webp', 'link_url' => 'https://elsewhere.example/sale'],
        'not a slide',
        ...array_fill(0, 12, ['image_url' => 'https://cdn.shop.test/c.webp']),
    ]);

    expect($slides)->toHaveCount(10)
        ->and($slides[0])->toBe(['image' => 'https://cdn.shop.test/a.webp', 'mobile_image' => null, 'link' => null, 'alt' => 'Spring'])
        ->and($slides[1]['link'])->toBe(['url' => 'https://elsewhere.example/sale', 'external' => true])
        ->and(Site::slides('nonsense'))->toBe([]);
});

it('ships the slider behaviour in the shop script, not inline', function () {
    $js = file_get_contents(public_path('assets/js/app.js'));

    expect($js)->toContain('[data-hero-slider]')->toContain('prefers-reduced-motion')->toContain('visibilitychange')->toContain('touchend');
});
