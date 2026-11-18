<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * History of every flag / suspend action by an admin (with reason).
     */
    public function up(): void
    {
        Schema::create('moderation_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();   // user being moderated
            $table->foreignId('admin_id')->constrained('users');
            $table->enum('action', ['flag', 'unflag', 'suspend', 'unsuspend']);
            $table->text('reason');
            $table->foreignId('dispute_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_actions');
    }
};
