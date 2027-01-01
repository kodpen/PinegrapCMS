<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stock per location, the operator's side: the locations edited in
 * Settings › Ecommerce, the stock history (view_stock_moves.php), the
 * transfer between two locations and the last moves on the product screen.
 *
 * Every write goes through the writer of includes/fn/stock_locations.php
 * (pg_stock_change()); this module plans, checks and reads. A transfer is
 * two changes in one transaction, so the product's total only moves when
 * one of the two locations is closed to sale.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations_closed.php');

/** Longest address kept on a location (the column is TEXT; the screen keeps it short). */
define('PG_STOCK_ADDRESS_LENGTH', 1000);

/** Moves the product screen shows. */
define('PG_STOCK_PRODUCT_MOVES', 10);

/**
 * The shown name of each move reason (pg_stock_reasons()).
 *
 * @return array reason => text
 */
function pg_stock_move_reason_labels()
{
    $labels = array(
        'panel'       => lang('Product screen'),
        'bulk_edit'   => lang('Bulk edit'),
        'import'      => lang('Import'),
        'checkout'    => lang('Order'),
        'local_sale'  => lang('Store sale'),
        'cancel'      => lang('Cancellation'),
        'return'      => lang('Customer return'),
        'barcode'     => lang('Barcode scan'),
        'api'         => lang('API'),
        'transfer'    => lang('Stock transfer'),
        'count'       => lang('Stock count'),
        'marketplace' => lang('Marketplace'),
        'erp'         => lang('Accounting'),
        'workspace'   => lang('Workspace'),
        'supplier_feed' => lang('Supplier feed'),
    );

    $out = array();

    foreach (pg_stock_reasons() as $reason) {
        $out[$reason] = isset($labels[$reason]) ? $labels[$reason] : $reason;
    }

    return $out;
}

/**
 * Who may open the stock history and make a transfer: the e-commerce
 * managers (validate_ecommerce_access()'s rule), on a site with e-commerce on.
 *
 * @param array $user
 * @return bool
 */
function pg_stock_moves_user_may($user)
{
    if (!is_array($user) || !isset($user['role']) || !is_numeric($user['role'])) {
        return false;
    }

    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        return false;
    }

    return ((int) $user['role'] < 3) || !empty($user['manage_ecommerce']);
}

/**
 * The history's filters, checked: unknown values are dropped, so nothing
 * from the request reaches the query unchecked.
 *
 * @param array $input        product_id, location_id, reason, from, to
 *                            (dates as YYYY-MM-DD, pg_date_input_iso())
 * @param array $location_ids the ids that exist
 * @return array product_id (int, 0 = all), location_id (int, 0 = all),
 *               reason ('' = all), from, to ('' or YYYY-MM-DD)
 */
function pg_stock_move_filters(array $input, array $location_ids)
{
    $location_ids = array_map('intval', $location_ids);

    $product_id = isset($input['product_id']) ? pg_stock_whole_number($input['product_id']) : null;
    $location_id = isset($input['location_id']) ? pg_stock_whole_number($input['location_id']) : null;
    $reason = isset($input['reason']) && is_string($input['reason']) ? $input['reason'] : '';

    $filters = array(
        'product_id'  => (($product_id !== null) && ($product_id > 0)) ? $product_id : 0,
        'location_id' => (($location_id !== null) && in_array($location_id, $location_ids, true)) ? $location_id : 0,
        'reason'      => in_array($reason, pg_stock_reasons(), true) ? $reason : '',
        'from'        => '',
        'to'          => '',
    );

    foreach (array('from', 'to') as $key) {
        if (isset($input[$key]) && is_string($input[$key]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input[$key])) {
            $parts = explode('-', $input[$key]);

            if (checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
                $filters[$key] = $input[$key];
            }
        }
    }

    // A period given backwards is read the right way round.
    if (($filters['from'] !== '') && ($filters['to'] !== '') && ($filters['from'] > $filters['to'])) {
        list($filters['from'], $filters['to']) = array($filters['to'], $filters['from']);
    }

    return $filters;
}

/**
 * The WHERE condition of the filters, with ? placeholders. The period runs
 * from the start of 'from' to the end of 'to' in the PHP time zone (the
 * site's, set by init.php).
 *
 * @param array $filters pg_stock_move_filters()
 * @return array array('sql' => string, 'params' => list)
 */
function pg_stock_move_condition(array $filters)
{
    $sql = array();
    $params = array();

    if (!empty($filters['product_id'])) {
        $sql[] = 'stock_moves.product_id = ?';
        $params[] = (int) $filters['product_id'];
    }

    if (!empty($filters['location_id'])) {
        $sql[] = 'stock_moves.location_id = ?';
        $params[] = (int) $filters['location_id'];
    }

    if (!empty($filters['reason'])) {
        $sql[] = 'stock_moves.reason = ?';
        $params[] = (string) $filters['reason'];
    }

    if (!empty($filters['from'])) {
        $sql[] = 'stock_moves.created_at >= ?';
        $params[] = (int) strtotime($filters['from'] . ' 00:00:00');
    }

    if (!empty($filters['to'])) {
        $sql[] = 'stock_moves.created_at < ?';
        $params[] = (int) strtotime($filters['to'] . ' 00:00:00 +1 day');
    }

    return array('sql' => $sql ? implode(' AND ', $sql) : '1 = 1', 'params' => $params);
}

/**
 * A product named in a filter or a transfer: its SKU (products.name, the
 * whole value) or '#' and its id.
 *
 * @param mixed $text
 * @return array array('sku' => string) or array('id' => int); empty when blank
 */
function pg_stock_product_reference($text)
{
    $text = is_scalar($text) ? trim((string) $text) : '';

    if ($text === '') {
        return array();
    }

    if (preg_match('/^#([0-9]{1,10})$/', $text, $parts)) {
        return array('id' => (int) $parts[1]);
    }

    return array('sku' => $text);
}

/**
 * The product a reference names: id, name (SKU), short description and
 * inventory, or null when none matches.
 *
 * @param mixed $text
 * @return array|null
 */
function pg_stock_find_product($text)
{
    $reference = pg_stock_product_reference($text);

    if (!$reference) {
        return null;
    }

    $product = isset($reference['id'])
        ? db_item("SELECT id, name, short_description, inventory FROM products WHERE id = '" . (int) $reference['id'] . "'")
        : db_item("SELECT id, name, short_description, inventory FROM products WHERE name = '" . e($reference['sku']) . "' ORDER BY id LIMIT 1");

    return $product ? $product : null;
}

/**
 * What a transfer would do, checked without writing.
 *
 * @param mixed $from_id
 * @param mixed $to_id
 * @param mixed $quantity
 * @param array $locations pg_stock_locations()
 * @return array ok, error ('' | 'quantity' | 'same' | 'from' | 'to'
 *               | 'to_disabled'), from, to, quantity
 */
function pg_stock_transfer_check($from_id, $to_id, $quantity, array $locations)
{
    $from_id = pg_stock_whole_number($from_id);
    $to_id = pg_stock_whole_number($to_id);
    $quantity = pg_stock_clean_quantity($quantity);

    $result = array('ok' => false, 'error' => '', 'from' => (int) $from_id, 'to' => (int) $to_id, 'quantity' => (int) $quantity);

    $known = array();

    foreach ($locations as $location) {
        $known[(int) $location['id']] = ((int) $location['enabled'] === 1);
    }

    if (($quantity === null) || ($quantity < 1)) {
        $result['error'] = 'quantity';
    } elseif (($from_id === null) || !isset($known[$from_id])) {
        $result['error'] = 'from';
    } elseif (($to_id === null) || !isset($known[$to_id])) {
        $result['error'] = 'to';
    } elseif ($from_id === $to_id) {
        $result['error'] = 'same';
    } elseif (!$known[$to_id]) {
        $result['error'] = 'to_disabled';
    } else {
        $result['ok'] = true;
    }

    return $result;
}

/**
 * The reference both moves of one transfer carry, so the history shows
 * them as a pair.
 *
 * @param int $product_id
 * @param int $from_id
 * @param int $to_id
 * @param int $now
 * @return string at most PG_STOCK_REF_LENGTH characters
 */
function pg_stock_transfer_ref($product_id, $from_id, $to_id, $now)
{
    return substr('T' . (int) $now . '-' . (int) $product_id . '-' . (int) $from_id . '-' . (int) $to_id, 0, PG_STOCK_REF_LENGTH);
}

/**
 * Move $quantity units of a product from one location to another: two
 * pg_stock_change() calls in one transaction, so both rows change or
 * neither does. The product's total is the same afterwards, so nothing is
 * announced; what one location can give is another than before, so the
 * bundles it is in, the marketplaces, the stored pages and a system that asks
 * for products changed since are told (pg_stock_web_moved()). Between a
 * location closed to sale and an open one the total changes, and the change
 * is announced as any other. An order that waits at the receiving location
 * takes its units first; one announcement follows, with what is left.
 *
 * @param int    $product_id
 * @param int    $from_id
 * @param int    $to_id
 * @param int    $quantity
 * @param string $note
 * @param array  $options user_id for both moves (the API's application
 *                        owner; default USER_ID)
 * @return array ok, error (pg_stock_transfer_check()'s, pg_stock_change()'s,
 *               'no_locations', 'bundle', 'recycled'), ref, from (the
 *               writer's answer), to
 */
function pg_stock_transfer($product_id, $from_id, $to_id, $quantity, $note = '', array $options = array())
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'ref' => '', 'from' => null, 'to' => null);
    };

    if (!pg_stock_has_locations()) {
        return $refuse('no_locations');
    }

    $check = pg_stock_transfer_check($from_id, $to_id, $quantity, pg_stock_locations());

    if (!$check['ok']) {
        return $refuse($check['error']);
    }

    // A bundle's stock is a cache of its components' (includes/fn/bundles.php):
    // its rows are never kept up, and the writer would put their sum in place
    // of the cached figure the shop sells from.
    if (function_exists('pg_bundle_ids_among') && pg_bundle_ids_among(array((int) $product_id))) {
        return $refuse('bundle');
    }

    // A product in the Recycle Bin keeps its stock as it was binned, as Edit
    // Product, the barcode screens and the Workspace leave it.
    if (function_exists('pg_catalog_product_binned') && pg_catalog_product_binned((int) $product_id)) {
        return $refuse('recycled');
    }

    $ref = pg_stock_transfer_ref($product_id, $check['from'], $check['to'], time());
    $options = array('transaction' => false, 'note' => (string) $note) + $options;

    db("START TRANSACTION");

    $taken = pg_stock_change($product_id, $check['from'], -$check['quantity'], 'transfer', $ref, $options);

    if (!$taken['ok']) {
        db("ROLLBACK");
        return $refuse($taken['error']);
    }

    $given = pg_stock_change($product_id, $check['to'], $check['quantity'], 'transfer', $ref, $options);

    if (!$given['ok']) {
        db("ROLLBACK");

        // The first half wrote the total without the units it took. A
        // products table still on MyISAM keeps that through the rollback,
        // so the total is written again from the rows the rollback restored.
        db(pg_stock_sum_sql($product_id));

        return $refuse($given['error']);
    }

    db("COMMIT");

    // Units an order at the receiving location already waits for are taken
    // there first, never at a location closed to sale. One announcement
    // follows, when the total is another than before: by that take, or
    // because one of the two locations is closed to sale.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
    $before = (int) $taken['total_before'];

    if (pg_stock_waiting_serve($product_id, $before <= 0) > 0) {
        $rows = pg_stock_rows($product_id);
        $given['after'] = (int) ($rows[$check['to']] ?? 0);
        $taken['after'] = (int) ($rows[$check['from']] ?? 0);
        $given['total'] = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");
    }

    if ((int) $given['total'] !== $before) {
        // The open one of the two; the receiving one when both are.
        $open = in_array($check['to'], pg_stock_closed_ids(pg_stock_locations()), true) ? $taken : $given;

        pg_stock_refresh_out_of_stock($product_id);

        if ((((int) $given['total'] <= 0) !== ($before <= 0)) && function_exists('pg_page_cache_mark_dirty')) {
            pg_page_cache_mark_dirty();
        }

        pg_product_stock_changed($product_id, $before, (int) $given['total'], 'transfer', array(
            'id'       => (int) $open['location_id'],
            'name'     => pg_stock_location_name($open['location_id']),
            'quantity' => (int) $open['after'],
        ));
    } else {
        pg_stock_web_moved($product_id);
    }

    return array('ok' => true, 'error' => '', 'ref' => $ref, 'from' => $taken, 'to' => $given);
}

/**
 * The notice of a transfer: the units that were moved, then what it did to
 * the product's stock, nothing when the total is as it was. Pure.
 *
 * @param int    $quantity the units moved
 * @param string $name     the product's name, plain text
 * @param array  $moved    pg_stock_transfer()'s answer
 * @return string HTML
 */
function pg_stock_transfer_notice_html($quantity, $name, array $moved)
{
    $one = ((int) $quantity === 1);
    $before = (int) $moved['from']['total_before'];
    $after = (int) $moved['to']['total'];
    $vars = array((int) $quantity, h($name));
    $html = $one
        ? lang(array('string' => '{var:1} unit of {var:2} was moved.', 'vars' => $vars))
        : lang(array('string' => '{var:1} units of {var:2} were moved.', 'vars' => $vars));

    if ($after === $before) {
        return $html;
    }

    $vars = array(pg_format_number($before, 0), pg_format_number($after, 0));

    if ($after > $before) {
        $total = $one
            ? lang(array('string' => 'It is for sale again: the product\'s stock went from {var:1} to {var:2}.', 'vars' => $vars))
            : lang(array('string' => 'They are for sale again: the product\'s stock went from {var:1} to {var:2}.', 'vars' => $vars));
    } else {
        $total = $one
            ? lang(array('string' => 'It is no longer for sale: the product\'s stock went from {var:1} to {var:2}.', 'vars' => $vars))
            : lang(array('string' => 'They are no longer for sale: the product\'s stock went from {var:1} to {var:2}.', 'vars' => $vars));
    }

    return $html . ' ' . h($total);
}

/**
 * The text a refused transfer shows.
 *
 * @param string $error
 * @return string
 */
function pg_stock_transfer_error_text($error)
{
    switch ($error) {
        case 'quantity':
            return lang('Enter a whole number of units, 1 or more.');
        case 'same':
            return lang('Choose two different locations.');
        case 'from':
        case 'to':
        case 'location':
            return lang('Choose a location from the list.');
        case 'to_disabled':
            return lang('The location the units go to is turned off.');
        case 'not_enough':
            return lang('The location the units come from does not hold that many.');
        case 'too_many':
            return lang('The location the units go to cannot hold that many.');
        case 'untracked':
            return lang('This product does not track its inventory.');
        case 'bundle':
            return lang('This product is a bundle: its stock follows the products in it. Change their stock instead.');
        case 'product':
            return lang('No product has this SKU.');
        case 'recycled':
            return lang('The product is in the Recycle Bin. Restore it in the Catalog Manager or choose another product.');
        case 'no_locations':
            return lang('Add a stock location first.');
    }

    return lang('The transfer could not be saved.');
}

/**
 * The Transfer dialog's field a refusal is about.
 *
 * @param string $error pg_stock_transfer()'s error, or 'product'
 * @return string the field's name; the quantity for anything else
 */
function pg_stock_transfer_error_field($error)
{
    $fields = array(
        'same' => 'transfer_to', 'to' => 'transfer_to', 'to_disabled' => 'transfer_to', 'location' => 'transfer_to', 'too_many' => 'transfer_to',
        'from' => 'transfer_from', 'not_enough' => 'transfer_from',
        'untracked' => 'transfer_product', 'bundle' => 'transfer_product', 'product' => 'transfer_product', 'recycled' => 'transfer_product',
    );

    return isset($fields[$error]) ? $fields[$error] : 'transfer_quantity';
}

/**
 * What a save of the Stock locations card changes, worked out without
 * writing. Locations are never deleted (their moves name them); one is
 * turned off instead. The default location stays on.
 *
 * @param array $posted    names => id => value: 'name', 'address', 'order',
 *                         'enabled' (ids that are on), 'default' (an id),
 *                         'new_name', 'new_address', 'closed' (ids closed
 *                         to sale; left out or null when the card drew no
 *                         such switch, and none is changed)
 * @param array $locations pg_stock_locations()
 * @param array $methods   pg_stock_location_methods()
 * @return array errors (field => code: 'name' | 'name_taken' | 'default_disabled'
 *               | 'default_closed' | 'method_closed'),
 *               updates (id => name, address, enabled, sort_order),
 *               default (id or 0 when unchanged), add (null or name, address),
 *               closed (id => 1 to close, 0 to open; changes only)
 */
function pg_stock_locations_save_plan(array $posted, array $locations, array $methods = array())
{
    $plan = array('errors' => array(), 'updates' => array(), 'default' => 0, 'add' => null, 'closed' => array());
    $closed = isset($posted['closed']) && is_array($posted['closed']) ? array_map('intval', array_keys($posted['closed'])) : null;

    $names = isset($posted['name']) && is_array($posted['name']) ? $posted['name'] : array();
    $addresses = isset($posted['address']) && is_array($posted['address']) ? $posted['address'] : array();
    $orders = isset($posted['order']) && is_array($posted['order']) ? $posted['order'] : array();
    $enabled = isset($posted['enabled']) && is_array($posted['enabled']) ? array_map('intval', array_keys($posted['enabled'])) : array();

    $current_default = pg_stock_pick_default($locations);
    $default = isset($posted['default']) ? pg_stock_whole_number($posted['default']) : null;
    $by_id = array();

    foreach ($locations as $location) {
        $by_id[(int) $location['id']] = $location;
    }

    if (($default === null) || !isset($by_id[$default])) {
        $default = $current_default;
    }

    // The name each location has after this save, compared as the import
    // compares stock:<name> headings (pg_stock_import_columns()): two of one
    // name could not be told apart, and a file brought back would write one
    // location's figure into the other's.
    $name_key = function ($name) {
        return pg_list_search_fold(trim((string) $name));
    };
    $keys_after = array();

    foreach ($by_id as $id => $location) {
        $keys_after[$id] = (array_key_exists($id, $names) && is_scalar($names[$id]))
            ? $name_key($names[$id])
            : $name_key($location['name']);
    }

    foreach ($by_id as $id => $location) {
        // A row the form did not post is left as it is.
        if (!array_key_exists($id, $names)) {
            continue;
        }

        $name = is_scalar($names[$id]) ? trim((string) $names[$id]) : '';

        if (($name === '') || (mb_strlen($name) > PG_STOCK_NAME_LENGTH)) {
            $plan['errors']['stock_location_name[' . $id . ']'] = 'name';
            continue;
        }

        // Only a name changed onto another location's is refused: a site
        // that holds two of one name from before still saves its card.
        if (($keys_after[$id] !== $name_key($location['name'])) && (count(array_keys($keys_after, $keys_after[$id], true)) > 1)) {
            $plan['errors']['stock_location_name[' . $id . ']'] = 'name_taken';
            continue;
        }

        $address = isset($addresses[$id]) && is_scalar($addresses[$id]) ? mb_substr(trim((string) $addresses[$id]), 0, PG_STOCK_ADDRESS_LENGTH) : (string) $location['address'];
        $order = isset($orders[$id]) ? pg_stock_whole_number($orders[$id]) : null;
        $order = (($order !== null) && ($order >= 0) && ($order <= 65535)) ? $order : (int) $location['sort_order'];
        $on = in_array($id, $enabled, true) ? 1 : 0;

        if (($id === $default) && !$on) {
            $plan['errors']['stock_location_enabled[' . $id . ']'] = 'default_disabled';
            continue;
        }

        $shut = ($closed === null) ? pg_stock_location_is_closed($location) : in_array($id, $closed, true);
        $refusal = $shut ? pg_stock_close_refusal($id, $default, $methods) : '';

        // One closed already with a method on it is not refused again: only
        // closing it, or making it the default, is.
        if (($refusal === 'default') || (($refusal === 'method') && !pg_stock_location_is_closed($location))) {
            $plan['errors']['stock_location_closed[' . $id . ']'] = $refusal . '_closed';
            continue;
        }

        if ($shut !== pg_stock_location_is_closed($location)) {
            $plan['closed'][$id] = $shut ? 1 : 0;
        }

        $row = array('name' => $name, 'address' => $address, 'enabled' => $on, 'sort_order' => $order);
        $was = array('name' => (string) $location['name'], 'address' => (string) $location['address'],
            'enabled' => (int) $location['enabled'], 'sort_order' => (int) $location['sort_order']);

        if ($row !== $was) {
            $plan['updates'][$id] = $row;
        }
    }

    // The default taken by a location whose row was not posted.
    if (isset($by_id[$default]) && !array_key_exists($default, $names) && pg_stock_location_is_closed($by_id[$default])) {
        $plan['errors']['stock_location_default'] = 'default_closed';
    }

    if ($default !== $current_default) {
        $plan['default'] = $default;
    }

    $new_name = isset($posted['new_name']) && is_scalar($posted['new_name']) ? trim((string) $posted['new_name']) : '';

    if ($new_name !== '') {
        if (mb_strlen($new_name) > PG_STOCK_NAME_LENGTH) {
            $plan['errors']['stock_location_new_name'] = 'name';
        } elseif (in_array($name_key($new_name), $keys_after, true)) {
            $plan['errors']['stock_location_new_name'] = 'name_taken';
        } else {
            $new_address = isset($posted['new_address']) && is_scalar($posted['new_address']) ? (string) $posted['new_address'] : '';
            $plan['add'] = array('name' => $new_name, 'address' => mb_substr(trim($new_address), 0, PG_STOCK_ADDRESS_LENGTH));
        }
    }

    return $plan;
}

/**
 * The locations a plan turns off.
 *
 * @param array $plan      pg_stock_locations_save_plan()
 * @param array $locations pg_stock_locations()
 * @return int[]
 */
function pg_stock_locations_turned_off(array $plan, array $locations)
{
    $ids = array();

    foreach ($locations as $location) {
        $id = (int) $location['id'];

        if (((int) $location['enabled'] === 1) && isset($plan['updates'][$id]) && ((int) $plan['updates'][$id]['enabled'] !== 1)) {
            $ids[] = $id;
        }
    }

    return $ids;
}

/**
 * What is still at each location: the products with units there and their
 * units, and the paid pickup orders waiting there. Left out are a product
 * that does not track its stock, a bundle (its rows are never kept up) and
 * one in the Recycle Bin, none of which the Transfer dialog takes. An order
 * waits as the pick waves read it (pg_pick_waiting_addresses()): placed in
 * the last PG_PICK_WAITING_DAYS days (an advance order: out in them;
 * a requested arrival date: a day in them or ahead), nothing keeping its payment open, and
 * units still to send.
 *
 * @param array $location_ids
 * @return array location id => products, units, orders
 */
function pg_stock_locations_held(array $location_ids)
{
    $held = array();

    foreach ($location_ids as $location_id) {
        if ((int) $location_id > 0) {
            $held[(int) $location_id] = array('products' => 0, 'units' => 0, 'orders' => 0);
        }
    }

    if (!$held) {
        return $held;
    }

    $ids = implode(',', array_keys($held));

    foreach (db_items(
        "SELECT product_stock.location_id, COUNT(*) AS products, SUM(product_stock.quantity) AS units
        FROM product_stock
        INNER JOIN products ON products.id = product_stock.product_id
        WHERE (product_stock.location_id IN (" . $ids . "))" . pg_stock_location_products_sql() . "
        GROUP BY product_stock.location_id") as $row) {
        $held[(int) $row['location_id']]['products'] = (int) $row['products'];
        $held[(int) $row['location_id']]['units'] = (int) $row['units'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');

    if (!pg_pick_waves_ready()) {
        return $held;
    }

    // The place of a pickup is its method's (includes/fn/stock_pickup.php).
    $places = array();
    $now = time();
    $days = pg_arrival_day_lately(PG_PICK_WAITING_DAYS, $now)
        ? PG_PREORDER_ORDER_DAYS : pg_preorder_order_days(PG_PICK_WAITING_DAYS, PG_PICK_WAITING_DAYS, $now);

    foreach (db_items(
        "SELECT ship_tos.id, shipping_methods.stock_location_id
        FROM shipping_methods
        INNER JOIN ship_tos ON ship_tos.shipping_method_id = shipping_methods.id
        INNER JOIN orders ON orders.id = ship_tos.order_id
        WHERE (shipping_methods.stock_location_id IN (" . $ids . "))
            AND (orders.status IN ('complete', 'exported'))
            AND (orders.order_date >= '" . ($now - $days * 86400) . "')") as $row) {
        $places[(int) $row['id']] = (int) $row['stock_location_id'];
    }

    $waiting = array();

    if ($places) {
        foreach (pg_pick_waiting_addresses(array_keys($places)) as $address) {
            if (!$address['shipped']) {
                $waiting[$places[$address['ship_to_id']]][$address['order_id']] = true;
            }
        }
    }

    foreach ($waiting as $location_id => $orders) {
        $held[$location_id]['orders'] = count($orders);
    }

    return $held;
}

/**
 * The conditions of a product_stock row, joined to its product, whose units
 * are there and can be moved.
 *
 * @return string conditions, each with its leading AND
 */
function pg_stock_location_products_sql()
{
    return " AND (product_stock.quantity > 0) AND (products.inventory = '1')"
        . ((function_exists('pg_bundles_ready') && pg_bundles_ready()) ? " AND (products.bundle <> '1')" : '')
        . pg_catalog_bin_live_sql('products');
}

/**
 * The products with units at a location, for the Transfer dialog's list.
 *
 * @param int $location_id
 * @param int $limit
 * @return array rows: reference (what pg_stock_find_product() reads: the
 *               SKU, or #id for a product without one or whose SKU looks
 *               like an id), short_description, quantity
 */
function pg_stock_location_products($location_id, $limit = 200)
{
    $rows = db_items(
        "SELECT products.id, products.name, products.short_description, product_stock.quantity
        FROM product_stock
        INNER JOIN products ON products.id = product_stock.product_id
        WHERE (product_stock.location_id = '" . (int) $location_id . "')" . pg_stock_location_products_sql() . "
        ORDER BY products.name, products.id
        LIMIT " . max(1, (int) $limit));
    $out = array();

    foreach ($rows as $row) {
        $reference = pg_stock_product_reference($row['name']);

        $out[] = array(
            'reference' => isset($reference['sku']) ? $reference['sku'] : '#' . (int) $row['id'],
            'short_description' => (string) $row['short_description'],
            'quantity' => (int) $row['quantity'],
        );
    }

    return $out;
}

/**
 * The locations a save must be asked about: turned off while something is
 * still there, and not answered for.
 *
 * @param int[] $off_ids   pg_stock_locations_turned_off()
 * @param array $held      pg_stock_locations_held()
 * @param mixed $confirmed location id => value, the posted "Turn it off
 *                         anyway" ticks
 * @return int[]
 */
function pg_stock_locations_off_ask(array $off_ids, array $held, $confirmed)
{
    $confirmed = is_array($confirmed) ? $confirmed : array();
    $ask = array();

    foreach ($off_ids as $id) {
        if (!pg_stock_location_holds($held, $id)) {
            continue;
        }

        if (!isset($confirmed[$id]) || ($confirmed[$id] !== '1')) {
            $ask[] = (int) $id;
        }
    }

    return $ask;
}

/**
 * What is still at the locations that are on (pg_stock_locations_held()).
 *
 * @param array $locations pg_stock_locations()
 * @return array
 */
function pg_stock_locations_held_on(array $locations)
{
    $ids = array();

    foreach ($locations as $location) {
        if ((int) $location['enabled'] === 1) {
            $ids[] = (int) $location['id'];
        }
    }

    return pg_stock_locations_held($ids);
}

/**
 * The refusals of a save that turns a location off while something is still
 * there and its question was not answered. The figures are read now, so a
 * form that never showed the question is refused too, at the switch.
 *
 * @param array $plan      pg_stock_locations_save_plan(); one with errors
 *                         is refused already and asks nothing
 * @param array $locations pg_stock_locations()
 * @param array $post      the posted form: stock_location_left (the
 *                         questions it carried), stock_location_off (ticks)
 * @return array field => plain text
 */
function pg_stock_locations_off_errors(array $plan, array $locations, array $post)
{
    $errors = array();

    if ($plan['errors']) {
        return $errors;
    }

    $off_ids = pg_stock_locations_turned_off($plan, $locations);
    $held = pg_stock_locations_held($off_ids);
    $confirmed = isset($post['stock_location_off']) ? $post['stock_location_off'] : null;

    foreach (pg_stock_locations_off_ask($off_ids, $held, $confirmed) as $id) {
        $name = $plan['updates'][$id]['name'];

        if (isset($post['stock_location_left']) && is_array($post['stock_location_left']) && isset($post['stock_location_left'][$id])) {
            // The question on the screen holds the figures.
            $errors['stock_location_off[' . $id . ']'] = lang(array('string' => 'Not saved yet. Tick the box to turn {var:1} off anyway, or turn it on again.', 'vars' => array($name)));
        } else {
            $errors['stock_location_enabled[' . $id . ']'] = pg_stock_location_left_text($name, $held[$id])
                . ' ' . lang('Open these settings again to turn it off anyway.');
        }
    }

    return $errors;
}

/**
 * Whether anything is still at a location.
 *
 * @param array $held pg_stock_locations_held()
 * @param int   $id
 * @return bool
 */
function pg_stock_location_holds(array $held, $id)
{
    return isset($held[$id]) && (($held[$id]['units'] > 0) || ($held[$id]['orders'] > 0));
}

/**
 * What is still at a location, in words.
 *
 * @param string $name
 * @param array  $left one row of pg_stock_locations_held()
 * @return string plain text
 */
function pg_stock_location_left_text($name, array $left)
{
    $text = array();

    if ($left['units'] > 0) {
        $text[] = lang(array('string' => '{var:1} still holds stock: {var:2} product(s), {var:3} unit(s) in total.', 'vars' => array($name, pg_format_number($left['products'], 0), pg_format_number($left['units'], 0))));
    }

    if ($left['orders'] > 0) {
        $text[] = lang(array('string' => 'Pickup orders waiting at {var:1}: {var:2}.', 'vars' => array($name, pg_format_number($left['orders'], 0))));
    }

    return implode(' ', $text);
}

/**
 * The question under the locations' table for one that is on and still
 * holds something: shown while its switch is off (data-pg-stock-left,
 * pg_stock_location_left_script()). The save decides by itself
 * (pg_stock_locations_off_ask()); the tick is the answer it reads.
 *
 * @param array $location pg_stock_locations() row
 * @param array $left     one row of pg_stock_locations_held()
 * @return string HTML
 */
function pg_stock_location_left_note(array $location, array $left)
{
    $id = (int) $location['id'];
    $name = (string) $location['name'];

    return '
                    <div class="col-12" id="stock_location_left_' . $id . '" hidden>
                        <div class="alert theme-warning d-flex gap-3 align-items-start mb-0 small">
                            <i class="bi bi-box-seam" aria-hidden="true"></i>
                            <div class="text-break" id="stock_location_ask_' . $id . '">
                                <p class="mb-2">' . h(pg_stock_location_left_text($name, $left)) . '</p>' . (($left['units'] > 0) ? '
                                <p class="mb-2">' . h(pg_stock_location_is_closed($location)
                                    ? lang('It is closed to sale, so nobody buys these units today either. Once it is off it takes no transfers.')
                                    : lang('Once it is off, nobody can buy these units, but they still count in the products\' stock. Move what you want to sell to another location first.')) . '</p>' : '') . (($left['orders'] > 0) ? '
                                <p class="mb-2">' . h(lang('These orders keep it as their pickup place, and their customers are not told that it closed.')) . '</p>' : '') . (($left['units'] > 0) ? '
                                <p class="mb-4"><a class="pg-button pg-button-quiet pg-button-sm" href="view_stock_moves.php?location_id=' . $id . '&amp;transfer=1" target="_blank" rel="noopener"><i class="bi bi-arrow-left-right" aria-hidden="true"></i>' . h(lang('Transfer its units')) . '</a></p>' : '') . '
                                <input type="hidden" name="stock_location_left[' . $id . ']" value="1" />
                                <div class="d-flex flex-wrap align-items-center gap-3">
                                    <input type="checkbox" class="pg-checkbox" value="1" name="stock_location_off[' . $id . ']" id="stock_location_off_' . $id . '" data-pg-feedback-in="stock_location_ask_' . $id . '" />
                                    <label for="stock_location_off_' . $id . '">' . h(lang(array('string' => 'Turn {var:1} off anyway', 'vars' => array($name)))) . '</label>
                                </div>
                            </div>
                        </div>
                    </div>';
}

/**
 * The card's script: a location's switch shows its question while it is
 * off. Delegated to the document, so the pane's markup may be replaced
 * after a save.
 *
 * @return string
 */
function pg_stock_location_left_script()
{
    return '
    <script>
        (function () {
            if (window.pgStockLeftBound) {
                return;
            }

            window.pgStockLeftBound = true;

            document.addEventListener("change", function (event) {
                var field = event.target;
                var question = (field && field.getAttribute) ? document.getElementById(field.getAttribute("data-pg-stock-left") || "") : null;

                if (question) {
                    question.hidden = field.checked;
                }
            });
        })();
    </script>';
}

/**
 * Write a plan of pg_stock_locations_save_plan(). Run only when it has no
 * errors. A location closed to sale or opened is announced here too
 * (pg_stock_location_set_closed()): opened before the default moves, which
 * may go to it, and closed after, which may leave it.
 *
 * @param array $plan
 * @return bool false when a statement failed
 */
function pg_stock_locations_save(array $plan)
{
    $ok = true;
    $now = time();

    foreach (array_keys($plan['closed'], 0, true) as $id) {
        $ok = pg_stock_location_set_closed($id, false)['ok'] && $ok;
    }

    foreach ($plan['updates'] as $id => $row) {
        $ok = (bool) db_q(
            "UPDATE stock_locations SET name = ?, address = ?, enabled = ?, sort_order = ?, updated_at = ? WHERE id = ?",
            array($row['name'], $row['address'], $row['enabled'], $row['sort_order'], $now, (int) $id)) && $ok;
    }

    // One statement, so there is never a moment with two defaults or none.
    if ($plan['default']) {
        $ok = (bool) db_q(
            "UPDATE stock_locations SET is_default = IF(id = ?, 1, 0), updated_at = ? WHERE (is_default = 1) OR (id = ?)",
            array((int) $plan['default'], $now, (int) $plan['default'])) && $ok;
    }

    foreach (array_keys($plan['closed'], 1, true) as $id) {
        $ok = pg_stock_location_set_closed($id, true)['ok'] && $ok;
    }

    if ($plan['add'] !== null) {
        $added = pg_stock_location_add($plan['add']['name'], $plan['add']['address']);
        $ok = $added['ok'] && $ok;
    }

    pg_stock_has_locations(true);

    // A location turned on or off, or another default, moves no total.
    pg_stock_web_places_changed();

    return $ok;
}

/**
 * The stock history as the list table driver's source
 * (includes/fn/list_table.php), for the screen and its rows action. It is
 * the screen's gate too (pg_stock_moves_user_may()).
 *
 * @param array $user
 * @param array $params 'filters' (pg_stock_move_filters() input)
 * @return array|null
 */
function pg_stock_move_list_source($user, $params)
{
    if (!pg_stock_moves_user_may($user) || !pg_stock_ready()) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $locations = pg_stock_locations();
    $filters = pg_stock_move_filters(
        (is_array($params) && isset($params['filters']) && is_array($params['filters'])) ? $params['filters'] : array(),
        array_column($locations, 'id'));
    $condition = pg_stock_move_condition($filters);

    $columns = array(
        'created' => array('heading' => lang('Date'), 'width' => '11rem', 'sort' => 'stock_moves.created_at'),
        'product' => array('heading' => lang('Product'), 'width' => '16rem', 'sort' => 'products.name'),
        'location' => array('heading' => lang('Location'), 'width' => '10rem', 'sort' => 'stock_locations.name'),
        'reason' => array('heading' => lang('Reason'), 'width' => '9rem'),
        'delta' => array('heading' => lang('Quantity change'), 'width' => '6rem', 'kind' => 'number', 'sort' => 'stock_moves.delta'),
        'after' => array('heading' => lang('Quantity after'), 'width' => '7rem', 'kind' => 'number'),
        'ref' => array('heading' => lang('Reference'), 'width' => '10rem'),
        'note' => array('heading' => lang('Note'), 'width' => '14rem'),
        'who' => array('heading' => lang('User'), 'width' => '8rem'),
    );

    $state = pg_list_state('view_stock_moves', pg_list_table_sort_columns(pg_list_table_columns($columns)), array('sort' => 'created', 'order' => 'desc'));
    $labels = pg_stock_move_reason_labels();
    $names = pg_stock_move_location_names($locations);

    return pg_list_table_source(array(
        'list' => 'view_stock_moves',
        'columns' => $columns,
        'from' => 'stock_moves
            LEFT JOIN products ON products.id = stock_moves.product_id
            LEFT JOIN stock_locations ON stock_locations.id = stock_moves.location_id
            LEFT JOIN user ON user.user_id = stock_moves.user_id',
        'where' => $condition['sql'],
        'params' => $condition['params'],
        'id' => 'stock_moves.id',
        'id_order' => 'desc',
        'select' => 'stock_moves.product_id, stock_moves.location_id, stock_moves.delta, stock_moves.quantity_after,
            stock_moves.reason, stock_moves.ref, stock_moves.note, stock_moves.created_at,
            products.name AS product_name, products.short_description AS product_title, user.user_username AS username',
        'search' => array(
            'columns' => array_merge(pg_product_search_columns(), array('stock_locations.name', 'stock_moves.ref', 'stock_moves.note', 'user.user_username')),
            'labels' => array(array('expr' => 'stock_moves.reason', 'labels' => $labels)),
        ),
        'levels' => $state['sorts'],
        'created' => 'stock_moves.created_at',
        'rows' => function ($records) use ($labels, $names, $user) {
            $rows = array();
            $refs = pg_stock_move_refs(array_column((array) $records, 'ref'), $user);

            foreach ($records as $record) {
                $rows[] = pg_stock_move_row($record, $labels, $names, $refs);
            }

            return $rows;
        },
        'params_out' => array('filters' => $filters),
    ));
}

/**
 * The ids in the marks the ERP leaves as a move's reference: erp_count:<count>
 * of an applied stock count and erp:<erp_stock_moves row> of a document. Pure.
 *
 * @param array $refs
 * @return array 'counts' and 'moves': lists of ids, each once
 */
function pg_stock_move_ref_ids(array $refs)
{
    $ids = array('counts' => array(), 'moves' => array());

    foreach ($refs as $ref) {
        if (preg_match('/^erp(_count)?:(\d{1,10})$/', (string) $ref, $match)) {
            $ids[($match[1] !== '') ? 'counts' : 'moves'][(int) $match[2]] = (int) $match[2];
        }
    }

    return array('counts' => array_values($ids['counts']), 'moves' => array_values($ids['moves']));
}

/**
 * What the marks of the ERP and of a return (pg_return_stock_ref()) among the
 * references stand for. A user without the right to the ERP reads what kind
 * of record it is, not its name.
 *
 * @param array $refs
 * @param array $user
 * @return array reference => array('text', 'url' ('' without a link))
 */
function pg_stock_move_refs(array $refs, $user)
{
    $ids = pg_stock_move_ref_ids($refs);
    $may = defined('ERP_ENABLED') && ERP_ENABLED && (((int) $user['role'] < 3) || !empty($user['manage_erp']));
    $out = array();
    $returns = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

    foreach ($refs as $ref) {
        $return = pg_return_stock_ref_read($ref);

        if ($return !== null) {
            $returns[(string) $ref] = $return['return_id'];
        }
    }

    // A return goes with its order when that is deleted: then no link.
    $there = $returns ? db_values("SELECT id FROM order_returns WHERE id IN (" . implode(',', array_unique($returns)) . ")") : array();

    foreach ($returns as $ref => $return_id) {
        $out[$ref] = array(
            'text' => lang(array('string' => 'Return request #{var:1}', 'vars' => array($return_id))),
            'url'  => in_array($return_id, array_map('intval', $there), true) ? 'view_return.php?id=' . $return_id : '');
    }

    if ($ids['counts']) {
        foreach ((array) db_items("SELECT id, title FROM erp_stock_counts WHERE id IN (" . implode(',', $ids['counts']) . ")") as $row) {
            $out['erp_count:' . (int) $row['id']] = $may
                ? array('text' => lang('Stock count') . ': ' . $row['title'], 'url' => 'erp_stock_count.php?id=' . (int) $row['id'])
                : array('text' => lang('Stock count'), 'url' => '');
        }
    }

    if ($ids['moves']) {
        $rows = (array) db_items("SELECT m.id, m.kind, m.line_id, m.invoice_id, i.full_number FROM erp_stock_moves m
            LEFT JOIN erp_invoices i ON i.id = m.invoice_id
            WHERE m.id IN (" . implode(',', $ids['moves']) . ") AND (i.id IS NOT NULL OR m.invoice_id = 0)");
        $items = array();

        foreach ($rows as $row) {
            if ((int) $row['invoice_id'] === 0) {
                require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
                $items[] = (int) $row['line_id'];
            }
        }

        $makes = ($items && $may) ? erp_makes_of_items($items) : array();

        foreach ($rows as $row) {
            // A make's move names no invoice; its kind says what it was, and
            // who may open the ERP reads which make.
            if ((int) $row['invoice_id'] === 0) {
                $kind = erp_stock_kinds()[(string) $row['kind']] ?? (string) $row['kind'];
                $make = $makes[(int) $row['line_id']] ?? null;
                $out['erp:' . (int) $row['id']] = ($make !== null)
                    ? array('text' => $kind . ': ' . $make['number'], 'url' => 'erp_make.php?id=' . $make['id'])
                    : array('text' => $kind, 'url' => '');
                continue;
            }

            $out['erp:' . (int) $row['id']] = $may
                ? array('text' => lang('Invoice') . ' ' . (((string) $row['full_number'] !== '') ? $row['full_number'] : '#' . (int) $row['invoice_id']), 'url' => 'edit_erp_invoice.php?id=' . (int) $row['invoice_id'])
                : array('text' => lang('Invoice'), 'url' => '');
        }
    }

    return $out;
}

/**
 * A move's reference as the history shows it. Pure.
 *
 * @param string $ref
 * @param array  $refs pg_stock_move_refs()
 * @return string HTML
 */
function pg_stock_move_ref_cell($ref, array $refs)
{
    if (!isset($refs[$ref])) {
        return h($ref);
    }

    return ($refs[$ref]['url'] !== '')
        ? '<a class="pg-link-body-emphasis" href="' . h($refs[$ref]['url']) . '">' . h($refs[$ref]['text']) . '</a>'
        : h($refs[$ref]['text']);
}

/**
 * The locations' names as the history writes them: one closed to sale says
 * so, as its units are in no total. Pure but for the word.
 *
 * @param array $locations pg_stock_locations()
 * @return array location id => plain text
 */
function pg_stock_move_location_names(array $locations)
{
    $names = array();

    foreach ($locations as $location) {
        $names[(int) $location['id']] = (string) $location['name'] . (pg_stock_location_is_closed($location) ? ' (' . lang('Closed to sale') . ')' : '');
    }

    return $names;
}

/**
 * One line of the history. The date, the change and the quantity after
 * carry their values for "Export this view to Excel".
 *
 * @param array $record a record of pg_stock_move_list_source()'s read
 * @param array $labels pg_stock_move_reason_labels()
 * @param array $names  pg_stock_move_location_names()
 * @param array $refs   pg_stock_move_refs()
 * @return array array('id', 'class', 'cells')
 */
function pg_stock_move_row(array $record, array $labels, array $names, array $refs = array())
{
    $delta = (int) $record['delta'];
    $product = ((string) $record['product_name'] !== '')
        ? '<a class="pg-link-body-emphasis text-decoration-none" href="edit_product.php?id=' . (int) $record['product_id'] . '">' . h($record['product_name']) . '</a>'
            . (((string) $record['product_title'] !== '') ? '<div class="small fg-secondary">' . h(pg_product_title_text($record['product_title'])) . '</div>' : '')
        : '<span class="fg-secondary">#' . (int) $record['product_id'] . '</span>';
    $location_id = (int) $record['location_id'];

    return array(
        'id' => (int) $record['pg_lt_id'],
        'class' => '',
        'cells' => array(
            'created' => pg_list_cell_export(pg_list_cell(get_absolute_time(array('timestamp' => (int) $record['created_at']))), 'datetime', (int) $record['created_at'] ?: null),
            'product' => pg_list_cell($product),
            'location' => pg_list_cell(isset($names[$location_id]) ? h($names[$location_id]) : '#' . $location_id),
            'reason' => pg_list_cell(h(isset($labels[$record['reason']]) ? $labels[$record['reason']] : (string) $record['reason'])),
            'delta' => pg_list_cell_export(pg_list_cell('<span class="' . (($delta < 0) ? 'fg-danger' : 'fg-success') . '">' . (($delta > 0) ? '+' : '') . $delta . '</span>'), 'number', $delta),
            'after' => pg_list_cell_export(pg_list_cell((string) (int) $record['quantity_after']), 'number', (int) $record['quantity_after']),
            'ref' => pg_list_cell(pg_stock_move_ref_cell((string) $record['ref'], $refs)),
            'note' => pg_list_cell(h($record['note'])),
            'who' => pg_list_cell(h((string) $record['username'])),
        ),
    );
}

/**
 * The product screen's card of its last moves: '' when the site keeps no
 * locations or the product tracks no inventory.
 *
 * @param int $product_id
 * @return string HTML
 */
function pg_stock_product_moves_card($product_id)
{
    $product_id = (int) $product_id;

    if (($product_id <= 0) || !pg_stock_has_locations()) {
        return '';
    }

    $product = db_item("SELECT inventory FROM products WHERE id = '" . $product_id . "'");

    if (!$product || ((int) $product['inventory'] !== 1)) {
        return '';
    }

    // A bundle's stock follows its components: its rows were seeded with the
    // first location and are never kept up, so they would show stale figures.
    if (function_exists('pg_bundle_ids_among') && pg_bundle_ids_among(array($product_id))) {
        return '';
    }

    $names = pg_stock_move_location_names(pg_stock_locations());

    $labels = pg_stock_move_reason_labels();
    $rows = '';
    $stock = '';

    foreach (pg_stock_rows($product_id) as $location_id => $quantity) {
        $stock .= '<li class="d-flex justify-content-between gap-3"><span class="text-break">' . h(isset($names[$location_id]) ? $names[$location_id] : '#' . $location_id) . '</span><span>' . (int) $quantity . '</span></li>';
    }

    $moves = db_items(
        "SELECT location_id, delta, reason, created_at FROM stock_moves
        WHERE product_id = '" . $product_id . "'
        ORDER BY created_at DESC, id DESC
        LIMIT " . PG_STOCK_PRODUCT_MOVES);

    foreach ($moves as $move) {
        $delta = (int) $move['delta'];
        $rows .= '<tr>
            <td>' . get_relative_time(array('timestamp' => (int) $move['created_at'])) . '</td>
            <td>' . h(isset($names[(int) $move['location_id']]) ? $names[(int) $move['location_id']] : '#' . (int) $move['location_id']) . '<div class="small fg-secondary">' . h(isset($labels[$move['reason']]) ? $labels[$move['reason']] : $move['reason']) . '</div></td>
            <td class="text-end ' . (($delta < 0) ? 'fg-danger' : 'fg-success') . '">' . (($delta > 0) ? '+' : '') . $delta . '</td>
        </tr>';
    }

    return '
                    <div class="card mb-5">
                        <div class="card-header bg-reset border-0 text-uppercase h6 fg-primary fw-bold">' . lang('Stock by location') . '</div>
                        <div class="card-body pt-0">
                            ' . (($stock !== '') ? '<ul class="list-unstyled mb-3">' . $stock . '</ul>' : '') . '
                            ' . (($rows !== '')
                                ? '<table class="table table-sm mb-3"><caption class="visually-hidden">' . lang('Last stock moves') . '</caption><thead><tr><th scope="col">' . lang('Date') . '</th><th scope="col">' . lang('Location') . '</th><th scope="col" class="text-end">' . lang('Quantity change') . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'
                                : '<p class="form-text">' . lang('No stock moves yet.') . '</p>') . '
                            <a class="btn btn-sm btn-text theme-secondary" href="view_stock_moves.php?product=' . h(urlencode('#' . $product_id)) . '"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>' . lang('Stock history') . '</a>
                        </div>
                    </div>';
}
