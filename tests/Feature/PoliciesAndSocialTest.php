<?php

use Tests\Support\FakeErp;

beforeEach(fn () => FakeErp::shop([FakeErp::productBody('cotton-panjabi')]));

it('has the three policy pages, and says a page is coming until Banij sends its words', function (string $url, string $title, string $demo) {
    expect($this->get($url)->assertOk()->getContent())
        ->toContain($title)
        ->toContain('Test Shop')
        ->toContain('This page is coming soon')
        ->toContain(route('contact'))
        // The demo wording the storefront once had is gone for good.
        ->not->toContain($demo);
})->with([
    ['/privacy-policy', 'Privacy Policy', 'We do not sell your personal information'],
    ['/terms-of-service', 'Terms of Service', 'Prices are shown in Bangladeshi Taka'],
    ['/delivery-return-policy', 'Delivery &amp; Return Policy', 'The delivery charge depends on your district'],
]);

it('shows the policy pages in Bangla', function () {
    expect($this->withUnencryptedCookies(['sf_locale' => 'bn'])->get('/privacy-policy')->assertOk()->getContent())
        ->toContain('গোপনীয়তা নীতি')->toContain('এই পাতা শিগগিরই আসছে')
        ->not->toContain('আমরা আপনার ব্যক্তিগত তথ্য কারো কাছে বিক্রি করি না');
});

it('links the policies from the footer, five links at most a column', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain(route('policy.privacy'))->toContain(route('policy.terms'))->toContain(route('policy.delivery'));

    preg_match_all('#<ul class="ft-acc-body">(.*?)</ul>#s', $html, $columns);
    foreach ($columns[1] as $column) {
        expect(substr_count($column, '<li>'))->toBeLessThanOrEqual(5);
    }
});

it('shows only the social pages that are set, and makes a WhatsApp number a link', function () {
    config(['storefront.social' => ['facebook' => 'https://facebook.com/testshop', 'instagram' => null, 'whatsapp' => '01712-345678', 'x' => 'javascript:alert(1)']]);

    $html = $this->get('/')->getContent();

    expect($html)->toContain('href="https://facebook.com/testshop"')
        ->toContain('href="https://wa.me/8801712345678"')
        ->not->toContain('ft-social-instagram')
        ->not->toContain('javascript:alert');
});

it('hides the social row when none is set', function () {
    config(['storefront.social' => []]);

    expect($this->get('/')->getContent())->not->toContain('class="ft-social"');
});

it('takes Banij webhooks at /webhooks/banij-api, and still at both older addresses', function () {
    expect(route('webhooks.banij', [], false))->toBe('/webhooks/banij-api')
        ->and(route('webhooks.banij-previous', [], false))->toBe('/webhook/banij-api')
        ->and(route('webhooks.feriwala', [], false))->toBe('/webhooks/feriwala');

    // Unsigned, so refused — but answered by the webhook receiver, not a 404.
    expect($this->postJson('/webhooks/banij-api', ['event' => 'product.updated'])->status())->not->toBe(404)
        ->and($this->postJson('/webhook/banij-api', ['event' => 'product.updated'])->status())->not->toBe(404);
});
