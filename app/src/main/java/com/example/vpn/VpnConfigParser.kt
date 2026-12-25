package com.example.vpn

import android.net.Uri
import android.util.Base64
import com.example.data.CountryHint
import com.example.data.ParsedVpnConfig
import com.example.data.SecurityType
import com.example.data.TransportType
import com.example.data.VpnProtocol
import org.json.JSONArray
import org.json.JSONObject
import java.net.URLDecoder
import java.security.MessageDigest

object VpnConfigParser {

    fun parseLink(rawLink: String, index: Int): ParsedVpnConfig? {
        val trimmed = rawLink.trim()
        if (trimmed.isEmpty() || trimmed.length > 8192) return null
        return when {
            trimmed.startsWith("vless://", ignoreCase = true) -> parseVless(trimmed, index)
            trimmed.startsWith("vmess://", ignoreCase = true) -> parseVmess(trimmed, index)
            else -> null
        }
    }

    fun parseAll(links: List<String>): List<ParsedVpnConfig> {
        val usedIds = mutableSetOf<String>()
        return links.mapIndexedNotNull { idx, link ->
            val parsed = parseLink(link, idx) ?: return@mapIndexedNotNull null
            if (!usedIds.add(parsed.id)) {
                parsed.copy(id = "${parsed.id}_$idx")
            } else {
                parsed
            }
        }
    }

    private fun parseVless(link: String, index: Int): ParsedVpnConfig? {
        return runCatching {
            val uri = Uri.parse(link)
            val uuid = uri.userInfo?.trim().orEmpty()
            val address = uri.host?.trim().orEmpty()
            val port = uri.port
            if (!isValidUuidOrSecret(uuid) || !isValidHost(address) || port !in 1..65535) {
                return null
            }

            val rawFragment = uri.encodedFragment?.let { decodeComponent(it) }.orEmpty().trim()
            val encryption = uri.getQueryParameter("encryption")?.trim().orEmpty().ifEmpty { "none" }
            val flow = uri.getQueryParameter("flow")?.trim().orEmpty()
            val rawType = uri.getQueryParameter("type")?.trim()?.lowercase().orEmpty().ifEmpty { "tcp" }
            val transport = parseTransport(rawType) ?: return null
            val rawSecurity = uri.getQueryParameter("security")?.trim()?.lowercase().orEmpty().ifEmpty { "none" }
            val security = parseSecurity(rawSecurity) ?: return null

            val sni = uri.getQueryParameter("sni")?.trim().orEmpty()
            val fp = uri.getQueryParameter("fp")?.trim().orEmpty()
            val pbk = uri.getQueryParameter("pbk")?.trim().orEmpty()
            val sid = uri.getQueryParameter("sid")?.trim().orEmpty()
            val spx = uri.getQueryParameter("spx")?.trim().orEmpty()
            val wsPath = uri.getQueryParameter("path")?.trim().orEmpty()
            val wsHost = uri.getQueryParameter("host")?.trim().orEmpty()
            val grpcService = uri.getQueryParameter("serviceName")?.trim().orEmpty()
                .ifEmpty { uri.getQueryParameter("service")?.trim().orEmpty() }
            val xhttpMode = uri.getQueryParameter("mode")?.trim().orEmpty()
            val xhttpExtra = uri.getQueryParameter("extra")?.trim().orEmpty()

            if (security == SecurityType.REALITY && pbk.isBlank()) {
                return null
            }

            val displayName = sanitizeLabel(rawFragment).ifEmpty { "AsamPing Node ${index + 1}" }
            val countryHint = detectCountryHint(displayName)
            val id = stableId("vless", address, port, uuid, rawType, displayName)

            val temp = ParsedVpnConfig(
                id = id,
                displayName = displayName,
                protocol = VpnProtocol.VLESS,
                address = address,
                port = port,
                uuid = uuid,
                encryption = encryption,
                flow = flow,
                transport = transport,
                wsPath = wsPath,
                wsHost = wsHost,
                grpcServiceName = grpcService,
                xhttpMode = xhttpMode,
                xhttpExtra = xhttpExtra,
                security = security,
                sni = sni,
                fingerprint = fp,
                realityPublicKey = pbk,
                realityShortId = sid,
                realitySpiderX = spx,
                countryHint = countryHint,
                xrayJson = "",
            )
            temp.copy(xrayJson = buildXrayJson(temp))
        }.getOrNull()
    }

    private fun parseVmess(link: String, index: Int): ParsedVpnConfig? {
        return runCatching {
            val encoded = link.substringAfter("://").substringBefore("#").trim()
            val fragment = link.substringAfter("#", "").let { decodeComponent(it) }.trim()
            val decodedBytes = decodeBase64Flexible(encoded) ?: return null
            val json = JSONObject(String(decodedBytes, Charsets.UTF_8))

            val address = json.optString("add", "").trim()
            val port = json.optString("port", "").toIntOrNull() ?: json.optInt("port", -1)
            val uuid = json.optString("id", "").trim()
            if (!isValidHost(address) || port !in 1..65535 || !isValidUuidOrSecret(uuid)) {
                return null
            }

            val alterId = json.optString("aid", "0").toIntOrNull() ?: json.optInt("aid", 0)
            val vmessSecurity = json.optString("scy", "auto").trim().ifEmpty { "auto" }
            val rawNet = json.optString("net", "tcp").trim().lowercase().ifEmpty { "tcp" }
            val transport = parseTransport(rawNet) ?: return null
            val rawTls = json.optString("tls", "none").trim().lowercase()
            val security = when (rawTls) {
                "tls" -> SecurityType.TLS
                "reality" -> SecurityType.REALITY
                else -> SecurityType.NONE
            }

            val ps = json.optString("ps", "").trim()
            val sni = json.optString("sni", "").trim()
            val host = json.optString("host", "").trim()
            val path = json.optString("path", "").trim()
            val fp = json.optString("fp", "").trim()
            val grpcService = if (transport == TransportType.GRPC) path else ""

            val displayName = sanitizeLabel(ps.ifEmpty { fragment })
                .ifEmpty { "AsamPing Node ${index + 1}" }
            val countryHint = detectCountryHint(displayName)
            val id = stableId("vmess", address, port, uuid, rawNet, displayName)

            val temp = ParsedVpnConfig(
                id = id,
                displayName = displayName,
                protocol = VpnProtocol.VMESS,
                address = address,
                port = port,
                uuid = uuid,
                alterId = alterId.coerceAtLeast(0),
                vmessSecurity = vmessSecurity,
                transport = transport,
                wsPath = if (transport == TransportType.WS || transport == TransportType.XHTTP) path else "",
                wsHost = host,
                grpcServiceName = grpcService,
                xhttpMode = if (transport == TransportType.XHTTP) json.optString("type", "auto").trim() else "",
                security = security,
                sni = sni.ifEmpty { host },
                fingerprint = fp,
                countryHint = countryHint,
                xrayJson = "",
            )
            temp.copy(xrayJson = buildXrayJson(temp))
        }.getOrNull()
    }

    fun buildXrayJson(config: ParsedVpnConfig): String {
        val tunInbound = JSONObject().apply {
            put("tag", "tun-in")
            put("protocol", "tun")
            put(
                "settings",
                JSONObject().apply {
                    put("name", "xray0")
                    put("address", JSONArray(listOf("172.19.0.1/30")))
                    put("gateway", JSONArray(listOf("172.19.0.2")))
                    put("mtu", 1500)
                    put("stack", "system")
                },
            )
            put(
                "sniffing",
                JSONObject().apply {
                    put("enabled", true)
                    put("destOverride", JSONArray(listOf("http", "tls", "quic")))
                    put("metadataOnly", false)
                },
            )
        }

        val socksInbound = JSONObject().apply {
            put("tag", "socks")
            put("port", LOCAL_SOCKS_PORT)
            put("listen", LOCAL_SOCKS_HOST)
            put("protocol", "socks")
            put(
                "settings",
                JSONObject().apply {
                    put("auth", "noauth")
                    put("udp", true)
                    put("userLevel", 8)
                },
            )
            put(
                "sniffing",
                JSONObject().apply {
                    put("enabled", true)
                    put("destOverride", JSONArray(listOf("http", "tls")))
                },
            )
        }

        val streamSettings = JSONObject().apply {
            put("network", if (config.transport == TransportType.RAW) "raw" else config.transport.raw)
            put("security", config.security.raw)

            when (config.security) {
                SecurityType.TLS -> {
                    put(
                        "tlsSettings",
                        JSONObject().apply {
                            if (config.sni.isNotBlank()) put("serverName", config.sni)
                            if (config.fingerprint.isNotBlank()) put("fingerprint", config.fingerprint)
                            put("allowInsecure", false)
                        },
                    )
                }
                SecurityType.REALITY -> {
                    put(
                        "realitySettings",
                        JSONObject().apply {
                            if (config.sni.isNotBlank()) put("serverName", config.sni)
                            if (config.fingerprint.isNotBlank()) put("fingerprint", config.fingerprint)
                            put("publicKey", config.realityPublicKey)
                            put("shortId", config.realityShortId)
                            put("spiderX", config.realitySpiderX)
                        },
                    )
                }
                SecurityType.NONE -> Unit
            }

            when (config.transport) {
                TransportType.WS -> {
                    put(
                        "wsSettings",
                        JSONObject().apply {
                            put("path", config.wsPath.ifEmpty { "/" })
                            if (config.wsHost.isNotBlank()) {
                                put("headers", JSONObject().put("Host", config.wsHost))
                            }
                        },
                    )
                }
                TransportType.GRPC -> {
                    put(
                        "grpcSettings",
                        JSONObject().apply {
                            put("serviceName", config.grpcServiceName)
                            put("multiMode", false)
                        },
                    )
                }
                TransportType.XHTTP -> {
                    put(
                        "xhttpSettings",
                        JSONObject().apply {
                            put("path", config.wsPath.ifEmpty { "/" })
                            if (config.wsHost.isNotBlank()) put("host", config.wsHost)
                            if (config.xhttpMode.isNotBlank()) put("mode", config.xhttpMode)
                            if (config.xhttpExtra.isNotBlank()) {
                                runCatching { JSONObject(config.xhttpExtra) }.getOrNull()?.let {
                                    put("extra", it)
                                }
                            }
                        },
                    )
                }
                TransportType.TCP, TransportType.RAW -> Unit
            }
        }

        val proxyOutbound = when (config.protocol) {
            VpnProtocol.VLESS -> JSONObject().apply {
                put("tag", "proxy")
                put("protocol", "vless")
                put(
                    "settings",
                    JSONObject().put(
                        "vnext",
                        JSONArray().put(
                            JSONObject().apply {
                                put("address", config.address)
                                put("port", config.port)
                                put(
                                    "users",
                                    JSONArray().put(
                                        JSONObject().apply {
                                            put("id", config.uuid)
                                            put("encryption", config.encryption.ifEmpty { "none" })
                                            if (config.flow.isNotBlank()) put("flow", config.flow)
                                        },
                                    ),
                                )
                            },
                        ),
                    ),
                )
                put("streamSettings", streamSettings)
            }

            VpnProtocol.VMESS -> JSONObject().apply {
                put("tag", "proxy")
                put("protocol", "vmess")
                put(
                    "settings",
                    JSONObject().put(
                        "vnext",
                        JSONArray().put(
                            JSONObject().apply {
                                put("address", config.address)
                                put("port", config.port)
                                put(
                                    "users",
                                    JSONArray().put(
                                        JSONObject().apply {
                                            put("id", config.uuid)
                                            put("alterId", config.alterId)
                                            put("security", config.vmessSecurity.ifEmpty { "auto" })
                                        },
                                    ),
                                )
                            },
                        ),
                    ),
                )
                put("streamSettings", streamSettings)
            }
        }

        val directOutbound = JSONObject().apply {
            put("tag", "direct")
            put("protocol", "freedom")
        }

        val blockOutbound = JSONObject().apply {
            put("tag", "block")
            put("protocol", "blackhole")
        }

        val routing = JSONObject().apply {
            put("domainStrategy", "IPIfNonMatch")
            put(
                "rules",
                JSONArray()
                    .put(
                        JSONObject().apply {
                            put("type", "field")
                            put("ip", JSONArray(listOf("geoip:private")))
                            put("outboundTag", "direct")
                        },
                    )
                    .put(
                        JSONObject().apply {
                            put("type", "field")
                            put("inboundTag", JSONArray(listOf("tun-in", "socks")))
                            put("outboundTag", "proxy")
                        },
                    ),
            )
        }

        return JSONObject().apply {
            put("log", JSONObject().put("loglevel", "warning"))
            put("inbounds", JSONArray().put(tunInbound).put(socksInbound))
            put("outbounds", JSONArray().put(proxyOutbound).put(directOutbound).put(blockOutbound))
            put("routing", routing)
        }.toString()
    }

    private fun parseTransport(raw: String): TransportType? = when (raw) {
        "tcp" -> TransportType.TCP
        "raw" -> TransportType.RAW
        "ws", "websocket" -> TransportType.WS
        "grpc" -> TransportType.GRPC
        "xhttp", "splithttp" -> TransportType.XHTTP
        else -> null
    }

    private fun parseSecurity(raw: String): SecurityType? = when (raw) {
        "none", "" -> SecurityType.NONE
        "tls" -> SecurityType.TLS
        "reality" -> SecurityType.REALITY
        else -> null
    }

    private fun isValidHost(host: String): Boolean {
        if (host.isBlank() || host.length > 253) return false
        return host.none { it.isISOControl() || it.isWhitespace() || it == '/' || it == '@' }
    }

    private fun isValidUuidOrSecret(value: String): Boolean {
        return value.length in 8..128 && value.none { it.isISOControl() || it.isWhitespace() }
    }

    private fun sanitizeLabel(raw: String): String {
        return raw.replace(Regex("[\\p{Cntrl}]"), "").trim().take(64)
    }

    private fun decodeComponent(raw: String): String {
        return runCatching { URLDecoder.decode(raw, Charsets.UTF_8.name()) }.getOrDefault(raw)
    }

    private fun decodeBase64Flexible(input: String): ByteArray? {
        val clean = input.replace("\n", "").replace("\r", "").replace(" ", "")
        val padded = when (clean.length % 4) {
            2 -> "$clean=="
            3 -> "$clean="
            else -> clean
        }
        return runCatching { Base64.decode(padded, Base64.DEFAULT) }.getOrNull()
            ?: runCatching { Base64.decode(padded, Base64.URL_SAFE) }.getOrNull()
    }

    private fun detectCountryHint(label: String): CountryHint? {
        val lower = label.lowercase()
        return when {
            "turkey" in lower || "ترکیه" in lower || "istanbul" in lower || Regex("\\btr\\b").containsMatchIn(lower) -> CountryHint.TURKEY
            "germany" in lower || "آلمان" in lower || "frankfurt" in lower || Regex("\\bde\\b").containsMatchIn(lower) -> CountryHint.GERMANY
            "france" in lower || "فرانسه" in lower || "paris" in lower || Regex("\\bfr\\b").containsMatchIn(lower) -> CountryHint.FRANCE
            "netherlands" in lower || "هلند" in lower || "amsterdam" in lower || Regex("\\bnl\\b").containsMatchIn(lower) -> CountryHint.NETHERLANDS
            "singapore" in lower || "سنگاپور" in lower || Regex("\\bsg\\b").containsMatchIn(lower) -> CountryHint.SINGAPORE
            "united kingdom" in lower || "انگلستان" in lower || "london" in lower || Regex("\\buk\\b|\\bgb\\b").containsMatchIn(lower) -> CountryHint.UK
            "united states" in lower || "آمریکا" in lower || "usa" in lower || Regex("\\bus\\b").containsMatchIn(lower) -> CountryHint.USA
            "finland" in lower || "فنلاند" in lower || "helsinki" in lower || Regex("\\bfi\\b").containsMatchIn(lower) -> CountryHint.FINLAND
            "uae" in lower || "امارات" in lower || "dubai" in lower || Regex("\\bae\\b").containsMatchIn(lower) -> CountryHint.UAE
            "sweden" in lower || "سوئد" in lower || "stockholm" in lower || Regex("\\bse\\b").containsMatchIn(lower) -> CountryHint.SWEDEN
            else -> null
        }
    }

    private fun stableId(vararg parts: Any): String {
        val md = MessageDigest.getInstance("SHA-256")
        val bytes = md.digest(parts.joinToString("|").toByteArray(Charsets.UTF_8))
        return bytes.take(8).joinToString("") { "%02x".format(it) }
    }

    const val LOCAL_SOCKS_HOST = "127.0.0.1"
    const val LOCAL_SOCKS_PORT = 10808
}
