package com.gameforest.core.parser;

import com.gameforest.core.ParsedSms;
import com.gameforest.core.TxnType;

import java.util.regex.Matcher;
import java.util.regex.Pattern;

import static com.gameforest.core.parser.SmsText.MONEY;

/**
 * Rocket (sender 16216-Rocket). Format from the owner's sample only:
 *  "Cash-In from A/C: ***138 Tk1,100.00 Fee: Tk.00, Your A/C Balance: Tk2,692.49.TxnId:7195220612 Date:24-NOV-26 07:30:16 pm. Download …"
 */
final class RocketParser implements ProviderParser {
    private static final Pattern FULL = Pattern.compile("(?i)^Cash[- ]?In from A/C:\\s*\\*+(\\d{2,6})\\s+Tk\\s*" + MONEY + "\\s*,?\\s*(?:Fee:\\s*Tk\\s*" + MONEY + "\\s*,?\\s*)?"
            + "(?:Your A/C Balance:\\s*Tk\\s*" + MONEY + "\\s*\\.?\\s*)?TxnId:\\s*(\\d+)\\s*Date:\\s*(\\d{2}-[A-Za-z]{3}-\\d{2})\\s+(\\d{1,2}:\\d{2}:\\d{2}\\s*[AaPp][Mm])(?:[\\s.].*)?$");
    private static final Pattern START = Pattern.compile("(?i)^Cash[- ]?In\\b");
    private static final Pattern OUTGOING = Pattern.compile("(?i)^(?:Cash[- ]?Out|Send Money|Fund Transfer|Payment|Bill Pay|Recharge)");

    @Override
    public ParsedSms parse(String t, ParsedSms r) {
        if (!START.matcher(t).find()) {
            if (OUTGOING.matcher(t).find()) { r.type = TxnType.ROCKET_OUTGOING; return r.fail("ineligible_type"); }
            return r.fail("unsupported_format");
        }
        if (SmsText.labelCount(t, "TxnId") > 1) return r.fail("ambiguous_fields");
        Matcher m = FULL.matcher(t);
        if (!m.find()) return r.fail("incomplete");
        r.type = TxnType.ROCKET_CASH_IN;
        r.senderSuffix = m.group(1);
        r.amount = m.group(2);
        r.fee = SmsText.nullIfEmpty(m.group(3));
        r.balance = SmsText.nullIfEmpty(m.group(4));
        r.trxId = m.group(5);
        r.date = m.group(6);
        r.time = m.group(7);
        return r;
    }
}
