package com.gameforest.core.match;

import com.gameforest.core.Provider;
import com.gameforest.core.TxnType;

/** A merchant SMS transaction as stored in the phone's local database. */
public final class LocalTxn {
    public long localId;
    public Provider provider;
    public TxnType type;
    public String trxId;
    public String amount;
    public String merchantAccount;   // digits; the phone's wallet number for this provider
    public long receivedAtMs;
    public boolean claimed;          // already confirmed for an order (locally or by the server)
    public String hold;              // server hold reason, e.g. amount_mismatch; null if none

    public LocalTxn() {}

    public LocalTxn(long id, Provider p, TxnType t, String trx, String amount, String merchant, long receivedAtMs) {
        this.localId = id; this.provider = p; this.type = t; this.trxId = trx; this.amount = amount; this.merchantAccount = merchant; this.receivedAtMs = receivedAtMs;
    }
}
