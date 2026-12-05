<?php

namespace App\Services;

use App\Erp\Client;
use App\Erp\ErpException;
use RuntimeException;

/**
 * Reading the catalogue (contract §5.1).
 *
 * Cached briefly and invalidated by webhook — but never trusted at checkout,
 * where the ERP prices the cart again. Every list is paginated by cursor; the
 * ERP has no page number and this does not invent one.
 */
final class Catalog
{
    public const TAG = 'catalog';

    /** At or below this many units left, a product says how few remain. */
    public const LOW_STOCK = 5;

    /** Filters the list endpoint understands; anything else is dropped, not forwarded. */
    private const FILTERS = ['q', 'sort', 'price_min', 'price_max', 'category', 'brand', 'in_stock', 'featured', 'flash_deal'];

    /** The most products, or categories, a home page section shows: two rows of six. */
    public const HOME_LIMIT = 12;

    /** What a home section's "View all" may carry: the listing page's own query. */
    private const BROWSE = ['q', 'sort', 'price_min', 'price_max', 'category', 'brand', 'in_stock', 'featured', 'flash_deal'];

    /** Of those, the yes/no filters. */
    private const BROWSE_FLAGS = ['in_stock', 'featured', 'flash_deal'];

    public function __construct(private readonly Client $erp, private readonly ApiCache $cache) {}

    /**
     * One page of products: by `$page` number when given, else by cursor.
     * `page`, `last_page` and `total` are null from a Banij that does not
     * number its pages yet; the cursor then still works.
     *
     * @param  array<string, mixed>  $filters
     * @return array{products: list<array<string, mixed>>, next_cursor: string|null, has_more: bool, page: int|null, last_page: int|null, total: int|null}
     */
    public function products(array $filters = [], ?string $cursor = null, int $limit = 24, ?int $page = null): array
    {
        $query = self::query($filters) + ['limit' => max(1, min(48, $limit))];

        if ($page !== null) {
            $query['page'] = max(1, $page);
        } elseif ($cursor !== null && $cursor !== '') {
            $query['cursor'] = $cursor;
        }

        $response = $this->cache->remember(
            'products:'.md5(json_encode($query) ?: ''),
            self::TAG,
            (int) config('storefront.cache_ttl.catalog'),
            fn () => $this->erp->get('/products', $query),
        );

        $meta = is_array($response['meta'] ?? null) ? $response['meta'] : [];

        return [
            'products' => array_values(array_filter(is_array($response['data'] ?? null) ? $response['data'] : [], 'is_array')),
            'next_cursor' => is_string($meta['next_cursor'] ?? null) ? $meta['next_cursor'] : null,
            'has_more' => (bool) ($meta['has_more'] ?? false),
            'page' => is_int($meta['page'] ?? null) ? $meta['page'] : null,
            'last_page' => is_int($meta['last_page'] ?? null) ? $meta['last_page'] : null,
            'total' => is_int($meta['total'] ?? null) ? $meta['total'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function facets(array $filters = []): array
    {
        $query = self::query($filters);

        try {
            $response = $this->cache->remember(
                'facets:'.md5(json_encode($query) ?: ''),
                self::TAG,
                (int) config('storefront.cache_ttl.catalog'),
                fn () => $this->erp->get('/products/facets', $query),
            );
        } catch (ErpException) {
            return ['brands' => [], 'attributes' => [], 'price_range' => null];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return [
            'brands' => array_values(array_filter(is_array($data['brands'] ?? null) ? $data['brands'] : [], 'is_array')),
            'attributes' => array_values(array_filter(is_array($data['attributes'] ?? null) ? $data['attributes'] : [], 'is_array')),
            'price_range' => is_array($data['price_range'] ?? null) ? $data['price_range'] : null,
        ];
    }

    /**
     * One product by slug or id, or null when this website does not sell it.
     *
     * @return array<string, mixed>|null
     *
     * @throws ErpException
     */
    public function product(string $slugOrId, bool $fresh = false): ?array
    {
        $key = 'product:'.$slugOrId;

        if ($fresh) {
            $this->cache->forgetKey($key);
        }

        try {
            $response = $this->cache->remember(
                $key,
                self::TAG,
                (int) config('storefront.cache_ttl.product'),
                fn () => $this->erp->get('/products/'.rawurlencode($slugOrId)),
            );
        } catch (ErpException $exception) {
            if ($exception->status === 404) {
                return null;
            }

            throw $exception;
        }

        // The ERP answers a single product bare, a list under `data`; either
        // is read, so a wrapped answer is not mistaken for "no such product".
        $product = is_array($response['data'] ?? null) ? $response['data'] : $response;

        return isset($product['slug']) || isset($product['id']) ? $product : null;
    }

    /**
     * Every category, walked by cursor and kept as a tree-ready flat list.
     *
     * @return list<array<string, mixed>>
     */
    public function categories(): array
    {
        try {
            $response = $this->cache->remember('categories', self::TAG, (int) config('storefront.cache_ttl.categories'), function (): array {
                $all = [];
                $cursor = null;

                for ($page = 0; $page < 20; $page++) {
                    $answer = $this->erp->get('/categories', ['limit' => 200, 'cursor' => $cursor]);

                    foreach (is_array($answer['data'] ?? null) ? $answer['data'] : [] as $category) {
                        if (is_array($category)) {
                            $all[] = $category;
                        }
                    }

                    $meta = is_array($answer['meta'] ?? null) ? $answer['meta'] : [];

                    if (! ($meta['has_more'] ?? false) || ! is_string($meta['next_cursor'] ?? null)) {
                        break;
                    }

                    $cursor = $meta['next_cursor'];
                }

                return ['data' => $all];
            });
        } catch (ErpException|RuntimeException) {
            return [];
        }

        $categories = array_values(array_filter($response['data'] ?? [], 'is_array'));

        return $categories !== [] ? $categories : $this->categoriesOfProducts();
    }

    /**
     * The categories the shop's products belong to, for an ERP that lists none of its own.
     *
     * @return list<array<string, mixed>>
     */
    private function categoriesOfProducts(): array
    {
        try {
            $products = $this->products([], null, 48)['products'];
        } catch (ErpException|RuntimeException) {
            return [];
        }

        $found = [];

        foreach ($products as $product) {
            foreach ((array) ($product['categories'] ?? []) as $category) {
                $slug = is_array($category) ? ($category['slug'] ?? null) : null;

                if (is_string($slug) && $slug !== '' && ! isset($found[$slug])) {
                    $found[$slug] = $category;
                }
            }
        }

        return array_values($found);
    }

    /**
     * The home page as the shop arranged it in Banij (`GET /home`): its sections,
     * in the shop's order, each ready to draw. Empty when this Banij has no such
     * page (an older one answers 404) or cannot be reached; the home page then
     * shows its own lists. One read, kept as briefly as the other lists; an
     * older Banij's 404 is kept too, so it is not asked again on every visit.
     *
     * @return list<array{key: string, kind: string, title: string, products: list<array<string, mixed>>, categories: list<array<string, mixed>>, browse: array<string, string>|null}>
     */
    public function home(): array
    {
        try {
            $response = $this->cache->remember('home', self::TAG, (int) config('storefront.cache_ttl.catalog'), function (): array {
                try {
                    return $this->erp->get('/home');
                } catch (ErpException $exception) {
                    if ($exception->status === 404) {
                        return ['data' => ['sections' => []]];
                    }

                    throw $exception;
                }
            });
        } catch (ErpException|RuntimeException) {
            return [];
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return self::homeSections($data['sections'] ?? null);
    }

    /**
     * The sections of `GET /home`, kept only when they can be drawn: a known
     * kind, something to show (twelve at most), and a "View all" made only of
     * what the shop's listing understands.
     *
     * @return list<array{key: string, kind: string, title: string, products: list<array<string, mixed>>, categories: list<array<string, mixed>>, browse: array<string, string>|null}>
     */
    public static function homeSections(mixed $sections): array
    {
        $out = [];

        foreach (is_array($sections) ? $sections : [] as $section) {
            if (! is_array($section) || ! in_array($section['kind'] ?? null, ['products', 'categories'], true)) {
                continue;
            }

            $limit = is_int($section['limit'] ?? null) && $section['limit'] > 0 ? min(self::HOME_LIMIT, $section['limit']) : self::HOME_LIMIT;
            $products = [];
            $categories = [];

            if ($section['kind'] === 'products') {
                $products = array_slice(array_values(array_filter(is_array($section['products'] ?? null) ? $section['products'] : [], 'is_array')), 0, $limit);
            } else {
                $categories = array_slice(array_values(array_filter(
                    is_array($section['categories'] ?? null) ? $section['categories'] : [],
                    static fn ($category): bool => is_array($category) && is_string($category['slug'] ?? null) && $category['slug'] !== '',
                )), 0, $limit);
            }

            if ($products === [] && $categories === []) {
                continue;
            }

            $key = preg_replace('/[^a-z0-9_-]/', '', strtolower(is_string($section['key'] ?? null) ? $section['key'] : ''));

            $out[] = [
                'key' => $key !== null && $key !== '' ? $key : 'section-'.(count($out) + 1),
                'kind' => $section['kind'],
                'title' => is_string($section['title'] ?? null) ? trim($section['title']) : '',
                'products' => $products,
                'categories' => $categories,
                'browse' => self::browse($section['browse'] ?? null),
            ];
        }

        return $out;
    }

    /**
     * A section's "View all" as the listing's query (`/products?…`), or null.
     * Keys the listing does not read are dropped; a yes/no filter is `1`.
     *
     * @return array<string, string>|null
     */
    private static function browse(mixed $browse): ?array
    {
        if (! is_array($browse)) {
            return null;
        }

        $query = [];

        foreach (self::BROWSE as $name) {
            $value = $browse[$name] ?? null;

            if (in_array($name, self::BROWSE_FLAGS, true)) {
                if (in_array($value, [true, 1, '1', 'true'], true)) {
                    $query[$name] = '1';
                }
            } elseif (is_scalar($value) && ! is_bool($value) && trim((string) $value) !== '') {
                $query[$name] = mb_substr(trim((string) $value), 0, 100);
            }
        }

        return $query;
    }

    /**
     * The shop's own labels on a product ("New", "Eid special"…), in Banij's
     * order: a name, and colours only when both are a plain `#rrggbb` (else
     * null, and the label is drawn in the neutral style). An older Banij
     * sends none.
     *
     * @param  array<string, mixed>  $product
     * @return list<array{name: string, background: string|null, color: string|null}>
     */
    public static function labels(array $product, int $max = 3): array
    {
        $labels = [];
        $valid = static fn (mixed $hex): bool => is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1;

        foreach (is_array($product['labels'] ?? null) ? $product['labels'] : [] as $label) {
            $name = is_array($label) && is_string($label['name'] ?? null) ? trim($label['name']) : '';

            if ($name === '') {
                continue;
            }

            if (count($labels) >= $max) {
                break;
            }

            $styled = $valid($label['background'] ?? null) && $valid($label['color'] ?? null);

            $labels[] = ['name' => $name, 'background' => $styled ? $label['background'] : null, 'color' => $styled ? $label['color'] : null];
        }

        return $labels;
    }

    /**
     * Advisory availability for some SKUs. Never a promise (§5.2).
     *
     * @param  list<string>  $skus
     * @return array<string, array<string, mixed>>
     */
    public function inventory(array $skus): array
    {
        if ($skus === []) {
            return [];
        }

        try {
            $response = $this->erp->get('/inventory', ['skus' => array_values($skus), 'limit' => 200]);
        } catch (ErpException) {
            return [];
        }

        $out = [];

        foreach (is_array($response['data'] ?? null) ? $response['data'] : [] as $row) {
            if (is_array($row) && is_string($row['sku'] ?? null)) {
                $out[$row['sku']] = $row;
            }
        }

        return $out;
    }

    /**
     * The first image, for a card or a basket line.
     *
     * @param  array<string, mixed>  $product
     */
    public static function primaryImage(array $product): ?string
    {
        $media = is_array($product['media'] ?? null) ? $product['media'] : [];
        $best = null;

        foreach ($media as $item) {
            if (! is_array($item) || ($item['type'] ?? 'image') !== 'image' || ! is_string($item['url'] ?? null)) {
                continue;
            }

            if ($best === null || (int) ($item['position'] ?? 999) < (int) ($best['position'] ?? 999)) {
                $best = $item;
            }
        }

        return $best === null ? null : (string) $best['url'];
    }

    /**
     * The cheapest variant price, for "from ৳…" on a card.
     *
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>|null
     */
    public static function startingPrice(array $product): ?array
    {
        $best = null;

        foreach (is_array($product['variants'] ?? null) ? $product['variants'] : [] as $variant) {
            $price = is_array($variant) && is_array($variant['price'] ?? null) ? $variant['price'] : null;

            if ($price === null) {
                continue;
            }

            // Decimal strings compared as decimals, never as floats.
            if ($best === null || self::decimalLess((string) $price['amount'], (string) $best['amount'])) {
                $best = $price;
            }
        }

        return $best;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    public static function inStock(array $product): bool
    {
        foreach (is_array($product['variants'] ?? null) ? $product['variants'] : [] as $variant) {
            if (is_array($variant) && ($variant['availability']['in_stock'] ?? false)) {
                return true;
            }
        }

        return false;
    }

    /**
     * How many units can be ordered across the product's variants, as the ERP
     * reports them. A count to show, never one to decide with — the ERP checks
     * again at the quote and at the order.
     *
     * @param  array<string, mixed>  $product
     */
    public static function unitsLeft(array $product): int
    {
        $total = 0;

        foreach (is_array($product['variants'] ?? null) ? $product['variants'] : [] as $variant) {
            if (is_array($variant) && ($variant['availability']['in_stock'] ?? false)) {
                $total += max(0, (int) ($variant['availability']['quantity'] ?? 0));
            }
        }

        return $total;
    }

    /**
     * Compare two decimal strings exactly.
     */
    public static function decimalLess(string $a, string $b): bool
    {
        [$ai, $af] = array_pad(explode('.', $a, 2), 2, '0');
        [$bi, $bf] = array_pad(explode('.', $b, 2), 2, '0');

        $ai = ltrim($ai, '0') ?: '0';
        $bi = ltrim($bi, '0') ?: '0';

        if (strlen($ai) !== strlen($bi)) {
            return strlen($ai) < strlen($bi);
        }

        if ($ai !== $bi) {
            return strcmp($ai, $bi) < 0;
        }

        $len = max(strlen($af), strlen($bf));

        return strcmp(str_pad($af, $len, '0'), str_pad($bf, $len, '0')) < 0;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private static function query(array $filters): array
    {
        $query = [];

        foreach (self::FILTERS as $name) {
            $value = $filters[$name] ?? null;

            if (is_scalar($value) && trim((string) $value) !== '') {
                $query[$name] = trim((string) $value);
            }
        }

        // Variation attributes: a handful, by slug, as the contract allows.
        if (is_array($filters['attributes'] ?? null)) {
            $attributes = [];

            foreach (array_slice($filters['attributes'], 0, 5, true) as $slug => $value) {
                if (is_string($slug) && preg_match('/^[a-z0-9_-]{1,64}$/', $slug) === 1 && is_scalar($value) && trim((string) $value) !== '') {
                    $attributes[$slug] = trim((string) $value);
                }
            }

            if ($attributes !== []) {
                $query['attributes'] = $attributes;
            }
        }

        ksort($query);

        return $query;
    }
}
