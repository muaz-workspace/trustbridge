package com.trustbridge.app.data.api

import kotlinx.serialization.json.Json
import retrofit2.HttpException
import java.io.IOException

/**
 * Every API call returns one of these instead of throwing, so screens can simply do:
 *   when (result) { is Success -> ...; is Error -> show result.message }
 */
sealed interface ApiResult<out T> {
    data class Success<T>(val data: T) : ApiResult<T>

    data class Error(
        val message: String,
        val code: Int? = null,                                  // HTTP status, null = no connection
        val errorCode: String? = null,                          // e.g. "NOT_VERIFIED" from the backend
        val fieldErrors: Map<String, String> = emptyMap(),      // validation errors per form field
    ) : ApiResult<Nothing>
}

private val errorJson = Json { ignoreUnknownKeys = true }

/** Runs an API call and turns any failure into ApiResult.Error with a readable message. */
suspend fun <T> safeApiCall(call: suspend () -> T): ApiResult<T> =
    try {
        ApiResult.Success(call())
    } catch (e: HttpException) {
        val body = runCatching {
            errorJson.decodeFromString<ApiErrorBody>(e.response()?.errorBody()?.string().orEmpty())
        }.getOrNull()

        ApiResult.Error(
            message = body?.message ?: "Something went wrong (HTTP ${e.code()}).",
            code = e.code(),
            errorCode = body?.errorCode,
            fieldErrors = body?.errors.orEmpty().mapValues { it.value.firstOrNull().orEmpty() },
        )
    } catch (e: IOException) {
        ApiResult.Error("Cannot reach the TrustBridge server. Check your connection and that the backend is running.")
    }
