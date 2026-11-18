<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approximate area a user chose to show, e.g. "Shah Alam, Selangor".
 * The phone turns GPS into this text itself; coordinates are never sent or stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('location_area', 100)->nullable()->after('avatar_path');
            $table->timestamp('location_updated_at')->nullable()->after('location_area');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['location_area', 'location_updated_at']));
    }
};
