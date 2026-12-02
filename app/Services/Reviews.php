<?php

namespace App\Services;

use App\Models\Checkout;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductReview;

/**
 * Product reviews, and who may write one: a customer whose delivered order held
 * the product. What an order held is read from the checkout it was placed from
 * (the storefront's own record), so no ERP call is needed to decide.
 */
final class Reviews
{
    /** The order states that mean the goods reached the customer. */
    public const DELIVERED = ['delivered', 'completed'];

    /**
     * The published reviews of a product, newest first, and their summary.
     *
     * @return array{reviews: list<ProductReview>, count: int, average: float, stars: array<int, int>}
     */
    public function forProduct(string $slug, int $limit = 20): array
    {
        $query = ProductReview::query()->where('product_slug', $slug)->where('published', true);
        $stars = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

        foreach ((clone $query)->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating') as $rating => $n) {
            $stars[(int) $rating] = (int) $n;
        }

        $count = array_sum($stars);
        $average = $count === 0 ? 0.0 : array_sum(array_map(static fn (int $r, int $n): int => $r * $n, array_keys($stars), $stars)) / $count;

        return [
            'reviews' => $query->latest()->limit($limit)->get()->all(),
            'count' => $count,
            'average' => round($average, 1),
            'stars' => $stars,
        ];
    }

    /**
     * What a customer's delivered orders held: sku => [order public id, product slug].
     *
     * @return array<string, array{order: string, slug: string}>
     */
    public function delivered(Customer $customer): array
    {
        $orders = Order::query()
            ->where('customer_id', $customer->id)
            ->whereIn('status', self::DELIVERED)
            ->orderByDesc('placed_at')
            ->limit(50)
            ->get(['public_id', 'storefront_order_reference']);

        if ($orders->isEmpty()) {
            return [];
        }

        $checkouts = Checkout::query()->whereIn('reference', $orders->pluck('storefront_order_reference'))->get(['reference', 'items_json'])->keyBy('reference');
        $held = [];

        foreach ($orders as $order) {
            foreach ((array) ($checkouts[$order->storefront_order_reference]->items_json ?? []) as $line) {
                $sku = (string) ($line['sku'] ?? '');

                if ($sku !== '' && ! isset($held[$sku])) {
                    $held[$sku] = ['order' => (string) $order->public_id, 'slug' => (string) ($line['slug'] ?? '')];
                }
            }
        }

        return $held;
    }

    /**
     * The delivered order that lets this customer review this product (by its
     * SKUs), or null when none does.
     *
     * @param  list<string>  $skus
     * @return array{order: string, sku: string}|null
     */
    public function eligibility(Customer $customer, array $skus): ?array
    {
        $held = $this->delivered($customer);

        foreach ($skus as $sku) {
            if (isset($held[$sku])) {
                return ['order' => $held[$sku]['order'], 'sku' => $sku];
            }
        }

        return null;
    }

    public function reviewed(Customer $customer, string $slug): ?ProductReview
    {
        return ProductReview::query()->where('customer_id', $customer->id)->where('product_slug', $slug)->first();
    }

    /**
     * The product page for each SKU of an order, from the checkout it was placed from.
     *
     * @return array<string, string> sku => product slug
     */
    public function slugsFor(Order $order): array
    {
        $checkout = Checkout::query()->where('reference', $order->storefront_order_reference)->first(['items_json']);
        $slugs = [];

        foreach ((array) ($checkout->items_json ?? []) as $line) {
            if (($line['sku'] ?? '') !== '' && ($line['slug'] ?? '') !== '') {
                $slugs[(string) $line['sku']] = (string) $line['slug'];
            }
        }

        return $slugs;
    }
}
