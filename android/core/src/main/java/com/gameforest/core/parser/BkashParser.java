package com.gameforest.core.parser;

import com.gameforest.core.ParsedSms;
import com.gameforest.core.TxnType;

import java.util.Locale;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

import static com.gameforest.core.parser.SmsText.MONEY;

/**
 * bKash (sender 25274-bKash). Formats from the owner's samples only:
 *  "You have received payment Tk 550.00 from XXXXXXXX381. Fee Tk 0.00. Balance Tk 8,695.91. TrxID DKS954YRG3 at 28/11/2026 22:37"
 *  "Cash In Tk 260.00 from 01962778813 successful. Fee Tk 0.00. Balance Tk 479.55. TrxID DKS24G8KKO at 28/11/2026 15:45. Download App: …"
 */
final class BkashParser implements ProviderParser {
    private static final String TAIL = "(?:Fee\\s*Tk\\s*" + MONEY + "\\s*\\.\\s*)?(?:Balance\\s*Tk\\s*" + MONEY + "\\s*\\.\\s*)?"
            + "TrxID\\s*([A-Za-z0-9]+)\\s+at\\s+(\\d{2}/\\d{2}/\\d{4})\\s+(\\d{2}:\\d{2})(?:[\\s.].*)?$";
    private static final Pattern MERCHANT = Pattern.compile("(?i)^You have received payment\\s*Tk\\s*" + MONEY + "\\s+from\\s+([Xx*]*(\\d{2,6}))\\s*\\.\\s*" + TAIL);
    private static final Pattern CASH_IN = Pattern.compile("(?i)^Cash In\\s*Tk\\s*" + MONEY + "\\s+from\\s+((?:\\+?88)?01\\d{9})\\s+successful\\s*\\.\\s*" + TAIL);
    private static final Pattern KNOWN_START = Pattern.compile("(?i)^(?:You have received payment|Cash In)\\b");
    private static final Pattern OUTGOING = Pattern.compile("(?i)^(?:Cash Out|You have sent|Send Money|Payment (?:of )?Tk|You have paid|Bill payment|Mobile recharge|Recharge)");

    @Override
    public ParsedSms parse(String t, ParsedSms r) {
        if (SmsText.labelCount(t, "TrxID") > 1) return r.fail("ambiguous_fields");
        Matcher m = MERCHANT.matcher(t);
        if (m.find()) {
            r.type = TxnType.BKASH_MERCHANT_PAYMENT;
            r.amount = m.group(1);
            r.senderSuffix = m.group(3);
            r.fee = SmsText.nullIfEmpty(m.group(4));
            r.balance = SmsText.nullIfEmpty(m.group(5));
            r.trxId = m.group(6).toUpperCase(Locale.ROOT);
            r.date = m.group(7);
            r.time = m.group(8);
            return r;
        }
        m = CASH_IN.matcher(t);
        if (m.find()) {
            r.type = TxnType.BKASH_CASH_IN;
            r.amount = m.group(1);
            r.senderNumber = SmsText.last11(m.group(2));
            r.fee = SmsText.nullIfEmpty(m.group(3));
            r.balance = SmsText.nullIfEmpty(m.group(4));
            r.trxId = m.group(5).toUpperCase(Locale.ROOT);
            r.date = m.group(6);
            r.time = m.group(7);
            return r;
        }
        if (KNOWN_START.matcher(t).find()) return r.fail("incomplete");
        if (OUTGOING.matcher(t).find()) { r.type = TxnType.BKASH_OUTGOING; return r.fail("ineligible_type"); }
        return r.fail("unsupported_format");
    }
}
