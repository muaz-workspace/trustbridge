package com.trustbridge.app.data.api

import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.File

/**
 * Helpers for multipart uploads (forms with photos / videos). Every repository uses these, so a
 * text field, a photo and a video are always sent the same way.
 */

/** A plain text form field, e.g. the courier name. */
fun String.asText(): RequestBody = toRequestBody("text/plain".toMediaType())

/** A file form field. [field] is the name the server expects, e.g. "proof_photo" or "evidence[]". */
fun File.asPart(field: String, mimeType: String): MultipartBody.Part =
    MultipartBody.Part.createFormData(field, name, asRequestBody(mimeType.toMediaType()))

/** A photo (the app always saves photos as JPEG). */
fun File.asImagePart(field: String): MultipartBody.Part = asPart(field, "image/jpeg")

/** A video recorded in the app (MP4). */
fun File.asVideoPart(field: String): MultipartBody.Part = asPart(field, "video/mp4")
