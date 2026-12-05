<?php

use Tests\Support\FakeErp;

/*
 * The product page's Description tab: Banij's formatted description, cleaned
 * again here, or the plain description as paragraphs when that is all there is.
 */

/** The cotton-panjabi page, with the description fields given. */
function productDescriptionPage(array $fields): string
{
    FakeErp::shop([FakeErp::productBody('cotton-panjabi', overrides: $fields)]);

    return test()->get('/product/cotton-panjabi')->assertOk()->getContent();
}

/** What the Description tab panel holds. */
function productDescriptionPanel(string $page): string
{
    return preg_match('#<div id="description"[^>]*>(.*?)</div>\s*<div id="reviews"#s', $page, $match) === 1 ? $match[1] : '';
}

it('shows the formatted description: headings, lists, a table and alignment', function () {
    $page = productDescriptionPage([
        'description' => 'Fabric. Soft cotton.',
        'description_html' => '<h2>Fabric</h2><p style="text-align: center">Soft <strong>cotton</strong>, <s>polyester</s>.</p>'
            .'<ul><li><p>Breathable</p></li><li><p>Machine washable</p></li></ul>'
            .'<table><tbody><tr><th><p>Size</p></th><th><p>Chest</p></th></tr><tr><td><p>M</p></td><td><p>40 in</p></td></tr></tbody></table>',
    ]);

    $panel = productDescriptionPanel($page);

    expect($page)->toContain('id="tab-description"')->toContain('css/pages.css')
        ->and($panel)->toContain('<h2>Fabric</h2>')
        ->toContain('<p style="text-align: center">Soft <strong>cotton</strong>, <s>polyester</s>.</p>')
        ->toContain('<li><p>Breathable</p></li>')
        ->toContain('<th><p>Size</p></th>')
        ->toContain('<td><p>40 in</p></td>');
});

it('cleans the formatted description again, whatever reaches the shop', function () {
    $panel = productDescriptionPanel(productDescriptionPage([
        'description_html' => '<p onclick="steal()">Hello<script>alert(1)</script></p><p><a href="javascript:alert(1)">click</a> <a href="https://example.com" onmouseover="x()">safe</a></p><iframe src="https://evil.test"></iframe><img src=x onerror="alert(1)">',
    ]));

    expect($panel)->toContain('<p>Hello</p>')
        ->toContain('<a href="https://example.com" target="_blank" rel="noopener noreferrer nofollow">safe</a>')
        ->not->toContain('script')
        ->not->toContain('onclick')
        ->not->toContain('onmouseover')
        ->not->toContain('onerror')
        ->not->toContain('javascript:')
        ->not->toContain('iframe')
        ->not->toContain('<img');
});

it('shows the plain description as paragraphs when there is no formatted one', function () {
    $panel = productDescriptionPanel(productDescriptionPage([
        'description' => "First paragraph <b>not bold</b>.\n\nSecond line one\nSecond line two",
        'description_html' => null,
    ]));

    expect($panel)->toContain('<p>First paragraph &lt;b&gt;not bold&lt;/b&gt;.</p>')
        ->toMatch('#<p>Second line one<br>\s*Second line two</p>#');
});

it('falls back to the plain description when the formatted one cleans to nothing', function () {
    $panel = productDescriptionPanel(productDescriptionPage([
        'description' => 'Plain words.',
        'description_html' => '<p><script>alert(1)</script></p>',
    ]));

    expect($panel)->toContain('<p>Plain words.</p>')->not->toContain('script');
});

it('hides the Description tab when there is no description at all', function () {
    $page = productDescriptionPage(['description' => '', 'description_html' => null]);

    expect($page)->not->toContain('id="tab-description"')
        ->not->toContain('id="description"')
        ->toContain('id="tab-reviews" class="pd-tab is-on"');
});
