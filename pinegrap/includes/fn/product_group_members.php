<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The members of a product group with many products on Edit Product Group:
 * the page carries a short list of them all (id, place, name) and the rows
 * of the first ones, and the save gets one field, member_changes, with what
 * was changed on the screen. It is applied to the members as they are
 * stored at that moment, so a member that was never drawn keeps its row.
 *
 * Loaded where it is needed (require_once), not by functions.php. Its
 * browser side is assets/js/product_group_members.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * How many members Edit Product Group draws a row for. A group that holds
 * no more than this is drawn whole and saved from its rows.
 *
 * @return int
 */
function pg_product_group_members_limit()
{
    return 100;
}

/**
 * The live members of a group, without what only a row shows. A product
 * linked twice (the table has no unique key) is listed once, with the place
 * read last, as the save reads it.
 *
 * @param int $product_group_id
 * @return array list of array('id' => int, 'name' => string, 'sort_order' => int)
 */
function pg_product_group_members_stored($product_group_id)
{
    $members = array();

    foreach ((array) db_items(
        "SELECT products_groups_xref.product AS id, products_groups_xref.sort_order, products.name
        FROM products_groups_xref
        INNER JOIN products ON products.id = products_groups_xref.product
        WHERE products_groups_xref.product_group = '" . (int) $product_group_id . "'" . pg_catalog_bin_live_sql('products')) as $row) {
        $members[(int) $row['id']] = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'sort_order' => (int) $row['sort_order']);
    }

    return array_values($members);
}

/**
 * The members and the products to be added as the screen draws them: each
 * with the place it is stored with ('opened', null for a product that is not
 * in the group), its place on the form and whether it is ticked. In the
 * order the browser ranks them: by place, then by name, byte by byte. Pure.
 *
 * @param array      $stored  pg_product_group_members_stored()
 * @param array      $added   Products ticked in a refused save that the group
 *                            does not hold: 'id', 'name'
 * @param array|null $redraw  pg_product_group_form_redraw_members()
 * @return array list of 'id', 'name', 'opened', 'place', 'in'
 */
function pg_product_group_members_entries($stored, $added = array(), $redraw = null)
{
    $ticked = ($redraw !== null) ? array_flip($redraw['ticked']) : array();
    $entries = array();

    foreach (array($stored, $added) as $source => $rows) {
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $opened = ($source === 0) ? (int) $row['sort_order'] : null;
            $place = isset($redraw['orders']['product_' . $id]) ? $redraw['orders']['product_' . $id] : (string) $opened;

            $entries[] = array(
                'id' => $id,
                'name' => (string) $row['name'],
                'opened' => $opened,
                'place' => $place,
                'in' => ($redraw === null) || isset($ticked[$id]),
                'index' => count($entries),
            );
        }
    }

    usort($entries, function ($a, $b) {
        return ((int) $a['place'] <=> (int) $b['place']) ?: (strcmp($a['name'], $b['name']) ?: ($a['index'] <=> $b['index']));
    });

    return $entries;
}

/**
 * Whether the form differs from what is stored for one entry of
 * pg_product_group_members_entries(). Pure.
 *
 * @param array $entry
 * @return bool
 */
function pg_product_group_members_entry_changed($entry)
{
    return ($entry['opened'] === null) || !$entry['in'] || ((int) $entry['place'] !== $entry['opened']);
}

/**
 * The products a row is drawn for: the first ones and, when the form was
 * posted without the script, every one changed on it, since only a drawn row
 * can post its change again. Pure.
 *
 * @param array $entries      pg_product_group_members_entries()
 * @param bool  $all_changed
 * @return int[]
 */
function pg_product_group_members_drawn($entries, $all_changed = false)
{
    $ids = array();

    foreach (array_values($entries) as $index => $entry) {
        if (($index < pg_product_group_members_limit()) || ($all_changed && pg_product_group_members_entry_changed($entry))) {
            $ids[] = $entry['id'];
        }
    }

    return $ids;
}

/**
 * The list the page carries for the script: [id, stored place, name] of an
 * entry as stored, with [..., place on the form, 1 when ticked] added for a
 * changed one. Safe inside a <script> element. Pure.
 *
 * @param array $entries pg_product_group_members_entries()
 * @return string JSON
 */
function pg_product_group_members_script_list($entries)
{
    $list = array();

    foreach ($entries as $entry) {
        $item = array($entry['id'], $entry['opened'], $entry['name']);

        if (pg_product_group_members_entry_changed($entry)) {
            $item[] = (string) $entry['place'];
            $item[] = $entry['in'] ? 1 : 0;
        }

        $list[] = $item;
    }

    // A name with a broken character loses the name, never the list.
    return (string) json_encode($list, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/**
 * The form's opened_values without the places of the products it draws no
 * row for: only a drawn row posts its place. One that cannot be read stays as
 * it is. Pure.
 *
 * @param string $opened_values pg_product_group_form_opened_values()
 * @param int[]  $drawn_ids
 * @return string JSON
 */
function pg_product_group_members_opened_values($opened_values, $drawn_ids)
{
    $opened = json_decode((string) $opened_values, true);

    if (!is_array($opened) || !is_array($opened['orders'] ?? null)) {
        return (string) $opened_values;
    }

    $drawn = array_flip($drawn_ids);

    foreach (array_keys($opened['orders']) as $key) {
        if (preg_match('/^product_([0-9]+)$/', (string) $key, $match) && !isset($drawn[(int) $match[1]])) {
            unset($opened['orders'][$key]);
        }
    }

    $opened['orders'] = (object) $opened['orders'];

    return (string) json_encode($opened);
}

/**
 * What the member_changes field says: {"out": [7], "add": {"9": "4"},
 * "places": {"12": "5"}}, the products taken out, those added and the
 * members given another place. null when the field is not posted or empty (a
 * form drawn whole, or one posted without the script), false when it cannot
 * be read: another shape, an id that is none, one product named twice or no
 * whole number from 0 to 65535 as a place. Pure.
 *
 * @param mixed $posted
 * @return array|false|null 'out' => int[], 'add' and 'places' => id => place
 */
function pg_product_group_members_changes($posted)
{
    if (($posted === null) || ($posted === '')) {
        return null;
    }

    $sent = is_string($posted) ? json_decode($posted, true) : null;

    if (!is_array($sent) || array_diff(array_keys($sent), array('out', 'add', 'places')) || (count($sent) !== 3)) {
        return false;
    }

    $changes = array('out' => array(), 'add' => array(), 'places' => array());
    $seen = array();

    foreach ($changes as $kind => $empty) {
        if (!is_array($sent[$kind])) {
            return false;
        }

        foreach ($sent[$kind] as $key => $value) {
            $id = ($kind === 'out') ? $value : $key;

            if (!(is_int($id) || is_string($id)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) || isset($seen[(int) $id])) {
                return false;
            }

            $seen[(int) $id] = true;

            if ($kind === 'out') {
                $changes['out'][] = (int) $id;
                continue;
            }

            $place = (is_int($value) || is_string($value)) ? pg_product_group_form_sort_order($value) : false;

            if ($place === false) {
                return false;
            }

            $changes[$kind][(int) $id] = $place;
        }
    }

    return $changes;
}

/**
 * The posted form with its member_changes written as the fields the save
 * reads: the products it names as the listed rows, ticked or not, with their
 * places. Every other member is then one the form did not list, whose row
 * the save leaves as it is. A field that cannot be read changes no member. A
 * form without the field is left alone. Pure but for $known.
 *
 * @param array    $post
 * @param int[]    $stored_ids  Products linked to the group now
 * @param callable $known       int[] => those of them that are products
 * @return array 'post' => array, 'broken' => bool
 */
function pg_product_group_members_apply($post, $stored_ids, $known = 'pg_product_group_members_known')
{
    $changes = pg_product_group_members_changes($post['member_changes'] ?? null);

    if ($changes === null) {
        return array('post' => $post, 'broken' => false);
    }

    foreach (array_keys($post) as $field) {
        if (preg_match('/^sort_order_product_[0-9]+$/', (string) $field)) {
            unset($post[$field]);
        }
    }

    $post['products'] = array();
    $post['listed_product_ids'] = '';

    if ($changes === false) {
        return array('post' => $post, 'broken' => true);
    }

    $stored = array_flip(array_map('intval', (array) $stored_ids));

    // A member taken out elsewhere meanwhile is not linked again for having
    // been moved here.
    $moved = array_intersect_key($changes['places'], $stored);
    $new_ids = array_keys(array_diff_key($changes['add'], $stored));
    $added = $new_ids ? array_intersect_key($changes['add'], array_flip(array_map('intval', $known($new_ids)))) : array();

    foreach ($moved + $added as $id => $place) {
        $post['products'][] = (string) $id;
        $post['sort_order_product_' . $id] = (string) $place;
    }

    $post['listed_product_ids'] = implode(',', array_merge(array_values(array_intersect($changes['out'], array_keys($stored))), array_keys($moved)));

    return array('post' => $post, 'broken' => false);
}

/**
 * Those of the ids that are products.
 *
 * @param int[] $ids
 * @return array
 */
function pg_product_group_members_known($ids)
{
    return (array) db_values("SELECT id FROM products WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")");
}
