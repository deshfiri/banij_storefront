<?php

use App\Models\Customer;
use App\Models\ProductReview;
use Tests\Support\FakeErp;

beforeEach(function () {
    $this->erp = FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);
});

/** A customer with an order holding FW-1-M (from the cotton-panjabi page), in the given state. */
function storefrontReviewer(string $status = 'delivered'): Customer
{
    $customer = Customer::query()->create(['name' => 'Nusrat Jahan', 'mobile' => '01712345678', 'email' => 'n@example.com', 'password' => 'secret-pass-1']);
    $order = storefrontRememberedOrder();
    $order->update(['customer_id' => $customer->id, 'status' => $status]);

    return $customer;
}

it('lets a customer whose order was delivered review the product', function () {
    $me = storefrontReviewer('delivered');
    $this->actingAs($me);

    expect($this->get('/product/cotton-panjabi')->getContent())->toContain('Write a review')->toContain('name="rating"');

    storefrontPost($this, '/product/cotton-panjabi/reviews', ['rating' => '5', 'title' => 'Lovely', 'body' => 'Soft cotton and a perfect fit.'])
        ->assertRedirect(route('products.show', ['slug' => 'cotton-panjabi']).'#reviews');

    $review = ProductReview::query()->sole();
    expect($review->rating)->toBe(5)->and($review->order_public_id)->toBe('01ORDER')->and($review->author_name)->toBe('Nusrat Jahan');

    $html = $this->get('/product/cotton-panjabi')->getContent();
    expect($html)->toContain('Soft cotton and a perfect fit.')->toContain('Bought this item')->toContain('5.0')->toContain('1 review')
        ->toContain('Review posted')->not->toContain('name="rating"');
});

it('does not let a customer review before delivery, or twice', function () {
    $me = storefrontReviewer('confirmed');
    $this->actingAs($me);

    expect($this->get('/product/cotton-panjabi')->getContent())->toContain('Customer reviews')->not->toContain('name="rating"');

    storefrontPost($this, '/product/cotton-panjabi/reviews', ['rating' => '4', 'body' => 'Trying to review too early.']);
    expect(ProductReview::query()->count())->toBe(0);

    $me->orders()->update(['status' => 'delivered']);
    storefrontPost($this, '/product/cotton-panjabi/reviews', ['rating' => '4', 'body' => 'Now it has arrived, nice.']);
    storefrontPost($this, '/product/cotton-panjabi/reviews', ['rating' => '1', 'body' => 'A second review should not count.']);

    expect(ProductReview::query()->count())->toBe(1);
});

it('asks for a rating and a few words', function () {
    $this->actingAs(storefrontReviewer());

    storefrontPost($this, '/product/cotton-panjabi/reviews', ['rating' => '0', 'body' => 'Hi'])->assertSessionHasErrors(['rating', 'body'], null, 'review');
    expect(ProductReview::query()->count())->toBe(0);
});

it('asks a visitor to sign in to review', function () {
    expect($this->get('/product/cotton-panjabi')->getContent())->toContain('Customer reviews')->toContain('No reviews yet');

    storefrontPost($this, '/product/cotton-panjabi/reviews', ['rating' => '5', 'body' => 'Not signed in at all.'])->assertRedirect(route('login'));
});

it('links each item of a delivered order to its review', function () {
    $me = storefrontReviewer('delivered');
    $this->erp->on('GET /orders/01ORDER', fn () => [200, FakeErp::orderBody(['status' => 'delivered'])]);

    $this->actingAs($me)->get('/account/orders/01ORDER');

    expect($this->get('/order/01ORDER')->assertOk()->getContent())->toContain(route('products.show', ['slug' => 'cotton-panjabi']).'#reviews');
});
