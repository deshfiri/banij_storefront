<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * An account's own record in Banij (D53), and whether Banij has checked its
 * mobile number (an SMS code) and its email (an emailed code). A verified
 * number brings every order this shop took with it into the account; so does
 * a verified email. The email is optional: an account may have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('customers', 'banij_customer_id')) {
                $table->string('banij_customer_id', 40)->nullable()->unique();
            }

            if (! Schema::hasColumn('customers', 'mobile_verified_at')) {
                $table->timestamp('mobile_verified_at')->nullable();
            }

            if (! Schema::hasColumn('customers', 'email_verified_at')) {
                $table->timestamp('email_verified_at')->nullable();
            }
        });

        // Created nullable since accounts began; a table made another way is brought in line.
        $email = collect(Schema::getColumns('customers'))->firstWhere('name', 'email');

        if (is_array($email) && ! $email['nullable']) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->string('email', 254)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            if (Schema::hasColumn('customers', 'banij_customer_id')) {
                $table->dropUnique(['banij_customer_id']);
                $table->dropColumn('banij_customer_id');
            }

            foreach (['mobile_verified_at', 'email_verified_at'] as $column) {
                if (Schema::hasColumn('customers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
