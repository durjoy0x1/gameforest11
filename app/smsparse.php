<?php
// Merchant payment SMS parser (server copy).
//
// The Android app parses every SMS on the phone. The server parses the ORIGINAL SMS text
// again with these same rules and uses its own result, so a buggy or tampered phone can
// never make the server accept a transaction ID or amount that the SMS text does not contain.
// Keep in sync with android/core/src/main/java/com/gameforest/core/parser/*.java
// (both are tested against tests/fixtures/sms_samples.json).
//
// Formats supported (built ONLY from the owner's real samples — nothing invented):
//   bKash  25274-bKash   "You have received payment Tk … from XXXXXXXX381. … TrxID … at dd/mm/yyyy hh:mm"
//   bKash  25274-bKash   "Cash In Tk … from 01XXXXXXXXX successful. … TrxID … at dd/mm/yyyy hh:mm"
//   Nagad  62423-NAGAD   "Money Received. Amount: Tk … Sender: … Ref: … TxnID: … Balance: Tk … dd/mm/yyyy hh:mm"
//   Rocket 16216-Rocket  "Cash-In from A/C: ***138 Tk… Fee: Tk…, Your A/C Balance: Tk….TxnId:… Date:dd-MON-yy hh:mm:ss am"
// Anything else from a recognised sender is NOT auto-verifiable; it is kept for manual review.

const SMS_PROVIDERS = ['BKASH' => 'bKash', 'NAGAD' => 'Nagad', 'ROCKET' => 'Rocket'];
const SMS_ELIGIBLE_TYPES = ['BKASH_MERCHANT_PAYMENT', 'BKASH_CASH_IN', 'NAGAD_MONEY_RECEIVED', 'ROCKET_CASH_IN'];
const SMS_LOCAL_TZ = 'Asia/Dhaka';

/** Recognised sender IDs, normalised to lowercase letters+digits. */
function sms_sender_map(): array
{
    return ['25274bkash' => 'BKASH', 'bkash25274' => 'BKASH', '62423nagad' => 'NAGAD', 'nagad62423' => 'NAGAD', '16216rocket' => 'ROCKET', 'rocket16216' => 'ROCKET'];
}
/** "25274-bKash" / "25274 BKASH" / "+62423-NAGAD" -> provider code, or null for any other sender. */
function sms_provider_for_sender(string $sender): ?string
{
    $k = preg_replace('~[^a-z0-9]~', '', strtolower($sender));
    return sms_sender_map()[$k] ?? null;
}

/** Strip promotional URLs and collapse every kind of whitespace/line break into single spaces. */
function sms_normalize_body(string $body): string
{
    $b = preg_replace('~https?://\S+|www\.\S+~i', ' ', $body);
    $b = preg_replace('~[\s\x{00A0}\x{200B}\x{FEFF}]+~u', ' ', (string)$b);
    return trim((string)$b);
}

/** "1,100.00" / ".00" / "1,00,000.00" -> "1100.00" (string, never float). Null if malformed. */
function sms_money(?string $s): ?string
{
    if ($s === null) { return null; }
    $s = trim($s);
    if ($s === '') { return null; }
    // plain digits, western grouping (1,100.00) or Bangladeshi lakh grouping (1,00,000.00)
    if (!preg_match('~^(?:\d{1,3}(?:,\d{3})+|\d{1,2}(?:,\d{2})*,\d{3}|\d+)?(?:\.\d{1,2})?$~', $s) || !preg_match('~\d~', $s)) { return null; }
    $s = str_replace(',', '', $s);
    if ($s[0] === '.') { $s = '0' . $s; }
    [$i, $f] = array_pad(explode('.', $s, 2), 2, '');
    $i = ltrim($i, '0');
    return ($i === '' ? '0' : $i) . '.' . str_pad($f, 2, '0');
}
/** Exact amount in paisa as an integer (no floating point). Accepts DB DECIMAL strings too. */
function money_paisa($v): ?int
{
    if (is_int($v)) { return $v * 100; }
    $m = sms_money(is_string($v) ? $v : number_format((float)$v, 2, '.', ''));
    if ($m === null) { return null; }
    [$i, $f] = explode('.', $m);
    if (strlen($i) > 13) { return null; }
    return (int)$i * 100 + (int)$f;
}

function sms_label_count(string $text, string $label): int
{
    return preg_match_all('~(?<![A-Za-z])' . preg_quote($label, '~') . '\s*:?~i', $text);
}

/**
 * Parse one SMS. Always returns an array with 'ok' (true only when it is a complete,
 * eligible incoming payment) and 'error' (machine code) otherwise:
 *   unknown_sender | unsupported_format | ineligible_type | incomplete | invalid_trx_id
 *   bad_amount | bad_datetime | ambiguous_fields
 */
function sms_parse(string $sender, string $body): array
{
    $r = ['ok' => false, 'error' => '', 'provider' => null, 'type' => null, 'trx_id' => null, 'amount' => null, 'fee' => null, 'balance' => null,
        'sender_number' => '', 'sender_suffix' => '', 'reference' => '', 'date' => '', 'time' => '', 'local' => null, 'utc' => null];
    $prov = sms_provider_for_sender($sender);
    if ($prov === null) { $r['error'] = 'unknown_sender'; return $r; }
    $r['provider'] = $prov;
    $t = sms_normalize_body($body);
    if ($t === '' || mb_strlen($t) > 1000) { $r['error'] = 'unsupported_format'; return $r; }
    $fn = 'sms_parse_' . strtolower($prov);
    $p = $fn($t);
    $r = array_merge($r, $p);
    if ($r['error'] !== '') { return $r; }
    // Required for automatic verification: provider, type, transaction ID, amount, timestamp.
    if (!sms_trx_valid($prov, (string)$r['trx_id'])) { $r['error'] = 'invalid_trx_id'; return $r; }
    $amt = sms_money($r['amount']);
    if ($amt === null || money_paisa($amt) <= 0) { $r['error'] = 'bad_amount'; return $r; }
    $r['amount'] = $amt;
    foreach (['fee', 'balance'] as $k) {
        if ($r[$k] !== null) { $r[$k] = sms_money($r[$k]); if ($r[$k] === null) { $r['error'] = 'bad_amount'; return $r; } }
    }
    $loc = sms_local_datetime($prov, $r['date'], $r['time']);
    if ($loc === null) { $r['error'] = 'bad_datetime'; return $r; }
    $r['local'] = $loc;
    $dt = new DateTime($loc, new DateTimeZone(SMS_LOCAL_TZ));
    $dt->setTimezone(new DateTimeZone('UTC'));
    $r['utc'] = $dt->format('Y-m-d H:i:s');
    $r['ok'] = in_array($r['type'], SMS_ELIGIBLE_TYPES, true);
    if (!$r['ok']) { $r['error'] = 'ineligible_type'; }
    return $r;
}

function sms_trx_valid(string $prov, string $trx): bool
{
    switch ($prov) {
        case 'BKASH': return (bool)preg_match('~^[A-Z0-9]{10}$~', $trx);
        case 'NAGAD': return (bool)preg_match('~^[A-Z0-9]{6,12}$~', $trx);
        case 'ROCKET': return (bool)preg_match('~^\d{8,14}$~', $trx);
    }
    return false;
}

/** Amount token: digits with optional thousands/lakh commas and up to 2 decimals, or ".00". Never eats a sentence full stop. */
function sms_money_re(): string
{
    return '((?:\d(?:[\d,]*\d)?)?\.\d{1,2}(?!\d)|\d(?:[\d,]*\d)?(?![\d.,]*\d))';
}

function sms_parse_bkash(string $t): array
{
    $M = sms_money_re();
    if (sms_label_count($t, 'TrxID') > 1) { return ['error' => 'ambiguous_fields']; }
    $tail = '(?:Fee\s*Tk\s*' . $M . '\s*\.\s*)?(?:Balance\s*Tk\s*' . $M . '\s*\.\s*)?TrxID\s*([A-Za-z0-9]+)\s+at\s+(\d{2}/\d{2}/\d{4})\s+(\d{2}:\d{2})(?:[\s.].*)?$';
    if (preg_match('~^You have received payment\s*Tk\s*' . $M . '\s+from\s+([Xx*]*(\d{2,6}))\s*\.\s*' . $tail . '~i', $t, $m)) {
        return ['error' => '', 'type' => 'BKASH_MERCHANT_PAYMENT', 'amount' => $m[1], 'sender_suffix' => $m[3], 'fee' => $m[4] !== '' ? $m[4] : null,
            'balance' => $m[5] !== '' ? $m[5] : null, 'trx_id' => strtoupper($m[6]), 'date' => $m[7], 'time' => $m[8]];
    }
    if (preg_match('~^Cash In\s*Tk\s*' . $M . '\s+from\s+((?:\+?88)?01\d{9})\s+successful\s*\.\s*' . $tail . '~i', $t, $m)) {
        return ['error' => '', 'type' => 'BKASH_CASH_IN', 'amount' => $m[1], 'sender_number' => substr($m[2], -11), 'fee' => $m[3] !== '' ? $m[3] : null,
            'balance' => $m[4] !== '' ? $m[4] : null, 'trx_id' => strtoupper($m[5]), 'date' => $m[6], 'time' => $m[7]];
    }
    if (preg_match('~^(?:You have received payment|Cash In)\b~i', $t)) { return ['error' => 'incomplete', 'type' => null]; }
    if (preg_match('~^(?:Cash Out|You have sent|Send Money|Payment (?:of )?Tk|You have paid|Bill payment|Mobile recharge|Recharge)~i', $t)) { return ['error' => 'ineligible_type', 'type' => 'BKASH_OUTGOING']; }
    return ['error' => 'unsupported_format', 'type' => null];
}

function sms_parse_nagad(string $t): array
{
    $M = sms_money_re();
    if (!preg_match('~^Money Received\b~i', $t)) {
        if (preg_match('~^(?:Money Sent|Cash Out|Send Money|Payment|Bill Pay|Mobile Recharge|Recharge)~i', $t)) { return ['error' => 'ineligible_type', 'type' => 'NAGAD_OUTGOING']; }
        return ['error' => 'unsupported_format', 'type' => null];
    }
    // "Ref" is free text typed by the payer: a label appearing twice means someone tried to inject fields.
    foreach (['Amount', 'Sender', 'Ref', 'TxnID', 'Balance'] as $lbl) {
        if (sms_label_count($t, $lbl . ':') > 1) { return ['error' => 'ambiguous_fields', 'type' => null]; }
    }
    $ref = '((?:(?!(?:Amount|Sender|Ref|TxnID|Balance)\s*:).){0,120}?)';
    $re = '~^Money Received\.?\s*Amount:\s*Tk\s*' . $M . '\s*(?:Sender:\s*((?:\+?88)?01\d{9})\s*)?(?:Ref:\s*' . $ref . '\s*)?'
        . 'TxnID:\s*([A-Za-z0-9]+)\s*(?:Balance:\s*Tk\s*' . $M . '\s*)?(\d{2}/\d{2}/\d{4})\s+(\d{2}:\d{2})(?:\s.*)?$~i';
    if (!preg_match($re, $t, $m)) { return ['error' => 'incomplete', 'type' => null]; }
    return ['error' => '', 'type' => 'NAGAD_MONEY_RECEIVED', 'amount' => $m[1], 'sender_number' => $m[2] !== '' ? substr($m[2], -11) : '',
        'reference' => trim($m[3]), 'trx_id' => strtoupper($m[4]), 'balance' => $m[5] !== '' ? $m[5] : null, 'fee' => null, 'date' => $m[6], 'time' => $m[7]];
}

function sms_parse_rocket(string $t): array
{
    $M = sms_money_re();
    if (!preg_match('~^Cash[- ]?In\b~i', $t)) {
        if (preg_match('~^(?:Cash[- ]?Out|Send Money|Fund Transfer|Payment|Bill Pay|Recharge)~i', $t)) { return ['error' => 'ineligible_type', 'type' => 'ROCKET_OUTGOING']; }
        return ['error' => 'unsupported_format', 'type' => null];
    }
    if (sms_label_count($t, 'TxnId') > 1) { return ['error' => 'ambiguous_fields', 'type' => null]; }
    $re = '~^Cash[- ]?In from A/C:\s*\*+(\d{2,6})\s+Tk\s*' . $M . '\s*,?\s*(?:Fee:\s*Tk\s*' . $M . '\s*,?\s*)?(?:Your A/C Balance:\s*Tk\s*' . $M . '\s*\.?\s*)?'
        . 'TxnId:\s*(\d+)\s*Date:\s*(\d{2}-[A-Za-z]{3}-\d{2})\s+(\d{1,2}:\d{2}:\d{2}\s*[AaPp][Mm])(?:[\s.].*)?$~i';
    if (!preg_match($re, $t, $m)) { return ['error' => 'incomplete', 'type' => null]; }
    return ['error' => '', 'type' => 'ROCKET_CASH_IN', 'sender_suffix' => $m[1], 'amount' => $m[2], 'fee' => $m[3] !== '' ? $m[3] : null,
        'balance' => $m[4] !== '' ? $m[4] : null, 'trx_id' => $m[5], 'date' => $m[6], 'time' => $m[7]];
}

/** Body date/time (Bangladesh local time) -> 'Y-m-d H:i:s', or null if not a real date. */
function sms_local_datetime(string $prov, string $date, string $time): ?string
{
    if ($prov === 'ROCKET') {
        if (!preg_match('~^(\d{2})-([A-Za-z]{3})-(\d{2})$~', $date, $d) || !preg_match('~^(\d{1,2}):(\d{2}):(\d{2})\s*([AaPp])[Mm]$~', $time, $h)) { return null; }
        $mon = array_search(strtoupper($d[2]), ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'], true);
        if ($mon === false) { return null; }
        $day = (int)$d[1]; $month = $mon + 1; $year = 2000 + (int)$d[3];
        $hh = (int)$h[1]; $mi = (int)$h[2]; $ss = (int)$h[3];
        if ($hh < 1 || $hh > 12) { return null; }
        $hh = $hh % 12 + (strtolower($h[4]) === 'p' ? 12 : 0);
    } else {
        if (!preg_match('~^(\d{2})/(\d{2})/(\d{4})$~', $date, $d) || !preg_match('~^(\d{2}):(\d{2})$~', $time, $h)) { return null; }
        $day = (int)$d[1]; $month = (int)$d[2]; $year = (int)$d[3];
        $hh = (int)$h[1]; $mi = (int)$h[2]; $ss = 0;
    }
    if (!checkdate($month, $day, $year) || $hh > 23 || $mi > 59 || $ss > 59 || $year < 2020) { return null; }
    return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hh, $mi, $ss);
}
