<?php

namespace App\Services;

use App\Erp\Client;
use App\Erp\ErpException;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The secrets Banij signs its webhooks with.
 *
 * A shop used to know them only from its `.env`, pasted by hand. When Banij
 * rotated or reconnected, or the paste was wrong, every update was refused
 * until someone noticed, often weeks later. Now a delivery this shop cannot
 * verify makes it ask Banij, over its own signed connection, which secret is
 * in use (contract §7.2a): at most once a minute, and not again for an hour
 * after Banij says no webhook is set. What Banij answers replaces the `.env`
 * values, which are used only until Banij has been asked once.
 */
final class WebhookSecrets
{
    private const STORED = 'storefront.webhook.secrets';

    private const ASKED = 'storefront.webhook.asked';

    private const NONE_SET = 'storefront.webhook.none_set';

    public function __construct(private readonly Client $erp) {}

    /**
     * The secrets a delivery may be signed with now.
     *
     * @return list<string>
     */
    public function current(): array
    {
        $stored = $this->stored();

        if ($stored !== null) {
            $secrets = [$stored['secret']];

            if ($stored['previous'] !== null && ($stored['previous_until'] === null || $stored['previous_until'] > time())) {
                $secrets[] = $stored['previous'];
            }

            return array_values(array_unique(array_filter($secrets)));
        }

        return array_values(array_unique(array_filter([
            (string) config('storefront.webhook_secret'),
            (string) config('storefront.webhook_secret_previous'),
        ])));
    }

    /** Where the secrets in use came from: `banij`, `env`, or `none`. */
    public function source(): string
    {
        if ($this->stored() !== null) {
            return 'banij';
        }

        return $this->current() === [] ? 'none' : 'env';
    }

    /**
     * Ask Banij which secrets are in use, unless it was asked in the last
     * minute (or said in the last hour that none is set). Never throws.
     *
     * @return list<string> the secrets now in use, when Banij answered; empty otherwise
     */
    public function learn(): array
    {
        if (Cache::has(self::NONE_SET) || ! Cache::add(self::ASKED, true, 60)) {
            return [];
        }

        try {
            $answer = $this->erp->quick()->get('/webhook');
        } catch (ErpException $exception) {
            if ($exception->status === 404) {
                Cache::put(self::NONE_SET, true, now()->addHour());
            }

            return [];
        } catch (Throwable) {
            return [];
        }

        $webhook = is_array($answer['webhook'] ?? null) ? $answer['webhook'] : [];
        $secret = is_string($webhook['secret'] ?? null) ? $webhook['secret'] : '';

        if (strlen($secret) < 16) {
            return [];
        }

        $previous = is_string($webhook['previous_secret'] ?? null) && strlen($webhook['previous_secret']) >= 16 ? $webhook['previous_secret'] : null;
        $until = is_string($webhook['previous_secret_expires_at'] ?? null) ? strtotime($webhook['previous_secret_expires_at']) : false;

        Cache::forever(self::STORED, [
            'secret' => $secret,
            'previous' => $previous,
            'previous_until' => $previous !== null && $until !== false ? $until : null,
            'fetched_at' => time(),
        ]);

        return $this->current();
    }

    /**
     * Ask Banij now, whatever was asked last (the doctor, or someone setting up).
     *
     * @return list<string>
     */
    public function refresh(): array
    {
        Cache::forget(self::ASKED);
        Cache::forget(self::NONE_SET);

        return $this->learn();
    }

    /**
     * @return array{secret: string, previous: string|null, previous_until: int|null, fetched_at: int}|null
     */
    private function stored(): ?array
    {
        $stored = Cache::get(self::STORED);

        return is_array($stored) && is_string($stored['secret'] ?? null) && $stored['secret'] !== '' ? $stored : null;
    }
}
