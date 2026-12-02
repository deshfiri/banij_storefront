<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The coupon a checkout was priced with, sent again with the order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkouts', function (Blueprint $table): void {
            if (! Schema::hasColumn('checkouts', 'coupon_code')) {
                $table->string('coupon_code', 64)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('checkouts', function (Blueprint $table): void {
            $table->dropColumn('coupon_code');
        });
    }
};
