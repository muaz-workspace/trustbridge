package com.trustbridge.app.ui.verify

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

/**
 * Tests the liveness rules with made-up frames (10 frames per second for 15 seconds),
 * so no camera or phone is needed. Run: ./gradlew testDebugUnitTest
 */
class LivenessCheckerTest {

    private val challenges = listOf(Challenge.TURN_LEFT, Challenge.BLINK, Challenge.SMILE)
    private val checker = LivenessChecker(challenges, durationMs = 15_000)

    /** A still, neutral face with eyes open for the whole 15 s. */
    private fun neutralVideo(faceCount: Int = 1) = (0 until 150).map { i ->
        FaceFrame(timeMs = i * 100L, faceCount = faceCount, leftEyeOpen = 0.95f, rightEyeOpen = 0.95f, smiling = 0.05f)
    }

    /** Replace frames between two times (seconds) with [change]. */
    private fun List<FaceFrame>.during(fromSec: Double, toSec: Double, change: (FaceFrame) -> FaceFrame) =
        map { if (it.timeMs in (fromSec * 1000).toLong()..(toSec * 1000).toLong()) change(it) else it }

    private fun honestVideo() = neutralVideo()
        .during(2.0, 3.0) { it.copy(headYaw = 35f) }                               // turn in part 1 (0-5 s)
        .during(7.0, 7.3) { it.copy(leftEyeOpen = 0.1f, rightEyeOpen = 0.1f) }     // blink in part 2 (5-10 s)
        .during(12.0, 13.0) { it.copy(smiling = 0.9f) }                            // smile in part 3 (10-15 s)

    @Test
    fun honest_user_doing_every_challenge_passes() {
        val result = checker.evaluate(honestVideo())
        assertTrue(result.problems.toString(), result.passed)
    }

    @Test
    fun turning_the_other_way_also_counts() {
        val result = checker.evaluate(honestVideo().during(2.0, 3.0) { it.copy(headYaw = -35f) })
        assertTrue(result.passed)
    }

    @Test
    fun a_still_photo_fails_every_challenge() {
        val result = checker.evaluate(neutralVideo())
        assertFalse(result.passed)
        assertEquals(3, result.problems.size)
    }

    @Test
    fun challenge_done_in_the_wrong_part_does_not_count() {
        // Smiles at 2 s (part 1) instead of 10-15 s (part 3)
        val video = neutralVideo()
            .during(2.0, 3.0) { it.copy(headYaw = 35f, smiling = 0.9f) }
            .during(7.0, 7.3) { it.copy(leftEyeOpen = 0.1f, rightEyeOpen = 0.1f) }
        val result = checker.evaluate(video)
        assertFalse(result.passed)
        assertTrue(result.problems.single().contains("Smile"))
    }

    @Test
    fun late_reaction_within_grace_period_counts() {
        // Turn happens at 5.8 s: just after part 1 ended, inside the 1.5 s grace
        val video = honestVideo().during(2.0, 3.0) { it.copy(headYaw = 0f) }.during(5.6, 5.9) { it.copy(headYaw = 30f) }
        assertTrue(checker.evaluate(video).passed)
    }

    @Test
    fun face_missing_most_of_the_time_fails() {
        val video = honestVideo().mapIndexed { i, f -> if (i % 3 == 0) f else f.copy(faceCount = 0) }
        val result = checker.evaluate(video)
        assertFalse(result.passed)
        assertTrue(result.problems.any { it.contains("whole face") })
    }

    @Test
    fun second_person_in_the_video_fails() {
        val video = honestVideo().during(0.0, 4.0) { it.copy(faceCount = 2) }
        val result = checker.evaluate(video)
        assertFalse(result.passed)
        assertTrue(result.problems.any { it.contains("one person") })
    }

    @Test
    fun closed_eyes_the_whole_time_is_not_a_blink() {
        val video = honestVideo().during(5.0, 10.0) { it.copy(leftEyeOpen = 0.1f, rightEyeOpen = 0.1f) }
        val result = checker.evaluate(video)
        assertFalse(result.passed)
        assertTrue(result.problems.single().contains("Blink"))
    }

    @Test
    fun nod_needs_real_up_and_down_movement() {
        val nodChecker = LivenessChecker(listOf(Challenge.NOD), durationMs = 15_000)
        assertFalse(nodChecker.evaluate(neutralVideo().during(3.0, 4.0) { it.copy(headPitch = 8f) }).passed)
        assertTrue(nodChecker.evaluate(neutralVideo().during(3.0, 4.0) { it.copy(headPitch = 15f) }.during(5.0, 6.0) { it.copy(headPitch = -10f) }).passed)
    }

    @Test
    fun random_challenges_are_three_different_ones() {
        repeat(20) {
            val picked = LivenessChecker.randomChallenges()
            assertEquals(3, picked.size)
            assertEquals(3, picked.toSet().size)
        }
    }
}
