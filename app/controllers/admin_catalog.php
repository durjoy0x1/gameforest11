<?php
// Admin: games & packs

function register_routes_admin_catalog(): void
{
    aroute('GET', '/games', 'admin_games');
    aroute('GET', '/images', 'admin_images');
    aroute('POST', '/images', 'admin_images_save');
    aroute('POST', '/games/sort', 'admin_games_sort');
    aroute('GET', '/games/new', 'admin_game_new');
    aroute('POST', '/games/save', 'admin_game_save');
    aroute('GET', '/games/{id}', 'admin_game_edit');
    aroute('POST', '/games/{id}/packs', 'admin_packs_save');
    aroute('POST', '/games/{id}/packs/{pid}/action', 'admin_pack_action');
    aroute('POST', '/games/{id}/purchase-methods', 'admin_purchase_methods_save');
    aroute('POST', '/games/{id}/videos/save', 'admin_video_save');
    aroute('POST', '/games/{id}/videos/{vid}/toggle', 'admin_video_toggle');
    aroute('POST', '/games/{id}/videos/{vid}/delete', 'admin_video_delete');
    aroute('POST', '/games/{id}/delete', 'admin_game_delete');
}

function admin_games(): void
{
    require_admin('catalog');
    $rows = fetch_all('SELECT g.*, (SELECT COUNT(*) FROM packs p WHERE p.game_id=g.id AND ' . pack_public_sql('p') . ') AS pack_count,
        (SELECT COUNT(*) FROM game_videos v WHERE v.game_id=g.id AND v.is_enabled=1) AS video_count FROM games g ORDER BY sort_order,id');
    admin_render('admin/games', ['title' => 'Games & Products', 'rows' => $rows]);
}
function admin_games_sort(): void
{
    require_admin('catalog');
    foreach (post_arr('sort') as $id => $v) { q('UPDATE games SET sort_order=? WHERE id=?', [(int)$v, (int)$id]); }
    foreach (post_arr('pub') as $id => $v) { }
    flash('success', 'Order saved.');
    redirect('/' . cfg('admin_path') . '/games');
}
function admin_game_form(?array $g, array $packs = [], array $extra = []): void
{
    admin_render('admin/game', $extra + [
        'title' => $g ? 'Edit ' . $g['name'] : 'New game', 'g' => $g, 'packs' => $packs, 'archivedPacks' => [], 'removedPacks' => [], 'videos' => [], 'purchaseMethods' => [], 'formsList' => [],
        'forms' => fetch_all('SELECT id,name FROM forms ORDER BY name'), 'methods' => fetch_all('SELECT id,name FROM payment_methods ORDER BY sort_order,id'),
    ]);
}
function admin_game_new(): void
{
    require_admin('catalog');
    admin_game_form(null);
}
function admin_game_edit(string $id): void
{
    require_admin('catalog');
    $g = fetch_one('SELECT * FROM games WHERE id=?', [(int)$id]);
    if (!$g) { abort(404); }
    // Root cause of the "archived CODM pack still shows under Packs & prices" bug: this query used to load
    // EVERY pack (archived ones only dimmed) into the active editing table. Active, archived and removed
    // packs are now loaded separately, and the public page uses pack_public_sql() which also excludes hidden.
    admin_game_form($g, fetch_all('SELECT * FROM packs WHERE game_id=? AND archived=0 AND deleted_at IS NULL ORDER BY sort_order, id', [$g['id']]), [
        'archivedPacks' => fetch_all('SELECT p.*, (SELECT COUNT(*) FROM order_items oi WHERE oi.pack_id=p.id) AS order_refs FROM packs p WHERE p.game_id=? AND p.archived=1 AND p.deleted_at IS NULL ORDER BY p.sort_order, p.id', [$g['id']]),
        'removedPacks' => fetch_all('SELECT p.*, (SELECT COUNT(*) FROM order_items oi WHERE oi.pack_id=p.id) AS order_refs FROM packs p WHERE p.game_id=? AND p.deleted_at IS NOT NULL ORDER BY p.deleted_at DESC', [$g['id']]),
        'videos' => fetch_all('SELECT * FROM game_videos WHERE game_id=? ORDER BY sort_order, id', [$g['id']]),
        'purchaseMethods' => game_purchase_methods((int)$g['id'], false),
        'formsList' => fetch_all('SELECT id, name FROM forms ORDER BY name'),
        'editVideo' => ctype_digit(get('video')) ? fetch_one('SELECT * FROM game_videos WHERE id=? AND game_id=?', [(int)get('video'), $g['id']]) : null,
    ]);
}
function admin_game_save(): void
{
    $a = require_admin('catalog');
    $id = (int)post('id');
    $name = clean_str(post('name'), 120);
    if ($name === '') { flash('error', 'Game name is required.'); redirect('/' . cfg('admin_path') . '/games' . ($id ? '/' . $id : '/new')); }
    $slug = str_slug(post('slug') !== '' ? post('slug') : $name);
    $dup = fetch_val('SELECT id FROM games WHERE slug=? AND id<>?', [$slug, $id]);
    if ($dup) { $slug .= '-' . random_int(10, 99); }
    $pay = array_filter(array_map('intval', post_arr('payment_ids')));
    $data = [
        $slug, $name, clean_str(post('short_desc'), 250), mb_substr(trim(post('description')), 0, 5000), mb_substr(trim(post('guidance')), 0, 3000),
        clean_media(post('logo')), clean_media(post('banner')), clean_str(post('badge'), 40), clean_str(post('emoji'), 8) ?: '🎮',
        post('is_published') === '1' ? 1 : 0, post('allow_multi') === '1' ? 1 : 0, post('allow_qty') === '1' ? 1 : 0,
        (int)post('form_id') ?: null, implode(',', $pay), (int)post('sort_order'),
    ];
    if ($id) {
        q('UPDATE games SET slug=?,name=?,short_desc=?,description=?,guidance=?,logo=?,banner=?,badge=?,emoji=?,is_published=?,allow_multi=?,allow_qty=?,form_id=?,payment_ids=?,sort_order=?,updated_at=? WHERE id=?',
            array_merge($data, [now(), $id]));
    } else {
        q('INSERT INTO games (slug,name,short_desc,description,guidance,logo,banner,badge,emoji,is_published,allow_multi,allow_qty,form_id,payment_ids,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            array_merge($data, [now(), now()]));
        $id = insert_id();
    }
    audit('game.save', 'game', $id);
    flash('success', 'Game saved.');
    redirect('/' . cfg('admin_path') . '/games/' . $id);
}
function admin_packs_save(string $id): void
{
    require_admin('catalog');
    $g = fetch_one('SELECT * FROM games WHERE id=?', [(int)$id]);
    if (!$g) { abort(404); }
    foreach (post_arr('packs') as $pid => $p) {
        if (!is_array($p)) { continue; }
        $name = clean_str($p['name'] ?? '', 120);
        $price = round(max(0, min(99999999, (float)($p['price'] ?? 0))), 2);
        $minQ = max(1, (int)($p['min_qty'] ?? 1));
        $pmId = (int)($p['purchase_method_id'] ?? 0);
        if ($pmId && !fetch_val('SELECT 1 FROM game_purchase_methods WHERE id=? AND game_id=?', [$pmId, $g['id']])) { $pmId = 0; }
        $vals = [$name, clean_str($p['description'] ?? '', 250), $price, clean_media($p['image'] ?? ''), clean_str($p['badge'] ?? '', 40),
            !empty($p['is_available']) ? 1 : 0, !empty($p['is_featured']) ? 1 : 0,
            $minQ, max($minQ, (int)($p['max_qty'] ?? 10)), (int)($p['sort_order'] ?? 0)];
        // Visibility (hidden / archived / deleted) is changed only through the per-pack action buttons,
        // so saving the price table can never un-archive or un-hide a pack by accident.
        if ($pid === 'new') {
            if ($name === '') { continue; }
            q('INSERT INTO packs (game_id,name,description,price,image,badge,is_available,is_featured,min_qty,max_qty,sort_order,archived,is_hidden,created_at,updated_at,purchase_method_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,0,?,?,?,?)',
                array_merge([$g['id']], $vals, [!empty($p['is_hidden']) ? 1 : 0, now(), now(), $pmId ?: null]));
        } elseif (ctype_digit((string)$pid) && $name !== '') {
            q('UPDATE packs SET name=?,description=?,price=?,image=?,badge=?,is_available=?,is_featured=?,min_qty=?,max_qty=?,sort_order=?,updated_at=?,purchase_method_id=? WHERE id=? AND game_id=? AND deleted_at IS NULL',
                array_merge($vals, [now(), $pmId ?: null, (int)$pid, $g['id']]));
        }
    }
    audit('packs.save', 'game', $g['id']);
    flash('success', 'Packs saved. Existing orders keep their original prices.');
    redirect('/' . cfg('admin_path') . '/games/' . $g['id']);
}
function admin_pack_action(string $id, string $pid): void
{
    require_admin('catalog');
    $g = fetch_one('SELECT * FROM games WHERE id=?', [(int)$id]);
    if (!$g) { abort(404); }
    $action = post('action');
    [$ok, $msg] = pack_action((int)$g['id'], (int)$pid, $action);
    if ($ok) { audit('pack.' . $action, 'pack', (int)$pid, ['game' => (int)$g['id']]); }
    flash($ok ? 'success' : 'error', $msg);
    redirect('/' . cfg('admin_path') . '/games/' . $g['id'] . (in_array($action, ['archive', 'restore', 'delete'], true) ? '#archived' : '#packs'));
}

function admin_game_delete(string $id): void
{
    require_admin('catalog');
    $g = fetch_one('SELECT * FROM games WHERE id=?', [(int)$id]);
    if (!$g) { abort(404); }
    $hasOrders = (int)fetch_val('SELECT COUNT(*) FROM orders WHERE game_id=?', [$g['id']]) > 0;
    if ($hasOrders) {
        q('UPDATE games SET is_published=0 WHERE id=?', [$g['id']]);
        flash('info', 'This game has orders, so it was hidden (archived) instead of deleted. Old orders are unaffected.');
    } else {
        q('DELETE FROM packs WHERE game_id=?', [$g['id']]);
        q('DELETE FROM game_videos WHERE game_id=?', [$g['id']]);
        q('DELETE FROM games WHERE id=?', [$g['id']]);
        flash('success', 'Game deleted.');
    }
    audit('game.delete', 'game', $g['id']);
    redirect('/' . cfg('admin_path') . '/games');
}

/** One page to set every game logo, game banner and pack image. */
function admin_images(): void
{
    require_admin('catalog');
    $games = fetch_all('SELECT id,slug,name,logo,banner,emoji,short_desc FROM games ORDER BY sort_order,id');
    $packs = fetch_all('SELECT id,game_id,name,description,image FROM packs WHERE archived=0 AND deleted_at IS NULL ORDER BY sort_order,id');
    $by = [];
    foreach ($packs as $p) { $by[(int)$p['game_id']][] = $p; }
    admin_render('admin/images', ['title' => 'Game & Pack Images', 'games' => $games, 'packsBy' => $by]);
}
function admin_images_save(): void
{
    require_admin('catalog');
    $n = 0;
    foreach ((array)($_POST['g'] ?? []) as $id => $v) {
        if (!is_array($v)) { continue; }
        q('UPDATE games SET logo=?, banner=? WHERE id=?', [clean_media($v['logo'] ?? ''), clean_media($v['banner'] ?? ''), (int)$id]);
        $n++;
    }
    foreach ((array)($_POST['p'] ?? []) as $id => $v) { q('UPDATE packs SET image=? WHERE id=?', [clean_media($v), (int)$id]); }
    audit('catalog.images', 'games', $n);
    flash('success', 'Images saved. They are live on the website now.');
    redirect('/' . cfg('admin_path') . '/images');
}

// ---- Video tutorials (per game) -------------------------------------------
function admin_video_load(string $id, string $vid): array
{
    $g = fetch_one('SELECT * FROM games WHERE id=?', [(int)$id]);
    if (!$g) { abort(404); }
    $v = fetch_one('SELECT * FROM game_videos WHERE id=? AND game_id=?', [(int)$vid, $g['id']]);
    if (!$v) { abort(404, 'Video not found.'); }
    return [$g, $v];
}
function admin_video_save(string $id): void
{
    require_admin('catalog');
    $g = fetch_one('SELECT * FROM games WHERE id=?', [(int)$id]);
    if (!$g) { abort(404); }
    $back = '/' . cfg('admin_path') . '/games/' . $g['id'];
    $vid = (int)post('video_id');
    $old = $vid ? fetch_one('SELECT * FROM game_videos WHERE id=? AND game_id=?', [$vid, $g['id']]) : null;
    if ($vid && !$old) { abort(404, 'Video not found.'); }
    $title = clean_str(post('title'), 160);
    if ($title === '') { flash('error', 'Please give the video a title.'); redirect($back . ($vid ? '?video=' . $vid : '') . '#videos'); }
    $source = post('source') === 'file' ? 'file' : 'youtube';
    $ytId = ''; $url = ''; $file = $old['file_path'] ?? '';
    if ($source === 'youtube') {
        $url = mb_substr(trim(post('video_url')), 0, 500);
        $ytId = (string)youtube_id($url);
        if ($ytId === '') { flash('error', 'That is not a valid YouTube link. Paste a link like https://www.youtube.com/watch?v=XXXXXXXXXXX or https://youtu.be/XXXXXXXXXXX'); redirect($back . ($vid ? '?video=' . $vid : '') . '#videos'); }
    } else {
        $fl = $_FILES['video_file'] ?? null;
        $has = $fl && isset($fl['error']) && !is_array($fl['error']) && $fl['error'] !== UPLOAD_ERR_NO_FILE;
        if ($has) {
            $v = validate_video_upload($fl);
            if (!$v['ok']) { flash('error', $v['error']); redirect($back . ($vid ? '?video=' . $vid : '') . '#videos'); }
            $saved = save_public_video($v);
            if (!$saved) { flash('error', 'The video could not be stored. Check that public/uploads is writable.'); redirect($back . '#videos'); }
            if ($file !== '' && $file !== $saved) { delete_public_video($file); }   // replacing a video
            $file = $saved;
        } elseif ($file === '') {
            flash('error', 'Please choose an MP4 or WebM file to upload.'); redirect($back . ($vid ? '?video=' . $vid : '') . '#videos');
        }
    }
    if ($source === 'youtube' && $old && $old['file_path'] !== '') { delete_public_video($old['file_path']); $file = ''; }
    $vals = [$title, mb_substr(trim(post('description')), 0, 3000), $source, $ytId, $url, $source === 'file' ? $file : '',
        post('is_enabled') === '1' ? 1 : 0, (int)post('sort_order'), now()];
    if ($old) {
        q('UPDATE game_videos SET title=?,description=?,source=?,youtube_id=?,video_url=?,file_path=?,is_enabled=?,sort_order=?,updated_at=? WHERE id=?', array_merge($vals, [$old['id']]));
        $vid = (int)$old['id'];
    } else {
        q('INSERT INTO game_videos (title,description,source,youtube_id,video_url,file_path,is_enabled,sort_order,updated_at,game_id,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)', array_merge($vals, [$g['id'], now()]));
        $vid = insert_id();
    }
    audit('video.save', 'game', $g['id'], ['video' => $vid]);
    flash('success', post('is_enabled') === '1' ? 'Video saved and published on the game page.' : 'Video saved as a draft (not shown to customers). Preview it below, then Enable it.');
    redirect($back . '#videos');
}
function admin_video_toggle(string $id, string $vid): void
{
    require_admin('catalog');
    [$g, $v] = admin_video_load($id, $vid);
    $new = (int)$v['is_enabled'] === 1 ? 0 : 1;
    q('UPDATE game_videos SET is_enabled=?, updated_at=? WHERE id=?', [$new, now(), $v['id']]);
    audit('video.' . ($new ? 'enable' : 'disable'), 'game', $g['id'], ['video' => (int)$v['id']]);
    flash('success', $new ? 'Video is now visible on the game page.' : 'Video hidden from the game page.');
    redirect('/' . cfg('admin_path') . '/games/' . $g['id'] . '#videos');
}
function admin_video_delete(string $id, string $vid): void
{
    require_admin('catalog');
    [$g, $v] = admin_video_load($id, $vid);
    q('DELETE FROM game_videos WHERE id=?', [$v['id']]);
    if ($v['file_path'] !== '') { delete_public_video($v['file_path']); }
    audit('video.delete', 'game', $g['id'], ['video' => (int)$v['id'], 'title' => $v['title']]);
    flash('success', 'Video deleted.');
    redirect('/' . cfg('admin_path') . '/games/' . $g['id'] . '#videos');
}

// ---- Purchase methods (per game) ------------------------------------------------
function admin_purchase_methods_save(string $id): void
{
    require_admin('catalog');
    $g = fetch_one('SELECT * FROM games WHERE id=?', [(int)$id]);
    if (!$g) { abort(404); }
    $forms = array_map('intval', array_column(fetch_all('SELECT id FROM forms'), 'id'));
    $n = 0;
    foreach (post_arr('pm') as $mid => $m) {
        if (!is_array($m)) { continue; }
        $name = clean_str($m['name'] ?? '', 80);
        $formId = (int)($m['form_id'] ?? 0);
        $vals = [$name, clean_str($m['description'] ?? '', 250), clean_media($m['image'] ?? ''), clean_str($m['badge'] ?? '', 30),
            in_array($formId, $forms, true) ? $formId : null, !empty($m['is_enabled']) ? 1 : 0, (int)($m['sort_order'] ?? 0), now()];
        if ($mid === 'new') {
            if ($name === '') { continue; }
            q('INSERT INTO game_purchase_methods (name,description,image,badge,form_id,is_enabled,sort_order,updated_at,game_id,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge($vals, [$g['id'], now()]));
            $n++;
        } elseif (ctype_digit((string)$mid)) {
            if (!empty($m['delete'])) {
                // packs sold only through this method become "all methods" again; orders keep their method name snapshot
                q('UPDATE packs SET purchase_method_id=NULL WHERE purchase_method_id=? AND game_id=?', [(int)$mid, $g['id']]);
                q('DELETE FROM game_purchase_methods WHERE id=? AND game_id=?', [(int)$mid, $g['id']]);
                continue;
            }
            if ($name === '') { continue; }
            q('UPDATE game_purchase_methods SET name=?,description=?,image=?,badge=?,form_id=?,is_enabled=?,sort_order=?,updated_at=? WHERE id=? AND game_id=?', array_merge($vals, [(int)$mid, $g['id']]));
        }
    }
    audit('game.purchase_methods', 'game', $g['id']);
    flash('success', 'Purchase methods saved.' . ($n ? " Added $n." : '') . ' Assign packs to a method in the “Sold via” column below.');
    redirect('/' . cfg('admin_path') . '/games/' . $g['id'] . '#purchase-methods');
}
