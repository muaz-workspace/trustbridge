<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Existing phone numbers 0123456789 -> +60123456789 (the format App\Support\Phone stores from now on). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('users')->whereNotNull('phone')->get(['id', 'phone']) as $row) {
            $plus = Phone::normalize($row->phone);
            if ($plus !== null && $plus !== $row->phone) {
                DB::table('users')->where('id', $row->id)->update(['phone' => $plus]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('users')->where('phone', 'like', '+60%')->get(['id', 'phone']) as $row) {
            DB::table('users')->where('id', $row->id)->update(['phone' => '0'.substr($row->phone, 3)]);
        }
    }
};
