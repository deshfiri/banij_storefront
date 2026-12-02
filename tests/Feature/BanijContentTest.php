<?php

use Tests\Support\FakeErp;

/*
 * What Banij keeps for the shop and the storefront shows: its policy pages,
 * About text, social links, favicon and category pictures.
 */

it('shows the policy text Banij keeps for every website, with this shop filled in', function () {
    FakeErp::shop([], ['pages' => ['privacy_policy' => ['en' => ":shop keeps your details safe.\n\nWrite to :contact.", 'bn' => null], 'terms_of_service' => ['en' => null, 'bn' => null]]]);

    expect($this->get('/privacy-policy')->assertOk()->getContent())
        ->toContain('Test Shop keeps your details safe.')->toContain('Write to hello@shop.test · 01700000000.')
        ->not->toContain(':shop')->not->toContain('We do not sell your personal information');

    // A page Banij has nothing for keeps the standard wording.
    expect($this->get('/terms-of-service')->assertOk()->getContent())->toContain('Prices are shown in Bangladeshi Taka');
});

it('shows the Bangla wording to a Bangla visitor, and the English one when there is no Bangla', function () {
    FakeErp::shop([], ['pages' => [
        'privacy_policy' => ['en' => 'English privacy text.', 'bn' => 'বাংলা গোপনীয়তা লেখা।'],
        'delivery_return_policy' => ['en' => 'English delivery text.', 'bn' => null],
    ]]);

    expect($this->withUnencryptedCookies(['sf_locale' => 'bn'])->get('/privacy-policy')->getContent())
        ->toContain('বাংলা গোপনীয়তা লেখা।')->not->toContain('English privacy text.');
    expect($this->withUnencryptedCookies(['sf_locale' => 'bn'])->get('/delivery-return-policy')->getContent())
        ->toContain('English delivery text.');
});

it('shows Banij\'s social links, never one that is not https', function () {
    config(['storefront.social' => ['facebook' => 'https://facebook.com/from-env']]);
    FakeErp::shop([], ['social' => ['instagram' => 'https://instagram.com/mitu', 'telegram' => 'https://t.me/mitu', 'x' => 'javascript:alert(1)']]);

    expect($this->get('/')->assertOk()->getContent())
        ->toContain('https://instagram.com/mitu')->toContain('https://t.me/mitu')
        ->not->toContain('from-env')->not->toContain('javascript:alert');
});

it('falls back to the .env social links when Banij has none', function () {
    config(['storefront.social' => ['facebook' => 'https://facebook.com/from-env']]);
    FakeErp::shop();

    expect($this->get('/')->assertOk()->getContent())->toContain('https://facebook.com/from-env');
});

it('uses Banij\'s favicon', function () {
    FakeErp::shop([], ['branding' => ['favicon_url' => 'https://cdn.banij.test/icon.png', 'logo_url' => 'https://cdn.banij.test/logo.png']]);

    expect($this->get('/')->getContent())->toContain('<link rel="icon" href="https://cdn.banij.test/icon.png">');
});

it('uses the logo as the favicon when Banij has none', function () {
    FakeErp::shop([], ['branding' => ['logo_url' => 'https://cdn.banij.test/logo.png']]);

    expect($this->get('/')->getContent())->toContain('<link rel="icon" href="https://cdn.banij.test/logo.png">');
});

it('shows the picture Banij keeps for a category', function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')])
        ->on('GET /categories', fn () => [200, ['data' => [['id' => '01C', 'slug' => 'panjabi', 'name' => 'Panjabi', 'image_url' => 'https://cdn.banij.test/panjabi.jpg']], 'meta' => ['has_more' => false, 'next_cursor' => null]]]);

    expect($this->get('/')->assertOk()->getContent())->toContain('https://cdn.banij.test/panjabi.jpg');
});

it('shows a policy written with formatting, cleaned again, with the shop filled in escaped', function () {
    FakeErp::shop([], ['name' => 'Mitu & Co <Shop>', 'pages' => ['privacy_policy' => ['en' => '<h2>Your data</h2><p><strong>:shop</strong> keeps it safe.</p><ul><li>Never sold</li></ul><img src=x onerror=alert(1)><a href="javascript:alert(1)">bad link</a>', 'bn' => null]]]);

    $html = $this->get('/privacy-policy')->assertOk()->getContent();

    expect($html)->toContain('<h2>Your data</h2>')
        ->toContain('<strong>Mitu &amp; Co &lt;Shop&gt;</strong> keeps it safe.')
        ->toContain('<li>Never sold</li>')
        ->not->toContain('onerror')->not->toContain('javascript:alert')->not->toContain('<Shop>');
});
