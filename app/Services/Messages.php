<?php

namespace App\Services;

use App\Erp\Client;
use App\Erp\ErpException;
use App\Models\ContactMessage;
use App\Models\Customer;
use Illuminate\Support\Str;

/**
 * Email and SMS this shop sends go out through Banij (the storefront API's
 * `POST messages`), so the site needs no mail server or SMS gateway of its own.
 *
 * Banij only sends known kinds of message: a password-reset link to the customer
 * who asked (by email or SMS), and a contact-form message, which it keeps for
 * the shop to read and emails to the shop's own contact address. Each returns whether Banij accepted it; a refusal is reported,
 * never shown to the customer.
 */
final class Messages
{
    public function __construct(private readonly Client $erp) {}

    /**
     * Send a reset link to the customer: to their email, or by SMS to their mobile.
     *
     * @param  'email'|'sms'  $channel
     */
    public function passwordReset(Customer $customer, string $token, string $channel): bool
    {
        return $this->send([
            'type' => 'password_reset',
            'to' => $channel === 'sms' ? ['mobile' => $customer->mobile] : ['email' => $customer->email],
            'name' => $customer->name,
            'url' => route('password.reset', ['token' => $token, 'email' => $customer->email]),
            'expires_minutes' => (int) config('auth.passwords.customers.expire', 60),
        ]);
    }

    /** Hand a contact-form message to Banij, which keeps it for the shop and emails it on. */
    public function contactMessage(ContactMessage $message): bool
    {
        return $this->send([
            'type' => 'contact_message',
            'from' => ['name' => $message->name, 'email' => $message->email, 'phone' => $message->phone],
            'subject' => $message->subject,
            'message' => $message->message,
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function send(array $body): bool
    {
        try {
            $this->erp->post('/messages', $body + ['locale' => app()->getLocale()], (string) Str::uuid());

            return true;
        } catch (ErpException $refused) {
            report($refused);

            return false;
        }
    }
}
