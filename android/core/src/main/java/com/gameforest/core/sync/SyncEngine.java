package com.gameforest.core.sync;

import com.gameforest.core.Provider;
import com.gameforest.core.TxnType;
import com.gameforest.core.json.Json;
import com.gameforest.core.match.LocalMatcher;
import com.gameforest.core.match.LocalTxn;
import com.gameforest.core.match.PendingRequest;

import java.io.IOException;
import java.util.ArrayList;
import java.util.List;
import java.util.Map;

/**
 * One synchronisation pass — identical on the phone and in the JVM integration test:
 *  0. heartbeat (phone status, merchant numbers)
 *  1. upload SMS transactions not yet on the server
 *  2. upload unsupported SMS to the admin's review inbox
 *  3. fetch pending verification requests and match them locally, each request independently
 *  4. report matches; the SERVER re-reads the original SMS, re-checks every rule and claims atomically
 *  5. sync confirmed / expired / held statuses back; this final call also marks a complete sync on the server
 * Every call is idempotent, so a pass interrupted at any point is simply repeated later.
 * Reconnecting never approves anything by itself.
 */
public final class SyncEngine {
    public static final String K_LAST_OK = "last_ok_ms", K_LAST_ATTEMPT = "last_attempt_ms", K_LAST_ERROR = "last_error", K_LAST_ERROR_AT = "last_error_ms", K_LAST_REPORT = "last_report";
    private static final Object LOCK = new Object();

    /** Phone facts reported to the admin panel. */
    public static final class PhoneInfo {
        public String appVersion = "";
        public boolean smsPermission;
        public boolean batteryExempt;
    }

    public static final class Report {
        public int uploaded, rejected, unsupportedSent, requests, reported, confirmed, mismatched;

        public String summary() {
            return "uploaded " + uploaded + (rejected > 0 ? ", rejected " + rejected : "") + (unsupportedSent > 0 ? ", unsupported sent " + unsupportedSent : "")
                    + ", requests " + requests + ", confirmed " + confirmed + (mismatched > 0 ? ", amount mismatches " + mismatched : "");
        }
    }

    private SyncEngine() {}

    public static Report run(Store db, Config cfg, DeviceApi api, PhoneInfo info, long nowMs) throws IOException {
        synchronized (LOCK) {
            db.put(K_LAST_ATTEMPT, String.valueOf(nowMs));
            try {
                Report r = pass(db, cfg, api, info, nowMs);
                db.put(K_LAST_OK, String.valueOf(System.currentTimeMillis()));
                db.put(K_LAST_ERROR, "");
                db.put(K_LAST_REPORT, r.summary());
                return r;
            } catch (IOException | RuntimeException e) {
                db.put(K_LAST_ERROR, e.getMessage() == null ? e.getClass().getSimpleName() : e.getMessage());
                db.put(K_LAST_ERROR_AT, String.valueOf(System.currentTimeMillis()));
                throw e;
            }
        }
    }

    private static Report pass(Store db, Config cfg, DeviceApi api, PhoneInfo info, long nowMs) throws IOException {
        Report rep = new Report();
        db.expireLocal(nowMs);

        // 0. heartbeat
        Map<String, Object> hb = api.post("/api/device/heartbeat", Json.map(
                "app_version", info.appVersion, "queue_size", db.count(StoredSms.UP_PENDING), "review_count", db.countState(StoredSms.REVIEW),
                "unsupported_count", db.count(StoredSms.UP_REVIEW_PENDING), "sms_permission", info.smsPermission, "battery_exempt", info.batteryExempt,
                "last_error", db.get(K_LAST_ERROR) == null ? "" : db.get(K_LAST_ERROR)));
        cfg.setMerchantAccounts(Json.obj(hb, "merchant_accounts"));

        // 1. upload eligible transactions (items told to retry move to the back of the queue)
        for (int pass = 0; pass < 40; pass++) {
            List<StoredSms> batch = db.withUploadState(StoredSms.UP_PENDING, 50);
            if (batch.isEmpty()) break;
            List<Object> items = new ArrayList<>();
            for (StoredSms s : batch) {
                Map<String, Object> o = Json.map("local_id", String.valueOf(s.id), "sms_sender_id", s.smsSenderId, "raw_sms", s.rawSms,
                        "received_at_ms", s.receivedAtMs, "provider", s.provider, "trx_id", s.trxId, "amount", s.amount, "type", s.txnType);
                Provider p = Provider.fromCode(s.provider);
                if (p != null && !cfg.merchantAccount(p).isEmpty()) o.put("merchant_account", cfg.merchantAccount(p));
                items.add(o);
            }
            List<Object> res = Json.arr(api.post("/api/device/transactions", Json.map("transactions", items)), "results");
            boolean progress = false;
            for (Object x : res) {
                Map<String, Object> r = Json.asObj(x);
                long id = Json.lng(r, "local_id", -1);
                String st = Json.str(r, "status", "");
                if (st.equals("accepted") || st.equals("duplicate") || st.equals("conflict")) {
                    db.setUpload(id, StoredSms.UP_DONE, null, null);
                    applyServer(db, Json.obj(r, "server"), nowMs);
                    rep.uploaded++; progress = true;
                } else if (st.equals("rejected")) {
                    db.setUpload(id, StoredSms.UP_REJECTED, Json.str(r, "reason", "rejected"), StoredSms.REVIEW);   // kept on the phone
                    rep.rejected++; progress = true;
                } else {
                    db.setUpload(id, StoredSms.UP_PENDING, Json.str(r, "reason", "retry"), null);              // e.g. merchant number not set yet
                }
            }
            if (!progress) break;
        }

        // 2. unsupported SMS -> admin review inbox
        List<StoredSms> rev = db.withUploadState(StoredSms.UP_REVIEW_PENDING, 50);
        if (!rev.isEmpty()) {
            List<Object> items = new ArrayList<>();
            for (StoredSms s : rev) items.add(Json.map("local_id", String.valueOf(s.id), "sms_sender_id", s.smsSenderId, "raw_sms", s.rawSms, "received_at_ms", s.receivedAtMs));
            for (Object x : Json.arr(api.post("/api/device/unparsed", Json.map("messages", items)), "results")) {
                Map<String, Object> r = Json.asObj(x);
                db.setUpload(Json.lng(r, "local_id", -1), StoredSms.UP_REVIEW_DONE, Json.str(r, "status", ""), null);
                rep.unsupportedSent++;
            }
        }

        // 3. pending requests -> local matching
        List<PendingRequest> pending = new ArrayList<>();
        for (Object x : Json.arr(api.get("/api/device/requests"), "requests")) {
            Map<String, Object> r = Json.asObj(x);
            PendingRequest pr = new PendingRequest();
            pr.requestId = Json.lng(r, "request_id", 0);
            pr.trxId = Json.str(r, "trx_id", "");
            pr.expectedAmount = Json.str(r, "expected_amount", "");
            pr.expiresAtMs = Json.lng(r, "expires_at", 0) * 1000L;
            for (Object a : Json.arr(r, "accounts")) {
                Map<String, Object> am = Json.asObj(a);
                Provider p = Provider.fromCode(Json.str(am, "provider"));
                if (p != null) pr.accounts.add(new PendingRequest.Account(p, Json.str(am, "merchant_account", "")));
            }
            pending.add(pr);
        }
        rep.requests = pending.size();
        List<LocalTxn> local = new ArrayList<>();
        for (StoredSms s : db.openUploaded(nowMs)) {
            Provider p = Provider.fromCode(s.provider);
            if (p == null || s.trxId == null || !(StoredSms.NEW.equals(s.state) || StoredSms.MISMATCH.equals(s.state))) continue;
            TxnType t = null;
            try { t = s.txnType == null ? null : TxnType.valueOf(s.txnType); } catch (IllegalArgumentException ignored) { }
            LocalTxn lt = new LocalTxn(s.id, p, t, s.trxId, s.amount, cfg.merchantAccount(p), s.receivedAtMs);
            lt.hold = s.serverHold;
            lt.claimed = "claimed".equals(s.serverStatus);
            local.add(lt);
        }
        for (LocalMatcher.Proposal p : LocalMatcher.match(pending, local, nowMs)) {
            if (p.reportable()) db.addReport(p.request.requestId, p.txn.provider.name(), p.txn.trxId, p.txn.amount);
        }

        // 4. send queued match reports (durable; deleted only after a definitive answer)
        for (MatchReport m : db.reports()) {
            Map<String, Object> res = api.post("/api/device/match", Json.map("request_id", m.requestId, "provider", m.provider, "trx_id", m.trxId, "local_amount", m.amount));
            String result = Json.str(res, "result", "");
            rep.reported++;
            applyServer(db, Json.obj(res, "txn"), nowMs);
            if ("confirmed".equals(result)) rep.confirmed++;
            if ("amount_mismatch".equals(result)) rep.mismatched++;
            if ("txn_not_synced".equals(result) && m.attempts < 20) db.bumpReport(m.id);
            else db.deleteReport(m.id);
        }

        // 5. status sync — always called: it is also the server's "sync completed" marker
        List<Object> q = new ArrayList<>();
        for (StoredSms s : db.openUploaded(nowMs)) {
            if (s.trxId != null && !"claimed".equals(s.serverStatus)) q.add(Json.map("provider", s.provider, "trx_id", s.trxId));
        }
        for (Object x : Json.arr(api.post("/api/device/txn-status", Json.map("transactions", q)), "transactions")) {
            Map<String, Object> t = Json.asObj(x);
            if (!"unknown".equals(Json.str(t, "status"))) applyServer(db, t, nowMs);
        }
        db.expireLocal(System.currentTimeMillis());
        return rep;
    }

    private static void applyServer(Store db, Map<String, Object> t, long nowMs) {
        if (t == null || Json.str(t, "trx_id") == null) return;
        db.applyServer(Json.str(t, "provider"), Json.str(t, "trx_id"), Json.str(t, "status"), Json.str(t, "hold"), Json.str(t, "order_id"), nowMs);
    }
}
