<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* What a contact-page message is about (the DFCOMMERCE form asks for a subject). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contact_messages', 'subject')) {
            Schema::table('contact_messages', function (Blueprint $table): void {
                $table->string('subject', 200)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('contact_messages', 'subject')) {
            Schema::table('contact_messages', function (Blueprint $table): void {
                $table->dropColumn('subject');
            });
        }
    }
};
