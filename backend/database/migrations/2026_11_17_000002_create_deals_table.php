<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The centre of the system. Roles are per deal: the creator fills either
     * seller_id or buyer_id; the other one stays NULL until someone joins with the code.
     */
    public function up(): void
    {
        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();       // 6-char join code, e.g. "K7P2QX"

            $table->foreignId('creator_id')->constrained('users');
            $table->foreignId('seller_id')->nullable()->constrained('users');
            $table->foreignId('buyer_id')->nullable()->constrained('users');

            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category', 50);            // camera, laptop, watch, ...
            $table->string('item_condition', 50);      // new, like_new, used, ...
            $table->decimal('price', 10, 2);           // MYR
            $table->unsignedTinyInteger('inspection_days')->default(3);

            // Only changed through App\Services\DealStateMachine (built in Step 4)
            $table->enum('status', [
                'PENDING_ACCEPTANCE', 'AWAITING_PAYMENT', 'PAYMENT_PENDING', 'FUNDS_HELD',
                'SHIPPED', 'COMPLETED', 'DISPUTED', 'REFUNDED', 'CANCELLED',
            ])->default('PENDING_ACCEPTANCE')->index();

            // Stripe ids only - never card data
            $table->string('stripe_checkout_session_id')->nullable()->unique();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('stripe_transfer_id')->nullable();
            $table->string('stripe_refund_id')->nullable();

            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deals');
    }
};
