package com.gameforest.core.match;

import com.gameforest.core.Provider;

import java.util.ArrayList;
import java.util.List;

/** A customer's verification request as returned by GET /api/device/requests. */
public final class PendingRequest {
    public long requestId;
    public String trxId;
    public String expectedAmount;
    public long expiresAtMs;
    /** provider + merchant account pairs that may pay this order (already filtered to this phone's accounts). */
    public final List<Account> accounts = new ArrayList<>();

    public static final class Account {
        public final Provider provider;
        public final String merchantAccount;

        public Account(Provider p, String merchant) { this.provider = p; this.merchantAccount = merchant; }
    }
}
