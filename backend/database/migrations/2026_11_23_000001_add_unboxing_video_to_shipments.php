<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unboxing video: after the seller ships, the buyer MUST record a video in the app while opening the
 * parcel (sealed box + label first, then the item) before they can confirm or raise a dispute.
 * It is proof for the admin if there is a dispute later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('unboxing_video_path')->nullable()->after('proof_photo_path'); // private storage
            $table->timestamp('unboxing_uploaded_at')->nullable()->after('unboxing_video_path');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn(['unboxing_video_path', 'unboxing_uploaded_at']);
        });
    }
};
