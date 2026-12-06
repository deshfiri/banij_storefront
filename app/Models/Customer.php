<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A shopper with an account on this storefront.
 *
 * @property int $id
 * @property string $name
 * @property string $mobile 01XXXXXXXXX
 * @property string|null $email lowercased; an account may have none
 * @property string $password
 * @property string|null $banij_customer_id the account's own record in Banij, once it has one
 * @property Carbon|null $mobile_verified_at when Banij checked the number with an SMS code
 * @property Carbon|null $email_verified_at when Banij checked the email with an emailed code
 * @property Carbon|null $created_at
 */
class Customer extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'mobile', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'mobile_verified_at' => 'datetime', 'email_verified_at' => 'datetime'];
    }

    /** What Banij knows this account by, and every order placed while signed in to it carries. */
    public function storefrontReference(): string
    {
        return 'sf-customer-'.$this->getKey();
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<CustomerAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function defaultAddress(): ?CustomerAddress
    {
        return $this->addresses()->orderByDesc('is_default')->latest('id')->first();
    }

    /**
     * Sign this customer out everywhere but the given session: after the
     * password changes, a phone or computer that knew the old one is out too.
     * Remembered sign-ins end with the new remember token the caller saves.
     * Sessions kept in files or a cache are not listed by customer, so only
     * the database driver (the default) can be swept.
     */
    public function endOtherSessions(?string $keepSessionId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table((string) config('session.table', 'sessions'))
            ->where('user_id', $this->getKey())
            ->when($keepSessionId !== null, fn ($query) => $query->where('id', '!=', $keepSessionId))
            ->delete();
    }

    /** An email as kept everywhere: trimmed and lowercased, or null when there is none. */
    public static function normaliseEmail(?string $typed): ?string
    {
        $email = mb_strtolower(trim((string) $typed));

        return $email === '' ? null : $email;
    }

    /**
     * A Bangladeshi mobile number as 01XXXXXXXXX, or '' when it is not one.
     *
     * Accepted however it is typed — 01712345678, 01712-345678, 1712345678,
     * 8801712345678, +880 1712-345678 — but it must be a real Bangladeshi
     * mobile: 01, then an operator digit 3–9, then eight more digits.
     */
    public static function normaliseMobile(string $typed): string
    {
        $digits = preg_replace('/\D/', '', $typed) ?? '';

        if (strlen($digits) === 13 && str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0'.$digits;
        }

        return preg_match('/^01[3-9]\d{8}$/', $digits) === 1 ? $digits : '';
    }
}
