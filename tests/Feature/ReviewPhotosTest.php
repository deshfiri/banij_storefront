<?php

use App\Models\Customer;
use App\Models\ProductReview;
use App\Support\ReviewPhotos;
use Illuminate\Http\UploadedFile;
use Tests\Support\FakeErp;

beforeEach(function () {
    FakeErp::shop([FakeErp::productBody('cotton-panjabi')]);
    $this->me = Customer::query()->create(['name' => 'Nusrat Jahan', 'mobile' => '01712345678', 'email' => 'n@example.com', 'password' => 'secret-pass-1']);
    storefrontRememberedOrder()->update(['customer_id' => $this->me->id, 'status' => 'delivered']);
    $this->actingAs($this->me);
});

afterEach(function () {
    foreach (ProductReview::query()->pluck('photos')->filter() as $paths) {
        ReviewPhotos::delete($paths);
    }
});

function storefrontReviewWith(array $photos)
{
    return test()->withSession(['_token' => 'tok'])->post('/product/cotton-panjabi/reviews', [
        '_token' => 'tok', 'rating' => '5', 'body' => 'Lovely panjabi, looks just like the photos.', 'photos' => $photos,
    ]);
}

it('keeps up to five photos with a review, redrawn as JPEG, and shows them beside it', function () {
    storefrontReviewWith([UploadedFile::fake()->image('front.png', 2400, 1800), UploadedFile::fake()->image('back.jpg', 800, 800)])
        ->assertRedirect(route('products.show', ['slug' => 'cotton-panjabi']).'#reviews');

    $photos = ProductReview::query()->sole()->photos;

    expect($photos)->toHaveCount(2);

    foreach ($photos as $path) {
        expect($path)->toStartWith('uploads/reviews/')->toEndWith('.jpg')->and(is_file(public_path($path)))->toBeTrue();
        [$w, $h, $type] = getimagesize(public_path($path));
        expect(max($w, $h))->toBeLessThanOrEqual(1600)->and($type)->toBe(IMAGETYPE_JPEG);
    }

    expect($this->get('/product/cotton-panjabi')->getContent())->toContain('class="pd-rev-photos"')->toContain(asset($photos[0]));
});

it('refuses a sixth photo', function () {
    $six = array_map(fn ($n) => UploadedFile::fake()->image("p$n.jpg", 50, 50), range(1, 6));

    storefrontReviewWith($six)->assertSessionHasErrors(['photos'], null, 'review');
    expect(ProductReview::query()->count())->toBe(0);
});

it('refuses a photo over 5 MB, and a file that is not a picture', function () {
    storefrontReviewWith([UploadedFile::fake()->image('big.jpg', 50, 50)->size(5 * 1024 + 1)])->assertSessionHasErrors(['photos'], null, 'review');
    storefrontReviewWith([UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')])->assertSessionHasErrors(['photos'], null, 'review');

    expect(ProductReview::query()->count())->toBe(0);
});
