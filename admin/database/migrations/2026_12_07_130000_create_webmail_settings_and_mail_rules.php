<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // General settings of one mailbox (for now the signature, as sanitized HTML).
        Schema::create('webmail_settings', function (Blueprint $table) {
            $table->id();
            $table->string('mailbox_email')->unique();
            $table->longText('signature')->nullable();
            $table->timestamps();
        });

        // Filters of one mailbox. They are turned into a Sieve script that Dovecot runs on delivery.
        Schema::create('mail_rules', function (Blueprint $table) {
            $table->id();
            $table->string('mailbox_email')->index();
            $table->string('name');
            $table->boolean('enabled')->default(true);
            // all = every condition must match, any = one is enough
            $table->string('match', 3)->default('all');
            // [{field: from|to|subject, op: contains|is, value}]
            $table->json('conditions');
            // [{type: move, folder}, {type: read}, {type: flag}]
            $table->json('actions');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_rules');
        Schema::dropIfExists('webmail_settings');
    }
};
