package com.trustbridge.app.data.api

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/*
 * Kotlin versions of the JSON the Laravel API sends and receives.
 * Field names follow the API (snake_case) through @SerialName.
 */

@Serializable
data class LoginRequest(
    val email: String,
    val password: String,
    @SerialName("device_name") val deviceName: String = "android",
)

@Serializable
data class RegisterRequest(
    val name: String,
    val email: String,
    val phone: String,
    val password: String,
    @SerialName("password_confirmation") val passwordConfirmation: String,
    @SerialName("device_name") val deviceName: String = "android",
)

/** POST /forgot-password: a 6-digit code is emailed (same answer whether or not the email exists). */
@Serializable
data class ForgotPasswordRequest(val email: String)

/** POST /reset-password with the emailed code. */
@Serializable
data class ResetPasswordRequest(
    val email: String,
    val code: String,
    val password: String,
    @SerialName("password_confirmation") val passwordConfirmation: String,
)

/** Answer of POST /login and POST /register. */
@Serializable
data class AuthResponse(
    val token: String,
    val user: UserDto,
)

/** POST /auth/google: the ID token from Google's sign-in sheet. */
@Serializable
data class GoogleLoginRequest(
    @SerialName("id_token") val idToken: String,
    @SerialName("device_name") val deviceName: String = "android",
)

/** Like [AuthResponse], plus whether the account still needs a phone number (new Google accounts). */
@Serializable
data class GoogleAuthResponse(
    val token: String,
    val user: UserDto,
    @SerialName("needs_phone") val needsPhone: Boolean = false,
)

/** GET /me wraps the user in "data". */
@Serializable
data class DataWrapper<T>(val data: T)

@Serializable
data class UserDto(
    val id: Long,
    val name: String,
    val email: String,
    val phone: String? = null,
    @SerialName("verification_status") val verificationStatus: String, // unverified / pending / verified / rejected
    @SerialName("account_status") val accountStatus: String,           // active / flagged / suspended
    @SerialName("payout_ready") val payoutReady: Boolean = false,
    @SerialName("avatar_url") val avatarUrl: String? = null,
    @SerialName("name_locked") val nameLocked: Boolean = false, // verified: name must match the IC
    @SerialName("location_area") val locationArea: String? = null,          // "Kajang, Selangor" (from GPS) or null
    @SerialName("location_updated_at") val locationUpdatedAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    val isVerified get() = verificationStatus == "verified"
    val isSuspended get() = accountStatus == "suspended"
}

/** GET/POST /verification */
@Serializable
data class VerificationStatusResponse(
    @SerialName("verification_status") val verificationStatus: String,
    val latest: VerificationDto? = null,
)

@Serializable
data class VerificationDto(
    val id: Long,
    val status: String,                                   // pending / approved / rejected
    @SerialName("full_name") val fullName: String,
    @SerialName("ic_number") val icNumber: String,        // masked by the server: ******-**-5678
    @SerialName("reject_reason") val rejectReason: String? = null,
    @SerialName("submitted_at") val submittedAt: String? = null,
)

// ---------- Deals ----------

/** The other person in a deal (only public info). */
@Serializable
data class PartyDto(
    val id: Long,
    val name: String,
    @SerialName("avatar_url") val avatarUrl: String? = null,
    @SerialName("is_verified") val isVerified: Boolean,
    @SerialName("is_flagged") val isFlagged: Boolean,
    val rating: RatingDto = RatingDto(),
    val area: String? = null, // from their phone's GPS, e.g. "Kajang, Selangor"
    @SerialName("area_updated_at") val areaUpdatedAt: String? = null, // when it was detected
)

/** Average stars from past deals; average = null for someone nobody has rated yet. */
@Serializable
data class RatingDto(val average: Double? = null, val count: Int = 0)

@Serializable
data class ReviewDto(val rating: Int, val comment: String? = null, val at: String? = null)

/** mine = what I gave the other party; theirs = what they gave me. */
@Serializable
data class DealReviewsDto(val mine: ReviewDto? = null, val theirs: ReviewDto? = null)

@Serializable
data class ReviewRequest(val rating: Int, val comment: String? = null)

@Serializable
data class PhotoDto(val id: Long, val url: String) // url = signed link, works for 60 minutes

/** A deal from the point of view of the logged-in user (see backend DealResource). */
@Serializable
data class DealDto(
    val id: Long,
    val code: String,
    val title: String,
    val description: String? = null,
    val category: String,
    @SerialName("item_condition") val itemCondition: String,
    val price: String,                                        // "4500.00"
    @SerialName("inspection_days") val inspectionDays: Int,
    val status: String,
    @SerialName("my_role") val myRole: String? = null,        // buyer / seller / null (only previewing)
    @SerialName("open_role") val openRole: String? = null,    // role still free to join
    @SerialName("is_creator") val isCreator: Boolean = false,
    @SerialName("available_actions") val availableActions: List<String> = emptyList(),
    @SerialName("share_url") val shareUrl: String? = null,    // https://<server>/join/ABC123 (WhatsApp / QR)
    val seller: PartyDto? = null,
    val buyer: PartyDto? = null,
    val photos: List<PhotoDto> = emptyList(),
    val timeline: List<TimelineDto> = emptyList(),           // only in the full deal (GET /deals/{id})
    val shipment: ShipmentDto? = null,
    val dispute: DisputeDto? = null,
    @SerialName("seller_payout") val sellerPayout: SellerPayoutDto? = null,
    val reviews: DealReviewsDto? = null,
    @SerialName("receipt_url") val receiptUrl: String? = null, // PDF, signed link, only when finished
    @SerialName("report_pack_url") val reportPackUrl: String? = null, // police report pack PDF, only when disputed / refunded
    @SerialName("inspection_ends_at") val inspectionEndsAt: String? = null,
    @SerialName("ship_by") val shipBy: String? = null,                  // FUNDS_HELD: ship before this or the buyer is refunded
    @SerialName("auto_release_at") val autoReleaseAt: String? = null,   // SHIPPED: money released automatically at this time
    @SerialName("chat_unread") val chatUnread: Int = 0,                 // chat messages from the other party I have not read
    @SerialName("chat_open") val chatOpen: Boolean = false,             // both parties joined: the chat can be used
    val agreement: AgreementDto? = null,                                // dispute: proposal being discussed (pending / accepted)
    @SerialName("return_due_at") val returnDueAt: String? = null,       // RETURN_REQUESTED: buyer must send the item back by then
    @SerialName("return_check_ends_at") val returnCheckEndsAt: String? = null, // RETURN_SHIPPED: seller must check it by then
    @SerialName("accepted_at") val acceptedAt: String? = null,
    @SerialName("paid_at") val paidAt: String? = null,
    @SerialName("shipped_at") val shippedAt: String? = null,
    @SerialName("completed_at") val completedAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    /** The person on the other side, from my point of view. */
    val otherParty: PartyDto? get() = if (myRole == "seller") buyer else if (myRole == "buyer") seller else (seller ?: buyer)
}

/** One status change in the deal's history. */
@Serializable
data class TimelineDto(
    @SerialName("from_status") val fromStatus: String? = null,
    @SerialName("to_status") val toStatus: String,
    val note: String? = null,
    val actor: String,          // user name, or "System" for Stripe
    val at: String,
)

@Serializable
data class ShipmentDto(
    val courier: String,
    @SerialName("tracking_number") val trackingNumber: String,
    @SerialName("tracking_url") val trackingUrl: String? = null,
    @SerialName("serial_number") val serialNumber: String? = null, // serial no. / IMEI the seller recorded
    @SerialName("shipped_at") val shippedAt: String? = null,
    @SerialName("proof_photo_url") val proofPhotoUrl: String? = null,
    @SerialName("unboxing_uploaded_at") val unboxingUploadedAt: String? = null, // buyer's unboxing video, null = not yet
    @SerialName("unboxing_video_url") val unboxingVideoUrl: String? = null,     // buyer always; seller only after a dispute
)

@Serializable
data class EvidenceDto(val id: Long, val from: String, val url: String) // from = buyer / seller

@Serializable
data class DisputeDto(
    val id: Long,
    val status: String,                                           // open / resolved
    val reason: String,
    val description: String,
    @SerialName("seller_response") val sellerResponse: String? = null,
    val decision: String? = null,                                 // refund / release / refund_after_return
    @SerialName("decision_reason") val decisionReason: String? = null,
    @SerialName("decided_at") val decidedAt: String? = null,
    val evidence: List<EvidenceDto> = emptyList(),
    @SerialName("return") val returnParcel: ReturnParcelDto? = null,  // refund after return: what the buyer sent back
    @SerialName("return_problem") val returnProblem: String? = null,   // seller: the returned item is not right
    val requests: List<EvidenceRequestDto> = emptyList(),            // admin questions to ME (not the other party's)
    @SerialName("police_hold") val policeHold: PoliceHoldDto? = null,  // admin waits for police reports (money held)
)

/** Police hold: the admin's message and what each side has uploaded (only my own files have a link). */
@Serializable
data class PoliceHoldDto(
    val since: String? = null,
    val note: String? = null,
    val uploads: List<PoliceUploadDto> = emptyList(),
)

@Serializable
data class PoliceUploadDto(
    val id: Long,
    val from: String,            // buyer / seller
    val mine: Boolean = false,
    val kind: String,            // report / result
    @SerialName("report_number") val reportNumber: String,
    @SerialName("uploaded_at") val uploadedAt: String? = null,
    val url: String? = null,
)

/** My request to the admin for the other party's details (stage 1 name + phone, stage 2 IC). */
@Serializable
data class DetailRequestDto(
    val id: Long,
    val stage: Int,
    val status: String,                                         // pending / approved / rejected
    @SerialName("admin_note") val adminNote: String? = null,
    @SerialName("asked_at") val askedAt: String? = null,
    @SerialName("expires_at") val expiresAt: String? = null,
    val details: ReleasedDetailsDto? = null,                    // only while approved and not expired
)

@Serializable
data class ReleasedDetailsDto(
    @SerialName("full_name") val fullName: String,
    val phone: String? = null,
    @SerialName("phone_display") val phoneDisplay: String? = null,
    @SerialName("ic_number") val icNumber: String? = null,       // stage 2
    @SerialName("ic_photo_url") val icPhotoUrl: String? = null,  // stage 2, short signed link
)

@Serializable
data class DetailRequestsResponse(val data: List<DetailRequestDto>)

/** During a dispute: a proposal to settle it ("refund after return"). The admin still decides. */
@Serializable
data class AgreementDto(
    val id: Long,
    val outcome: String,      // refund / release / refund_after_return
    val note: String? = null,
    val status: String,       // pending / accepted
    @SerialName("proposed_by_me") val proposedByMe: Boolean = false,
)

/** One chat message. from = me / other / system ("Ali proposed ..."). */
@Serializable
data class ChatMessageDto(
    val id: Long,
    val from: String,
    @SerialName("sender_name") val senderName: String? = null,
    val body: String? = null,
    @SerialName("photo_url") val photoUrl: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class ChatMessagesResponse(val data: List<ChatMessageDto>, @SerialName("can_send") val canSend: Boolean = false)

@Serializable
data class ChatMessageResponse(val data: ChatMessageDto)

@Serializable
data class AgreementRequest(val outcome: String, val note: String? = null)

/** "Ask for more evidence": an admin question to me in a dispute, and my answer once given. */
@Serializable
data class EvidenceRequestDto(
    val id: Long,
    val question: String,
    val answer: String? = null,
    @SerialName("asked_at") val askedAt: String? = null,
    @SerialName("answered_at") val answeredAt: String? = null,
)

/** The parcel the buyer sent back ("refund after return"). */
@Serializable
data class ReturnParcelDto(
    val courier: String,
    @SerialName("tracking_number") val trackingNumber: String,
    @SerialName("tracking_url") val trackingUrl: String? = null,
    @SerialName("shipped_at") val shippedAt: String? = null,
    @SerialName("proof_photo_url") val proofPhotoUrl: String? = null,
)

@Serializable
data class SellerPayoutDto(val status: String, @SerialName("paid_at") val paidAt: String? = null, val reference: String? = null)

/** POST /deals/{id}/pay */
@Serializable
data class PayResponse(@SerialName("checkout_url") val checkoutUrl: String, val deal: DealDto)

@Serializable
data class CancelRequest(val reason: String? = null)

/** GET /deals is paginated: { "data": [...], "meta": {...} } */
@Serializable
data class DealPage(val data: List<DealDto>)

// ---------- Seller bank details (A5) ----------

@Serializable
data class PayoutDto(
    @SerialName("payout_ready") val payoutReady: Boolean,
    @SerialName("bank_name") val bankName: String? = null,
    @SerialName("account_holder") val accountHolder: String? = null,
    @SerialName("account_number") val accountNumber: String? = null, // masked: ******4567
)

@Serializable
data class PayoutRequest(
    @SerialName("bank_name") val bankName: String,
    @SerialName("account_holder") val accountHolder: String,
    @SerialName("account_number") val accountNumber: String,
)

// ---------- A14 Profile ----------

/** GET /me/summary (money as strings like "1000.00") */
@Serializable
data class SummaryDto(
    val buying: Int,
    val selling: Int,
    val completed: Int,
    @SerialName("held_for_my_purchases") val heldForMyPurchases: String,
    @SerialName("waiting_to_be_paid_to_me") val waitingToBePaidToMe: String,
    @SerialName("paid_out_to_me") val paidOutToMe: String,
    @SerialName("unread_notifications") val unreadNotifications: Int = 0,
)

/** One message in the inbox (GET /notifications). */
@Serializable
data class InboxMessageDto(
    val id: Long,
    val title: String,
    val body: String,
    @SerialName("deal_id") val dealId: Long? = null,
    val screen: String? = null,
    val read: Boolean,
    @SerialName("created_at") val createdAt: String,
)

@Serializable
data class InboxResponse(
    val data: List<InboxMessageDto>,
    @SerialName("unread_count") val unreadCount: Int,
)

@Serializable
data class UpdateMeRequest(val phone: String, val name: String? = null)

@Serializable
data class PasswordRequest(
    @SerialName("current_password") val currentPassword: String,
    val password: String,
    @SerialName("password_confirmation") val passwordConfirmation: String,
)

@Serializable
data class MessageResponse(val message: String)

/** GET /users/{id}/profile - someone's public trust profile. */
@Serializable
data class PublicProfileDto(
    val id: Long,
    @SerialName("is_me") val isMe: Boolean = false,
    val name: String,
    @SerialName("avatar_url") val avatarUrl: String? = null,
    @SerialName("is_verified") val isVerified: Boolean,
    @SerialName("is_flagged") val isFlagged: Boolean,
    @SerialName("member_since") val memberSince: String? = null,
    val area: String? = null,
    @SerialName("area_updated_at") val areaUpdatedAt: String? = null,
    val rating: RatingDto = RatingDto(),
    @SerialName("deals_completed") val dealsCompleted: Int = 0,
    @SerialName("deals_as_seller") val dealsAsSeller: Int = 0,
    val disputes: Int = 0,
    val reviews: List<PublicReviewDto> = emptyList(),
)

@Serializable
data class PublicReviewDto(val rating: Int, val comment: String? = null, val from: String, val `as`: String, val at: String? = null)

/** POST/DELETE /devices: this phone's Firebase token, for push notifications. */
@Serializable
data class DeviceRequest(val token: String, val platform: String = "android")

/**
 * Error JSON from Laravel. Two shapes:
 *   validation (422): { "message": "...", "errors": { "email": ["..."] } }
 *   business rule:    { "message": "...", "error_code": "NOT_VERIFIED" }
 */
@Serializable
data class ApiErrorBody(
    val message: String? = null,
    @SerialName("error_code") val errorCode: String? = null,
    val errors: Map<String, List<String>>? = null,
)

/** PUT /me/location: the GPS position, sent once. The server turns it into "Kajang, Selangor" and does not store it. */
@Serializable
data class LocationRequest(val latitude: Double, val longitude: Double)
