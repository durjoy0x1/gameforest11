package com.gameforest.core.sync;

import com.gameforest.core.Expiry;
import com.gameforest.core.ParsedSms;
import com.gameforest.core.RequestSigner;
import com.gameforest.core.SenderIds;
import com.gameforest.core.parser.SmsParser;
import com.gameforest.core.parser.SmsText;

import java.nio.charset.StandardCharsets;

/** Turns one received SMS into a stored record. Unrecognised senders are ignored and never stored. */
public final class SmsIntake {
    private SmsIntake() {}

    /** Returns null for SMS that are not from bKash / Nagad / Rocket merchant senders. */
    public static StoredSms build(String sender, String body, long receivedAtMs, long nowMs) {
        if (SenderIds.provider(sender) == null || body == null) return null;
        ParsedSms p = SmsParser.parse(sender, body);
        StoredSms r = new StoredSms();
        r.smsSenderId = sender;
        r.rawSms = body;
        r.receivedAtMs = receivedAtMs;
        r.rawHash = RequestSigner.sha256Hex((SenderIds.normalize(sender) + "|" + SmsText.normalize(body)).getBytes(StandardCharsets.UTF_8));
        r.provider = p.provider == null ? null : p.provider.name();
        if (p.ok) {
            r.trxId = p.trxId; r.txnType = p.type.name(); r.amount = p.amount; r.fee = p.fee; r.balance = p.balance;
            r.senderNumber = p.senderNumber; r.senderSuffix = p.senderSuffix; r.reference = p.reference; r.bodyLocal = p.local;
            r.parseError = "";
            r.state = Expiry.isActive(receivedAtMs, nowMs) ? StoredSms.NEW : StoredSms.EXPIRED;
            r.uploadState = StoredSms.UP_PENDING;
        } else {
            // Recognised payment sender but not an eligible, complete incoming payment: never matched automatically,
            // kept on the phone AND sent to the admin's "Unsupported SMS" inbox so nothing is silently lost.
            r.txnType = p.type == null ? null : p.type.name();
            r.parseError = p.error;
            r.state = StoredSms.REVIEW;
            r.uploadState = StoredSms.UP_REVIEW_PENDING;
        }
        return r;
    }

    public static long ingest(Store store, String sender, String body, long receivedAtMs, long nowMs) {
        StoredSms s = build(sender, body, receivedAtMs, nowMs);
        return s == null ? -1 : store.insertIfNew(s);
    }
}
