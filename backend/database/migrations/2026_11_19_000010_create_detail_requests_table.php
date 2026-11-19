<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user asks the admin for the OTHER party's details (e.g. after being cheated), in stages:
 *   stage 1: full name (as on the verified IC) + phone       - needs a reason
 *   stage 2: IC number + IC front photo (after stage 1)      - needs a police report number + file
 * The admin approves or rejects; released details are shown for 30 days; the other party is told.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detail_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('stage');                      // 1 or 2
            $table->text('reason');
            $table->string('police_report_number', 60)->nullable();    // stage 2
            $table->string('police_report_path')->nullable();          // stage 2
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('admin_note')->nullable();                    // shown to the requester
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at')->nullable();               // released details hidden after this
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detail_requests');
    }
};
