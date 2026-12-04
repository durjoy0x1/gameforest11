package com.gameforest.core;

import com.gameforest.core.match.LocalMatcher;
import com.gameforest.core.match.LocalMatcher.Outcome;
import com.gameforest.core.match.LocalTxn;
import com.gameforest.core.match.PendingRequest;

import org.junit.Test;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.Collections;
import java.util.List;

import static org.junit.Assert.*;

public class LocalMatcherTest {
    static final long NOW = 1_764_340_000_000L;
    static final long H = 3_600_000L;
    static final String BK = "01711111111";

    static PendingRequest req(long id, String trx, String amount, String merchant) {
        PendingRequest r = new PendingRequest();
        r.requestId = id; r.trxId = trx; r.expectedAmount = amount; r.expiresAtMs = NOW + 10 * H;
        r.accounts.add(new PendingRequest.Account(Provider.BKASH, merchant));
        return r;
    }
    static LocalTxn txn(long id, String trx, String amount, long ageMs) {
        return new LocalTxn(id, Provider.BKASH, TxnType.BKASH_MERCHANT_PAYMENT, trx, amount, BK, NOW - ageMs);
    }
    static Outcome only(List<LocalMatcher.Proposal> ps) { assertEquals(1, ps.size()); return ps.get(0).outcome; }

    @Test public void exactMatch() {
        assertEquals(Outcome.MATCH, only(LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "550", BK)), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", H)), NOW)));
    }
    @Test public void trxMatchIsCaseAndSpaceInsensitiveButOtherwiseExact() {
        assertEquals(Outcome.MATCH, only(LocalMatcher.match(Collections.singletonList(req(1, " dks954yrg3", "550", BK)), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", H)), NOW)));
        assertTrue(LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG4", "550", BK)), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", H)), NOW).isEmpty());
    }
    @Test public void amountMismatchIsReportedNotMatched() {
        List<LocalMatcher.Proposal> p = LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "560", BK)), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", H)), NOW);
        assertEquals(Outcome.AMOUNT_MISMATCH, only(p));
        assertTrue(p.get(0).reportable());
    }
    @Test public void onePaisaDifferenceIsMismatch() {
        assertEquals(Outcome.AMOUNT_MISMATCH, only(LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "550.01", BK)), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", H)), NOW)));
    }
    @Test public void expiredSmsNeverMatches() {
        List<LocalMatcher.Proposal> p = LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "550", BK)), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", 24 * H)), NOW);
        assertEquals(Outcome.INELIGIBLE, only(p)); assertFalse(p.get(0).reportable());
        assertEquals(Outcome.MATCH, only(LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "550", BK)), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", 24 * H - 1)), NOW)));
    }
    @Test public void expiredRequestIgnored() {
        PendingRequest r = req(1, "DKS954YRG3", "550", BK); r.expiresAtMs = NOW;
        assertTrue(LocalMatcher.match(Collections.singletonList(r), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", H)), NOW).isEmpty());
    }
    @Test public void claimedOrHeldNeverReported() {
        LocalTxn t = txn(1, "DKS954YRG3", "550.00", H); t.claimed = true;
        assertFalse(LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "550", BK)), Collections.singletonList(t), NOW).get(0).reportable());
        LocalTxn h = txn(2, "DKS954YRG3", "550.00", H); h.hold = "amount_mismatch";
        assertFalse(LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "550", BK)), Collections.singletonList(h), NOW).get(0).reportable());
    }
    @Test public void wrongMerchantOrProviderIgnored() {
        assertTrue(LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "550", "01799999999")), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", H)), NOW).isEmpty());
        LocalTxn n = new LocalTxn(1, Provider.NAGAD, TxnType.NAGAD_MONEY_RECEIVED, "DKS954YRG3", "550.00", BK, NOW - H);
        assertTrue(LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "550", BK)), Collections.singletonList(n), NOW).isEmpty());
    }
    @Test public void ineligibleTypeNeverReported() {
        LocalTxn t = new LocalTxn(1, Provider.BKASH, TxnType.BKASH_OUTGOING, "DKS954YRG3", "550.00", BK, NOW - H);
        assertEquals(Outcome.INELIGIBLE, only(LocalMatcher.match(Collections.singletonList(req(1, "DKS954YRG3", "550", BK)), Collections.singletonList(t), NOW)));
    }
    @Test public void oneSmsWantedByTwoRequestsIsAmbiguous() {
        List<LocalMatcher.Proposal> p = LocalMatcher.match(Arrays.asList(req(1, "DKS954YRG3", "550", BK), req(2, "DKS954YRG3", "550", BK)), Collections.singletonList(txn(1, "DKS954YRG3", "550.00", H)), NOW);
        assertEquals(2, p.size());
        for (LocalMatcher.Proposal x : p) { assertEquals(Outcome.AMBIGUOUS, x.outcome); assertFalse(x.reportable()); }
    }
    @Test public void reconnectMatchesEachOrderIndependently() {
        List<PendingRequest> rs = Arrays.asList(req(1, "AAAAAAAAA1", "120", BK), req(2, "BBBBBBBBB2", "330", BK), req(3, "CCCCCCCCC3", "999", BK));
        List<LocalTxn> ts = new ArrayList<>(Arrays.asList(txn(1, "AAAAAAAAA1", "120.00", 3 * H), txn(2, "BBBBBBBBB2", "300.00", 2 * H), txn(3, "ZZZZZZZZZ9", "50.00", H)));
        List<LocalMatcher.Proposal> p = LocalMatcher.match(rs, ts, NOW);
        assertEquals(2, p.size());
        assertEquals(1, p.get(0).request.requestId); assertEquals(Outcome.MATCH, p.get(0).outcome);
        assertEquals(2, p.get(1).request.requestId); assertEquals(Outcome.AMOUNT_MISMATCH, p.get(1).outcome);
    }
}
