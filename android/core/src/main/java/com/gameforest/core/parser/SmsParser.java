package com.gameforest.core.parser;

import com.gameforest.core.Money;
import com.gameforest.core.ParsedSms;
import com.gameforest.core.Provider;
import com.gameforest.core.SenderIds;

import java.time.LocalDateTime;
import java.time.ZoneId;
import java.time.ZoneOffset;
import java.time.ZonedDateTime;
import java.time.format.DateTimeFormatter;
import java.util.Arrays;
import java.util.List;
import java.util.Locale;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * Entry point: identify the provider by sender ID, parse with that provider's module, then
 * validate every field needed for automatic verification (Transaction ID, amount, provider,
 * timestamp). Mirrors app/smsparse.php on the server; both are tested with the same fixtures.
 */
public final class SmsParser {
    public static final ZoneId LOCAL_TZ = ZoneId.of("Asia/Dhaka");
    private static final List<String> MONTHS = Arrays.asList("JAN", "FEB", "MAR", "APR", "MAY", "JUN", "JUL", "AUG", "SEP", "OCT", "NOV", "DEC");
    private static final DateTimeFormatter OUT = DateTimeFormatter.ofPattern("yyyy-MM-dd HH:mm:ss", Locale.ROOT);
    private static final Pattern R_DATE = Pattern.compile("^(\\d{2})-([A-Za-z]{3})-(\\d{2})$");
    private static final Pattern R_TIME = Pattern.compile("^(\\d{1,2}):(\\d{2}):(\\d{2})\\s*([AaPp])[Mm]$");
    private static final Pattern D_DATE = Pattern.compile("^(\\d{2})/(\\d{2})/(\\d{4})$");
    private static final Pattern D_TIME = Pattern.compile("^(\\d{2}):(\\d{2})$");

    private SmsParser() {}

    public static ParsedSms parse(String sender, String body) {
        ParsedSms r = new ParsedSms();
        Provider p = SenderIds.provider(sender);
        if (p == null) return r.fail("unknown_sender");
        r.provider = p;
        String t = SmsText.normalize(body);
        if (t.isEmpty() || t.length() > 1000) return r.fail("unsupported_format");
        ProviderParser pp = p == Provider.BKASH ? new BkashParser() : p == Provider.NAGAD ? new NagadParser() : new RocketParser();
        pp.parse(t, r);
        if (!r.error.isEmpty()) return r;
        if (!trxValid(p, r.trxId)) return r.fail("invalid_trx_id");
        String amt = Money.normalize(r.amount);
        if (amt == null || Money.paisa(amt) <= 0) return r.fail("bad_amount");
        r.amount = amt;
        if (r.fee != null) { r.fee = Money.normalize(r.fee); if (r.fee == null) return r.fail("bad_amount"); }
        if (r.balance != null) { r.balance = Money.normalize(r.balance); if (r.balance == null) return r.fail("bad_amount"); }
        LocalDateTime ldt = localDateTime(p, r.date, r.time);
        if (ldt == null) return r.fail("bad_datetime");
        r.local = ldt.format(OUT);
        ZonedDateTime utc = ldt.atZone(LOCAL_TZ).withZoneSameInstant(ZoneOffset.UTC);
        r.utc = utc.format(OUT);
        r.utcMillis = utc.toInstant().toEpochMilli();
        r.ok = r.type != null && r.type.eligible;
        if (!r.ok) r.error = "ineligible_type";
        return r;
    }

    public static boolean trxValid(Provider p, String trx) {
        if (trx == null) return false;
        switch (p) {
            case BKASH: return trx.matches("^[A-Z0-9]{10}$");
            case NAGAD: return trx.matches("^[A-Z0-9]{6,12}$");
            case ROCKET: return trx.matches("^\\d{8,14}$");
            default: return false;
        }
    }

    static LocalDateTime localDateTime(Provider p, String date, String time) {
        int day, month, year, hh, mi, ss;
        if (p == Provider.ROCKET) {
            Matcher d = R_DATE.matcher(date), h = R_TIME.matcher(time);
            if (!d.matches() || !h.matches()) return null;
            int mon = MONTHS.indexOf(d.group(2).toUpperCase(Locale.ROOT));
            if (mon < 0) return null;
            day = Integer.parseInt(d.group(1)); month = mon + 1; year = 2000 + Integer.parseInt(d.group(3));
            hh = Integer.parseInt(h.group(1)); mi = Integer.parseInt(h.group(2)); ss = Integer.parseInt(h.group(3));
            if (hh < 1 || hh > 12) return null;
            hh = hh % 12 + (h.group(4).equalsIgnoreCase("p") ? 12 : 0);
        } else {
            Matcher d = D_DATE.matcher(date), h = D_TIME.matcher(time);
            if (!d.matches() || !h.matches()) return null;
            day = Integer.parseInt(d.group(1)); month = Integer.parseInt(d.group(2)); year = Integer.parseInt(d.group(3));
            hh = Integer.parseInt(h.group(1)); mi = Integer.parseInt(h.group(2)); ss = 0;
        }
        if (year < 2020 || hh > 23 || mi > 59 || ss > 59) return null;
        try {
            return LocalDateTime.of(year, month, day, hh, mi, ss);
        } catch (java.time.DateTimeException e) {
            return null;   // e.g. 31/02
        }
    }
}
