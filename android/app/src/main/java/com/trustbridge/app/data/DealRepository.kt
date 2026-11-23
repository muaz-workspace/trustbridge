package com.trustbridge.app.data

import com.trustbridge.app.data.api.AgreementRequest
import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.ChatMessageDto
import com.trustbridge.app.data.api.ChatMessagesResponse
import com.trustbridge.app.data.api.ApiService
import com.trustbridge.app.data.api.CancelRequest
import com.trustbridge.app.data.api.DealDto
import com.trustbridge.app.data.api.PayResponse
import com.trustbridge.app.data.api.ReviewRequest
import com.trustbridge.app.data.api.PayoutDto
import com.trustbridge.app.data.api.PayoutRequest
import com.trustbridge.app.data.api.safeApiCall
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.File

/** Form values for A6 Create Deal. */
data class NewDeal(
    val role: String,            // "buyer" or "seller": the role the CREATOR takes
    val title: String,
    val description: String,
    val category: String,
    val itemCondition: String,
    val price: String,           // "4500" or "4500.50"
    val inspectionDays: Int,
)

class DealRepository(private val api: ApiService) {

    suspend fun myDeals(role: String? = null): ApiResult<List<DealDto>> = safeApiCall { api.deals(role).data }

    suspend fun deal(id: Long): ApiResult<DealDto> = safeApiCall { api.deal(id).data }

    suspend fun preview(code: String): ApiResult<DealDto> = safeApiCall { api.dealByCode(code.trim().uppercase()).data }

    suspend fun accept(id: Long): ApiResult<DealDto> = safeApiCall { api.acceptDeal(id).data }

    suspend fun pay(id: Long): ApiResult<PayResponse> = safeApiCall { api.payDeal(id) }

    suspend fun cancel(id: Long, reason: String?): ApiResult<DealDto> =
        safeApiCall { api.cancelDeal(id, CancelRequest(reason?.takeIf { it.isNotBlank() })).data }

    suspend fun ship(id: Long, courier: String, trackingNumber: String, proofPhoto: File, serialNumber: String = ""): ApiResult<DealDto> = safeApiCall {
        api.shipDeal(
            id, courier.trim().asText(), trackingNumber.trim().asText(), proofPhoto.asImagePart("proof_photo"),
            serialNumber.trim().takeIf { it.isNotEmpty() }?.asText(),
        ).data
    }

    /** Buyer: upload the unboxing video. Needed before confirm / dispute. */
    suspend fun uploadUnboxingVideo(id: Long, video: File): ApiResult<DealDto> = safeApiCall {
        api.uploadUnboxingVideo(id, MultipartBody.Part.createFormData("video", video.name, video.asRequestBody("video/mp4".toMediaType()))).data
    }

    suspend fun confirm(id: Long): ApiResult<DealDto> = safeApiCall { api.confirmDeal(id).data }

    suspend fun review(id: Long, rating: Int, comment: String): ApiResult<DealDto> =
        safeApiCall { api.reviewDeal(id, ReviewRequest(rating, comment.trim().ifBlank { null })).data }

    suspend fun raiseDispute(id: Long, reason: String, description: String, photos: List<File>): ApiResult<DealDto> = safeApiCall {
        api.raiseDispute(id, reason.asText(), description.trim().asText(), photos.map { it.asImagePart("evidence[]") }).data
    }

    suspend fun respondToDispute(disputeId: Long, response: String, photos: List<File>): ApiResult<DealDto> = safeApiCall {
        api.respondToDispute(disputeId, response.trim().asText(), photos.map { it.asImagePart("evidence[]") }).data
    }

    /** Refund after return: buyer sends the item back. */
    suspend fun shipReturn(id: Long, courier: String, trackingNumber: String, proofPhoto: File): ApiResult<DealDto> = safeApiCall {
        api.shipReturn(id, courier.trim().asText(), trackingNumber.trim().asText(), proofPhoto.asImagePart("proof_photo")).data
    }

    /** Refund after return: seller confirms the item came back (buyer refunded). */
    suspend fun confirmReturn(id: Long): ApiResult<DealDto> = safeApiCall { api.confirmReturn(id).data }

    /** Refund after return: seller says the returned item is not right (admin decides again). */
    suspend fun reportReturnProblem(id: Long, description: String, photos: List<File>): ApiResult<DealDto> = safeApiCall {
        api.reportReturnProblem(id, description.trim().asText(), photos.map { it.asImagePart("evidence[]") }).data
    }

    // ---------- Other party's details ----------

    suspend fun detailRequests(id: Long): ApiResult<List<com.trustbridge.app.data.api.DetailRequestDto>> = safeApiCall { api.detailRequests(id).data }

    suspend fun requestDetails(id: Long, stage: Int, reason: String, policeNumber: String, policeReport: File?): ApiResult<Unit> = safeApiCall {
        api.requestDetails(
            id, stage.toString().asText(), reason.trim().asText(),
            policeNumber.trim().takeIf { stage == 2 && it.isNotEmpty() }?.asText(),
            policeReport?.takeIf { stage == 2 }?.asImagePart("police_report"),
        )
    }

    // ---------- Chat ----------

    suspend fun chatMessages(id: Long, after: Long = 0): ApiResult<ChatMessagesResponse> = safeApiCall { api.chatMessages(id, after) }

    suspend fun sendChatMessage(id: Long, body: String, photo: File?): ApiResult<ChatMessageDto> = safeApiCall {
        api.sendChatMessage(id, body.trim().takeIf { it.isNotEmpty() }?.asText(), photo?.asImagePart("photo")).data
    }

    suspend fun markChatRead(id: Long): ApiResult<Unit> = safeApiCall { api.markChatRead(id) }

    suspend fun proposeAgreement(id: Long, outcome: String, note: String): ApiResult<DealDto> =
        safeApiCall { api.proposeAgreement(id, AgreementRequest(outcome, note.trim().ifBlank { null })).data }

    suspend fun answerAgreement(agreementId: Long, answer: String): ApiResult<DealDto> = safeApiCall { api.answerAgreement(agreementId, answer).data }

    /** Police hold: upload my police report ([isResult] false) or the police result (true). */
    suspend fun uploadPolice(disputeId: Long, isResult: Boolean, reportNumber: String, photo: File, note: String): ApiResult<DealDto> = safeApiCall {
        api.uploadPolice(
            disputeId, (if (isResult) "result" else "report").asText(), reportNumber.trim().asText(),
            photo.asImagePart("file"), note.trim().takeIf { it.isNotEmpty() }?.asText(),
        ).data
    }

    /** Answer the admin's "more evidence" question. */
    suspend fun answerEvidenceRequest(requestId: Long, answer: String, photos: List<File>): ApiResult<DealDto> = safeApiCall {
        api.answerEvidenceRequest(requestId, answer.trim().asText(), photos.map { it.asImagePart("evidence[]") }).data
    }

    private fun String.asText() = toRequestBody("text/plain".toMediaType())
    private fun File.asImagePart(field: String) =
        MultipartBody.Part.createFormData(field, name, asRequestBody("image/jpeg".toMediaType()))

    suspend fun create(deal: NewDeal, photos: List<File>): ApiResult<DealDto> = safeApiCall {
        val text = "text/plain".toMediaType()
        api.createDeal(
            role = deal.role.toRequestBody(text),
            title = deal.title.trim().toRequestBody(text),
            description = deal.description.trim().toRequestBody(text),
            category = deal.category.toRequestBody(text),
            itemCondition = deal.itemCondition.toRequestBody(text),
            price = deal.price.trim().toRequestBody(text),
            inspectionDays = deal.inspectionDays.toString().toRequestBody(text),
            photos = photos.map { MultipartBody.Part.createFormData("photos[]", it.name, it.asRequestBody("image/jpeg".toMediaType())) },
        ).data
    }
}

/** A5 seller bank details. */
class PayoutRepository(private val api: ApiService) {
    suspend fun get(): ApiResult<PayoutDto> = safeApiCall { api.payout() }

    suspend fun save(bankName: String, holder: String, accountNumber: String): ApiResult<PayoutDto> =
        safeApiCall { api.updatePayout(PayoutRequest(bankName.trim(), holder.trim(), accountNumber.filter { it.isDigit() })) }
}
