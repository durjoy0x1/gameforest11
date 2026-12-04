<?php
// Configurable order-form engine: sanitize (builder) -> render -> validate (server-side)

function form_field_types(): array
{
    return ['text' => 'Short text', 'textarea' => 'Long text', 'phone' => 'Phone number', 'number' => 'Number',
        'password' => 'Password / secret', 'checkbox' => 'Checkbox', 'radio' => 'Radio choice', 'select' => 'Dropdown',
        'file' => 'Image upload', 'info' => 'Explanatory text', 'divider' => 'Divider / heading'];
}
function form_formats(): array
{
    return ['none' => 'Any', 'digits' => 'Digits only', 'letters' => 'Letters only', 'alnum' => 'Letters & numbers', 'email' => 'Email address', 'uid' => 'Letters, numbers, _ - . @'];
}
function clean_str($v, int $max = 200): string
{
    $v = is_scalar($v) ? (string)$v : '';
    $v = preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~', '', $v);
    return mb_substr(trim((string)$v), 0, $max);
}
function clean_color($v): string
{
    $v = trim((string)$v);
    if ($v === '') { return ''; }
    if (preg_match('~^#[0-9a-fA-F]{3,8}$~', $v)) { return $v; }
    if (preg_match('~^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\)$~', $v)) { return $v; }
    return '';
}
function clamp_int($v, int $min, int $max, int $d): int
{
    if (!is_numeric($v)) { return $d; }
    return max($min, min($max, (int)round((float)$v)));
}
function pick($v, array $allowed, $d)
{
    return in_array($v, $allowed, true) ? $v : $d;
}

function form_default_def(): array
{
    return [
        'heading' => 'Order Details', 'intro' => 'Fill in your details carefully. We process every order manually.',
        'button' => 'Place Order', 'success' => 'Order placed. Please complete your payment.', 'label_pos' => 'top',
        'style' => ['bg' => '', 'border' => '', 'radius' => 14, 'gap' => 14],
        'fields' => [
            form_field_default(['id' => 'phone', 'type' => 'phone', 'label' => 'Phone Number', 'placeholder' => 'Enter your phone number', 'example' => 'e.g. 01XXXXXXXXX', 'required' => 1, 'role' => 'phone']),
            form_field_default(['id' => 'whatsapp', 'type' => 'phone', 'label' => 'WhatsApp Number', 'placeholder' => 'Enter your WhatsApp number', 'example' => 'e.g. 01XXXXXXXXX', 'required' => 1, 'role' => 'whatsapp']),
        ],
    ];
}
function form_field_default(array $o = []): array
{
    return array_merge([
        'id' => 'field', 'type' => 'text', 'label' => 'Field', 'placeholder' => '', 'helper' => '', 'example' => '',
        'required' => 0, 'min' => 0, 'max' => 0, 'format' => 'none', 'default' => '', 'error' => '',
        'width' => 'full', 'size' => 'md', 'align' => 'left', 'visible' => 1, 'role' => '', 'options' => [], 'cond' => null,
    ], $o);
}
function form_options_from($v): array
{
    $lines = is_array($v) ? $v : preg_split('~\r\n|\r|\n~', (string)$v);
    $out = [];
    foreach ($lines as $ln) {
        if (is_array($ln)) { $val = clean_str($ln['value'] ?? '', 80); $lab = clean_str($ln['label'] ?? $val, 80); }
        else {
            $ln = trim((string)$ln);
            if ($ln === '') { continue; }
            if (strpos($ln, '|') !== false) { [$val, $lab] = array_map('trim', explode('|', $ln, 2)); }
            else { $val = $lab = $ln; }
            $val = clean_str($val, 80); $lab = clean_str($lab, 80);
        }
        if ($val === '') { continue; }
        $out[] = ['value' => $val, 'label' => $lab === '' ? $val : $lab];
        if (count($out) >= 30) { break; }
    }
    return $out;
}
function form_options_text(array $opts): string
{
    $l = [];
    foreach ($opts as $o) { $l[] = $o['value'] === $o['label'] ? $o['value'] : $o['value'] . '|' . $o['label']; }
    return implode("\n", $l);
}
function form_sanitize(array $in): array
{
    $d = form_default_def();
    $out = [
        'heading' => clean_str($in['heading'] ?? $d['heading'], 120),
        'intro' => clean_str($in['intro'] ?? '', 600),
        'button' => clean_str($in['button'] ?? $d['button'], 40) ?: 'Place Order',
        'success' => clean_str($in['success'] ?? $d['success'], 200),
        'label_pos' => pick($in['label_pos'] ?? 'top', ['top', 'left'], 'top'),
        'style' => [
            'bg' => clean_color($in['style']['bg'] ?? ''), 'border' => clean_color($in['style']['border'] ?? ''),
            'radius' => clamp_int($in['style']['radius'] ?? 14, 0, 32, 14), 'gap' => clamp_int($in['style']['gap'] ?? 14, 4, 40, 14),
        ],
        'fields' => [],
    ];
    $types = array_keys(form_field_types());
    $seen = [];
    $n = 0;
    foreach ((array)($in['fields'] ?? []) as $f) {
        if (!is_array($f) || count($out['fields']) >= 40) { continue; }
        $n++;
        $id = preg_replace('~[^a-z0-9_]~', '', strtolower((string)($f['id'] ?? '')));
        $id = substr($id, 0, 30);
        if ($id === '' || !preg_match('~^[a-z]~', $id) || isset($seen[$id])) { $id = 'field_' . $n; while (isset($seen[$id])) { $id .= 'x'; } }
        $seen[$id] = true;
        $type = pick($f['type'] ?? 'text', $types, 'text');
        $cond = null;
        if (!empty($f['cond']['field']) && is_array($f['cond'])) {
            $cf = preg_replace('~[^a-z0-9_]~', '', strtolower((string)$f['cond']['field']));
            $earlier = array_slice(array_keys($seen), 0, -1);
            if (in_array($cf, $earlier, true)) {
                $cond = ['field' => $cf, 'op' => pick($f['cond']['op'] ?? 'eq', ['eq', 'neq', 'filled'], 'eq'), 'value' => clean_str($f['cond']['value'] ?? '', 80)];
            }
        }
        $opts = in_array($type, ['radio', 'select'], true) ? form_options_from($f['options'] ?? ($f['options_text'] ?? '')) : [];
        $out['fields'][] = [
            'id' => $id, 'type' => $type,
            'label' => clean_str($f['label'] ?? '', 120), 'placeholder' => clean_str($f['placeholder'] ?? '', 120),
            'helper' => clean_str($f['helper'] ?? '', 300), 'example' => clean_str($f['example'] ?? '', 120),
            'required' => !empty($f['required']) ? 1 : 0, 'min' => clamp_int($f['min'] ?? 0, 0, 5000, 0), 'max' => clamp_int($f['max'] ?? 0, 0, 5000, 0),
            'format' => pick($f['format'] ?? 'none', array_keys(form_formats()), 'none'),
            'default' => clean_str($f['default'] ?? '', 200), 'error' => clean_str($f['error'] ?? '', 200),
            'width' => pick($f['width'] ?? 'full', ['full', 'half', 'third'], 'full'),
            'size' => pick($f['size'] ?? 'md', ['sm', 'md', 'lg'], 'md'),
            'align' => pick($f['align'] ?? 'left', ['left', 'center'], 'left'),
            'visible' => array_key_exists('visible', $f) ? (!empty($f['visible']) ? 1 : 0) : 1,
            'role' => pick($f['role'] ?? '', ['', 'phone', 'whatsapp'], ''),
            'options' => $opts, 'cond' => $cond,
        ];
    }
    return $out;
}
function form_for_game(?array $game, string $which = 'published'): array
{
    $ids = [];
    if ($game && !empty($game['form_id'])) { $ids[] = (int)$game['form_id']; }
    $dflt = (int)setting('default_form_id', 0);
    if ($dflt) { $ids[] = $dflt; }
    foreach ($ids as $id) {
        $d = cfg_get('form:' . $id, $which);
        if ($d) { return form_sanitize($d); }
    }
    return form_default_def();
}
function form_cond_ok(array $f, array $values): bool
{
    if (empty($f['cond'])) { return true; }
    $c = $f['cond'];
    $v = (string)($values[$c['field']] ?? '');
    if ($c['op'] === 'filled') { return $v !== ''; }
    if ($c['op'] === 'neq') { return $v !== (string)$c['value']; }
    return $v === (string)$c['value'];
}

function form_render(array $def, array $values = [], array $errors = [], bool $preview = false): string
{
    $st = $def['style'];
    $style = '--ff-radius:' . (int)$st['radius'] . 'px;--ff-gap:' . (int)$st['gap'] . 'px;';
    if (clean_color($st['bg']) !== '') { $style .= '--ff-bg:' . clean_color($st['bg']) . ';'; }
    if (clean_color($st['border']) !== '') { $style .= '--ff-border:' . clean_color($st['border']) . ';'; }
    $h = '<div class="gf-form lp-' . e($def['label_pos']) . '" style="' . e($style) . '">';
    if ($def['heading'] !== '') { $h .= '<h2 class="ff-heading">' . e($def['heading']) . '</h2>'; }
    if ($def['intro'] !== '') { $h .= '<p class="ff-intro">' . e($def['intro']) . '</p>'; }
    $h .= '<div class="ff-grid">';
    $cur = [];
    foreach ($def['fields'] as $f) {
        if (!$f['visible']) { continue; }
        $k = $f['id'];
        $val = array_key_exists($k, $values) ? $values[$k] : $f['default'];
        $shown = form_cond_ok($f, $cur);
        if ($shown && $f['type'] !== 'password') { $cur[$k] = is_array($val) ? '' : (string)$val; }
        $cls = 'ff w-' . $f['width'] . ' sz-' . $f['size'] . ' al-' . $f['align'] . ' t-' . $f['type'] . (isset($errors[$k]) ? ' has-err' : '');
        $ca = '';
        if ($f['cond']) {
            $ca = ' data-cond-f="' . e($f['cond']['field']) . '" data-cond-op="' . e($f['cond']['op']) . '" data-cond-v="' . e($f['cond']['value']) . '"';
        }
        $h .= '<div class="' . $cls . '"' . $ca . ($shown ? '' : ' hidden') . ' data-ff="' . e($k) . '">';
        $id = 'f_' . $k;
        $name = 'f[' . $k . ']';
        $req = $f['required'] ? ' <span class="req">*</span>' : '';
        if ($f['type'] === 'divider') {
            $h .= '<div class="ff-divider"><span>' . e($f['label']) . '</span></div>';
        } elseif ($f['type'] === 'info') {
            $h .= '<div class="ff-info">' . ($f['label'] !== '' ? '<strong>' . e($f['label']) . '</strong> ' : '') . e($f['helper']) . '</div>';
        } else {
            if ($f['type'] !== 'checkbox') { $h .= '<label class="ff-label" for="' . e($id) . '">' . e($f['label']) . $req . '</label>'; }
            $h .= '<div class="ff-ctl">';
            $ph = $f['placeholder'] !== '' ? ' placeholder="' . e($f['placeholder']) . '"' : '';
            $ml = $f['max'] > 0 && !in_array($f['type'], ['number'], true) ? ' maxlength="' . (int)$f['max'] . '"' : '';
            $rq = $f['required'] && $f['type'] !== 'file' ? ' required' : '';
            switch ($f['type']) {
                case 'textarea':
                    $h .= '<textarea id="' . e($id) . '" name="' . e($name) . '" rows="3"' . $ph . $ml . $rq . '>' . e($val) . '</textarea>'; break;
                case 'phone':
                    $h .= '<input type="tel" inputmode="tel" id="' . e($id) . '" name="' . e($name) . '" value="' . e($val) . '"' . $ph . ' maxlength="20"' . $rq . '>'; break;
                case 'number':
                    $mn = $f['min'] > 0 ? ' min="' . (int)$f['min'] . '"' : '';
                    $mx = $f['max'] > 0 ? ' max="' . (int)$f['max'] . '"' : '';
                    $h .= '<input type="number" step="any" inputmode="decimal" id="' . e($id) . '" name="' . e($name) . '" value="' . e($val) . '"' . $ph . $mn . $mx . $rq . '>'; break;
                case 'password':
                    $h .= '<div class="passwrap"><input type="password" autocomplete="off" id="' . e($id) . '" name="' . e($name) . '"' . $ph . ' maxlength="128"' . $rq . '>'
                        . '<button type="button" class="eye" data-toggle-pass aria-label="Show or hide">👁</button></div>'
                        . '<small class="ff-lock">🔒 Stored encrypted, visible only to authorised staff, deleted after your order is closed.</small>'; break;
                case 'checkbox':
                    $h .= '<label class="chk"><input type="checkbox" id="' . e($id) . '" name="' . e($name) . '" value="1"' . ($val === '1' || $val === 1 || $val === true ? ' checked' : '') . '> <span>' . e($f['label']) . $req . '</span></label>'; break;
                case 'radio':
                    $h .= '<div class="opts" role="radiogroup">';
                    foreach ($f['options'] as $i => $o) {
                        $h .= '<label class="opt"><input type="radio" name="' . e($name) . '" value="' . e($o['value']) . '"' . ((string)$val === (string)$o['value'] ? ' checked' : '') . ($rq && $i === 0 ? ' required' : '') . '> <span>' . e($o['label']) . '</span></label>';
                    }
                    $h .= '</div>'; break;
                case 'select':
                    $h .= '<select id="' . e($id) . '" name="' . e($name) . '"' . $rq . '><option value="">— Select —</option>';
                    foreach ($f['options'] as $o) {
                        $h .= '<option value="' . e($o['value']) . '"' . ((string)$val === (string)$o['value'] ? ' selected' : '') . '>' . e($o['label']) . '</option>';
                    }
                    $h .= '</select>'; break;
                case 'file':
                    $h .= '<input type="file" id="' . e($id) . '" name="ff_' . e($k) . '" accept="image/jpeg,image/png,image/webp"' . ($f['required'] ? ' required' : '') . '>'
                        . '<small class="ff-lock">Images only (JPG, PNG, WEBP).</small>'; break;
                default:
                    $h .= '<input type="text" id="' . e($id) . '" name="' . e($name) . '" value="' . e($val) . '"' . $ph . ($ml ?: ' maxlength="200"') . $rq . '>';
            }
            $h .= '</div>';
            if ($f['example'] !== '') { $h .= '<small class="ff-ex">' . e($f['example']) . '</small>'; }
            if ($f['helper'] !== '') { $h .= '<small class="ff-help">' . e($f['helper']) . '</small>'; }
        }
        if (isset($errors[$k])) { $h .= '<small class="ff-err" role="alert">' . e($errors[$k]) . '</small>'; }
        $h .= '</div>';
    }
    return $h . '</div></div>';
}

/**
 * Validates submitted form values against a (trusted, sanitized) definition.
 * Returns: errors[], values[] (for re-render, no secrets), clean[] (snapshot rows), secrets[], uploads[], phone, whatsapp
 */
function form_process(array $def, array $post, array $files): array
{
    $in = (isset($post['f']) && is_array($post['f'])) ? $post['f'] : [];
    $errors = []; $values = []; $clean = []; $secrets = []; $uploads = []; $phone = ''; $wa = '';
    $cur = [];
    foreach ($def['fields'] as $f) {
        if (!$f['visible'] || in_array($f['type'], ['info', 'divider'], true)) { continue; }
        $k = $f['id'];
        if (!form_cond_ok($f, $cur)) { continue; }
        $label = $f['label'] !== '' ? $f['label'] : $k;
        $custom = $f['error'] !== '' ? $f['error'] : null;
        $err = function (string $m) use (&$errors, $k, $custom) { $errors[$k] = $custom ?? $m; };
        $raw = $in[$k] ?? '';
        if (is_array($raw)) { $raw = ''; }
        $raw = (string)$raw;
        $req = (int)$f['required'] === 1;

        switch ($f['type']) {
            case 'file':
                $fl = $files['ff_' . $k] ?? null;
                $has = $fl && isset($fl['error']) && !is_array($fl['error']) && $fl['error'] !== UPLOAD_ERR_NO_FILE;
                if (!$has) { if ($req) { $err("$label is required."); } break; }
                $v = validate_image_upload($fl);
                if (!$v['ok']) { $err($label . ': ' . $v['error']); break; }
                $uploads[$k] = $v;
                $clean[] = ['key' => $k, 'label' => $label, 'type' => 'file', 'value' => '', 'file_id' => null];
                break;
            case 'checkbox':
                $val = $raw === '1' ? '1' : '';
                if ($req && $val !== '1') { $err("Please tick: $label."); break; }
                $cur[$k] = $val; $values[$k] = $val;
                $clean[] = ['key' => $k, 'label' => $label, 'type' => 'checkbox', 'value' => $val === '1' ? 'Yes' : 'No'];
                break;
            case 'radio':
            case 'select':
                $val = trim($raw);
                if ($val === '') { if ($req) { $err("Please choose an option for $label."); } $cur[$k] = ''; $values[$k] = ''; break; }
                $match = null;
                foreach ($f['options'] as $o) { if ((string)$o['value'] === $val) { $match = $o; break; } }
                if (!$match) { $err("Invalid choice for $label."); break; }
                $cur[$k] = $val; $values[$k] = $val;
                $clean[] = ['key' => $k, 'label' => $label, 'type' => $f['type'], 'value' => $match['label'], 'raw' => $val];
                break;
            case 'password':
                if ($raw === '') { if ($req) { $err("$label is required."); } break; }
                $len = mb_strlen($raw);
                if (($f['min'] > 0 && $len < $f['min']) || ($f['max'] > 0 && $len > $f['max']) || $len > 128) {
                    $err("$label length is not valid."); break;
                }
                $secrets[$k] = ['label' => $label, 'value' => $raw];
                break;
            case 'phone':
                $val = norm_phone($raw);
                if ($val === '') { if ($req) { $err("$label is required."); } $cur[$k] = ''; $values[$k] = ''; break; }
                if (!valid_phone($val)) { $err("$label is not a valid phone number."); $values[$k] = $raw; break; }
                $cur[$k] = $val; $values[$k] = $val;
                if ($f['role'] === 'phone' && $phone === '') { $phone = $val; }
                if ($f['role'] === 'whatsapp' && $wa === '') { $wa = $val; }
                $clean[] = ['key' => $k, 'label' => $label, 'type' => 'phone', 'value' => $val];
                break;
            case 'number':
                $val = trim($raw);
                if ($val === '') { if ($req) { $err("$label is required."); } $cur[$k] = ''; $values[$k] = ''; break; }
                if (!is_numeric($val) || strlen($val) > 20) { $err("$label must be a number."); $values[$k] = $val; break; }
                if (($f['min'] > 0 && (float)$val < $f['min']) || ($f['max'] > 0 && (float)$val > $f['max'])) {
                    $err("$label is out of the allowed range."); $values[$k] = $val; break;
                }
                $cur[$k] = $val; $values[$k] = $val;
                $clean[] = ['key' => $k, 'label' => $label, 'type' => 'number', 'value' => $val];
                break;
            default: // text, textarea
                $val = clean_str($f['type'] === 'textarea' ? $raw : preg_replace('~\s+~u', ' ', $raw), 2000);
                if ($val === '') { if ($req) { $err("$label is required."); } $cur[$k] = ''; $values[$k] = ''; break; }
                $len = mb_strlen($val);
                if (($f['min'] > 0 && $len < $f['min']) || ($f['max'] > 0 && $len > $f['max'])) {
                    $err($f['max'] > 0 ? "$label must be between {$f['min']} and {$f['max']} characters." : "$label must be at least {$f['min']} characters.");
                    $values[$k] = $val; break;
                }
                $fmt = $f['format'];
                $ok = true;
                if ($fmt === 'digits') { $ok = (bool)preg_match('~^\d+$~', $val); }
                elseif ($fmt === 'letters') { $ok = (bool)preg_match('~^[\p{L} ]+$~u', $val); }
                elseif ($fmt === 'alnum') { $ok = (bool)preg_match('~^[A-Za-z0-9]+$~', $val); }
                elseif ($fmt === 'email') { $ok = (bool)filter_var($val, FILTER_VALIDATE_EMAIL); }
                elseif ($fmt === 'uid') { $ok = (bool)preg_match('~^[A-Za-z0-9_.@-]+$~', $val); }
                if (!$ok) { $err("$label has an invalid format."); $values[$k] = $val; break; }
                $cur[$k] = $val; $values[$k] = $val;
                $clean[] = ['key' => $k, 'label' => $label, 'type' => $f['type'], 'value' => $val];
        }
    }
    return ['errors' => $errors, 'values' => $values, 'clean' => $clean, 'secrets' => $secrets, 'uploads' => $uploads, 'phone' => $phone, 'whatsapp' => $wa];
}
