<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            // The address book belongs to one mailbox, any address can be saved (not only this server's).
            $table->string('mailbox_email')->index();
            $table->string('email');
            $table->string('name')->nullable();
            $table->timestamps();

            $table->unique(['mailbox_email', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
