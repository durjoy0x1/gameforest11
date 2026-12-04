package com.gameforest.core;

/** 24-hour matching lifetime, always counted from the SMS receipt time on the phone. */
public final class Expiry {
    public static final long TXN_TTL_MS = 24L * 60 * 60 * 1000;

    private Expiry() {}

    public static long expiresAt(long receivedAtMs) { return receivedAtMs + TXN_TTL_MS; }

    public static boolean isActive(long receivedAtMs, long nowMs) { return nowMs < expiresAt(receivedAtMs); }
}
