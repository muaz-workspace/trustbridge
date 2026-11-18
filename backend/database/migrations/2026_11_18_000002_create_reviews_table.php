<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * After a deal ends (COMPLETED or REFUNDED), buyer and seller may each rate the other once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete(); // who wrote it
            $table->foreignId('reviewee_id')->constrained('users')->cascadeOnDelete(); // who it is about
            $table->unsignedTinyInteger('rating');                                      // 1..5 stars
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['deal_id', 'reviewer_id']); // one review per person per deal
            $table->index('reviewee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
