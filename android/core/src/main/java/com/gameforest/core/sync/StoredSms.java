package com.gameforest.core.sync;

/** One merchant SMS as kept on the phone. The original text is never deleted or changed. */
public final class StoredSms {
    public static final String NEW = "NEW", MISMATCH = "MISMATCH", CONFIRMED = "CONFIRMED", EXPIRED = "EXPIRED", REVIEW = "REVIEW";
    /** upload states: eligible payment -> pending/done/rejected; unsupported SMS -> review_pending/review_done */
    public static final String UP_PENDING = "pending", UP_DONE = "done", UP_REJECTED = "rejected", UP_REVIEW_PENDING = "review_pending", UP_REVIEW_DONE = "review_done";

    public long id;
    public String rawHash, smsSenderId, rawSms;
    public long receivedAtMs;
    public String provider, trxId, txnType, amount, fee, balance, senderNumber, senderSuffix, reference, bodyLocal;
    /** "" when it is a complete eligible incoming payment, otherwise the parser's reason */
    public String parseError = "";
    public String state;
    public String serverStatus, serverHold, orderId;
    public long confirmedAtMs;
    public String uploadState;
    public int uploadAttempts;
    public String lastError;

    public StoredSms copy() {
        StoredSms c = new StoredSms();
        c.id = id; c.rawHash = rawHash; c.smsSenderId = smsSenderId; c.rawSms = rawSms; c.receivedAtMs = receivedAtMs; c.provider = provider; c.trxId = trxId;
        c.txnType = txnType; c.amount = amount; c.fee = fee; c.balance = balance; c.senderNumber = senderNumber; c.senderSuffix = senderSuffix; c.reference = reference;
        c.bodyLocal = bodyLocal; c.parseError = parseError; c.state = state; c.serverStatus = serverStatus; c.serverHold = serverHold; c.orderId = orderId;
        c.confirmedAtMs = confirmedAtMs; c.uploadState = uploadState; c.uploadAttempts = uploadAttempts; c.lastError = lastError;
        return c;
    }
}
