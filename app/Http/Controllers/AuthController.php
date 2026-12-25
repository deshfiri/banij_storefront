<?php

namespace App\Http\Controllers;

use App\Erp\ErpException;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CustomerSync;
use App\Support\Tracking;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Customer accounts: sign in (mobile or email, and a password), sign up, sign
 * out, and a forgotten password reset with a code texted to the number (or
 * emailed, when the customer gives the account's email).
 *
 * Both need a 6-digit code Banij sends (D53). An account is made, and
 * registered in Banij, only once Banij accepts the code texted to its number;
 * a password is changed only once Banij accepts the code. A Banij that cannot
 * send or check a code (older, or unreachable) stops the step with a message,
 * and nothing is made or changed.
 *
 * Every refusal is the shop's own translated sentence, and none of them says
 * whether an email or a number has an account.
 */
class AuthController extends Controller
{
    public const MIN_PASSWORD = 8;

    /** The sign-up waiting for its code, in the session (the password only as its hash). */
    public const PENDING = 'signup_pending';

    /** How long a sign-up waits for its code. */
    private const PENDING_SECONDS = 1800;

    /** The password reset waiting for its code, in the session: the channel, the number or email, and when it ends. */
    public const RESET_PENDING = 'password_reset_pending';

    /** How long a password reset waits for its code. */
    private const RESET_SECONDS = 600;

    public function __construct(private readonly CustomerSync $sync) {}

    public function loginForm(): View
    {
        return view('auth.login', ['title' => t('auth.login_title'), 'noindex' => true]);
    }

    public function login(Request $request): RedirectResponse
    {
        $login = request_string($request, 'login');
        $password = (string) $request->input('password', '');

        if ($login === '' || $password === '') {
            return back()->withErrors(['login' => t('auth.error.fill_in')])->onlyInput('login');
        }

        $credentials = str_contains($login, '@')
            ? ['email' => mb_strtolower($login)]
            : ['mobile' => Customer::normaliseMobile($login)];

        // The route allows ten tries an address a minute; this is five a quarter
        // of an hour for one account, so changing address buys a guesser nothing.
        $tries = 'login:'.hash('sha256', (string) json_encode($credentials));

        if (RateLimiter::tooManyAttempts($tries, 5)) {
            return back()->withErrors(['login' => t('auth.error.too_many')])->onlyInput('login');
        }

        if (! Auth::attempt($credentials + ['password' => $password], $request->boolean('remember'))) {
            RateLimiter::hit($tries, 900);

            return back()->withErrors(['login' => t('auth.error.failed')])->onlyInput('login');
        }

        RateLimiter::clear($tries);
        $request->session()->regenerate();
        $this->keepOrdersFromThisVisit($request);
        $this->syncLater($request->user());
        Tracking::flash('login', ['method' => 'password']);

        return redirect()->intended(route('account.orders'));
    }

    public function registerForm(Request $request): View
    {
        $pending = $this->pending($request);

        return view('auth.register', [
            'title' => t('auth.register_title'),
            // Back from the code screen to change the number: what was typed is kept.
            'pending' => $pending,
            'noindex' => true,
        ]);
    }

    /**
     * Step one: the details are checked as always, then Banij texts a code to
     * the number. The account is made in step two, with the code.
     */
    public function register(Request $request): RedirectResponse
    {
        $name = mb_substr(request_string($request, 'name'), 0, 160);
        $mobile = Customer::normaliseMobile(request_string($request, 'phone'));
        $email = Customer::normaliseEmail(mb_substr(request_string($request, 'email'), 0, 254));
        $password = (string) $request->input('password', '');
        $errors = [];

        if (mb_strlen($name) < 2) {
            $errors['name'] = t('checkout.error.name');
        }

        if ($mobile === '') {
            $errors['phone'] = t('checkout.error.phone');
        } elseif (Customer::query()->where('mobile', $mobile)->exists()) {
            $errors['phone'] = t('auth.error.mobile_taken');
        }

        // The email is optional; one that is given must be an email no account uses.
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = t('checkout.error.email');
        } elseif ($email !== null && Customer::query()->where('email', $email)->exists()) {
            $errors['email'] = t('auth.error.email_taken');
        }

        if (strlen($password) < self::MIN_PASSWORD) {
            $errors['password'] = t('auth.error.password_short', ['n' => num((string) self::MIN_PASSWORD)]);
        } elseif ($password !== (string) $request->input('password_confirmation', '')) {
            $errors['password_confirmation'] = t('auth.error.password_mismatch');
        }

        if ($errors !== []) {
            return back()->withErrors($errors)->withInput($request->only('name', 'phone', 'email'));
        }

        $details = ['name' => $name, 'mobile' => $mobile, 'email' => $email, 'password' => Hash::make($password)];

        try {
            $wait = $this->sync->sendCode('mobile', $mobile);
        } catch (ErpException $refused) {
            // A code went out moments ago: the customer may have it already.
            if (! $refused->is('code_too_soon')) {
                // No code, no account: an older Banij (404) or one that is down stops here.
                if (! $refused->isUnavailable() && ! in_array($refused->status, [404, 422], true)) {
                    CustomerSync::note($refused, 'sign-up');
                }

                return back()
                    ->withErrors(['phone' => t($refused->status === 422 ? 'verify.error.number' : 'verify.send_failed')])
                    ->withInput($request->only('name', 'phone', 'email'));
            }

            $wait = $refused->retryAfter ?? 60;
            flash_message('info', t('verify.too_soon', ['seconds' => (string) $wait]));
        }

        $this->keepPending($request, $details, $wait);

        return redirect()->route('register.verify');
    }

    /** Step two: the code the customer was texted. */
    public function verifyForm(Request $request): View|RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return redirect()->route('register');
        }

        return view('auth.verify', [
            'title' => t('verify.title'),
            'pending' => $pending,
            'wait' => max(0, (int) $pending['resend_at'] - now()->getTimestamp()),
            'noindex' => true,
        ]);
    }

    /**
     * The account is made with the code, and registered in Banij in the same
     * step: a wrong or expired code, or a Banij that cannot be asked just then,
     * leaves no account behind. The sign-up waits for another try.
     */
    public function verify(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            flash_message('error', t('verify.expired'));

            return redirect()->route('register');
        }

        $code = preg_replace('/\D/', '', request_string($request, 'code')) ?? '';

        if (strlen($code) !== CustomerSync::CODE_LENGTH) {
            return back()->withErrors(['code' => t('verify.error.code_format', ['n' => num((string) CustomerSync::CODE_LENGTH)])]);
        }

        // Someone may have taken the number or email in the minutes since step one.
        $taken = Customer::query()->where('mobile', $pending['mobile'])->exists()
            || ($pending['email'] !== null && Customer::query()->where('email', $pending['email'])->exists());

        if ($taken) {
            $request->session()->forget(self::PENDING);
            flash_message('error', t('auth.error.mobile_taken'));

            return redirect()->route('register');
        }

        DB::beginTransaction();

        try {
            $customer = Customer::query()->create(array_intersect_key($pending, array_flip(['name', 'mobile', 'email', 'password'])));

            try {
                $this->sync->register($customer, ['channel' => 'mobile', 'code' => $code]);
            } catch (ErpException $refused) {
                DB::rollBack();

                return back()->withErrors(['code' => self::codeRefusal($refused, 'sign-up')]);
            }

            DB::commit();
        } catch (Throwable $failed) {
            DB::rollBack();

            throw $failed;
        }

        $request->session()->forget(self::PENDING);

        return $this->welcome($request, $customer->fresh() ?? $customer);
    }

    /** Another code, once the wait Banij asked for is over. */
    public function resend(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return redirect()->route('register');
        }

        $left = (int) $pending['resend_at'] - now()->getTimestamp();

        if ($left > 0) {
            flash_message('info', t('verify.too_soon', ['seconds' => (string) $left]));

            return redirect()->route('register.verify');
        }

        try {
            $wait = $this->sync->sendCode('mobile', $pending['mobile']);
            $this->keepPending($request, $pending, $wait);
            flash_message('success', t('verify.sent_again'));
        } catch (ErpException $refused) {
            if ($refused->is('code_too_soon')) {
                $this->keepPending($request, $pending, $refused->retryAfter ?? 60);
                flash_message('info', t('verify.too_soon', ['seconds' => (string) ($refused->retryAfter ?? 60)]));
            } else {
                if (! $refused->isUnavailable() && $refused->status !== 404) {
                    CustomerSync::note($refused, 'sign-up');
                }

                flash_message('error', t('verify.send_failed'));
            }
        }

        return redirect()->route('register.verify');
    }

    /**
     * Banij's refusal of a code, in the shop's words: a wrong or expired code,
     * or a check that could not be made just then (reported unless Banij is
     * simply unreachable).
     */
    private static function codeRefusal(ErpException $refused, string $while): string
    {
        $key = match (true) {
            $refused->is('verification_failed') => 'verify.error.wrong_code',
            $refused->is('customer_mobile_taken') => 'verify.error.mobile_taken',
            $refused->is('customer_email_taken') => 'verify.error.email_taken',
            default => 'verify.failed',
        };

        if ($key === 'verify.failed' && ! $refused->isUnavailable()) {
            CustomerSync::note($refused, $while);
        }

        return t($key);
    }

    /**
     * The sign-up waiting for its code, while it is fresh.
     *
     * @return array{name: string, mobile: string, email: string|null, password: string, resend_at: int, expires_at: int}|null
     */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);

        if (! is_array($pending) || ! isset($pending['mobile'], $pending['password'], $pending['expires_at']) || (int) $pending['expires_at'] < now()->getTimestamp()) {
            return null;
        }

        return $pending;
    }

    /**
     * @param  array<string, mixed>  $details  name, mobile, email, and the password's hash
     */
    private function keepPending(Request $request, array $details, int $wait): void
    {
        $request->session()->put(self::PENDING, [
            'name' => (string) $details['name'],
            'mobile' => (string) $details['mobile'],
            'email' => $details['email'] ?? null,
            'password' => (string) $details['password'],
            'resend_at' => now()->getTimestamp() + max(0, $wait),
            'expires_at' => now()->getTimestamp() + self::PENDING_SECONDS,
        ]);
    }

    /** The new account is signed in and taken to its orders. */
    private function welcome(Request $request, Customer $customer): RedirectResponse
    {
        Auth::login($customer, true);
        $request->session()->regenerate();
        $this->keepOrdersFromThisVisit($request);
        $this->syncLater($customer);
        flash_message('success', t('auth.welcome', ['name' => $customer->name]));
        Tracking::flash('sign_up', ['method' => 'password']);

        return redirect()->intended(route('account.orders'));
    }

    /** An account without its Banij record gets one once the page has been sent. */
    private function syncLater(mixed $customer): void
    {
        if ($customer instanceof Customer && ! $customer->banij_customer_id) {
            $sync = $this->sync;
            defer(static fn () => $sync->ensure($customer));
        }
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        flash_message('info', t('auth.signed_out'));

        return redirect()->route('home');
    }

    public function forgotForm(Request $request): View
    {
        return view('auth.forgot', [
            'title' => t('auth.forgot_title'),
            // Back from the code screen to change it: the number or email is kept.
            'login' => $this->resetPending($request)['to'] ?? '',
            'noindex' => true,
        ]);
    }

    /**
     * Step one of a forgotten password: the mobile number or the email. Banij
     * texts (or emails) a code to it when an account here uses it; otherwise
     * nothing is sent (a message costs the shop money), and the answer is the
     * same either way.
     */
    public function sendResetCode(Request $request): RedirectResponse
    {
        $typed = mb_substr(request_string($request, 'login'), 0, 254);

        if (str_contains($typed, '@')) {
            $channel = 'email';
            $to = (string) Customer::normaliseEmail($typed);
            $valid = filter_var($to, FILTER_VALIDATE_EMAIL) !== false;
        } else {
            $channel = 'mobile';
            $to = Customer::normaliseMobile($typed);
            $valid = $to !== '';
        }

        if (! $valid) {
            return back()->withErrors(['login' => t('auth.error.mobile_or_email')])->onlyInput('login');
        }

        $pending = $this->resetPending($request);

        // The same number or email again while its code is fresh: nothing new is sent.
        if ($pending !== null && $pending['channel'] === $channel && $pending['to'] === $to && $pending['resend_at'] > now()->getTimestamp()) {
            return redirect()->route('password.reset');
        }

        $wait = 60;

        if ($this->resetAccount($channel, $to) !== null) {
            try {
                $wait = $this->sync->sendCode($channel, $to);
            } catch (ErpException $refused) {
                if (! $refused->is('code_too_soon')) {
                    if (! $refused->isUnavailable() && $refused->status !== 404) {
                        CustomerSync::note($refused, 'password reset');
                    }

                    return back()->withErrors(['login' => t('verify.send_failed')])->onlyInput('login');
                }

                // A code went out moments ago: the customer may have it already.
                $wait = $refused->retryAfter ?? 60;
            }
        }

        $this->keepResetPending($request, $channel, $to, $wait);

        return redirect()->route('password.reset');
    }

    /** Step two: the code and the new password. */
    public function resetForm(Request $request): View|RedirectResponse
    {
        $pending = $this->resetPending($request);

        if ($pending === null) {
            return $this->resetExpired($request);
        }

        return view('auth.reset', [
            'title' => t('auth.reset_title'),
            'pending' => $pending,
            'wait' => max(0, $pending['resend_at'] - now()->getTimestamp()),
            'noindex' => true,
        ]);
    }

    /**
     * Banij checks the code with the number or email it went to; only an
     * accepted code changes the password of the account using it. Everywhere
     * else that account was signed in is signed out.
     */
    public function reset(Request $request): RedirectResponse
    {
        $pending = $this->resetPending($request);

        if ($pending === null) {
            return $this->resetExpired($request);
        }

        $code = preg_replace('/\D/', '', request_string($request, 'code')) ?? '';
        $password = (string) $request->input('password', '');

        if (strlen($code) !== CustomerSync::CODE_LENGTH) {
            return back()->withErrors(['code' => t('verify.error.code_format', ['n' => num((string) CustomerSync::CODE_LENGTH)])]);
        }

        if (strlen($password) < self::MIN_PASSWORD) {
            return back()->withErrors(['password' => t('auth.error.password_short', ['n' => num((string) self::MIN_PASSWORD)])]);
        }

        if ($password !== (string) $request->input('password_confirmation', '')) {
            return back()->withErrors(['password_confirmation' => t('auth.error.password_mismatch')]);
        }

        $customer = $this->resetAccount($pending['channel'], $pending['to']);

        // No account uses the number or email, so no code was sent: the same answer as a wrong code.
        if ($customer === null) {
            return back()->withErrors(['code' => t('verify.error.wrong_code')]);
        }

        try {
            $record = $this->sync->checkCode($pending['channel'], $pending['to'], $code);
        } catch (ErpException $refused) {
            return back()->withErrors(['code' => self::codeRefusal($refused, 'password reset')]);
        }

        $customer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        // Whoever knew the old password is signed out wherever they were.
        $customer->endOtherSessions();
        event(new PasswordReset($customer));

        // A texted code proved the number: the account follows what Banij keeps with it.
        if ($record !== null && $pending['channel'] === 'mobile') {
            $this->sync->rememberCheck($customer, $record, 'mobile');
        }

        $request->session()->forget(self::RESET_PENDING);
        flash_message('success', t('auth.reset_done'));

        return redirect()->route('login');
    }

    /** Another code by the same way, once the wait is over (and, as before, only to an account's number or email). */
    public function resendResetCode(Request $request): RedirectResponse
    {
        $pending = $this->resetPending($request);

        if ($pending === null) {
            return $this->resetExpired($request);
        }

        $left = $pending['resend_at'] - now()->getTimestamp();

        if ($left > 0) {
            flash_message('info', t('verify.too_soon', ['seconds' => (string) $left]));

            return redirect()->route('password.reset');
        }

        $wait = 60;

        if ($this->resetAccount($pending['channel'], $pending['to']) !== null) {
            try {
                $wait = $this->sync->sendCode($pending['channel'], $pending['to']);
            } catch (ErpException $refused) {
                if (! $refused->is('code_too_soon')) {
                    if (! $refused->isUnavailable() && $refused->status !== 404) {
                        CustomerSync::note($refused, 'password reset');
                    }

                    flash_message('error', t('verify.send_failed'));

                    return redirect()->route('password.reset');
                }

                $wait = $refused->retryAfter ?? 60;
                $this->keepResetPending($request, $pending['channel'], $pending['to'], $wait);
                flash_message('info', t('verify.too_soon', ['seconds' => (string) $wait]));

                return redirect()->route('password.reset');
            }
        }

        $this->keepResetPending($request, $pending['channel'], $pending['to'], $wait);
        flash_message('success', t('verify.sent_again'));

        return redirect()->route('password.reset');
    }

    /** A reset link sent before codes replaced links: it resets nothing now. */
    public function oldResetLink(): RedirectResponse
    {
        flash_message('info', t('auth.reset_link_old'));

        return redirect()->route('password.request');
    }

    /** @param  'mobile'|'email'  $channel */
    private function resetAccount(string $channel, string $to): ?Customer
    {
        return Customer::query()->where($channel === 'email' ? 'email' : 'mobile', $to)->first();
    }

    /** @return array{channel: 'mobile'|'email', to: string, resend_at: int, expires_at: int}|null */
    private function resetPending(Request $request): ?array
    {
        $pending = $request->session()->get(self::RESET_PENDING);

        if (! is_array($pending) || ! in_array($pending['channel'] ?? null, ['mobile', 'email'], true) || ! is_string($pending['to'] ?? null) || (int) ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        return ['channel' => $pending['channel'], 'to' => $pending['to'], 'resend_at' => (int) ($pending['resend_at'] ?? 0), 'expires_at' => (int) $pending['expires_at']];
    }

    /** @param  'mobile'|'email'  $channel */
    private function keepResetPending(Request $request, string $channel, string $to, int $wait): void
    {
        $request->session()->put(self::RESET_PENDING, [
            'channel' => $channel,
            'to' => $to,
            'resend_at' => now()->getTimestamp() + max(0, $wait),
            'expires_at' => now()->getTimestamp() + self::RESET_SECONDS,
        ]);
    }

    /** Back to the number or email: with a word when a reset was under way and ran out of time. */
    private function resetExpired(Request $request): RedirectResponse
    {
        if ($request->session()->has(self::RESET_PENDING)) {
            $request->session()->forget(self::RESET_PENDING);
            flash_message('error', t('auth.reset_expired'));
        }

        return redirect()->route('password.request');
    }

    /**
     * Orders this visitor placed (or opened by their link) earlier in this visit
     * join the account they just signed in to. Nothing else is added: holding a
     * mobile number grants nothing.
     */
    private function keepOrdersFromThisVisit(Request $request): void
    {
        $grants = (array) $request->session()->get('orders', []);

        foreach ($grants as $publicId => $token) {
            $order = Order::query()->where('public_id', (string) $publicId)->whereNull('customer_id')->first();

            if ($order !== null && is_string($token) && hash_equals($order->access_token, $token)) {
                $order->update(['customer_id' => Auth::id()]);
            }
        }
    }
}
