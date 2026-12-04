package com.gameforest.core.sync;

import com.gameforest.core.Provider;

import java.util.HashMap;
import java.util.Map;

public final class MemoryConfig implements Config {
    String url, id, secret;
    long offset;
    final Map<String, String> accounts = new HashMap<>();

    public MemoryConfig(String url, String id, String secret) { this.url = url; this.id = id; this.secret = secret; }

    @Override public String serverUrl() { return url; }
    @Override public String deviceId() { return id; }
    @Override public String secret() { return secret; }
    @Override public String merchantAccount(Provider p) { String v = accounts.get(p.name()); return v == null ? "" : v; }
    @Override public void setMerchantAccounts(Map<String, Object> a) { accounts.clear(); if (a != null) for (Map.Entry<String, Object> e : a.entrySet()) accounts.put(e.getKey(), String.valueOf(e.getValue())); }
    @Override public long clockOffsetSec() { return offset; }
    @Override public void setClockOffsetSec(long s) { offset = s; }
}
