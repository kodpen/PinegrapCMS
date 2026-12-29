<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Duplicate on a menu (duplicate_menu.php): a new menu row and a copy of
 * every item the original prints, each tied to the copy of its parent. A
 * failed insert deletes what was made, so no half copy stays behind.
 *
 * Loaded where it is needed (require_once), not by functions.php; it uses
 * pg_menu_tree_flatten() (includes/fn/content.php).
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
 * A menu's items in the order they are copied: the order the site prints
 * them (sort_order, then id, as pg_menu_tree() reads them), depth first, so a
 * parent always comes before its children. An item the menu never prints (its
 * parent is gone, or a parent loop) is left out. Pure.
 *
 * @param array $rows  menu items with id, parent_id and sort_order
 * @return array  the rows to copy, without the 'level' the walk adds
 */
function pg_menu_duplicate_order(array $rows)
{
    usort($rows, function ($a, $b) {
        $order = (int) $a['sort_order'] - (int) $b['sort_order'];

        return ($order !== 0) ? $order : ((int) $a['id'] - (int) $b['id']);
    });

    $list = array();

    foreach (pg_menu_tree_flatten($rows) as $row) {
        unset($row['level']);
        $list[] = $row;
    }

    return $list;
}

/**
 * Copies a menu row and its items through $insert, each item under the copy
 * of its parent. Pure but for the two callables.
 *
 * @param array    $menu    the new menu's columns (name already made unique)
 * @param array    $items   the original's items with id, parent_id and their columns
 * @param callable $insert  (table, columns) => new id, or 0 when the insert failed
 * @param callable $undo    (new menu id) => deletes that menu and its items
 * @return int  the new menu's id, or 0 when nothing was kept
 */
function pg_menu_duplicate_copy(array $menu, array $items, callable $insert, callable $undo)
{
    $new_menu_id = (int) $insert('menus', $menu);

    if ($new_menu_id < 1) {
        return 0;
    }

    // Original item id => id of its copy; the top level has parent 0.
    $copies = array(0 => 0);

    foreach (pg_menu_duplicate_order($items) as $item) {
        $old_id = (int) $item['id'];
        $row = $item;
        unset($row['id']);
        $row['menu_id'] = $new_menu_id;
        $row['parent_id'] = $copies[(int) $item['parent_id']];

        $new_id = (int) $insert('menu_items', $row);

        if ($new_id < 1) {
            $undo($new_menu_id);
            return 0;
        }

        $copies[$old_id] = $new_id;
    }

    return $new_menu_id;
}

/**
 * Duplicates menu $menu_id under $new_name for user $user_id.
 *
 * @param int    $menu_id
 * @param string $new_name  a name no menu has (get_unique_name())
 * @param int    $user_id
 * @return int  the new menu's id, or 0 when the menu was not duplicated
 */
function pg_menu_duplicate($menu_id, $new_name, $user_id)
{
    $menu_id = (int) $menu_id;
    $user_id = (int) $user_id;

    $result = db_q(
        "SELECT effect, first_level_popup_position, second_level_popup_position, class, active_item_class
        FROM menus
        WHERE id = ?",
        array($menu_id));
    $menu = $result ? mysqli_fetch_assoc($result) : null;

    if (!$menu) {
        return 0;
    }

    $menu = array('name' => (string) $new_name) + $menu;

    $result = db_q(
        "SELECT id, parent_id, name, sort_order, link_page_id, link_url, link_target, security, class
        FROM menu_items
        WHERE menu_id = ?",
        array($menu_id));

    if (!$result) {
        return 0;
    }

    $items = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }

    // Table and column names come from the two reads above, never from the request.
    $made = array('menus' => array(), 'menu_items' => array());
    $insert = function ($table, array $row) use ($user_id, &$made) {
        $values = array();

        foreach ($row as $value) {
            $values[] = (string) $value;
        }

        $values[] = $user_id;
        $values[] = $user_id;

        $ok = db_q(
            "INSERT INTO " . $table . " (" . implode(', ', array_keys($row)) . ", created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
            VALUES (" . str_repeat('?, ', count($row)) . "?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())",
            $values);

        if (!$ok) {
            error_log('Pinegrap: menu duplicate insert into ' . $table . ' failed: ' . mysqli_error(db::$con));
            return 0;
        }

        $made[$table][] = (int) mysqli_insert_id(db::$con);

        return end($made[$table]);
    };

    $undo = function ($new_menu_id) {
        db_q("DELETE FROM menu_items WHERE menu_id = ?", array((int) $new_menu_id));
        db_q("DELETE FROM menus WHERE id = ?", array((int) $new_menu_id));
    };

    $new_menu_id = pg_menu_duplicate_copy($menu, $items, $insert, $undo);

    if ($new_menu_id > 0) {
        pg_audit_record('create', 'menus', $new_menu_id);
        pg_audit_copied('menus', $new_menu_id, $menu_id);
        pg_audit_record_many('create', 'menu_items', pg_audit_created_rows($made['menu_items']));

        // Made in the order they were copied in.
        foreach (pg_menu_duplicate_order($items) as $index => $item) {
            pg_audit_copied('menu_items', $made['menu_items'][$index] ?? 0, (int) $item['id']);
        }
    }

    return $new_menu_id;
}
