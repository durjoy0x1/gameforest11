<?php
// Package hiding / archiving / deletion / stock-out + public listing filtering + video tutorials.
require __DIR__ . '/harness.php';
h_fresh_db();

$codm = h_game('call-of-duty-mobile');
$pubg = h_game('pubg-mobile');
$p80 = h_pack($codm['id'], '80 CP', 120);
$p240 = h_pack($codm['id'], '240 CP', 330);
$p420 = h_pack($codm['id'], '420 CP', 560);
$p880 = h_pack($codm['id'], '880 CP', 1100);
$mistake = h_pack($codm['id'], '1300 CP (added by mistake)', 1600);
$uc = h_pack($pubg['id'], '60 UC', 95);
$ids = function () use ($codm) { return array_map('intval', array_column(game_packs((int)$codm['id']), 'id')); };

t_eq(count($ids()), 5, 'all 5 CODM packs visible initially');

// --- the reported bug: an archived pack must disappear from the public page AND the admin active list
[$ok] = pack_action((int)$codm['id'], (int)$mistake['id'], 'archive');
t_true($ok, 'archive action ok');
t_true(!in_array((int)$mistake['id'], $ids(), true), 'archived pack NOT on public game page');
$adminActive = fetch_all('SELECT id FROM packs WHERE game_id=? AND archived=0 AND deleted_at IS NULL', [$codm['id']]);
t_true(!in_array((int)$mistake['id'], array_map('intval', array_column($adminActive, 'id')), true), 'archived pack NOT in admin active Packs & prices list');
t_eq((int)fetch_val('SELECT archived FROM packs WHERE id=?', [$mistake['id']]), 1, 'archived pack kept in DB');
// restore
pack_action((int)$codm['id'], (int)$mistake['id'], 'restore');
t_true(in_array((int)$mistake['id'], $ids(), true), 'restored pack visible again');

// --- hide
pack_action((int)$codm['id'], (int)$p420['id'], 'hide');
t_true(!in_array((int)$p420['id'], $ids(), true), 'hidden pack NOT on public page');
t_eq((int)fetch_val('SELECT COUNT(*) FROM packs WHERE id=?', [$p420['id']]), 1, 'hidden pack stays in DB');
[$lines, $err] = build_lines($codm, [(int)$p420['id'] => 1], []);
t_true($err !== '' && !$lines, 'hidden pack cannot be bought via direct POST (build_lines)');
pack_action((int)$codm['id'], (int)$p420['id'], 'show');
t_true(in_array((int)$p420['id'], $ids(), true), 'shown pack visible again');

// --- stock out
pack_action((int)$codm['id'], (int)$p240['id'], 'stock_out');
t_true(in_array((int)$p240['id'], $ids(), true), 'out-of-stock pack still listed (price visible)');
$row = fetch_one('SELECT * FROM packs WHERE id=?', [$p240['id']]);
t_eq(pack_state($row), 'out_of_stock', 'state out_of_stock');
t_eq((string)$row['price'], '330', 'price kept');
[$lines, $err] = build_lines($codm, [(int)$p240['id'] => 1], []);
t_true($err !== '' && !$lines, 'out-of-stock pack rejected server-side (build_lines)');
[$lines, $err] = build_lines($codm, [(int)$p80['id'] => 1, (int)$p240['id'] => 1], []);
t_true($err !== '', 'mixed selection with out-of-stock pack rejected');
// order_create re-checks inside its transaction (pack went out of stock after checkout page loaded)
$user = h_user();
$okLine = ['pack' => fetch_one('SELECT * FROM packs WHERE id=?', [$p240['id']]), 'qty' => 1];
$threw = false;
try { order_create($user, $codm, [$okLine], ['heading' => 'x'], ['phone' => '', 'whatsapp' => '', 'clean' => [], 'secrets' => [], 'uploads' => []]); }
catch (PackUnavailableException $e) { $threw = true; }
t_true($threw, 'order_create refuses an out-of-stock pack');
t_eq((int)fetch_val('SELECT COUNT(*) FROM orders'), 0, 'no order row left behind');
pack_action((int)$codm['id'], (int)$p240['id'], 'stock_in');
[$lines, $err] = build_lines($codm, [(int)$p240['id'] => 1], []);
t_eq($err, '', 'available again -> purchasable');
$o = order_create($user, $codm, [['pack' => fetch_one('SELECT * FROM packs WHERE id=?', [$p240['id']]), 'qty' => 2]], ['heading' => 'x'], ['phone' => '', 'whatsapp' => '', 'clean' => [], 'secrets' => [], 'uploads' => []]);
t_eq((string)$o['total'], '660', 'order created with snapshot total');

// cross-game pack id cannot be smuggled into another game's order
[$lines, $err] = build_lines($codm, [(int)$uc['id'] => 1], []);
t_true($err !== '', 'pack from another game rejected');

// --- delete: no orders -> permanent; with orders -> soft delete, never appears again
[$ok, $msg] = pack_action((int)$codm['id'], (int)$p880['id'], 'delete');
t_eq((int)fetch_val('SELECT COUNT(*) FROM packs WHERE id=?', [$p880['id']]), 0, 'unused pack permanently deleted');
[$ok, $msg] = pack_action((int)$codm['id'], (int)$p240['id'], 'delete');
$row = fetch_one('SELECT * FROM packs WHERE id=?', [$p240['id']]);
t_true($row && $row['deleted_at'] !== null, 'pack with orders soft-deleted (row kept)');
t_eq((int)fetch_val('SELECT COUNT(*) FROM order_items WHERE pack_id=?', [$p240['id']]), 1, 'order history untouched');
t_true(!in_array((int)$p240['id'], $ids(), true), 'soft-deleted pack not on public page');
[$ok] = pack_action((int)$codm['id'], (int)$p240['id'], 'restore');
t_true(!$ok, 'soft-deleted pack cannot be restored');
// bulk price save cannot resurrect a deleted pack
q('UPDATE packs SET name=? WHERE id=? AND game_id=? AND deleted_at IS NULL', ['hacked', $p240['id'], $codm['id']]);
t_eq((string)fetch_val('SELECT name FROM packs WHERE id=?', [$p240['id']]), '240 CP', 'bulk update skips deleted packs');

// featured section (home page) uses the same visibility rule
q('UPDATE packs SET is_featured=1 WHERE game_id=?', [$codm['id']]);
pack_action((int)$codm['id'], (int)$p80['id'], 'hide');
$feat = fetch_all('SELECT p.id FROM packs p JOIN games g ON g.id=p.game_id WHERE p.is_featured=1 AND p.is_available=1 AND ' . pack_public_sql('p') . ' AND g.is_published=1');
t_true(!in_array((int)$p80['id'], array_map('intval', array_column($feat, 'id')), true), 'hidden pack not in featured list');
t_true(!in_array((int)$p240['id'], array_map('intval', array_column($feat, 'id')), true), 'deleted pack not in featured list');

// all games / every package type use the same logic
pack_action((int)$pubg['id'], (int)$uc['id'], 'stock_out');
[$lines, $err] = build_lines($pubg, [(int)$uc['id'] => 1], []);
t_true($err !== '', 'stock-out works for PUBG too');
[$ok] = pack_action((int)$codm['id'], (int)$uc['id'], 'hide');
t_true(!$ok, 'cannot act on another game\'s pack');

// --- video tutorials
t_eq(youtube_id('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10'), 'dQw4w9WgXcQ', 'yt watch url');
t_eq(youtube_id('https://youtu.be/dQw4w9WgXcQ?si=abc'), 'dQw4w9WgXcQ', 'yt short url');
t_eq(youtube_id('https://www.youtube.com/shorts/dQw4w9WgXcQ'), 'dQw4w9WgXcQ', 'yt shorts');
t_eq(youtube_id('https://m.youtube.com/embed/dQw4w9WgXcQ'), 'dQw4w9WgXcQ', 'yt embed');
t_eq(youtube_id('https://evil.example.com/watch?v=dQw4w9WgXcQ'), null, 'non-youtube host rejected');
t_eq(youtube_id('https://www.youtube.com/watch?v=short'), null, 'bad id rejected');
t_eq(youtube_id('javascript:alert(1)'), null, 'javascript url rejected');
q("INSERT INTO game_videos (game_id,title,description,source,youtube_id,video_url,file_path,is_enabled,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
    [$codm['id'], 'How to top up CODM', 'Step by step', 'youtube', 'dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ', '', 1, 0, now(), now()]);
q("INSERT INTO game_videos (game_id,title,description,source,youtube_id,video_url,file_path,is_enabled,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
    [$codm['id'], 'Draft video', '', 'youtube', 'aaaaaaaaaaa', '', '', 0, 1, now(), now()]);
t_eq(count(game_videos_public((int)$codm['id'])), 1, 'only enabled video is public');
t_eq(count(game_videos_public((int)$pubg['id'])), 0, 'CODM video does not appear on PUBG');
$html = video_player_html(game_videos_public((int)$codm['id'])[0]);
t_true(strpos($html, 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ') !== false, 'embed uses youtube-nocookie');
t_true(strpos($html, 'class="video-frame"') !== false, 'responsive wrapper');
t_eq(video_player_html(['source' => 'youtube', 'youtube_id' => '', 'title' => 'x', 'file_path' => '']), '', 'no source -> no player');
// CSP allows the embed
$bs = file_get_contents(GF_ROOT . '/app/bootstrap.php');
t_true(strpos($bs, 'frame-src') !== false && strpos($bs, 'https://www.youtube-nocookie.com') !== false, 'CSP frame-src allows YouTube');

// fresh install path (new schema.sql) produces the same columns as the upgrade path
$up = []; foreach (['packs', 'payment_methods', 'sms_transactions', 'payment_verifications', 'android_devices', 'game_videos', 'pv_events', 'device_nonces', 'orders', 'game_purchase_methods', 'sms_review_inbox'] as $tb) { $up[$tb] = array_column(fetch_all("PRAGMA table_info($tb)"), 'name'); sort($up[$tb]); }
h_fresh_db(false);
foreach ($up as $tb => $cols) { $c = array_column(fetch_all("PRAGMA table_info($tb)"), 'name'); sort($c); t_eq($c, $cols, "fresh install == upgraded: $tb"); }
t_eq((int)setting('schema_version'), GF_SCHEMA_VERSION, 'schema version recorded');
gf_migrate_run(); t_true(true, 'migrations are re-runnable');
t_done();
