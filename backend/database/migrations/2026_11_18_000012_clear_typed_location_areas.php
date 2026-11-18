<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The area used to be typed (or edited) by the user, so it could say anything.
 * From now on it only comes from the phone's GPS (AreaResolver). Clear the old typed
 * values so nobody sees an unchecked area that looks like a GPS one; users tap
 * "Detect my location" once to fill it again.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('location_area')->update(['location_area' => null, 'location_updated_at' => null]);
    }

    public function down(): void
    {
        // Nothing to bring back: the old typed text is gone on purpose.
    }
};
