<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Ask for more evidence": before deciding a dispute, an admin can ask the buyer or the seller a question
 * (e.g. "send a photo of the serial number"). The answer and its photos are kept with the dispute.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidence_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained()->cascadeOnDelete();
            $table->enum('party', ['buyer', 'seller']);              // who is asked
            $table->text('question');
            $table->foreignId('requested_by')->constrained('users');  // the admin
            $table->text('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_requests');
    }
};
