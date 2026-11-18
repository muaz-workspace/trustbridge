<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff roles (only for users with role = 'admin'):
 *   super    - everything, incl. changing other admins' roles
 *   reviewer - verifications, reports, flag/suspend users
 *   finance  - seller payouts, dispute refund/release (moves money)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('admin_role', ['super', 'reviewer', 'finance'])->nullable()->after('role');
        });

        // Existing admins keep full access.
        DB::table('users')->where('role', 'admin')->update(['admin_role' => 'super']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('admin_role');
        });
    }
};
