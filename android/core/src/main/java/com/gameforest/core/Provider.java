package com.gameforest.core;

/** Supported merchant payment providers. */
public enum Provider {
    BKASH("bKash"), NAGAD("Nagad"), ROCKET("Rocket");

    public final String label;

    Provider(String label) { this.label = label; }

    public static Provider fromCode(String code) {
        if (code == null) return null;
        for (Provider p : values()) if (p.name().equalsIgnoreCase(code.trim())) return p;
        return null;
    }
}
