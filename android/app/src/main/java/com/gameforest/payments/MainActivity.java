package com.gameforest.payments;

import android.Manifest;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.provider.Settings;
import android.widget.Button;
import android.widget.ListView;
import android.widget.TextView;
import android.widget.Toast;

import com.gameforest.core.sync.StoredSms;
import com.gameforest.core.sync.SyncEngine;

import java.text.DateFormat;
import java.util.Date;

/** Status panel + three sections: New Payments · Confirmed Orders · Draft / Archive. */
public final class MainActivity extends Activity {
    private LocalStore.Section section = LocalStore.Section.NEW;
    private TxnAdapter adapter;
    private TextView status, warn;
    private Button bNew, bConf, bArch, bFix;
    private Runnable fix;
    private final Handler handler = new Handler(Looper.getMainLooper());
    private final Runnable tick = new Runnable() { @Override public void run() { refresh(); handler.postDelayed(this, 5000); } };

    @Override protected void onCreate(Bundle b) {
        super.onCreate(b);
        setContentView(R.layout.activity_main);
        status = findViewById(R.id.status);
        warn = findViewById(R.id.warn);
        bFix = findViewById(R.id.fix);
        bFix.setOnClickListener(v -> { if (fix != null) fix.run(); });
        bNew = findViewById(R.id.tab_new); bConf = findViewById(R.id.tab_confirmed); bArch = findViewById(R.id.tab_archive);
        bNew.setOnClickListener(v -> show(LocalStore.Section.NEW));
        bConf.setOnClickListener(v -> show(LocalStore.Section.CONFIRMED));
        bArch.setOnClickListener(v -> show(LocalStore.Section.ARCHIVE));
        findViewById(R.id.sync).setOnClickListener(v -> syncNowInForeground());
        findViewById(R.id.settings).setOnClickListener(v -> startActivity(new Intent(this, SettingsActivity.class)));
        ListView list = findViewById(R.id.list);
        adapter = new TxnAdapter(this);
        list.setAdapter(adapter);
        list.setEmptyView(findViewById(R.id.empty));
        list.setOnItemClickListener((p, v, pos, id) -> details(adapter.getItem(pos)));
        if (!AndroidSync.smsPermission(this)) askSms();
    }

    void askSms() { requestPermissions(new String[]{Manifest.permission.RECEIVE_SMS, Manifest.permission.READ_SMS}, 1); }

    @Override public void onRequestPermissionsResult(int code, String[] perms, int[] res) {
        if (AndroidSync.smsPermission(this)) {
            new Thread(() -> { InboxScanner.scan(this, System.currentTimeMillis() - 48L * 3600_000L); SyncWorker.syncNow(this); }).start();
        } else {
            new AlertDialog.Builder(this).setMessage(R.string.perm_needed).setPositiveButton(android.R.string.ok, null).show();
        }
        refresh();
    }

    @Override protected void onResume() { super.onResume(); handler.post(tick); }
    @Override protected void onPause() { super.onPause(); handler.removeCallbacks(tick); }

    private void show(LocalStore.Section s) { section = s; refresh(); }

    private void syncNowInForeground() {
        Toast.makeText(this, "Syncing…", Toast.LENGTH_SHORT).show();
        new Thread(() -> {
            String msg;
            try { msg = "Sync OK: " + AndroidSync.run(this).summary(); }
            catch (Exception e) { msg = "Sync failed: " + e.getMessage(); SyncWorker.syncNow(this); }   // queued retry with backoff
            final String m = msg;
            runOnUiThread(() -> { Toast.makeText(this, m, Toast.LENGTH_LONG).show(); refresh(); });
        }).start();
    }

    private static String ago(String ms) {
        if (ms == null || ms.isEmpty()) return "never";
        long d = (System.currentTimeMillis() - Long.parseLong(ms)) / 60000L;
        String when = DateFormat.getDateTimeInstance(DateFormat.SHORT, DateFormat.SHORT).format(new Date(Long.parseLong(ms)));
        return when + (d < 1 ? " (just now)" : d < 120 ? " (" + d + " min ago)" : " (" + d / 60 + " h ago)");
    }

    private void refresh() {
        LocalStore db = LocalStore.get(this);
        db.expireLocal(System.currentTimeMillis());
        adapter.set(db.section(section));
        bNew.setEnabled(section != LocalStore.Section.NEW);
        bConf.setEnabled(section != LocalStore.Section.CONFIRMED);
        bArch.setEnabled(section != LocalStore.Section.ARCHIVE);

        Prefs prefs = Prefs.get(this);
        String ok = db.get(SyncEngine.K_LAST_OK), err = db.get(SyncEngine.K_LAST_ERROR), errAt = db.get(SyncEngine.K_LAST_ERROR_AT);
        boolean failing = err != null && !err.isEmpty();
        StringBuilder s = new StringBuilder();
        s.append(prefs.configured() ? "Phone " + prefs.deviceId() + " → " + prefs.serverUrl() : "Not set up");
        s.append("\nConnection: ").append(!prefs.configured() ? "—" : failing ? "PROBLEM" : ok == null ? "not synced yet" : "OK");
        s.append("\nLast successful sync: ").append(ago(ok));
        if (failing) s.append("\nLast error (").append(ago(errAt)).append("): ").append(err);
        s.append("\nWaiting to upload: ").append(db.count(StoredSms.UP_PENDING)).append(" payment SMS, ").append(db.count(StoredSms.UP_REVIEW_PENDING)).append(" unsupported SMS");
        s.append("\nNeeds manual review: ").append(db.countState(StoredSms.REVIEW));
        s.append("\nMerchant numbers: ").append(prefs.merchantSummary());
        status.setText(s.toString());

        // the most important problem first, with a one-tap fix
        if (!prefs.configured()) setWarn("Enter the server URL, device ID and secret from the admin panel.", "Open Settings", () -> startActivity(new Intent(this, SettingsActivity.class)));
        else if (!AndroidSync.smsPermission(this)) setWarn("SMS permission is off: payment SMS cannot be read.", "Grant permission", this::askSmsOrSettings);
        else if (!AndroidSync.batteryExempt(this)) setWarn("Battery optimisation can delay syncing for hours. Allow this app to run in the background.", "Allow", this::askBattery);
        else setWarn(null, null, null);
    }

    private void setWarn(String text, String button, Runnable action) {
        warn.setText(text == null ? "" : text);
        warn.setVisibility(text == null ? android.view.View.GONE : android.view.View.VISIBLE);
        bFix.setVisibility(text == null ? android.view.View.GONE : android.view.View.VISIBLE);
        if (button != null) bFix.setText(button);
        fix = action;
    }

    private void askSmsOrSettings() {
        if (shouldShowRequestPermissionRationale(Manifest.permission.RECEIVE_SMS) || !wasAsked()) { markAsked(); askSms(); return; }
        // permanently denied: only the system settings screen can grant it now
        startActivity(new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getPackageName())));
    }
    private boolean wasAsked() { return "1".equals(LocalStore.get(this).get("sms_asked")); }
    private void markAsked() { LocalStore.get(this).put("sms_asked", "1"); }

    void askBattery() {
        try { startActivity(new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:" + getPackageName()))); }
        catch (RuntimeException e) { startActivity(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)); }
    }

    private void details(StoredSms r) {
        StringBuilder b = new StringBuilder();
        b.append("Status: ").append(TxnAdapter.label(r)).append('\n');
        if (r.trxId != null) {
            b.append("Provider: ").append(r.provider).append("\nTransaction ID: ").append(r.trxId).append("\nAmount: Tk ").append(r.amount);
            if (r.fee != null) b.append("\nFee: Tk ").append(r.fee);
            if (r.balance != null) b.append("\nBalance: Tk ").append(r.balance);
            if (r.senderNumber != null && !r.senderNumber.isEmpty()) b.append("\nFrom: ").append(r.senderNumber);
            if (r.senderSuffix != null && !r.senderSuffix.isEmpty()) b.append("\nFrom account ending: ").append(r.senderSuffix);
            if (r.reference != null && !r.reference.isEmpty()) b.append("\nRef: ").append(r.reference);
            b.append("\nTime in SMS: ").append(r.bodyLocal);
        }
        b.append("\nReceived: ").append(DateFormat.getDateTimeInstance().format(new Date(r.receivedAtMs)));
        if (r.orderId != null) b.append("\nOrder: ").append(r.orderId);
        b.append("\nUpload: ").append(r.uploadState).append(r.lastError != null && !r.lastError.isEmpty() ? " (" + r.lastError + ")" : "");
        b.append("\n\nOriginal SMS from ").append(r.smsSenderId).append(":\n").append(r.rawSms);
        new AlertDialog.Builder(this).setTitle(r.trxId != null ? r.trxId : "SMS").setMessage(b.toString()).setPositiveButton(android.R.string.ok, null).show();
    }
}
