package com.gameforest.core;

import com.gameforest.core.parser.SmsParser;

import org.junit.Test;

import java.io.InputStream;
import java.nio.charset.StandardCharsets;
import java.util.List;
import java.util.Map;

import static org.junit.Assert.*;

/** Parser tests against the owner's real sample SMS (shared with the PHP server tests). */
@SuppressWarnings("unchecked")
public class SmsParserTest {
    private static Map<String, Object> fx() throws Exception {
        try (InputStream in = SmsParserTest.class.getResourceAsStream("/sms_samples.json")) {
            return (Map<String, Object>) MiniJson.parse(new String(in.readAllBytes(), StandardCharsets.UTF_8));
        }
    }

    private static String field(ParsedSms r, String k) {
        switch (k) {
            case "provider": return r.provider == null ? null : r.provider.name();
            case "type": return r.type == null ? null : r.type.name();
            case "amount": return r.amount; case "fee": return r.fee; case "balance": return r.balance;
            case "trx_id": return r.trxId; case "sender_number": return r.senderNumber; case "sender_suffix": return r.senderSuffix;
            case "reference": return r.reference; case "date": return r.date; case "time": return r.time;
            case "local": return r.local; case "utc": return r.utc;
            default: throw new IllegalArgumentException(k);
        }
    }

    @Test public void realSamplesParseExactly() throws Exception {
        for (Object o : (List<Object>) fx().get("valid")) {
            Map<String, Object> c = (Map<String, Object>) o;
            ParsedSms r = SmsParser.parse((String) c.get("sender"), (String) c.get("body"));
            String name = (String) c.get("name");
            assertTrue(name + " ok (" + r.error + ")", r.ok);
            for (Map.Entry<String, Object> e : ((Map<String, Object>) c.get("expect")).entrySet()) {
                assertEquals(name + " " + e.getKey(), e.getValue(), field(r, e.getKey()));
            }
            assertNotEquals(name + " amount vs balance", r.amount, r.balance);
        }
    }

    @Test public void whitespaceLineBreakAndOptionalFieldVariants() throws Exception {
        for (Object o : (List<Object>) fx().get("variants")) {
            Map<String, Object> c = (Map<String, Object>) o;
            ParsedSms r = SmsParser.parse((String) c.get("sender"), (String) c.get("body"));
            assertTrue(c.get("name") + " ok (" + r.error + ")", r.ok);
            for (Map.Entry<String, Object> e : ((Map<String, Object>) c.get("expect")).entrySet()) {
                assertEquals(c.get("name") + " " + e.getKey(), e.getValue(), field(r, e.getKey()));
            }
        }
    }

    @Test public void incompleteInvalidAndUnsupportedAreNeverEligible() throws Exception {
        for (Object o : (List<Object>) fx().get("rejected")) {
            Map<String, Object> c = (Map<String, Object>) o;
            ParsedSms r = SmsParser.parse((String) c.get("sender"), (String) c.get("body"));
            assertFalse(c.get("name") + " must not be eligible", r.ok);
            assertEquals(c.get("name") + " error", c.get("error"), r.error);
        }
    }

    @Test public void senderIdNormalization() throws Exception {
        Map<String, Object> ids = (Map<String, Object>) fx().get("sender_ids");
        for (Object o : (List<Object>) ids.get("accept")) {
            List<Object> p = (List<Object>) o;
            assertEquals("accept " + p.get(0), p.get(1), SenderIds.provider((String) p.get(0)) == null ? null : SenderIds.provider((String) p.get(0)).name());
        }
        for (Object o : (List<Object>) ids.get("reject")) assertNull("reject " + o, SenderIds.provider((String) o));
    }

    @Test public void duplicateSmsHasSameIdentity() throws Exception {
        String body = (String) ((Map<String, Object>) ((List<Object>) fx().get("valid")).get(2)).get("body");
        ParsedSms a = SmsParser.parse("25274-bKash", body), b = SmsParser.parse("25274 BKASH", "  " + body + "\n");
        assertEquals(a.provider, b.provider); assertEquals(a.trxId, b.trxId); assertEquals(a.amount, b.amount); assertEquals(a.utcMillis, b.utcMillis);
    }

    @Test public void promotionalUrlDigitsIgnored() {
        ParsedSms r = SmsParser.parse("16216-Rocket", "Cash-In from A/C: ***138 Tk1,100.00 Fee: Tk.00, Your A/C Balance: Tk2,692.49.TxnId:7195220612 Date:24-NOV-26 07:30:16 pm. Download https://bit.ly/999999999999");
        assertTrue(r.ok); assertEquals("7195220612", r.trxId); assertEquals("1100.00", r.amount);
    }

    @Test public void money() {
        assertEquals(Long.valueOf(110000), Money.paisa("1,100.00"));
        assertEquals(Long.valueOf(0), Money.paisa(".00"));
        assertEquals(Long.valueOf(10000000), Money.paisa("1,00,000.00"));
        assertNull(Money.paisa("5,50"));
        assertNull(Money.paisa("abc"));
        assertTrue(Money.exactlyEqual("550", "550.00"));
        assertFalse(Money.exactlyEqual("550.01", "550.00"));
    }
}
