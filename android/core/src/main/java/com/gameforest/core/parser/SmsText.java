package com.gameforest.core.parser;

import java.util.regex.Matcher;
import java.util.regex.Pattern;

/** Shared text helpers for the provider parsers. */
public final class SmsText {
    /** Amount token: digits (optionally grouped) with up to 2 decimals, or ".00". Never eats a sentence full stop. */
    public static final String MONEY = "((?:\\d(?:[\\d,]*\\d)?)?\\.\\d{1,2}(?!\\d)|\\d(?:[\\d,]*\\d)?(?![\\d.,]*\\d))";
    private static final Pattern URL = Pattern.compile("(?i)https?://\\S+|www\\.\\S+");
    private static final Pattern WS = Pattern.compile("[\\s\\u00A0\\u200B\\uFEFF]+");

    private SmsText() {}

    /** Remove promotional URLs and collapse all whitespace / line breaks to single spaces. */
    public static String normalize(String body) {
        if (body == null) return "";
        String b = URL.matcher(body).replaceAll(" ");
        return WS.matcher(b).replaceAll(" ").trim();
    }

    /** How often a field label appears (a label appearing twice means injected/ambiguous content). */
    public static int labelCount(String text, String label) {
        Matcher m = Pattern.compile("(?i)(?<![A-Za-z])" + Pattern.quote(label) + "\\s*:?").matcher(text);
        int n = 0;
        while (m.find()) n++;
        return n;
    }

    static String group(Matcher m, int i) {
        String g = m.group(i);
        return g == null ? "" : g;
    }

    static String nullIfEmpty(String s) { return s == null || s.isEmpty() ? null : s; }

    static String last11(String s) { return s.length() > 11 ? s.substring(s.length() - 11) : s; }
}
