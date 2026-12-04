<?php

use Tests\Support\FakeErp;

function aboutShop(array $branding): void
{
    FakeErp::shop([], ['branding' => ['primary_color' => '#112233', 'secondary_color' => '#aa5500', 'logo_url' => null, 'banner_url' => null, 'tagline' => null, ...$branding]]);
}

it('shows the about text with its formatting, cleaned again here', function () {
    aboutShop(['about' => 'Our story', 'about_html' => '<h2>Our story</h2><p>Made in <strong>Mirpur</strong>.<script>alert(1)</script></p><p onclick="x()">Hi</p>']);

    expect($this->get('/about')->assertOk()->getContent())
        ->toContain('<h2 id="part-1">Our story</h2>')
        ->toContain('<strong>Mirpur</strong>')
        ->not->toContain('alert(1)')
        ->not->toContain('onclick="x()"');
});

it('works with an older Banij that sends plain words only', function () {
    aboutShop(['about' => "First line.\n\nSecond & last line."]);

    expect($this->get('/about')->assertOk()->getContent())
        ->toContain('<p>First line.</p>')
        ->toContain('<p>Second &amp; last line.</p>');
});

it('says so when there is no about text', function () {
    aboutShop(['about' => null, 'about_html' => null]);

    expect($this->get('/about')->assertOk()->getContent())
        ->toContain('doc-empty')->toContain('Welcome to Test Shop.')->not->toContain('class="rt');
});
