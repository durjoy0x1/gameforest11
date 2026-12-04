<?php
// Every customer-facing sentence of the storefront, editable by the admin under "Texts & Notices".
// Values are stored (only when changed) in the design document: design.texts[key].

function texts_groups(): array
{
    return [
        'Header, footer & common' => [
            'hdr.login' => 'Log in', 'hdr.register' => 'Sign up', 'hdr.logout' => 'Log out', 'hdr.account' => 'My account', 'hdr.orders' => 'My orders',
            'hdr.menu' => 'Menu', 'hdr.theme' => 'Switch light / dark mode', 'hdr.search_btn' => 'Search',
            'foot.links' => 'Quick links', 'foot.pages' => 'Information', 'foot.contact' => 'Contact us', 'foot.wa' => 'WhatsApp support', 'foot.follow' => 'Follow us',
            'common.buy_now' => 'Buy Now', 'common.home' => 'Home', 'common.back_home' => 'Back to home', 'common.safe' => 'Safe & Secure',
            'common.copy' => 'Copy', 'common.copied' => 'Copied', 'common.close' => 'Close', 'common.wait' => 'Please wait…', 'common.dismiss' => 'Hide notice',
            'wa.hello' => 'Hello GAME FOREST, I need help.', 'wa.want' => 'Hello GAME FOREST, I want to buy: {item}',
        ],
        'Games list' => [
            'games.crumb' => 'Top Up', 'games.title' => 'Games Top Up', 'games.sub' => 'Top up your favorite games at the best price.',
            'games.categories' => 'Categories', 'games.all' => 'All Games', 'games.search_ph' => 'Search games…',
            'games.results' => 'Results for “{q}”', 'games.no_match' => 'No games match your search.', 'games.empty' => 'No games are available right now.',
            'featured.empty' => 'Mark packs as “featured” in the admin panel to show them here.',
        ],
        'Game page' => [
            'game.top_up_now' => 'Top Up Now', 'game.delivery' => 'Manual delivery', 'game.region' => 'Bangladesh',
            'game.choose' => '{game} packages', 'game.multi_hint' => 'Tap one or more packages. You can buy several in one order.', 'game.single_hint' => 'Tap one package to select it.',
            'game.out' => 'Out of stock', 'game.none' => 'No packs are available for this game yet.', 'game.nothing' => 'Nothing selected yet',
            'game.total' => 'Total', 'game.buy' => 'Buy Now', 'game.about' => 'About {game}', 'game.help' => 'How to find your details',
            'game.videos' => '{game} video tutorial',
            'game.pm_choose' => 'Choose how you want to buy', 'game.pm_packs' => '{method} packages',
            'game.pm_first' => 'Choose a purchase method above to see its packages.', 'checkout.pm' => 'Purchase method',
        ],
        'Checkout' => [
            'checkout.title' => 'Complete your order', 'checkout.change' => 'Change packs', 'checkout.total' => 'Total to pay',
            'checkout.note_wa' => 'After you place the order, WhatsApp opens with your order number and receipt. Pay and complete your order in the chat.',
            'checkout.note' => 'Payment verification and delivery are handled manually by our team.',
        ],
        'Log in, sign up & password' => [
            'auth.side_title' => 'Level up your game', 'auth.side_text' => 'Top-ups, subscriptions and creative services — handled by real people, delivered fast.',
            'login.title' => 'Welcome back', 'login.sub' => 'Log in to place and track your orders.', 'login.id' => 'Username or phone number', 'login.password' => 'Password',
            'login.btn' => 'Log in', 'login.forgot' => 'Forgot password?', 'login.no_account' => 'New here?', 'login.create' => 'Create an account',
            'reg.title' => 'Create your account', 'reg.sub' => 'You need an account to place and track orders.', 'reg.phone' => 'Phone number', 'reg.username' => 'Username',
            'reg.username_help' => '3–24 characters: letters, numbers, dot, underscore.', 'reg.password' => 'Password', 'reg.password2' => 'Confirm password',
            'reg.avatar' => 'Choose your profile picture', 'reg.btn' => 'Create account', 'reg.have' => 'Already registered?', 'reg.login' => 'Log in',
            'forgot.title' => 'Forgot password', 'forgot.who' => 'Your username or phone number', 'forgot.support' => 'WhatsApp support:', 'forgot.btn' => 'Request reset on WhatsApp',
            'forgot.backup' => 'Try our backup number:', 'forgot.no_wa' => 'Support WhatsApp has not been configured yet. Please contact the shop owner directly.',
            'forgot.never' => 'Never send your old password in a message. Our team will verify who you are before helping.', 'forgot.back' => 'Back to login',
        ],
        'My account' => [
            'acc.title' => 'My Account', 'acc.member' => 'Member since {date}', 'acc.username' => 'Username', 'acc.phone' => 'Phone number',
            'acc.current_pw' => 'Current password', 'acc.current_pw_hint' => '(only needed to change your phone number)', 'acc.avatar' => 'Profile picture', 'acc.save' => 'Save changes',
            'acc.pw_title' => 'Change password', 'acc.pw_cur' => 'Current password', 'acc.pw_new' => 'New password', 'acc.pw_new2' => 'Confirm new password', 'acc.pw_btn' => 'Update password',
            'acc.note' => 'Your game-account credentials are never shown on this page.',
        ],
        'My orders' => [
            'orders.title' => 'My Orders', 'orders.tab_all' => 'All', 'orders.tab_review' => 'Review', 'orders.tab_confirmed' => 'Confirmed', 'orders.tab_completed' => 'Completed', 'orders.tab_other' => 'Other',
            'orders.id' => 'Order ID', 'orders.date' => 'Date', 'orders.view' => 'View Details', 'orders.send_wa' => 'Send on WhatsApp', 'orders.pay' => 'Complete payment',
            'orders.empty' => 'No orders here yet.', 'orders.browse' => 'Browse games',
        ],
        'Order details' => [
            'order.back' => 'My Orders', 'order.title' => 'Order {id}', 'order.placed' => 'Placed {date}',
            'order.n_awaiting_wa' => 'Your order is created. Send it to us on WhatsApp, pay there, and we will complete your order in the chat.',
            'order.n_awaiting' => 'Your order was created. Please complete the payment step so we can review it.',
            'order.n_confirmed' => 'Your order is confirmed. We will contact you on WhatsApp for any details we need.',
            'order.n_processing' => 'We are processing your order now.', 'order.n_completed' => 'Your order is completed. Thank you for choosing GAME FOREST!',
            'order.n_verification_pending' => 'Your payment confirmation is pending. We are verifying your Transaction ID automatically.',
            'order.n_expired' => 'This order expired because the payment could not be verified within 24 hours. Contact support if you already paid.',
            'order.n_cancelled' => 'This order was cancelled.', 'order.n_rejected' => 'There is an issue with this order. See the note below or contact support.',
            'order.send_wa' => 'Send order on WhatsApp & pay', 'order.pay' => 'Complete payment', 'order.support' => 'Contact support on WhatsApp',
            'order.items' => 'Items', 'order.pack' => 'Pack', 'order.qty' => 'Qty', 'order.price' => 'Price', 'order.total' => 'Total',
            'order.details' => 'Your order details', 'order.game' => 'Game', 'order.view_img' => 'View image', 'order.img_deleted' => 'Image automatically deleted after {days} days.',
            'order.pw' => 'Game account password', 'order.pw_note' => 'Stored securely. Only authorised staff can open it, and it is deleted when your order is closed.',
            'order.payment' => 'Payment details', 'order.method' => 'Method', 'order.amount' => 'Amount', 'order.sender' => 'Sender number', 'order.trx' => 'Transaction ID',
            'order.submitted' => 'Submitted', 'order.shot' => 'Screenshot', 'order.no_shot' => 'None uploaded', 'order.shot_removed' => 'Payment screenshot removed by our team.',
            'order.shot_deleted' => 'Payment screenshot automatically deleted after {days} days.', 'order.timeline' => 'Status timeline',
            'order.messages' => 'Messages', 'order.you' => 'You', 'order.team' => 'GAME FOREST team', 'order.system' => 'GAME FOREST', 'order.no_msgs' => 'No messages yet.',
            'order.msg_ph' => 'Write a message to our team…', 'order.msg_warn' => 'Never post your game or website password in a message.', 'order.send' => 'Send',
        ],
        'Payment page' => [
            'pay.order' => 'Order', 'pay.exact' => 'Exact amount to send', 'pay.send_to' => 'Send {type} to', 'pay.none' => 'No payment method is available right now. Please contact support.',
            'pay.steps' => 'Payment instructions', 'pay.file_help' => 'Only image files (JPG, PNG, WEBP). Videos, PDFs and other files are rejected. Max {mb} MB.',
            'pay.footer' => 'Submitting proof does not confirm your payment. Our team verifies every payment manually.',
        ],
        'Automatic payment verification' => [
            'pv.title' => 'Pay, then enter your Transaction ID',
            'pv.exact_warn' => 'Send exactly {amount}. A different amount cannot be confirmed automatically.',
            'pv.trx_label' => 'Transaction ID (TrxID / TxnID)',
            'pv.trx_help' => 'Copy it exactly from the confirmation SMS you get after paying. Only the Transaction ID is needed — no screenshot or sender number.',
            'pv.button' => 'Submit Transaction ID',
            'pv.footer' => 'Your order is marked paid only when our payment records show this Transaction ID with exactly the amount above.',
            'pv.pending_flash' => 'Payment confirmation pending. We are checking your Transaction ID now.',
            'pv.confirmed_now' => 'Payment Confirmed! Thank you — we are processing your order.',
            'pv.box_pending' => 'Payment Confirmation Pending — Transaction ID {trx}. We check it automatically against our payment records. This usually takes a few minutes, but can take longer if our payment phone is offline. If no matching payment is found, the request expires on {expires}.',
            'pv.box_review' => 'Payment Confirmation Pending — Transaction ID {trx}. Our team is checking this payment. You do not need to do anything.',
            'pv.box_mismatch' => 'Payment verification failed: the amount paid with Transaction ID {trx} does not match your order total. Your order has not been paid. Please contact support.',
            'pv.box_duplicate' => 'Payment verification failed: Transaction ID {trx} has already been used for a payment.',
            'pv.box_confirmed' => 'Payment Confirmed — Transaction ID {trx}.',
            'pv.box_expired' => 'This payment request expired because no matching payment was verified within 24 hours. If you paid, please contact support with your Transaction ID.',
            'pay.choose_first' => 'Choose a payment method above to see what to enter.',
            'pv.try_again' => 'You can submit a different Transaction ID below, or contact support.',
        ],
        'Errors & maintenance' => [
            'maint.title' => 'We\'ll be right back', 'maint.text' => 'GAME FOREST is undergoing a short maintenance. Please check again soon.',
            'page.empty' => 'This page is empty.',
        ],
        'Visual editor placeholders' => [
            'editor.image_ph' => 'Image — click to choose', 'editor.banner_ph' => 'Add banner images in the editor', 'editor.add_cards' => 'Add cards in the side panel',
        ],
    ];
}
function texts_flat(): array
{
    static $flat = null;
    if ($flat === null) {
        $flat = [];
        foreach (texts_groups() as $g => $items) { foreach ($items as $k => $d) { $flat[$k] = ['d' => $d, 'g' => $g]; } }
    }
    return $flat;
}
/** Translate/look up an editable text. Returns plain text (escape it with e() when printing). */
function tx(string $key, array $vars = []): string
{
    $d = $GLOBALS['GF_DESIGN'] ?? null;
    if ($d === null && function_exists('front_design')) {
        try { $d = front_design(); } catch (Throwable $e) { $d = null; }
    }
    $flat = texts_flat();
    $s = $d['texts'][$key] ?? ($flat[$key]['d'] ?? $key);
    foreach ($vars as $k => $v) { $s = str_replace('{' . $k . '}', (string)$v, $s); }
    return $s;
}
function txe(string $key, array $vars = []): string { return e(tx($key, $vars)); }
