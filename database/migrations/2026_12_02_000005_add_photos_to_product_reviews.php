<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Up to five photos with a review: their paths under public/uploads/reviews. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_reviews', 'photos')) {
            Schema::table('product_reviews', function (Blueprint $table): void {
                $table->json('photos')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_reviews', 'photos')) {
            Schema::table('product_reviews', function (Blueprint $table): void {
                $table->dropColumn('photos');
            });
        }
    }
};
