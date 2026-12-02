<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A saved address keeps the delivery area chosen for it (division → district →
 * upazila, as checkout asks), so checkout can pick the same area again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            if (! Schema::hasColumn('customer_addresses', 'area_id')) {
                $table->string('area_id', 80)->nullable();
            }
            if (! Schema::hasColumn('customer_addresses', 'area_path')) {
                $table->string('area_path', 300)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table): void {
            $table->dropColumn(['area_id', 'area_path']);
        });
    }
};
