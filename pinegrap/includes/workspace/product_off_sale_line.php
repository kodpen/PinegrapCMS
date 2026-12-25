<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a product goes on being sold after the Workspace takes it off sale,
 * itself, with its group or by deleting it: the line on a proposed change, a bulk change and the record drawer after
 * its save, the words of the decision, and what an assistant is told as it
 * proposes one. It never refuses and asks nothing before Apply. The facts
 * and the sentence are product_off_sale.php's.
 *
 * A line is pieces (pg_product_off_sale_pieces()): plain words and links the
 * screen draws itself, never markup.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

/**
 * Whether a change of one record takes products off sale: a product switched
 * off or deleted, a product group switched off. Pure.
 *
 * @param string $type
 * @param string $action
 * @param array  $values field => the value it writes
 * @return bool
 */
function ws_off_sale_switches($type, $action, $values)
{
    if (($type === 'product') && ($action === 'delete')) {
        return true;
    }

    return in_array($type, array('product', 'product_group'), true) && ($action === 'update') && is_array($values) && array_key_exists('enabled', $values) && empty($values['enabled']);
}

/**
 * The products such a change takes off sale, read before its write. A deleted
 * product is told whether it was on sale or not: the subscriptions go on
 * renewing what no list shows any more.
 *
 * @param string    $type
 * @param string    $action
 * @param int|int[] $record_ids the products or the groups
 * @return int[]
 */
function ws_off_sale_ids($type, $action, $record_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $record_ids))));

    if (!$ids || ($action === 'delete')) {
        return $ids;
    }

    if ($type !== 'product_group') {
        return pg_products_on_sale_among($ids);
    }

    // A group already off is written without its products.
    return pg_product_groups_going_off((array) db_values("SELECT id FROM product_groups WHERE (enabled = '1') AND (id IN (" . implode(',', $ids) . '))'));
}

/**
 * The facts of the products a change takes off sale. Of a group, and of many
 * products deleted, those that go on are counted and named.
 *
 * @param string $type
 * @param string $action
 * @param int[]  $product_ids
 * @return array pg_product_off_sale_facts()
 */
function ws_off_sale_facts($type, $action, $product_ids)
{
    return (($type === 'product_group') || (($action === 'delete') && (count($product_ids) > 1))) ? pg_product_off_sale_facts_named($product_ids) : pg_product_off_sale_facts($product_ids);
}

/**
 * Which of the records a bulk change reaches it takes off sale. Pure.
 *
 * @param array $spec ws_bulk_input()'s
 * @param int[] $ids  the records it reaches
 * @return int[]
 */
function ws_off_sale_bulk_ids($spec, $ids)
{
    if (!is_array($spec) || !in_array($spec['type'] ?? '', array('product', 'product_group'), true)) {
        return array();
    }

    if (($spec['type'] === 'product') && (($spec['action'] ?? '') === 'delete')) {
        return array_values((array) $ids);
    }

    if ((($spec['action'] ?? '') !== 'update') || (($spec['field'] ?? '') !== 'enabled')) {
        return array();
    }

    if (($spec['operation'] ?? '') === 'set') {
        return empty($spec['value']) ? array_values((array) $ids) : array();
    }

    if (($spec['operation'] ?? '') !== 'values') {
        return array();
    }

    $off = array_filter((array) ($spec['values'] ?? array()), function ($value) {
        return empty($value);
    });

    return array_values(array_intersect((array) $ids, array_keys($off)));
}

/**
 * The line the facts make, or null when the products go on nowhere.
 *
 * @param array $facts pg_product_off_sale_facts()
 * @return array|null pieces
 */
function ws_off_sale_line($facts)
{
    $pieces = pg_product_off_sale_pieces($facts);

    return $pieces ? array('pieces' => $pieces) : null;
}

/**
 * The line of a change of one record: what it will leave on sale while it
 * waits, and what still goes on once it is applied, as long as the product
 * stays off sale. Which products a group took off is not kept, so its card
 * says it while it waits and its decision after.
 *
 * @param string $type
 * @param string $action
 * @param int    $record_id
 * @param array  $values
 * @param string $status    the change's
 * @return array|null pieces
 */
function ws_off_sale_line_change($type, $action, $record_id, $values, $status)
{
    if (!in_array($status, array('pending', 'applied'), true) || !ws_off_sale_switches($type, $action, $values)) {
        return null;
    }

    if (($type === 'product_group') || (($action === 'delete') && ($status === 'pending'))) {
        return ($status === 'pending') ? ws_off_sale_line(ws_off_sale_facts($type, $action, ws_off_sale_ids($type, $action, $record_id))) : null;
    }

    $on_sale = (bool) pg_products_on_sale_among(array((int) $record_id));

    return ($on_sale === ($status === 'pending')) ? ws_off_sale_line(pg_product_off_sale_facts(array((int) $record_id))) : null;
}

/**
 * The line of a bulk change: read from the records it reaches while it
 * waits, from the facts its end kept once it is applied.
 *
 * @param array      $spec   ws_bulk_input()'s
 * @param array      $row    ws_ai_changes
 * @param array|null $viewer
 * @return array|null pieces
 */
function ws_off_sale_line_bulk($spec, $row, $viewer = null)
{
    if ((string) $row['status'] === 'applied') {
        $state = json_decode((string) $row['snapshot'], true);

        return is_array($state['off_sale'] ?? null) ? ws_off_sale_line($state['off_sale']) : null;
    }

    return ((string) $row['status'] === 'pending') ? ws_off_sale_line(ws_off_sale_facts($spec['type'] ?? '', $spec['action'] ?? '', ws_off_sale_bulk_before($spec, $viewer))) : null;
}

/**
 * The products a bulk change will take off sale, read before its first
 * write.
 *
 * @param array      $spec
 * @param array|null $viewer
 * @param int[]|null $ids    the records it reaches; null to read them
 * @return int[]
 */
function ws_off_sale_bulk_before($spec, $viewer = null, $ids = null)
{
    // Asked with a stand-in first, so no other bulk change is matched here.
    $probe = (($spec['operation'] ?? '') === 'values') ? array_keys((array) ($spec['values'] ?? array())) : array(1);

    if (!is_array($spec) || !ws_off_sale_bulk_ids($spec, $probe)) {
        return array();
    }

    return ws_off_sale_ids($spec['type'], $spec['action'], ws_off_sale_bulk_ids($spec, ($ids === null) ? ws_bulk_match($spec, $viewer)['ids'] : $ids));
}

/**
 * The facts at the end of a bulk change: of the products it was to take off
 * sale, those that are off.
 *
 * @param array $spec
 * @param int[] $before ws_off_sale_bulk_before()
 * @return array pg_product_off_sale_facts()
 */
function ws_off_sale_bulk_after($spec, $before)
{
    return ws_off_sale_facts($spec['type'] ?? '', $spec['action'] ?? '', array_diff((array) $before, pg_products_on_sale_among($before)));
}

/**
 * The facts of one change after its write: of a product that was on sale
 * before it and is not any more, of a deleted one, and of the products a
 * group took off with it.
 *
 * @param string     $type
 * @param string     $action
 * @param array|null $record the record as it was before the write
 * @param array      $values
 * @param array      $done   the writer's answer: going_off, the products a
 *                           group's switch was to take off
 * @return array pg_product_off_sale_facts()
 */
function ws_off_sale_facts_after($type, $action, $record, $values, $done = array())
{
    if (!ws_off_sale_switches($type, $action, $values) || !is_array($record)) {
        return pg_product_off_sale_facts(array());
    }

    if ($type === 'product_group') {
        return pg_products_switched_off_facts_named($done['going_off'] ?? array());
    }

    if ($action === 'delete') {
        return pg_product_off_sale_facts(array((int) $record['id']));
    }

    $was = !empty($record['enabled']);

    return pg_product_switched_off_facts($was ? array((int) $record['id']) : array());
}

/**
 * The sentence as a message carries it: a bundle by its tag, which shows its
 * name to who may see it and leads there. '' when there is nothing to say.
 *
 * @param array $facts pg_product_off_sale_facts()
 * @return string
 */
function ws_off_sale_said($facts)
{
    $said = '';

    foreach (pg_product_off_sale_pieces($facts) as $piece) {
        if (!$piece['list']) {
            $said .= ($piece['product'] > 0) ? '<#product:' . $piece['product'] . '>' : $piece['text'];
        }
    }

    return $said;
}

/**
 * What an assistant or an application is told as it proposes changes: one
 * plain sentence for all the products they switch off, '' for none.
 *
 * @param array[]    $rows   ws_changes_input() rows
 * @param array|null $viewer the person who will apply them
 * @return string
 */
function ws_off_sale_proposed_text($rows, $viewer = null)
{
    $ids = array();
    $named = false;

    foreach ((array) $rows as $row) {
        $fields = (array) ($row['fields'] ?? array());
        $bulk = (($row['action'] ?? '') === 'bulk');
        $type = (string) (($bulk ? ($fields['type'] ?? '') : ($row['type'] ?? '')));
        $action = (string) (($bulk ? ($fields['action'] ?? '') : ($row['action'] ?? '')));

        if ($bulk) {
            $found = ws_off_sale_bulk_before($fields, $viewer);
        } elseif (ws_off_sale_switches($type, $action, array_column($fields, 'to', 'name'))) {
            $found = ws_off_sale_ids($type, $action, (int) $row['record_id']);
        } else {
            continue;
        }

        $ids = array_merge($ids, $found);
        $named = $named || ($type === 'product_group') || (($action === 'delete') && (count($ids) > 1));
    }

    return $ids ? pg_product_off_sale_sentence($named ? pg_product_off_sale_facts_named($ids) : pg_product_off_sale_facts($ids), false) : '';
}

/**
 * The same for the answer of an assistant's own tool: still_sold, or no key.
 *
 * @param array[]    $rows   ws_changes_input() rows
 * @param array|null $viewer the person who will apply them
 * @return array
 */
function ws_off_sale_told($rows, $viewer = null)
{
    $goes_on = ws_off_sale_proposed_text($rows, $viewer);

    return ($goes_on !== '') ? array('still_sold' => $goes_on . ' Say so in your answer.') : array();
}
