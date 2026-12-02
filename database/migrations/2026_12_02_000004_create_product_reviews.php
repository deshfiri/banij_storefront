<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Reviews customers leave on a product they have received (a delivered order
 * of theirs held one of its SKUs). Kept here: the ERP has no reviews.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_reviews')) {
            Schema::create('product_reviews', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('product_slug', 190)->index();
                $table->string('order_public_id', 40);
                $table->string('sku', 64);
                $table->unsignedTinyInteger('rating');
                $table->string('title', 120)->nullable();
                $table->text('body');
                $table->string('author_name', 160);
                $table->boolean('published')->default(true);
                $table->timestamps();

                $table->unique(['customer_id', 'product_slug']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_reviews');
    }
};
