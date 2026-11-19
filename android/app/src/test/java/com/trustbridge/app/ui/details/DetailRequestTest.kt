package com.trustbridge.app.ui.details

import com.trustbridge.app.data.api.DetailRequestDto
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

/** Which stage of the details request comes next. Run: ./gradlew testDebugUnitTest */
class DetailRequestTest {
    private fun req(stage: Int, status: String) = DetailRequestDto(id = stage.toLong(), stage = stage, status = status)

    @Test fun startsWithStage1() = assertEquals(1, nextStage(emptyList()))

    @Test fun nothingWhileOneIsWaiting() = assertNull(nextStage(listOf(req(1, "pending"))))

    @Test fun stage2OnlyAfterStage1WasReleased() {
        assertEquals(2, nextStage(listOf(req(1, "approved"))))
        assertEquals(1, nextStage(listOf(req(1, "rejected")))) // rejected: may ask again
    }

    @Test fun nothingMoreAfterStage2() = assertNull(nextStage(listOf(req(1, "approved"), req(2, "approved"))))
}
