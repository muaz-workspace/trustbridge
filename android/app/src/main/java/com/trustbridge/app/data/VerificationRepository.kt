package com.trustbridge.app.data

import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.ApiService
import com.trustbridge.app.data.api.VerificationStatusResponse
import com.trustbridge.app.data.api.safeApiCall
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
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
        val text = "text/plain".toMediaType()
        api.submitVerification(
            fullName = fullName.trim().toRequestBody(text),
            icNumber = icNumber.trim().toRequestBody(text),
            livenessChallenge = challenge.joinToString(",").toRequestBody(text),
            icFront = icFront.toPart("ic_front", "image/jpeg"),
            icBack = icBack.toPart("ic_back", "image/jpeg"),
            faceVideo = faceVideo.toPart("face_video", "video/mp4"),
            icPhotoNumber = icPhotoNumber?.toRequestBody(text),
            icPhotoProblem = icPhotoProblem?.toRequestBody(text),
        )
    }

    private fun File.toPart(field: String, mimeType: String) =
        MultipartBody.Part.createFormData(field, name, asRequestBody(mimeType.toMediaType()))
}
