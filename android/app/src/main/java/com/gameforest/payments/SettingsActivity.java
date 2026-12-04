package com.gameforest.payments;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.provider.Settings;
import android.widget.EditText;
import android.widget.TextView;

import com.gameforest.core.sync.DeviceApi;

/** Server URL + device credentials, connection test and phone set-up helpers. */
public final class SettingsActivity extends Activity {
    @Override protected void onCreate(Bundle b) {
        super.onCreate(b);
        setContentView(R.layout.activity_settings);
        Prefs prefs = Prefs.get(this);
        EditText url = findViewById(R.id.e_url), id = findViewById(R.id.e_device), secret = findViewById(R.id.e_secret);
        TextView out = findViewById(R.id.result);
        url.setText(prefs.serverUrl());
        id.setText(prefs.deviceId());
        secret.setHint(prefs.hasSecret() ? "•••••• saved — leave empty to keep it" : getString(R.string.device_secret));
        findViewById(R.id.b_test).setOnClickListener(v -> {
            String err = Prefs.validate(url.getText().toString(), id.getText().toString(), secret.getText().toString(), prefs.hasSecret(), BuildConfig.DEBUG);
            if (err != null) { out.setText(err); return; }
            prefs.save(url.getText().toString(), id.getText().toString(), secret.getText().toString());
            secret.setText("");
            secret.setHint("•••••• saved — leave empty to keep it");
            out.setText("Connecting…");
            new Thread(() -> {
                String msg;
                try {
                    msg = "Connected ✓  " + AndroidSync.run(this).summary() + "\nMerchant numbers for this phone: " + prefs.merchantSummary()
                            + (prefs.merchantSummary().startsWith("none") ? "\n⚠ No merchant number is set for this phone in the admin panel yet — payment SMS will wait on the phone until one is added." : "");
                    SyncWorker.schedulePeriodic(this);
                } catch (DeviceApi.ApiException e) {
                    msg = e.getMessage();
                } catch (Exception e) {
                    msg = "Could not reach the server: " + e.getMessage() + "\nCheck the internet connection and the server URL.";
                }
                final String m = msg;
                runOnUiThread(() -> out.setText(m));
            }).start();
        });
        findViewById(R.id.b_scan).setOnClickListener(v -> new Thread(() -> {
            int n = InboxScanner.scan(this, System.currentTimeMillis() - 48L * 3600_000L);
            SyncWorker.syncNow(this);
            runOnUiThread(() -> out.setText(AndroidSync.smsPermission(this) ? "Inbox scan: " + n + " new merchant SMS stored." : "SMS permission is off — grant it first."));
        }).start());
        findViewById(R.id.b_battery).setOnClickListener(v -> {
            try { startActivity(new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:" + getPackageName()))); }
            catch (RuntimeException e) { startActivity(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)); }
        });
        findViewById(R.id.b_perms).setOnClickListener(v -> startActivity(new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getPackageName()))));
        findViewById(R.id.b_forget).setOnClickListener(v -> new AlertDialog.Builder(this)
                .setMessage("Remove the device ID and secret from this phone? Stored SMS are kept. (To revoke the phone on the server, use Remove in the admin panel.)")
                .setPositiveButton(android.R.string.ok, (d, w) -> { prefs.forget(); id.setText(""); out.setText("Credentials removed from this phone."); })
                .show());
    }
}
