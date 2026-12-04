<?php
// Retention job: deletes payment screenshots / uploaded order images older than N days.
// ONLY files are deleted. Orders, payments, transaction IDs, history, etc. are never touched.

function cleanup_run(): array
{
    $start = now();
    q('INSERT INTO cleanup_runs (started_at) VALUES (?)', [$start]);
    $runId = insert_id();
    $days = max(1, (int)setting('retention_days', 30));
    $cutoff = gmdate('Y-m-d H:i:s', time() - $days * 86400);
    $deleted = 0; $failed = 0; $purged = 0;
    $root = realpath(GF_STORAGE);

    // 1) expired files (also retries any earlier failures: they remain deleted_at IS NULL)
    $due = fetch_all('SELECT * FROM files WHERE deleted_at IS NULL AND uploaded_at <= ? ORDER BY id LIMIT 1000', [$cutoff]);
    foreach ($due as $f) {
        $abs = GF_STORAGE . '/' . $f['path'];
        $real = realpath($abs);
        try {
            if ($real === false) {
                q('UPDATE files SET deleted_at=?, delete_state=?, last_error=NULL WHERE id=?', [now(), 'deleted by ' . $days . '-day retention policy (file already missing)', $f['id']]);
                $deleted++;
                continue;
            }
            if (!$root || strpos($real, $root) !== 0) { throw new RuntimeException('Path outside storage'); }
            if (@unlink($real)) {
                q('UPDATE files SET deleted_at=?, delete_state=?, last_error=NULL WHERE id=?', [now(), 'deleted by ' . $days . '-day retention policy', $f['id']]);
                $deleted++;
            } else {
                throw new RuntimeException('unlink failed');
            }
        } catch (Throwable $e) {
            $failed++;
            q('UPDATE files SET delete_attempts=delete_attempts+1, last_error=? WHERE id=?', [mb_substr($e->getMessage(), 0, 200), $f['id']]);
            gf_log('cleanup: could not delete file #' . $f['id'] . ': ' . $e->getMessage());
        }
    }

    // 2) credentials of closed orders (safety net when "keep days" > 0, or if wipe-on-close was off)
    if ((string)setting('wipe_secrets_on_close', '1') === '1') {
        $keep = (int)setting('secret_keep_days', 0);
        $st = q("DELETE s FROM order_secrets s JOIN orders o ON o.id=s.order_id WHERE o.status IN ('completed','cancelled','rejected') AND o.closed_at IS NOT NULL AND o.closed_at <= ?",
            [gmdate('Y-m-d H:i:s', time() - $keep * 86400)]);
        $purged = $st->rowCount();
    }

    // 3) housekeeping
    q('DELETE FROM captchas WHERE expires_at < ?', [now()]);
    q('DELETE FROM rate_limits WHERE created_at < ?', [ago(2 * 86400)]);
    $sdir = GF_STORAGE . '/sessions';
    if (is_dir($sdir)) {
        foreach (@scandir($sdir) ?: [] as $fn) {
            if (strpos($fn, 'sess_') === 0 && @filemtime($sdir . '/' . $fn) < time() - 15 * 86400) { @unlink($sdir . '/' . $fn); }
        }
    }

    $msg = "Deleted $deleted file(s), $failed failure(s), purged $purged credential(s).";
    q('UPDATE cleanup_runs SET finished_at=?, deleted_count=?, failed_count=?, purged_secrets=?, message=? WHERE id=?', [now(), $deleted, $failed, $purged, $msg, $runId]);
    setting_set('last_cleanup_at', now());
    return ['deleted' => $deleted, 'failed' => $failed, 'purged' => $purged, 'message' => $msg];
}
function cleanup_status(): array
{
    $last = fetch_one('SELECT * FROM cleanup_runs ORDER BY id DESC LIMIT 1');
    $stuck = (int)fetch_val('SELECT COUNT(*) FROM files WHERE deleted_at IS NULL AND delete_attempts>0');
    $overdue = (int)fetch_val('SELECT COUNT(*) FROM files WHERE deleted_at IS NULL AND uploaded_at <= ?', [gmdate('Y-m-d H:i:s', time() - (max(1, (int)setting('retention_days', 30)) * 86400 + 86400))]);
    $stale = !$last || strtotime(($last['finished_at'] ?: $last['started_at']) . ' UTC') < time() - 36 * 3600;
    return ['last' => $last, 'stuck' => $stuck, 'overdue' => $overdue, 'stale' => $stale];
}
