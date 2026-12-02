<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Services\Messages;
use App\Support\Tracking;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Customer accounts: sign in (email or mobile, and a password), sign up, sign
 * out, and a forgotten password reset by an emailed link.
 *
 * Every refusal is the shop's own translated sentence, and none of them says
 * whether an email or a number has an account.
 */
class AuthController extends Controller
{
    public const MIN_PASSWORD = 8;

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

        if (! Auth::attempt($credentials + ['password' => $password], $request->boolean('remember'))) {
            return back()->withErrors(['login' => t('auth.error.failed')])->onlyInput('login');
        }

        $request->session()->regenerate();
        $this->keepOrdersFromThisVisit($request);
        Tracking::flash('login', ['method' => 'password']);

        return redirect()->intended(route('account.orders'));
    }

    public function registerForm(): View
    {
        return view('auth.register', ['title' => t('auth.register_title'), 'noindex' => true]);
    }

    public function register(Request $request): RedirectResponse
    {
        $name = mb_substr(request_string($request, 'name'), 0, 160);
        $mobile = Customer::normaliseMobile(request_string($request, 'phone'));
        $email = mb_strtolower(mb_substr(request_string($request, 'email'), 0, 254));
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

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = t('checkout.error.email');
        } elseif (Customer::query()->where('email', $email)->exists()) {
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

        $customer = Customer::query()->create(['name' => $name, 'mobile' => $mobile, 'email' => $email, 'password' => $password]);

        Auth::login($customer, true);
        $request->session()->regenerate();
        $this->keepOrdersFromThisVisit($request);
        flash_message('success', t('auth.welcome', ['name' => $customer->name]));
        Tracking::flash('sign_up', ['method' => 'password']);

        return redirect()->intended(route('account.orders'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        flash_message('info', t('auth.signed_out'));

        return redirect()->route('home');
    }

    public function forgotForm(): View
    {
        return view('auth.forgot', ['title' => t('auth.forgot_title'), 'noindex' => true]);
    }

    /**
     * A reset link, sent by Banij: to the email, or by SMS to the mobile number,
     * whichever the customer typed. The answer is the same whether or not an
     * account uses it.
     */
    public function sendResetLink(Request $request, Messages $messages): RedirectResponse
    {
        $typed = trim(request_string($request, 'email'));

        if (filter_var($typed, FILTER_VALIDATE_EMAIL) !== false) {
            $credentials = ['email' => mb_strtolower($typed)];
            $channel = 'email';
        } elseif (($mobile = Customer::normaliseMobile($typed)) !== '') {
            $credentials = ['mobile' => $mobile];
            $channel = 'sms';
        } else {
            return back()->withErrors(['email' => t('auth.error.email_or_mobile')])->onlyInput('email');
        }

        Password::broker()->sendResetLink($credentials, function (Customer $customer, string $token) use ($messages, $channel): void {
            $messages->passwordReset($customer, $token, $channel);
        });

        flash_message('success', t('auth.reset_sent'));

        return back();
    }

    public function resetForm(Request $request, string $token): View
    {
        return view('auth.reset', [
            'title' => t('auth.reset_title'),
            'token' => $token,
            'email' => request_string($request, 'email'),
            'noindex' => true,
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $password = (string) $request->input('password', '');

        if (strlen($password) < self::MIN_PASSWORD) {
            return back()->withErrors(['password' => t('auth.error.password_short', ['n' => num((string) self::MIN_PASSWORD)])])->withInput($request->only('email'));
        }

        if ($password !== (string) $request->input('password_confirmation', '')) {
            return back()->withErrors(['password_confirmation' => t('auth.error.password_mismatch')])->withInput($request->only('email'));
        }

        $status = Password::reset(
            [
                'email' => mb_strtolower(request_string($request, 'email')),
                'token' => request_string($request, 'token'),
                'password' => $password,
                'password_confirmation' => $password,
            ],
            function (Customer $customer, string $password): void {
                $customer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                // Whoever knew the old password is signed out wherever they were.
                $customer->endOtherSessions();
                event(new PasswordReset($customer));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => t('auth.error.reset_invalid')])->withInput($request->only('email'));
        }

        flash_message('success', t('auth.reset_done'));

        return redirect()->route('login');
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
