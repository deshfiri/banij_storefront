<?php

use App\Support\CategoryIcon;

/*
 * The icon a category without a picture gets: one a shopper recognises from
 * its name, distinct from its neighbours, never a guess on half a word.
 */

it('draws every icon a rule can choose', function () {
    expect(array_diff(CategoryIcon::chosen(), CategoryIcon::keys()))->toBe([]);
});

it('gives each category in a row its own icon', function () {
    $row = ['Cookware', 'Kitchen Appliances', 'Home Decor', 'Cleaning Supplies', 'Household Essentials', 'Health Devices', 'Fitness & Wellness', 'Tools', 'Hand Tools'];

    $icons = array_map(CategoryIcon::key(...), $row);

    expect($icons)->not->toContain(CategoryIcon::FALLBACK)
        ->and(array_unique($icons))->toHaveCount(count($row));
});

it('prefers the specific name to the general word in it', function (string $name, string $icon) {
    expect(CategoryIcon::key($name))->toBe($icon);
})->with([
    ['Car Care', 'car-wash'],
    ['Car Seats', 'car-seat'],
    ['Kitchen Tools', 'whisk'],
    ['Beauty Tools', 'brush'],
    ['Power Tools', 'drill'],
    ['Vacuum Cleaners', 'vacuum'],
    ['Pet Food', 'pet-bowl'],
    ['Food Storage', 'container'],
    ['Baby Toys', 'rattle'],
    ['Outdoor Toys', 'kite'],
    ['Women\'s Shoes', 'heel'],
    ['T-Shirts', 'tshirt'],
    ['Polo Shirts', 'shirt'],
    ['Oils & Lubricants', 'oil-can'],
    ['Oil', 'oil-bottle'],
]);

it('never matches half a word', function (string $name, string $icon) {
    expect(CategoryIcon::key($name))->toBe($icon);
})->with([
    ['Rugs & Carpets', 'rug'],
    ['Panjabi & Kurtas', 'kurta'],
    ['Party Supplies', 'party'],
    ['Maternity Care', 'heart'],
    ['Smartwatches & Wearables', 'smartwatch'],
    ['Bedding', 'bed-double'],
]);

it('gives a name it does not know the shopping bag, as a complete icon', function () {
    expect(CategoryIcon::key('Miscellaneous'))->toBe(CategoryIcon::FALLBACK)
        ->and(CategoryIcon::svg('Miscellaneous'))->toStartWith('<svg viewBox="0 0 24 24"')->toEndWith('</svg>')
        ->and(CategoryIcon::svg('Cookware'))->toContain('aria-hidden="true"');
});
