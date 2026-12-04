<?php
// Pack visibility, stock status and lifecycle (hide / archive / restore / delete).
//
// One rule decides what customers can see and buy, used by every public query:
//   visible  = not archived, not hidden, not deleted
//   buyable  = visible AND in stock (is_available = 1)
// Out-of-stock packs stay visible (price shown, purchase disabled). Hidden, archived
// and deleted packs never reach the public site, checkout or order creation.

/** SQL condition for packs that customers may see. $a = table alias ('' or 'p'). */
function pack_public_sql(string $a = ''): string
{
    $p = $a !== '' ? $a . '.' : '';
    return "{$p}archived=0 AND {$p}is_hidden=0 AND {$p}deleted_at IS NULL";
}

function pack_state(array $p): string
{
    if (!empty($p['deleted_at'])) { return 'deleted'; }
    if ((int)$p['archived'] === 1) { return 'archived'; }
    if ((int)($p['is_hidden'] ?? 0) === 1) { return 'hidden'; }
    return (int)$p['is_available'] === 1 ? 'available' : 'out_of_stock';
}
function pack_is_buyable(array $p): bool
{
    return pack_state($p) === 'available';
}

/** Number of order lines that reference this pack (orders keep their own name/price snapshot). */
function pack_order_refs(int $packId): int
{
    return (int)fetch_val('SELECT COUNT(*) FROM order_items WHERE pack_id=?', [$packId]);
}

/**
 * Apply one lifecycle action to a pack of the given game.
 * Returns [ok, message]. Never removes order history.
 */
function pack_action(int $gameId, int $packId, string $action): array
{
    $p = fetch_one('SELECT * FROM packs WHERE id=? AND game_id=?', [$packId, $gameId]);
    if (!$p) { return [false, 'Pack not found.']; }
    $name = '“' . $p['name'] . '”';
    $t = now();
    switch ($action) {
        case 'stock_out':
            q('UPDATE packs SET is_available=0, updated_at=? WHERE id=?', [$t, $packId]);
            return [true, "$name is now Out of Stock. Customers can see it but cannot buy it."];
        case 'stock_in':
            q('UPDATE packs SET is_available=1, updated_at=? WHERE id=?', [$t, $packId]);
            return [true, "$name is available again and can be purchased."];
        case 'hide':
            q('UPDATE packs SET is_hidden=1, updated_at=? WHERE id=?', [$t, $packId]);
            return [true, "$name is hidden from the website. It stays in your list for later."];
        case 'show':
            q('UPDATE packs SET is_hidden=0, updated_at=? WHERE id=?', [$t, $packId]);
            return [true, "$name is visible on the website again."];
        case 'archive':
            q('UPDATE packs SET archived=1, updated_at=? WHERE id=? AND deleted_at IS NULL', [$t, $packId]);
            return [true, "$name was archived. Find it under “Archived packs” below."];
        case 'restore':
            if (!empty($p['deleted_at'])) { return [false, 'Deleted packs cannot be restored. Create a new pack instead.']; }
            q('UPDATE packs SET archived=0, updated_at=? WHERE id=?', [$t, $packId]);
            return [true, "$name was restored to the active list" . ((int)$p['is_hidden'] ? ' (still hidden — click Show to publish it).' : '.')];
        case 'delete':
            $refs = pack_order_refs($packId);
            if ($refs === 0) {
                q('DELETE FROM packs WHERE id=? AND game_id=?', [$packId, $gameId]);
                return [true, "$name was permanently deleted."];
            }
            // Orders reference it: keep the row so order history and reports stay intact.
            q('UPDATE packs SET deleted_at=?, archived=1, is_hidden=1, is_available=0, is_featured=0, updated_at=? WHERE id=?', [$t, $t, $packId]);
            return [true, "$name is used by $refs order line(s), so it was removed from the website and admin lists but kept for order history."];
    }
    return [false, 'Unknown action.'];
}
