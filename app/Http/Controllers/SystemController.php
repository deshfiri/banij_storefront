<?php

namespace App\Http\Controllers;

use App\Erp\Client;
use App\Erp\ErpException;
use App\Http\Middleware\LoadStorefront;
use App\Models\ContactMessage;
use App\Models\Customer;
use App\Services\ApiCache;
use App\Services\Messages;
use App\Support\Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class SystemController extends Controller
{
    /**
     * The districts a customer chooses from. Empty from a Banij too old to have
     * the list: the page then uses the older one ({@see self::areas()}).
     */
    public function districts(Client $erp, ApiCache $cache): JsonResponse
    {
        return $this->places(fn (): array => $cache->remember('districts', ApiCache::AREAS, 3600, function () use ($erp): array {
            try {
                return $erp->get('/delivery/districts');
            } catch (ErpException $exception) {
                if ($exception->status === 404) {
                    return ['data' => []];
                }

                throw $exception;
            }
        }));
    }

    /** The areas of one district. */
    public function districtAreas(Request $request, Client $erp, ApiCache $cache): JsonResponse
    {
        $district = request_string($request, 'district');

        if (preg_match('/^district:[A-Za-z0-9-]{1,32}:[A-Za-z0-9]{1,32}$/', $district) !== 1) {
            return response()->json(['data' => []], 422);
        }

        return $this->places(fn (): array => $cache->remember('district-areas:'.$district, ApiCache::AREAS, 3600, fn (): array => $erp->get('/delivery/district-areas', ['district' => $district])));
    }

    /**
     * @param  callable(): array<array-key, mixed>  $load
     */
    private function places(callable $load): JsonResponse
    {
        try {
            $payload = $load();
        } catch (ErpException $exception) {
            return response()->json(['data' => []], $exception->status === 404 ? 404 : 503);
        }

        return response()
            ->json(['data' => is_array($payload['data'] ?? null) ? $payload['data'] : []])
            ->header('Cache-Control', 'public, max-age=300');
    }

    /**
     * The older delivery-area directory, proxied so the browser never holds
     * credentials. The same for every visitor, so it is cached for an hour.
     */
    public function areas(Request $request, Client $erp, ApiCache $cache): JsonResponse
    {
        $parent = request_string($request, 'parent');

        // `{type}:{parent source id}:{source id}`; a Division has no parent, written `-` (contract §5.5).
        if ($parent !== '' && preg_match('/^[a-z_]+:(?:-|[A-Za-z0-9_]+):[A-Za-z0-9_]+$/', $parent) !== 1) {
            return response()->json(['data' => []], 422);
        }

        return $this->places(fn (): array => $cache->remember('areas:'.($parent === '' ? 'root' : $parent), ApiCache::AREAS, 3600, fn (): array => $erp->get('/delivery/areas', $parent === '' ? [] : ['parent' => $parent])));
    }

    public function locale(Request $request): RedirectResponse
    {
        $locale = request_string($request, 'locale');

        if (in_array($locale, (array) config('storefront.locales'), true)) {
            Cookie::queue(Cookie::make(LoadStorefront::LOCALE_COOKIE, $locale, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'));
        }

        // Back to the page the visitor was on. The form names it (`back`), because a browser
        // may send no Referer at all; only a path on this site is accepted, never another host.
        $back = request_string($request, 'back');

        if ($back !== '' && preg_match('#^/(?![/\\\\])[^\s]*$#', $back) === 1 && strlen($back) <= 2000 && ! str_starts_with($back, '/locale')) {
            return redirect($back);
        }

        return redirect(own_page_or($request));
    }

    public function about(): View
    {
        return view('pages.about', ['title' => t('page.about')]);
    }

    public function contact(): View
    {
        return view('pages.contact', ['title' => t('page.contact')]);
    }

    /**
     * A message from the contact page, handed to Banij, which keeps it for the
     * shop and emails it on. A form a bot filled in (the hidden field) is
     * answered as if sent, and nothing is kept.
     */
    public function contactSend(Request $request, Messages $messages): RedirectResponse
    {
        if (request_string($request, 'website') !== '') {
            flash_message('success', t('contact.sent'));

            return redirect()->route('contact');
        }

        $name = mb_substr(request_string($request, 'name'), 0, 160);
        $phone = Customer::normaliseMobile(request_string($request, 'phone'));
        $email = mb_strtolower(mb_substr(request_string($request, 'email'), 0, 254));
        $subject = mb_substr(request_string($request, 'subject'), 0, 200);
        $message = trim(mb_substr((string) $request->input('message', ''), 0, 5000));
        $errors = [];

        if (mb_strlen($name) < 2) {
            $errors['name'] = t('checkout.error.name');
        }

        if ($phone === '') {
            $errors['phone'] = t('checkout.error.phone');
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = t('checkout.error.email');
        }

        if (mb_strlen($subject) < 2) {
            $errors['subject'] = t('contact.error.subject');
        }

        if (mb_strlen($message) < 10) {
            $errors['message'] = t('contact.error.message');
        }

        if ($errors !== []) {
            return redirect()->route('contact')->withErrors($errors)->withInput($request->only('name', 'phone', 'email', 'subject', 'message'));
        }

        $sent = new ContactMessage([
            'name' => $name, 'phone' => $phone, 'email' => $email, 'subject' => $subject,
            'message' => $message, 'customer_id' => $request->user()?->getAuthIdentifier(),
        ]);

        // Banij keeps it for the shop (and emails it on). Only when Banij cannot
        // take it just now is it kept here, so nothing a customer wrote is lost.
        if (! $messages->contactMessage($sent)) {
            $sent->save();
        }

        // A customer reaching out: Contact, and a lead, for the shop's tags.
        Tracking::flash('contact');
        Tracking::flash('generate_lead');

        flash_message('success', t('contact.sent'));

        return redirect()->route('contact');
    }

    /** The shop's policy pages: privacy, terms of service, delivery & returns. */
    public function policy(string $policy): View
    {
        $titles = ['privacy' => 'page.privacy', 'terms' => 'page.terms', 'delivery' => 'page.delivery_returns'];

        abort_unless(isset($titles[$policy]), 404);

        return view('pages.policy', ['title' => t($titles[$policy]), 'policy' => $policy]);
    }

    /**
     * Liveness: unauthenticated and revealing nothing but "up".
     */
    public function health(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            return response()->json(['status' => 'down'], 503);
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * The deploy hook for hosts with no shell: clear the caches, migrate, link
     * the storage folder. Off until CC_TOKEN is set (a 404 otherwise, as for
     * any other address). An APP_KEY is generated only when there is none:
     * replacing one signs every customer out and makes encrypted values unreadable.
     */
    public function deploy(string $token): Response
    {
        $expected = (string) config('services.cc_token');

        if ($expected === '' || ! hash_equals($expected, $token)) {
            abort(404);
        }

        $done = [];

        try {
            Artisan::call('optimize:clear');
            $done[] = 'Caches cleared.';

            if ((string) config('app.key') === '') {
                Artisan::call('key:generate', ['--force' => true]);
                $done[] = 'Application key generated.';
            }

            Artisan::call('migrate', ['--force' => true]);
            $done[] = trim(Artisan::output());

            if (! file_exists(public_path('storage'))) {
                Artisan::call('storage:link');
                $done[] = 'Storage linked.';
            }
        } catch (Throwable $throwable) {
            report($throwable);

            return response(implode("\n", [...$done, 'Failed: '.$throwable->getMessage()])."\n", 500)->header('Content-Type', 'text/plain');
        }

        return response(implode("\n", $done)."\n")->header('Content-Type', 'text/plain');
    }

    /**
     * Create or update the tables from the browser, for hosting with no shell
     * (cPanel). Runs before any session or shop lookup, because neither works
     * until the tables exist. Idempotent. When MIGRATE_TOKEN is set it must be
     * passed as ?token=; error detail is shown only to a caller who holds it (or
     * with APP_DEBUG) and is always logged.
     */
    public function migrate(Request $request): Response
    {
        $expected = (string) config('storefront.migrate_token');
        $given = request_string($request, 'token');

        if ($expected !== '' && ! hash_equals($expected, $given)) {
            return response('Not found', 404)->header('Content-Type', 'text/plain');
        }

        $trusted = $expected !== '' || config('app.debug');

        try {
            Artisan::call('migrate', ['--force' => true]);
        } catch (Throwable $throwable) {
            report($throwable);

            return response(
                'Migration failed.'.($trusted ? "\n".$throwable->getMessage() : ' Check the database settings in .env.'),
                500,
            )->header('Content-Type', 'text/plain');
        }

        return response(trim(Artisan::output())."\n")->header('Content-Type', 'text/plain');
    }

    public function robots(): Response
    {
        $base = rtrim((string) config('app.url'), '/');

        return response(
            "User-agent: *\nDisallow: /cart\nDisallow: /checkout\nDisallow: /order/\nDisallow: /track\nDisallow: /payment/\nDisallow: /api/\n"
            .($base !== '' ? "Sitemap: {$base}/sitemap.xml\n" : ''),
        )->header('Content-Type', 'text/plain');
    }
}
