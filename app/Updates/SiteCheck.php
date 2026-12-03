<?php

namespace App\Updates;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Throwable;

/**
 * The shop's main pages, asked for from inside: what each answered.
 */
class SiteCheck
{
    private const PAGES = ['/health', '/', '/products', '/cart', '/login', '/register', '/contact'];

    /**
     * @return array<string, int>
     */
    public function run(): array
    {
        $answers = [];

        foreach (self::PAGES as $page) {
            $answers[$page] = $this->ask($page, $body);

            // One real product, which touches more of the shop than any other page.
            if ($page === '/products' && $answers[$page] === 200
                && preg_match('#/product/([A-Za-z0-9_-]{1,190})#', (string) $body, $found) === 1) {
                $answers['/product'] = $this->ask('/product/'.$found[1], $body);
            }
        }

        return $answers;
    }

    /**
     * Pages that answered before and fail now.
     *
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     * @return list<string>
     */
    public static function broken(array $before, array $after): array
    {
        return array_values(array_filter(
            array_keys($after),
            fn (string $page) => $after[$page] >= 500 && ($before[$page] ?? 200) < 500,
        ));
    }

    private function ask(string $page, ?string &$body): int
    {
        try {
            $url = rtrim((string) config('app.url'), '/').$page;
            $response = app(Kernel::class)->handle(Request::create($url, 'GET', server: ['HTTP_USER_AGENT' => 'Banij-Update-Check']));
            $body = (string) $response->getContent();

            return $response->getStatusCode();
        } catch (Throwable $fault) {
            report($fault);
            $body = null;

            return 500;
        }
    }
}
