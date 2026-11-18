<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Remember that a deadline reminder was sent, so each reminder goes out only once per deal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->timestamp('ship_reminder_sent_at')->nullable()->after('seller_paid_by');
            $table->timestamp('inspection_reminder_sent_at')->nullable()->after('ship_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn(['ship_reminder_sent_at', 'inspection_reminder_sent_at']);
        });
    }
};
