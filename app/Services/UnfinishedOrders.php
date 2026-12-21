<?php

namespace App\Services;

use App\Erp\Client;
use App\Erp\ErpException;
use Throwable;

/**
 * Orders a shopper began and did not place.
 *
 * What was typed at the checkout is passed on to Banij, where the shop can
 * follow it up; this storefront keeps none of it. Only while Banij asks for it,
 * and only beside a line that says the shop may be in touch.
 */
final class UnfinishedOrders
{
    public function __construct(private readonly Client $erp, private readonly Site $site) {}

    public function wanted(): bool
    {
        return (bool) $this->site->get()['unfinished_orders'];
    }

    /**
     * Tell Banij, once and briefly. The shopper is never kept waiting for it
     * and never hears that it failed: it is not part of their order.
     *
     * @param  array{mobile: string, name: string, email: string, line1: string, area_id: string}  $typed
     */
    public function tell(Basket $basket, array $typed, string $language): void
    {
        try {
            $items = $basket->items();

            // Ordered or emptied a moment ago.
            if ($items === []) {
                return;
            }

            $token = $basket->resumeToken();

            $this->erp->quick()->post('/checkout/unfinished', [
                'reference' => substr(hash_hmac('sha256', 'unfinished|'.$token, (string) config('app.key')), 0, 40),
                'customer' => [
                    'mobile' => $typed['mobile'],
                    'name' => $typed['name'] === '' ? null : $typed['name'],
                    'email' => $typed['email'] === '' ? null : $typed['email'],
                ],
                'delivery' => [
                    'area_id' => $typed['area_id'] === '' ? null : $typed['area_id'],
                    'line1' => $typed['line1'] === '' ? null : $typed['line1'],
                ],
                'items' => array_map(static fn (array $item): array => ['sku' => $item['sku'], 'quantity' => $item['quantity']], $items),
                'resume_url' => route('unfinished.open', ['token' => $token]),
                'locale' => $language === 'bn' ? 'bn' : 'en',
            ]);
        } catch (ErpException) {
            // Banij is busy or does not want this one. The next thing typed says it again.
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
