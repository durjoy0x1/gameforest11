package com.gameforest.core;

/** Result of parsing one SMS. {@link #ok} is true only for a complete, eligible incoming payment. */
public final class ParsedSms {
    public boolean ok;
    /** unknown_sender | unsupported_format | ineligible_type | incomplete | invalid_trx_id | bad_amount | bad_datetime | ambiguous_fields */
    public String error = "";
    public Provider provider;
    public TxnType type;
    public String trxId;
    public String amount;      // "1100.00"
    public String fee;         // may be null
    public String balance;     // may be null
    public String senderNumber = "";
    public String senderSuffix = "";
    public String reference = "";
    public String date = "";   // as printed in the SMS
    public String time = "";
    public String local;       // "yyyy-MM-dd HH:mm:ss" Bangladesh time
    public String utc;         // "yyyy-MM-dd HH:mm:ss" UTC
    public long utcMillis;

    public ParsedSms fail(String code) { this.ok = false; this.error = code; return this; }
}
