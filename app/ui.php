<?php
// Small HTML form helpers used by admin views.

function ui_attrs(array $a): string
{
    $s = '';
    foreach ($a as $k => $v) {
        if ($v === null || $v === false) { continue; }
        if ($v === true) { $s .= ' ' . e($k); continue; }
        $s .= ' ' . e($k) . '="' . e($v) . '"';
    }
    return $s;
}
function f_wrap(string $label, string $inner, string $help = '', string $class = ''): string
{
    return '<div class="fld ' . e($class) . '">' . ($label !== '' ? '<label>' . e($label) . '</label>' : '') . $inner . ($help !== '' ? '<small class="help">' . e($help) . '</small>' : '') . '</div>';
}
function f_input(string $name, string $label, $val = '', array $o = []): string
{
    $a = ['type' => $o['type'] ?? 'text', 'name' => $name, 'id' => $o['id'] ?? null, 'value' => (string)$val,
        'placeholder' => $o['placeholder'] ?? null, 'maxlength' => $o['maxlength'] ?? null, 'min' => $o['min'] ?? null,
        'max' => $o['max'] ?? null, 'step' => $o['step'] ?? null, 'required' => !empty($o['required']) ? true : null,
        'autocomplete' => $o['autocomplete'] ?? null, 'pattern' => $o['pattern'] ?? null, 'dir' => $o['dir'] ?? null];
    return f_wrap($label, '<input' . ui_attrs($a) . '>', $o['help'] ?? '', $o['class'] ?? '');
}
function f_textarea(string $name, string $label, $val = '', array $o = []): string
{
    $a = ['name' => $name, 'rows' => $o['rows'] ?? 4, 'placeholder' => $o['placeholder'] ?? null, 'maxlength' => $o['maxlength'] ?? null];
    return f_wrap($label, '<textarea' . ui_attrs($a) . '>' . e($val) . '</textarea>', $o['help'] ?? '', $o['class'] ?? '');
}
function f_select(string $name, string $label, array $options, $val = '', array $o = []): string
{
    $h = '<select' . ui_attrs(['name' => $name, 'id' => $o['id'] ?? null]) . '>';
    foreach ($options as $k => $t) {
        $h .= '<option value="' . e($k) . '"' . ((string)$k === (string)$val ? ' selected' : '') . '>' . e($t) . '</option>';
    }
    return f_wrap($label, $h . '</select>', $o['help'] ?? '', $o['class'] ?? '');
}
function f_check(string $name, string $label, bool $checked, string $help = '', string $value = '1'): string
{
    return '<div class="fld chk"><label><input type="checkbox" name="' . e($name) . '" value="' . e($value) . '"' . ($checked ? ' checked' : '') . '> ' . e($label) . '</label>'
        . ($help !== '' ? '<small class="help">' . e($help) . '</small>' : '') . '</div>';
}
function f_media(string $name, string $label, $val = '', string $help = ''): string
{
    $m = clean_media($val);
    $inner = '<div class="media-field" data-media-field>'
        . '<img class="media-thumb" src="' . ($m !== '' ? e(media_url($m)) : '') . '" alt=""' . ($m === '' ? ' hidden' : '') . '>'
        . '<input type="text" name="' . e($name) . '" value="' . e($m) . '" placeholder="uploads/… or https://…" data-media-input>'
        . '<button type="button" class="btn sm" data-media-pick>Choose / upload</button>'
        . '<button type="button" class="btn sm ghost" data-media-clear>Clear</button></div>';
    return f_wrap($label, $inner, $help);
}
function f_color(string $name, string $label, $val, string $help = ''): string
{
    $v = preg_match('~^#[0-9a-fA-F]{6}$~', (string)$val) ? $val : '#000000';
    return f_wrap($label, '<input type="color" name="' . e($name) . '" value="' . e($v) . '">', $help);
}
function f_submit(string $label = 'Save', string $class = 'btn primary'): string
{
    return '<button type="submit" class="' . e($class) . '">' . e($label) . '</button>';
}
function badge_status(string $status): string
{
    $labels = order_statuses();
    return '<span class="st st-' . e($status) . '">' . e($labels[$status] ?? $status) . '</span>';
}
function pagination_links(int $page, int $pages, string $baseUrl): string
{
    if ($pages <= 1) { return ''; }
    $sep = strpos($baseUrl, '?') === false ? '?' : '&';
    $h = '<nav class="pager">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($i === $page) { $h .= '<span class="cur">' . $i . '</span>'; }
        elseif ($i <= 2 || $i > $pages - 2 || abs($i - $page) <= 2) { $h .= '<a href="' . e($baseUrl . $sep . 'page=' . $i) . '">' . $i . '</a>'; }
        elseif ($i === 3 || $i === $pages - 2) { $h .= '<span>…</span>'; }
    }
    return $h . '</nav>';
}
