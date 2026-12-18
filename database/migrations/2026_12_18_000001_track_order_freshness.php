<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * How fresh this shop's copy of an order is. A webhook never asks Banij
 * anything back: it applies the status it carries when that is newer than
 * what is kept (erp_updated_at), or marks the order to be read again shortly
 * (refresh_due_at), which a scheduled run does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'erp_updated_at')) {
                $table->timestamp('erp_updated_at')->nullable();
            }

            if (! Schema::hasColumn('orders', 'refresh_due_at')) {
                $table->timestamp('refresh_due_at')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['refresh_due_at']);
            $table->dropColumn(['erp_updated_at', 'refresh_due_at']);
        });
    }
};
