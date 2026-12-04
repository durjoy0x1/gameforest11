package com.gameforest.payments;

import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteOpenHelper;

import com.gameforest.core.Expiry;
import com.gameforest.core.sync.MatchReport;
import com.gameforest.core.sync.Store;
import com.gameforest.core.sync.StoredSms;

import java.util.ArrayList;
import java.util.List;

/**
 * Durable SQLite storage implementing the shared {@link Store} contract (same semantics as the
 * MemoryStore used by the integration tests). Every recognised merchant SMS is written here on receipt,
 * before any network work; rows waiting for upload ARE the sync queue. SMS rows are never deleted.
 */
public final class LocalStore extends SQLiteOpenHelper implements Store {
    private static final int VERSION = 1;
    private static LocalStore instance;

    public static synchronized LocalStore get(Context c) {
        if (instance == null) instance = new LocalStore(c.getApplicationContext());
        return instance;
    }

    private LocalStore(Context c) { super(c, "gf_payments.db", null, VERSION); }

    @Override public void onCreate(SQLiteDatabase db) {
        db.execSQL("CREATE TABLE txns (id INTEGER PRIMARY KEY AUTOINCREMENT, raw_hash TEXT NOT NULL UNIQUE, sms_sender_id TEXT NOT NULL, raw_sms TEXT NOT NULL,"
                + " received_at_ms INTEGER NOT NULL, provider TEXT, trx_id TEXT, txn_type TEXT, amount TEXT, fee TEXT, balance TEXT, sender_number TEXT, sender_suffix TEXT,"
                + " reference TEXT, body_local TEXT, parse_error TEXT NOT NULL DEFAULT '', state TEXT NOT NULL, server_status TEXT, server_hold TEXT, order_id TEXT,"
                + " confirmed_at_ms INTEGER NOT NULL DEFAULT 0, upload_state TEXT NOT NULL DEFAULT 'pending', upload_attempts INTEGER NOT NULL DEFAULT 0, last_error TEXT,"
                + " created_ms INTEGER NOT NULL)");
        db.execSQL("CREATE INDEX ix_txns_trx ON txns(provider, trx_id)");
        db.execSQL("CREATE INDEX ix_txns_state ON txns(state, received_at_ms)");
        db.execSQL("CREATE INDEX ix_txns_upload ON txns(upload_state, upload_attempts, received_at_ms)");
        db.execSQL("CREATE TABLE match_reports (id INTEGER PRIMARY KEY AUTOINCREMENT, request_id INTEGER NOT NULL, provider TEXT NOT NULL, trx_id TEXT NOT NULL,"
                + " local_amount TEXT, created_ms INTEGER NOT NULL, attempts INTEGER NOT NULL DEFAULT 0, UNIQUE(request_id, provider, trx_id))");
        db.execSQL("CREATE TABLE kv (k TEXT PRIMARY KEY, v TEXT)");
    }

    @Override public void onUpgrade(SQLiteDatabase db, int oldV, int newV) { /* future versions add columns only; SMS data is never dropped */ }

    // ---- Store ----------------------------------------------------------------------------------
    @Override public long insertIfNew(StoredSms r) {
        ContentValues v = new ContentValues();
        v.put("raw_hash", r.rawHash); v.put("sms_sender_id", r.smsSenderId); v.put("raw_sms", r.rawSms); v.put("received_at_ms", r.receivedAtMs);
        v.put("provider", r.provider); v.put("trx_id", r.trxId); v.put("txn_type", r.txnType); v.put("amount", r.amount); v.put("fee", r.fee);
        v.put("balance", r.balance); v.put("sender_number", r.senderNumber); v.put("sender_suffix", r.senderSuffix); v.put("reference", r.reference);
        v.put("body_local", r.bodyLocal); v.put("parse_error", r.parseError == null ? "" : r.parseError); v.put("state", r.state);
        v.put("upload_state", r.uploadState); v.put("created_ms", System.currentTimeMillis());
        return getWritableDatabase().insertWithOnConflict("txns", null, v, SQLiteDatabase.CONFLICT_IGNORE);
    }

    @Override public StoredSms byId(long id) {
        List<StoredSms> l = query("id=?", new String[]{String.valueOf(id)}, null, "1");
        return l.isEmpty() ? null : l.get(0);
    }

    @Override public List<StoredSms> withUploadState(String st, int limit) {
        return query("upload_state=?", new String[]{st}, "upload_attempts ASC, received_at_ms ASC", String.valueOf(limit));
    }

    @Override public void setUpload(long id, String st, String error, String newState) {
        ContentValues v = new ContentValues();
        v.put("upload_state", st);
        v.put("last_error", error);
        if (newState != null) v.put("state", newState);
        getWritableDatabase().update("txns", v, "id=?", new String[]{String.valueOf(id)});
        if (StoredSms.UP_PENDING.equals(st)) getWritableDatabase().execSQL("UPDATE txns SET upload_attempts=upload_attempts+1 WHERE id=?", new Object[]{id});
    }

    @Override public void applyServer(String provider, String trxId, String status, String hold, String orderId, long nowMs) {
        if (provider == null || trxId == null) return;
        ContentValues v = new ContentValues();
        v.put("server_status", status);
        v.put("server_hold", hold);
        if ("claimed".equals(status)) { v.put("state", StoredSms.CONFIRMED); v.put("order_id", orderId); v.put("confirmed_at_ms", nowMs); }
        else if ("expired".equals(status)) v.put("state", StoredSms.EXPIRED);
        else if ("amount_mismatch".equals(hold)) v.put("state", StoredSms.MISMATCH);
        String[] args = {provider, trxId};
        getWritableDatabase().update("txns", v, "provider=? AND trx_id=? AND state IN ('NEW','MISMATCH','EXPIRED')", args);
        if ("active".equals(status) && hold == null) {   // admin released a hold: back to New Payments
            getWritableDatabase().execSQL("UPDATE txns SET state='NEW' WHERE provider=? AND trx_id=? AND state='MISMATCH'", new Object[]{provider, trxId});
        }
    }

    @Override public int expireLocal(long now) {
        ContentValues v = new ContentValues();
        v.put("state", StoredSms.EXPIRED);
        return getWritableDatabase().update("txns", v, "state IN ('NEW','MISMATCH') AND received_at_ms <= ?", new String[]{String.valueOf(now - Expiry.TXN_TTL_MS)});
    }

    @Override public List<StoredSms> openUploaded(long now) {
        return query("upload_state='done' AND trx_id IS NOT NULL AND state IN ('NEW','MISMATCH','EXPIRED') AND received_at_ms > ?",
                new String[]{String.valueOf(now - 7L * Expiry.TXN_TTL_MS)}, null, "2000");
    }

    @Override public int count(String uploadState) { return scalar("SELECT COUNT(*) FROM txns WHERE upload_state=?", uploadState); }
    @Override public int countState(String state) { return scalar("SELECT COUNT(*) FROM txns WHERE state=?", state); }

    @Override public void addReport(long requestId, String provider, String trxId, String amount) {
        ContentValues v = new ContentValues();
        v.put("request_id", requestId); v.put("provider", provider); v.put("trx_id", trxId); v.put("local_amount", amount); v.put("created_ms", System.currentTimeMillis());
        getWritableDatabase().insertWithOnConflict("match_reports", null, v, SQLiteDatabase.CONFLICT_IGNORE);
    }
    @Override public List<MatchReport> reports() {
        List<MatchReport> out = new ArrayList<>();
        try (Cursor c = getReadableDatabase().rawQuery("SELECT id, request_id, provider, trx_id, local_amount, attempts FROM match_reports ORDER BY id", null)) {
            while (c.moveToNext()) {
                MatchReport m = new MatchReport();
                m.id = c.getLong(0); m.requestId = c.getLong(1); m.provider = c.getString(2); m.trxId = c.getString(3); m.amount = c.getString(4); m.attempts = c.getInt(5);
                out.add(m);
            }
        }
        return out;
    }
    @Override public void deleteReport(long id) { getWritableDatabase().delete("match_reports", "id=?", new String[]{String.valueOf(id)}); }
    @Override public void bumpReport(long id) { getWritableDatabase().execSQL("UPDATE match_reports SET attempts=attempts+1 WHERE id=?", new Object[]{id}); }

    @Override public void put(String k, String v) {
        ContentValues cv = new ContentValues(); cv.put("k", k); cv.put("v", v);
        getWritableDatabase().insertWithOnConflict("kv", null, cv, SQLiteDatabase.CONFLICT_REPLACE);
    }
    @Override public String get(String k) {
        try (Cursor c = getReadableDatabase().rawQuery("SELECT v FROM kv WHERE k=?", new String[]{k})) { return c.moveToFirst() ? c.getString(0) : null; }
    }

    // ---- screens --------------------------------------------------------------------------------
    public enum Section { NEW, CONFIRMED, ARCHIVE }

    public List<StoredSms> section(Section s) {
        switch (s) {
            case NEW: return query("state IN ('NEW','MISMATCH')", null, "received_at_ms DESC", "500");
            case CONFIRMED: return query("state='CONFIRMED'", null, "confirmed_at_ms DESC, received_at_ms DESC", "500");
            default: return query("state IN ('EXPIRED','REVIEW')", null, "received_at_ms DESC", "1000");
        }
    }

    // ---- internals ------------------------------------------------------------------------------
    private int scalar(String sql, String arg) {
        try (Cursor c = getReadableDatabase().rawQuery(sql, new String[]{arg})) { return c.moveToFirst() ? c.getInt(0) : 0; }
    }

    private List<StoredSms> query(String where, String[] args, String order, String limit) {
        List<StoredSms> out = new ArrayList<>();
        try (Cursor c = getReadableDatabase().query("txns", null, where, args, null, null, order, limit)) {
            while (c.moveToNext()) out.add(read(c));
        }
        return out;
    }

    private static StoredSms read(Cursor c) {
        StoredSms r = new StoredSms();
        r.id = c.getLong(c.getColumnIndexOrThrow("id"));
        r.rawHash = str(c, "raw_hash"); r.smsSenderId = str(c, "sms_sender_id"); r.rawSms = str(c, "raw_sms");
        r.receivedAtMs = c.getLong(c.getColumnIndexOrThrow("received_at_ms"));
        r.provider = str(c, "provider"); r.trxId = str(c, "trx_id"); r.txnType = str(c, "txn_type"); r.amount = str(c, "amount");
        r.fee = str(c, "fee"); r.balance = str(c, "balance"); r.senderNumber = str(c, "sender_number"); r.senderSuffix = str(c, "sender_suffix");
        r.reference = str(c, "reference"); r.bodyLocal = str(c, "body_local"); r.parseError = str(c, "parse_error"); r.state = str(c, "state");
        r.serverStatus = str(c, "server_status"); r.serverHold = str(c, "server_hold"); r.orderId = str(c, "order_id");
        r.confirmedAtMs = c.getLong(c.getColumnIndexOrThrow("confirmed_at_ms"));
        r.uploadState = str(c, "upload_state"); r.uploadAttempts = c.getInt(c.getColumnIndexOrThrow("upload_attempts")); r.lastError = str(c, "last_error");
        return r;
    }
    private static String str(Cursor c, String col) { int i = c.getColumnIndexOrThrow(col); return c.isNull(i) ? null : c.getString(i); }
}
