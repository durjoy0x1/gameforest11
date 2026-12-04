package com.gameforest.core.sync;

import java.util.List;

/**
 * Durable phone-side storage used by {@link SyncEngine}. On Android it is SQLite (LocalStore); in tests
 * an in-memory map. Rows waiting for upload ARE the synchronisation queue, so a crash, reboot or
 * offline period never loses an SMS.
 */
public interface Store {
    /** Insert unless the identical SMS is already stored. Returns the row id, or -1 for a duplicate. */
    long insertIfNew(StoredSms s);
    StoredSms byId(long id);
    List<StoredSms> withUploadState(String uploadState, int limit);
    void setUpload(long id, String uploadState, String error, String newState);
    /** Apply the server's view (claimed / expired / hold). Never changes the stored SMS text. */
    void applyServer(String provider, String trxId, String status, String hold, String orderId, long nowMs);
    /** Move NEW / MISMATCH rows older than 24 h (from receipt) to EXPIRED. */
    int expireLocal(long nowMs);
    /** Uploaded rows that may still match or change on the server. */
    List<StoredSms> openUploaded(long nowMs);
    int count(String uploadState);
    int countState(String state);

    void addReport(long requestId, String provider, String trxId, String amount);
    List<MatchReport> reports();
    void deleteReport(long id);
    void bumpReport(long id);

    void put(String key, String value);
    String get(String key);
}
