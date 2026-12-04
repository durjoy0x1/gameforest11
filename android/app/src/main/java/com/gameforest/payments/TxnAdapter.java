package com.gameforest.payments;

import android.content.Context;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.BaseAdapter;
import android.widget.TextView;

import com.gameforest.core.Expiry;
import com.gameforest.core.sync.StoredSms;

import java.text.DateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;

final class TxnAdapter extends BaseAdapter {
    private final LayoutInflater inf;
    private final Context ctx;
    private List<StoredSms> rows = new ArrayList<>();

    TxnAdapter(Context c) { ctx = c; inf = LayoutInflater.from(c); }

    void set(List<StoredSms> r) { rows = r; notifyDataSetChanged(); }

    @Override public int getCount() { return rows.size(); }
    @Override public StoredSms getItem(int i) { return rows.get(i); }
    @Override public long getItemId(int i) { return rows.get(i).id; }

    static String label(StoredSms r) {
        switch (r.state) {
            case StoredSms.NEW: return StoredSms.UP_PENDING.equals(r.uploadState) ? "New · waiting to upload" : "New · on the server, matchable";
            case StoredSms.MISMATCH: return "Amount mismatch · held for admin review";
            case StoredSms.CONFIRMED: return "Confirmed · order " + (r.orderId == null ? "?" : r.orderId);
            case StoredSms.EXPIRED: return "Expired (older than 24 h)";
            default:
                String why = r.parseError != null && !r.parseError.isEmpty() ? r.parseError.replace('_', ' ') : (r.lastError == null ? "" : r.lastError.replace('_', ' '));
                String sent = StoredSms.UP_REVIEW_DONE.equals(r.uploadState) ? " · sent to admin" : StoredSms.UP_REVIEW_PENDING.equals(r.uploadState) ? " · waiting to send to admin" : "";
                return "Needs manual review: " + why + sent;
        }
    }

    @Override public View getView(int i, View v, ViewGroup parent) {
        if (v == null) v = inf.inflate(R.layout.item_txn, parent, false);
        StoredSms r = rows.get(i);
        String head = r.trxId != null ? (r.provider + " · " + r.trxId) : (r.provider == null ? "SMS" : r.provider + " · not an eligible payment SMS");
        ((TextView) v.findViewById(R.id.t_head)).setText(head);
        ((TextView) v.findViewById(R.id.t_amount)).setText(r.amount != null ? "Tk " + r.amount : "");
        String when = DateFormat.getDateTimeInstance(DateFormat.SHORT, DateFormat.SHORT).format(new Date(r.receivedAtMs));
        long left = Expiry.expiresAt(r.receivedAtMs) - System.currentTimeMillis();
        String extra = (StoredSms.NEW.equals(r.state) || StoredSms.MISMATCH.equals(r.state)) && left > 0 ? " · " + (left / 3600_000L) + "h " + (left / 60_000L % 60) + "m left" : "";
        ((TextView) v.findViewById(R.id.t_meta)).setText(when + extra);
        TextView st = v.findViewById(R.id.t_state);
        st.setText(label(r));
        int col = StoredSms.CONFIRMED.equals(r.state) ? R.color.ok : StoredSms.MISMATCH.equals(r.state) || StoredSms.REVIEW.equals(r.state) ? R.color.bad
                : StoredSms.EXPIRED.equals(r.state) ? R.color.muted : R.color.warn;
        st.setTextColor(ctx.getColor(col));
        return v;
    }
}
