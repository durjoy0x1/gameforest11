package com.gameforest.core.parser;

import com.gameforest.core.ParsedSms;
import com.gameforest.core.TxnType;

import java.util.Locale;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

import static com.gameforest.core.parser.SmsText.MONEY;

/**
 * Nagad (sender 62423-NAGAD). Format from the owner's sample only:
 *  Money Received. / Amount: Tk 80.00 / Sender: 01604777696 / Ref: ass / TxnID: 75LD3SI9 / Balance: Tk 600.34 / 29/06/2026 21:41
 * Sender, Ref and Balance are optional. "Ref" is free text typed by the payer, so any label that
 * appears twice (an injection attempt) makes the SMS ambiguous -> manual review.
 */
final class NagadParser implements ProviderParser {
    private static final String REF = "((?:(?!(?:Amount|Sender|Ref|TxnID|Balance)\\s*:).){0,120}?)";
    private static final Pattern FULL = Pattern.compile("(?i)^Money Received\\.?\\s*Amount:\\s*Tk\\s*" + MONEY + "\\s*(?:Sender:\\s*((?:\\+?88)?01\\d{9})\\s*)?(?:Ref:\\s*" + REF + "\\s*)?"
            + "TxnID:\\s*([A-Za-z0-9]+)\\s*(?:Balance:\\s*Tk\\s*" + MONEY + "\\s*)?(\\d{2}/\\d{2}/\\d{4})\\s+(\\d{2}:\\d{2})(?:\\s.*)?$");
    private static final Pattern START = Pattern.compile("(?i)^Money Received\\b");
    private static final Pattern OUTGOING = Pattern.compile("(?i)^(?:Money Sent|Cash Out|Send Money|Payment|Bill Pay|Mobile Recharge|Recharge)");
    private static final String[] LABELS = {"Amount:", "Sender:", "Ref:", "TxnID:", "Balance:"};

    @Override
    public ParsedSms parse(String t, ParsedSms r) {
        if (!START.matcher(t).find()) {
            if (OUTGOING.matcher(t).find()) { r.type = TxnType.NAGAD_OUTGOING; return r.fail("ineligible_type"); }
            return r.fail("unsupported_format");
        }
        for (String l : LABELS) if (SmsText.labelCount(t, l) > 1) return r.fail("ambiguous_fields");
        Matcher m = FULL.matcher(t);
        if (!m.find()) return r.fail("incomplete");
        r.type = TxnType.NAGAD_MONEY_RECEIVED;
        r.amount = m.group(1);
        r.senderNumber = m.group(2) == null ? "" : SmsText.last11(m.group(2));
        r.reference = SmsText.group(m, 3).trim();
        r.trxId = m.group(4).toUpperCase(Locale.ROOT);
        r.balance = SmsText.nullIfEmpty(m.group(5));
        r.fee = null;
        r.date = m.group(6);
        r.time = m.group(7);
        return r;
    }
}
