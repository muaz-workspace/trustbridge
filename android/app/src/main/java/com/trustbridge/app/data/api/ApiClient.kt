package com.trustbridge.app.data.api

import com.trustbridge.app.BuildConfig
import com.trustbridge.app.data.TokenStore
import kotlinx.serialization.json.Json
import okhttp3.Interceptor
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.kotlinx.serialization.asConverterFactory
import java.util.concurrent.TimeUnit

/** Builds the Retrofit ApiService used by the whole app. */
object ApiClient {

    val json = Json {
        ignoreUnknownKeys = true // the API may add fields later; don't crash
        explicitNulls = false
    }

    fun create(tokenStore: TokenStore): ApiService {
        // Adds the headers every request needs.
        val authInterceptor = Interceptor { chain ->
            val token = tokenStore.currentToken()
            val request = chain.request().newBuilder()
                .header("Accept", "application/json") // Laravel then always answers in JSON
                .apply { if (token != null) header("Authorization", "Bearer $token") }
                .build()
            chain.proceed(request)
        }

        // Prints requests/responses in Logcat (debug builds only). Never logs in release builds.
        val logging = HttpLoggingInterceptor().apply {
            level = if (BuildConfig.DEBUG) HttpLoggingInterceptor.Level.BASIC else HttpLoggingInterceptor.Level.NONE
        }

        val client = OkHttpClient.Builder()
            .addInterceptor(authInterceptor)
            .addInterceptor(logging)
            .connectTimeout(15, TimeUnit.SECONDS)
            .readTimeout(60, TimeUnit.SECONDS)  // uploads (IC photos, face video) can take a while
            .writeTimeout(60, TimeUnit.SECONDS)
            .build()

        return Retrofit.Builder()
            .baseUrl(BuildConfig.API_BASE_URL)
            .client(client)
            .addConverterFactory(json.asConverterFactory("application/json".toMediaType()))
            .build()
            .create(ApiService::class.java)
    }
}
