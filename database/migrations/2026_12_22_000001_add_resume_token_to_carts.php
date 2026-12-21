<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The short name in the link that opens a basket again (/c/{token}), for a
 * shopper who left the checkout. Never the cookie's own token: whoever has the
 * link gets a copy of the goods, not the visitor's basket.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('carts', 'resume_token')) {
            Schema::table('carts', function (Blueprint $table): void {
                $table->string('resume_token', 16)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->dropUnique(['resume_token']);
            $table->dropColumn('resume_token');
        });
    }
};
