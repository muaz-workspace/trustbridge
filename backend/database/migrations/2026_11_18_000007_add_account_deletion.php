<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin "Delete user" (see UserDeletionService).
 *  - users.account_deleted_at: set when the account was anonymised (kept only because old deals point to it).
 *  - account_deletions: audit log of every deletion (who, when, why), kept even after the user row is gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('account_deleted_at')->nullable()->after('account_status');
        });

        Schema::create('account_deletions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('former_user_id')->index(); // no foreign key: the user may be gone
            $table->enum('method', ['removed', 'anonymised']);     // removed = row deleted; anonymised = personal data wiped
            $table->text('reason');
            $table->unsignedInteger('deals_kept')->default(0);
            $table->unsignedInteger('deals_cancelled')->default(0);
            $table->foreignId('admin_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('account_deleted_at'));
    }
};
