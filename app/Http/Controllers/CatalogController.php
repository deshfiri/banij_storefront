<?php

namespace App\Http\Controllers;

use App\Erp\ErpException;
use App\Models\Customer;
use App\Services\Catalog;
use App\Services\Reviews;
use App\Services\Site;
use App\Support\CategoryIcon;
use App\Support\Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function __construct(private readonly Catalog $catalog, private readonly Site $site) {}

    public function home(): View
    {
        // The sections the shop arranged in Banij, in its order. An older Banij has
        // none (or none switched on): the home page keeps its own lists below.
        $sections = $this->catalog->home();

        if ($sections !== []) {
            return view('home', [
                'title' => (string) $this->site->get()['name'],
                'sections' => $sections,
                'featured' => [],
                'featuredIsNewest' => false,
                'newest' => [],
                'deals' => [],
            ]);
        }

        $featured = [];
        $newest = [];

        try {
            $featured = $this->catalog->products(['featured' => 'true', 'sort' => 'featured'], null, 8)['products'];
            $newest = $this->catalog->products(['sort' => 'newest'], null, 8)['products'];
        } catch (ErpException) {
            // A home page without products is still a home page.
        }

        $deals = [];

        try {
            $deals = $this->catalog->products(['flash_deal' => 'true'], null, 4)['products'];
        } catch (ErpException) {
            // Likewise without deals.
        }

        return view('home', [
            'title' => (string) $this->site->get()['name'],
            'sections' => [],
            'featured' => $featured !== [] ? $featured : $newest,
            'featuredIsNewest' => $featured === [],
            'newest' => $featured !== [] ? $newest : [],
            'deals' => $deals,
        ]);
    }

    /**
     * Every product list: the whole shop, a category, and search results.
     */
    public function listing(Request $request, ?string $slug = null): View
    {
        $filters = [
            'q' => mb_substr(request_string($request, 'q'), 0, 100),
            'sort' => request_string($request, 'sort'),
            'price_min' => request_string($request, 'price_min'),
            'price_max' => request_string($request, 'price_max'),
            'category' => $slug ?? request_string($request, 'category'),
            'brand' => request_string($request, 'brand'),
            'in_stock' => request_string($request, 'in_stock') === '1' ? 'true' : '',
            // A home section's "View all" (featured products, flash deals).
            'featured' => in_array(request_string($request, 'featured'), ['1', 'true'], true) ? 'true' : '',
            'flash_deal' => in_array(request_string($request, 'flash_deal'), ['1', 'true'], true) ? 'true' : '',
            'attributes' => is_array($request->query('attributes')) ? $request->query('attributes') : [],
        ];

        // Numbered pages; a "Show more" link from before them still opens by cursor.
        $cursor = request_string($request, 'cursor');
        $number = $cursor === '' ? max(1, min(99999, (int) request_string($request, 'page'))) : null;
        $error = null;
        $page = ['products' => [], 'next_cursor' => null, 'has_more' => false, 'page' => null, 'last_page' => null, 'total' => null];

        try {
            $page = $this->catalog->products($filters, $cursor !== '' ? $cursor : null, 24, $number);
        } catch (ErpException $exception) {
            // The ERP names a bad filter in words; a customer sees one sentence.
            $error = $exception->status === 422 ? 'catalog.bad_filter' : 'catalog.unavailable';
        }

        $facets = $error === null ? $this->catalog->facets($filters) : ['brands' => [], 'attributes' => [], 'price_range' => null];
        $category = null;

        foreach ($this->catalog->categories() as $candidate) {
            if (($candidate['slug'] ?? null) === $filters['category'] && $filters['category'] !== '') {
                $category = $candidate;
            }
        }

        $title = $category['name'] ?? ($filters['q'] !== '' ? t('catalog.search_results', ['q' => $filters['q']]) : t('catalog.all_products'));

        // For the shop's marketing tags: the search, and the list shown.
        $tracking = app(Tracking::class);
        $listName = $filters['q'] !== '' ? 'search' : (string) ($category['name'] ?? 'all_products');

        if ($filters['q'] !== '' && $cursor === '') {
            $tracking->push('search', ['search_term' => $filters['q']]);
        }

        if ($page['products'] !== []) {
            $tracking->push('view_item_list', [
                'list' => $listName,
                'items' => array_map(static fn (array $product) => Tracking::item($product), array_slice(array_filter($page['products'], 'is_array'), 0, 24)),
            ]);
        }

        return view('catalog.index', [
            'title' => (string) $title,
            'products' => $page['products'],
            'nextCursor' => $page['next_cursor'],
            'hasMore' => $page['has_more'],
            'facets' => $facets,
            'filters' => $filters,
            'category' => $category,
            'categorySlug' => $slug,
            'error' => $error,
            'hasCursor' => $cursor !== '',
            'pageNumber' => $page['page'],
            'lastPage' => $page['last_page'],
            'total' => $page['total'],
        ]);
    }

    /**
     * "You may also like": other products from the same category, topped up
     * with the newest when the category has few. Never fails the page.
     *
     * @param  array<string, mixed>  $product
     * @return list<array<string, mixed>>
     */
    private function related(array $product): array
    {
        $own = (string) ($product['slug'] ?? '');
        $category = (string) ($product['categories'][0]['slug'] ?? '');
        $found = [];
        $limit = 6;
        $filters = $category !== '' ? [['category' => $category]] : [];
        $filters[] = ['sort' => 'newest'];

        foreach ($filters as $filter) {
            try {
                $candidates = $this->catalog->products($filter, null, $limit + 1)['products'];
            } catch (ErpException) {
                continue;
            }

            foreach ($candidates as $candidate) {
                $slug = (string) ($candidate['slug'] ?? '');

                if ($slug !== '' && $slug !== $own && ! isset($found[$slug])) {
                    $found[$slug] = $candidate;

                    if (count($found) === $limit) {
                        return array_values($found);
                    }
                }
            }
        }

        // Keep complete two-card rows on narrow screens.
        return array_slice(array_values($found), 0, count($found) - count($found) % 2);
    }

    /**
     * Search suggestions for the header's search box (the DFCOMMERCE dropdown):
     * a few products, and the categories and brands whose names match. Read
     * through the same short catalogue cache as the listing pages.
     */
    public function suggest(Request $request): JsonResponse
    {
        $q = mb_substr(trim(request_string($request, 'q')), 0, 100);
        $answer = ['q' => $q, 'products' => [], 'categories' => [], 'brands' => [], 'all' => route('search', ['q' => $q])];

        if (mb_strlen($q) < 2) {
            return response()->json($answer);
        }

        try {
            $products = $this->catalog->products(['q' => $q], null, 6)['products'];
        } catch (ErpException) {
            $products = [];
        }

        $brands = [];

        foreach ($products as $product) {
            $compare = null;

            foreach ((array) ($product['variants'] ?? []) as $variant) {
                if (is_array($variant) && is_array($variant['compare_at_price'] ?? null)) {
                    $compare = $variant['compare_at_price'];
                    break;
                }
            }

            $brand = is_array($product['brand'] ?? null) ? $product['brand'] : [];
            $price = Catalog::startingPrice($product);

            $answer['products'][] = [
                'name' => (string) ($product['name'] ?? ''),
                'url' => route('products.show', ['slug' => (string) ($product['slug'] ?? '')]),
                'image' => safe_url(Catalog::primaryImage($product)),
                'brand' => (string) ($brand['name'] ?? ''),
                'price' => $price !== null ? money($price) : '',
                'compare' => $compare !== null ? money($compare) : '',
            ];

            $brandSlug = (string) ($brand['slug'] ?? '');

            if ($brandSlug !== '' && ! isset($brands[$brandSlug]) && mb_stripos((string) ($brand['name'] ?? ''), $q) !== false) {
                $brands[$brandSlug] = ['name' => (string) $brand['name'], 'url' => route('products.index', ['brand' => $brandSlug])];
            }
        }

        foreach ($this->catalog->categories() as $category) {
            if (count($answer['categories']) < 4 && ($category['slug'] ?? '') !== '' && mb_stripos((string) ($category['name'] ?? ''), $q) !== false) {
                $answer['categories'][] = ['name' => (string) $category['name'], 'url' => route('categories.show', ['slug' => (string) $category['slug']]), 'icon' => CategoryIcon::svg((string) $category['name'])];
            }
        }

        $answer['brands'] = array_values(array_slice($brands, 0, 4));

        return response()->json($answer, 200, ['Cache-Control' => 'no-store, private']);
    }

    public function show(string $slug): View
    {
        $product = $this->catalog->product($slug);

        abort_if($product === null, 404);

        // Reviews, and whether this visitor may write one (a delivered order of theirs held it),
        // under the product's own slug whichever address it was reached by.
        $reviewSlug = is_string($product['slug'] ?? null) && $product['slug'] !== '' ? $product['slug'] : $slug;
        $reviews = app(Reviews::class);
        $customer = request()->user();
        $skus = array_values(array_filter(array_map(static fn ($v) => is_array($v) ? (string) ($v['sku'] ?? '') : '', (array) ($product['variants'] ?? []))));
        $mine = $customer instanceof Customer ? $reviews->reviewed($customer, $reviewSlug) : null;

        app(Tracking::class)->push('view_item', ['items' => [Tracking::item($product)]]);

        return view('catalog.show', [
            'reviews' => $reviews->forProduct($reviewSlug),
            'canReview' => $customer instanceof Customer && $mine === null && $reviews->eligibility($customer, $skus) !== null,
            'myReview' => $mine,
            'related' => $this->related($product),
            'title' => (string) ($product['seo']['title'] ?? $product['name'] ?? ''),
            'description' => plain_text((string) ($product['seo']['description'] ?? $product['short_description'] ?? ''), 160),
            'product' => $product,
            'image' => Catalog::primaryImage($product),
        ]);
    }
}
