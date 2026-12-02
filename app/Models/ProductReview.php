<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A customer's review of a product they received.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $product_slug
 * @property string $order_public_id
 * @property string $sku
 * @property int $rating 1–5
 * @property string|null $title
 * @property string $body
 * @property string $author_name
 * @property bool $published
 * @property list<string>|null $photos paths under public/
 * @property Carbon|null $created_at
 */
class ProductReview extends Model
{
    protected $fillable = ['customer_id', 'product_slug', 'order_public_id', 'sku', 'rating', 'title', 'body', 'author_name', 'published', 'photos'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'published' => 'boolean', 'photos' => 'array'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
