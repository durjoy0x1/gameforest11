package com.gameforest.core.sync;

import com.gameforest.core.Provider;

import java.util.Map;

/** Phone settings: server, credentials and this phone's merchant numbers (sent by the server). */
public interface Config {
    String serverUrl();
    String deviceId();
    String secret();
    default boolean configured() { return !serverUrl().isEmpty() && !deviceId().isEmpty() && !secret().isEmpty(); }
    String merchantAccount(Provider p);
    void setMerchantAccounts(Map<String, Object> accounts);
    long clockOffsetSec();
    void setClockOffsetSec(long seconds);
}
