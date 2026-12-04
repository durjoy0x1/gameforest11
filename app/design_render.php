<?php
// Storefront rendering: icons, helpers and one renderer per section type.

/** Small inline SVG icon set (no external requests, CSP-safe). */
function icon(string $name, string $cls = 'ic'): string
{
    static $p = [
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'chev' => '<path d="M9 6l6 6-6 6"/>',
        'chevl' => '<path d="M15 6l-6 6 6 6"/>',
        'down' => '<path d="M6 9l6 6 6-6"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'moon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
        'home' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
        'bolt' => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
        'logout' => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h11"/>',
        'bag' => '<path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>',
        'eye' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'check' => '<path d="M5 12l5 5 9-10"/>',
        'gamepad' => '<path d="M6 9h12a4 4 0 0 1 4 4v2a3 3 0 0 1-5.4 1.8L15 15H9l-1.6 1.8A3 3 0 0 1 2 15v-2a4 4 0 0 1 4-4z"/><path d="M7 12v3M5.5 13.5h3"/><circle cx="16" cy="12.5" r=".6" fill="currentColor"/><circle cx="18" cy="14" r=".6" fill="currentColor"/>',
        'play' => '<path d="M7 4.5v15l13-7.5z" fill="currentColor"/>',
        'brush' => '<path d="M14.5 4.5l5 5L11 18l-5-5z"/><path d="M6 13c-2 0-3 1.5-3 3.5S2 20 2 20s3.5 0 5-1.5S8 15 6 13z" fill="currentColor"/>',
        'film' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 4v16M17 4v16M3 9h4M3 15h4M17 9h4M17 15h4"/>',
        'video' => '<rect x="2" y="6" width="14" height="12" rx="2"/><path d="M16 10l6-3v10l-6-3z"/>',
        'code' => '<path d="M8 7l-5 5 5 5M16 7l5 5-5 5M13.5 5l-3 14"/>',
        'card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
        'target' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5" fill="currentColor"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13 7l4 4"/>',
        'gift' => '<rect x="3" y="9" width="18" height="12" rx="1"/><path d="M3 13h18M12 9v12"/><path d="M12 9C9 9 7 4 9.5 4S12 9 12 9s.5-5 2.5-5S15 9 12 9z"/>',
        'music' => '<path d="M9 18V5l11-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/>',
        'tv' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M8 22h8M10 10v5l4-2.5z"/>',
        'chat' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
        'star' => '<path d="M12 3l2.8 5.8 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.3l1-6.2L3 9.7l6.2-.9z"/>',
        'rocket' => '<path d="M5 15c-1.5 1.5-2 5-2 5s3.5-.5 5-2"/><path d="M9 15l-3-3c2-6 7-9 14-9 0 7-3 12-9 14z"/><circle cx="15" cy="9" r="1.5"/>',
        'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15 9a4 4 0 0 1 0 6M18 6a8 8 0 0 1 0 12"/>',
    ];
    if ($name === 'whatsapp') {
        return '<svg class="' . e($cls) . '" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.8-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.1 5.1 0 0 0 1.1 2.7 11.6 11.6 0 0 0 4.4 3.9c1.6.7 2.3.8 3.1.6a2.7 2.7 0 0 0 1.8-1.3 2.2 2.2 0 0 0 .2-1.3c-.1-.1-.3-.2-.5-.3z"/></svg>';
    }
    $social = [
        'facebook' => '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v2H8v4h2v8h4v-8h3l1-4h-4V8z"/>',
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.5" cy="6.5" r="1.3"/>',
        'youtube' => '<path d="M22 8.2a3 3 0 0 0-2.1-2.1C18 5.6 12 5.6 12 5.6s-6 0-7.9.5A3 3 0 0 0 2 8.2 31 31 0 0 0 1.6 12 31 31 0 0 0 2 15.8a3 3 0 0 0 2.1 2.1c1.9.5 7.9.5 7.9.5s6 0 7.9-.5a3 3 0 0 0 2.1-2.1 31 31 0 0 0 .4-3.8 31 31 0 0 0-.4-3.8zM10 15V9l5.2 3z"/>',
        'tiktok' => '<path d="M16 3c.4 2.4 1.9 4 4 4.3v3.2a7.4 7.4 0 0 1-4-1.3v6.3A5.5 5.5 0 1 1 10.5 10v3.3a2.3 2.3 0 1 0 2.3 2.2V3z"/>',
        'telegram' => '<path d="M21.5 4.3L2.9 11.5c-1.3.5-1.2 1.2-.2 1.5l4.8 1.5 1.8 5.6c.2.6.4.8.9.8.4 0 .6-.2.9-.4l2.3-2.2 4.7 3.5c.9.5 1.5.2 1.7-.8l3.1-14.5c.3-1.3-.5-1.9-1.4-1.2zM9 14.1l9.4-5.9c.4-.3.8-.1.5.2l-7.9 7.2-.3 3.2z"/>',
    ];
    if (isset($social[$name])) { return '<svg class="' . e($cls) . '" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">' . $social[$name] . '</svg>'; }
    return '<svg class="' . e($cls) . '" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . ($p[$name] ?? '') . '</svg>';
}

/** The brand's pine-tree mark. */
function brand_mark(): string
{
    return '<svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true"><path class="t2" d="M42 6 27 31h7l-10 16h15v13h6V47h15L50 31h7L42 6z"/><path class="t1" d="M22 4 6 30h8L3 47h17v13h6V47h5L22 4z"/></svg>';
}

/** Map an admin "icon" value (icon name or old emoji) to an SVG icon; returns '' when it is free text. */
function icon_name(string $v): string
{
    static $emoji = ['🎮' => 'gamepad', '▶' => 'play', '▶️' => 'play', '🖌' => 'brush', '🖌️' => 'brush', '🎞' => 'film', '🎞️' => 'film', '🎥' => 'video', '</>' => 'code',
        '🎬' => 'film', '📺' => 'tv', '🎧' => 'music', '🛡' => 'shield', '🛡️' => 'shield', '⚡' => 'bolt', '💬' => 'chat', '💳' => 'card', '🎯' => 'target',
        '📝' => 'edit', '💸' => 'card', '🎁' => 'gift', '⭐' => 'star', '★' => 'star', '🚀' => 'rocket', '✔' => 'check', '📢' => 'megaphone'];
    static $names = ['gamepad', 'play', 'brush', 'film', 'video', 'code', 'card', 'target', 'edit', 'gift', 'music', 'tv', 'chat', 'star', 'rocket', 'shield', 'bolt',
        'check', 'megaphone', 'user', 'clock', 'globe', 'bag', 'search', 'home', 'whatsapp', 'facebook', 'instagram', 'youtube', 'tiktok', 'telegram'];
    $v = trim($v);
    if (isset($emoji[$v])) { return $emoji[$v]; }
    return in_array(strtolower($v), $names, true) ? strtolower($v) : '';
}
/** Render an icon value: SVG for known names/emoji, otherwise the text itself. */
function icon_value(string $v, string $fallback = 'star'): string
{
    $n = icon_name($v !== '' ? $v : $fallback);
    return $n !== '' ? icon($n, 'ic big') : e($v);
}
function game_art_kind(array $g): string
{
    $s = strtolower(($g['slug'] ?? '') . ' ' . ($g['name'] ?? ''));
    $map = ['shooter' => ['call of duty', 'codm', 'call-of-duty', 'valorant', 'cod', 'blood strike', 'delta force', 'apex', 'standoff', 'warzone', 'cs'],
        'royale' => ['pubg', 'battleground', 'fortnite', 'bgmi', 'farlight'],
        'fire' => ['free fire', 'free-fire', 'freefire', 'ff '],
        'moba' => ['mobile legends', 'mobile-legends', 'mlbb', 'honor of kings', 'wild rift', 'dota', 'league'],
        'blocks' => ['roblox', 'minecraft'],
        'fantasy' => ['genshin', 'honkai', 'star rail', 'wuthering', 'zenless', 'arknights', 'neverness', 'love and deepspace', 'where winds'],
        'football' => ['efootball', 'fifa', 'fc mobile', 'fc 2', 'football', 'pes'],
        'strategy' => ['clash', 'royale clash', 'rise of kingdoms', 'lords mobile', 'whiteout']];
    foreach ($map as $k => $words) { foreach ($words as $w) { if (strpos(' ' . $s . ' ', $w) !== false) { return $k; } } }
    return 'generic';
}
function game_art_url(array $g): string { return asset('img/art/game-' . game_art_kind($g) . '.svg'); }
function pack_art_url(array $p, array $g): string
{
    $s = strtolower(($p['name'] ?? '') . ' ' . ($p['description'] ?? ''));
    $gn = strtolower(($g['name'] ?? '') . ' ' . ($g['slug'] ?? ''));
    $k = 'coins';
    if (preg_match('~pass|membership|card|upgrade|subscription|weekly|monthly|elite|prime~', $s)) { $k = 'pass'; }
    elseif (preg_match('~robux~', $s) || strpos($gn, 'roblox') !== false) { $k = 'hexcoin'; }
    elseif (preg_match('~diamond|dia\b~', $s) || preg_match('~free fire|mobile legends|mlbb~', $gn)) { $k = (int)preg_replace('~\D~', '', $s) >= 500 ? 'diamonds' : 'diamond'; }
    elseif (preg_match('~gem|primo|crystal|shard|jade|lunite|oneiric|polychrome|astrite~', $s) || game_art_kind($g) === 'fantasy') { $k = 'gem'; }
    elseif (preg_match('~gift|voucher|code~', $s)) { $k = 'giftcard'; }
    elseif (preg_match('~(\d+)~', $s, $m) && (int)$m[1] < 100) { $k = 'coin'; }
    return asset('img/art/' . $k . '.svg');
}

function support_wa(): string { return trim((string)setting('support_whatsapp', '')); }
function support_wa_link(string $text = ''): string
{
    $wa = support_wa();
    return $wa === '' ? '' : wa_link($wa, $text !== '' ? $text : tx('wa.hello'));
}

// ---- generic element helpers (used by the visual editor too) ----
function d_show(array $S, string $k, bool $edit): bool
{
    $e = $S['els'][$k] ?? null;
    if (!$e) { return false; }
    return !empty($e['show']) || $edit;
}
function d_attr(array $S, string $k, bool $edit, string $cls = ''): string
{
    $e = $S['els'][$k] ?? [];
    $c = trim($cls . ' el-' . $k . (empty($e['show']) ? ' is-off' : '') . (!empty($e['hide_m']) ? ' hide-m' : ''));
    return ' id="e-' . e($S['id']) . '-' . e($k) . '" class="' . e($c) . '"' . ($edit ? ' data-gf-sec="' . e($S['id']) . '" data-gf-el="' . e($k) . '"' : '');
}
function d_text(array $S, string $k): string { return e($S['els'][$k]['text'] ?? ''); }
function d_sec_open(array $S, string $cls, bool $edit): string
{
    $c = 'gf-sec gf-' . $S['type'] . ' ' . $cls . ($S['width'] === 'full' ? ' full' : '') . (!empty($S['hide_d']) ? ' hide-d' : '') . (!empty($S['hide_t']) ? ' hide-t' : '')
        . (!empty($S['hide_m']) ? ' hide-m' : '') . (empty($S['visible']) ? ' is-off' : '') . ($S['bg'] !== '' || $S['bg_image'] !== '' ? ' has-bg' : '');
    $a = ($S['anchor'] ?? '') !== '' ? '<span class="sec-anchor" id="' . e($S['anchor']) . '"></span>' : '';
    return '<section id="sec-' . e($S['id']) . '" class="' . e(trim($c)) . '"' . ($edit ? ' data-gf-sec="' . e($S['id']) . '" data-gf-el=""' : '') . '>' . $a;
}
function d_button(array $S, string $k, bool $edit, string $cls = 'btn primary lg', bool $arrow = true, string $fallback = ''): string
{
    if (!d_show($S, $k, $edit) || trim($S['els'][$k]['text'] ?? '') === '') { return ''; }
    $e = $S['els'][$k];
    $href = $e['url'] !== '' ? link_url($e['url']) : ($fallback !== '' ? $fallback : '#');
    $ext = preg_match('~^https?://~', $href) ? ' target="_blank" rel="noopener"' : '';
    return '<a href="' . e($href) . '"' . d_attr($S, $k, $edit, $cls) . $ext . '>' . e($e['text']) . ($arrow ? icon('chev') : '') . '</a>';
}
function d_text_el(array $S, string $k, bool $edit, string $tag = 'p', string $cls = ''): string
{
    if (!d_show($S, $k, $edit)) { return ''; }
    if (trim($S['els'][$k]['text'] ?? '') === '' && !$edit) { return ''; }
    $txt = trim($S['els'][$k]['text'] ?? '') === '' ? ($edit ? '·' : '') : d_text($S, $k);
    return '<' . $tag . d_attr($S, $k, $edit, $cls) . '>' . $txt . '</' . $tag . '>';
}
function d_img(array $S, string $k, bool $edit, string $cls = ''): string
{
    if (!d_show($S, $k, $edit)) { return ''; }
    $img = $S['els'][$k];
    $src = media_url($img['src'] ?? '');
    if ($src === '') { return $edit ? '<div' . d_attr($S, $k, $edit, $cls . ' img-ph') . '>' . e(tx('editor.image_ph')) . '</div>' : ''; }
    return '<img' . d_attr($S, $k, $edit, $cls) . ' src="' . e($src) . '" alt="' . e($img['alt'] ?? '') . '" loading="lazy">';
}
/** Section heading row: title with accent bar, sub-heading and an optional button on the right. */
function d_head(array $S, bool $edit, bool $withBtn = true): string
{
    $t = d_text_el($S, 'heading', $edit, 'h2', 'sec-title') . (isset($S['els']['sub']) ? d_text_el($S, 'sub', $edit, 'p', 'sec-sub') : '');
    $b = ($withBtn && isset($S['els']['btn'])) ? d_button($S, 'btn', $edit, 'btn outline', true) : '';
    if ($t === '' && $b === '') { return ''; }
    return '<div class="sec-head"><div class="sec-head-l">' . $t . '</div>' . $b . '</div>';
}

function design_ctx(): array
{
    static $ctx = null;
    if ($ctx === null) {
        $ctx = ['games' => [], 'packs' => []];
        try {
            $ctx['games'] = fetch_all('SELECT id,slug,name,short_desc,logo,banner,emoji,badge FROM games WHERE is_published=1 ORDER BY sort_order,id');
            $ctx['packs'] = fetch_all('SELECT p.id,p.name,p.price,p.image,p.badge,p.description,g.slug,g.name AS game_name,g.logo,g.emoji FROM packs p JOIN games g ON g.id=p.game_id
                WHERE p.is_featured=1 AND p.is_available=1 AND ' . pack_public_sql('p') . ' AND g.is_published=1 ORDER BY g.sort_order,g.id,p.sort_order,p.id');
        } catch (Throwable $e) { /* during install */ }
    }
    return $ctx;
}
/** Stable pleasant gradient for a name (used when a game has no logo yet). */
function tile_gradient(string $name): string
{
    $pal = [['#16a34a', '#065f46'], ['#7c3aed', '#4c1d95'], ['#f97316', '#b91c1c'], ['#0ea5e9', '#1e3a8a'], ['#eab308', '#a16207'], ['#ec4899', '#7e22ce'], ['#14b8a6', '#0f766e'], ['#64748b', '#1e293b']];
    $c = $pal[abs(crc32($name)) % count($pal)];
    return 'background:linear-gradient(135deg,' . $c[0] . ',' . $c[1] . ')';
}
function game_icon_html(array $g, string $cls = 'gicon'): string
{
    $m = media_url($g['logo'] ?? '');
    if ($m !== '') { return '<img class="' . e($cls) . '" src="' . e($m) . '" alt="' . e($g['name'] ?? '') . '" loading="lazy">'; }
    return '<img class="' . e($cls) . ' art" src="' . e(game_art_url($g)) . '" alt="' . e($g['name'] ?? '') . '" loading="lazy">';
}
function pack_icon_html(array $p, array $g, string $cls = 'picon'): string
{
    $m = media_url($p['image'] ?? '');
    if ($m !== '') { return '<img class="' . e($cls) . '" src="' . e($m) . '" alt="" loading="lazy">'; }
    return '<img class="' . e($cls) . '" src="' . e(pack_art_url($p, $g)) . '" alt="" loading="lazy">';
}
function card_icon_html(array $it, string $cls = 'cicon'): string
{
    $m = media_url($it['image'] ?? '');
    if ($m !== '') { return '<img class="' . e($cls) . ' has-img" src="' . e($m) . '" alt="" loading="lazy">'; }
    $c = ($it['color'] ?? '') !== '' ? $it['color'] : 'var(--accent)';
    return '<span class="' . e($cls) . '" style="--c:' . e($c) . '" aria-hidden="true">' . icon_value((string)($it['icon'] ?? '')) . '</span>';
}

function design_render_sections(array $d, bool $edit = false): string
{
    $out = '';
    foreach ($d['sections'] as $S) {
        if (empty($S['visible']) && !$edit) { continue; }
        $fn = 'sec_render_' . $S['type'];
        if (function_exists($fn)) { $out .= $fn($S, $edit); }
    }
    return $out;
}

function sec_render_hero(array $S, bool $edit): string
{
    $ctx = design_ctx();
    $o = $S['opts'];
    $h = d_sec_open($S, 'hero', $edit) . '<div class="wrap"><div class="hero-box style-' . e($o['style'] ?? 'card') . ' side-' . e($o['image_side'] ?? 'right') . '">';
    $h .= '<div class="hero-copy">' . d_text_el($S, 'eyebrow', $edit, 'p', 'eyebrow');
    if (d_show($S, 'title', $edit) || d_show($S, 'title2', $edit)) {
        $h .= '<h1 class="hero-title">' . d_text_el($S, 'title', $edit, 'span', 'ht1') . ' ' . d_text_el($S, 'title2', $edit, 'span', 'ht2') . '</h1>';
    }
    $h .= d_text_el($S, 'tagline', $edit, 'p', 'hero-tagline') . d_text_el($S, 'sub', $edit, 'p', 'hero-sub');
    $h .= '<div class="hero-actions">' . d_button($S, 'btn', $edit, 'btn primary lg') . d_button($S, 'btn2', $edit, 'btn ghost lg', false, support_wa_link()) . '</div></div>';
    $h .= '<div class="hero-art">';
    $src = media_url($S['els']['img']['src'] ?? '');
    if ($src !== '' && d_show($S, 'img', $edit)) {
        $h .= '<img' . d_attr($S, 'img', $edit, 'hero-img') . ' src="' . e($src) . '" alt="' . e($S['els']['img']['alt'] ?? '') . '">';
    } elseif (($o['art'] ?? 'controller') === 'games' && $ctx['games']) {
        $h .= '<div' . d_attr($S, 'img', $edit, 'hero-cluster') . '>';
        foreach (array_slice($ctx['games'], 0, 4) as $i => $g) { $h .= '<div class="hc hc' . $i . '">' . game_icon_html($g, 'gicon xl') . '</div>'; }
        $h .= '</div>';
    } elseif (($o['art'] ?? 'controller') !== 'none') {
        $h .= '<img' . d_attr($S, 'img', $edit, 'hero-img hero-default') . ' src="' . e(asset('img/hero-controller.svg')) . '" alt="">';
    }
    $h .= '</div><span class="hero-leaf l1"></span><span class="hero-leaf l2"></span></div></div></section>';
    return $h;
}

function sec_render_services(array $S, bool $edit): string
{
    $h = d_sec_open($S, '', $edit) . '<div class="wrap">' . d_head($S, $edit, false) . '<div class="gf-grid svc-grid">';
    $ctx = design_ctx();
    foreach ($S['list'] as $i => $it) {
        $c = ($it['color'] ?? '') !== '' ? $it['color'] : 'var(--accent)';
        $url = ($it['url'] ?? '') !== '' ? link_url($it['url']) : '#';
        $h .= '<a class="svc-card" href="' . e($url) . '" style="--c:' . e($c) . '">'
            . '<span class="svc-icon" aria-hidden="true">' . icon_value($it['icon']) . '</span>'
            . '<span class="svc-body"><strong>' . e($it['title']) . '</strong><span>' . e($it['text']) . '</span>'
            . ($it['link_text'] !== '' ? '<em>' . e($it['link_text']) . icon('arrow') . '</em>' : '') . '</span>';
        $img = media_url($it['image'] ?? '');
        if ($img !== '') { $h .= '<img class="svc-art" src="' . e($img) . '" alt="" loading="lazy">'; }
        elseif ($i === 0 && $ctx['games']) {
            $h .= '<span class="svc-stack">';
            foreach (array_slice($ctx['games'], 0, 3) as $g) { $h .= game_icon_html($g, 'gicon sm'); }
            $h .= '</span>';
        } else { $h .= '<span class="svc-ghost" aria-hidden="true">' . icon_value($it['icon']) . '</span>'; }
        $h .= '</a>';
    }
    return $h . '</div></div></section>';
}

function sec_render_games(array $S, bool $edit): string
{
    $ctx = design_ctx();
    $style = $S['opts']['style'] ?? 'icons';
    $h = d_sec_open($S, '', $edit) . '<div class="wrap">' . d_head($S, $edit) . '<div class="gf-grid game-grid style-' . e($style) . '">';
    foreach (array_slice($ctx['games'], 0, (int)($S['opts']['limit'] ?? 8)) as $g) { $h .= game_card_html($g, $style, !empty($S['opts']['show_desc'])); }
    if (!$ctx['games']) { $h .= '<p class="empty">' . e(tx('games.empty')) . '</p>'; }
    return $h . '</div></div></section>';
}
function game_card_html(array $g, string $style, bool $desc): string
{
    $badge = ($g['badge'] ?? '') !== '' ? '<span class="badge">' . e($g['badge']) . '</span>' : '';
    if ($style === 'posters') {
        $art = media_url($g['banner'] ?? '') ?: media_url($g['logo'] ?? '');
        $img = '<img src="' . e($art !== '' ? $art : game_art_url($g)) . '" alt="" loading="lazy">';
        return '<a class="gposter" href="' . e(url('game/' . $g['slug'])) . '" data-name="' . e(mb_strtolower($g['name'])) . '">' . $badge . '<span class="gp-art">' . $img . '</span><span class="gname">' . e($g['name']) . '</span>'
            . ($desc && ($g['short_desc'] ?? '') !== '' ? '<span class="gdesc">' . e($g['short_desc']) . '</span>' : '') . '</a>';
    }
    return '<a class="gtile" href="' . e(url('game/' . $g['slug'])) . '" data-name="' . e(mb_strtolower($g['name'])) . '">' . $badge . game_icon_html($g, 'gicon') . '<span class="gname">' . e($g['name']) . '</span>'
        . ($desc && ($g['short_desc'] ?? '') !== '' ? '<span class="gdesc">' . e($g['short_desc']) . '</span>' : '') . '</a>';
}

function sec_render_featured(array $S, bool $edit): string
{
    $ctx = design_ctx();
    $h = d_sec_open($S, '', $edit) . '<div class="wrap">' . d_head($S, $edit) . '<div class="gf-grid pkg-grid">';
    foreach (array_slice($ctx['packs'], 0, (int)($S['opts']['limit'] ?? 8)) as $p) {
        $g = ['logo' => $p['logo'], 'emoji' => $p['emoji'], 'name' => $p['game_name']];
        $h .= '<a class="pkg-card" href="' . e(url('game/' . $p['slug'])) . '#pack-' . (int)$p['id'] . '">' . ($p['badge'] !== '' ? '<span class="ribbon">' . e($p['badge']) . '</span>' : '')
            . pack_icon_html($p, $g) . '<span class="pkg-main"><b>' . e($p['name']) . '</b><small>' . e($p['game_name']) . '</small></span>'
            . '<span class="pkg-foot"><span class="price">' . e(money($p['price'])) . '</span><span class="go">' . e(tx('common.buy_now')) . icon('arrow') . '</span></span></a>';
    }
    if (!$ctx['packs']) { $h .= '<p class="empty">' . e(tx('featured.empty')) . '</p>'; }
    return $h . '</div></div></section>';
}

function sec_render_cards(array $S, bool $edit): string
{
    $style = $S['opts']['style'] ?? 'product';
    $h = d_sec_open($S, '', $edit) . '<div class="wrap">' . d_head($S, $edit) . '<div class="gf-grid cards-grid style-' . e($style) . '">';
    foreach ($S['list'] as $it) {
        $url = ($it['url'] ?? '') !== '' ? link_url($it['url']) : support_wa_link(tx('wa.want', ['item' => $it['title']]));
        if ($url === '') { $url = '#'; }
        $ext = preg_match('~^https?://~', $url) ? ' target="_blank" rel="noopener"' : '';
        $badge = ($it['badge'] ?? '') !== '' ? '<span class="ribbon">' . e($it['badge']) . '</span>' : '';
        $btn = ($it['btn_text'] ?? '') !== '' ? '<span class="go">' . e($it['btn_text']) . icon('arrow') . '</span>' : '';
        if ($style === 'service') {
            $h .= '<a class="scard" href="' . e($url) . '"' . $ext . '>' . $badge . card_icon_html($it) . '<span class="sc-body"><strong>' . e($it['title']) . '</strong><span>' . e($it['text']) . '</span>'
                . ($it['price'] !== '' ? '<b class="price">' . e($it['price']) . '</b>' : '') . $btn . '</span></a>';
        } else {
            $h .= '<a class="pcard" href="' . e($url) . '"' . $ext . '>' . $badge . card_icon_html($it) . '<strong>' . e($it['title']) . '</strong>'
                . ($it['text'] !== '' ? '<span class="pc-text">' . e($it['text']) . '</span>' : '') . ($it['price'] !== '' ? '<b class="price">' . e($it['price']) . '</b>' : '') . $btn . '</a>';
        }
    }
    if (!$S['list'] && $edit) { $h .= '<p class="empty">' . e(tx('editor.add_cards')) . '</p>'; }
    return $h . '</div></div></section>';
}

function sec_render_features(array $S, bool $edit): string
{
    $h = d_sec_open($S, '', $edit) . '<div class="wrap">' . d_head($S, $edit, false) . '<div class="gf-grid feat-grid">';
    foreach ($S['list'] as $it) {
        $h .= '<div class="feat"><span class="feat-ic" aria-hidden="true">' . icon_value($it['icon'], 'check') . '</span><span><strong>' . e($it['title']) . '</strong><small>' . e($it['text']) . '</small></span></div>';
    }
    return $h . '</div></div></section>';
}

function sec_render_banner(array $S, bool $edit): string
{
    $h = d_sec_open($S, '', $edit) . '<div class="wrap">' . d_head($S, $edit, false);
    $slides = '';
    $n = 0;
    foreach ($S['list'] as $sl) {
        $src = media_url($sl['src'] ?? '');
        if ($src === '' && !$edit) { continue; }
        $n++;
        $inner = $src !== '' ? '<img src="' . e($src) . '" alt="' . e($sl['alt'] ?? '') . '"' . ($n > 1 ? ' loading="lazy"' : '') . '>' : '<span class="ph">' . e(tx('editor.banner_ph')) . '</span>';
        $link = clean_link($sl['url'] ?? '');
        $slides .= '<div class="slide">' . ($link !== '' ? '<a href="' . e(link_url($link)) . '">' . $inner . '</a>' : $inner) . '</div>';
    }
    if ($n === 0) { return $edit ? $h . '<p class="empty">' . e(tx('editor.banner_ph')) . '</p></div></section>' : ''; }
    $h .= '<div class="slider-wrap" data-slider data-autoplay="' . (int)($S['opts']['autoplay'] ?? 0) . '"><div class="slider">' . $slides . '</div>';
    if ($n > 1) {
        $h .= '<button type="button" class="sl-btn prev" data-sl="-1" aria-label="Previous">' . icon('chevl') . '</button><button type="button" class="sl-btn next" data-sl="1" aria-label="Next">' . icon('chev') . '</button><div class="dots">';
        for ($i = 0; $i < $n; $i++) { $h .= '<button type="button" data-dot="' . $i . '" aria-label="Slide ' . ($i + 1) . '"' . ($i === 0 ? ' class="on"' : '') . '></button>'; }
        $h .= '</div>';
    }
    return $h . '</div></div></section>';
}

function sec_render_text(array $S, bool $edit): string
{
    $img = d_img($S, 'img', $edit, 'text-img');
    $h = d_sec_open($S, '', $edit) . '<div class="wrap' . ($img !== '' ? '' : ' narrow') . '"><div class="text-box' . ($img !== '' ? ' with-img' : '') . '"><div>' . d_text_el($S, 'heading', $edit, 'h2', 'sec-title');
    if (d_show($S, 'body', $edit)) { $h .= '<div' . d_attr($S, 'body', $edit, 'richtext') . '>' . render_text_block($S['els']['body']['text'] ?? '') . '</div>'; }
    return $h . d_button($S, 'btn', $edit) . '</div>' . $img . '</div></div></section>';
}

function sec_render_steps(array $S, bool $edit): string
{
    $h = d_sec_open($S, '', $edit) . '<div class="wrap">' . d_head($S, $edit, false) . '<div class="gf-grid step-grid">';
    foreach ($S['list'] as $i => $st) {
        $h .= '<div class="step-card"><span class="step-n">' . ($i + 1) . '</span>' . (($st['icon'] ?? '') !== '' ? '<span class="step-ic" aria-hidden="true">' . icon_value($st['icon']) . '</span>' : '')
            . '<strong>' . e($st['title'] ?? '') . '</strong><span>' . e($st['text'] ?? '') . '</span></div>';
    }
    return $h . '</div></div></section>';
}

function sec_render_cta(array $S, bool $edit): string
{
    $img = d_img($S, 'img', $edit, 'cta-img');
    $h = d_sec_open($S, '', $edit) . '<div class="wrap"><div class="cta-box"><div class="cta-copy">' . d_text_el($S, 'heading', $edit, 'h2', 'sec-title') . d_text_el($S, 'body', $edit, 'p', 'sec-sub') . '</div>';
    if (d_show($S, 'btn', $edit) && trim($S['els']['btn']['text'] ?? '') !== '') {
        $e = $S['els']['btn'];
        $href = $e['url'] !== '' ? link_url($e['url']) : (support_wa_link() ?: '#');
        $h .= '<a href="' . e($href) . '"' . d_attr($S, 'btn', $edit, 'btn wa lg') . ' target="_blank" rel="noopener">' . ($e['url'] === '' ? icon('whatsapp') : '') . e($e['text']) . '</a>';
    }
    return $h . $img . '</div></div></section>';
}
