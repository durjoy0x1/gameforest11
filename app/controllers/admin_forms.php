<?php
// Admin: configurable form builder (draft / publish / versions)

function register_routes_admin_forms(): void
{
    aroute('GET', '/forms', 'admin_forms');
    aroute('POST', '/forms/create', 'admin_form_create');
    aroute('GET', '/forms/{id}', 'admin_form_edit');
    aroute('POST', '/forms/{id}/draft', 'admin_form_draft');
    aroute('POST', '/forms/{id}/publish', 'admin_form_publish');
    aroute('GET', '/forms/{id}/preview', 'admin_form_preview');
    aroute('POST', '/forms/{id}/rename', 'admin_form_rename');
    aroute('POST', '/forms/{id}/default', 'admin_form_default');
    aroute('POST', '/forms/{id}/restore', 'admin_form_restore');
    aroute('POST', '/forms/{id}/delete', 'admin_form_delete');
}

function admin_forms(): void
{
    require_admin('forms');
    $rows = fetch_all('SELECT f.*, (SELECT COUNT(*) FROM games g WHERE g.form_id=f.id) AS games_count FROM forms f ORDER BY id');
    foreach ($rows as &$r) { $r['unpublished'] = cfg_has_unpublished('form:' . $r['id']); }
    unset($r);
    admin_render('admin/forms', ['title' => 'Forms & Order Flow', 'rows' => $rows, 'default' => (int)setting('default_form_id', 0)]);
}
function admin_form_create(): void
{
    $a = require_admin('forms');
    $name = clean_str(post('name'), 120) ?: 'New form';
    $src = (int)post('duplicate_of');
    q('INSERT INTO forms (name,created_at) VALUES (?,?)', [$name, now()]);
    $id = insert_id();
    $def = form_default_def();
    if ($src) { $d = cfg_get('form:' . $src, 'draft'); if ($d) { $def = form_sanitize($d); } }
    cfg_save_draft('form:' . $id, $def);
    cfg_publish('form:' . $id, (int)$a['id'], 'Created');
    audit('form.create', 'form', $id);
    redirect('/' . cfg('admin_path') . '/forms/' . $id);
}
function admin_form_load(string $id): array
{
    $f = fetch_one('SELECT * FROM forms WHERE id=?', [(int)$id]);
    if (!$f) { abort(404); }
    return $f;
}
function admin_form_edit(string $id): void
{
    require_admin('forms');
    $f = admin_form_load($id);
    $def = form_sanitize(cfg_get('form:' . $f['id'], 'draft') ?: form_default_def());
    foreach ($def['fields'] as &$fd) { $fd['options_text'] = form_options_text($fd['options']); }
    unset($fd);
    admin_render('admin/form_builder', [
        'title' => 'Form: ' . $f['name'], 'f' => $f, 'def' => $def, 'unpublished' => cfg_has_unpublished('form:' . $f['id']),
        'versions' => fetch_all('SELECT v.id, v.note, v.created_at, a.username FROM config_versions v LEFT JOIN admins a ON a.id=v.admin_id WHERE v.doc_key=? ORDER BY v.id DESC LIMIT 15', ['form:' . $f['id']]),
        'types' => form_field_types(), 'formats' => form_formats(),
        'games' => fetch_all('SELECT name FROM games WHERE form_id=?', [$f['id']]),
    ]);
}
function admin_form_draft(string $id): void
{
    require_admin('forms');
    $f = admin_form_load($id);
    $in = json_decode(post('data'), true);
    if (!is_array($in)) { json_response(['ok' => false, 'error' => 'Invalid data.'], 400); }
    foreach (($in['fields'] ?? []) as $k => $fd) {
        if (is_array($fd) && isset($fd['options_text'])) { $in['fields'][$k]['options'] = form_options_from($fd['options_text']); }
    }
    $def = form_sanitize($in);
    cfg_save_draft('form:' . $f['id'], $def);
    json_response(['ok' => true, 'saved' => fmt_dt(now())]);
}
function admin_form_publish(string $id): void
{
    $a = require_admin('forms');
    $f = admin_form_load($id);
    cfg_publish('form:' . $f['id'], (int)$a['id'], clean_str(post('note'), 200) ?: 'Published');
    audit('form.publish', 'form', $f['id']);
    flash('success', 'Form published. Customers now see the new version. Old orders are unchanged.');
    redirect('/' . cfg('admin_path') . '/forms/' . $f['id']);
}
function admin_form_preview(string $id): void
{
    require_admin('forms');
    $f = admin_form_load($id);
    $def = form_sanitize(cfg_get('form:' . $f['id'], 'draft') ?: form_default_def());
    render('admin/form_preview', ['def' => $def, 'title' => 'Preview'], 'front');
}
function admin_form_rename(string $id): void
{
    require_admin('forms');
    $f = admin_form_load($id);
    q('UPDATE forms SET name=? WHERE id=?', [clean_str(post('name'), 120) ?: $f['name'], $f['id']]);
    flash('success', 'Renamed.');
    redirect('/' . cfg('admin_path') . '/forms/' . $f['id']);
}
function admin_form_default(string $id): void
{
    require_admin('forms');
    $f = admin_form_load($id);
    setting_set('default_form_id', (string)$f['id']);
    flash('success', 'This form is now used for games that have no form assigned.');
    redirect('/' . cfg('admin_path') . '/forms');
}
function admin_form_restore(string $id): void
{
    require_admin('forms');
    $f = admin_form_load($id);
    $v = fetch_one('SELECT * FROM config_versions WHERE id=? AND doc_key=?', [(int)post('version'), 'form:' . $f['id']]);
    if ($v) {
        cfg_save_draft('form:' . $f['id'], form_sanitize(json_decode_arr($v['body'])));
        flash('success', 'That version was loaded into the draft. Review it and publish when ready.');
    }
    redirect('/' . cfg('admin_path') . '/forms/' . $f['id']);
}
function admin_form_delete(string $id): void
{
    require_admin('forms');
    $f = admin_form_load($id);
    if ((int)fetch_val('SELECT COUNT(*) FROM games WHERE form_id=?', [$f['id']]) > 0) {
        flash('error', 'This form is assigned to a game. Assign another form first.');
        redirect('/' . cfg('admin_path') . '/forms');
    }
    q('DELETE FROM forms WHERE id=?', [$f['id']]);
    q('DELETE FROM config_docs WHERE doc_key=?', ['form:' . $f['id']]);
    q('DELETE FROM config_versions WHERE doc_key=?', ['form:' . $f['id']]);
    if ((int)setting('default_form_id', 0) === (int)$f['id']) { setting_set('default_form_id', ''); }
    flash('success', 'Form deleted.');
    redirect('/' . cfg('admin_path') . '/forms');
}
