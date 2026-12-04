package com.gameforest.core.sync;

/** A queued "this request matches this SMS" report, retried until the server answers definitively. */
public final class MatchReport {
    public long id, requestId;
    public String provider, trxId, amount;
    public int attempts;
}
