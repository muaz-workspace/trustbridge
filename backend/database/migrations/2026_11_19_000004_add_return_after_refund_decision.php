<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Refund after return": instead of refunding at once, the admin can decide that the buyer must
 * first send the item back. Two new deal states and the return details on the dispute:
 *
 *   DISPUTED -> RETURN_REQUESTED (admin) -> RETURN_SHIPPED (buyer sends it back) -> REFUNDED (seller confirms, or automatic)
 *   RETURN_REQUESTED -> COMPLETED (system: the buyer did not send it back in time)
 *   RETURN_SHIPPED   -> DISPUTED  (seller: "problem with the return", the admin decides again)
 */
return new class extends Migration
{
    private const OLD = ['PENDING_ACCEPTANCE', 'AWAITING_PAYMENT', 'PAYMENT_PENDING', 'FUNDS_HELD',
        'SHIPPED', 'COMPLETED', 'DISPUTED', 'REFUNDED', 'CANCELLED'];

    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->enum('status', [...self::OLD, 'RETURN_REQUESTED', 'RETURN_SHIPPED'])->default('PENDING_ACCEPTANCE')->change();
        });

        Schema::table('disputes', function (Blueprint $table) {
            $table->enum('decision', ['refund', 'release', 'refund_after_return'])->nullable()->change();

            // The buyer's return parcel (like shipments, but the other way)
            $table->string('return_courier', 50)->nullable()->after('decided_at');
            $table->string('return_tracking_number', 100)->nullable()->after('return_courier');
            $table->string('return_proof_photo_path')->nullable()->after('return_tracking_number');
            $table->timestamp('return_shipped_at')->nullable()->after('return_proof_photo_path');
            // The seller says the returned item is not right (different item, wrong serial, missing)
            $table->text('return_problem')->nullable()->after('return_shipped_at');
            $table->timestamp('return_problem_at')->nullable()->after('return_problem');
            // 24-hour reminders, sent once (deals:process-deadlines)
            $table->timestamp('return_reminder_sent_at')->nullable()->after('return_problem_at');
            $table->timestamp('return_check_reminder_sent_at')->nullable()->after('return_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('disputes', function (Blueprint $table) {
            $table->dropColumn(['return_courier', 'return_tracking_number', 'return_proof_photo_path', 'return_shipped_at',
                'return_problem', 'return_problem_at', 'return_reminder_sent_at', 'return_check_reminder_sent_at']);
            $table->enum('decision', ['refund', 'release'])->nullable()->change();
        });
        Schema::table('deals', function (Blueprint $table) {
            $table->enum('status', self::OLD)->default('PENDING_ACCEPTANCE')->change();
        });
    }
};
