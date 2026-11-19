package com.trustbridge.app.ui.deals

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class PrimaryActionTest {
    @Test
    fun firstMainActionInPriorityOrderWins() {
        assertEquals("confirm", primaryAction(listOf("confirm", "dispute")))
        assertEquals("pay", primaryAction(listOf("cancel", "pay")))
        assertEquals("respond", primaryAction(listOf("review", "respond")))
    }

    // Refund after return: "Item received back" is the filled button, "Problem with the return" stays outlined.
    @Test
    fun returnActionsArePrimaryButNotTheProblemReport() {
        assertEquals("return", primaryAction(listOf("return")))
        assertEquals("confirm_return", primaryAction(listOf("confirm_return", "return_problem")))
        assertNull(primaryAction(listOf("return_problem")))
        assertEquals("answer_request", primaryAction(listOf("answer_request")))
        assertEquals("police_upload", primaryAction(listOf("police_upload")))
    }

    // Police hold: my report first, then the police result.
    @Test
    fun policeUploadAsksForTheReportThenTheResult() {
        fun dispute(vararg uploads: com.trustbridge.app.data.api.PoliceUploadDto) = com.trustbridge.app.data.api.DisputeDto(
            id = 1, status = "open", reason = "fake", description = "x",
            policeHold = com.trustbridge.app.data.api.PoliceHoldDto(uploads = uploads.toList()),
        )
        val mine = com.trustbridge.app.data.api.PoliceUploadDto(1, "buyer", mine = true, kind = "report", reportNumber = "K/1")
        val theirs = mine.copy(id = 2, from = "seller", mine = false)
        assertEquals("report", policeUploadKind(dispute()))
        assertEquals("report", policeUploadKind(dispute(theirs))) // the other side's report does not count
        assertEquals("result", policeUploadKind(dispute(mine)))
    }

    @Test
    fun reviewAloneIsPrimary() {
        assertEquals("review", primaryAction(listOf("review")))
    }

    @Test
    fun noMainActionMeansNoFilledButton() {
        assertNull(primaryAction(listOf("dispute", "cancel")))
        assertNull(primaryAction(emptyList()))
    }
}
