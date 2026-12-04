package com.gameforest.core.sync;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.Comparator;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

/** In-memory Store with exactly the semantics of the Android SQLite LocalStore (used by tests). */
public final class MemoryStore implements Store {
    final Map<Long, StoredSms> rows = new LinkedHashMap<>();
    final Map<Long, MatchReport> reps = new LinkedHashMap<>();
    final Map<String, String> kv = new LinkedHashMap<>();
    private long seq = 0, rseq = 0;

    @Override public synchronized long insertIfNew(StoredSms s) {
        for (StoredSms r : rows.values()) if (r.rawHash.equals(s.rawHash)) return -1;
        StoredSms c = s.copy(); c.id = ++seq; rows.put(c.id, c); return c.id;
    }
    @Override public synchronized StoredSms byId(long id) { StoredSms r = rows.get(id); return r == null ? null : r.copy(); }
    @Override public synchronized List<StoredSms> withUploadState(String st, int limit) {
        List<StoredSms> l = new ArrayList<>();
        for (StoredSms r : rows.values()) if (st.equals(r.uploadState)) l.add(r.copy());
        l.sort(Comparator.<StoredSms>comparingInt(r -> r.uploadAttempts).thenComparingLong(r -> r.receivedAtMs));
        return l.size() > limit ? l.subList(0, limit) : l;
    }
    @Override public synchronized void setUpload(long id, String st, String error, String newState) {
        StoredSms r = rows.get(id); if (r == null) return;
        r.uploadState = st; r.lastError = error; if (newState != null) r.state = newState;
        if (StoredSms.UP_PENDING.equals(st)) r.uploadAttempts++;
    }
    @Override public synchronized void applyServer(String provider, String trx, String status, String hold, String orderId, long now) {
        for (StoredSms r : rows.values()) {
            if (provider == null || !provider.equals(r.provider) || trx == null || !trx.equals(r.trxId)) continue;
            if (!Arrays.asList(StoredSms.NEW, StoredSms.MISMATCH, StoredSms.EXPIRED).contains(r.state)) continue;
            r.serverStatus = status; r.serverHold = hold;
            if ("claimed".equals(status)) { r.state = StoredSms.CONFIRMED; r.orderId = orderId; r.confirmedAtMs = now; }
            else if ("expired".equals(status)) r.state = StoredSms.EXPIRED;
            else if ("amount_mismatch".equals(hold)) r.state = StoredSms.MISMATCH;
            else if ("active".equals(status) && hold == null && StoredSms.MISMATCH.equals(r.state)) r.state = StoredSms.NEW;
        }
    }
    @Override public synchronized int expireLocal(long now) {
        int n = 0;
        for (StoredSms r : rows.values()) {
            if ((StoredSms.NEW.equals(r.state) || StoredSms.MISMATCH.equals(r.state)) && r.receivedAtMs <= now - com.gameforest.core.Expiry.TXN_TTL_MS) { r.state = StoredSms.EXPIRED; n++; }
        }
        return n;
    }
    @Override public synchronized List<StoredSms> openUploaded(long now) {
        List<StoredSms> l = new ArrayList<>();
        for (StoredSms r : rows.values()) {
            if (StoredSms.UP_DONE.equals(r.uploadState) && r.trxId != null && r.receivedAtMs > now - 7L * com.gameforest.core.Expiry.TXN_TTL_MS
                    && Arrays.asList(StoredSms.NEW, StoredSms.MISMATCH, StoredSms.EXPIRED).contains(r.state)) l.add(r.copy());
        }
        return l;
    }
    @Override public synchronized int count(String st) { int n = 0; for (StoredSms r : rows.values()) if (st.equals(r.uploadState)) n++; return n; }
    @Override public synchronized int countState(String st) { int n = 0; for (StoredSms r : rows.values()) if (st.equals(r.state)) n++; return n; }
    @Override public synchronized void addReport(long requestId, String provider, String trx, String amount) {
        for (MatchReport m : reps.values()) if (m.requestId == requestId && m.provider.equals(provider) && m.trxId.equals(trx)) return;
        MatchReport m = new MatchReport(); m.id = ++rseq; m.requestId = requestId; m.provider = provider; m.trxId = trx; m.amount = amount; reps.put(m.id, m);
    }
    @Override public synchronized List<MatchReport> reports() { return new ArrayList<>(reps.values()); }
    @Override public synchronized void deleteReport(long id) { reps.remove(id); }
    @Override public synchronized void bumpReport(long id) { MatchReport m = reps.get(id); if (m != null) m.attempts++; }
    @Override public synchronized void put(String k, String v) { kv.put(k, v); }
    @Override public synchronized String get(String k) { return kv.get(k); }

    public synchronized StoredSms find(String trx) { for (StoredSms r : rows.values()) if (trx.equals(r.trxId)) return r.copy(); return null; }
    public synchronized int size() { return rows.size(); }
}
