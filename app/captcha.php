<?php
// Server-side puzzle CAPTCHA: single-use, expiring, bound to the session, rate-limited.

function captcha_pool(): array
{
    return ['🌳' => 'Tree', '🎮' => 'Game controller', '🐺' => 'Wolf', '🦊' => 'Fox', '⚡' => 'Lightning', '👑' => 'Crown',
        '🔥' => 'Fire', '🐼' => 'Panda', '🚀' => 'Rocket', '💎' => 'Diamond', '🎯' => 'Target', '🍀' => 'Clover', '🦉' => 'Owl', '🌙' => 'Moon'];
}
function captcha_enabled(string $purpose): bool
{
    return (string)setting('captcha_' . $purpose, '1') === '1';
}
function captcha_new(string $purpose): array
{
    $pool = captcha_pool();
    $keys = array_keys($pool);
    shuffle($keys);
    $opts = array_slice($keys, 0, 6);
    $idx = random_int(0, 5);
    $a = random_int(2, 9);
    $b = random_int(2, 9);
    $token = rand_hex(24);
    q('DELETE FROM captchas WHERE expires_at < ?', [now()]);
    q('INSERT INTO captchas (token_hash,purpose,sid_hash,ans_idx,ans_math,expires_at) VALUES (?,?,?,?,?,?)',
        [hash('sha256', $token), $purpose, hash('sha256', session_id()), $idx, $a + $b, gmdate('Y-m-d H:i:s', time() + 1200)]);
    $options = [];
    foreach ($opts as $i => $sym) { $options[] = ['i' => $i, 'sym' => $sym, 'name' => $pool[$sym]]; }
    return ['token' => $token, 'target' => $opts[$idx], 'target_name' => $pool[$opts[$idx]], 'options' => $options, 'math' => "$a + $b"];
}
/** Returns [bool ok, string error] */
function captcha_verify(string $purpose): array
{
    if (!captcha_enabled($purpose)) { return [true, '']; }
    $ip = client_ip();
    if (rate_count('captcha_fail', $ip, 900) >= 12) {
        return [false, 'Too many failed verification attempts. Please wait a few minutes and try again.'];
    }
    $fail = function (string $m) use ($ip) { rate_hit('captcha_fail', $ip); return [false, $m]; };
    if (post('website') !== '') { return $fail('Verification failed. Please try again.'); } // honeypot
    $token = post('cap_token');
    if (!preg_match('~^[a-f0-9]{48}$~', $token)) { return $fail('Please complete the verification puzzle.'); }
    $h = hash('sha256', $token);
    $row = fetch_one('SELECT * FROM captchas WHERE token_hash=?', [$h]);
    q('DELETE FROM captchas WHERE token_hash=?', [$h]); // single use, always
    if (!$row || $row['purpose'] !== $purpose || !hash_equals($row['sid_hash'], hash('sha256', session_id())) || strtotime($row['expires_at'] . ' UTC') < time()) {
        return $fail('The verification expired. Please solve the new puzzle.');
    }
    $choice = post('cap_choice');
    $math = trim(post('cap_math'));
    $okChoice = $choice !== '' && ctype_digit($choice) && (int)$choice === (int)$row['ans_idx'];
    $okMath = $math !== '' && ctype_digit($math) && (int)$math === (int)$row['ans_math'];
    if (!$okChoice && !$okMath) { return $fail('Wrong answer. Please solve the new puzzle.'); }
    return [true, ''];
}
