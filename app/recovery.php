<?php
// Admin password recovery: personal security questions.
// Answers are normalised (case, spaces and punctuation ignored) and stored only as
// password hashes, so nobody — not even someone with database access — can read them.

const GF_RECOVERY_QUESTION_COUNT = 3;
const GF_RECOVERY_MAX_FAILS = 5;          // wrong attempts per account…
const GF_RECOVERY_FAIL_WINDOW = 86400;    // …within 24 hours locks recovery for that account

function recovery_presets(): array
{
    return [
        'nid' => 'What is your national ID card number?',
        'first_phone' => 'What was the name/model of your first mobile phone?',
        'first_sim' => 'What was the number of your first SIM card?',
        'birth_place' => 'In which town or village were you born?',
        'primary_school' => 'What was the name of your primary school?',
        'childhood_nick' => 'What was your childhood nickname?',
        'best_friend' => 'What is the first name of your childhood best friend?',
        'first_game' => 'What was the first video game you played?',
        'father_mid' => "What is your father's middle name?",
        'custom' => 'Write my own question…',
    ];
}

/** Creates the table on first use so existing installs need no manual SQL. */
function recovery_ensure_table(): void
{
    static $done = false;
    if ($done) { return; }
    db_ddl("CREATE TABLE IF NOT EXISTS admin_recovery (
        admin_id INT UNSIGNED NOT NULL PRIMARY KEY,
        questions TEXT NOT NULL,
        answer_hashes TEXT NOT NULL,
        updated_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/** "Nokia 1100" == "nokia-1100" == " NOKIA1100 ". Keeps letters/digits of any script. */
function recovery_normalize(string $answer): string
{
    $a = mb_strtolower(trim($answer), 'UTF-8');
    return (string)preg_replace('~[^\p{L}\p{M}\p{N}]+~u', '', $a);
}

function recovery_get(int $adminId): ?array
{
    recovery_ensure_table();
    $r = fetch_one('SELECT * FROM admin_recovery WHERE admin_id=?', [$adminId]);
    if (!$r) { return null; }
    $qs = json_decode_arr($r['questions']);
    $hs = json_decode_arr($r['answer_hashes']);
    if (count($qs) !== GF_RECOVERY_QUESTION_COUNT || count($hs) !== GF_RECOVERY_QUESTION_COUNT) { return null; }
    return ['questions' => array_values($qs), 'hashes' => array_values($hs), 'updated_at' => $r['updated_at']];
}

function recovery_is_set(int $adminId): bool
{
    return recovery_get($adminId) !== null;
}

/** @param array $items list of ['q' => question text, 'a' => raw answer] */
function recovery_save(int $adminId, array $items): void
{
    recovery_ensure_table();
    $qs = [];
    $hs = [];
    foreach ($items as $it) {
        $qs[] = $it['q'];
        $hs[] = password_hash(recovery_normalize($it['a']), PASSWORD_DEFAULT);
    }
    q('REPLACE INTO admin_recovery (admin_id,questions,answer_hashes,updated_at) VALUES (?,?,?,?)',
        [$adminId, json_enc($qs), json_enc($hs), now()]);
}

function recovery_delete(int $adminId): void
{
    recovery_ensure_table();
    q('DELETE FROM admin_recovery WHERE admin_id=?', [$adminId]);
}

/**
 * Questions to show for a username. For unknown usernames or accounts without
 * recovery set up we return stable decoy questions, so the form never reveals
 * which admin usernames exist.
 */
function recovery_questions_for(string $username): array
{
    $a = $username !== '' ? fetch_one('SELECT id FROM admins WHERE username=? AND active=1', [$username]) : null;
    $r = $a ? recovery_get((int)$a['id']) : null;
    if ($r) { return $r['questions']; }
    $pool = array_values(array_diff_key(recovery_presets(), ['custom' => 1]));
    $seed = hexdec(substr(hash_hmac('sha256', strtolower($username), (string)cfg('app_key', 'gf')), 0, 7));
    $out = [];
    while (count($out) < GF_RECOVERY_QUESTION_COUNT) {
        $q = $pool[$seed % count($pool)];
        if (!in_array($q, $out, true)) { $out[] = $q; }
        $seed = intdiv($seed, 3) + 7919;
    }
    return $out;
}

/** True only if the account exists, is active, has recovery set up and ALL answers match. */
function recovery_verify(string $username, array $answers): ?array
{
    $a = $username !== '' ? fetch_one('SELECT * FROM admins WHERE username=? AND active=1', [$username]) : null;
    $r = $a ? recovery_get((int)$a['id']) : null;
    $hashes = $r ? $r['hashes'] : array_fill(0, GF_RECOVERY_QUESTION_COUNT, dummy_hash());
    $ok = true;
    for ($i = 0; $i < GF_RECOVERY_QUESTION_COUNT; $i++) {
        $raw = $answers[$i] ?? '';
        $given = recovery_normalize(is_string($raw) ? mb_substr($raw, 0, 150) : '');
        // verify every answer (no early exit) so timing does not reveal which one was wrong
        if (!password_verify($given, $hashes[$i]) || $given === '') { $ok = false; }
    }
    return ($ok && $a && $r) ? $a : null;
}
