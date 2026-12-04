package com.gameforest.payments;

import android.app.Application;

public final class App extends Application {
    @Override public void onCreate() {
        super.onCreate();
        SyncWorker.schedulePeriodic(this);
        SyncWorker.syncNow(this);
    }
}
