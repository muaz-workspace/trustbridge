<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A user reports another user to the admin (scam, fake item, abuse, ...). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reported_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete(); // optional: the deal it is about
            $table->enum('reason', ['scam', 'fake_item', 'abusive', 'no_show', 'other']);
            $table->text('description');
            $table->enum('status', ['open', 'resolved'])->default('open');
            $table->enum('outcome', ['no_action', 'flagged', 'suspended'])->nullable();
            $table->text('admin_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['reported_user_id', 'status']);
        });

        Schema::create('user_report_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_report_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_report_photos');
        Schema::dropIfExists('user_reports');
    }
};
