<?php
// Admin: visual editor, theme & assets, pages & navigation

function register_routes_admin_design(): void
{
    aroute('GET', '/editor', 'admin_editor');
    aroute('GET', '/editor/preview', 'admin_editor_preview');
    aroute('POST', '/editor/draft', 'admin_editor_draft');
    aroute('POST', '/editor/publish', 'admin_editor_publish');
    aroute('POST', '/editor/restore', 'admin_editor_restore');
    aroute('GET', '/assets/list', 'admin_assets_list');
    aroute('POST', '/assets/upload', 'admin_assets_upload');
    aroute('POST', '/assets/{id}/delete', 'admin_asset_delete');
    aroute('GET', '/texts', 'admin_texts');
    aroute('POST', '/texts', 'admin_texts_save');
    aroute('GET', '/theme', 'admin_theme');
    aroute('POST', '/theme', 'admin_theme_save');
    aroute('GET', '/pages', 'admin_pages');
    aroute('POST', '/pages/nav', 'admin_nav_save');
    aroute('POST', '/pages/save', 'admin_page_save');
    aroute('POST', '/pages/{id}/delete', 'admin_page_delete');
}

function require_any_admin(array $perms): array
{
    $a = require_admin();
    foreach ($perms as $p) { if (admin_can($p)) { return $a; } }
    abort(403, 'You do not have permission for this action.');
    return $a;
}

function admin_editor(): void
{
    require_admin('design');
    $draft = design_get('draft');
    $published = design_get('published');
    $templates = [];
    foreach (array_keys(design_schema()) as $t) { $templates[$t] = design_new_section($t); }
    $data = [
        'design' => $draft, 'published' => $published, 'schema' => design_schema(), 'templates' => $templates,
        'fonts' => array_keys(design_fonts()), 'csrf' => csrf_token(), 'socials' => design_socials(),
        'colors' => array_map(null, array_keys(design_colors()), array_column(design_colors(), 0)),
        'darkColors' => array_map(null, array_keys(design_dark_colors()), array_column(design_dark_colors(), 0)),
        'urls' => ['draft' => admin_url('editor/draft'), 'publish' => admin_url('editor/publish'), 'preview' => admin_url('editor/preview'),
            'assets' => admin_url('assets/list'), 'upload' => admin_url('assets/upload'), 'texts' => admin_url('texts')],
        'sectionLabels' => array_map(function ($s) { return $s['label']; }, design_schema()),
    ];
    admin_render('admin/editor', [
        'title' => 'Visual Editor', 'data' => $data, 'unpublished' => cfg_has_unpublished('design'),
        'versions' => fetch_all('SELECT v.id, v.note, v.created_at, a.username FROM config_versions v LEFT JOIN admins a ON a.id=v.admin_id WHERE v.doc_key=? ORDER BY v.id DESC LIMIT 20', ['design']),
    ], 'admin_bare');
}
function admin_editor_preview(): void
{
    require_admin('design');
    $GLOBALS['GF_DESIGN'] = design_get('draft');
    $GLOBALS['GF_EDIT'] = true;
    render('front/home', ['sectionsHtml' => design_render_sections($GLOBALS['GF_DESIGN'], true), 'title' => ''], 'front');
}
function admin_editor_draft(): void
{
    require_admin('design');
    $in = json_decode(post('data'), true);
    if (!is_array($in)) { json_response(['ok' => false, 'error' => 'Invalid data'], 400); }
    cfg_save_draft('design', design_sanitize($in));
    json_response(['ok' => true, 'saved' => fmt_dt(now())]);
}
function admin_editor_publish(): void
{
    $a = require_admin('design');
    cfg_publish('design', (int)$a['id'], clean_str(post('note'), 200) ?: 'Published');
    audit('design.publish', 'design', '');
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { json_response(['ok' => true]); }
    flash('success', 'Design published. Your customers now see the new look.');
    redirect(safe_next(post('back'), '/' . cfg('admin_path') . '/editor'));
}
function admin_editor_restore(): void
{
    require_admin('design');
    $v = fetch_one('SELECT * FROM config_versions WHERE id=? AND doc_key=?', [(int)post('version'), 'design']);
    if ($v) {
        cfg_save_draft('design', design_sanitize(json_decode_arr($v['body'])));
        flash('success', 'Version loaded into the draft. Review it and press Publish to make it live.');
    }
    redirect('/' . cfg('admin_path') . '/editor');
}

function admin_assets_list(): void
{
    require_any_admin(['design', 'catalog', 'pages', 'payments', 'settings']);
    $rows = fetch_all('SELECT id,path,name,w,h FROM assets ORDER BY id DESC LIMIT 200');
    foreach ($rows as &$r) { $r['url'] = media_url($r['path']); }
    unset($r);
    json_response(['ok' => true, 'assets' => $rows]);
}
function admin_assets_upload(): void
{
    $a = require_any_admin(['design', 'catalog', 'pages', 'payments', 'settings']);
    $v = validate_image_upload($_FILES['file'] ?? null, 8 * 1024 * 1024);
    if (!$v['ok']) { json_response(['ok' => false, 'error' => $v['error']], 422); }
    $rel = save_public_image($v);
    if (!$rel) { json_response(['ok' => false, 'error' => 'Could not save the image. Check folder permissions on public/uploads.'], 500); }
    $name = clean_str(pathinfo((string)($_FILES['file']['name'] ?? 'image'), PATHINFO_FILENAME), 120);
    q('INSERT INTO assets (path,name,w,h,size,uploaded_by,created_at) VALUES (?,?,?,?,?,?,?)', [$rel, $name, $v['w'], $v['h'], $v['size'], $a['id'], now()]);
    json_response(['ok' => true, 'path' => $rel, 'url' => media_url($rel), 'id' => insert_id()]);
}
function admin_asset_delete(string $id): void
{
    require_any_admin(['design']);
    $r = fetch_one('SELECT * FROM assets WHERE id=?', [(int)$id]);
    if ($r) {
        $pub = defined('GF_PUBLIC') ? GF_PUBLIC : GF_ROOT . '/public';
        $abs = realpath($pub . '/' . $r['path']);
        if ($abs && strpos($abs, realpath($pub . '/uploads')) === 0) { @unlink($abs); }
        q('DELETE FROM assets WHERE id=?', [$r['id']]);
        flash('success', 'Image deleted. If it is still used somewhere it will show as missing.');
    }
    redirect('/' . cfg('admin_path') . '/theme#assets');
}

function admin_theme(): void
{
    require_admin('design');
    admin_render('admin/theme', ['title' => 'Theme & Assets', 'd' => design_get('draft'), 'fonts' => array_keys(design_fonts()),
        'assets' => fetch_all('SELECT * FROM assets ORDER BY id DESC LIMIT 100'), 'unpublished' => cfg_has_unpublished('design')]);
}
function admin_theme_save(): void
{
    require_admin('design');
    $d = design_get('draft');
    $t = $_POST['theme'] ?? [];
    if (is_array($t)) { $d['theme'] = array_merge($d['theme'], $t); }
    cfg_save_draft('design', design_sanitize($d));
    flash('success', 'Theme saved to the draft. Open the Visual Editor to preview, then Publish.');
    redirect('/' . cfg('admin_path') . '/theme');
}

function admin_pages(): void
{
    require_admin('pages');
    $d = design_get('draft');
    $edit = null;
    if (get('edit') !== '') { $edit = fetch_one('SELECT * FROM pages WHERE id=?', [(int)get('edit')]); }
    admin_render('admin/pages', ['title' => 'Pages & Navigation', 'd' => $d, 'pages' => fetch_all('SELECT * FROM pages ORDER BY sort_order,id'), 'edit' => $edit,
        'unpublished' => cfg_has_unpublished('design')]);
}
function admin_nav_save(): void
{
    require_admin('pages');
    $d = design_get('draft');
    $nav = [];
    foreach (post_arr('nav') as $n) {
        if (is_array($n) && trim((string)($n['label'] ?? '')) !== '') { $nav[] = $n; }
    }
    $d['nav'] = $nav;
    $d['footer']['copyright'] = post('footer_text');
    $d['footer']['show_pages'] = post('footer_pages') === '1' ? 1 : 0;
    cfg_save_draft('design', design_sanitize($d));
    flash('success', 'Navigation saved to the draft. Publish it from the Visual Editor or the button below.');
    redirect('/' . cfg('admin_path') . '/pages');
}
function admin_page_save(): void
{
    require_admin('pages');
    $id = (int)post('id');
    $title = clean_str(post('title'), 160);
    if ($title === '') { flash('error', 'Title is required.'); redirect('/' . cfg('admin_path') . '/pages'); }
    $slug = str_slug(post('slug') !== '' ? post('slug') : $title);
    if (fetch_val('SELECT 1 FROM pages WHERE slug=? AND id<>?', [$slug, $id])) { $slug .= '-' . random_int(10, 99); }
    $vals = [$slug, $title, mb_substr(trim(post('body')), 0, 20000), post('is_published') === '1' ? 1 : 0, post('show_in_footer') === '1' ? 1 : 0, (int)post('sort_order'), now()];
    if ($id) { q('UPDATE pages SET slug=?,title=?,body=?,is_published=?,show_in_footer=?,sort_order=?,updated_at=? WHERE id=?', array_merge($vals, [$id])); }
    else { q('INSERT INTO pages (slug,title,body,is_published,show_in_footer,sort_order,updated_at) VALUES (?,?,?,?,?,?,?)', $vals); }
    flash('success', 'Page saved. It is live at /page/' . $slug);
    redirect('/' . cfg('admin_path') . '/pages');
}
function admin_page_delete(string $id): void
{
    require_admin('pages');
    q('DELETE FROM pages WHERE id=?', [(int)$id]);
    flash('success', 'Page deleted.');
    redirect('/' . cfg('admin_path') . '/pages');
}

function admin_texts(): void
{
    require_admin('design');
    admin_render('admin/texts', ['title' => 'Texts & Notices', 'd' => design_get('draft'), 'unpublished' => cfg_has_unpublished('design')]);
}
function admin_texts_save(): void
{
    $a = require_admin('design');
    $d = design_get('draft');
    $t = $_POST['texts'] ?? [];
    if (is_array($t)) {
        foreach (texts_flat() as $k => $info) {
            if (!array_key_exists($k, $t)) { continue; }
            $v = trim((string)$t[$k]);
            if ($v === '' || $v === $info['d']) { unset($d['texts'][$k]); } else { $d['texts'][$k] = $v; }
        }
    }
    $n = $_POST['notice'] ?? null;
    if (is_array($n)) {
        $items = [];
        foreach ((array)($n['items'] ?? []) as $it) { if (is_array($it) && trim((string)($it['text'] ?? '')) !== '') { $items[] = $it; } }
        $d['notice'] = array_merge($d['notice'], ['show' => !empty($n['show']) ? 1 : 0, 'dismiss' => !empty($n['dismiss']) ? 1 : 0,
            'style' => $n['style'] ?? 'marquee', 'icon' => $n['icon'] ?? '', 'bg' => $n['bg_on'] ?? '' ? ($n['bg'] ?? '') : '', 'color' => $n['color_on'] ?? '' ? ($n['color'] ?? '') : '', 'items' => $items]);
    }
    $p = $_POST['popup'] ?? null;
    if (is_array($p)) { $d['popup'] = array_merge($d['popup'], $p, ['show' => !empty($p['show']) ? 1 : 0]); }
    $m = $_POST['media'] ?? null;
    if (is_array($m)) { $d['media'] = array_merge($d['media'], $m); }
    cfg_save_draft('design', design_sanitize($d));
    foreach (['order_review_notice' => 300, 'forgot_text' => 1000] as $k => $max) {
        if (isset($_POST['set'][$k])) { setting_set($k, clean_str($_POST['set'][$k], $max)); }
    }
    if (post('publish') === '1') {
        cfg_publish('design', (int)$a['id'], 'Texts & notices');
        audit('design.publish', 'design', 'texts');
        flash('success', 'Saved and published. Your customers see the new texts now.');
    } else {
        flash('success', 'Saved to the draft. Press “Save & publish” (or Publish in the Visual Editor) to make it live.');
    }
    redirect('/' . cfg('admin_path') . '/texts' . (post('tab') !== '' ? '#' . preg_replace('~[^a-z0-9-]~', '', post('tab')) : ''));
}
