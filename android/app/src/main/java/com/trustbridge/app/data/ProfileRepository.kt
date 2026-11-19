package com.trustbridge.app.data

import com.trustbridge.app.data.api.ApiResult
import com.trustbridge.app.data.api.ApiService
import com.trustbridge.app.data.api.InboxResponse
import com.trustbridge.app.data.api.PasswordRequest
import com.trustbridge.app.data.api.PublicProfileDto
import com.trustbridge.app.data.api.SummaryDto
import com.trustbridge.app.data.api.UpdateMeRequest
import com.trustbridge.app.data.api.UserDto
import com.trustbridge.app.data.api.safeApiCall
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.File

/** A14: my summary, edit phone/name, password, profile photo, and other users' public profiles. */
class ProfileRepository(private val api: ApiService) {
    suspend fun summary(): ApiResult<SummaryDto> = safeApiCall { api.summary() }

    suspend fun inbox(): ApiResult<InboxResponse> = safeApiCall { api.inbox() }

    suspend fun markInboxRead(): ApiResult<Unit> = safeApiCall { api.markInboxRead(); Unit }

    suspend fun update(phone: String, name: String?): ApiResult<UserDto> =
        safeApiCall { api.updateMe(UpdateMeRequest(com.trustbridge.app.ui.components.PhoneFormat.forServer(phone), name?.trim())).data }

    suspend fun changePassword(current: String, new: String, confirm: String): ApiResult<String> =
        safeApiCall { api.changePassword(PasswordRequest(current, new, confirm)).message }

    suspend fun uploadAvatar(photo: File): ApiResult<UserDto> = safeApiCall {
        api.uploadAvatar(MultipartBody.Part.createFormData("avatar", photo.name, photo.asRequestBody("image/jpeg".toMediaType()))).data
    }

    suspend fun deleteAvatar(): ApiResult<UserDto> = safeApiCall { api.deleteAvatar().data }

    /** Share my approximate area ("Shah Alam, Selangor") with people I deal with. */
    /** GPS position -> server works out "Kajang, Selangor" and returns the updated user. */
    suspend fun setArea(latitude: Double, longitude: Double): ApiResult<UserDto> =
        safeApiCall { api.updateLocation(com.trustbridge.app.data.api.LocationRequest(latitude, longitude)).data }

    suspend fun clearArea(): ApiResult<UserDto> = safeApiCall { api.deleteLocation().data }

    /** Current user, e.g. to see when the server last saved this user's location. */
    suspend fun me(): ApiResult<UserDto> = safeApiCall { api.me().data }

    suspend fun publicProfile(userId: Long): ApiResult<PublicProfileDto> = safeApiCall { api.publicProfile(userId).data }

    suspend fun reportUser(userId: Long, reason: String, description: String, photos: List<File>): ApiResult<String> = safeApiCall {
        val text = "text/plain".toMediaType()
        api.reportUser(
            userId,
            reason.toRequestBody(text),
            description.trim().toRequestBody(text),
            photos.map { MultipartBody.Part.createFormData("photos[]", it.name, it.asRequestBody("image/jpeg".toMediaType())) },
        ).message
    }
}
