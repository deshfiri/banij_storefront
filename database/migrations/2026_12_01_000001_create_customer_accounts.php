<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Customer accounts on this storefront: sign in, saved addresses, and the orders
 * a customer placed while signed in (or added with the order's reference and the
 * number it was placed with). The ERP stays the source of truth for every order.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customers')) {
            Schema::create('customers', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 160);
                // 01XXXXXXXXX: the last ten digits, however it was typed.
                $table->string('mobile', 32)->unique();
                $table->string('email', 254)->nullable()->unique();
                $table->string('password');
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('customer_addresses')) {
            Schema::create('customer_addresses', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('label', 40)->nullable();
                $table->string('name', 160);
                $table->string('phone', 32);
                $table->string('line1', 255);
                $table->string('line2', 255)->nullable();
                $table->string('city', 120);
                $table->string('district', 120)->nullable();
                $table->string('postcode', 20)->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table): void {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasColumn('orders', 'customer_id')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->unsignedBigInteger('customer_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'customer_id')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->dropIndex(['customer_id']);
                $table->dropColumn('customer_id');
            });
        }

        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('customer_addresses');
        Schema::dropIfExists('customers');
    }
};
