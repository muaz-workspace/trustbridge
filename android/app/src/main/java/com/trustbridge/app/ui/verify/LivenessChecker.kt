package com.trustbridge.app.ui.verify

import kotlin.math.abs

/** One action the user must do in the face video. `code` is what the backend stores. */
enum class Challenge(val code: String, val instruction: String) {
    TURN_LEFT("turn_left", "Slowly turn your head to the left"),
    TURN_RIGHT("turn_right", "Slowly turn your head to the right"),
    BLINK("blink", "Blink your eyes a few times"),
    SMILE("smile", "Smile"),
    NOD("nod", "Nod your head up and down"),
}

/**
 * What ML Kit saw in ONE camera frame (only the numbers we need).
 * [faceCount] 0 = no face, 1 = good, 2+ = someone else is in the picture.
 */
data class FaceFrame(
    val timeMs: Long,                  // since recording started
    val faceCount: Int,
    val headYaw: Float = 0f,           // left/right turn in degrees (ML Kit headEulerAngleY)
    val headPitch: Float = 0f,         // up/down in degrees (ML Kit headEulerAngleX)
    val leftEyeOpen: Float? = null,    // 0..1, null if ML Kit is not sure
    val rightEyeOpen: Float? = null,
    val smiling: Float? = null,        // 0..1
)

data class LivenessResult(val passed: Boolean, val problems: List<String>)

/**
 * Basic on-phone liveness check for the face video (DESIGN.md section 3).
 *
 * The video is [durationMs] long and split into equal parts, one per challenge
 * (15 s with 3 challenges = 5 s each). The video passes when:
 *   - exactly one face is visible in most frames (no printed photo held next to someone, no empty frame),
 *   - each challenge was really done during (or just after) its own part of the video.
 *
 * This is NOT certified anti-spoofing: a replayed video could still pass. That is why an
 * admin still watches every video before approving.
 *
 * Note on turning: front-camera images are mirrored on some phones, so we accept a clear turn in
 * either direction rather than risk failing honest users.
 */
class LivenessChecker(
    val challenges: List<Challenge>,
    val durationMs: Long = 15_000,
) {
    private val partMs = durationMs / challenges.size

    fun evaluate(frames: List<FaceFrame>): LivenessResult {
        val problems = mutableListOf<String>()

        if (frames.size < 10) {
            return LivenessResult(false, listOf("The camera did not capture enough frames. Please try again."))
        }

        val oneFace = frames.count { it.faceCount == 1 }
        val manyFaces = frames.count { it.faceCount > 1 }
        if (oneFace < frames.size * MIN_ONE_FACE_SHARE) {
            problems += "Keep your whole face inside the frame for the full 15 seconds."
        }
        if (manyFaces > frames.size * MAX_MANY_FACES_SHARE) {
            problems += "Only one person may be in the video."
        }

        challenges.forEachIndexed { index, challenge ->
            // Allow 1.5 s extra after each part: people react a little late to a new instruction.
            val start = index * partMs
            val end = start + partMs + GRACE_MS
            val inPart = frames.filter { it.faceCount == 1 && it.timeMs in start..end }
            if (!isDone(challenge, inPart)) {
                problems += "We did not see you do: \"${challenge.instruction}\"."
            }
        }

        return LivenessResult(problems.isEmpty(), problems)
    }

    private fun isDone(challenge: Challenge, frames: List<FaceFrame>): Boolean = when (challenge) {
        Challenge.TURN_LEFT, Challenge.TURN_RIGHT -> frames.any { abs(it.headYaw) >= TURN_DEGREES }
        Challenge.NOD -> {
            val pitches = frames.map { it.headPitch }
            pitches.isNotEmpty() && (pitches.max() - pitches.min()) >= NOD_DEGREES
        }
        Challenge.SMILE -> frames.any { (it.smiling ?: 0f) >= SMILE_PROBABILITY }
        Challenge.BLINK -> {
            // A blink = eyes seen open, then both closed.
            val firstOpen = frames.indexOfFirst { eyesOpen(it) }
            firstOpen >= 0 && frames.drop(firstOpen + 1).any { eyesClosed(it) }
        }
    }

    private fun eyesOpen(f: FaceFrame) = (f.leftEyeOpen ?: 0f) >= 0.7f && (f.rightEyeOpen ?: 0f) >= 0.7f
    private fun eyesClosed(f: FaceFrame) =
        f.leftEyeOpen != null && f.rightEyeOpen != null && f.leftEyeOpen <= 0.3f && f.rightEyeOpen <= 0.3f

    companion object {
        const val MIN_ONE_FACE_SHARE = 0.8   // 80 % of frames must show exactly one face
        const val MAX_MANY_FACES_SHARE = 0.05
        const val GRACE_MS = 1_500L
        const val TURN_DEGREES = 25f
        const val NOD_DEGREES = 20f
        const val SMILE_PROBABILITY = 0.7f

        /** 3 different random challenges, e.g. [TURN_LEFT, BLINK, SMILE]. */
        fun randomChallenges(count: Int = 3): List<Challenge> = Challenge.entries.shuffled().take(count)
    }
}
