<?php
// Key/value site settings (DB) with defaults

function settings_defaults(): array
{
    return [
        'site_name' => 'GAME FOREST',
        'support_whatsapp' => '',
        'support_whatsapp_backup' => '',
        'currency_code' => 'BDT',
        'currency_symbol' => '৳',
        'timezone' => 'Asia/Dhaka',
        'country_code' => '880',
        'phone_mode' => 'bd',
        'retention_days' => '30',
        'max_upload_mb' => '5',
        'captcha_order' => '1',
        'captcha_payment' => '1',
        'registration_open' => '1',
        'wipe_secrets_on_close' => '1',
        'secret_keep_days' => '0',
        'maintenance' => '0',
        'login_max_fail' => '6',
        'default_form_id' => '',
        'use_google_fonts' => '1',
        'avatars' => json_enc(['🌳', '🎮', '🐺', '🦊', '⚡', '👑', '🔥', '🐼', '🚀']),
        'status_labels' => json_enc([]),
        'status_transitions' => '',
        'wa_order_template' => 'Hello {name}, this is GAME FOREST. Regarding your order {order_id} ({game}) — total {total}.',
        'wa_reset_template' => 'Hello GAME FOREST, I need help resetting my website password. My username/phone is: ',
        'wa_support_template' => 'Hello GAME FOREST, I need help with my order {order_id}.',
        'forgot_text' => 'For your security, passwords are reset manually by our team. Message us on WhatsApp from the phone number you registered with and we will verify you and help. Never send your old password to anyone.',
        'order_review_notice' => 'Your order is under review. Our team will contact you on WhatsApp.',
        'last_cleanup_at' => '',
    ];
}

function settings_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = settings_defaults();
        if (defined('GF_INSTALLING') && empty($GLOBALS['GF_DB'])) { return $cache; }
        try {
            foreach (fetch_all('SELECT k,v FROM settings') as $r) { $cache[$r['k']] = $r['v']; }
        } catch (Throwable $e) {
            // table may not exist yet during install
        }
    }
    return $cache;
}
function setting(string $k, $d = null)
{
    $a = settings_all();
    return array_key_exists($k, $a) ? $a[$k] : $d;
}
function setting_json(string $k, array $d = []): array
{
    return json_decode_arr((string)setting($k, ''), $d);
}
function setting_set(string $k, $v): void
{
    $v = is_array($v) ? json_enc($v) : (string)$v;
    q('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [$k, $v]);
    settings_all(true);
}

// ---- Draft/published config documents (design, forms, payment page) -----
function cfg_doc(string $key): ?array
{
    return fetch_one('SELECT * FROM config_docs WHERE doc_key=?', [$key]);
}
function cfg_get(string $key, string $which = 'published'): ?array
{
    $r = cfg_doc($key);
    if (!$r) { return null; }
    $raw = $which === 'draft' ? ($r['draft'] ?? $r['published']) : $r['published'];
    if ($which === 'published' && ($raw === null || $raw === '')) { return null; }
    $v = json_decode((string)$raw, true);
    return is_array($v) ? $v : null;
}
function cfg_save_draft(string $key, array $data): void
{
    q('INSERT INTO config_docs (doc_key,draft,draft_updated_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE draft=VALUES(draft), draft_updated_at=VALUES(draft_updated_at)',
        [$key, json_enc($data), now()]);
}
function cfg_publish(string $key, ?int $adminId, string $note = ''): bool
{
    $r = cfg_doc($key);
    if (!$r || !$r['draft']) { return false; }
    q('UPDATE config_docs SET published=draft, published_at=?, published_by=? WHERE doc_key=?', [now(), $adminId, $key]);
    q('INSERT INTO config_versions (doc_key,body,admin_id,note,created_at) VALUES (?,?,?,?,?)', [$key, $r['draft'], $adminId, substr($note, 0, 250), now()]);
    // keep only the last 50 versions per key
    $old = fetch_all('SELECT id FROM config_versions WHERE doc_key=? ORDER BY id DESC LIMIT 18446744073709551615 OFFSET 50', [$key]);
    if ($old) {
        $ids = array_column($old, 'id');
        q('DELETE FROM config_versions WHERE id IN (' . db_in($ids) . ')', $ids);
    }
    return true;
}
function cfg_has_unpublished(string $key): bool
{
    $r = cfg_doc($key);
    return $r && $r['draft'] !== null && $r['draft'] !== $r['published'];
}
