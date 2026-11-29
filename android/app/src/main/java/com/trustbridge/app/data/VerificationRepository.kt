package com.trustbridge.app.data

import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.ApiService
import com.trustbridge.app.data.api.VerificationStatusResponse
import com.trustbridge.app.data.api.safeApiCall
import com.trustbridge.app.data.api.asImagePart
import com.trustbridge.app.data.api.asText
import com.trustbridge.app.data.api.asVideoPart
import java.io.File

/** A4: read the current verification status and upload a new request. */
class VerificationRepository(private val api: ApiService) {

    suspend fun status(): ApiResult<VerificationStatusResponse> = safeApiCall { api.verificationStatus() }

    /**
     * @param challenge actions the user performed in the video, e.g. listOf("turn_left", "blink", "smile")
     */
    suspend fun submit(
        fullName: String,
        icNumber: String,
        challenge: List<String>,
        icFront: File,
        icBack: File,
        faceVideo: File,
        icPhotoNumber: String? = null,
        icPhotoProblem: String? = null,
    ): ApiResult<VerificationStatusResponse> = safeApiCall {
        api.submitVerification(
            fullName = fullName.trim().asText(),
            icNumber = icNumber.trim().asText(),
            livenessChallenge = challenge.joinToString(",").asText(),
            icFront = icFront.asImagePart("ic_front"),
            icBack = icBack.asImagePart("ic_back"),
            faceVideo = faceVideo.asVideoPart("face_video"),
            icPhotoNumber = icPhotoNumber?.asText(),
            icPhotoProblem = icPhotoProblem?.asText(),
        )
    }
}
