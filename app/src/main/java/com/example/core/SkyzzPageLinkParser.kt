package com.example.core

import com.example.security.ShieldVault
import java.net.URI
import java.net.URLDecoder

sealed class ParsedCustomLink {
    data class CustomPage(
        val pageId: String,
        val params: Map<String, String> = emptyMap(),
        val paramsJson: String = "{}"
    ) : ParsedCustomLink()

    data class Daget(val code: String) : ParsedCustomLink()
    data class Alias(val alias: String, val paramsJson: String = "{}") : ParsedCustomLink()
    data class Native(val screen: String, val param: String = "") : ParsedCustomLink()
}

/**
 * Parses internal & trusted HTTPS custom-page links such as:
 * - /kustom/{page_id}?category_id=2
 * - /api/v1/pages/{page_id}?product_id=5
 * - /daget/{code}
 * - /open/{alias_or_route}
 * Preserves ALL query parameters as both Map<String, String> and JSON string so WebView
 * and the pages JSON API always receive full context.
 */
object SkyzzPageLinkParser {

    fun parse(rawUrl: String?, trustedWebBaseUrl: String = ShieldVault.webBase()): ParsedCustomLink? {
        if (rawUrl.isNullOrBlank()) return null
        val trimmed = rawUrl.trim()

        // Normalize relative links like "/kustom/promo?id=1" or "kustom/promo"
        val normalized = when {
            trimmed.startsWith("/") -> trustedWebBaseUrl.trimEnd('/') + trimmed
            trimmed.startsWith("kustom/") || trimmed.startsWith("daget/") || trimmed.startsWith("open/") ->
                trustedWebBaseUrl.trimEnd('/') + "/" + trimmed
            trimmed.startsWith("skyzz://") ->
                trustedWebBaseUrl.trimEnd('/') + "/" + trimmed.removePrefix("skyzz://").trimStart('/')
            else -> trimmed
        }

        val parsed = runCatching { URI(normalized) }.getOrNull() ?: return null
        val scheme = parsed.scheme?.lowercase() ?: return null
        if (scheme != "https" && scheme != "http") return null

        val trustedHost = runCatching { URI(trustedWebBaseUrl).host?.lowercase() }.getOrNull()
            ?: ShieldVault.trustedHost()
        if (!parsed.host.equals(trustedHost, ignoreCase = true)) return null

        val queryMap = decodeQuery(parsed.rawQuery.orEmpty())
        val paramsJson = mapToJson(queryMap)
        val segments = parsed.path.orEmpty().split('/').filter { it.isNotBlank() }
        if (segments.isEmpty()) return null

        // Support /api/v1/pages/{page_id}?...
        if (segments.size >= 4 &&
            segments[0].equals("api", true) &&
            segments[1].equals("v1", true) &&
            segments[2].equals("pages", true)
        ) {
            val pid = sanitizeSlug(segments[3])
            if (pid.isNotBlank()) return ParsedCustomLink.CustomPage(pid, queryMap, paramsJson)
        }

        if (segments.size < 2) return null
        val head = segments[0].lowercase()
        val value = segments[1].trim()
        if (value.isBlank()) return null

        return when (head) {
            "kustom", "page", "pages" -> {
                val pid = sanitizeSlug(value)
                if (pid.isNotBlank()) ParsedCustomLink.CustomPage(pid, queryMap, paramsJson) else null
            }
            "daget" -> {
                val code = value.replace(Regex("[^A-Za-z0-9]"), "")
                if (code.isNotBlank()) ParsedCustomLink.Daget(code) else null
            }
            "open" -> {
                val subTarget = if (segments.size >= 3) segments[2].trim() else ""
                when (value.lowercase()) {
                    "daget" -> if (subTarget.isNotBlank()) ParsedCustomLink.Daget(subTarget.replace(Regex("[^A-Za-z0-9]"), "")) else ParsedCustomLink.Native("daget", "")
                    "page", "kustom" -> {
                        val pid = sanitizeSlug(subTarget)
                        if (pid.isNotBlank()) ParsedCustomLink.CustomPage(pid, queryMap, paramsJson) else null
                    }
                    "qris", "qris_scanner", "qris_history", "motazr_pay_webview", "history", "topup", "receipt", "permissions", "printer", "mutasi", "wallet_history", "membership", "pin_setup" ->
                        ParsedCustomLink.Native(value.lowercase(), subTarget)
                    "motazr-pay-return" ->
                        ParsedCustomLink.Native("motazr_pay_return", queryMap["client_ref"] ?: subTarget)
                    else -> ParsedCustomLink.Alias(sanitizeSlug(value), paramsJson)
                }
            }
            else -> null
        }
    }

    fun decodeQuery(rawQuery: String): Map<String, String> {
        if (rawQuery.isBlank()) return emptyMap()
        val out = linkedMapOf<String, String>()
        rawQuery.split('&').forEach { pair ->
            if (pair.isBlank()) return@forEach
            val idx = pair.indexOf('=')
            val rawK = if (idx >= 0) pair.substring(0, idx) else pair
            val rawV = if (idx >= 0) pair.substring(idx + 1) else ""
            val k = runCatching { URLDecoder.decode(rawK, "UTF-8") }.getOrDefault(rawK).trim()
            val v = runCatching { URLDecoder.decode(rawV, "UTF-8") }.getOrDefault(rawV).trim()
            if (k.isNotBlank()) out[k] = v
        }
        return out
    }

    private fun mapToJson(map: Map<String, String>): String {
        if (map.isEmpty()) return "{}"
        return map.entries.joinToString(",", "{", "}") { (k, v) ->
            "\"${escapeJson(k)}\":\"${escapeJson(v)}\""
        }
    }

    private fun escapeJson(s: String): String = buildString(s.length) {
        s.forEach { ch ->
            when (ch) {
                '\\' -> append("\\\\")
                '"' -> append("\\\"")
                '\n' -> append("\\n")
                '\r' -> append("\\r")
                '\t' -> append("\\t")
                else -> append(ch)
            }
        }
    }

    private fun sanitizeSlug(raw: String): String =
        raw.trim().replace(Regex("[^a-zA-Z0-9_-]"), "")
}
