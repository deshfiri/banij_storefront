<?php

use App\Services\LogoPalette;
use App\Services\Theme;
use App\Support\Colour;
use Tests\Support\FakeErp;

/** A PNG logo: a white canvas with a block of `$main` and a smaller block of `$second`. */
function logoPng(string $main, ?string $second = null, bool $transparent = false): string
{
    $img = imagecreatetruecolor(200, 100);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, $transparent ? imagecolorallocatealpha($img, 0, 0, 0, 127) : imagecolorallocate($img, 255, 255, 255));
    imagefilledrectangle($img, 20, 20, 120, 80, imagecolorallocate($img, ...Colour::rgb($main)));

    if ($second !== null) {
        imagefilledrectangle($img, 140, 30, 180, 70, imagecolorallocate($img, ...Colour::rgb($second)));
    }

    ob_start();
    imagepng($img);
    imagedestroy($img);

    return (string) ob_get_clean();
}

/** The value a page's theme block gives a token, e.g. `--red`. */
function themeToken(string $html, string $token): ?string
{
    return preg_match('/<style>:root\{[^}]*'.preg_quote($token, '/').':([^;]+);/', $html, $m) === 1 ? $m[1] : null;
}

it('paints the shop in the colours picked in the admin panel', function () {
    FakeErp::shop([], ['branding' => ['primary_color' => '#0f766e', 'secondary_color' => '#7c3aed']]);

    $html = $this->get('/')->assertOk()->getContent();

    expect(themeToken($html, '--red'))->toBe('#0f766e')
        ->and(themeToken($html, '--accent'))->toBe('#7c3aed')
        ->and(themeToken($html, '--brand-rgb'))->toBe('15,118,110')
        ->and($html)->toContain('<meta name="theme-color" content="#0f766e">');
});

it('takes the colours from the logo when none were picked', function () {
    $erp = FakeErp::shop([], ['branding' => ['primary_color' => '#111111', 'secondary_color' => '#f97316', 'logo_url' => 'https://cdn.shop.test/logo.png']]);
    $erp->on('GET /logo.png', fn () => [200, logoPng('#1d4ed8', '#16a34a'), ['Content-Type' => 'image/png']]);

    $html = $this->get('/')->assertOk()->getContent();

    expect(themeToken($html, '--red'))->toBe('#1d4ed8')
        ->and(themeToken($html, '--accent'))->toBe('#16a34a');

    // Read once, then remembered for that logo.
    $this->get('/products')->assertOk();
    expect($erp->calls('GET', '/logo.png'))->toHaveCount(1);
});

it('keeps a picked colour over the logo', function () {
    $erp = FakeErp::shop([], ['branding' => ['primary_color' => '#be185d', 'secondary_color' => '#f97316', 'logo_url' => 'https://cdn.shop.test/logo.png']]);
    $erp->on('GET /logo.png', fn () => [200, logoPng('#1d4ed8'), ['Content-Type' => 'image/png']]);

    $html = $this->get('/')->assertOk()->getContent();

    expect(themeToken($html, '--red'))->toBe('#be185d')
        ->and(themeToken($html, '--accent'))->toBe('#be185d')
        ->and($erp->calls('GET', '/logo.png'))->toBeEmpty();
});

it('falls back to the storefront red without a picked colour or a logo', function () {
    FakeErp::shop([], ['branding' => ['primary_color' => '#111111', 'secondary_color' => '#f97316']]);

    expect(themeToken($this->get('/')->assertOk()->getContent(), '--red'))->toBe(Theme::DEFAULT_PRIMARY);
});

it('still draws the page when the logo cannot be read', function () {
    $erp = FakeErp::shop([], ['branding' => ['primary_color' => '#111111', 'secondary_color' => '#f97316', 'logo_url' => 'https://cdn.shop.test/logo.png']]);
    $erp->on('GET /logo.png', fn () => [200, 'not an image', ['Content-Type' => 'image/png']]);

    expect(themeToken($this->get('/')->assertOk()->getContent(), '--red'))->toBe(Theme::DEFAULT_PRIMARY);
});

it('keeps text readable on a pale shop colour', function () {
    FakeErp::shop([], ['branding' => ['primary_color' => '#fde047']]);

    $html = $this->get('/')->assertOk()->getContent();

    expect(themeToken($html, '--on-red'))->toBe('#111111')
        ->and(Colour::contrast(themeToken($html, '--red-ink'), '#ffffff'))->toBeGreaterThanOrEqual(4.5);
});

it('reads a logo with a transparent background', function () {
    expect(LogoPalette::extract(logoPng('#dc2626', null, true)))->toBe(['primary' => '#dc2626', 'secondary' => null]);
});

it('reads the colours an SVG logo names', function () {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><rect fill="#ffffff"/><path fill="#7c3aed"/><path fill="#7c3aed"/><path style="fill:#f59e0b"/></svg>';

    expect(LogoPalette::extract($svg))->toBe(['primary' => '#7c3aed', 'secondary' => '#f59e0b']);
});

it('gives a black-and-white logo its dark ink, and a blank one nothing', function () {
    expect(LogoPalette::extract(logoPng('#111111'))['primary'] ?? null)->toBe('#111111')
        ->and(LogoPalette::extract(logoPng('#ffffff')))->toBeNull();
});
