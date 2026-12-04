package com.gameforest.core;

import org.junit.Test;

import java.nio.charset.StandardCharsets;

import static org.junit.Assert.*;

public class RequestSignerTest {
    /** Expected value computed with PHP's hash_hmac(), i.e. exactly what the server checks. */
    @Test public void matchesServerSignature() {
        String sts = RequestSigner.stringToSign("post", "/api/device/transactions", "", 1764340000L, "abcdef0123456789abcdef", "{\"a\":1}".getBytes(StandardCharsets.UTF_8));
        assertEquals("c0980f68a37f506894ed65755ae3081ba1fa5fe6faa6a5cbb0d03d5a4f50e075", RequestSigner.sign("test-secret", sts));
    }
    @Test public void nonceIsRandomAndValid() {
        String a = RequestSigner.nonce(), b = RequestSigner.nonce();
        assertNotEquals(a, b);
        assertTrue(a.matches("^[a-f0-9]{32}$"));
    }
    @Test public void expiryIs24HoursFromReceipt() {
        assertEquals(1000L + 86_400_000L, Expiry.expiresAt(1000L));
        assertTrue(Expiry.isActive(0, 86_399_999L));
        assertFalse(Expiry.isActive(0, 86_400_000L));
    }
}
