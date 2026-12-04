package com.gameforest.core;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.regex.Pattern;

/** Exact money handling. Amounts are strings like "1100.00"; comparisons are in integer paisa. Never floating point. */
public final class Money {
    // plain digits, western grouping (1,100.00) or Bangladeshi lakh grouping (1,00,000.00)
    private static final Pattern VALID = Pattern.compile("^(?:\\d{1,3}(?:,\\d{3})+|\\d{1,2}(?:,\\d{2})*,\\d{3}|\\d+)?(?:\\.\\d{1,2})?$");

    private Money() {}

    /** "1,100.00" / ".00" / "1,00,000.00" -> "1100.00"; null if malformed. */
    public static String normalize(String s) {
        if (s == null) return null;
        s = s.trim();
        if (s.isEmpty() || !VALID.matcher(s).matches() || !s.matches(".*\\d.*")) return null;
        s = s.replace(",", "");
        if (s.startsWith(".")) s = "0" + s;
        return new BigDecimal(s).setScale(2, RoundingMode.UNNECESSARY).toPlainString();
    }

    /** Amount in paisa, or null if malformed. */
    public static Long paisa(String s) {
        String n = normalize(s);
        if (n == null) return null;
        return new BigDecimal(n).movePointRight(2).longValueExact();
    }

    public static boolean exactlyEqual(String a, String b) {
        Long x = paisa(a), y = paisa(b);
        return x != null && x.equals(y);
    }
}
