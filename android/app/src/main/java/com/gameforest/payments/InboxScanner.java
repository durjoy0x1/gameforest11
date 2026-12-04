package com.gameforest.payments;

import android.Manifest;
import android.content.Context;
import android.content.pm.PackageManager;
import android.database.Cursor;
import android.provider.Telephony;

import com.gameforest.core.SenderIds;
import com.gameforest.core.sync.SmsIntake;

/**
 * Safety net for SMS that arrived while the app could not receive broadcasts (e.g. force-stopped).
 * Queries ONLY rows whose address contains a merchant short code, then checks the exact sender ID.
 */
public final class InboxScanner {
    private InboxScanner() {}

    public static int scan(Context ctx, long sinceMs) {
        if (ctx.checkSelfPermission(Manifest.permission.READ_SMS) != PackageManager.PERMISSION_GRANTED) return 0;
        StringBuilder sel = new StringBuilder(Telephony.Sms.DATE + " > ? AND (");
        String[] args = new String[1 + SenderIds.INBOX_LIKE.length];
        args[0] = String.valueOf(sinceMs);
        for (int i = 0; i < SenderIds.INBOX_LIKE.length; i++) {
            if (i > 0) sel.append(" OR ");
            sel.append(Telephony.Sms.ADDRESS).append(" LIKE ?");
            args[i + 1] = "%" + SenderIds.INBOX_LIKE[i] + "%";
        }
        sel.append(")");
        int added = 0;
        try (Cursor c = ctx.getContentResolver().query(Telephony.Sms.Inbox.CONTENT_URI,
                new String[]{Telephony.Sms.ADDRESS, Telephony.Sms.BODY, Telephony.Sms.DATE}, sel.toString(), args, Telephony.Sms.DATE + " ASC")) {
            if (c == null) return 0;
            while (c.moveToNext()) {
                String addr = c.getString(0), body = c.getString(1);
                long date = c.getLong(2);                          // time the phone received the SMS
                if (SenderIds.provider(addr) != null && SmsIntake.ingest(LocalStore.get(ctx), addr, body, date, System.currentTimeMillis()) > 0) added++;
            }
        } catch (SecurityException e) {
            return 0;
        }
        return added;
    }
}
