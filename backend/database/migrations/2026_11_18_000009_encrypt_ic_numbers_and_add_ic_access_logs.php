<?php

use App\Models\Verification;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IC number protection (PDPA):
 *  1. verifications.ic_number is now stored ENCRYPTED (Laravel 'encrypted' cast, key = APP_KEY).
 *     An encrypted value is long (~200 chars), so the column becomes TEXT.
 *  2. verifications.ic_number_hash: HMAC-SHA256 of the 12 digits, so admins can still SEARCH by full IC
 *     (encrypted values are different every time, so they cannot be searched directly).
 *  3. ic_access_logs: who looked at whose IC data, and when.
 * Existing rows are encrypted here, so nothing is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verifications', function (Blueprint $table) {
            $table->text('ic_number')->change();
            $table->string('ic_number_hash', 64)->nullable()->index()->after('ic_number');
        });

        // Encrypt the IC numbers already in the database (skip any that are already encrypted).
        DB::table('verifications')->orderBy('id')->each(function ($row) {
            if ($this->isEncrypted($row->ic_number)) {
                return;
            }
            DB::table('verifications')->where('id', $row->id)->update([
                'ic_number' => Crypt::encryptString($row->ic_number),
                'ic_number_hash' => Verification::icHash($row->ic_number),
            ]);
        });

        Schema::create('ic_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('subject_user_id')->index();          // whose IC; no foreign key, the log outlives the user
            $table->unsignedBigInteger('verification_id')->nullable()->index();
            $table->string('action', 40);                                    // see IcAccessLog::ACTIONS
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ic_access_logs');

        DB::table('verifications')->orderBy('id')->each(function ($row) {
            if ($this->isEncrypted($row->ic_number)) {
                DB::table('verifications')->where('id', $row->id)->update(['ic_number' => Crypt::decryptString($row->ic_number)]);
            }
        });

        Schema::table('verifications', function (Blueprint $table) {
            $table->dropColumn('ic_number_hash');
            $table->string('ic_number', 20)->change();
        });
    }

    private function isEncrypted(?string $value): bool
    {
        if ($value === null) {
            return false;
        }
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
