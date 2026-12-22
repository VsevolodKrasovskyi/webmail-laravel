<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tokens of other applications calling this panel's REST API (not the `api_keys` table: those are outgoing, e.g. Cloudflare). */
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Only the SHA-256 of the token is stored, the token itself is shown once when it is created.
            $table->string('token_hash', 64)->unique();
            $table->string('token_hint', 8);
            // Zones the token may use: domains, mailboxes, users.
            $table->json('scopes');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
