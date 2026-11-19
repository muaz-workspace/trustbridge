<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat between the buyer and the seller of a deal (text + photos). The admin can read it on the deal and
 * dispute pages, and still makes every money decision. During a dispute either side can propose an agreement
 * (refund / release / refund after return) that the other accepts or declines; the admin sees the result.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = system line ("Ali proposed ...")
            $table->text('body')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->index(['deal_id', 'id']);
        });

        Schema::create('deal_chat_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->timestamps();
            $table->unique(['deal_id', 'user_id']);
        });

        Schema::create('deal_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proposed_by')->constrained('users');
            $table->enum('outcome', ['refund', 'release', 'refund_after_return']);
            $table->text('note')->nullable();
            $table->enum('status', ['pending', 'accepted', 'declined', 'withdrawn'])->default('pending');
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_agreements');
        Schema::dropIfExists('deal_chat_reads');
        Schema::dropIfExists('deal_messages');
    }
};
