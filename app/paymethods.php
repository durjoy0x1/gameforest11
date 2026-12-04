<?php
// Payment methods vs. verification modes vs. gateway integrations.
//
//  * Payment method   = how the customer pays (bKash, Nagad, Rocket, bank transfer, ...). Enabled/disabled per method.
//  * Verification mode = how GAME FOREST confirms that payment, chosen per method:
//        manual   an admin checks the money and confirms (sender number / Trx ID / screenshot)
//        sms      automatic: matched against merchant SMS from a registered Android payment phone
//        gateway  automatic: a third-party payment gateway API (see payment_gateways())
//  * Gateway integration = code that talks to a provider's API. Only integrations that are actually
//    implemented AND tested can be selected. None are in this version, so the option is shown as unavailable.

const PM_MODES = ['manual' => 'Manual verification (admin checks the payment)', 'sms' => 'Automatic: merchant SMS on a registered Android phone', 'gateway' => 'Automatic: payment gateway API'];

/** Known gateway integrations. 'implemented' => true only for code that exists and has been tested. */
function payment_gateways(): array
{
    return [
        'bkash_pgw' => ['label' => 'bKash Payment Gateway (Tokenized Checkout)', 'implemented' => false,
            'needs' => 'A bKash merchant PGW account with app key, app secret, username and password, plus the bKash sandbox for testing.'],
        'nagad_pgw' => ['label' => 'Nagad Payment Gateway', 'implemented' => false,
            'needs' => 'A Nagad merchant ID with the merchant private key and Nagad public key, plus the Nagad sandbox.'],
        'sslcommerz' => ['label' => 'SSLCOMMERZ', 'implemented' => false,
            'needs' => 'An SSLCOMMERZ store ID and store password (sandbox and live).'],
    ];
}
function payment_gateway_implemented(string $code): bool
{
    return !empty(payment_gateways()[$code]['implemented']);
}

/** The mode a method really uses right now (a method set to SMS uses manual until SMS verification is switched on). */
function pm_effective_mode(array $m): string
{
    $mode = (string)($m['verify_mode'] ?? 'manual');
    if ($mode === 'sms' && pv_enabled() && ($m['sms_provider'] ?? '') !== '') { return 'sms'; }
    if ($mode === 'gateway' && payment_gateway_implemented((string)($m['gateway'] ?? ''))) { return 'gateway'; }
    return 'manual';
}
function pm_placeholder_number(string $n): bool
{
    return $n === '' || stripos($n, 'X') !== false || strlen(pv_digits($n)) < 11;
}

/**
 * Configuration status of one method for the admin panel.
 * ['state' => ok|warn|off, 'summary' => string, 'issues' => [string], 'next' => [string]]
 */
function pm_status(array $m): array
{
    $issues = []; $next = [];
    if (!(int)$m['is_enabled']) { return ['state' => 'off', 'summary' => 'Disabled — customers cannot choose it.', 'issues' => [], 'next' => []]; }
    if (pm_placeholder_number((string)$m['account_number'])) { $issues[] = 'The account number looks like a placeholder.'; }
    $mode = (string)($m['verify_mode'] ?? 'manual');
    if ($mode === 'manual') {
        return ['state' => $issues ? 'warn' : 'ok', 'summary' => 'Manual: customers send sender number + Transaction ID (+ screenshot); you confirm in Orders.', 'issues' => $issues, 'next' => []];
    }
    if ($mode === 'gateway') {
        $g = payment_gateways()[$m['gateway']] ?? null;
        $issues[] = $g ? $g['label'] . ' is not implemented in this version.' : 'No gateway selected.';
        return ['state' => 'warn', 'summary' => 'Gateway not available — this method is verified manually.', 'issues' => $issues, 'next' => []];
    }
    // sms
    $prov = (string)$m['sms_provider'];
    if ($prov === '') { $issues[] = 'Choose which provider’s merchant SMS (bKash / Nagad / Rocket) confirms this method.'; }
    $acct = pv_digits($m['account_number']);
    $phones = 0; $synced = 0;
    foreach (fetch_all("SELECT * FROM android_devices WHERE status='active'") as $d) {
        $a = json_decode_arr($d['merchant_accounts'] ?? '', []);
        if ($prov !== '' && pv_digits($a[$prov] ?? '') === $acct && $acct !== '') {
            $phones++;
            if ($d['last_ok_sync_at'] && strtotime($d['last_ok_sync_at'] . ' UTC') >= time() - 1800) { $synced++; }
        }
    }
    if ($prov !== '' && $phones === 0) { $issues[] = 'No active payment phone is registered for ' . SMS_PROVIDERS[$prov] . ' number ' . $m['account_number'] . '.'; $next[] = 'Payment Verification → Payment phones: add this number to the phone that receives its SMS.'; }
    elseif ($prov !== '' && $synced === 0) { $issues[] = 'The payment phone for this number has not completed a sync in the last 30 minutes.'; $next[] = 'Open the GF Payments app on the phone and press “Sync now”; check its status screen for errors.'; }
    $tested = $prov !== '' ? (string)setting('pv_test_ok_' . $prov, '') : '';
    if ($prov !== '' && $tested === '') { $issues[] = 'No real ' . SMS_PROVIDERS[$prov] . ' test payment has been verified end-to-end yet.'; $next[] = 'Send a small real payment to ' . $m['account_number'] . ', then use “Test with a real payment” on the Payment Verification page.'; }
    if (!pv_enabled()) {
        return ['state' => $issues ? 'warn' : 'ok', 'summary' => 'Set to SMS, but automatic verification is switched OFF — customers currently use manual verification for this method.', 'issues' => $issues, 'next' => $next];
    }
    return ['state' => $issues ? 'warn' : 'ok', 'summary' => $issues ? 'Automatic SMS verification ON, with problems below.' : 'Automatic SMS verification is working: customers submit only the Transaction ID.', 'issues' => $issues, 'next' => $next];
}

/**
 * Checklist that must pass before automatic SMS confirmation can be switched on.
 * Returns [allOk, [[ok, label, help], ...]].
 */
function pv_readiness(): array
{
    $sms = fetch_all("SELECT * FROM payment_methods WHERE is_enabled=1 AND verify_mode='sms' ORDER BY sort_order,id");
    $devs = fetch_all("SELECT * FROM android_devices WHERE status='active'");
    $items = [];
    $items[] = [count($sms) > 0, 'At least one enabled payment method uses “Automatic: merchant SMS”', 'Payment Settings → set a method’s verification to merchant SMS and choose its provider.'];
    $bad = array_filter($sms, function ($m) { return $m['sms_provider'] === '' || pm_placeholder_number((string)$m['account_number']); });
    $items[] = [$sms && !$bad, 'Each SMS-verified method has a provider and its real merchant number', $bad ? 'Fix: ' . implode(', ', array_column($bad, 'name')) : ''];
    $uncovered = [];
    foreach ($sms as $m) {
        $hit = false;
        foreach ($devs as $d) { $a = json_decode_arr($d['merchant_accounts'] ?? '', []); if (pv_digits($a[$m['sms_provider']] ?? '') === pv_digits($m['account_number'])) { $hit = true; } }
        if (!$hit) { $uncovered[] = $m['name']; }
    }
    $items[] = [$sms && !$uncovered, 'Every SMS-verified number is registered on an active payment phone', $uncovered ? 'Not on any phone: ' . implode(', ', $uncovered) : ''];
    $recent = array_filter($devs, function ($d) { return $d['last_ok_sync_at'] && strtotime($d['last_ok_sync_at'] . ' UTC') >= time() - 1800; });
    $items[] = [(bool)$recent, 'A payment phone completed a full sync in the last 30 minutes', 'Open the app on the phone → Sync now. The phone’s status screen shows the reason if it fails.'];
    $perm = array_filter($recent, function ($d) { return (int)$d['sms_permission'] === 1; });
    $items[] = [(bool)$perm, 'That phone has SMS permission granted', 'On the phone: GF Payments → Grant SMS permission.'];
    $untested = [];
    foreach (array_unique(array_column($sms, 'sms_provider')) as $p) { if ($p !== '' && (string)setting('pv_test_ok_' . $p, '') === '') { $untested[] = SMS_PROVIDERS[$p] ?? $p; } }
    $items[] = [$sms && !$untested, 'A real test payment was received by the phone and verified by the server for each provider', $untested ? 'Still to test: ' . implode(', ', $untested) . ' — send a small real payment, then use “Test with a real payment”.' : ''];
    $ok = true;
    foreach ($items as $i) { $ok = $ok && $i[0]; }
    return [$ok, $items];
}
