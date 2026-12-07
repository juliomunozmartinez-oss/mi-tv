package com.mitv.player

import android.os.Build
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder

/** Canje de los códigos de activación que genera el panel de muga.com.mx/tv. */
object Activation {
    private const val API_URL = "https://muga.com.mx/tv/api.php"

    class Account(val label: String, val server: String, val user: String, val pass: String)

    /** Lanza una excepción con un mensaje listo para mostrar si el código no sirve. */
    suspend fun redeem(code: String): Account = withContext(Dispatchers.IO) {
        val conn = URL(API_URL).openConnection() as HttpURLConnection
        try {
            conn.requestMethod = "POST"
            conn.connectTimeout = 15_000
            conn.readTimeout = 20_000
            conn.doOutput = true
            conn.setRequestProperty("Content-Type", "application/x-www-form-urlencoded")
            conn.setRequestProperty("User-Agent", XtreamClient.USER_AGENT)
            val device = "${Build.MANUFACTURER} ${Build.MODEL}".trim()
            val body = "code=" + URLEncoder.encode(code, "UTF-8") + "&device=" + URLEncoder.encode(device, "UTF-8")
            conn.outputStream.use { it.write(body.toByteArray()) }
            val status = conn.responseCode
            val text = (if (status in 200..299) conn.inputStream else conn.errorStream)
                ?.bufferedReader()?.use { it.readText() }.orEmpty()
            val json = runCatching { JSONObject(text) }.getOrNull()
                ?: throw IllegalStateException("No se pudo activar (el servidor respondió $status). Intenta más tarde.")
            if (!json.optBoolean("ok")) {
                throw IllegalStateException(json.optString("error").ifBlank { "Ese código no sirve. Pide uno nuevo." })
            }
            Account(
                label = json.optString("label"),
                server = json.optString("server"),
                user = json.optString("user"),
                pass = json.optString("pass"),
            )
        } finally {
            conn.disconnect()
        }
    }
}
