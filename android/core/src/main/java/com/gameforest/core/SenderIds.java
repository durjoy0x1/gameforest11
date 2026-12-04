package com.gameforest.core;

import java.util.HashMap;
import java.util.Locale;
import java.util.Map;

/**
 * Recognised SMS sender IDs (from the owner's real merchant phone):
 *   bKash 25274-bKash · Nagad 62423-NAGAD · Rocket 16216-Rocket
 * Android may report them as "25274-bKash", "25274 BKASH", "+62423-NAGAD", "bKash-25274"...
 * We compare only lowercase letters + digits. Everything else (personal SMS, OTPs from other
 * senders, bare "bKash" names, ordinary phone numbers) is ignored and never stored.
 */
public final class SenderIds {
    private static final Map<String, Provider> MAP = new HashMap<>();
    static {
        MAP.put("25274bkash", Provider.BKASH); MAP.put("bkash25274", Provider.BKASH);
        MAP.put("62423nagad", Provider.NAGAD); MAP.put("nagad62423", Provider.NAGAD);
        MAP.put("16216rocket", Provider.ROCKET); MAP.put("rocket16216", Provider.ROCKET);
    }
    /** Substrings used to pre-filter the SMS inbox query (exact check is done by {@link #provider}). */
    public static final String[] INBOX_LIKE = {"25274", "62423", "16216"};

    private SenderIds() {}

    public static String normalize(String sender) {
        if (sender == null) return "";
        return sender.toLowerCase(Locale.ROOT).replaceAll("[^a-z0-9]", "");
    }

    /** Provider for a recognised sender, or null. */
    public static Provider provider(String sender) {
        return MAP.get(normalize(sender));
    }
}
