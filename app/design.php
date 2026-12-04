<?php
// Structured design system: theme tokens (light + dark), header, notice bar, popup, footer,
// site texts and page sections. Stored as JSON (draft/published) in config_docs.
// Admins never enter raw HTML/JS: every value is whitelisted here.

const DESIGN_VERSION = 2;

function design_fonts(): array
{
    return [
        'Plus Jakarta Sans' => "'Plus Jakarta Sans','Hind Siliguri',system-ui,sans-serif",
        'Outfit' => "'Outfit','Hind Siliguri',system-ui,sans-serif",
        'Manrope' => "'Manrope','Hind Siliguri',system-ui,sans-serif",
        'Poppins' => "'Poppins','Hind Siliguri',system-ui,sans-serif",
        'Inter' => "'Inter','Hind Siliguri',system-ui,sans-serif",
        'Rajdhani' => "'Rajdhani','Hind Siliguri',sans-serif",
        'Orbitron' => "'Orbitron','Hind Siliguri',sans-serif",
        'Exo 2' => "'Exo 2','Hind Siliguri',sans-serif",
        'Teko' => "'Teko','Hind Siliguri',sans-serif",
        'Hind Siliguri' => "'Hind Siliguri','Noto Sans Bengali',sans-serif",
        'Noto Sans Bengali' => "'Noto Sans Bengali',sans-serif",
        'System' => "system-ui,-apple-system,'Segoe UI',Roboto,'Noto Sans Bengali',sans-serif",
    ];
}

/** Colour tokens: key => [label, light default] and dark-mode tokens. */
function design_colors(): array
{
    return [
        'bg' => ['Page background', '#f3f6f4'],
        'surface' => ['Cards', '#ffffff'],
        'panel' => ['Soft panels / inputs', '#f1f5f2'],
        'text' => ['Body text', '#24332b'],
        'ink' => ['Headings', '#0f1a14'],
        'accent' => ['Accent / buttons', '#15803d'],
        'accent_text' => ['Text on buttons', '#ffffff'],
        'accent2' => ['Second accent (purple)', '#7c3aed'],
        'accent3' => ['Third accent (orange)', '#f97316'],
        'muted' => ['Muted text', '#64746b'],
        'border' => ['Borders', '#e2e9e4'],
        'danger' => ['Error colour', '#dc2626'],
        'header_bg' => ['Header background', '#ffffff'],
        'footer_bg' => ['Footer background', '#0e1a13'],
    ];
}
function design_dark_colors(): array
{
    return [
        'd_bg' => ['Page background', '#0a110d'],
        'd_surface' => ['Cards', '#121b16'],
        'd_panel' => ['Soft panels / inputs', '#18231d'],
        'd_text' => ['Body text', '#cfdcd4'],
        'd_ink' => ['Headings', '#f2f8f4'],
        'd_accent' => ['Accent / buttons', '#22c55e'],
        'd_accent_text' => ['Text on buttons', '#04130a'],
        'd_muted' => ['Muted text', '#8a9b91'],
        'd_border' => ['Borders', '#233128'],
        'd_header_bg' => ['Header background', '#0d1611'],
        'd_footer_bg' => ['Footer background', '#070c09'],
    ];
}

function design_theme_default(): array
{
    $t = [];
    foreach (design_colors() as $k => $c) { $t[$k] = $c[1]; }
    foreach (design_dark_colors() as $k => $c) { $t[$k] = $c[1]; }
    return $t + [
        'mode' => 'light', 'allow_toggle' => 1,
        'font_head' => 'Plus Jakarta Sans', 'font_body' => 'Plus Jakarta Sans',
        'radius' => 18, 'btn_radius' => 999, 'container' => 1240, 'base_font' => 16,
        'logo' => '', 'logo_dark' => '', 'logo_icon' => 1, 'logo_text' => 'GAME FOREST', 'logo_h' => 48, 'tagline' => 'Top Up. Subscribe. Create More.',
        'favicon' => '',
    ];
}
function design_nav_default(): array
{
    return [
        ['label' => 'Home', 'url' => '/', 'who' => 'any', 'show' => 1],
        ['label' => 'Top Up', 'url' => '/games', 'who' => 'any', 'show' => 1],
        ['label' => 'Subscriptions', 'url' => '/#subscriptions', 'who' => 'any', 'show' => 1],
        ['label' => 'Services', 'url' => '/#services', 'who' => 'any', 'show' => 1],
        ['label' => 'About', 'url' => '/page/about', 'who' => 'any', 'show' => 1],
        ['label' => 'My Orders', 'url' => '/orders', 'who' => 'user', 'show' => 1],
    ];
}
function design_header_default(): array
{
    return ['show_search' => 1, 'search_ph' => 'Search games…', 'show_contact' => 1, 'contact_text' => 'Contact Us', 'contact_url' => '',
        'show_toggle' => 1, 'show_account' => 1, 'float_wa' => 1, 'sticky' => 1];
}
function design_notice_default(): array
{
    return ['show' => 1, 'style' => 'marquee', 'icon' => '', 'bg' => '', 'color' => '', 'dismiss' => 1,
        'items' => [
            ['text' => 'Welcome to GAME FOREST — fast, manual top-ups for CODM, PUBG, Free Fire and more.', 'url' => '/games'],
            ['text' => 'Pay easily with bKash, Nagad or Rocket. Every order is checked by a real person.', 'url' => ''],
            ['text' => 'Need help? Message us on WhatsApp — we reply from 10 AM to 2 AM.', 'url' => ''],
        ]];
}
function design_popup_default(): array
{
    return ['show' => 0, 'title' => 'Special offer!', 'text' => 'Get bonus CP on every Call of Duty: Mobile top-up this week.', 'image' => '',
        'btn_text' => 'Top up now', 'btn_url' => '/games', 'every' => 'session', 'delay' => 1];
}
function design_footer_default(): array
{
    return [
        'about' => 'Your one-stop shop for game top-ups, subscriptions and creative services in Bangladesh. Fast, safe and handled by real people.',
        'copyright' => '© GAME FOREST. Built for Gamers. Designed for You.',
        'show_pages' => 1, 'show_wa' => 1,
        'links' => [['label' => 'All games', 'url' => '/games'], ['label' => 'My orders', 'url' => '/orders'], ['label' => 'My account', 'url' => '/account']],
        'facebook' => '', 'instagram' => '', 'youtube' => '', 'tiktok' => '', 'telegram' => '',
        'pay_note' => 'We accept bKash · Nagad · Rocket',
    ];
}
function design_media_default(): array
{
    return ['games_banner' => '', 'auth_image' => '', 'game_banner' => '', 'empty_image' => ''];
}
function design_socials(): array
{
    return ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'telegram' => 'Telegram'];
}

function design_schema(): array
{
    $T = function ($l) { return ['kind' => 'text', 'label' => $l]; };
    $L = function ($l) { return ['kind' => 'longtext', 'label' => $l]; };
    $B = function ($l) { return ['kind' => 'button', 'label' => $l]; };
    $I = function ($l) { return ['kind' => 'image', 'label' => $l]; };
    $C = function ($l) { return ['kind' => 'color', 'label' => $l]; };
    $N = function ($l, $min, $max) { return ['kind' => 'num', 'label' => $l, 'min' => $min, 'max' => $max]; };
    $cols = function ($d, $t, $m) use ($N) { return ['cols_d' => $N('Columns (desktop)', 1, $d), 'cols_t' => $N('Columns (tablet)', 1, $t), 'cols_m' => $N('Columns (mobile)', 1, $m)]; };
    return [
        'hero' => ['label' => 'Hero banner',
            'els' => ['eyebrow' => $T('Small label'), 'title' => $T('Title'), 'title2' => $T('Highlighted title'), 'tagline' => $T('Tagline'),
                'sub' => $T('Description'), 'btn' => $B('Main button'), 'btn2' => $B('Second button'), 'img' => $I('Hero image')],
            'opts' => ['image_side' => ['kind' => 'select', 'label' => 'Image side', 'choices' => ['right' => 'Right', 'left' => 'Left']],
                'art' => ['kind' => 'select', 'label' => 'When no image is set', 'choices' => ['controller' => 'Show game-controller art', 'games' => 'Show game icons', 'none' => 'Show nothing']],
                'style' => ['kind' => 'select', 'label' => 'Style', 'choices' => ['card' => 'Rounded card', 'plain' => 'Plain']]], 'list' => null],
        'services' => ['label' => 'Service cards (Top Up / Subscriptions / Creative)',
            'els' => ['heading' => $T('Heading'), 'sub' => $T('Sub-heading')],
            'opts' => $cols(4, 3, 2), 'list' => ['label' => 'Cards', 'max' => 6, 'fields' => ['icon' => $T('Icon (name or emoji)'), 'color' => $C('Icon colour'), 'title' => $T('Title'),
                'text' => $T('Text'), 'link_text' => $T('Link text'), 'url' => $T('Link'), 'image' => $I('Side image (optional)')]]],
        'games' => ['label' => 'Popular games',
            'els' => ['heading' => $T('Heading'), 'sub' => $T('Sub-heading'), 'btn' => $B('Button (View all)')],
            'opts' => ['style' => ['kind' => 'select', 'label' => 'Look', 'choices' => ['icons' => 'App icons', 'posters' => 'Poster cards']],
                'limit' => $N('Max games', 1, 40)] + $cols(10, 6, 4) + ['show_desc' => ['kind' => 'check', 'label' => 'Show short description']], 'list' => null],
        'featured' => ['label' => 'Featured packages',
            'els' => ['heading' => $T('Heading'), 'sub' => $T('Sub-heading'), 'btn' => $B('Button')],
            'opts' => ['limit' => $N('Max products', 1, 24)] + $cols(6, 4, 2), 'list' => null],
        'cards' => ['label' => 'Product / service cards',
            'els' => ['heading' => $T('Heading'), 'sub' => $T('Sub-heading'), 'btn' => $B('Button')],
            'opts' => ['style' => ['kind' => 'select', 'label' => 'Look', 'choices' => ['product' => 'Product (centered, price)', 'service' => 'Service (icon left)']]] + $cols(6, 4, 2),
            'list' => ['label' => 'Cards', 'max' => 12, 'fields' => ['icon' => $T('Icon (name or emoji)'), 'color' => $C('Icon colour'), 'image' => $I('Image / logo'), 'title' => $T('Title'),
                'text' => $T('Text'), 'price' => $T('Price text (e.g. ৳300+)'), 'badge' => $T('Badge'), 'btn_text' => $T('Button text'), 'url' => $T('Link (empty = WhatsApp)')]]],
        'features' => ['label' => 'Trust badges',
            'els' => ['heading' => $T('Heading')], 'opts' => $cols(6, 3, 2),
            'list' => ['label' => 'Badges', 'max' => 8, 'fields' => ['icon' => $T('Icon (name or emoji)'), 'title' => $T('Title'), 'text' => $T('Text')]]],
        'banner' => ['label' => 'Banner / slider',
            'els' => ['heading' => $T('Heading (optional)')],
            'opts' => ['height' => $N('Height (px)', 100, 700), 'autoplay' => ['kind' => 'check', 'label' => 'Auto-slide']],
            'list' => ['label' => 'Slides', 'max' => 8, 'fields' => ['src' => $I('Image'), 'url' => $T('Link (optional)'), 'alt' => $T('Alt text')]]],
        'text' => ['label' => 'Text block',
            'els' => ['heading' => $T('Heading'), 'body' => $L('Text'), 'btn' => $B('Button'), 'img' => $I('Image (optional)')], 'opts' => [], 'list' => null],
        'steps' => ['label' => 'How it works (steps)',
            'els' => ['heading' => $T('Heading'), 'sub' => $T('Sub-heading')], 'opts' => ['cols_d' => $N('Columns (desktop)', 1, 6)],
            'list' => ['label' => 'Steps', 'max' => 8, 'fields' => ['icon' => $T('Icon (name or emoji)'), 'title' => $T('Title'), 'text' => $T('Description')]]],
        'cta' => ['label' => 'WhatsApp / help call-out',
            'els' => ['heading' => $T('Heading'), 'body' => $T('Text'), 'btn' => $B('Button (empty link = support WhatsApp)'), 'img' => $I('Image (optional)')], 'opts' => [], 'list' => null],
    ];
}

function design_new_section(string $type, string $id = ''): array
{
    $id = $id !== '' ? $id : 's_' . substr(rand_hex(4), 0, 7);
    $el = function ($text = '', $extra = []) { return array_merge(['text' => $text, 'show' => 1], $extra); };
    $img = ['src' => '', 'alt' => '', 'show' => 1];
    $base = ['id' => $id, 'type' => $type, 'visible' => 1, 'hide_d' => 0, 'hide_t' => 0, 'hide_m' => 0, 'pt' => -1, 'pb' => -1, 'pt_m' => -1, 'pb_m' => -1,
        'bg' => '', 'bg_image' => '', 'align' => '', 'width' => 'contained', 'anchor' => '', 'els' => [], 'opts' => [], 'list' => []];
    switch ($type) {
        case 'hero':
            $base['els'] = ['eyebrow' => $el('', ['show' => 0]), 'title' => $el('Game'), 'title2' => $el('Forest'), 'tagline' => $el('Top Up. Subscribe. Create More.'),
                'sub' => $el('Your one-stop solution for games, subscriptions and creative services.'),
                'btn' => $el('Get Started', ['url' => '/games']), 'btn2' => $el('Contact Us', ['url' => '', 'show' => 0]), 'img' => $img];
            $base['opts'] = ['image_side' => 'right', 'art' => 'controller', 'style' => 'card'];
            $base['pt'] = 18; $base['pb'] = 10;
            break;
        case 'services':
            $base['els'] = ['heading' => $el('What we offer', ['show' => 0]), 'sub' => $el('', ['show' => 0])];
            $base['opts'] = ['cols_d' => 3, 'cols_t' => 3, 'cols_m' => 1];
            $base['anchor'] = 'services';
            $base['list'] = [
                ['icon' => 'gamepad', 'color' => '#16a34a', 'title' => 'Games Top Up', 'text' => 'Top up your favorite games quickly and securely.', 'link_text' => 'Explore Games', 'url' => '/games', 'image' => ''],
                ['icon' => 'play', 'color' => '#7c3aed', 'title' => 'Subscriptions', 'text' => 'Renew your subscriptions with ease.', 'link_text' => 'Explore Plans', 'url' => '/#subscriptions', 'image' => ''],
                ['icon' => 'brush', 'color' => '#f97316', 'title' => 'Creative Services', 'text' => 'Motion Graphics, Video Generation & Web Development.', 'link_text' => 'Learn More', 'url' => '/#creative', 'image' => ''],
            ];
            $base['pt'] = 10;
            break;
        case 'games':
            $base['els'] = ['heading' => $el('Popular Games'), 'sub' => $el('', ['show' => 0]), 'btn' => $el('View All Games', ['url' => '/games'])];
            $base['opts'] = ['style' => 'icons', 'limit' => 8, 'cols_d' => 8, 'cols_t' => 5, 'cols_m' => 3, 'show_desc' => 0];
            break;
        case 'featured':
            $base['els'] = ['heading' => $el('Hot Packages'), 'sub' => $el('Best-selling top-ups, delivered by our team.'), 'btn' => $el('', ['url' => '/games', 'show' => 0])];
            $base['opts'] = ['limit' => 8, 'cols_d' => 4, 'cols_t' => 3, 'cols_m' => 2];
            break;
        case 'cards':
            $base['els'] = ['heading' => $el('Available Subscriptions'), 'sub' => $el('Renew your subscriptions with ease and enjoy more.'), 'btn' => $el('', ['url' => '', 'show' => 0])];
            $base['opts'] = ['style' => 'product', 'cols_d' => 4, 'cols_t' => 2, 'cols_m' => 2];
            $base['anchor'] = 'subscriptions';
            $base['list'] = [
                ['icon' => 'play', 'color' => '#16a34a', 'image' => '', 'title' => 'Google Play Gift Card', 'text' => 'Instant code by WhatsApp', 'price' => '৳500+', 'badge' => '', 'btn_text' => 'Buy Now', 'url' => ''],
                ['icon' => 'film', 'color' => '#dc2626', 'image' => '', 'title' => 'Netflix Subscription', 'text' => '1 month · 4K plans', 'price' => '৳300+', 'badge' => 'Popular', 'btn_text' => 'Buy Now', 'url' => ''],
                ['icon' => 'tv', 'color' => '#ef4444', 'image' => '', 'title' => 'YouTube Premium', 'text' => 'Ad-free videos & music', 'price' => '৳350+', 'badge' => '', 'btn_text' => 'Buy Now', 'url' => ''],
                ['icon' => 'music', 'color' => '#22c55e', 'image' => '', 'title' => 'Spotify Premium', 'text' => 'Music without limits', 'price' => '৳200+', 'badge' => '', 'btn_text' => 'Buy Now', 'url' => ''],
            ];
            break;
        case 'features':
            $base['els'] = ['heading' => $el('Why gamers choose us', ['show' => 0])];
            $base['opts'] = ['cols_d' => 4, 'cols_t' => 2, 'cols_m' => 2];
            $base['list'] = [
                ['icon' => 'shield', 'title' => 'Safe & Secure', 'text' => 'Passwords encrypted and wiped after delivery.'],
                ['icon' => 'bolt', 'title' => 'Fast Delivery', 'text' => 'Most orders completed within 30 minutes.'],
                ['icon' => 'chat', 'title' => 'Real Support', 'text' => 'Talk to a real person on WhatsApp.'],
                ['icon' => 'card', 'title' => 'Local Payments', 'text' => 'bKash, Nagad and Rocket accepted.'],
            ];
            break;
        case 'banner':
            $base['els'] = ['heading' => $el('', ['show' => 0])];
            $base['opts'] = ['height' => 320, 'autoplay' => 1];
            $base['list'] = [['src' => '', 'url' => '', 'alt' => '']];
            break;
        case 'text':
            $base['els'] = ['heading' => $el('About GAME FOREST'), 'body' => $el("We deliver game top-ups and digital goods manually, with care.\nEvery order is checked by a real person."),
                'btn' => $el('', ['url' => '', 'show' => 0]), 'img' => $img + ['show' => 0]];
            break;
        case 'steps':
            $base['els'] = ['heading' => $el('How it works'), 'sub' => $el('Four simple steps from choosing a pack to playing.')];
            $base['opts'] = ['cols_d' => 4];
            $base['list'] = [['icon' => 'target', 'title' => 'Choose packs', 'text' => 'Pick a game and select one or more packs.'],
                ['icon' => 'edit', 'title' => 'Place order', 'text' => 'Fill in the order form and verify.'],
                ['icon' => 'card', 'title' => 'Pay & upload proof', 'text' => 'Send money, add transaction ID and screenshot.'],
                ['icon' => 'gift', 'title' => 'Get your top-up', 'text' => 'We confirm on WhatsApp and deliver manually.']];
            break;
        case 'cta':
            $base['els'] = ['heading' => $el('Need help with an order?'), 'body' => $el('Chat with our team on WhatsApp — real people, fast replies.'),
                'btn' => $el('Chat on WhatsApp', ['url' => '']), 'img' => $img + ['show' => 0]];
            break;
    }
    return $base;
}

function design_default(): array
{
    $creative = design_new_section('cards', 's_creative');
    $creative['els']['heading']['text'] = 'Creative Services';
    $creative['els']['sub']['text'] = 'Bring your ideas to life with our expert team.';
    $creative['opts'] = ['style' => 'service', 'cols_d' => 3, 'cols_t' => 3, 'cols_m' => 1];
    $creative['anchor'] = 'creative';
    $creative['list'] = [
        ['icon' => 'film', 'color' => '#16a34a', 'image' => '', 'title' => 'Motion Graphics', 'text' => 'Engaging motion graphics for your brand.', 'price' => '', 'badge' => '', 'btn_text' => 'Learn More', 'url' => ''],
        ['icon' => 'video', 'color' => '#7c3aed', 'image' => '', 'title' => 'Video Generation', 'text' => 'AI-powered video creation for any purpose.', 'price' => '', 'badge' => '', 'btn_text' => 'Learn More', 'url' => ''],
        ['icon' => 'code', 'color' => '#0d9488', 'image' => '', 'title' => 'Web Development', 'text' => 'Modern, responsive and fast websites.', 'price' => '', 'badge' => '', 'btn_text' => 'Learn More', 'url' => ''],
    ];
    return [
        'v' => DESIGN_VERSION,
        'theme' => design_theme_default(),
        'nav' => design_nav_default(),
        'header' => design_header_default(),
        'notice' => design_notice_default(),
        'popup' => design_popup_default(),
        'footer' => design_footer_default(),
        'media' => design_media_default(),
        'texts' => [],
        'sections' => [
            design_new_section('hero', 's_hero'), design_new_section('services', 's_services'), design_new_section('games', 's_games'),
            design_new_section('featured', 's_feat'), design_new_section('cards', 's_subs'), $creative,
            design_new_section('steps', 's_steps'), design_new_section('features', 's_trust'), design_new_section('cta', 's_cta'),
        ],
    ];
}

/** Upgrade a version-1 design (old dark look) to the new layout, keeping the owner's own content. */
function design_upgrade(array $old): array
{
    $new = design_default();
    $ot = is_array($old['theme'] ?? null) ? $old['theme'] : [];
    foreach (['logo', 'logo_h'] as $k) { if (!empty($ot[$k])) { $new['theme'][$k] = $ot[$k]; } }
    if (!empty($ot['logo_text'])) { $new['theme']['logo_text'] = $ot['logo_text']; }
    if (!empty($old['nav']) && is_array($old['nav'])) {
        $labels = array_map(function ($n) { return is_array($n) ? ($n['label'] ?? '') : ''; }, $old['nav']);
        // keep a customised menu; replace the untouched original one
        if ($labels !== ['Home', 'Games', 'My Orders', 'My Account', 'Login', 'Register']) { $new['nav'] = $old['nav']; }
    }
    if (is_array($old['footer'] ?? null)) {
        $ft = (string)($old['footer']['text'] ?? '');
        if ($ft !== '') { $new['footer']['copyright'] = $ft; }
        if (isset($old['footer']['show_pages'])) { $new['footer']['show_pages'] = $old['footer']['show_pages']; }
    }
    // carry over sections the owner added or edited (banners, text blocks, custom hero copy)
    $oldDefaults = ['TOP UP YOUR', 'FAVORITE GAMES'];
    $extra = [];
    foreach ((array)($old['sections'] ?? []) as $s) {
        if (!is_array($s)) { continue; }
        $type = $s['type'] ?? '';
        if ($type === 'banner' && !empty($s['list'][0]['src'])) { $extra[] = $s; }
        if ($type === 'text') { $extra[] = $s; }
        if ($type === 'hero') {
            $t1 = $s['els']['title']['text'] ?? ''; $t2 = $s['els']['title2']['text'] ?? '';
            if (!in_array($t1, $oldDefaults, true) || !in_array($t2, $oldDefaults, true)) {
                foreach (['title', 'title2', 'sub', 'btn', 'eyebrow'] as $k) { if (isset($s['els'][$k])) { $new['sections'][0]['els'][$k] = $s['els'][$k]; } }
            }
            if (!empty($s['els']['img']['src'])) { $new['sections'][0]['els']['img'] = $s['els']['img']; }
        }
    }
    if ($extra) { array_splice($new['sections'], 1, 0, $extra); }
    return $new;
}

function clean_link($v): string
{
    $v = trim((string)$v);
    if ($v === '') { return ''; }
    if (preg_match('~^(/(?!/)[^\s"\'<>\\\\]{0,300}|#[A-Za-z0-9_-]{0,60}|https?://[^\s"\'<>\\\\]{1,400})$~', $v)) { return $v; }
    return '';
}
function link_url(string $v): string
{
    $v = clean_link($v);
    if ($v === '') { return '#'; }
    return $v[0] === '/' ? url($v) : $v;
}
function clean_hex($v, string $d): string
{
    $c = clean_color($v);
    return ($c !== '' && $c[0] === '#') ? $c : $d;
}
function clean_bool($v): int { return !empty($v) ? 1 : 0; }

function design_sanitize(array $in): array
{
    $def = design_default();
    $dt = design_theme_default();
    $t = is_array($in['theme'] ?? null) ? $in['theme'] : [];
    $theme = [];
    foreach (array_merge(array_keys(design_colors()), array_keys(design_dark_colors())) as $k) { $theme[$k] = clean_hex($t[$k] ?? '', $dt[$k]); }
    $theme['mode'] = pick($t['mode'] ?? 'light', ['light', 'dark'], 'light');
    $theme['allow_toggle'] = array_key_exists('allow_toggle', $t) ? clean_bool($t['allow_toggle']) : 1;
    $theme['font_head'] = pick($t['font_head'] ?? '', array_keys(design_fonts()), $dt['font_head']);
    $theme['font_body'] = pick($t['font_body'] ?? '', array_keys(design_fonts()), $dt['font_body']);
    $theme['radius'] = clamp_int($t['radius'] ?? $dt['radius'], 0, 32, $dt['radius']);
    $theme['btn_radius'] = clamp_int($t['btn_radius'] ?? $dt['btn_radius'], 0, 999, $dt['btn_radius']);
    $theme['container'] = clamp_int($t['container'] ?? $dt['container'], 900, 1600, $dt['container']);
    $theme['base_font'] = clamp_int($t['base_font'] ?? $dt['base_font'], 13, 20, $dt['base_font']);
    foreach (['logo', 'logo_dark', 'favicon'] as $k) { $theme[$k] = clean_media($t[$k] ?? ''); }
    $theme['logo_icon'] = array_key_exists('logo_icon', $t) ? clean_bool($t['logo_icon']) : 1;
    $theme['logo_text'] = clean_str($t['logo_text'] ?? $dt['logo_text'], 40);
    $theme['logo_h'] = clamp_int($t['logo_h'] ?? $dt['logo_h'], 20, 120, $dt['logo_h']);
    $theme['tagline'] = clean_str($t['tagline'] ?? $dt['tagline'], 80);

    $nav = [];
    foreach ((array)($in['nav'] ?? $def['nav']) as $n) {
        if (!is_array($n) || count($nav) >= 12) { continue; }
        $lab = clean_str($n['label'] ?? '', 30);
        if ($lab === '') { continue; }
        $nav[] = ['label' => $lab, 'url' => clean_link($n['url'] ?? '') ?: '/', 'who' => pick($n['who'] ?? 'any', ['any', 'guest', 'user'], 'any'), 'show' => !empty($n['show']) ? 1 : 0];
    }

    $h = is_array($in['header'] ?? null) ? $in['header'] : [];
    $hd = design_header_default();
    $header = [];
    foreach (['show_search', 'show_contact', 'show_toggle', 'show_account', 'float_wa', 'sticky'] as $k) { $header[$k] = array_key_exists($k, $h) ? clean_bool($h[$k]) : $hd[$k]; }
    $header['search_ph'] = clean_str($h['search_ph'] ?? $hd['search_ph'], 60);
    $header['contact_text'] = clean_str($h['contact_text'] ?? $hd['contact_text'], 30);
    $header['contact_url'] = clean_link($h['contact_url'] ?? '');

    $n = is_array($in['notice'] ?? null) ? $in['notice'] : [];
    $nd = design_notice_default();
    $notice = ['show' => array_key_exists('show', $n) ? clean_bool($n['show']) : $nd['show'], 'style' => pick($n['style'] ?? 'marquee', ['marquee', 'static', 'rotate'], 'marquee'),
        'icon' => clean_str($n['icon'] ?? $nd['icon'], 8), 'bg' => clean_color($n['bg'] ?? ''), 'color' => clean_color($n['color'] ?? ''),
        'dismiss' => array_key_exists('dismiss', $n) ? clean_bool($n['dismiss']) : 1, 'items' => []];
    foreach ((array)($n['items'] ?? $nd['items']) as $it) {
        if (!is_array($it) || count($notice['items']) >= 8) { continue; }
        $tx = clean_str($it['text'] ?? '', 240);
        if ($tx === '') { continue; }
        $notice['items'][] = ['text' => $tx, 'url' => clean_link($it['url'] ?? '')];
    }

    $p = is_array($in['popup'] ?? null) ? $in['popup'] : [];
    $pd = design_popup_default();
    $popup = ['show' => clean_bool($p['show'] ?? 0), 'title' => clean_str($p['title'] ?? $pd['title'], 120), 'text' => clean_str($p['text'] ?? $pd['text'], 600),
        'image' => clean_media($p['image'] ?? ''), 'btn_text' => clean_str($p['btn_text'] ?? $pd['btn_text'], 40), 'btn_url' => clean_link($p['btn_url'] ?? $pd['btn_url']),
        'every' => pick($p['every'] ?? 'session', ['session', 'day', 'always', 'once'], 'session'), 'delay' => clamp_int($p['delay'] ?? 1, 0, 60, 1)];

    $f = is_array($in['footer'] ?? null) ? $in['footer'] : [];
    $fd = design_footer_default();
    $footer = ['about' => clean_str($f['about'] ?? $fd['about'], 400), 'copyright' => clean_str($f['copyright'] ?? ($f['text'] ?? $fd['copyright']), 200),
        'show_pages' => array_key_exists('show_pages', $f) ? clean_bool($f['show_pages']) : 1, 'show_wa' => array_key_exists('show_wa', $f) ? clean_bool($f['show_wa']) : 1,
        'pay_note' => clean_str($f['pay_note'] ?? $fd['pay_note'], 120), 'links' => []];
    foreach ((array)($f['links'] ?? $fd['links']) as $l) {
        if (!is_array($l) || count($footer['links']) >= 10) { continue; }
        $lab = clean_str($l['label'] ?? '', 40);
        if ($lab !== '') { $footer['links'][] = ['label' => $lab, 'url' => clean_link($l['url'] ?? '') ?: '/']; }
    }
    foreach (array_keys(design_socials()) as $k) { $footer[$k] = clean_link($f[$k] ?? ''); }

    $m = is_array($in['media'] ?? null) ? $in['media'] : [];
    $media = [];
    foreach (array_keys(design_media_default()) as $k) { $media[$k] = clean_media($m[$k] ?? ''); }

    $texts = [];
    $known = texts_flat();
    foreach ((array)($in['texts'] ?? []) as $k => $v) {
        if (!isset($known[$k]) || !is_scalar($v)) { continue; }
        $v = mb_substr(trim(preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~', '', (string)$v)), 0, 600);
        if ($v !== '' && $v !== $known[$k]['d']) { $texts[$k] = $v; }
    }

    $schema = design_schema();
    $secs = [];
    $seen = [];
    foreach ((array)($in['sections'] ?? []) as $s) {
        if (!is_array($s) || count($secs) >= 30) { continue; }
        $type = $s['type'] ?? '';
        if (!isset($schema[$type])) { continue; }
        $id = preg_replace('~[^A-Za-z0-9_]~', '', (string)($s['id'] ?? ''));
        $id = substr($id, 0, 16);
        if ($id === '' || isset($seen[$id])) { $id = 's_' . substr(rand_hex(4), 0, 7); }
        $seen[$id] = true;
        $new = design_new_section($type, $id);
        $o = [
            'id' => $id, 'type' => $type,
            'visible' => array_key_exists('visible', $s) ? (!empty($s['visible']) ? 1 : 0) : 1,
            'hide_d' => !empty($s['hide_d']) ? 1 : 0, 'hide_t' => !empty($s['hide_t']) ? 1 : 0, 'hide_m' => !empty($s['hide_m']) ? 1 : 0,
            'pt' => clamp_int($s['pt'] ?? -1, -1, 300, -1), 'pb' => clamp_int($s['pb'] ?? -1, -1, 300, -1),
            'pt_m' => clamp_int($s['pt_m'] ?? -1, -1, 300, -1), 'pb_m' => clamp_int($s['pb_m'] ?? -1, -1, 300, -1),
            'bg' => clean_color($s['bg'] ?? ''), 'bg_image' => clean_media($s['bg_image'] ?? ''),
            'align' => pick($s['align'] ?? '', ['', 'left', 'center', 'right'], ''), 'width' => pick($s['width'] ?? 'contained', ['contained', 'full'], 'contained'),
            'anchor' => substr(preg_replace('~[^a-z0-9_-]~', '', strtolower((string)($s['anchor'] ?? ''))), 0, 30),
            'els' => [], 'opts' => [], 'list' => [],
        ];
        foreach ($schema[$type]['els'] as $k => $spec) {
            $e = is_array($s['els'][$k] ?? null) ? $s['els'][$k] : ($new['els'][$k] ?? []);
            $o['els'][$k] = design_sanitize_el($e, $spec['kind']);
        }
        foreach ($schema[$type]['opts'] as $k => $spec) {
            $v = $s['opts'][$k] ?? ($new['opts'][$k] ?? 0);
            if ($spec['kind'] === 'num') { $o['opts'][$k] = clamp_int($v, $spec['min'], $spec['max'], (int)($new['opts'][$k] ?? $spec['min'])); }
            elseif ($spec['kind'] === 'check') { $o['opts'][$k] = !empty($v) ? 1 : 0; }
            else { $o['opts'][$k] = pick($v, array_keys($spec['choices']), (string)($new['opts'][$k] ?? array_key_first($spec['choices']))); }
        }
        if ($schema[$type]['list']) {
            $ls = $schema[$type]['list'];
            $rows = array_key_exists('list', $s) ? (array)$s['list'] : $new['list'];
            foreach ($rows as $row) {
                if (!is_array($row) || count($o['list']) >= $ls['max']) { continue; }
                $r = [];
                foreach ($ls['fields'] as $fk => $fs) {
                    if ($fs['kind'] === 'image') { $r[$fk] = clean_media($row[$fk] ?? ''); }
                    elseif ($fs['kind'] === 'color') { $r[$fk] = clean_color($row[$fk] ?? ''); }
                    elseif ($fk === 'url') { $r[$fk] = clean_link($row[$fk] ?? ''); }
                    elseif ($fk === 'icon') { $r[$fk] = clean_str($row[$fk] ?? '', 12); }
                    else { $r[$fk] = clean_str($row[$fk] ?? '', 200); }
                }
                $o['list'][] = $r;
            }
        }
        $secs[] = $o;
    }
    return ['v' => DESIGN_VERSION, 'theme' => $theme, 'nav' => $nav ?: $def['nav'], 'header' => $header, 'notice' => $notice, 'popup' => $popup,
        'footer' => $footer, 'media' => $media, 'texts' => $texts, 'sections' => $secs];
}
function design_sanitize_el(array $e, string $kind): array
{
    $o = ['show' => array_key_exists('show', $e) ? (!empty($e['show']) ? 1 : 0) : 1, 'hide_m' => !empty($e['hide_m']) ? 1 : 0];
    if ($kind === 'image') {
        $o += ['src' => clean_media($e['src'] ?? ''), 'alt' => clean_str($e['alt'] ?? '', 120), 'w' => clamp_int($e['w'] ?? 0, 0, 100, 0),
            'h' => clamp_int($e['h'] ?? 0, 0, 900, 0), 'radius' => clamp_int($e['radius'] ?? -1, -1, 80, -1), 'fit' => pick($e['fit'] ?? 'contain', ['cover', 'contain'], 'contain')];
        return $o;
    }
    $o['text'] = clean_str($e['text'] ?? '', $kind === 'longtext' ? 2000 : 300);
    if ($kind === 'longtext') { $o['text'] = mb_substr(trim(preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~', '', (string)($e['text'] ?? ''))), 0, 2000); }
    $o['color'] = clean_color($e['color'] ?? '');
    $o['size'] = clamp_int($e['size'] ?? 0, 0, 120, 0);
    $o['size_m'] = clamp_int($e['size_m'] ?? 0, 0, 120, 0);
    $o['align'] = pick($e['align'] ?? '', ['', 'left', 'center', 'right'], '');
    $o['weight'] = pick((string)($e['weight'] ?? ''), ['', '400', '500', '600', '700', '800'], '');
    if ($kind === 'button') {
        $o['url'] = clean_link($e['url'] ?? '');
        $o['bg'] = clean_color($e['bg'] ?? '');
        $o['radius'] = clamp_int($e['radius'] ?? -1, -1, 60, -1);
    }
    return $o;
}

function design_get(string $which = 'published'): array
{
    $d = cfg_get('design', $which);
    if (!$d) { return design_default(); }
    if ((int)($d['v'] ?? 1) < DESIGN_VERSION) { $d = design_upgrade($d); }
    return design_sanitize($d);
}

// ---- CSS ------------------------------------------------------------------
function design_fonts_link(array $theme): string
{
    if (!(int)setting('use_google_fonts', 1)) { return ''; }
    $fams = [];
    foreach ([$theme['font_head'], $theme['font_body'], 'Hind Siliguri'] as $f) {
        if ($f !== 'System') { $fams[$f] = 'family=' . str_replace('%20', '+', rawurlencode($f)) . ':wght@400;500;600;700;800'; }
    }
    if (!$fams) { return ''; }
    return 'https://fonts.googleapis.com/css2?' . implode('&', $fams) . '&display=swap';
}
function design_theme_css(array $t): string
{
    $fonts = design_fonts();
    $light = ''; $dark = '';
    foreach (array_keys(design_colors()) as $k) { $light .= '--' . str_replace('_', '-', $k) . ':' . $t[$k] . ';'; }
    foreach (array_keys(design_dark_colors()) as $k) { $dark .= '--' . str_replace('_', '-', substr($k, 2)) . ':' . $t[$k] . ';'; }
    return ':root{' . $light . 'color-scheme:light;'
        . '--radius:' . (int)$t['radius'] . 'px;--btn-radius:' . (int)$t['btn_radius'] . 'px;--container:' . (int)$t['container'] . 'px;'
        . '--font-head:' . $fonts[$t['font_head']] . ';--font-body:' . $fonts[$t['font_body']] . ';--base-font:' . (int)$t['base_font'] . 'px;--logo-h:' . (int)$t['logo_h'] . 'px;}'
        . 'html[data-theme=dark]{' . $dark . 'color-scheme:dark;}';
}
function design_css(array $d, bool $edit = false): string
{
    $base = ''; $tab = ''; $mob = '';
    $n = $d['notice'];
    if ($n['bg'] !== '') { $base .= '.notice-bar{background:' . $n['bg'] . '}'; }
    if ($n['color'] !== '') { $base .= '.notice-bar{color:' . $n['color'] . '}'; }
    foreach ($d['sections'] as $S) {
        $sel = '#sec-' . $S['id'];
        $r = [];
        if ($S['pt'] >= 0) { $r[] = 'padding-top:' . $S['pt'] . 'px'; }
        if ($S['pb'] >= 0) { $r[] = 'padding-bottom:' . $S['pb'] . 'px'; }
        if ($S['bg'] !== '') { $r[] = 'background-color:' . $S['bg']; }
        $bi = media_url($S['bg_image']);
        if ($bi !== '') { $r[] = "background-image:url('" . $bi . "');background-size:cover;background-position:center"; }
        if ($S['align'] !== '') { $r[] = 'text-align:' . $S['align']; }
        if ($r) { $base .= $sel . '{' . implode(';', $r) . '}'; }
        $m = [];
        if ($S['pt_m'] >= 0) { $m[] = 'padding-top:' . $S['pt_m'] . 'px'; }
        if ($S['pb_m'] >= 0) { $m[] = 'padding-bottom:' . $S['pb_m'] . 'px'; }
        if ($m) { $mob .= $sel . '{' . implode(';', $m) . '}'; }
        $o = $S['opts'];
        if (isset($o['cols_d'])) { $base .= $sel . ' .gf-grid{grid-template-columns:repeat(' . (int)$o['cols_d'] . ',minmax(0,1fr))}'; }
        if (isset($o['cols_t'])) { $tab .= $sel . ' .gf-grid{grid-template-columns:repeat(' . (int)$o['cols_t'] . ',minmax(0,1fr))}'; }
        if (isset($o['cols_m'])) { $mob .= $sel . ' .gf-grid{grid-template-columns:repeat(' . (int)$o['cols_m'] . ',minmax(0,1fr))}'; }
        if ($S['type'] === 'steps') { $tab .= $sel . ' .gf-grid{grid-template-columns:repeat(2,minmax(0,1fr))}'; $mob .= $sel . ' .gf-grid{grid-template-columns:1fr}'; }
        if (isset($o['height']) && $S['type'] === 'banner') { $base .= $sel . ' .slide{height:' . (int)$o['height'] . 'px}'; $mob .= $sel . ' .slide{height:' . (int)round($o['height'] * 0.55) . 'px}'; }
        foreach ($S['els'] as $k => $e) {
            $es = '#e-' . $S['id'] . '-' . $k;
            $r = []; $mm = [];
            if (array_key_exists('src', $e)) {
                if (!empty($e['w'])) { $r[] = 'width:' . (int)$e['w'] . '%'; }
                if (!empty($e['h'])) { $r[] = 'height:' . (int)$e['h'] . 'px'; }
                if (isset($e['radius']) && $e['radius'] >= 0) { $r[] = 'border-radius:' . (int)$e['radius'] . 'px'; }
                $r[] = 'object-fit:' . ($e['fit'] ?? 'contain');
            } else {
                if (!empty($e['color'])) { $r[] = 'color:' . $e['color']; }
                if (!empty($e['size'])) { $r[] = 'font-size:' . (int)$e['size'] . 'px'; }
                if (!empty($e['size_m'])) { $mm[] = 'font-size:' . (int)$e['size_m'] . 'px'; }
                if (!empty($e['align'])) { $r[] = 'text-align:' . $e['align']; }
                if (!empty($e['weight'])) { $r[] = 'font-weight:' . $e['weight']; }
                if (!empty($e['bg'])) { $r[] = 'background:' . $e['bg'] . ';border-color:' . $e['bg']; }
                if (isset($e['radius']) && $e['radius'] >= 0) { $r[] = 'border-radius:' . (int)$e['radius'] . 'px'; }
            }
            if ($r) { $base .= $es . '{' . implode(';', $r) . '}'; }
            if ($mm) { $mob .= $es . '{' . implode(';', $mm) . '}'; }
        }
    }
    return $base . '@media(max-width:1024px){' . $tab . '}@media(max-width:700px){' . $mob . '}';
}
