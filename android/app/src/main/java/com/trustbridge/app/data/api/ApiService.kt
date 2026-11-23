package com.trustbridge.app.data.api

import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.HTTP
import okhttp3.MultipartBody
import okhttp3.RequestBody
import retrofit2.http.Multipart
import retrofit2.http.PUT
import retrofit2.http.Path
import retrofit2.http.Query
import retrofit2.http.POST
import retrofit2.http.Part

/**
 * The backend endpoints, one Kotlin function each. Retrofit writes the HTTP code for us.
 * The bearer token is added automatically by ApiClient (AuthInterceptor).
 */
interface ApiService {
    @POST("login")
    suspend fun login(@Body body: LoginRequest): AuthResponse

    @POST("register")
    suspend fun register(@Body body: RegisterRequest): AuthResponse

    @POST("auth/google")
    suspend fun loginWithGoogle(@Body body: GoogleLoginRequest): GoogleAuthResponse

    @POST("forgot-password")
    suspend fun forgotPassword(@Body body: ForgotPasswordRequest): MessageResponse

    @POST("reset-password")
    suspend fun resetPassword(@Body body: ResetPasswordRequest): MessageResponse

    @GET("me")
    suspend fun me(): DataWrapper<UserDto>

    @POST("logout")
    suspend fun logout()

    // ---------- A14 Profile ----------

    @GET("me/summary")
    suspend fun summary(): SummaryDto

    @GET("notifications")
    suspend fun inbox(): InboxResponse

    @POST("notifications/read")
    suspend fun markInboxRead(): MessageResponse

    @PUT("me")
    suspend fun updateMe(@Body body: UpdateMeRequest): DataWrapper<UserDto>

    @PUT("me/password")
    suspend fun changePassword(@Body body: PasswordRequest): MessageResponse

    @Multipart
    @POST("me/avatar")
    suspend fun uploadAvatar(@Part avatar: MultipartBody.Part): DataWrapper<UserDto>

    @retrofit2.http.DELETE("me/avatar")
    suspend fun deleteAvatar(): DataWrapper<UserDto>

    @PUT("me/location")
    suspend fun updateLocation(@Body body: LocationRequest): DataWrapper<UserDto>

    @retrofit2.http.DELETE("me/location")
    suspend fun deleteLocation(): DataWrapper<UserDto>

    @GET("users/{id}/profile")
    suspend fun publicProfile(@Path("id") id: Long): DataWrapper<PublicProfileDto>

    /** multipart: reason, description, deal_id?, photos[] (up to 3) */
    @Multipart
    @POST("users/{id}/report")
    suspend fun reportUser(
        @Path("id") id: Long,
        @Part("reason") reason: RequestBody,
        @Part("description") description: RequestBody,
        @Part photos: List<MultipartBody.Part>,
    ): MessageResponse

    // ---------- Push notifications ----------

    @POST("devices")
    suspend fun registerDevice(@Body body: DeviceRequest)

    /** DELETE with a body needs @HTTP (plain @DELETE cannot send one). */
    @HTTP(method = "DELETE", path = "devices", hasBody = true)
    suspend fun unregisterDevice(@Body body: DeviceRequest)

    // ---------- A4 Verify Identity ----------

    @GET("verification")
    suspend fun verificationStatus(): VerificationStatusResponse

    /** multipart/form-data: three text fields + IC front, IC back, face video files. */
    @Multipart
    @POST("verification")
    suspend fun submitVerification(
        @Part("full_name") fullName: RequestBody,
        @Part("ic_number") icNumber: RequestBody,
        @Part("liveness_challenge") livenessChallenge: RequestBody,
        @Part icFront: MultipartBody.Part,
        @Part icBack: MultipartBody.Part,
        @Part faceVideo: MultipartBody.Part,
        @Part("ic_photo_number") icPhotoNumber: RequestBody? = null,   // what ML Kit read on the IC front photo
        @Part("ic_photo_problem") icPhotoProblem: RequestBody? = null, // or why it could not (blurry / dark / glare / not_found)
    ): VerificationStatusResponse

    // ---------- A5 Payout (seller bank details) ----------

    @GET("payout")
    suspend fun payout(): PayoutDto

    @PUT("payout")
    suspend fun updatePayout(@Body body: PayoutRequest): PayoutDto

    // ---------- Deals ----------

    /** role = "buyer" / "seller" / null for all */
    @GET("deals")
    suspend fun deals(@Query("role") role: String? = null): DealPage

    @GET("deals/{id}")
    suspend fun deal(@Path("id") id: Long): DataWrapper<DealDto>

    @GET("deals/code/{code}")
    suspend fun dealByCode(@Path("code") code: String): DataWrapper<DealDto>

    @POST("deals/{id}/accept")
    suspend fun acceptDeal(@Path("id") id: Long): DataWrapper<DealDto>

    /** Buyer only. Returns the Stripe Checkout URL. Does NOT mark the deal paid (only the webhook does). */
    @POST("deals/{id}/pay")
    suspend fun payDeal(@Path("id") id: Long): PayResponse

    /** Before payment: either party. After payment, before shipping: seller only (= refund). */
    @POST("deals/{id}/cancel")
    suspend fun cancelDeal(@Path("id") id: Long, @Body body: CancelRequest): DataWrapper<DealDto>

    // ---------- After payment: A11 ship, A12 confirm, A13 dispute / respond ----------

    @Multipart
    @POST("deals/{id}/ship")
    suspend fun shipDeal(
        @Path("id") id: Long,
        @Part("courier") courier: RequestBody,
        @Part("tracking_number") trackingNumber: RequestBody,
        @Part proofPhoto: MultipartBody.Part,
        @Part("serial_number") serialNumber: RequestBody? = null, // optional; left out when null
    ): DataWrapper<DealDto>

    /** Buyer, SHIPPED: the unboxing video (recorded in the app). Required before confirm / dispute. */
    @Multipart
    @POST("deals/{id}/unboxing")
    suspend fun uploadUnboxingVideo(@Path("id") id: Long, @Part video: MultipartBody.Part): DataWrapper<DealDto>

    /** Buyer: "item received and OK". Releases the money (seller payout becomes pending). */
    /** After COMPLETED / REFUNDED: rate the other party, once. */
    @POST("deals/{id}/review")
    suspend fun reviewDeal(@Path("id") id: Long, @Body body: ReviewRequest): DataWrapper<DealDto>

    @POST("deals/{id}/confirm")
    suspend fun confirmDeal(@Path("id") id: Long): DataWrapper<DealDto>

    @Multipart
    @POST("deals/{id}/dispute")
    suspend fun raiseDispute(
        @Path("id") id: Long,
        @Part("reason") reason: RequestBody,
        @Part("description") description: RequestBody,
        @Part evidence: List<MultipartBody.Part>,
    ): DataWrapper<DealDto>

    // ---------- Refund after return (admin decision) ----------

    /** Buyer sends the item back: courier, tracking number, photo of the parcel. */
    @Multipart
    @POST("deals/{id}/return")
    suspend fun shipReturn(
        @Path("id") id: Long,
        @Part("courier") courier: RequestBody,
        @Part("tracking_number") trackingNumber: RequestBody,
        @Part proofPhoto: MultipartBody.Part,
    ): DataWrapper<DealDto>

    /** Seller: the item came back as sent. The buyer is refunded. */
    @POST("deals/{id}/return/received")
    suspend fun confirmReturn(@Path("id") id: Long): DataWrapper<DealDto>

    /** Seller: the returned item is not right. The admin decides again. */
    @Multipart
    @POST("deals/{id}/return/problem")
    suspend fun reportReturnProblem(
        @Path("id") id: Long,
        @Part("description") description: RequestBody,
        @Part evidence: List<MultipartBody.Part>,
    ): DataWrapper<DealDto>

    // ---------- Other party's details (requested from the admin) ----------

    @GET("deals/{id}/detail-requests")
    suspend fun detailRequests(@Path("id") id: Long): DetailRequestsResponse

    @Multipart
    @POST("deals/{id}/detail-requests")
    suspend fun requestDetails(
        @Path("id") id: Long,
        @Part("stage") stage: RequestBody,
        @Part("reason") reason: RequestBody,
        @Part("police_report_number") policeReportNumber: RequestBody? = null,
        @Part policeReport: MultipartBody.Part? = null,
    )

    // ---------- Deal chat + agreements ----------

    @GET("deals/{id}/messages")
    suspend fun chatMessages(@Path("id") id: Long, @Query("after") after: Long = 0): ChatMessagesResponse

    @Multipart
    @POST("deals/{id}/messages")
    suspend fun sendChatMessage(
        @Path("id") id: Long,
        @Part("body") body: RequestBody?,
        @Part photo: MultipartBody.Part?,
    ): ChatMessageResponse

    @POST("deals/{id}/messages/read")
    suspend fun markChatRead(@Path("id") id: Long)

    @POST("deals/{id}/agreements")
    suspend fun proposeAgreement(@Path("id") id: Long, @Body body: AgreementRequest): DataWrapper<DealDto>

    /** answer = accept / decline / withdraw */
    @POST("agreements/{id}/{answer}")
    suspend fun answerAgreement(@Path("id") id: Long, @Path("answer") answer: String): DataWrapper<DealDto>

    /** Police hold: my police report or, later, the police result (report number + a photo of it). */
    @Multipart
    @POST("disputes/{id}/police")
    suspend fun uploadPolice(
        @Path("id") disputeId: Long,
        @Part("kind") kind: RequestBody,
        @Part("report_number") reportNumber: RequestBody,
        @Part file: MultipartBody.Part,
        @Part("note") note: RequestBody? = null,
    ): DataWrapper<DealDto>

    /** Answer an admin question in a dispute (text + up to 5 photos). */
    @Multipart
    @POST("evidence-requests/{id}/answer")
    suspend fun answerEvidenceRequest(
        @Path("id") requestId: Long,
        @Part("answer") answer: RequestBody,
        @Part evidence: List<MultipartBody.Part>,
    ): DataWrapper<DealDto>

    @Multipart
    @POST("disputes/{id}/respond")
    suspend fun respondToDispute(
        @Path("id") disputeId: Long,
        @Part("response") response: RequestBody,
        @Part evidence: List<MultipartBody.Part>,
    ): DataWrapper<DealDto>

    /** multipart: role, title, description, category, item_condition, price, inspection_days, photos[] */
    @Multipart
    @POST("deals")
    suspend fun createDeal(
        @Part("role") role: RequestBody,
        @Part("title") title: RequestBody,
        @Part("description") description: RequestBody,
        @Part("category") category: RequestBody,
        @Part("item_condition") itemCondition: RequestBody,
        @Part("price") price: RequestBody,
        @Part("inspection_days") inspectionDays: RequestBody,
        @Part photos: List<MultipartBody.Part>,
    ): DataWrapper<DealDto>
}
