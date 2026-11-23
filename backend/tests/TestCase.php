<?php

namespace Tests;

use App\Models\Deal;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * The buyer must upload an unboxing video before confirming or disputing.
     * Tests that are not about the video use this to skip that step (creates the shipment if missing).
     */
    protected function giveUnboxingVideo(Deal $deal): Deal
    {
        $shipment = $deal->shipment()->firstOrCreate([], [
            'courier' => 'J&T', 'tracking_number' => 'JT1', 'shipped_at' => $deal->shipped_at ?? now(),
        ]);
        $shipment->forceFill(['unboxing_video_path' => "deals/{$deal->code}/unboxing/test.mp4", 'unboxing_uploaded_at' => now()])->save();

        return $deal->unsetRelation('shipment');
    }
}
