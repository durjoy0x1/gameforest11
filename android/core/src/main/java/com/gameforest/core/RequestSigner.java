package com.gameforest.core;

import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.SecureRandom;

import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;

/**
 * Signs device API requests exactly like app/controllers/api_device.php verifies them:
 *   hex(HMAC-SHA256(secret, METHOD \n PATH \n QUERY \n TIMESTAMP \n NONCE \n hex(SHA256(body))))
 * PATH is relative to the site base, e.g. "/api/device/transactions".
 */
public final class RequestSigner {
    private static final SecureRandom RNG = new SecureRandom();
    private static final char[] HEX = "0123456789abcdef".toCharArray();

    private RequestSigner() {}

    public static String stringToSign(String method, String path, String query, long ts, String nonce, byte[] body) {
        return method.toUpperCase(java.util.Locale.ROOT) + "\n" + path + "\n" + (query == null ? "" : query) + "\n" + ts + "\n" + nonce + "\n" + sha256Hex(body);
    }

    public static String sign(String secret, String stringToSign) {
        try {
            Mac mac = Mac.getInstance("HmacSHA256");
            mac.init(new SecretKeySpec(secret.getBytes(StandardCharsets.UTF_8), "HmacSHA256"));
            return hex(mac.doFinal(stringToSign.getBytes(StandardCharsets.UTF_8)));
        } catch (Exception e) {
            throw new IllegalStateException(e);
        }
    }

    public static String nonce() {
        byte[] b = new byte[16];
        RNG.nextBytes(b);
        return hex(b);
    }

    public static String sha256Hex(byte[] data) {
        try {
            return hex(MessageDigest.getInstance("SHA-256").digest(data == null ? new byte[0] : data));
        } catch (Exception e) {
            throw new IllegalStateException(e);
        }
    }

    static String hex(byte[] b) {
        char[] c = new char[b.length * 2];
        for (int i = 0; i < b.length; i++) { c[i * 2] = HEX[(b[i] >> 4) & 15]; c[i * 2 + 1] = HEX[b[i] & 15]; }
        return new String(c);
    }
}
