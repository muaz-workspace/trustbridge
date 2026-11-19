<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IC photo check: the phone reads the IC number from the IC front photo (ML Kit text recognition, on the
 * phone, nothing sent anywhere else) and sends what it read. The server compares it with the typed number.
 * Only a HINT for the reviewer, who still decides; the phone could be tampered with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verifications', function (Blueprint $table) {
            $table->text('ic_photo_number')->nullable()->after('ic_number_hash');            // encrypted, like ic_number
            $table->enum('ic_photo_check', ['match', 'mismatch', 'unreadable'])->nullable()->after('ic_photo_number');
            $table->string('ic_photo_problem', 20)->nullable()->after('ic_photo_check');      // why unreadable: blurry / dark / glare / not_found
        });
    }

    public function down(): void
    {
        Schema::table('verifications', function (Blueprint $table) {
            $table->dropColumn(['ic_photo_number', 'ic_photo_check', 'ic_photo_problem']);
        });
    }
};
