<?php
// Purchase methods per game (e.g. UID top-up, In-app purchase, Gift, Gift card, Account login).
// A game without purchase methods works exactly as before. With methods, the customer first chooses one,
// then sees only that method's packs (plus packs sold through "All methods") and that method's order form.

function game_purchase_methods(int $gameId, bool $enabledOnly = true): array
{
    return fetch_all('SELECT * FROM game_purchase_methods WHERE game_id=?' . ($enabledOnly ? ' AND is_enabled=1' : '') . ' ORDER BY sort_order, id', [$gameId]);
}
function game_purchase_method(int $gameId, int $id): ?array
{
    return $id > 0 ? fetch_one('SELECT * FROM game_purchase_methods WHERE id=? AND game_id=? AND is_enabled=1', [$id, $gameId]) : null;
}
/** Packs offered through a method: packs assigned to it + packs for all methods. */
function packs_for_method(array $packs, ?array $pm): array
{
    if (!$pm) { return $packs; }
    return array_values(array_filter($packs, function ($p) use ($pm) { return empty($p['purchase_method_id']) || (int)$p['purchase_method_id'] === (int)$pm['id']; }));
}
/** The game row as seen through a method: the method's own order form replaces the game form when set. */
function game_with_method(array $g, ?array $pm): array
{
    $g['_pm'] = $pm;
    if ($pm && !empty($pm['form_id'])) { $g['form_id'] = (int)$pm['form_id']; }
    return $g;
}
/**
 * Resolve the method for a request. Returns [method|null, error]. When the game has methods,
 * a valid enabled method is required (decided on the server, never trusted from the page).
 */
function resolve_purchase_method(array $g, $id): array
{
    $methods = game_purchase_methods((int)$g['id']);
    if (!$methods) { return [null, '']; }
    $pm = game_purchase_method((int)$g['id'], (int)$id);
    if (!$pm) { return [null, 'Please choose how you want to buy first.']; }
    return [$pm, ''];
}
