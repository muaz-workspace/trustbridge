<?php

namespace Database\Factories;

use App\Models\Verification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fake verification requests for tests. The file paths are dummy strings
 * (no real files) unless a test overrides them.
 *
 * @extends Factory<Verification>
 */
class VerificationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'ic_number' => fake()->numerify('######-##-####'),
            'ic_front_path' => 'verifications/test/front.jpg',
            'ic_back_path' => 'verifications/test/back.jpg',
            'face_video_path' => 'verifications/test/face.mp4',
            'liveness_challenge' => 'turn_left,blink',
            'status' => Verification::STATUS_PENDING,
        ];
    }

    public function rejected(string $reason = 'IC photo is not clear'): static
    {
        return $this->state(fn () => [
            'status' => Verification::STATUS_REJECTED,
            'reject_reason' => $reason,
            'reviewed_at' => now(),
        ]);
    }
}
