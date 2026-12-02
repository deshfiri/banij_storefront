<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ProductReview;
use App\Services\Catalog;
use App\Services\Reviews;
use App\Support\ReviewPhotos;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * A customer reviewing a product they received. Only a signed-in customer whose
 * delivered order held the product may, and only once per product.
 */
class ReviewController extends Controller
{
    public function __construct(private readonly Catalog $catalog, private readonly Reviews $reviews) {}

    public function store(Request $request, string $slug): RedirectResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();
        $product = $this->catalog->product($slug);

        abort_if($product === null, 404);

        // The product's own slug, not the address it was reached by (an id
        // works too): one review per product, whichever address was used.
        $slug = is_string($product['slug'] ?? null) && $product['slug'] !== '' ? $product['slug'] : $slug;
        $back = route('products.show', ['slug' => $slug]).'#reviews';

        $skus = array_values(array_filter(array_map(static fn ($v) => is_array($v) ? (string) ($v['sku'] ?? '') : '', (array) ($product['variants'] ?? []))));
        $eligible = $this->reviews->eligibility($customer, $skus);

        if ($eligible === null) {
            flash_message('error', t('reviews.error.not_delivered'));

            return redirect($back);
        }

        if ($this->reviews->reviewed($customer, $slug) !== null) {
            flash_message('info', t('reviews.posted'));

            return redirect($back);
        }

        $rating = (int) request_string($request, 'rating');
        $title = mb_substr(request_string($request, 'title'), 0, 120);
        $body = trim(mb_substr((string) $request->input('body', ''), 0, 2000));
        $errors = [];

        if ($rating < 1 || $rating > 5) {
            $errors['rating'] = t('reviews.error.rating');
        }

        if (mb_strlen($body) < 10) {
            $errors['body'] = t('reviews.error.body');
        }

        // Photos: at most five, each a picture of at most 5 MB.
        $files = array_values(array_filter((array) $request->file('photos', []), static fn ($f) => $f instanceof UploadedFile));

        if (count($files) > ReviewPhotos::MAX_PHOTOS) {
            $errors['photos'] = t('reviews.photos.too_many', ['n' => num((string) ReviewPhotos::MAX_PHOTOS)]);
        } else {
            foreach ($files as $file) {
                $problem = ReviewPhotos::problem($file);

                if ($problem !== null) {
                    $errors['photos'] = t('reviews.photos.'.$problem);
                    break;
                }
            }
        }

        if ($errors !== []) {
            return redirect($back)->withErrors($errors, 'review')->withInput($request->only('rating', 'title', 'body'));
        }

        $photos = array_values(array_filter(array_map(static fn (UploadedFile $file) => ReviewPhotos::store($file), $files)));

        try {
            ProductReview::query()->create([
                'customer_id' => $customer->id,
                'product_slug' => $slug,
                'order_public_id' => $eligible['order'],
                'sku' => $eligible['sku'],
                'rating' => $rating,
                'title' => $title !== '' ? $title : null,
                'body' => $body,
                'author_name' => $customer->name,
                'photos' => $photos !== [] ? $photos : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A second click that raced the first: that one was kept.
            ReviewPhotos::delete($photos);
        } catch (Throwable $throwable) {
            ReviewPhotos::delete($photos);

            throw $throwable;
        }

        flash_message('success', t('reviews.posted'));

        return redirect($back);
    }
}
