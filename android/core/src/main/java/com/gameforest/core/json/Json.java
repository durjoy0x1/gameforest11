package com.gameforest.core.json;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

/**
 * Small, dependency-free JSON reader/writer (objects -> Map, arrays -> List, numbers -> Long/Double).
 * Used by the sync code so the exact same code runs on Android and in JVM tests.
 */
public final class Json {
    private final String s;
    private int i;

    private Json(String s) { this.s = s; }

    public static Object parse(String text) {
        Json j = new Json(text);
        Object v = j.value();
        j.ws();
        if (j.i != j.s.length()) throw new IllegalArgumentException("trailing data at " + j.i);
        return v;
    }

    @SuppressWarnings("unchecked")
    public static Map<String, Object> parseObject(String text) {
        Object o = parse(text);
        if (!(o instanceof Map)) throw new IllegalArgumentException("not a JSON object");
        return (Map<String, Object>) o;
    }

    public static String stringify(Object v) {
        StringBuilder b = new StringBuilder();
        write(b, v);
        return b.toString();
    }

    // ---- typed accessors ----------------------------------------------------------------
    public static String str(Map<String, Object> m, String k) { Object v = m == null ? null : m.get(k); return v == null ? null : String.valueOf(v); }
    public static String str(Map<String, Object> m, String k, String def) { String v = str(m, k); return v == null ? def : v; }
    public static long lng(Map<String, Object> m, String k, long def) {
        Object v = m == null ? null : m.get(k);
        if (v instanceof Number) return ((Number) v).longValue();
        try { return v == null ? def : Long.parseLong(String.valueOf(v)); } catch (NumberFormatException e) { return def; }
    }
    public static boolean bool(Map<String, Object> m, String k) { Object v = m == null ? null : m.get(k); return Boolean.TRUE.equals(v); }
    @SuppressWarnings("unchecked") public static Map<String, Object> obj(Map<String, Object> m, String k) { Object v = m == null ? null : m.get(k); return v instanceof Map ? (Map<String, Object>) v : null; }
    @SuppressWarnings("unchecked") public static List<Object> arr(Map<String, Object> m, String k) { Object v = m == null ? null : m.get(k); return v instanceof List ? (List<Object>) v : new ArrayList<>(); }
    @SuppressWarnings("unchecked") public static Map<String, Object> asObj(Object v) { return v instanceof Map ? (Map<String, Object>) v : null; }

    public static Map<String, Object> map(Object... kv) {
        Map<String, Object> m = new LinkedHashMap<>();
        for (int k = 0; k + 1 < kv.length; k += 2) m.put(String.valueOf(kv[k]), kv[k + 1]);
        return m;
    }

    // ---- writer ---------------------------------------------------------------------------
    private static void write(StringBuilder b, Object v) {
        if (v == null) { b.append("null"); return; }
        if (v instanceof String) { quote(b, (String) v); return; }
        if (v instanceof Boolean || v instanceof Integer || v instanceof Long) { b.append(v); return; }
        if (v instanceof Number) { b.append(((Number) v).toString()); return; }
        if (v instanceof Map) {
            b.append('{'); boolean first = true;
            for (Map.Entry<?, ?> e : ((Map<?, ?>) v).entrySet()) {
                if (!first) b.append(','); first = false;
                quote(b, String.valueOf(e.getKey())); b.append(':'); write(b, e.getValue());
            }
            b.append('}'); return;
        }
        if (v instanceof Iterable) {
            b.append('['); boolean first = true;
            for (Object o : (Iterable<?>) v) { if (!first) b.append(','); first = false; write(b, o); }
            b.append(']'); return;
        }
        quote(b, String.valueOf(v));
    }

    private static void quote(StringBuilder b, String s) {
        b.append('"');
        for (int k = 0; k < s.length(); k++) {
            char c = s.charAt(k);
            switch (c) {
                case '"': b.append("\\\""); break;
                case '\\': b.append("\\\\"); break;
                case '\n': b.append("\\n"); break;
                case '\r': b.append("\\r"); break;
                case '\t': b.append("\\t"); break;
                default:
                    if (c < 0x20) b.append(String.format("\\u%04x", (int) c)); else b.append(c);
            }
        }
        b.append('"');
    }

    // ---- reader ---------------------------------------------------------------------------
    private void ws() { while (i < s.length() && Character.isWhitespace(s.charAt(i))) i++; }

    private char next() {
        if (i >= s.length()) throw new IllegalArgumentException("unexpected end of JSON");
        return s.charAt(i++);
    }

    private Object value() {
        ws();
        if (i >= s.length()) throw new IllegalArgumentException("unexpected end of JSON");
        char c = s.charAt(i);
        if (c == '{') {
            i++; Map<String, Object> m = new LinkedHashMap<>(); ws();
            if (s.charAt(i) == '}') { i++; return m; }
            while (true) {
                ws(); if (s.charAt(i) != '"') throw new IllegalArgumentException("key expected at " + i);
                String k = str(); ws(); if (next() != ':') throw new IllegalArgumentException("':' expected at " + i);
                m.put(k, value()); ws();
                char d = next(); if (d == '}') return m; if (d != ',') throw new IllegalArgumentException("',' expected at " + i);
            }
        }
        if (c == '[') {
            i++; List<Object> l = new ArrayList<>(); ws();
            if (s.charAt(i) == ']') { i++; return l; }
            while (true) {
                l.add(value()); ws();
                char d = next(); if (d == ']') return l; if (d != ',') throw new IllegalArgumentException("',' expected at " + i);
            }
        }
        if (c == '"') return str();
        if (s.startsWith("true", i)) { i += 4; return Boolean.TRUE; }
        if (s.startsWith("false", i)) { i += 5; return Boolean.FALSE; }
        if (s.startsWith("null", i)) { i += 4; return null; }
        int st = i;
        while (i < s.length() && "+-0123456789.eE".indexOf(s.charAt(i)) >= 0) i++;
        String num = s.substring(st, i);
        if (num.isEmpty()) throw new IllegalArgumentException("bad JSON value at " + st);
        if (num.indexOf('.') < 0 && num.indexOf('e') < 0 && num.indexOf('E') < 0) {
            try { return Long.parseLong(num); } catch (NumberFormatException ignored) { /* fall through */ }
        }
        return Double.parseDouble(num);
    }

    private String str() {
        StringBuilder b = new StringBuilder(); i++;
        while (true) {
            char c = next();
            if (c == '"') return b.toString();
            if (c != '\\') { b.append(c); continue; }
            char e = next();
            switch (e) {
                case 'n': b.append('\n'); break; case 'r': b.append('\r'); break; case 't': b.append('\t'); break;
                case 'b': b.append('\b'); break; case 'f': b.append('\f'); break;
                case 'u': b.append((char) Integer.parseInt(s.substring(i, i + 4), 16)); i += 4; break;
                default: b.append(e);
            }
        }
    }
}
