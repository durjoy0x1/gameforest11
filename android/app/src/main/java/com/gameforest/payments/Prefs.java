package com.gameforest.payments;

import android.content.Context;
import android.content.SharedPreferences;

import androidx.security.crypto.EncryptedSharedPreferences;
import androidx.security.crypto.MasterKeys;

import com.gameforest.core.Provider;
import com.gameforest.core.json.Json;
import com.gameforest.core.sync.Config;

import java.util.Locale;
import java.util.Map;

/** Server URL, device ID and secret — encrypted with a key held in the Android Keystore. */
public final class Prefs implements Config {
    private static Prefs instance;
    private final SharedPreferences sp;

    /** Opening the Keystore-backed preferences is slow; keep one instance. */
    public static synchronized Prefs get(Context c) {
        if (instance == null) instance = new Prefs(c.getApplicationContext());
        return instance;
    }

    private Prefs(Context c) {
        try {
            String alias = MasterKeys.getOrCreate(MasterKeys.AES256_GCM_SPEC);
            sp = EncryptedSharedPreferences.create("gf_secure", alias, c,
                    EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV, EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM);
        } catch (Exception e) {
            throw new IllegalStateException("Secure storage unavailable", e);
        }
    }

    @Override public String serverUrl() { String s = sp.getString("server_url", ""); return s.endsWith("/") ? s.substring(0, s.length() - 1) : s; }
    @Override public String deviceId() { return sp.getString("device_id", ""); }
    @Override public String secret() { return sp.getString("secret", ""); }
    public boolean hasSecret() { return !secret().isEmpty(); }

    /** Returns an error message, or null when the values look valid. Leave secret empty to keep the saved one. */
    public static String validate(String url, String id, String secret, boolean haveSecret, boolean debugBuild) {
        String u = url.trim();
        if (!u.startsWith("https://") && !(debugBuild && u.startsWith("http://"))) return "Server URL must start with https:// (for example https://yourdomain.com).";
        if (u.contains(" ") || u.length() < 12) return "Server URL looks incomplete.";
        if (!id.trim().toUpperCase(Locale.ROOT).matches("^GFD-[A-Z0-9]{6,20}$")) return "Device ID looks like GFD-XXXXXXXX (copy it from the admin panel).";
        if (secret.trim().isEmpty() && !haveSecret) return "Enter the device secret shown once in the admin panel.";
        if (!secret.trim().isEmpty() && secret.trim().length() < 20) return "The device secret is too short — copy the whole value.";
        return null;
    }

    public void save(String url, String id, String secret) {
        String u = url.trim();
        while (u.endsWith("/")) u = u.substring(0, u.length() - 1);
        SharedPreferences.Editor e = sp.edit().putString("server_url", u).putString("device_id", id.trim().toUpperCase(Locale.ROOT));
        if (!secret.trim().isEmpty()) e.putString("secret", secret.trim());
        e.apply();
    }

    /** Remove the credentials from this phone (the stored SMS stay). */
    public void forget() { sp.edit().remove("secret").remove("device_id").remove("merchant_accounts").apply(); }

    @Override public void setMerchantAccounts(Map<String, Object> accts) { sp.edit().putString("merchant_accounts", Json.stringify(accts == null ? Json.map() : accts)).apply(); }

    @Override public String merchantAccount(Provider p) {
        try { return Json.str(Json.parseObject(sp.getString("merchant_accounts", "{}")), p.name(), ""); }
        catch (RuntimeException e) { return ""; }
    }

    public String merchantSummary() {
        StringBuilder b = new StringBuilder();
        for (Provider p : Provider.values()) { String n = merchantAccount(p); if (!n.isEmpty()) b.append(b.length() > 0 ? " · " : "").append(p.label).append(' ').append(n); }
        return b.length() == 0 ? "none received yet" : b.toString();
    }

    @Override public long clockOffsetSec() { return sp.getLong("clock_offset", 0); }
    @Override public void setClockOffsetSec(long s) { sp.edit().putLong("clock_offset", s).apply(); }
}
