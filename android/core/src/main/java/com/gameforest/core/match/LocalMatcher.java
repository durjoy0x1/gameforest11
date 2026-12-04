package com.gameforest.core.match;

import com.gameforest.core.Expiry;
import com.gameforest.core.Money;

import java.util.ArrayList;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;

/**
 * Compares pending verification requests with SMS transactions stored on this phone.
 * Produces proposals that are REPORTED to the server, which re-checks everything itself and
 * atomically claims the transaction. The phone never marks an order paid on its own.
 *
 *  MATCH            Trx ID, provider, merchant account equal; amount exactly equal; SMS inside 24 h
 *  AMOUNT_MISMATCH  same but the amount differs -> server records FAILED_AMOUNT_MISMATCH
 *  AMBIGUOUS        more than one candidate / one SMS wanted by several requests -> not reported
 *  INELIGIBLE       expired, already claimed, on hold or not an incoming type -> not reported
 * Requests without a candidate produce nothing: they stay pending.
 */
public final class LocalMatcher {
    public enum Outcome { MATCH, AMOUNT_MISMATCH, AMBIGUOUS, INELIGIBLE }

    public static final class Proposal {
        public final PendingRequest request;
        public final LocalTxn txn;
        public final Outcome outcome;
        public final String reason;

        Proposal(PendingRequest r, LocalTxn t, Outcome o, String reason) { this.request = r; this.txn = t; this.outcome = o; this.reason = reason; }

        public boolean reportable() { return outcome == Outcome.MATCH || outcome == Outcome.AMOUNT_MISMATCH; }
    }

    private LocalMatcher() {}

    static String norm(String trx) { return trx == null ? "" : trx.replaceAll("\\s+", "").toUpperCase(Locale.ROOT); }

    public static List<Proposal> match(List<PendingRequest> requests, List<LocalTxn> txns, long nowMs) {
        List<Proposal> out = new ArrayList<>();
        Map<Long, List<Proposal>> byTxn = new HashMap<>();
        for (PendingRequest r : requests) {
            if (r.expiresAtMs <= nowMs) continue;                 // expired request: never matched
            List<LocalTxn> cands = new ArrayList<>();
            for (LocalTxn t : txns) {
                if (!norm(t.trxId).equals(norm(r.trxId))) continue;
                for (PendingRequest.Account a : r.accounts) {
                    if (a.provider == t.provider && a.merchantAccount.equals(t.merchantAccount)) { cands.add(t); break; }
                }
            }
            if (cands.isEmpty()) continue;                         // nothing yet: request stays pending
            if (cands.size() > 1) { out.add(new Proposal(r, null, Outcome.AMBIGUOUS, "several_sms_with_same_trx")); continue; }
            LocalTxn t = cands.get(0);
            Proposal p;
            if (t.claimed) p = new Proposal(r, t, Outcome.INELIGIBLE, "already_claimed");
            else if (!Expiry.isActive(t.receivedAtMs, nowMs)) p = new Proposal(r, t, Outcome.INELIGIBLE, "sms_expired");
            else if (t.hold != null) p = new Proposal(r, t, Outcome.INELIGIBLE, "on_hold:" + t.hold);
            else if (t.type == null || !t.type.eligible) p = new Proposal(r, t, Outcome.INELIGIBLE, "not_incoming");
            else if (Money.exactlyEqual(t.amount, r.expectedAmount)) p = new Proposal(r, t, Outcome.MATCH, "");
            else p = new Proposal(r, t, Outcome.AMOUNT_MISMATCH, "amount_differs");
            out.add(p);
            if (p.reportable()) byTxn.computeIfAbsent(t.localId, k -> new ArrayList<>()).add(p);
        }
        // one SMS wanted by two different requests: report neither, the server will route both to manual review
        for (List<Proposal> ps : byTxn.values()) {
            if (ps.size() < 2) continue;
            for (Proposal p : ps) {
                out.set(out.indexOf(p), new Proposal(p.request, p.txn, Outcome.AMBIGUOUS, "sms_wanted_by_several_requests"));
            }
        }
        return out;
    }
}
