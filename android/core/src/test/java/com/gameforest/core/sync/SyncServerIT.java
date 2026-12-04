package com.gameforest.core.sync;

import com.gameforest.core.json.Json;

import org.junit.Assume;
import org.junit.BeforeClass;
import org.junit.FixMethodOrder;
import org.junit.Test;
import org.junit.runners.MethodSorters;

import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.time.Instant;
import java.time.ZoneId;
import java.time.format.DateTimeFormatter;
import java.util.ArrayList;
import java.util.List;
import java.util.Map;

import static org.junit.Assert.*;

/**
 * End-to-end: the phone's real sync code (SyncEngine + signed DeviceApi + HttpTransport) against the real
 * PHP server (tests/e2e/serve.sh). Run with:  GF_IT_SITE=<site dir> GF_IT_URL=<http://127.0.0.1:port>
 * Skipped automatically when those variables are not set.
 */
@FixMethodOrder(MethodSorters.NAME_ASCENDING)
public class SyncServerIT {
    static String site, url, helper;
    static MemoryConfig cfgA, cfgB;
    static MemoryStore storeA = new MemoryStore(), storeB = new MemoryStore();
    static final SyncEngine.PhoneInfo INFO = new SyncEngine.PhoneInfo();
    static String pidMatch, pidMismatch, pidWaiting, pidTamper, pidRetry, pidOld;
    static long tMatch;

    // ---- helpers -----------------------------------------------------------------------------
    static Object php(String... args) throws Exception {
        List<String> cmd = new ArrayList<>(); cmd.add("php"); cmd.add(helper); cmd.add(site);
        for (String a : args) cmd.add(a);
        Process p = new ProcessBuilder(cmd).redirectErrorStream(true).start();
        String out = new String(p.getInputStream().readAllBytes(), StandardCharsets.UTF_8).trim();
        p.waitFor();
        String last = out.substring(out.lastIndexOf('\n') + 1);
        return Json.parse(last);
    }
    @SuppressWarnings("unchecked") static List<Object> q(String sql, String... params) throws Exception {
        String[] a = new String[params.length + 2]; a[0] = "q"; a[1] = sql; System.arraycopy(params, 0, a, 2, params.length);
        return (List<Object>) php(a);
    }
    static String one(String sql, String... params) throws Exception {
        List<Object> r = q(sql, params);
        if (r.isEmpty()) return null;
        Object v = Json.asObj(r.get(0)).values().iterator().next();
        return v == null ? null : String.valueOf(v);
    }
    static String orderStatus(String pid) throws Exception { return one("SELECT status FROM orders WHERE public_id=?", pid); }
    static String order(String total, String trx) throws Exception { return Json.str(Json.asObj(php("order", total, trx)), "pid"); }

    static String dhaka(long ms) { return DateTimeFormatter.ofPattern("dd/MM/yyyy HH:mm").format(Instant.ofEpochMilli(ms).atZone(ZoneId.of("Asia/Dhaka"))); }
    static String bkash(String trx, String amount, long ms) { return "You have received payment Tk " + amount + " from XXXXXXXX381. Fee Tk 0.00. Balance Tk 8,695.91. TrxID " + trx + " at " + dhaka(ms); }
    static String nagad(String trx, String amount, long ms) { return "Money Received.\nAmount: Tk " + amount + "\nSender: 01604777696\nRef: ass\nTxnID: " + trx + "\nBalance: Tk 600.34\n" + dhaka(ms); }
    static long now() { return System.currentTimeMillis(); }

    static DeviceApi api(Config c) { return new DeviceApi(c, new HttpTransport()); }
    static SyncEngine.Report sync(Store s, Config c) throws IOException { return SyncEngine.run(s, c, api(c), INFO, now()); }

    /** Transport that is "offline", or fails only on chosen paths (simulates a connection dropping mid-sync). */
    static final class Flaky implements Transport {
        final Transport real = new HttpTransport();
        boolean offline; String failPath; int failures;
        @Override public Response send(String m, String u, Map<String, String> h, byte[] b) throws IOException {
            if (offline || (failPath != null && u.endsWith(failPath) && failures-- > 0)) throw new java.net.ConnectException("network unreachable (simulated)");
            return real.send(m, u, h, b);
        }
    }

    @BeforeClass public static void setUp() throws Exception {
        site = System.getenv("GF_IT_SITE"); url = System.getenv("GF_IT_URL");
        Assume.assumeTrue("GF_IT_SITE / GF_IT_URL not set: integration test skipped", site != null && url != null);
        helper = site + "/tests/e2e/it_helper.php";
        List<Object> devs = new ArrayList<>((List<?>) php("setup"));
        Map<String, Object> a = Json.asObj(devs.get(0)), b = Json.asObj(devs.get(1));
        cfgA = new MemoryConfig(url, Json.str(a, "uid"), Json.str(a, "secret"));
        cfgB = new MemoryConfig(url, Json.str(b, "uid"), Json.str(b, "secret"));
        INFO.appVersion = "it"; INFO.smsPermission = true; INFO.batteryExempt = true;
    }

    // ---- scenarios (run in name order) --------------------------------------------------------
    @Test public void t01_offlineReceiptNothingLost() throws Exception {
        // customers submit Transaction IDs while the phone is offline
        pidMatch = order("550", "ITMATCH001");
        pidMismatch = order("560", "ITMISMA001");
        pidWaiting = order("999", "ITNOSMS001");
        long t = now() - 60_000;
        tMatch = t;
        SmsIntake.ingest(storeA, "25274-bKash", bkash("ITMATCH001", "550.00", t), t, now());
        SmsIntake.ingest(storeA, "25274-bKash", bkash("ITMATCH001", "550.00", t), t, now());            // same SMS delivered twice
        SmsIntake.ingest(storeA, "25274 BKASH", bkash("ITMISMA001", "550.00", t), t, now());
        SmsIntake.ingest(storeA, "62423-NAGAD", nagad("ITNAGAD1", "80.00", t), t, now());
        SmsIntake.ingest(storeA, "25274-bKash", "Get 10% cashback on your next payment! Visit https://bka.sh/offer", t, now());
        assertEquals(-1, SmsIntake.ingest(storeA, "01712345678", bkash("SPOOF00001", "550.00", t), t, now()));   // personal number: never stored
        assertEquals("duplicate SMS stored once", 4, storeA.size());
        Flaky off = new Flaky(); off.offline = true;
        try { SyncEngine.run(storeA, cfgA, new DeviceApi(cfgA, off), INFO, now()); fail("offline sync must fail"); } catch (IOException expected) { }
        assertEquals("all 3 payments still queued", 3, storeA.count(StoredSms.UP_PENDING));
        assertEquals("unsupported SMS kept", 1, storeA.count(StoredSms.UP_REVIEW_PENDING));
        assertTrue(storeA.get(SyncEngine.K_LAST_ERROR).contains("unreachable"));
        for (String pid : new String[]{pidMatch, pidMismatch, pidWaiting}) assertEquals("no confirmation while phone is offline", "verification_pending", orderStatus(pid));
    }

    @Test public void t02_reconnectMatchesEachOrderIndependently() throws Exception {
        SyncEngine.Report r = sync(storeA, cfgA);
        assertEquals(3, r.uploaded);
        assertEquals(1, r.confirmed);
        assertEquals(1, r.mismatched);
        assertEquals("exact match confirmed by the server", "confirmed", orderStatus(pidMatch));
        assertEquals("amount mismatch not paid", "awaiting_payment", orderStatus(pidMismatch));
        assertEquals("FAILED_AMOUNT_MISMATCH", one("SELECT r.status FROM payment_verifications r JOIN orders o ON o.id=r.order_id WHERE o.public_id=?", pidMismatch));
        assertEquals("no SMS -> still pending (reconnect approves nothing)", "verification_pending", orderStatus(pidWaiting));
        StoredSms m = storeA.find("ITMATCH001");
        assertEquals(StoredSms.CONFIRMED, m.state);
        assertEquals(pidMatch, m.orderId);
        assertEquals(StoredSms.MISMATCH, storeA.find("ITMISMA001").state);
        assertEquals(StoredSms.NEW, storeA.find("ITNAGAD1").state);
        assertEquals("unsupported SMS reached the admin inbox", "1", one("SELECT COUNT(*) FROM sms_review_inbox"));
        assertNotNull("server recorded a complete sync", one("SELECT last_ok_sync_at FROM android_devices WHERE device_uid=?", cfgA.id));
        assertEquals("1", one("SELECT sms_permission FROM android_devices WHERE device_uid=?", cfgA.id));
        assertEquals("", storeA.get(SyncEngine.K_LAST_ERROR));
    }

    @Test public void t03_repeatedSyncIsIdempotent() throws Exception {
        String txns = one("SELECT COUNT(*) FROM sms_transactions"), pays = one("SELECT COUNT(*) FROM payments");
        SyncEngine.Report r = sync(storeA, cfgA);
        assertEquals(0, r.uploaded);
        assertEquals(txns, one("SELECT COUNT(*) FROM sms_transactions"));
        assertEquals("no second payment", pays, one("SELECT COUNT(*) FROM payments"));
    }

    @Test public void t04_secondPhoneSameSmsIsOneTransaction() throws Exception {
        // the same SMS (identical text) also arrives on phone B, a few seconds later
        SmsIntake.ingest(storeB, "25274-bKash", bkash("ITMATCH001", "550.00", tMatch), tMatch + 5_000, now());
        sync(storeB, cfgB);
        assertEquals("1", one("SELECT COUNT(*) FROM sms_transactions WHERE trx_id='ITMATCH001'"));
        assertEquals("2", one("SELECT seen_count FROM sms_transactions WHERE trx_id='ITMATCH001'"));
        assertEquals("phone B learns the order is confirmed", StoredSms.CONFIRMED, storeB.find("ITMATCH001").state);
        assertEquals("1", one("SELECT COUNT(*) FROM payments p JOIN orders o ON o.id=p.order_id WHERE o.public_id=?", pidMatch));
    }

    @Test public void t05_serverNeverTrustsPhoneParsedFields() throws Exception {
        pidTamper = order("5500", "ITTAMP0001");
        long t = now() - 30_000;
        long id = SmsIntake.ingest(storeA, "25274-bKash", bkash("ITTAMP0001", "550.00", t), t, now());
        storeA.rows.get(id).amount = "5500.00";       // a buggy / tampered phone changes the parsed amount
        sync(storeA, cfgA);
        assertEquals("rejected by the server", StoredSms.UP_REJECTED, storeA.byId(id).uploadState);
        assertEquals("field_disagreement:amount", storeA.byId(id).lastError);
        assertEquals("kept on the phone for review", StoredSms.REVIEW, storeA.byId(id).state);
        assertEquals("0", one("SELECT COUNT(*) FROM sms_transactions WHERE trx_id='ITTAMP0001'"));
        assertEquals("never confirmed", "verification_pending", orderStatus(pidTamper));
    }

    @Test public void t06_failedSyncRetriesSafely() throws Exception {
        pidRetry = order("120", "ITRETRY001");
        long t = now() - 30_000;
        SmsIntake.ingest(storeA, "25274-bKash", bkash("ITRETRY001", "120.00", t), t, now());
        Flaky f = new Flaky(); f.failPath = "/api/device/match"; f.failures = 1;     // connection drops right at the match report
        try { SyncEngine.run(storeA, cfgA, new DeviceApi(cfgA, f), INFO, now()); fail("expected failure"); } catch (IOException expected) { }
        assertEquals("SMS uploaded before the failure", "1", one("SELECT COUNT(*) FROM sms_transactions WHERE trx_id='ITRETRY001'"));
        assertEquals("not confirmed yet", "verification_pending", orderStatus(pidRetry));
        assertEquals("report still queued", 1, storeA.reports().size());
        assertTrue("server sees the phone's error on the next heartbeat", storeA.get(SyncEngine.K_LAST_ERROR).length() > 0);
        sync(storeA, cfgA);
        assertEquals("retry confirms", "confirmed", orderStatus(pidRetry));
        assertEquals("exactly one payment", "1", one("SELECT COUNT(*) FROM payments p JOIN orders o ON o.id=p.order_id WHERE o.public_id=?", pidRetry));
        assertEquals(0, storeA.reports().size());
        assertTrue("phone error was reported to the server", one("SELECT last_error_at FROM android_devices WHERE device_uid=?", cfgA.id) != null);
    }

    @Test public void t07_replayedRequestRefused() throws Exception {
        DeviceApi api = api(cfgA);
        long ts = now() / 1000;
        api.send("POST", "/api/device/heartbeat", Json.map("app_version", "it"), "fixednonce000000000000000001", ts);
        try { api.send("POST", "/api/device/heartbeat", Json.map("app_version", "it"), "fixednonce000000000000000001", ts); fail("replay accepted"); }
        catch (DeviceApi.ApiException e) { assertEquals(409, e.code); assertEquals("replayed_nonce", e.error); }
        try { new DeviceApi(new MemoryConfig(url, cfgA.id, "wrong-secret"), new HttpTransport()).post("/api/device/heartbeat", Json.map()); fail(); }
        catch (DeviceApi.ApiException e) { assertEquals(401, e.code); assertTrue(e.isAuth()); }
    }

    @Test public void t08_phoneClockWrongIsCorrected() throws Exception {
        cfgA.setClockOffsetSec(-3600);                // phone clock one hour behind
        sync(storeA, cfgA);
        assertTrue("offset adopted from server", Math.abs(cfgA.clockOffsetSec()) < 60);
    }

    @Test public void t09_smsOlderThan24hNeverMatched() throws Exception {
        pidOld = order("550", "ITOLD00001");
        long t = now() - 25L * 3600_000;
        SmsIntake.ingest(storeA, "25274-bKash", bkash("ITOLD00001", "550.00", t), t, now());
        assertEquals(StoredSms.EXPIRED, storeA.find("ITOLD00001").state);
        sync(storeA, cfgA);
        assertEquals("expired", one("SELECT status FROM sms_transactions WHERE trx_id='ITOLD00001'"));
        assertEquals("not confirmed", "verification_pending", orderStatus(pidOld));
    }

    @Test public void t10_removedPhoneIsLockedOut() throws Exception {
        php("remove", cfgB.id);
        long t = now() - 10_000;
        SmsIntake.ingest(storeB, "25274-bKash", bkash("ITAFTERRM1", "10.00", t), t, now());
        try { sync(storeB, cfgB); fail("removed phone must be refused"); }
        catch (DeviceApi.ApiException e) { assertEquals(403, e.code); assertEquals("device_removed", e.error); assertTrue(e.getMessage().contains("removed")); }
        assertEquals("SMS still on the phone", StoredSms.UP_PENDING, storeB.find("ITAFTERRM1").uploadState);
        assertEquals("0", one("SELECT COUNT(*) FROM sms_transactions WHERE trx_id='ITAFTERRM1'"));
    }
}
