<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official requests from the police / a court for a user's identity (PDPA: disclosure for preventing or
 * detecting crime, or by court order). A super admin records the request first; only then can the
 * disclosure PDF (IC, bank, deals) be exported. Every export is counted and written to ic_access_logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('subject_user_id')->index();   // no foreign key: the record outlives the user
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('agency', 40);                              // see AuthorityRequest::AGENCIES
            $table->string('report_number', 60);                       // police report no. / court order no.
            $table->string('request_reference', 100);                  // reference on the official letter
            $table->string('officer_name', 120);
            $table->string('officer_id', 60)->nullable();               // badge / staff number
            $table->date('received_on');
            $table->text('notes')->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('export_count')->default(0);
            $table->timestamp('last_exported_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_requests');
    }
};
