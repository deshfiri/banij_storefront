<?php

namespace App\Services;

use App\Erp\Client;
use App\Erp\ErpException;
use App\Models\Customer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * An account on this storefront and its own record in Banij (decision D53).
 *
 * Banij keeps the customer — `POST /customers`, `PATCH /customers/{id}` — and
 * checks their mobile number (an SMS code) and email (an emailed code). A
 * verified number brings every order this shop took with it into the account,
 * and so does a verified email; Banij lists them (`GET /customers/{id}/orders`).
 *
 * Keeping the record in step never stands in a customer's way: a Banij that is
 * down or older is reported and asked again next time (`ensure()`, `push()`,
 * and `php artisan storefront:sync-customers`). Only the steps that need a
 * code (signing up, a new number, a forgotten password) pass its refusal on.
 */
final class CustomerSync
{
    /** Set for a while when Banij answered that it has no verification codes (an older Banij). */
    public const NO_VERIFICATION = 'erp:no-customer-verification';

    public const CODE_LENGTH = 6;

    public const ORDERS_PER_PAGE = 20;

    public function __construct(private readonly Client $erp) {}

    /**
     * A refusal kept for the operator (ERP errors are not reported as
     * exceptions here, so they are logged): never shown to the customer.
     */
    public static function note(ErpException $refused, string $while): void
    {
        Log::warning(sprintf('[storefront] Banij customer %s: %s (%d) request_id=%s: %s', $while, $refused->errorCode, $refused->status, $refused->requestId ?? '-', $refused->getMessage()));
    }

    /** Whether this Banij is known to verify numbers and emails (until it says otherwise, it is assumed to). */
    public static function verificationOffered(): bool
    {
        return Cache::get(self::NO_VERIFICATION) !== true;
    }

    /**
     * Have Banij send a 6-digit code by SMS (`mobile`) or email (`email`).
     *
     * @param  'mobile'|'email'  $channel
     * @return int seconds before another code may be asked for
     *
     * @throws ErpException `404` from an older Banij, `422 validation_failed`, `429 code_too_soon`, or unreachable
     */
    public function sendCode(string $channel, string $to): int
    {
        // Banij keeps its own limits; this shop also stops a number or email
        // being sent a stream of codes from here.
        $limit = 'customer-code:'.sha1($channel.'|'.$to);

        if (RateLimiter::tooManyAttempts($limit, 5)) {
            throw new ErpException(429, 'code_too_soon', 'Too many codes asked for.', [], null, RateLimiter::availableIn($limit));
        }

        RateLimiter::hit($limit, 900);

        try {
            $answer = $this->erp->post('/customers/verification-codes', ['channel' => $channel, 'to' => $to, 'locale' => app()->getLocale()], (string) Str::uuid());
        } catch (ErpException $refused) {
            if ($refused->status === 404) {
                Cache::put(self::NO_VERIFICATION, true, now()->addHour());
            }

            throw $refused;
        }

        Cache::forget(self::NO_VERIFICATION);
        $answer = self::unwrap($answer);

        return max(0, min(600, is_numeric($answer['resend_after'] ?? null) ? (int) $answer['resend_after'] : 60));
    }

    /**
     * Have Banij check a code it sent (`POST /customers/verification-codes/check`);
     * an accepted code is used up. For a number, Banij also marks this
     * website's customer with it verified, and answers with that record.
     *
     * @param  'mobile'|'email'  $channel
     * @return array<string, mixed>|null the customer record Banij keeps with that number, if any
     *
     * @throws ErpException `422 verification_failed` (wrong or expired code), `404` from an older Banij, or unreachable
     */
    public function checkCode(string $channel, string $to, string $code): ?array
    {
        $answer = self::unwrap($this->erp->post('/customers/verification-codes/check', ['channel' => $channel, 'to' => $to, 'code' => $code], (string) Str::uuid()));

        if (($answer['verified'] ?? null) !== true) {
            throw new ErpException(422, 'verification_failed', 'The code was not accepted.');
        }

        return is_array($answer['customer'] ?? null) ? $answer['customer'] : null;
    }

    /**
     * What a code check answered about the record kept with the account's
     * number: the account takes its id and its verified flags, unless the
     * account is already linked to another record.
     *
     * @param  array<string, mixed>  $record
     * @param  'mobile'|'email'  $channel
     */
    public function rememberCheck(Customer $customer, array $record, string $channel): void
    {
        $id = $record['id'] ?? null;
        $linked = (string) $customer->banij_customer_id;

        if ($linked !== '' && ((! is_string($id) && ! is_int($id)) || (string) $id !== $linked)) {
            return;
        }

        $this->remember($customer, $record, $channel);
    }

    /**
     * Create the account's record in Banij, as a registered customer, with a
     * code when one was just checked. A wrong or expired code is refused with
     * `422 verification_failed` and nothing is kept.
     *
     * @param  array{channel: 'mobile'|'email', code: string}|null  $verification
     * @return array<string, mixed>
     *
     * @throws ErpException
     */
    public function register(Customer $customer, ?array $verification = null): array
    {
        $body = [
            'name' => $customer->name,
            'phone' => $customer->mobile,
            'email' => $customer->email,
            'storefront_customer_reference' => $customer->storefrontReference(),
            'is_guest' => false,
        ];

        if ($verification !== null) {
            $body['verification'] = $verification;
        }

        $answer = self::unwrap($this->erp->post('/customers', $body, (string) Str::uuid()));
        $this->remember($customer, $answer, $verification['channel'] ?? null);

        return $answer;
    }

    /**
     * Change the account's record in Banij: only the fields given, and a code
     * when one was just checked for the new number or email.
     *
     * @param  array<string, mixed>  $fields  name, phone, email
     * @param  array{channel: 'mobile'|'email', code: string}|null  $verification
     * @return array<string, mixed>
     *
     * @throws ErpException `409 customer_mobile_taken` / `customer_email_taken`, `422 verification_failed`, …
     */
    public function update(Customer $customer, array $fields, ?array $verification = null): array
    {
        $id = $this->ensure($customer);

        if ($id === null) {
            throw ErpException::unreachable('the account has no Banij record yet');
        }

        if ($verification !== null) {
            $fields['verification'] = $verification;
        }

        $answer = self::unwrap($this->erp->patch('/customers/'.rawurlencode($id), $fields, (string) Str::uuid()));
        $this->remember($customer, $answer, $verification['channel'] ?? null);

        return $answer;
    }

    /**
     * The account's Banij id, creating its record when it has none yet. Never
     * throws: a refusal is reported, and the next sign-in or the sync command
     * asks again.
     */
    public function ensure(Customer $customer): ?string
    {
        if (is_string($customer->banij_customer_id) && $customer->banij_customer_id !== '') {
            return $customer->banij_customer_id;
        }

        try {
            $this->register($customer);
        } catch (ErpException $refused) {
            self::note($refused, 'sync of account '.$customer->getKey());
        }

        return $customer->banij_customer_id ?: null;
    }

    /**
     * Tell Banij what changed on the account. Never throws. A Banij that no
     * longer knows the id (a record removed there) is given a new record.
     *
     * @param  array<string, mixed>  $changed  name, phone, email
     */
    public function push(Customer $customer, array $changed): void
    {
        if (! is_string($customer->banij_customer_id) || $customer->banij_customer_id === '') {
            $this->ensure($customer);

            return;
        }

        if ($changed === []) {
            return;
        }

        try {
            $this->update($customer, $changed);
        } catch (ErpException $refused) {
            if ($refused->status === 404 && $refused->is('not_found')) {
                $customer->forceFill(['banij_customer_id' => null])->save();
                $this->ensure($customer);

                return;
            }

            self::note($refused, 'update of account '.$customer->getKey());
        }
    }

    /**
     * One page of the account's orders as Banij lists them: placed while signed
     * in, and — once verified — every order this shop took with the number or
     * the email. Null when Banij cannot list them (older, unreachable), and the
     * storefront's own list stands in.
     *
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, total: int, verified: array{mobile: bool, email: bool}}|null
     */
    public function orders(Customer $customer, int $page): ?array
    {
        if (! is_string($customer->banij_customer_id) || $customer->banij_customer_id === '') {
            return null;
        }

        try {
            $answer = $this->erp->get('/customers/'.rawurlencode($customer->banij_customer_id).'/orders', ['page' => max(1, $page), 'limit' => self::ORDERS_PER_PAGE]);
        } catch (ErpException $refused) {
            // An older Banij has no such list (404); one that is down is asked next time.
            if ($refused->status !== 404) {
                self::note($refused, 'orders of account '.$customer->getKey());
            }

            return null;
        }

        if (! is_array($answer['data'] ?? null)) {
            return null;
        }

        $meta = is_array($answer['meta'] ?? null) ? $answer['meta'] : [];
        $verified = is_array($meta['verified'] ?? null) ? $meta['verified'] : [];

        return [
            'data' => array_values(array_filter($answer['data'], 'is_array')),
            'page' => max(1, (int) ($meta['page'] ?? $page)),
            'last_page' => max(1, (int) ($meta['last_page'] ?? 1)),
            'total' => max(0, (int) ($meta['total'] ?? count($answer['data']))),
            'verified' => ['mobile' => ($verified['mobile'] ?? false) === true, 'email' => ($verified['email'] ?? false) === true],
        ];
    }

    /**
     * What Banij answered about the record: its id, and whether the number and
     * email are verified. A channel counts as verified here only when a code
     * for it was just checked; Banij saying one is not (any more) is followed.
     *
     * @param  array<string, mixed>  $answer
     */
    private function remember(Customer $customer, array $answer, ?string $checked): void
    {
        $changes = [];
        $id = $answer['id'] ?? null;

        if ((is_string($id) || is_int($id)) && (string) $id !== '' && strlen((string) $id) <= 40 && (string) $id !== $customer->banij_customer_id) {
            // A Banij record is one account's; another account holding it is reported, never shared.
            if (Customer::query()->where('banij_customer_id', (string) $id)->whereKeyNot($customer->getKey())->exists()) {
                Log::warning('[storefront] Banij customer '.$id.' is already linked to another account; not linked to account '.$customer->getKey().'.');
            } else {
                $changes['banij_customer_id'] = (string) $id;
            }
        }

        foreach (['mobile', 'email'] as $channel) {
            $flag = $answer[$channel.'_verified'] ?? null;
            $column = $channel.'_verified_at';

            // A code was checked and accepted (an older answer may not say so: accepted is enough).
            if ($checked === $channel && $flag !== false) {
                $changes[$column] = now();
            } elseif ($flag === false && $customer->{$column} !== null) {
                $changes[$column] = null;
            }
        }

        if ($changes !== []) {
            $customer->forceFill($changes)->save();
        }
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private static function unwrap(array $answer): array
    {
        return is_array($answer['data'] ?? null) && ! array_is_list($answer['data']) ? $answer['data'] : $answer;
    }
}
