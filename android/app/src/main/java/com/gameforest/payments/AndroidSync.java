package com.gameforest.payments;

import android.Manifest;
import android.content.Context;
import android.content.pm.PackageManager;
import android.os.PowerManager;

import com.gameforest.core.sync.DeviceApi;
import com.gameforest.core.sync.HttpTransport;
import com.gameforest.core.sync.SyncEngine;

import java.io.IOException;

/** Runs the shared, server-tested SyncEngine with the phone's SQLite store and encrypted settings. */
public final class AndroidSync {
    private AndroidSync() {}

    public static boolean smsPermission(Context c) {
        return c.checkSelfPermission(Manifest.permission.RECEIVE_SMS) == PackageManager.PERMISSION_GRANTED
                && c.checkSelfPermission(Manifest.permission.READ_SMS) == PackageManager.PERMISSION_GRANTED;
    }

    public static boolean batteryExempt(Context c) {
        PowerManager pm = (PowerManager) c.getSystemService(Context.POWER_SERVICE);
        return pm != null && pm.isIgnoringBatteryOptimizations(c.getPackageName());
    }

    public static SyncEngine.Report run(Context ctx) throws IOException {
        Context app = ctx.getApplicationContext();
        InboxScanner.scan(app, System.currentTimeMillis() - 48L * 3600_000L);   // catch anything a broadcast missed
        Prefs prefs = Prefs.get(app);
        SyncEngine.PhoneInfo info = new SyncEngine.PhoneInfo();
        info.appVersion = BuildConfig.VERSION_NAME;
        info.smsPermission = smsPermission(app);
        info.batteryExempt = batteryExempt(app);
        return SyncEngine.run(LocalStore.get(app), prefs, new DeviceApi(prefs, new HttpTransport()), info, System.currentTimeMillis());
    }
}
