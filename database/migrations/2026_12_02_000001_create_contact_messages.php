<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Messages sent from the contact page. Kept here (the ERP has nowhere to take
 * them) and emailed to the shop's contact address.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contact_messages')) {
            Schema::create('contact_messages', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 160);
                $table->string('phone', 32);
                $table->string('email', 254)->nullable();
                $table->text('message');
                $table->unsignedBigInteger('customer_id')->nullable()->index();
                $table->timestamp('emailed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
