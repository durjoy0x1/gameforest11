package com.gameforest.core.sync;

import com.gameforest.core.RequestSigner;
import com.gameforest.core.json.Json;

import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.util.LinkedHashMap;
import java.util.Map;

/**
 * Signed client for /api/device/*. Every request carries the device ID, a timestamp, a single-use nonce
 * and an HMAC-SHA256 signature over method, path, query, timestamp, nonce and body hash
 * (verified by app/controllers/api_device.php). A replayed request is refused by the server.
 */
public final class DeviceApi {
    /** Refusal from the server or an unusable response. {@link #isAuth()} = wrong credentials / disabled / removed phone. */
    public static final class ApiException extends IOException {
        private static final long serialVersionUID = 1L;
        public final int code;
        public final String error;

        public ApiException(int code, String error) { super(describe(code, error)); this.code = code; this.error = error; }

        public boolean isAuth() { return code == 401 || code == 403 || code == 0; }

        static String describe(int code, String error) {
            switch (error) {
                case "not_configured": return "Not set up: enter the server URL, device ID and secret in Settings.";
                case "bad_signature": return "Device ID or secret is wrong (HTTP 401). Re-enter them from the admin panel.";
                case "device_removed": return "This phone was removed in the admin panel. Register it again to get new credentials.";
                case "device_disabled": return "This phone is disabled in the admin panel.";
                case "https_required": return "The server only accepts https:// addresses.";
                case "clock_skew": return "The phone's clock is wrong by more than 5 minutes.";
                case "replayed_nonce": return "Request was refused as a replay (HTTP 409).";
                case "rate_limited": case "too_many_bad_signatures": return "Too many requests — the server asked the phone to slow down (HTTP 429).";
                case "invalid_response": return "The server did not answer like a GAME FOREST server (HTTP " + code + "). Check the server URL.";
                default: return "Server refused the request: " + error + " (HTTP " + code + ")";
            }
        }
    }

    private final Config cfg;
    private final Transport transport;

    public DeviceApi(Config cfg, Transport transport) { this.cfg = cfg; this.transport = transport; }

    public Map<String, Object> post(String path, Map<String, Object> body) throws IOException { return call("POST", path, body); }
    public Map<String, Object> get(String path) throws IOException { return call("GET", path, null); }

    private Map<String, Object> call(String method, String path, Map<String, Object> body) throws IOException {
        try {
            return send(method, path, body, null, -1);
        } catch (ApiException e) {
            if (e.code == 401 && "clock_skew".equals(e.error) && lastServerTime > 0) {
                cfg.setClockOffsetSec(lastServerTime - System.currentTimeMillis() / 1000);   // adopt the server's clock, retry once
                return send(method, path, body, null, -1);
            }
            throw e;
        }
    }

    private volatile long lastServerTime;

    /** Exposed for tests (replay protection): send with a fixed nonce / timestamp. */
    public Map<String, Object> send(String method, String path, Map<String, Object> body, String fixedNonce, long fixedTs) throws IOException {
        if (!cfg.configured()) throw new ApiException(0, "not_configured");
        byte[] data = body == null ? new byte[0] : Json.stringify(body).getBytes(StandardCharsets.UTF_8);
        long ts = fixedTs > 0 ? fixedTs : System.currentTimeMillis() / 1000 + cfg.clockOffsetSec();
        String nonce = fixedNonce != null ? fixedNonce : RequestSigner.nonce();
        String sig = RequestSigner.sign(cfg.secret(), RequestSigner.stringToSign(method, path, "", ts, nonce, data));
        Map<String, String> h = new LinkedHashMap<>();
        h.put("Accept", "application/json");
        if (body != null) h.put("Content-Type", "application/json");
        h.put("X-GF-Device", cfg.deviceId());
        h.put("X-GF-Timestamp", String.valueOf(ts));
        h.put("X-GF-Nonce", nonce);
        h.put("X-GF-Signature", sig);
        String base = cfg.serverUrl().endsWith("/") ? cfg.serverUrl().substring(0, cfg.serverUrl().length() - 1) : cfg.serverUrl();
        Transport.Response r = transport.send(method, base + path, h, data);
        Map<String, Object> j;
        try { j = r.body.isEmpty() ? new LinkedHashMap<>() : Json.parseObject(r.body); }
        catch (RuntimeException e) { throw new ApiException(r.code, "invalid_response"); }
        lastServerTime = Json.lng(j, "server_time", 0);
        if (r.code >= 400 || !Json.bool(j, "ok")) throw new ApiException(r.code, Json.str(j, "error", "error"));
        return j;
    }
}
