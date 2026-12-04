<?php
// Admin: payment methods + payment page builder

function register_routes_admin_payments(): void
{
    aroute('GET', '/payments', 'admin_payments');
    aroute('POST', '/payments/methods', 'admin_payment_methods_save');
    aroute('POST', '/payments/methods/{id}/delete', 'admin_payment_method_delete');
    aroute('POST', '/payments/page', 'admin_payment_page_draft');
    aroute('POST', '/payments/page/publish', 'admin_payment_page_publish');
    aroute('GET', '/payments/preview', 'admin_payment_preview');
}

function payment_page_default(): array
{
    return [
        'heading' => 'Complete your payment', 'intro' => 'Send the exact amount, then submit your payment details below.',
        'method_heading' => 'Select Payment Method', 'button' => 'Confirm Payment',
        'warning' => 'Send the exact amount shown. Wrong or missing details can delay your order.',
        'steps' => "Send money to the number shown above.\nEnter your sender number and transaction ID.\nUpload your payment screenshot.",
        'req' => ['sender' => 1, 'trx' => 1, 'shot' => 1, 'note' => 0], 'show_note' => 1,
        'labels' => ['sender' => 'Sender Number', 'trx' => 'Transaction ID', 'shot' => 'Payment Screenshot (image only)', 'note' => 'Note (optional)'],
        'style' => ['card' => '', 'accent' => '', 'radius' => 14],
    ];
}
function payment_page_sanitize(array $in): array
{
    $d = payment_page_default();
    $o = [
        'heading' => clean_str($in['heading'] ?? $d['heading'], 120), 'intro' => clean_str($in['intro'] ?? '', 400),
        'method_heading' => clean_str($in['method_heading'] ?? $d['method_heading'], 80), 'button' => clean_str($in['button'] ?? '', 40) ?: $d['button'],
        'warning' => clean_str($in['warning'] ?? '', 300), 'steps' => mb_substr(trim((string)($in['steps'] ?? '')), 0, 800),
        'req' => [], 'show_note' => !empty($in['show_note']) ? 1 : 0, 'labels' => [],
        'style' => ['card' => clean_color($in['style']['card'] ?? ''), 'accent' => clean_color($in['style']['accent'] ?? ''), 'radius' => clamp_int($in['style']['radius'] ?? 14, 0, 32, 14)],
    ];
    foreach (['sender', 'trx', 'shot', 'note'] as $k) {
        $o['req'][$k] = !empty($in['req'][$k]) ? 1 : 0;
        $o['labels'][$k] = clean_str($in['labels'][$k] ?? $d['labels'][$k], 80) ?: $d['labels'][$k];
    }
    return $o;
}
function payment_page_get(string $which = 'published'): array
{
    $d = cfg_get('payment_page', $which);
    return $d ? payment_page_sanitize($d) : payment_page_default();
}

function admin_payments(): void
{
    require_admin('payments');
    admin_render('admin/payments', [
        'title' => 'Payment Settings', 'methods' => fetch_all('SELECT * FROM payment_methods ORDER BY sort_order,id'), 'gateways' => payment_gateways(),
        'page' => payment_page_get('draft'), 'unpublished' => cfg_has_unpublished('payment_page'),
    ]);
}
function admin_payment_methods_save(): void
{
    require_admin('payments');
    $warn = [];
    foreach (post_arr('m') as $id => $m) {
        if (!is_array($m)) { continue; }
        $name = clean_str($m['name'] ?? '', 60);
        $color = clean_color($m['color'] ?? '') ?: '#19d36a';
        $vals = [$name, clean_media($m['icon'] ?? ''), $color, clean_str($m['account_number'] ?? '', 60), clean_str($m['account_type'] ?? '', 40),
            mb_substr(trim((string)($m['instructions'] ?? '')), 0, 1000), clean_str($m['warning'] ?? '', 250), !empty($m['is_enabled']) ? 1 : 0, (int)($m['sort_order'] ?? 0)];
        $prov = strtoupper((string)($m['sms_provider'] ?? ''));
        $prov = isset(SMS_PROVIDERS[$prov]) ? $prov : '';
        $mode = (string)($m['verify_mode'] ?? 'manual');
        $gw = (string)($m['gateway'] ?? '');
        if (!isset(PM_MODES[$mode])) { $mode = 'manual'; }
        if ($mode === 'sms' && $prov === '') { $mode = 'manual'; $warn[] = ($name ?: 'A method') . ': choose the SMS provider before selecting SMS verification — kept on manual verification.'; }
        if ($mode === 'gateway' && !payment_gateway_implemented($gw)) { $mode = 'manual'; $warn[] = ($name ?: 'A method') . ': that payment gateway is not available in this version — kept on manual verification.'; }
        if ($mode !== 'gateway') { $gw = ''; }
        $vals[] = $prov;
        $vals[] = $mode === 'sms' ? 1 : 0;   // legacy mirror column
        $vals[] = $mode;
        $vals[] = $gw;
        if ($id === 'new') {
            if ($name === '') { continue; }
            q('INSERT INTO payment_methods (name,icon,color,account_number,account_type,instructions,warning,is_enabled,sort_order,sms_provider,auto_verify,verify_mode,gateway,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', array_merge($vals, [now()]));
        } elseif (ctype_digit((string)$id) && $name !== '') {
            q('UPDATE payment_methods SET name=?,icon=?,color=?,account_number=?,account_type=?,instructions=?,warning=?,is_enabled=?,sort_order=?,sms_provider=?,auto_verify=?,verify_mode=?,gateway=? WHERE id=?', array_merge($vals, [(int)$id]));
        }
    }
    audit('payment_methods.save', 'payments', '');
    flash('success', 'Payment methods saved. Existing orders keep the payment details they were created with.');
    if ($warn) { flash('error', implode(' ', $warn)); }
    redirect('/' . cfg('admin_path') . '/payments');
}
function admin_payment_method_delete(string $id): void
{
    require_admin('payments');
    q('DELETE FROM payment_methods WHERE id=?', [(int)$id]);
    audit('payment_method.delete', 'payments', $id);
    flash('success', 'Payment method removed. (Past payments keep their snapshot.)');
    redirect('/' . cfg('admin_path') . '/payments');
}
function admin_payment_page_draft(): void
{
    require_admin('payments');
    cfg_save_draft('payment_page', payment_page_sanitize($_POST['pp'] ?? []));
    flash('success', 'Payment page draft saved. Use Preview, then Publish.');
    redirect('/' . cfg('admin_path') . '/payments#page');
}
function admin_payment_page_publish(): void
{
    $a = require_admin('payments');
    cfg_publish('payment_page', (int)$a['id'], 'Published');
    audit('payment_page.publish', 'payments', '');
    flash('success', 'Payment page published.');
    redirect('/' . cfg('admin_path') . '/payments#page');
}
function admin_payment_preview(): void
{
    require_admin('payments');
    $methods = fetch_all('SELECT * FROM payment_methods WHERE is_enabled=1 ORDER BY sort_order,id');
    $order = ['public_id' => 'GF000000', 'total' => 1000, 'symbol' => (string)setting('currency_symbol', '৳'), 'game_name' => 'Sample game'];
    render('front/pay', ['order' => $order, 'items' => [['pack_name' => 'Sample pack', 'qty' => 1, 'line_total' => 1000]], 'methods' => $methods,
        'page' => payment_page_get('draft'), 'errors' => [], 'old' => [], 'captcha' => null, 'preview' => true, 'title' => 'Preview'], 'front');
}
