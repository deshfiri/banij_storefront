<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * One spelling for a customer's number and email everywhere (D53): an order's
 * mobile as 01XXXXXXXXX, emails lowercased and trimmed. Orders kept before
 * this held the number as typed (digits only, 8801…, 1…) and the email as
 * typed. Nothing is dropped: a number that is not a Bangladeshi mobile stays
 * as it was, and an email another account already spells the same way is
 * left alone. down() keeps the tidied values.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')->select(['id', 'customer_mobile', 'customer_email'])->chunkById(500, function ($orders): void {
            foreach ($orders as $order) {
                $changes = [];
                $mobile = self::mobile((string) $order->customer_mobile);

                if ($mobile !== '' && $mobile !== $order->customer_mobile) {
                    $changes['customer_mobile'] = $mobile;
                }

                if ($order->customer_email !== null) {
                    $email = mb_strtolower(trim((string) $order->customer_email));
                    $email = $email === '' ? null : $email;

                    if ($email !== $order->customer_email) {
                        $changes['customer_email'] = $email;
                    }
                }

                if ($changes !== []) {
                    DB::table('orders')->where('id', $order->id)->update($changes);
                }
            }
        });

        if (Schema::hasTable('customers')) {
            DB::table('customers')->select(['id', 'email'])->whereNotNull('email')->chunkById(500, function ($customers): void {
                foreach ($customers as $customer) {
                    $email = mb_strtolower(trim((string) $customer->email));
                    $email = $email === '' ? null : $email;

                    if ($email === $customer->email) {
                        continue;
                    }

                    // Two accounts that differed only in capitals: the later one keeps its spelling.
                    $taken = $email !== null && DB::table('customers')->where('email', $email)->where('id', '!=', $customer->id)->exists();

                    if (! $taken) {
                        DB::table('customers')->where('id', $customer->id)->update(['email' => $email]);
                    }
                }
            });
        }

        if (! Schema::hasIndex('orders', ['customer_email'])) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->index('customer_email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('orders', ['customer_email'])) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->dropIndex(['customer_email']);
            });
        }
    }

    /** As Customer::normaliseMobile() reads a number today, kept here so this step never changes. */
    private static function mobile(string $typed): string
    {
        $digits = preg_replace('/\D/', '', $typed) ?? '';

        if (strlen($digits) === 13 && str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0'.$digits;
        }

        return preg_match('/^01[3-9]\d{8}$/', $digits) === 1 ? $digits : '';
    }
};
