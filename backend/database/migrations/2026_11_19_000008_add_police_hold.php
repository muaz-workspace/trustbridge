<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Police hold: the admin cannot tell who lied, so the money stays held (deal stays DISPUTED) while both
 * parties make a police report and later upload the police result. Then the admin decides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disputes', function (Blueprint $table) {
            $table->timestamp('police_hold_at')->nullable()->after('decided_at');
            $table->text('police_hold_note')->nullable()->after('police_hold_at');        // shown to both parties
            $table->timestamp('police_reminder_sent_at')->nullable()->after('police_hold_note'); // every 14 days
        });

        Schema::create('police_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('kind', ['report', 'result']);   // the police report, later the result of the case
            $table->string('report_number', 60);          // e.g. "KAJANG/012345/26"
            $table->string('file_path');                  // photo or PDF, private storage
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('police_reports');
        Schema::table('disputes', function (Blueprint $table) {
            $table->dropColumn(['police_hold_at', 'police_hold_note', 'police_reminder_sent_at']);
        });
    }
};
