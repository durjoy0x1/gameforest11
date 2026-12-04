package com.gameforest.payments;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.provider.Telephony;
import android.telephony.SmsMessage;

import com.gameforest.core.SenderIds;
import com.gameforest.core.sync.SmsIntake;

/** Receives every incoming SMS from the system; keeps only bKash / Nagad / Rocket merchant senders. */
public final class SmsReceiver extends BroadcastReceiver {
    @Override
    public void onReceive(Context context, Intent intent) {
        if (!Telephony.Sms.Intents.SMS_RECEIVED_ACTION.equals(intent.getAction())) return;
        SmsMessage[] parts = Telephony.Sms.Intents.getMessagesFromIntent(intent);
        if (parts == null || parts.length == 0) return;
        final String sender = parts[0].getDisplayOriginatingAddress();
        if (SenderIds.provider(sender) == null) return;               // personal / unrelated SMS: not read, not stored
        StringBuilder body = new StringBuilder();
        for (SmsMessage m : parts) { if (m != null && m.getMessageBody() != null) body.append(m.getMessageBody()); }
        final long receivedAt = System.currentTimeMillis();            // the 24 h window starts at receipt on this phone
        final Context app = context.getApplicationContext();
        final PendingResult pr = goAsync();
        new Thread(() -> {
            try {
                if (SmsIntake.ingest(LocalStore.get(app), sender, body.toString(), receivedAt, System.currentTimeMillis()) > 0) SyncWorker.syncNow(app);
            } finally {
                pr.finish();
            }
        }, "gf-sms").start();
    }
}
