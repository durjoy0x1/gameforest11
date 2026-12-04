package com.gameforest.payments;

import android.content.Context;

import androidx.annotation.NonNull;
import androidx.work.BackoffPolicy;
import androidx.work.Constraints;
import androidx.work.ExistingPeriodicWorkPolicy;
import androidx.work.ExistingWorkPolicy;
import androidx.work.NetworkType;
import androidx.work.OneTimeWorkRequest;
import androidx.work.PeriodicWorkRequest;
import androidx.work.WorkManager;
import androidx.work.Worker;
import androidx.work.WorkerParameters;

import com.gameforest.core.sync.DeviceApi;

import java.util.concurrent.TimeUnit;

/**
 * Background sync. Requires a network connection: while the phone is offline the work waits,
 * and WorkManager starts it as soon as connectivity returns (immediate sync on reconnect).
 */
public final class SyncWorker extends Worker {
    private static final Constraints NET = new Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build();

    public SyncWorker(@NonNull Context c, @NonNull WorkerParameters p) { super(c, p); }

    @NonNull @Override
    public Result doWork() {
        Context ctx = getApplicationContext();
        try {
            if (!Prefs.get(ctx).configured()) return Result.success();
            AndroidSync.run(ctx);                                      // records last success / error itself
            return Result.success();
        } catch (DeviceApi.ApiException e) {
            return e.isAuth() ? Result.failure() : Result.retry();     // wrong secret / removed phone: wait for the user
        } catch (Exception e) {
            return Result.retry();                                     // network trouble: exponential backoff, data stays queued
        }
    }

    public static void schedulePeriodic(Context c) {
        PeriodicWorkRequest w = new PeriodicWorkRequest.Builder(SyncWorker.class, 15, TimeUnit.MINUTES)
                .setConstraints(NET).setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 30, TimeUnit.SECONDS).build();
        WorkManager.getInstance(c).enqueueUniquePeriodicWork("gf-sync-periodic", ExistingPeriodicWorkPolicy.KEEP, w);
    }

    public static void syncNow(Context c) {
        OneTimeWorkRequest w = new OneTimeWorkRequest.Builder(SyncWorker.class)
                .setConstraints(NET).setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 30, TimeUnit.SECONDS).build();
        WorkManager.getInstance(c).enqueueUniqueWork("gf-sync-now", ExistingWorkPolicy.APPEND_OR_REPLACE, w);
    }
}
