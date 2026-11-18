<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stripe does not let a Malaysian platform create connected accounts that receive
 * transfers (the platform would have to be loss-liable, which is blocked in MY).
 * So the money is still collected and held by Stripe on the platform account, but on
 * release the ADMIN pays the seller by bank transfer and records the reference.
 *
 *  users:  seller bank details instead of a Stripe Connect account id
 *  deals:  who paid the seller, when, and the bank transfer reference
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('stripe_account_id');

            $table->string('payout_bank_name', 100)->nullable()->after('account_status');
            $table->string('payout_account_holder')->nullable()->after('payout_bank_name');
            $table->text('payout_account_number')->nullable()->after('payout_account_holder'); // encrypted by the model
        });

        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('stripe_transfer_id');

            $table->timestamp('seller_paid_at')->nullable()->after('completed_at');
            $table->string('seller_payout_reference', 100)->nullable()->after('seller_paid_at');
            $table->foreignId('seller_paid_by')->nullable()->after('seller_payout_reference')
                ->constrained('users')->nullOnDelete(); // admin who recorded the bank transfer
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('seller_paid_by');
            $table->dropColumn(['seller_paid_at', 'seller_payout_reference']);
            $table->string('stripe_transfer_id')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['payout_bank_name', 'payout_account_holder', 'payout_account_number']);
            $table->string('stripe_account_id')->nullable();
        });
    }
};
