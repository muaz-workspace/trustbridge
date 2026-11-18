<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forgot password (app): a 6-digit code is emailed. password_reset_tokens.token holds the HASH of that code.
 * attempts = wrong guesses so far; after 5 the code is deleted and a new one must be requested.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->unsignedTinyInteger('attempts')->default(0)->after('token');
        });
    }

    public function down(): void
    {
        Schema::table('password_reset_tokens', fn (Blueprint $table) => $table->dropColumn('attempts'));
    }
};
