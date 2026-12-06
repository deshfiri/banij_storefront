<?php

namespace App\Http\Controllers;

use App\Erp\ErpException;
use App\Models\Customer;
use App\Services\CustomerSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A signed-in customer checks their mobile number or email with a code Banij
 * sends (D53): an account made before codes existed verifies its number to see
 * every order the shop took with it; an email is verified to bring in the
 * orders placed with it too; a new number is verified before it replaces the
 * old one.
 *
 * The code goes to Banij with the number or email it was sent to
 * (`PATCH /customers/{id}`), and the account follows Banij's answer.
 */
class VerificationController extends Controller
{
    /** The check under way, in the session: which channel, and where the code went. */
    public const PENDING = 'account_verify';

    /** The banner asking an unverified account to verify, once put away for this visit. */
    public const BANNER_DISMISSED = 'verify_banner_dismissed';

    public function __construct(private readonly CustomerSync $sync) {}

    private function customer(Request $request): Customer
    {
        /** @var Customer $customer */
        $customer = $request->user();

        return $customer;
    }

    /** Send a code to the account's own number, or its email. */
    public function start(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);
        $channel = request_string($request, 'channel') === 'email' ? 'email' : 'mobile';
        $to = $channel === 'email' ? (string) $customer->email : $customer->mobile;

        if ($to === '') {
            flash_message('error', t('verify.no_email'));

            return redirect()->route('account.settings');
        }

        return self::send($this->sync, $request, $channel, $to, $channel === 'email' ? 'account.settings' : 'account.orders');
    }

    /**
     * Ask Banij for a code and open the code screen. Settings use this too,
     * for a new number.
     *
     * @param  'mobile'|'email'  $channel
     */
    public static function send(CustomerSync $sync, Request $request, string $channel, string $to, string $backTo, bool $again = false): RedirectResponse
    {
        try {
            $wait = $sync->sendCode($channel, $to);

            if ($again) {
                flash_message('success', t('verify.sent_again'));
            }
        } catch (ErpException $refused) {
            if ($refused->is('code_too_soon')) {
                $wait = $refused->retryAfter ?? 60;
                flash_message('info', t('verify.too_soon', ['seconds' => (string) $wait]));
            } else {
                if (! $refused->isUnavailable() && $refused->status !== 404 && $refused->status !== 422) {
                    CustomerSync::note($refused, 'verification');
                }

                flash_message('error', t($refused->status === 422 ? ($channel === 'email' ? 'verify.error.email' : 'verify.error.number') : 'verify.send_failed'));

                return redirect()->route($backTo);
            }
        }

        $request->session()->put(self::PENDING, ['channel' => $channel, 'to' => $to, 'resend_at' => now()->getTimestamp() + $wait, 'back' => $backTo]);

        return redirect()->route('account.verify');
    }

    public function form(Request $request): View|RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return redirect()->route('account.orders');
        }

        return view('account.verify', [
            'title' => t('verify.title'),
            'tab' => $pending['back'] === 'account.settings' ? 'settings' : 'orders',
            'pending' => $pending,
            'wait' => max(0, (int) $pending['resend_at'] - now()->getTimestamp()),
            'noindex' => true,
        ]);
    }

    /** The code: Banij checks it with the number or email it went to, and the account follows. */
    public function submit(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);
        $pending = $this->pending($request);

        if ($pending === null) {
            return redirect()->route('account.orders');
        }

        $code = preg_replace('/\D/', '', request_string($request, 'code')) ?? '';

        if (strlen($code) !== CustomerSync::CODE_LENGTH) {
            return back()->withErrors(['code' => t('verify.error.code_format', ['n' => num((string) CustomerSync::CODE_LENGTH)])]);
        }

        $field = $pending['channel'] === 'email' ? 'email' : 'mobile';

        // Another account here may have taken a new number or email meanwhile.
        if ($pending['to'] !== $customer->{$field} && Customer::query()->where($field, $pending['to'])->whereKeyNot($customer->id)->exists()) {
            $request->session()->forget(self::PENDING);
            flash_message('error', t($field === 'email' ? 'auth.error.email_taken' : 'auth.error.mobile_taken'));

            return redirect()->route($pending['back']);
        }

        try {
            $this->sync->update($customer, [$field === 'email' ? 'email' : 'phone' => $pending['to']], ['channel' => $pending['channel'], 'code' => $code]);
        } catch (ErpException $refused) {
            $key = match (true) {
                $refused->is('verification_failed') => 'verify.error.wrong_code',
                $refused->is('customer_mobile_taken') => 'verify.error.mobile_taken',
                $refused->is('customer_email_taken') => 'verify.error.email_taken',
                default => 'verify.failed',
            };

            if ($key === 'verify.failed' && ! $refused->isUnavailable()) {
                CustomerSync::note($refused, 'verification');
            }

            return back()->withErrors(['code' => t($key)]);
        }

        // A new number or email takes the old one's place, already verified.
        if ($pending['to'] !== $customer->{$field}) {
            $customer->forceFill([$field => $pending['to']])->save();
        }

        $request->session()->forget(self::PENDING);
        flash_message('success', t($field === 'email' ? 'verify.email_done' : 'verify.mobile_done'));

        return redirect()->route($pending['back']);
    }

    public function resend(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return redirect()->route('account.orders');
        }

        $left = (int) $pending['resend_at'] - now()->getTimestamp();

        if ($left > 0) {
            flash_message('info', t('verify.too_soon', ['seconds' => (string) $left]));

            return redirect()->route('account.verify');
        }

        return self::send($this->sync, $request, $pending['channel'], $pending['to'], $pending['back'], true);
    }

    /** Put the banner away for the rest of this visit. */
    public function dismiss(Request $request): RedirectResponse
    {
        $request->session()->put(self::BANNER_DISMISSED, true);

        return redirect()->to(own_page_or($request, route('account.orders')));
    }

    /** @return array{channel: 'mobile'|'email', to: string, resend_at: int, back: string}|null */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);

        if (! is_array($pending) || ! isset($pending['channel'], $pending['to'], $pending['back']) || ! in_array($pending['back'], ['account.orders', 'account.settings'], true)) {
            return null;
        }

        return $pending;
    }
}
