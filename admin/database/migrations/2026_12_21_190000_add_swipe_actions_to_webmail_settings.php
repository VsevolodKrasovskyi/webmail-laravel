<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a swipe on a message does on a phone. Null means the default (see WebmailSetting).
        Schema::table('webmail_settings', function (Blueprint $table) {
            $table->string('swipe_right', 16)->nullable();
            $table->string('swipe_left', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('webmail_settings', function (Blueprint $table) {
            $table->dropColumn(['swipe_right', 'swipe_left']);
        });
    }
};
