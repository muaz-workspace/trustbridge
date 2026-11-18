<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained()->cascadeOnDelete(); // one per deal
            $table->foreignId('raised_by')->constrained('users');                    // the buyer
            $table->enum('reason', ['not_received', 'not_as_described', 'damaged', 'fake', 'other']);
            $table->text('description');
            $table->text('seller_response')->nullable();
            $table->enum('status', ['open', 'resolved'])->default('open');
            $table->enum('decision', ['refund', 'release'])->nullable();             // full only
            $table->text('decision_reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete(); // admin
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disputes');
    }
};
