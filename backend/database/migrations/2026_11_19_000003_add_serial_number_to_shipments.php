<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Serial number / IMEI of the item, entered by the seller when shipping (optional, recommended).
 * In a dispute the buyer's photos must show the same number, so a real item cannot be swapped for a copy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('serial_number', 64)->nullable()->after('tracking_number');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn('serial_number');
        });
    }
};
