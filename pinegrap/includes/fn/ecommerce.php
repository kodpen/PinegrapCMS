<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Orders, cart items, offers, taxes, zones, inventory, gift cards, barcodes, product duplication and order cancellation.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_discount_donation.php');

// The Featured Order box of Edit Featured & New Items: '' when it is empty
// (the item is not featured), the order as an int when it is a whole number
// from 0 to 65535 (featured_sort_order is smallint unsigned), false
// otherwise. MySQL would store 'abc' or -5 as 0 and '12,50' as 12 without a
// word, so the screen refuses them instead.
function pg_featured_sort_order_value($value)
{
    $value = trim((string) $value);

    if ($value === '') {
        return '';
    }

    if (!preg_match('/^[0-9]{1,5}$/', $value) || (int) $value > 65535) {
        return false;
    }

    return (int) $value;
}

// The names of an item's Featured Order and New on Date boxes on Edit
// Featured & New Items: a product's carry its group, as it can sit in two.
function pg_featured_new_field_names($item)
{
    if (($item['type'] ?? '') === 'product group') {
        $suffix = 'product_group_' . $item['id'];
    } else {
        $suffix = 'product_group_' . $item['parent_product_group_id'] . '_product_' . $item['id'];
    }

    return array('featured_sort_order_' . $suffix, 'new_date_' . $suffix);
}

// Whether the screen posted the boxes of this item. The save walks the list
// as it is now: an item that came into it after the screen was opened has
// no boxes in the post and keeps its featured mark and new date.
function pg_featured_new_item_posted($post, $item)
{
    list($order_field, $date_field) = pg_featured_new_field_names($item);

    return is_array($post) && array_key_exists($order_field, $post) && array_key_exists($date_field, $post);
}

// The product groups each row of Edit Featured & New Items sits under, in
// the list's order (get_items_that_can_be_featured_and_new() puts a browse
// group's items right after it, one level deeper). The screen's search and
// its Featured / New view show a found row together with these groups, so a
// product listed in two groups can be told apart. The root group has no
// boxes and is left out.
function pg_featured_new_row_groups($items)
{
    $rows = array();
    $stack = array();

    foreach ((array) $items as $index => $item) {
        if (!is_array($item)) {
            $rows[$index] = array();
            continue;
        }

        $level = max(0, (int) ($item['level'] ?? 0));
        $stack = array_slice($stack, 0, $level);
        $rows[$index] = array_values(array_filter($stack));

        if (($item['type'] ?? '') === 'product group') {
            // The root group stands in the stack as 0 so the levels line up.
            $stack[$level] = ((int) ($item['parent_product_group_id'] ?? 0) === 0) ? 0 : (int) ($item['id'] ?? 0);
        }
    }

    return $rows;
}

// The rows Edit Featured & New Items lists for a view (all, featured, new)
// and a search, as indexes into $items in list order. All with no search
// lists every row. Otherwise a row is listed when it is featured (Featured)
// or has a New on Date (New) as stored and its text holds every searched word
// (any case, the Turkish i folded); each found row brings the groups above
// it, so a product in two groups can be told apart. The root group has no
// boxes and is never found.
function pg_featured_new_visible_rows($items, $show, $search)
{
    $items = (array) $items;
    $words = array_map('pg_list_search_fold', pg_list_search_terms($search));

    if ($show !== 'featured' && $show !== 'new' && !$words) {
        return array_keys($items);
    }

    $row_groups = pg_featured_new_row_groups($items);
    $group_rows = pg_featured_new_group_rows($items);
    $listed = array();

    foreach ($items as $index => $item) {
        if (!is_array($item) || (int) ($item['parent_product_group_id'] ?? 0) === 0) {
            continue;
        }

        if ($show === 'featured' && (int) ($item['featured'] ?? 0) !== 1) {
            continue;
        }

        $new_date = (string) ($item['new_date'] ?? '');
        if ($show === 'new' && ($new_date === '' || $new_date === '0000-00-00')) {
            continue;
        }

        $text = (string) ($item['name'] ?? '');
        if (($item['type'] ?? '') !== 'product group') {
            $text .= ' - ' . (string) ($item['short_description'] ?? '');
        }
        $text = pg_list_search_fold($text);

        foreach ($words as $word) {
            if (mb_strpos($text, $word, 0, 'UTF-8') === false) {
                continue 2;
            }
        }

        foreach ($row_groups[$index] ?? array() as $group_id) {
            if (isset($group_rows[$group_id])) {
                $listed[$group_rows[$group_id]] = true;
            }
        }
        $listed[$index] = true;
    }

    // Keys follow list order: sort them, as a group is added after the rows
    // before it were.
    $listed = array_keys($listed);
    sort($listed);

    return $listed;
}

// The index of each product group's row by the group's id (the root left out).
function pg_featured_new_group_rows($items)
{
    $rows = array();

    foreach ((array) $items as $index => $item) {
        if (is_array($item) && ($item['type'] ?? '') === 'product group' && (int) ($item['parent_product_group_id'] ?? 0) !== 0) {
            $rows[(int) ($item['id'] ?? 0)] = $index;
        }
    }

    return $rows;
}

// The featured rows of Edit Featured & New Items in their places, as
// indexes into $items: by Featured Order, a tie by name (any case), as a
// catalog page lists them (pg_catalog_featured_new_pick()). The Featured view
// with no search lists them so, flat, to be put in order by dragging. The
// root group has no boxes and is never listed.
function pg_featured_new_place_rows($items)
{
    $rows = array();

    foreach ((array) $items as $index => $item) {
        if (!is_array($item) || (int) ($item['parent_product_group_id'] ?? 0) === 0 || (int) ($item['featured'] ?? 0) !== 1) {
            continue;
        }

        $rows[] = array(
            'order' => (int) ($item['featured_sort_order'] ?? 0),
            'name' => mb_strtolower((string) ($item['name'] ?? ''), 'UTF-8'),
            'index' => $index,
        );
    }

    usort($rows, function ($a, $b) {
        $by = $a['order'] <=> $b['order'];
        if ($by === 0) {
            $by = strcmp($a['name'], $b['name']);
        }

        return ($by !== 0) ? $by : ($a['index'] <=> $b['index']);
    });

    return array_column($rows, 'index');
}

// The names of the product groups above each row of $items, top first (the
// root left out), for a row listed without its groups above it.
function pg_featured_new_row_group_names($items)
{
    $group_rows = pg_featured_new_group_rows($items);
    $names = array();

    foreach (pg_featured_new_row_groups($items) as $index => $group_ids) {
        $names[$index] = array();
        foreach ($group_ids as $group_id) {
            if (isset($group_rows[$group_id])) {
                $names[$index][] = (string) ($items[$group_rows[$group_id]]['name'] ?? '');
            }
        }
    }

    return $names;
}

// One page of the rows Edit Featured & New Items lists ($visible, from
// pg_featured_new_visible_rows()): at most $per_page of them from $page (1
// first, held inside the pages there are), so a save posts the boxes of one
// page and never more fields than max_input_vars takes. The groups above the
// page's first row that an earlier page showed lead it, so its products are
// not read without their group; the root group has no row there. A flat list
// ($lead_groups false: the places of the Featured view) has no groups leading.
// 'first' and 'last' count the listed rows (1 first; 0 with none).
function pg_featured_new_page($items, $visible, $page, $per_page, $lead_groups = true)
{
    $visible = array_values((array) $visible);
    $per_page = max(1, (int) $per_page);
    $total = count($visible);
    $pages = max(1, (int) ceil($total / $per_page));
    $page = min($pages, max(1, (int) $page));
    $offset = ($page - 1) * $per_page;
    $rows = array_slice($visible, $offset, $per_page);

    if ($rows && $offset > 0 && $lead_groups) {
        $row_groups = pg_featured_new_row_groups($items);
        $group_rows = pg_featured_new_group_rows($items);
        $lead = array();

        foreach ($row_groups[$rows[0]] ?? array() as $group_id) {
            if (isset($group_rows[$group_id]) && !in_array($group_rows[$group_id], $rows, true)) {
                $lead[] = $group_rows[$group_id];
            }
        }

        $rows = array_merge($lead, $rows);
    }

    return array(
        'rows' => $rows,
        'page' => $page,
        'pages' => $pages,
        'first' => $total ? $offset + 1 : 0,
        'last' => $total ? $offset + count(array_slice($visible, $offset, $per_page)) : 0,
        'total' => $total,
    );
}

// The view, search and page of Edit Featured & New Items, from its address.
function pg_featured_new_view_params($get)
{
    $get = (array) $get;
    $show = (string) (is_scalar($get['show'] ?? null) ? $get['show'] : '');
    $query = is_scalar($get['query'] ?? null) ? trim((string) $get['query']) : '';
    $page = (is_scalar($get['page'] ?? null) && preg_match('/^[0-9]{1,9}$/', (string) $get['page'])) ? max(1, (int) $get['page']) : 1;

    return array(
        'show' => in_array($show, array('featured', 'new'), true) ? $show : 'all',
        'query' => mb_substr($query, 0, 200, 'UTF-8'),
        'page' => $page,
    );
}

// The address query of a view of Edit Featured & New Items ('' for All, no
// search, page 1), on $page when given; defaults are left out.
function pg_featured_new_view_query($params, $page = null)
{
    $page = ($page === null) ? (int) ($params['page'] ?? 1) : (int) $page;
    $query = array();

    if (($params['show'] ?? 'all') !== 'all') {
        $query['show'] = $params['show'];
    }
    if ((string) ($params['query'] ?? '') !== '') {
        $query['query'] = (string) $params['query'];
    }
    if ($page > 1) {
        $query['page'] = $page;
    }

    return $query ? '?' . http_build_query($query) : '';
}

// The Summary of Edit Featured & New Items, from the rows the screen lists
// (get_items_that_can_be_featured_and_new()): the product groups and the
// distinct products under them, the rows featured and the rows with a New on
// Date as stored, and the disabled ones. The root product group has no boxes
// and is not counted; a product in two groups is one product but two rows.
function pg_featured_new_summary_counts($items)
{
    $counts = array('product_groups' => 0, 'products' => 0, 'featured' => 0, 'new' => 0, 'disabled' => 0);
    $products = array();

    foreach ((array) $items as $item) {
        if (!is_array($item) || (int) ($item['parent_product_group_id'] ?? 0) === 0) {
            continue;
        }

        if (($item['type'] ?? '') === 'product group') {
            $counts['product_groups']++;
        } else {
            $products[(int) ($item['id'] ?? 0)] = true;
        }

        if ((int) ($item['featured'] ?? 0) === 1) {
            $counts['featured']++;
        }

        $new_date = (string) ($item['new_date'] ?? '');
        if ($new_date !== '' && $new_date !== '0000-00-00') {
            $counts['new']++;
        }

        if ((int) ($item['enabled'] ?? 0) !== 1) {
            $counts['disabled']++;
        }
    }

    $counts['products'] = count($products);

    return $counts;
}

// The featured and new items of a catalog page (get_featured_and_new_items()
// in get_catalog.php): walks the product groups and product instances read
// for it from $parent_product_group_id down through the browse groups, and
// returns array('featured' => [...], 'new' => [...]). A product group whose
// 'enabled' is not 1 is no item of the shop, so it is neither listed nor
// walked; an item is new from its new date ($today, Y-m-d) on.
function pg_catalog_featured_new_walk($items, $parent_product_group_id, $today)
{
    $result = array('featured' => array(), 'new' => array());

    foreach ((array) $items as $item) {
        if ((string) ($item['parent_product_group_id'] ?? '') !== (string) $parent_product_group_id) {
            continue;
        }

        $is_group = (($item['type'] ?? '') === 'product group');

        if ($is_group && (int) ($item['enabled'] ?? 1) !== 1) {
            continue;
        }

        if ((int) ($item['featured'] ?? 0) === 1) {
            $result['featured'][] = $item;
        }

        $new_date = (string) ($item['new_date'] ?? '');
        if (($new_date > '0000-00-00') && ($new_date <= $today)) {
            $result['new'][] = $item;
        }

        if ($is_group && (($item['display_type'] ?? '') === 'browse')) {
            $child = pg_catalog_featured_new_walk($items, $item['id'], $today);
            $result['featured'] = array_merge($result['featured'], $child['featured']);
            $result['new'] = array_merge($result['new'], $child['new']);
        }
    }

    return $result;
}

// The featured ('featured') or new ('new') items a catalog page shows, from
// pg_catalog_featured_new_walk(): featured by Featured Order, new by New on
// Date newest first, a tie by name; a product in two groups is kept once
// (its first place) before the list is cut to $limit, so the place of a
// duplicate goes to the next item. Indexed from 0: the first is the top item.
function pg_catalog_featured_new_pick($items, $kind, $limit)
{
    $rows = array();
    foreach (array_values((array) $items) as $index => $item) {
        $rows[] = array(
            'order' => (int) ($item['featured_sort_order'] ?? 0),
            'date' => (string) ($item['new_date'] ?? ''),
            'name' => mb_strtolower((string) ($item['name'] ?? '')),
            'index' => $index,
            'item' => $item,
        );
    }

    usort($rows, function ($a, $b) use ($kind) {
        $by = ($kind === 'new') ? strcmp($b['date'], $a['date']) : ($a['order'] <=> $b['order']);
        if ($by === 0) {
            $by = strcmp($a['name'], $b['name']);
        }

        return ($by !== 0) ? $by : ($a['index'] <=> $b['index']);
    });

    $picked = array();
    $product_ids = array();
    foreach ($rows as $row) {
        if (count($picked) >= (int) $limit) {
            break;
        }

        if (($row['item']['type'] ?? '') === 'product') {
            $id = (string) ($row['item']['id'] ?? '');
            if (isset($product_ids[$id])) {
                continue;
            }
            $product_ids[$id] = true;
        }

        $picked[] = $row['item'];
    }

    return $picked;
}

// The quantity a product enters the cart with when the visitor gives none
// (a checked or auto-selected product, a quick add, a donation without a
// quantity box): products.default_quantity, at least 1. The column is NULL on
// rows made without it, and a NULL or 0 would write a zero-quantity line.
function pg_product_default_quantity($default_quantity)
{
    $quantity = is_numeric($default_quantity) ? (int) $default_quantity : 0;
    return max(1, $quantity);
}

// The quantity the order form's drop-down layout posts (commas already
// removed): a whole number of at least one, else 0 for refused. Zero passes a
// plain digit check but would write a cart line of quantity 0.
function pg_order_form_posted_quantity($raw)
{
    if (!is_string($raw) || preg_match('/^\d+$/', $raw) !== 1) {
        return 0;
    }
    return max(0, (int) $raw);
}
function add_order_item($product_id, $quantity, $donation_amount, $ship_to, $add_name, $calendar_event_id = 0, $recurrence_number = 0)
{
    // The order follows the visitor's market before its first line is priced.
    pg_market_cart_sync();
    // Check if product exists and is enabled and get product info.
    $query = "SELECT
            id,
            name,
            short_description,
            price,
            shippable,
            selection_type,
            submit_form,
            form,
            form_quantity_type,
            gift_card,
            maximum_quantity,
            inventory,
            " . pg_stock_web_sql('products') . " AS inventory_quantity,
            backorder
        FROM products
        WHERE
            (id = ?)
            AND (enabled = '1')";
    $result = db_q($query, array((string) $product_id)) or output_error(lang('Query failed.'));
    $product = mysqli_fetch_assoc($result);
    // If an enabled product was not found, then return false.
    if (!$product or ($product['id'] == '')) {
        return false;
    }
    // If shipping is on and the product is shippable, the line goes to a
    // recipient. Only an existing recipient is looked up here: a new one is
    // created after the add is accepted, so a refused add leaves no empty
    // recipient in the order.
    $needs_ship_to = ((ECOMMERCE_SHIPPING == true) && ($product['shippable'] == 1));
    $ship_to_id = 0;
    if ($needs_ship_to) {
        $ship_to_id = pg_ship_to_find_id(pg_ship_to_name_for_add($ship_to, $add_name));
    }
    // Don't allow a negative donation amount.
    if ($donation_amount < 0) {
        $donation_amount = 0;
    }
    // find out if product has already been added to order
    // ignore order items that have been added by offers because they might be discounted and we don't want to mess with that
    $query = "SELECT id, quantity
        FROM order_items
        WHERE
            (order_id = ?)
            AND (product_id = ?)
            AND (ship_to_id = ?)
            AND (calendar_event_id = ?)
            AND (recurrence_number = ?)
            AND (added_by_offer = '0')" . pg_order_item_active_sql();
    // A recipient that does not exist yet has no lines.
    $row = null;
    if (!$needs_ship_to || $ship_to_id) {
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $product_id, (string) $ship_to_id, (string) $calendar_event_id, (string) $recurrence_number)) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);
    }
    // A gift card line issues one card per unit and a product form asked per
    // piece is asked up to a limit; a line over it would be charged for cards
    // it never issues or pieces nobody was asked about, so the add is refused
    // and the caller shows pg_line_quantity_refusal_take().
    $refusal = pg_line_quantity_refusal_text($product, (int) ($row['quantity'] ?? 0) + (int) $quantity, 'cart');
    if ($refusal !== '') {
        pg_line_quantity_refusal($refusal);
        return false;
    }
    // A product that is only an event's ticket needs its date: without one it
    // would be paid for and hold no place.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
    $refusal = ((int) $calendar_event_id > 0) ? '' : pg_event_ticket_only_refusal($product['id'], pg_product_store_name($product['short_description'], $product['name']));
    if ($refusal !== '') {
        pg_line_quantity_refusal($refusal);
        return false;
    }
    // The add is accepted: create the recipient (or get it again) and put
    // its name in the session's pick lists.
    if ($needs_ship_to) {
        $ship_to_id = create_or_get_ship_to($ship_to, $add_name);
    }
    // if product has already been added to order, update order item
    if ($row) {
        // The shopper's own line found above; the update goes to it by id, so
        // a gift line an offer put in the same recipient for the same product
        // (added_by_offer = 1) keeps its quantity and price.
        $order_item_id = $row['id'];
        // if this product is a donation product, update price
        if ($product['selection_type'] == 'donation') {
            $query = "UPDATE order_items
                SET
                    price = (price + ?)
                WHERE id = ?";
            $result = db_q($query, array((string) $donation_amount, (string) $order_item_id)) or output_error(lang('Query failed.'));
            // else this product is not a donation product, so update quantity
        } else {
            $query = "UPDATE order_items
                SET
                    quantity = (quantity + ?)
                WHERE id = ?";
            $result = db_q($query, array((string) $quantity, (string) $order_item_id)) or output_error(lang('Query failed.'));
            // if there is a ship to for this order item
            if ($ship_to_id) {
                // get ship to information
                $query = "SELECT complete

                    FROM ship_tos

                    WHERE id = ?";
                $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
                $row = mysqli_fetch_assoc($result);
                $complete = $row['complete'];
                // if ship to is complete, then update shipping cost for ship to
                if ($complete == 1) {
                    require_once(PG_FUNCTIONS_DIR . '/shipping.php');
                    update_shipping_cost_for_ship_to($ship_to_id);
                }
            }
        }
        // else product has not been added to order, so create order item record
    } else {
        // if this product is a donation product, use donation amount for price of order item
        if ($product['selection_type'] == 'donation') {
            $price = $donation_amount;
            // else this product is not a donation product, so use price of product for price of order item
        } else {
            // In a market's cart the line is in the market's currency.
            $price = pg_market_cart_price($product['price'], $product['id']);
        }
        $add_watcher = '';
        // If this product submits a form and add watcher info is in the session,
        // then add watcher info for this order item, so that a watcher is added
        // to the form and page when the order is submitted.
        if (($product['submit_form'] == 1) && (!empty($_SESSION['software']['product_submit_form']['add_watcher']))) {
            $add_watcher = ($_SESSION['software']['product_submit_form']['add_watcher'] ?? '');
        }
        $query = "INSERT INTO order_items (
                    order_id,
                    ship_to_id,
                    product_id,
                    product_name,
                    quantity,
                    price,
                    calendar_event_id,
                    recurrence_number,
                    add_watcher)
                 VALUES (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?)";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $ship_to_id, (string) $product_id, (string) $product['name'], (string) $quantity, (string) $price, (string) $calendar_event_id, (string) $recurrence_number, (string) $add_watcher)) or output_error(lang('Query failed.'));
        $order_item_id = mysqli_insert_id(db::$con);
        // if there is a ship to for this order item
        if ($ship_to_id) {
            // get ship to information
            $query = "SELECT
                    complete,
                    country,
                    state
                FROM ship_tos
                WHERE id = ?";
            $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
            $row = mysqli_fetch_assoc($result);
            $complete = $row['complete'];
            $country_code = $row['country'];
            $state_code = $row['state'];
            // if ship to is complete, then do some checks
            if ($complete == 1) {
                // if order item is valid for destination and arrival date, then update shipping for ship to
                if ((validate_product_for_destination($product_id, $country_code, $state_code) == true) && (validate_order_item_for_arrival_date($order_item_id) == true)) {
                    require_once(PG_FUNCTIONS_DIR . '/shipping.php');
                    update_shipping_cost_for_ship_to($ship_to_id);
                    // else there are problems, so mark ship to as incomplete
                } else {
                    $query = "UPDATE ship_tos SET complete = 0 WHERE id = ?";
                    $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
                }
            }
        }
        // If this product has a product form, and there is prefill info in the session,
        // then determine if we need to prefill a product form field.
        // Prefill data is added to the session via the do.php script
        // which allows a product form field to be prefilled with a value,
        // based on where a visitor came from.
        // It is necessary to prefill the product form fields now,
        // when the order item is added, because if we prefilled on the shopping cart
        // the values would not actually be saved until the visitor updated the cart,
        // which the visitor might not do before saving or sharing the cart link.
        if (($product['form'] == 1) && (isset($_SESSION['software']['prefill_product_form'])) && (is_array($_SESSION['software']['prefill_product_form']))) {
            // Loop through the fields to be prefilled.
            foreach ($_SESSION['software']['prefill_product_form'] as $field) {
                $value = $field['value'];
                // Check if there is a field in the product form with the field name in the session.
                $field = db_item("SELECT
                        id,
                        name,
                        type,
                        wysiwyg
                    FROM form_fields
                    WHERE
                        (product_id = '" . $product['id'] . "')
                        AND (form_type = 'product')
                        AND (name = '" . e($field['name']) . "')
                    LIMIT 1");
                // If a field was found, then continue to prefill field.
                if ($field['id']) {
                    // assume that the form data type is standard until we find out otherwise
                    $form_data_type = 'standard';
                    // if the form field's type is date, date and time, or time, then set form data type to the form field type
                    if (($field['type'] == 'date') || ($field['type'] == 'date and time') || ($field['type'] == 'time')) {
                        $form_data_type = $field['type'];
                        // else if the form field is a wysiwyg text area, then set type to html
                    } elseif (($field['type'] == 'text area') && ($field['wysiwyg'] == 1)) {
                        $form_data_type = 'html';
                    }
                    // Prefill value for field in database.
                    db("INSERT INTO form_data (
                            order_id,
                            order_item_id,
                            quantity_number,
                            form_field_id,
                            data,
                            name,
                            type)
                        VALUES (
                            '" . ($_SESSION['ecommerce']['order_id'] ?? '') . "',
                            '" . $order_item_id . "',
                            '1',
                            '" . $field['id'] . "',
                            '" . escape(prepare_form_data_for_input($value, $field['type'])) . "',
                            '" . escape($field['name']) . "',
                            '$form_data_type')");
                }
            }
        }
    }
    return $order_item_id;
}
function remove_order_item($order_item_id)
{
    // before we remove order item from order, get ship to id, so we can remove ship to if necessary
    $query = "SELECT ship_to_id FROM order_items WHERE id = ?";
    $result = db_q($query, array((string) $order_item_id)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    $ship_to_id = $row['ship_to_id'];
    // delete order item
    $query = "DELETE FROM order_items WHERE id = ?";
    $result = db_q($query, array((string) $order_item_id)) or output_error(lang('Query failed.'));
    db("DELETE FROM order_item_gift_cards WHERE order_item_id = '" . escape($order_item_id) . "'");
    pg_tax_parts_lines_left($order_item_id);
    // A file a shopper uploaded with the line's product form goes with its answer.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    pg_pfu_remove_line_files($order_item_id);
    // delete product form data for order item
    $query = "DELETE FROM form_data WHERE (order_item_id = ?) AND (order_item_id != '0')";
    $result = db_q($query, array((string) $order_item_id)) or output_error(lang('Query failed.'));
    pg_ship_to_after_line_left($ship_to_id);
}
/**
 * What a recipient needs once a line left it: with no line left it goes, with
 * the answers of its shipping form; else a complete one has its shipping cost
 * worked out again.
 *
 * @param int|string $ship_to_id 0 for the lines that are not shipped
 * @return void
 */
function pg_ship_to_after_line_left($ship_to_id)
{
    // get all order items for ship to id, so we can figure out if we may delete ship to record
    $query = "SELECT id FROM order_items WHERE ship_to_id = ?";
    $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
    // if there are no order items left for ship to, then delete ship to
    if (mysqli_num_rows($result) == 0) {
        $query = "DELETE FROM ship_tos WHERE id = ?";
        $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
        // delete custom shipping form data for ship to
        $query = "DELETE FROM form_data WHERE (ship_to_id = ?) AND (ship_to_id != '0')";
        $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
        // else there are order items left for ship to, so update shipping cost for ship to, if necessary
    } else {
        // if there is a ship to for this order item
        if ($ship_to_id) {
            // get ship to information
            $query = "SELECT complete

                FROM ship_tos

                WHERE id = ?";
            $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
            $row = mysqli_fetch_assoc($result);
            $complete = $row['complete'];
            // if ship to is complete, then update shipping cost for ship to
            if ($complete == 1) {
                require_once(PG_FUNCTIONS_DIR . '/shipping.php');
                update_shipping_cost_for_ship_to($ship_to_id);
            }
        }
    }
}
// Which recipient should the product an offer gives away join?
//
// A gift belongs with what earned it. The cart is asked for the recipients
// that hold the paid items the offer requires; when the offer has no product
// rule, every recipient holding a paid item counts. One answer means the
// software can place the gift itself and the shopper is not asked at all -
// which also keeps a free item from ending up alone in a shipment of its own,
// something the checkout refuses. Anything else (nobody, or several possible
// recipients) returns 0 and the caller keeps asking.
//
// $allowed_ship_to_ids narrows the answer to an offer that is restricted to
// certain recipients.
function get_ship_to_id_for_offer_gift($offer_id, $allowed_ship_to_ids = array())
{
    $order_id = ($_SESSION['ecommerce']['order_id'] ?? '');
    if (!$order_id) {
        return 0;
    }
    $sql_products = '';
    $offer_rule_id = db_value("SELECT offer_rule_id FROM offers WHERE id = '" . e($offer_id) . "'");
    if ($offer_rule_id) {
        $required_products = db_values("SELECT product_id

            FROM offer_rules_products_xref

            WHERE offer_rule_id = '" . e($offer_rule_id) . "'");
        if ($required_products) {
            $escaped_products = array();
            foreach ($required_products as $product_id) {
                $escaped_products[] = "'" . e($product_id) . "'";
            }
            $sql_products = " AND (product_id IN (" . implode(', ', $escaped_products) . "))";
        }
    }
    $ship_to_ids = db_values("SELECT DISTINCT ship_to_id

        FROM order_items

        WHERE

            (order_id = '" . e($order_id) . "')

            AND (ship_to_id > 0)

            AND (price > 0)

            AND (added_by_offer = '0')" . pg_order_item_active_sql() . $sql_products);
    // The required product may sit in a recipient of its own; when it is not in
    // the cart at all (an offer that only asks for a subtotal), every paying
    // recipient is a candidate.
    if (!$ship_to_ids && $sql_products) {
        $ship_to_ids = db_values("SELECT DISTINCT ship_to_id

            FROM order_items

            WHERE

                (order_id = '" . e($order_id) . "')

                AND (ship_to_id > 0)

                AND (price > 0)

                AND (added_by_offer = '0')" . pg_order_item_active_sql());
    }
    if ($allowed_ship_to_ids) {
        $narrowed = array();
        foreach ($ship_to_ids as $ship_to_id) {
            if (in_array((int) $ship_to_id, array_map('intval', $allowed_ship_to_ids))) {
                $narrowed[] = $ship_to_id;
            }
        }
        $ship_to_ids = $narrowed;
    }
    if (count($ship_to_ids) == 1) {
        return (int) $ship_to_ids[0];
    }
    return 0;
}
// Does this recipient hold a line the shopper pays for? The checkout refuses
// a free item that is alone in a recipient (shopping_cart.php, submit_order.php
// look for a line with a price above 0 in the same ship_to), so a free gift
// is only placed in, or left in, a recipient that has one. $except_item_id
// leaves out the gift line itself when it is the one being weighed.
function pg_ship_to_has_paid_line($ship_to_id, $except_item_id = 0)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    if (($order_id <= 0) || ((int) $ship_to_id <= 0)) {
        return false;
    }
    $sql_except = ((int) $except_item_id > 0) ? " AND (id != '" . e($except_item_id) . "')" : '';
    return (bool) db_value("SELECT id FROM order_items

        WHERE

            (order_id = '" . e($order_id) . "')

            AND (ship_to_id = '" . e($ship_to_id) . "')

            AND (price > 0)" . $sql_except . pg_order_item_active_sql() . "

        LIMIT 1");
}
// The lines without a price that would travel alone: no line with a price is in
// their recipient. A gift and a free product need one beside them, the way the
// checkout asks. A piece the shopper chose and "the cheapest item" freed
// (pg_offer_action_target()) does not: the pieces that earned it are paid for,
// and "3 for 2" sent to three addresses could not be ordered. $lines hold
// ship_to_id, price, added_by_offer, discounted_by_offer and
// discount_product_target. $own_free_alone is the shop's switch
// (pg_free_products_alone_on()): a product whose own price is 0 may then go
// alone, never a line an offer added or made free, and never one a price list,
// a market's price or an empty donation took to 0. The lines then hold the
// product's price (product_price, null for a deleted one) and selection_type
// too. Pure.
function pg_free_lines_alone($lines, $own_free_alone = false)
{
    $paid = array();
    foreach ($lines as $line) {
        if ((int) $line['price'] > 0) {
            $paid[(int) $line['ship_to_id']] = true;
        }
    }
    return array_values(array_filter($lines, function ($line) use ($paid, $own_free_alone) {
        $freed = ((int) $line['added_by_offer'] === 0) && ((int) $line['discounted_by_offer'] === 1) && (pg_offer_action_target($line) === 'cheapest');
        if ($own_free_alone && ((int) $line['added_by_offer'] === 0) && isset($line['product_price']) && ((int) $line['product_price'] === 0) && ($line['selection_type'] !== 'donation')) {
            return false;
        }
        return ((int) $line['ship_to_id'] > 0) && ((int) $line['price'] <= 0) && !$freed && !isset($paid[(int) $line['ship_to_id']]);
    }));
}
// Whether the shop lets products whose own price is 0 be shipped with no paid
// line beside them: a config_text row, '1' on, none off.
function pg_free_products_alone_on()
{
    return function_exists('pg_config_text') && (pg_config_text('ecommerce_free_products_alone') === '1');
}
// pg_free_lines_alone() of an order's active lines, each with the product's
// name (product_name, the item code) and short_description.
function pg_cart_free_lines_alone($order_id)
{
    return pg_free_lines_alone((array) db_items("SELECT

            order_items.id,
            order_items.ship_to_id,
            order_items.price,
            order_items.added_by_offer,
            order_items.discounted_by_offer,
            order_items.product_name,
            products.short_description,
            products.price AS product_price,
            products.selection_type,
            offer_actions.discount_product_target

        FROM order_items

        LEFT JOIN products ON order_items.product_id = products.id

        LEFT JOIN offer_actions ON order_items.offer_action_id = offer_actions.id

        WHERE (order_items.order_id = '" . e($order_id) . "') AND (order_items.ship_to_id > 0)" . pg_order_item_active_sql() . "

        ORDER BY order_items.id"), pg_free_products_alone_on());
}
// The recipient the cart gives every shippable product when the site ships
// to one address: the buyer's own, the one create_or_get_ship_to('', '')
// finds or opens. Looked up here without opening it, so a caller can ask
// what it holds before deciding to put something there; 0 when the cart has
// not opened it yet.
function pg_single_recipient_ship_to_id()
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    if ($order_id <= 0) {
        return 0;
    }
    return pg_ship_to_find_id(lang('myself'));
}
// The shopper took an offer's gift out of the cart; remember or forget that.
//
// The refusal is what keeps a removed gift from coming straight back on the
// next refresh, but it is not meant to outlive the reason for it: as soon as
// the offer stops applying to this cart, it is dropped, so qualifying again
// brings the gift back.
function pg_offer_gift_refused($offer_id, $offer_action_id, $forget = false)
{
    $order_id = ($_SESSION['ecommerce']['order_id'] ?? '');
    if (!$order_id) {
        return false;
    }
    $key = $order_id . '_' . $offer_id . '_' . $offer_action_id;
    if (empty($_SESSION['ecommerce']['declined_offer_gifts'])) {
        return false;
    }
    $position = array_search($key, $_SESSION['ecommerce']['declined_offer_gifts']);
    if ($position === false) {
        return false;
    }
    if ($forget) {
        unset($_SESSION['ecommerce']['declined_offer_gifts'][$position]);
        $_SESSION['ecommerce']['declined_offer_gifts'] = array_values($_SESSION['ecommerce']['declined_offer_gifts']);
        return false;
    }
    return true;
}

// A recipient-scope offer answers once per recipient, but the refusal is kept
// per order: it is forgotten only when the offer qualifies for no recipient
// at all. Forgetting it on the first recipient that does not qualify would
// drop it while another recipient still qualifies, and the refused gift would
// come back on the next refresh. $recipient_qualifies holds one bool per
// recipient checked.
function pg_offer_gift_refusal_settle($offer_id, $offer_action_id, array $recipient_qualifies)
{
    if (!in_array(true, $recipient_qualifies, true)) {
        pg_offer_gift_refused($offer_id, $offer_action_id, true);
    }
}

// Remember that the shopper took an offer's gift out of this order, so the
// next cart refresh does not put it straight back (pg_offer_gift_refused()).
function pg_offer_gift_refuse($order_id, $offer_id, $offer_action_id)
{
    if (empty($_SESSION['ecommerce']['declined_offer_gifts']) || !is_array($_SESSION['ecommerce']['declined_offer_gifts'])) {
        $_SESSION['ecommerce']['declined_offer_gifts'] = array();
    }
    $key = $order_id . '_' . $offer_id . '_' . $offer_action_id;
    if (!in_array($key, $_SESSION['ecommerce']['declined_offer_gifts'])) {
        $_SESSION['ecommerce']['declined_offer_gifts'][] = $key;
    }
}

// The quantity a storefront form posts for one line (cart, checkout, order
// form, product page), read with the site's own separators
// (pg_number_separators()): surrounding spaces dropped, a figure grouped by
// the thousands mark ("1.250" on a site that writes 4.999,00, "1,250" on one
// that writes 4,999.00) loses its marks, then a whole number is the quantity
// and 0 takes the line out. Anything else (an emptied box, a sign, a figure
// with the decimal mark such as "2,5" on a Turkish site, a mark out of
// place, a typo, a list) is null, so the caller refuses it instead of
// reading "2,5" as 25. $separators: the pair to read with, for tests.
function pg_cart_posted_quantity($raw, $separators = null)
{
    if (!is_string($raw)) {
        return null;
    }
    if (!is_array($separators)) {
        $separators = pg_number_separators();
    }
    $raw = trim($raw);
    $thousands = isset($separators['thousands']) ? (string) $separators['thousands'] : '';
    if ($thousands !== '') {
        // A site that groups with a (no-break) space takes either space.
        $mark = (($thousands === ' ') || ($thousands === "\u{00A0}"))
            ? "(?: |\u{00A0})"
            : preg_quote($thousands, '/');
        if (preg_match('/^\d{1,3}(?:' . $mark . '\d{3})+$/Du', $raw)) {
            $raw = preg_replace('/\D/u', '', $raw);
        }
    }
    if (!preg_match('/^\d{1,9}$/D', $raw)) {
        return null;
    }
    return (int) $raw;
}

// Whether a cart line takes the quantity a cart screen posts for it
// ($posted: pg_cart_posted_quantity(), null for an unreadable box). A line
// an offer placed (order_items.added_by_offer 1) holds the quantity its
// offer sets, which apply_offers_to_cart() writes on every cart pass, so
// any figure posted for it is ignored; only 0 is taken, which removes the
// line and records the gift as refused (pg_cart_remove_line()). Every other
// line takes the posted value. Pure.
function pg_cart_line_takes_posted_quantity($posted, $added_by_offer)
{
    if ((int) $added_by_offer === 0) {
        return true;
    }
    return $posted === 0;
}

// The shopper took a line out of the cart: a quantity of 0 on the cart
// screens. A gift the offer placed by itself is remembered as refused, then
// the line goes the way every removal does (remove_order_item()): with its
// gift card and form rows, with its recipient when it was the last line
// there, and otherwise with the recipient's shipping worked out again.
function pg_cart_remove_line($order_item_id)
{
    $line = db_item("SELECT order_id, offer_id, offer_action_id, added_by_offer FROM order_items WHERE id = '" . e($order_item_id) . "'");
    if (!$line) {
        return;
    }
    if ($line['added_by_offer'] && $line['offer_id']) {
        pg_offer_gift_refuse($line['order_id'], $line['offer_id'], $line['offer_action_id']);
    }
    remove_order_item($order_item_id);
}

/**
 * Writes the quantity of a cart line, one or more. What belongs to the units
 * the line no longer holds goes with them: their uploaded files and their gift
 * card recipients. The recipient's shipping is the caller's
 * (pg_shipping_costs_update()).
 *
 * @param int $order_id
 * @param int $order_item_id
 * @param int $quantity
 * @param int $before the quantity the line held
 * @return void
 */
function pg_cart_line_quantity_write($order_id, $order_item_id, $quantity, $before)
{
    db("UPDATE order_items SET quantity = '" . (int) $quantity . "' WHERE id = '" . (int) $order_item_id . "' AND order_id = '" . (int) $order_id . "'");

    if ((int) $quantity < (int) $before) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_recipients.php');
        pg_pfu_drop_units_above((int) $order_item_id, (int) $quantity);
        pg_order_item_gift_cards_trim((int) $order_item_id, (int) $quantity);
    }
}

// Put the product an offer gives away into the cart.
//
// The offer already qualified; this only decides how the gift shows up. When
// the shopper is already paying for that product - a required product added
// itself, or they simply put one in the basket - the gift is a discount on as
// many units of that line as the offer gives away, not a second line of the
// same thing. Otherwise the product is
// added, marked as put there by the offer, so that the cart takes it back out
// when the offer stops applying.
//
// A gift the shopper removed on purpose is not pushed back in: remove_item_from_cart.php
// remembers the refusal for the rest of the order.
//
// $ship_to_id is 0 when the site does not ship or ships to one address.
// $gift_lines carries the paid lines gifts were taken from through one pass of
// apply_offers_to_cart(): cart line id => the line as it stood before its first
// gift, and the gifts since. A row holds one unit price, which does not say
// which pieces an earlier gift took.
// Returns false only when nothing could be done, so the caller can fall back
// to asking.
function apply_offer_gift_to_cart($offer_id, $offer_action_id, $ship_to_id = 0, &$gift_lines = array())
{
    $order_id = ($_SESSION['ecommerce']['order_id'] ?? '');
    if (!$order_id) {
        return false;
    }
    $action = pg_market_cart_offer_row(db_item("SELECT

            offer_actions.add_product_product_id,

            offer_actions.add_product_quantity,

            offer_actions.add_product_discount_amount,

            offer_actions.add_product_discount_percentage,

            products.name AS product_name,

            products.price AS product_price,

            products.shippable AS product_shippable

        FROM offer_actions

        " . pg_offer_gift_product_join_sql('products') . pg_offer_gift_dated_sql('products') . "

        WHERE offer_actions.id = '" . e($offer_action_id) . "'"));
    // The action no longer adds anything, or the product is gone or off sale.
    if (!$action || !$action['add_product_product_id'] || !$action['add_product_quantity'] || ($action['product_name'] === NULL)) {
        return true;
    }
    $action['product_price'] = pg_cart_new_line_price($action['add_product_product_id'], $ship_to_id ?: ((ECOMMERCE_SHIPPING == true) && ($action['product_shippable'] == 1) ? (int) pg_single_recipient_ship_to_id() : 0), $action['product_price']);
    $discounted_price = pg_offer_gift_price($action['product_price'], $action['add_product_discount_amount'], $action['add_product_discount_percentage'], pg_market_cart_step());
    $discounted_by_offer = (($action['add_product_discount_amount'] != 0) || ($action['add_product_discount_percentage'] != 0)) ? 1 : 0;

    $sql_ship_to = $ship_to_id ? " AND (ship_to_id = '" . e($ship_to_id) . "')" : "";

    // Already placed by this offer.
    if (db_value("SELECT id FROM order_items

        WHERE

            (order_id = '" . e($order_id) . "')

            AND (offer_id = '" . e($offer_id) . "')

            AND (offer_action_id = '" . e($offer_action_id) . "')" . $sql_ship_to)) {
        return true;
    }

    // The shopper is already paying for this product: discount that line
    // instead of adding the same thing twice.
    //
    // The line's own offer action tells whether its unit price is an average:
    // "the cheapest item is free" discounts only some of the units and spreads
    // that over the line.
    $paid_order_item = pg_market_cart_offer_row(db_item("SELECT

            order_items.id,

            order_items.quantity,

            order_items.price,

            order_items.discounted_by_offer,

            offer_actions.discount_product_target,

            offer_actions.discount_product_amount,

            offer_actions.discount_product_percentage

        FROM order_items

        LEFT JOIN offer_actions ON order_items.offer_action_id = offer_actions.id

        WHERE

            (order_items.order_id = '" . e($order_id) . "')

            AND (order_items.product_id = '" . e($action['add_product_product_id']) . "')

            AND (order_items.added_by_offer = '0')" . pg_order_item_active_sql() . $sql_ship_to . "

        ORDER BY order_items.id ASC LIMIT 1"));
    if ($paid_order_item) {
        // Note this happens even when the shopper refused the free copy: they
        // are buying this one, and the offer's discount is theirs.
        //
        // The gift is the action's quantity, not the whole line: the other
        // units keep the price they stand at, and a gift never raises that
        // price. That price is the line's unit price, unless the line already
        // carries a partly discounted unit spread over it (the cheapest item):
        // then the paid units stand at the list price, or the member's agreed
        // price, and the gift is taken off the line's total at that price
        // (pg_offer_gift_line_unit_price()). A further gift is worked out with
        // the ones before it from the line as it stood before the first, so
        // no piece is given twice (pg_offer_gifts_line_unit_price()).
        $line_id = (int) $paid_order_item['id'];
        if (!isset($gift_lines[$line_id])) {
            $paid_unit_price = (int) $paid_order_item['price'];
            $covered_units = 0;
            $covered_unit_price = 0;
            if (($paid_order_item['discounted_by_offer'] == 1) && (pg_offer_action_target($paid_order_item) == 'cheapest')) {
                $member_prices = pg_market_cart_member_prices(pg_erp_member_prices());
                $paid_unit_price = isset($member_prices[(int) $action['add_product_product_id']]) ? (int) pg_cart_line_price($paid_order_item['id'], $member_prices[(int) $action['add_product_product_id']]['price']) : (int) $action['product_price'];
                $covered_unit_price = pg_offer_product_discount_price($action['product_price'], $paid_order_item['discount_product_amount'], $paid_order_item['discount_product_percentage'], pg_market_cart_step());
                $covered_units = pg_offer_covered_units($paid_order_item['price'], $paid_order_item['quantity'], $paid_unit_price, $covered_unit_price);
            }
            $gift_lines[$line_id] = array(
                'unit_price'         => $paid_order_item['price'],
                'quantity'           => $paid_order_item['quantity'],
                'paid_unit_price'    => $paid_unit_price,
                'covered_units'      => $covered_units,
                'covered_unit_price' => $covered_unit_price,
                'gifts'              => array());
        }
        $gift_lines[$line_id]['gifts'][] = array('units' => $action['add_product_quantity'], 'unit_price' => $discounted_price);
        $line_price = pg_offer_gifts_line_unit_price($gift_lines[$line_id], $gift_lines[$line_id]['gifts'], pg_market_cart_step());
        db("UPDATE order_items

            SET

                price = '" . e($line_price) . "',

                offer_id = '" . e($offer_id) . "',

                offer_action_id = '" . e($offer_action_id) . "',

                discounted_by_offer = '1'

            WHERE id = '" . e($paid_order_item['id']) . "'");
        return true;
    }

    // A gift the shopper took out of this order is not pushed back in.
    if (pg_offer_gift_refused($offer_id, $offer_action_id)) {
        return true;
    }

    // Neither is one the stock does not cover: the cart's check would take it
    // out again on every page, and the order could never be placed. Of a gift
    // of several pieces the shopper gets those that are left.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/offer_gift_stock.php');
    $action['add_product_quantity'] = pg_offer_gift_units($order_id, $action['add_product_product_id'], $action['add_product_quantity']);
    if ($action['add_product_quantity'] <= 0) {
        return true;
    }

    // With one recipient a shippable gift goes to the buyer's recipient, the
    // one add_order_item() gives every shippable product, so it is weighed,
    // charged shipping and checked against the destination with the rest.
    // Found or created only here, once the gift is placed, so a gift that is
    // not placed leaves no empty recipient behind.
    //
    // A free gift has to travel with a paid line: the checkout refuses a free
    // item alone in a recipient, and the shopper could not place the order
    // without taking the gift out. When the recipient holds nothing paid for
    // (only unshipped items in the cart, say) the gift is not placed; the
    // caller keeps the offer among the pending ones and the claim button asks,
    // as the multi-recipient branch does through get_ship_to_id_for_offer_gift().
    if (!$ship_to_id && (ECOMMERCE_SHIPPING == true) && (ECOMMERCE_RECIPIENT_MODE == 'single recipient') && ($action['product_shippable'] == 1)) {
        if (($discounted_price <= 0) && !pg_ship_to_has_paid_line(pg_single_recipient_ship_to_id())) {
            return false;
        }
        $ship_to_id = create_or_get_ship_to('', '');
    }

    db("INSERT INTO order_items (

            order_id,

            ship_to_id,

            product_id,

            product_name,

            quantity,

            price,

            offer_id,

            offer_action_id,

            added_by_offer,

            discounted_by_offer

        ) VALUES (

            '" . e($order_id) . "',

            '" . e($ship_to_id) . "',

            '" . e($action['add_product_product_id']) . "',

            '" . escape($action['product_name']) . "',

            '" . e($action['add_product_quantity']) . "',

            '" . e($discounted_price) . "',

            '" . e($offer_id) . "',

            '" . e($offer_action_id) . "',

            '1',

            '" . e($discounted_by_offer) . "')");
    $order_item_id = mysqli_insert_id(db::$con);

    // Shipping for the recipient has to be recalculated, and a destination the
    // product cannot go to makes the recipient incomplete again - the same
    // checks the claim button used to run.
    if ($ship_to_id) {
        $ship_to = db_item("SELECT complete, country, state FROM ship_tos WHERE id = '" . e($ship_to_id) . "'");
        if ($ship_to && ($ship_to['complete'] == 1)) {
            if ((validate_product_for_destination($action['add_product_product_id'], $ship_to['country'], $ship_to['state']) == true)
                && (validate_order_item_for_arrival_date($order_item_id) == true)) {
                require_once(PG_FUNCTIONS_DIR . '/shipping.php');
                update_shipping_cost_for_ship_to($ship_to_id);
            } else {
                db("UPDATE ship_tos SET complete = 0 WHERE id = '" . e($ship_to_id) . "'");
            }
        }
    }
    return true;
}
/**
 * The recipient name a cart add goes to: the typed name, else the name picked
 * from the recipient list, else the buyer ("myself").
 *
 * The recipient pick lists carry "myself" as the option value while they show
 * the translated label, so a selection arrives as the English word on a
 * translated site, or as another language's word from a page drawn before the
 * language changed. It means the buyer - the same recipient the cart creates
 * by itself - so it is folded into that name instead of opening a second
 * recipient the buyer never asked for. A gift landing in a recipient of its
 * own is what made the cart refuse the order: a free item has to travel with
 * a paid one.
 *
 * @param string $ship_to The name picked from the recipient list.
 * @param string $add_name The name typed in the add name field.
 * @return string
 */
function pg_ship_to_name_for_add($ship_to, $add_name)
{
    if ($add_name) {
        $ship_to_name = $add_name;
    } elseif (($ship_to != '') && ($ship_to != lang('- add name below -'))) {
        $ship_to_name = $ship_to;
    } else {
        $ship_to_name = lang('myself');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

    if (pg_own_recipient_is($ship_to_name)) {
        $ship_to_name = lang('myself');
    }

    return $ship_to_name;
}

/**
 * The id of the current order's recipient with this name, or 0 when the order
 * has none; nothing is created. The shopper's own recipient is found under
 * the word of any language: a cart outlives a change of the language.
 *
 * @param string $ship_to_name
 * @return int
 */
function pg_ship_to_find_id($ship_to_name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

    if (pg_own_recipient_is($ship_to_name)) {
        return pg_own_recipient_pick(
            (array) db_items("SELECT id, ship_to_name FROM ship_tos WHERE order_id = '" . (int) ($_SESSION['ecommerce']['order_id'] ?? 0) . "' ORDER BY id"),
            $ship_to_name);
    }

    $query = "SELECT id FROM ship_tos WHERE ship_to_name = ? AND order_id = ?";
    $result = db_q($query, array((string) $ship_to_name, (string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);

    return $row ? (int) $row['id'] : 0;
}

function create_or_get_ship_to($ship_to, $add_name)
{
    $ship_to_name = pg_ship_to_name_for_add($ship_to, $add_name);

    // Create the recipient when the order has none of this name yet.
    $ship_to_id = pg_ship_to_find_id($ship_to_name);
    if (!$ship_to_id) {
        $query = "INSERT INTO ship_tos (order_id, ship_to_name) VALUES (?, ?)";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $ship_to_name)) or output_error(lang('Query failed.'));
        $ship_to_id = mysqli_insert_id(db::$con);
    }
    // add recipient to session so that ship to name appears in ship to pick lists
    add_recipient($ship_to_name);
    return $ship_to_id;
}
function get_page_name($page_id)
{
    return db("SELECT page_name FROM page WHERE page_id = '" . e($page_id) . "'");
}


// Marks a card number sealed in the older AES-256-CBC form, still read by
// decrypt_credit_card_number(); new values are written in the authenticated
// "pgenc2:" form. Values with neither prefix are legacy mcrypt (Rijndael-256)
// blobs, which can only be decrypted while the mcrypt extension is present.
if (!defined('PG_CARD_NUMBER_CIPHER_PREFIX')) {
    define('PG_CARD_NUMBER_CIPHER_PREFIX', 'pgc1:');
}

/**
 * Whether stored card numbers can be encrypted and decrypted on this server:
 * an ENCRYPTION_KEY is configured and the OpenSSL extension is loaded.
 *
 * @return bool
 */
function credit_card_encryption_is_available()
{
    return (defined('ENCRYPTION_KEY') == TRUE)
        && (ENCRYPTION_KEY != '')
        && (extension_loaded('openssl') == TRUE)
        && (function_exists('openssl_encrypt') == TRUE);
}

/**
 * A card number sealed with $key in the authenticated form
 * (pg_sealed_value_seal(): "pgenc2:", AES-256-GCM), so a wrong key or a
 * changed byte fails on opening instead of giving other digits.
 *
 * @param string $credit_card_number
 * @param string $key
 * @return string '' when sealing fails, so that the caller never stores the
 *                plain-text number by mistake
 */
function encrypt_credit_card_number($credit_card_number, $key)
{
    // if the key is too large, then someone has messed with it, so output error
    if (mb_strlen($key) > 32) {
        output_error(lang('Encryption key is too large.'));
    }

    return pg_sealed_value_seal((string) $credit_card_number, (string) $key);
}
/**
 * The card number encrypt_credit_card_number() sealed. Reads the
 * authenticated form, the older "pgc1:" form (AES-256-CBC, no MAC) and,
 * where the mcrypt extension is loaded, the legacy Rijndael-256 form.
 *
 * @param string $credit_card_number Stored value
 * @param string $key
 * @return string '' when it does not open, which the callers' is_numeric()
 *                check reports as a decryption error
 */
function decrypt_credit_card_number($credit_card_number, $key)
{
    // if the key is too large, then someone has messed with it, so output error
    if (mb_strlen($key) > 32) {
        output_error(lang('Encryption key is too large.'));
    }
    // a value in the authenticated form fails its tag with a wrong key or a changed byte
    if (pg_sealed_value_is_sealed($credit_card_number)) {
        $opened = pg_sealed_value_open($credit_card_number, (string) $key);

        return ($opened === null) ? '' : $opened;
    }
    $prefix_length = strlen(PG_CARD_NUMBER_CIPHER_PREFIX);
    // if the value does not carry the older OpenSSL prefix, then it is a legacy mcrypt value
    if (substr($credit_card_number, 0, $prefix_length) !== PG_CARD_NUMBER_CIPHER_PREFIX) {
        return _pg_decrypt_legacy_credit_card_number($credit_card_number, $key);
    }
    $method = 'aes-256-cbc';
    $binary_key = hash('sha256', $key, true);
    $iv_size = openssl_cipher_iv_length($method);
    // base64 decode in order to get binary iv and encrypted credit card number
    $binary = base64_decode(substr($credit_card_number, $prefix_length), true);
    if (($binary === FALSE) || (strlen($binary) <= $iv_size)) {
        return '';
    }
    $iv = substr($binary, 0, $iv_size);
    $encrypted = substr($binary, $iv_size);
    $decrypted = openssl_decrypt($encrypted, $method, $binary_key, OPENSSL_RAW_DATA, $iv);
    // a wrong key fails the padding check; return empty string so that the caller's is_numeric() test reports a decryption error
    if ($decrypted === FALSE) {
        return '';
    }
    return $decrypted;
}
/**
 * Decrypt a card number stored by the pre-OpenSSL implementation
 * (Rijndael-256 CBC, IV prepended, base64). Only possible while the mcrypt
 * extension is loaded; on PHP 7.2 and later the value cannot be recovered and
 * an empty string is returned, which callers already treat as a decryption
 * error.
 *
 * @param string $credit_card_number Stored value without the OpenSSL prefix
 * @param string $key                Encryption key
 * @return string                    Decrypted card number, or '' on failure
 */
function _pg_decrypt_legacy_credit_card_number($credit_card_number, $key)
{
    if (
        (extension_loaded('mcrypt') == FALSE)
        || (function_exists('mcrypt_decrypt') == FALSE)
        || (in_array('rijndael-256', mcrypt_list_algorithms()) == FALSE) // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions.mcrypt_list_algorithmsDeprecatedRemoved,PHPCompatibility.Extensions.RemovedExtensions.mcryptDeprecatedRemoved -- guarded by extension_loaded('mcrypt') / function_exists('mcrypt_decrypt'); kept while PHP 7.1 is supported
    ) {
        return '';
    }
    $credit_card_number = base64_decode($credit_card_number);
    $iv_size = mcrypt_get_iv_size(MCRYPT_RIJNDAEL_256, MCRYPT_MODE_CBC); // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions.mcrypt_get_iv_sizeDeprecatedRemoved,PHPCompatibility.Extensions.RemovedExtensions.mcryptDeprecatedRemoved,PHPCompatibility.Constants.RemovedConstants.mcrypt_rijndael_256DeprecatedRemoved,PHPCompatibility.Constants.RemovedConstants.mcrypt_mode_cbcDeprecatedRemoved -- guarded by extension_loaded('mcrypt') / function_exists('mcrypt_decrypt'); kept while PHP 7.1 is supported
    if (strlen($credit_card_number) <= $iv_size) {
        return '';
    }
    $iv = substr($credit_card_number, 0, $iv_size);
    $credit_card_number = substr($credit_card_number, $iv_size);
    $decrypted_credit_card_number = mcrypt_decrypt(MCRYPT_RIJNDAEL_256, $key, $credit_card_number, MCRYPT_MODE_CBC, $iv); // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions.mcrypt_decryptDeprecatedRemoved,PHPCompatibility.Extensions.RemovedExtensions.mcryptDeprecatedRemoved,PHPCompatibility.Constants.RemovedConstants.mcrypt_rijndael_256DeprecatedRemoved,PHPCompatibility.Constants.RemovedConstants.mcrypt_mode_cbcDeprecatedRemoved -- guarded by extension_loaded('mcrypt') / function_exists('mcrypt_decrypt'); kept while PHP 7.1 is supported
    // remove null padding from the end
    return rtrim((string) $decrypted_credit_card_number, "\0");
}
function protect_credit_card_number($card_number)
{
    $protected_length = mb_strlen($card_number) - 4;

    // built up in the loop below, so it has to start out empty
    $credit_card_number = '';

    for ($i = 1; $i <= $protected_length; $i++) {
        $credit_card_number .= '*';
    }
    $credit_card_number .= mb_substr($card_number, -4);
    return $credit_card_number;
}
/**
 * The card number as a panel user may see it: masked (last four digits) for a
 * role-3 user without the view_card_data right, unless it is already masked.
 * Takes a plain or decrypted number, never a stored cipher.
 *
 * @param string $card_number Plain card number
 * @param array  $user        Row with 'role' and 'view_card_data'
 * @return string
 */
function pg_card_number_for_user($card_number, $user)
{
    $card_number = (string) $card_number;
    if (($card_number === '') || (mb_substr($card_number, 0, 1) == '*')) {
        return $card_number;
    }
    if (((int) ($user['role'] ?? 0) == 3) && empty($user['view_card_data'])) {
        return protect_credit_card_number($card_number);
    }
    return $card_number;
}
/**
 * The card's security code as a panel user may see it: asterisks for a role-3
 * user without the view_card_data right; '' for an order that has none.
 *
 * @param string|null $card_verification_number orders.card_verification_number
 * @param array       $user                     Row with 'role' and 'view_card_data'
 * @return string
 */
function pg_card_verification_number_for_user($card_verification_number, $user)
{
    $card_verification_number = (string) $card_verification_number;
    if (((int) ($user['role'] ?? 0) == 3) && empty($user['view_card_data']) && (mb_substr($card_verification_number, 0, 1) != '*')) {
        return protect_card_verification_number($card_verification_number);
    }
    return $card_verification_number;
}
/**
 * Classify a raw `orders.status` value into a lifecycle stage key.
 *
 * The status column is a free-ish enum that has picked up Turkish values over
 * the years. The values the software writes are matched exactly first; any
 * other value is matched by substring in both languages. Order matters:
 * 'cancelled' is checked first because a cancelled order may still carry
 * words from an earlier stage in some installs, and a negated word
 * ('incomplete', 'unpaid', 'tamamlanmadı') is checked before the positive
 * word it contains.
 *
 * @param string $status Raw orders.status
 * @return string        One of: cancelled|complete|shipped|pending|refunded|default
 */
function _pg_order_status_stage($status)
{
    $s = mb_strtolower(trim((string)$status), 'UTF-8');
    if ($s === '') return 'default';
    $stored = array('incomplete' => 'pending', 'complete' => 'complete', 'exported' => 'complete', 'cancelled' => 'cancelled', 'canceled' => 'cancelled');
    if (isset($stored[$s])) return $stored[$s];
    if (strpos($s, 'cancel')   !== false || strpos($s, 'iptal')   !== false) return 'cancelled';
    if (strpos($s, 'refund')   !== false || strpos($s, 'iade')    !== false) return 'refunded';
    if (strpos($s, 'ship')     !== false || strpos($s, 'kargo')   !== false) return 'shipped';
    if (strpos($s, 'incomplete') !== false || strpos($s, 'unpaid') !== false || strpos($s, 'tamamlanmad') !== false) return 'pending';
    if (strpos($s, 'complete') !== false || strpos($s, 'tamam')   !== false) return 'complete';
    if (strpos($s, 'export')   !== false)                                    return 'complete';
    if (strpos($s, 'paid')     !== false || strpos($s, 'ödend')   !== false) return 'complete';
    if (strpos($s, 'pend')     !== false || strpos($s, 'beklem')  !== false) return 'pending';
    return 'default';
}

/**
 * Whether an order is still waiting for its money: a bank transfer that has
 * not arrived, a payment its service left pending (a PayPal Checkout capture
 * under review, a Stripe payment still processing), a card the store has yet
 * to charge (pg_order_card_uncharged()), or the part its gift cards left
 * unpaid at completion (pg_order_gift_card_short_waits()).
 *
 * Derived, not a status of its own: the order stays 'complete' (or 'exported')
 * so every report, filter and export keyed on orders.status keeps working, and
 * paid_at is the fact that says whether the payment's money arrived. An
 * offline order whose paid_at is still 0 is awaiting payment; a cancelled or
 * incomplete one is not, whatever its payment method.
 *
 * @param array $order Row carrying payment_method, transaction_id, paid_at,
 *                     status and gift_card_short (absent: none)
 * @return bool
 */
function pg_order_awaiting_payment(array $order): bool
{
    return pg_order_payment_not_arrived($order) || pg_order_gift_card_short_waits($order);
}

/**
 * Whether the money of an order's payment has not arrived: a bank transfer,
 * a payment that may pend (pg_order_payment_may_pend()) or a card nobody has
 * charged (pg_order_card_uncharged()) with paid_at still 0, on a complete or exported order. An order with nothing to pay
 * (total 0: free, discounted or covered by gift cards) waits for none,
 * whatever method was chosen before its total became 0. Nor does a bank
 * transfer order from before the store recorded payments, of which nobody
 * knows (pg_transfer_payment_unknown()).
 *
 * @param array $order Row carrying payment_method, transaction_id, paid_at,
 *                     status, order_date (absent: a transfer reads as not
 *                     arrived, a card as charged), type and total (absent:
 *                     taken as owed)
 * @return bool
 */
function pg_order_payment_not_arrived(array $order): bool
{
    if (isset($order['total']) && ((int) round((float) $order['total']) <= 0)) {
        return false;
    }

    $method = (string) ($order['payment_method'] ?? '');

    return (($method === 'Offline Payment') || pg_order_payment_may_pend($method, (string) ($order['transaction_id'] ?? '')) || pg_order_card_uncharged($order))
        && ((int) ($order['paid_at'] ?? 0) === 0)
        && in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true)
        && !pg_transfer_payment_unknown($order);
}

/**
 * The condition, over the joined orders row, that a placed order's payment is
 * settled: it arrived (paid_at), or the order had nothing to pay (total 0),
 * whose paid_at stays 0. A cart's total is 0 until it is placed, so its
 * status is asked too. A part the gift cards left unpaid is not told here
 * (pg_order_gift_card_short_none_sql()).
 *
 * @return string
 */
function pg_order_payment_settled_sql(): string
{
    return "((orders.paid_at > 0) OR ((orders.total <= 0) AND (orders.status IN ('complete', 'exported'))))";
}

/**
 * What an order's gift cards left unpaid at completion, in minor units: what
 * was asked of them less what they gave, never below 0. Pure.
 *
 * @param int|float|string $required minor units asked of the cards
 *                                   (orders.gift_card_discount)
 * @param int|float|string $redeemed minor units the cards gave
 * @return int
 */
function pg_order_gift_card_short_amount($required, $redeemed): int
{
    return max(0, (int) round((float) $required) - (int) round((float) $redeemed));
}

/**
 * Whether an order waits for the part its gift cards or an exchange left
 * unpaid: orders.gift_card_short above 0 on a complete or exported order
 * whose goods did not all come back (pg_order_short_asked()). paid_at is not
 * read: the payment's own money may have arrived.
 *
 * @param array $order Row carrying id, status and gift_card_short (absent:
 *                     none)
 * @return bool
 */
function pg_order_gift_card_short_waits(array $order): bool
{
    if (((int) ($order['gift_card_short'] ?? 0) <= 0)
        || !in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    return pg_order_short_asked($order) > 0;
}

/**
 * Whether an order made in exchange for a return still lacks a part of its
 * payment, asked for or not. Its paid_at does not tell: that is the day it
 * was made. Pure.
 *
 * @param array $order Row carrying follows_kind and gift_card_short (absent:
 *                     no such order)
 * @return bool
 */
function pg_order_exchange_unpaid(array $order): bool
{
    return ((string) ($order['follows_kind'] ?? '') === 'exchange') && ((int) ($order['gift_card_short'] ?? 0) > 0);
}

/**
 * Whether orders.gift_card_short exists (2026.11.0): before the upgrade no
 * order is known to wait for its gift cards.
 *
 * @return bool
 */
function pg_order_gift_card_short_ready(): bool
{
    return pg_schema_has('orders', 'gift_card_short');
}

/**
 * pg_order_gift_card_short_waits() as a SQL condition over an orders row.
 *
 * @param string $table the orders table's name or alias in the query
 * @return string
 */
function pg_order_gift_card_short_waits_sql(string $table = 'orders'): string
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    // The lines are asked last, of an order with a rest alone.
    $asked = pg_order_short_asked_sql($table);

    return "((" . $table . ".gift_card_short > 0) AND (" . $table . ".status IN ('complete', 'exported'))"
        . (($asked === $table . '.gift_card_short') ? '' : " AND (" . $asked . " > 0)") . ")";
}

/**
 * The condition a path that acts on a paid order (picking, packing, the
 * automatic label, the held stock) adds beside its paid_at test: no part the
 * gift cards left unpaid. '' on a schema without the column.
 *
 * @param string $table the orders table's name or alias in the query
 * @param bool   $ready pg_order_gift_card_short_ready()
 * @return string ' AND (...)' or ''
 */
function pg_order_gift_card_short_none_sql(string $table = 'orders', bool $ready = true): string
{
    return $ready ? ' AND (' . $table . '.gift_card_short = 0)' : '';
}

/**
 * The select-list item of orders.gift_card_short, 0 on a schema without it.
 *
 * @param string $table the orders table's name or alias in the query
 * @param bool   $ready pg_order_gift_card_short_ready()
 * @return string
 */
function pg_order_gift_card_short_select_sql(string $table = 'orders', bool $ready = true): string
{
    return $ready ? $table . '.gift_card_short' : '0 AS gift_card_short';
}

/**
 * The words that name an order waiting for the part its gift cards or an
 * exchange left unpaid, with the amount in the order's own currency (pg_order_money()).
 * Plain text the caller escapes.
 *
 * @param array $order Row carrying gift_card_short and charged_currency
 * @return string
 */
function pg_order_gift_card_short_label(array $order): string
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    return pg_order_short_text($order, 'label');
}

/**
 * The store records that the part an order's gift cards left unpaid was
 * paid: orders.gift_card_short goes to 0 (paid_at is not touched), a record
 * row keeps the amount (pg_order_gift_card_rest_note()) and an activity log
 * line names it. An order with nothing else to pay then
 * runs what waited for it (pg_order_gift_card_short_paid_runs_steps(),
 * pg_order_paid_steps()). A no-op when the order waits for nothing of the
 * kind, or for goods that all came back (pg_order_short_waited()).
 *
 * @param int $order_id
 * @param int $user_id the operator recording the payment
 * @return int the amount recorded, minor units; 0 when nothing changed
 */
function pg_order_gift_card_short_paid(int $order_id, int $user_id = 0): int
{
    if (($order_id <= 0) || !pg_order_gift_card_short_ready()) {
        return 0;
    }

    $order = db_item("SELECT id, order_number, paid_at, total, gift_card_short" . (pg_schema_has('orders', 'follows_kind') ? ', follows_kind' : '') . (pg_order_charged_ready() ? ', charged_currency' : '') . " FROM orders WHERE id = '" . $order_id . "'");
    $amount = (int) ($order['gift_card_short'] ?? 0);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if (($amount <= 0) || (pg_order_short_waited($order) <= 0)) {
        return 0;
    }

    // Written over the amount read: a second click changes nothing.
    db("UPDATE orders SET gift_card_short = 0, " . pg_order_touch_sql() . " WHERE id = '" . $order_id . "' AND gift_card_short = '" . $amount . "'");

    if (mysqli_affected_rows(db::$con) <= 0) {
        return 0;
    }

    // The column forgets the amount; an exchange's is in orders.total.
    if (pg_order_short_reason($order) === 'gift_card') {
        db_q("INSERT INTO order_refunds (order_id, amount_cents, refund_type, notes, created_at) VALUES (?, 0, 'gift_card_rest_paid', ?, NOW())",
            array($order_id, pg_order_gift_card_rest_note($amount))) or output_error('Query failed.');
    }

    log_activity(pg_order_short_text($order, 'log', $amount));

    if (pg_order_gift_card_short_paid_runs_steps($order)) {
        pg_order_paid_steps($order_id);
        pg_order_paid_mail($order_id, $amount);
    }

    return $amount;
}

/**
 * Whether an order is paid in full once the part its gift cards left unpaid
 * is recorded: its own payment had arrived, or the cards were to pay all of
 * it (total 0, whose paid_at stays 0). Pure.
 *
 * @param array $order Row carrying paid_at and total
 * @return bool
 */
function pg_order_gift_card_short_paid_runs_steps(array $order): bool
{
    return ((int) ($order['paid_at'] ?? 0) > 0)
        || (isset($order['total']) && ((int) round((float) $order['total']) <= 0));
}

/**
 * Which payment one press of Payment Received records on an order: the part
 * its gift cards left unpaid while it waits ('gift_card_short'), else a
 * payment whose money has not arrived ('payment'), else nothing (''). One
 * press records one payment, the one the screen names. Pure.
 *
 * @param array $order Row carrying payment_method, transaction_id, paid_at,
 *                     status and gift_card_short
 * @return string
 */
function pg_order_record_payment_plan(array $order): string
{
    if (pg_order_gift_card_short_waits($order)) {
        return 'gift_card_short';
    }

    return pg_order_payment_not_arrived($order) ? 'payment' : '';
}

/**
 * The order screen's Payment Received, and a form record's Record an offline
 * payment: records the one payment pg_order_record_payment_plan() names, the
 * part the gift cards left unpaid (pg_order_gift_card_short_paid()) or a
 * payment whose money had not arrived (pg_order_mark_paid()). A bank transfer
 * still awaited after the shortfall is recorded takes a second press, which
 * the screen then words as the transfer.
 *
 * @param int $order_id
 * @param int $user_id the operator recording the payment
 * @param string $only 'gift_card_short' or 'payment': record this one alone,
 *                     and nothing when another path recorded it since the
 *                     caller read the order and the order now waits for the
 *                     other; '' records what the plan names
 * @param int|null $total the order's total the operator was shown: nothing is
 *                     recorded once the order asks for another amount; null
 *                     for a caller that showed none
 * @return bool whether anything was recorded
 */
function pg_order_record_payment(int $order_id, int $user_id = 0, string $only = '', $total = null): bool
{
    // Under the cancel lock, so no payment is recorded on an order that is
    // being cancelled: the order is read as that left it.
    if (!pg_order_cancel_lock($order_id)) {
        return false;
    }

    try {
        $order = db_item("SELECT payment_method, transaction_id, paid_at, status, order_date, type, id"
            . (pg_order_gift_card_short_ready() ? ', gift_card_short' : '')
            . " FROM orders WHERE id = '" . $order_id . "'");

        $plan = is_array($order) ? pg_order_record_payment_plan($order) : '';

        if ((($only !== '') && ($plan !== $only))
            || (($total !== null) && ((int) $total !== (int) db_value("SELECT total FROM orders WHERE id = '" . $order_id . "'")))) {
            return false;
        }

        if ($plan === 'gift_card_short') {
            return pg_order_gift_card_short_paid($order_id, $user_id) > 0;
        }

        return ($plan === 'payment') && pg_order_mark_paid($order_id, $user_id);
    } finally {
        pg_order_cancel_unlock($order_id);
    }
}

/**
 * The payment methods whose service may answer a payment as pending (taken
 * but not settled, e.g. under review) and whose order then waits with
 * paid_at = 0 until the operator records the payment.
 *
 * Only methods that never wrote paid_at = 0 for a paid order belong here:
 * an older order of another method would read as unpaid.
 *
 * @return array
 */
function pg_order_pending_payment_methods(): array
{
    return array('PayPal Checkout');
}

/**
 * The start of the transaction id of a card payment that may be answered as
 * pending: a Stripe PaymentIntent still processing (a bank debit such as SEPA
 * Direct Debit settles days later). Every card gateway stores
 * 'Credit/Debit Card', and orders of the other card gateways placed before
 * paid_at existed carry paid_at = 0, so the method alone cannot tell; Stripe's
 * PaymentIntents came after paid_at and every order of theirs wrote it.
 *
 * @return string
 */
function pg_order_pending_card_transaction_prefix(): string
{
    return 'pi_';
}

/**
 * Whether a payment of this method and transaction may wait with paid_at = 0
 * for its service to settle it: a method of pg_order_pending_payment_methods(),
 * or a card payment whose transaction id is a Stripe PaymentIntent's.
 *
 * @param string $payment_method orders.payment_method
 * @param string $transaction_id orders.transaction_id ('' when not known)
 * @return bool
 */
function pg_order_payment_may_pend(string $payment_method, string $transaction_id): bool
{
    if (in_array($payment_method, pg_order_pending_payment_methods(), true)) {
        return true;
    }

    $prefix = pg_order_pending_card_transaction_prefix();

    return ($payment_method === 'Credit/Debit Card') && (strncmp($transaction_id, $prefix, strlen($prefix)) === 0);
}

/**
 * pg_order_payment_may_pend() as a SQL condition over an orders row. SUBSTR
 * and COALESCE, so it reads the same on MySQL and SQLite and a NULL
 * transaction_id is no match.
 *
 * @param string $table the orders table's name or alias in the query
 * @return string
 */
function pg_order_payment_may_pend_sql(string $table = 'orders'): string
{
    $methods = array();
    foreach (pg_order_pending_payment_methods() as $method) {
        $methods[] = "'" . addslashes($method) . "'";
    }

    $prefix = pg_order_pending_card_transaction_prefix();

    return "((" . $table . ".payment_method IN (" . implode(', ', $methods) . "))"
        . " OR ((" . $table . ".payment_method = 'Credit/Debit Card') AND (SUBSTR(COALESCE(" . $table . ".transaction_id, ''), 1, " . strlen($prefix) . ") = '" . addslashes($prefix) . "')))";
}

/**
 * Whether an order waits on a payment its service left pending, rather than
 * on a bank transfer.
 *
 * @param array $order Row carrying payment_method, transaction_id, paid_at
 *                     and status
 * @return bool
 */
function pg_order_payment_pending(array $order): bool
{
    return pg_order_payment_may_pend((string) ($order['payment_method'] ?? ''), (string) ($order['transaction_id'] ?? ''))
        && pg_order_payment_not_arrived($order);
}

/**
 * The service an order's pending payment waits on, for the texts that name
 * it: 'stripe' for a card payment Stripe is still processing, 'paypal'
 * otherwise.
 *
 * @param array $order Row carrying payment_method
 * @return string
 */
function pg_order_payment_pending_service(array $order): string
{
    return ((string) ($order['payment_method'] ?? '') === 'Credit/Debit Card') ? 'stripe' : 'paypal';
}

/**
 * The order screen's short name of a pending payment: its pill, the print
 * header's note.
 *
 * @param array $order Row carrying payment_method
 * @return string
 */
function pg_order_payment_pending_label(array $order): string
{
    return (pg_order_payment_pending_service($order) === 'stripe')
        ? lang('Payment pending on Stripe')
        : lang('Payment pending on PayPal');
}

/**
 * The line the buyer reads beside the payment method on the order's receipt,
 * its mail and the account's order page while the service has not settled
 * the payment, or that the store has yet to charge the card; '' once it has,
 * or when the row cannot tell (no paid_at).
 *
 * @param array $order Row carrying payment_method, transaction_id, paid_at
 *                     and status
 * @return string
 */
function pg_order_payment_confirming_note(array $order): string
{
    if (pg_order_card_uncharged($order) && pg_order_payment_not_arrived($order)) {
        return lang('Your card has not been charged yet. We will start on your order once the payment is taken.');
    }

    if (!array_key_exists('paid_at', $order) || !pg_order_payment_pending($order)) {
        return '';
    }

    return lang('Your payment is being confirmed. We will start on your order once it arrives.');
}

/**
 * The paid_at the checkout writes when it places an order: the order date
 * for a payment the service confirmed, 0 for an offline payment (no
 * transaction) and for a payment the service answered as pending.
 *
 * @param string $payment_method  orders.payment_method
 * @param string $transaction_id  the payment's id at the service
 * @param string $payment_status  the payment driver's answer ('paid', 'pending', ...); '' for the legacy gateways
 * @param int    $order_date
 * @return int
 */
function pg_order_checkout_paid_at(string $payment_method, string $transaction_id, string $payment_status, int $order_date): int
{
    if ($transaction_id === '') {
        return 0;
    }

    if (($payment_status === 'pending') && pg_order_payment_may_pend($payment_method, $transaction_id)) {
        return 0;
    }

    return $order_date;
}

/**
 * Record that the payment for an order has arrived.
 *
 * Only the first recording sticks: the paid_at = 0 condition makes a repeated
 * click, or an ERP receipt landing after the operator already pressed the
 * button, a no-op instead of moving the payment date.
 *
 * The payment is the moment a store that invoices paid orders on their own
 * gets this one's invoice (pg_erp_auto_invoice()).
 *
 * @param int $order_id
 * @param int $user_id Operator recording the payment; 0 for a system path
 * @return bool True when this call marked the order paid
 */
function pg_order_mark_paid(int $order_id, int $user_id = 0): bool
{
    if ($order_id <= 0) {
        return false;
    }

    db("UPDATE orders SET paid_at = '" . time() . "', " . pg_order_touch_sql() . " WHERE id = '" . e($order_id) . "' AND paid_at = 0");

    if (mysqli_affected_rows(db::$con) <= 0) {
        return false;
    }

    $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . e($order_id) . "'");

    log_activity(pg_order_paid_log_text($order_number, $user_id));

    // A part the gift cards left unpaid still holds what waits for a paid
    // order; recording that part runs it (pg_order_gift_card_short_paid()).
    if (!pg_order_gift_card_short_ready() || ((int) db_value("SELECT gift_card_short FROM orders WHERE id = '" . e($order_id) . "'") <= 0)) {
        pg_order_paid_steps($order_id);
    }

    pg_order_paid_mail($order_id);

    return true;
}

/**
 * What waits for an order to be paid, run once it is: the invoice a store
 * issues on its own (pg_erp_auto_invoice()), the designed form's record whose
 * fee the order charged, the booking whose deposit it charged, the access
 * its products open when the order is paid, the sale
 * and its payment for the connected accounting service, and the review
 * request of an order shipped before it was paid.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_paid_steps(int $order_id)
{
    pg_erp_auto_invoice($order_id, 'order_paid');
    pg_order_auto_receipt($order_id);

    // A designed form's record whose fee this order charged, or a booking
    // whose deposit it charged, is now paid.
    pg_form_payment_mark_paid($order_id);
    pg_booking_deposit_mark_paid($order_id);

    // The access its products open when the order is paid.
    pg_order_paid_access_open($order_id);

    // The sale and its payment wait for the connected accounting service.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');
    pg_accounting_sync_order_paid($order_id);

    // An order shipped before it was paid (cash on delivery) is asked for
    // its review now.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_state_mails.php');
    pg_order_state_review_on_payment($order_id);
}

/**
 * The activity log line of a payment recorded on an order. Who recorded it
 * is the log's user column (the signed-in operator); the line only says
 * whether an operator pressed Payment Received or the software marked the
 * order paid itself (an ERP receipt that settled the order's invoice).
 *
 * @param string $order_number
 * @param int    $user_id  Operator recording the payment; 0 for a system path
 * @return string
 */
function pg_order_paid_log_text(string $order_number, int $user_id): string
{
    if ($user_id > 0) {
        return pg_log_lang(array('string' => 'Order (#{var:1}) was marked paid.', 'vars' => array($order_number)));
    }

    return pg_log_lang(array('string' => 'Order (#{var:1}) was marked paid automatically.', 'vars' => array($order_number)));
}

/**
 * Issue an order's invoice on its own, when the store chose to (ERP settings,
 * "The invoice of a web order": config.erp_auto_invoice_on) and this is the
 * moment it chose.
 *
 * Called where the moment happens: the end of the checkout (paid by card,
 * PayPal or iyzico, put on the customer's account, or nothing left to pay),
 * pg_order_mark_paid() (a bank transfer that arrived) and update_order() (a
 * recipient that just shipped). Nothing is read and no ERP file is loaded
 * unless the store invoices at exactly this moment; the rest is
 * erp_auto_invoice_for_order() (includes/erp/order_bridge.php).
 *
 * The checkout passes $after_response: the customer's page is answered first
 * where the server allows it. Inside an open ERP transaction (a receipt that
 * marks its order paid) it waits for the end of the request as well, because
 * a refusal there would roll back the receipt with it.
 *
 * Nothing it does stops the caller: an order that could not be invoiced is
 * logged and announced on the panel bell, and an error is written to the
 * error log.
 *
 * @param int    $order_id
 * @param string $trigger         'order_paid' | 'order_shipped'
 * @param bool   $after_response  Run once the response is out
 * @return array|null  erp_auto_invoice_for_order()'s answer when it ran now;
 *                     null when it did not run, or runs at the end
 */
function pg_erp_auto_invoice($order_id, $trigger, $after_response = false)
{
    $order_id = (int) $order_id;
    $trigger = (string) $trigger;

    if (($order_id <= 0) || !defined('ERP_ENABLED') || !ERP_ENABLED
        || !defined('ERP_AUTO_INVOICE_ON') || ((string) ERP_AUTO_INVOICE_ON !== $trigger)) {
        return null;
    }

    if ($after_response || (function_exists('erp_tx_depth') && (erp_tx_depth() > 0))) {
        pg_erp_auto_invoice_defer($order_id, $trigger);

        return null;
    }

    return pg_erp_auto_invoice_run($order_id, $trigger);
}

/**
 * pg_erp_auto_invoice() at the end of the request, for every order it was
 * asked about, from one shutdown function.
 *
 * The session is let go and the page answered first (where the server
 * can, pg_finish_request()), so the page the visitor opens next - the
 * receipt - waits neither for the invoice nor for its PDF. The queue is
 * emptied as it is taken: an order asked about while it runs gets a shutdown
 * function of its own.
 *
 * @param int    $order_id
 * @param string $trigger
 * @return void
 */
function pg_erp_auto_invoice_defer($order_id, $trigger)
{
    static $queue = null;

    if ($queue === null) {
        $queue = array();

        register_shutdown_function(function () use (&$queue) {
            $entries = (array) $queue;
            $queue = null;

            if (empty($entries)) {
                return;
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            pg_finish_request();

            // A host can disable it, and PHP 8 then has no such function.
            if (function_exists('ignore_user_abort')) {
                pg_ignore_user_abort(true);
            }

            foreach ($entries as $entry) {
                pg_erp_auto_invoice_run($entry[0], $entry[1]);
            }
        });
    }

    $queue[(int) $order_id . ':' . (string) $trigger] = array((int) $order_id, (string) $trigger);
}

/**
 * Load the ERP and invoice the order, catching anything that goes wrong on
 * the way: whatever the caller was doing is done already and stays done.
 *
 * Refused inside an open ERP transaction: at the end of a request that can
 * only be one a failure left open, and joining it would commit or roll back
 * somebody else's half-written work.
 *
 * @param int    $order_id
 * @param string $trigger
 * @return array|null  erp_auto_invoice_for_order()'s answer, null when it did not run
 */
function pg_erp_auto_invoice_run($order_id, $trigger)
{
    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        if (erp_tx_depth() > 0) {
            return null;
        }

        $answer = erp_auto_invoice_for_order((int) $order_id, (string) $trigger);

        // A marketplace order's invoice goes on to the marketplace: its
        // public address and, on Trendyol, the Invoiced status
        // (mp_invoice_push_order(), which does nothing while the store does
        // not invoice marketplace orders).
        if (!empty($answer['done'])
            && ((string) db_value("SELECT type FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1") === 'marketplace')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/invoice_push.php');
            mp_invoice_push_order((int) $order_id);
        }

        return $answer;
    } catch (Throwable $error) {
        if (function_exists('pg_error_write') && function_exists('pg_error_entry')) {
            pg_error_write(pg_error_entry(
                'error',
                get_class($error),
                'Automatic invoice for order ' . (int) $order_id . ': ' . $error->getMessage(),
                $error->getFile(),
                $error->getLine(),
                pg_error_trace_short($error->getTrace())));
        }

        return null;
    }
}

/**
 * The order list's column that changes in place (pg_list_edit_table()): the
 * status, between complete and exported. Those two are the moves that are
 * only a status write; the export makes the same one. Cancelling is not:
 * process_order_cancellation() asks for a reason, refunds and mails the
 * customer, so it stays on the row's Cancel button with its confirmation.
 * Bringing a cancelled order back stays on the order screen's Restore, and
 * an incomplete order is a cart nobody has checked out.
 *
 * @return array field => definition
 */
function pg_order_quick_edit_columns()
{
    return array(
        'status' => array('type' => 'select', 'label' => lang('Status'), 'options' => array('complete' => lang('Complete'), 'exported' => lang('Exported'))),
    );
}

/**
 * The order list's status cell, drawn the one way the list and the answer to
 * a quick edit both use: the status pill, "Awaiting Payment" for a bank
 * transfer whose money has not arrived, "Waiting for proof approval", and the
 * Parasut mark.
 *
 * @param array $order      status, payment_method, paid_at, parasut_exported
 *                          and parasut_invoice_id of an order, proof_waits
 *                          (pg_order_proofs_waiting()), booking_gone
 *                          (pg_booking_cancel_order_marks()), no_certificate
 *                          (pg_order_no_certificate_column())
 * @param bool  $paid_known whether orders.paid_at exists (the 2026.4.4
 *                          upgrade); without it nothing is known to be unpaid
 * @return string
 */
function pg_order_list_status_html($order, $paid_known)
{
    $status = (string) ($order['status'] ?? '');
    $html = '';

    // The order pill of View Order's head; an unknown or empty status draws
    // nothing, as before.
    if (in_array($status, array('incomplete', 'complete', 'exported', 'canceled', 'cancelled'), true)) {
        $pill = pg_order_status_pill($status);
        $html = pg_pill($pill[0], $pill[1]);
    }

    // Stands although the booking whose deposit it is was cancelled: the
    // first after the status, as a narrow column cuts the last ones.
    if (!empty($order['booking_gone'])) {
        $html .= ' ' . pg_booking_cancel_order_mark_html();
    }

    // A bank transfer order whose money has not arrived is complete but not
    // paid; a second pill says so without changing the status itself, kept
    // here because a person may hide the Payment column.
    if ($paid_known && pg_order_awaiting_payment($order)) {
        $html .= ' ' . pg_pill(lang('Awaiting Payment'), 'amber');
    }

    if (!empty($order['proof_waits'])) {
        $html .= ' ' . pg_pill(lang('Waiting for proof approval'), 'amber');
    }

    // Sold tax-exempt with no certificate of the contact behind it.
    if (!empty($order['no_certificate'])) {
        $html .= ' ' . pg_pill(lang('No certificate on file'), 'amber');
    }

    // parasut_exported is set by two different things: the spreadsheet export
    // and an invoice raised through the API. Only parasut_invoice_id tells
    // them apart, so the tooltip is chosen from that rather than claiming an
    // invoice exists for an order that was only exported to a file. The
    // unsure mark a create with no answer leaves there is no invoice: the
    // order is marked to be checked at Paraşüt instead.
    $parasut_invoice_id = trim((string) ($order['parasut_invoice_id'] ?? ''));
    $parasut_unsure = false;

    if ($parasut_invoice_id !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');
        $parasut_unsure = parasut_order_invoice_unsure($parasut_invoice_id);
    }

    $parasut_invoiced = ($parasut_invoice_id !== '') && !$parasut_unsure;

    if (((int) ($order['parasut_exported'] ?? 0) != 0) || $parasut_invoiced) {
        $title = $parasut_invoiced
            ? lang('An invoice was created for this order in Parasut')
            : lang('This order has been exported for upload to parasut.com');
        $html .= '<span title="' . h($title) . '" class="badge bg-transparent bg-gradient fw-light"><img width="20px" height="auto" alt="' . h($title) . '" src="assets/images/parasut-emblem.png"></span>';
    }

    if ($parasut_unsure) {
        $html .= '<span title="' . h(lang('The last try to invoice this order got no answer from Paraşüt, which may hold its sales invoice.')) . '" class="badge theme-warning fg-black bg-gradient fw-light ms-1">' . h(lang('Check Paraşüt')) . '</span>';
    }

    return $html;
}

/**
 * Write one quick edit from the order list: the status moved between the
 * ones pg_order_quick_edit_columns() offers, the way the API and the
 * Workspace move it. The order is marked modified, the Site Log gets the old
 * and the new status and order.status_changed is announced (the Workspace
 * and the webhooks). The customer is not mailed: no screen mails on this
 * move.
 *
 * The write only lands while the order still has the status it was read
 * with, so a cancellation that arrives in between is not overwritten.
 *
 * @param int    $order_id
 * @param string $field  a key of pg_order_quick_edit_columns()
 * @param string $value  as pg_list_edit_parse() read it
 * @return array the answer for pg_list_edit_reply()
 */
function pg_order_quick_update($order_id, $field, $value)
{
    $order_id = (int) $order_id;
    $columns = pg_order_quick_edit_columns();

    if (!isset($columns[$field]['options'][(string) $value])) {
        return array('ok' => false, 'code' => 'invalid', 'message' => lang('This column cannot be changed here.'));
    }

    $read = function () use ($order_id) {
        return db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");
    };

    $order = $read();

    if (!$order) {
        return array('ok' => false, 'code' => 'not_found', 'message' => lang('Order not found.'));
    }

    $previous = (string) $order['status'];

    if (!isset($columns['status']['options'][$previous])) {
        return array('ok' => false, 'code' => 'status', 'message' => lang('Only a complete or exported order changes status here. Cancel an order with its Cancel Order button; bring a cancelled order back with Restore Order on the order screen.'));
    }

    // The same status again writes nothing and logs nothing; the cell is
    // still redrawn from what is stored.
    if ($previous !== (string) $value) {
        db("UPDATE orders
            SET status = '" . e($value) . "', " . pg_order_touch_sql() . "
            WHERE id = '" . $order_id . "' AND status = '" . e($previous) . "'");

        $written = (mysqli_affected_rows(db::$con) > 0);
        $order = $read();

        if (!$written || !$order || ((string) $order['status'] !== (string) $value)) {
            return array('ok' => false, 'code' => 'changed', 'message' => lang('The order changed in the meantime. Reload the list and try again.'));
        }

        // The same line the exports write for complete -> exported: only the
        // status changed, and the guarded UPDATE says from what.
        if (function_exists('pg_audit')) {
            pg_audit('update', 'order', $order_id, array('status' => $previous), array('status' => (string) $value), pg_audit_label_of('orders', $order));
        }

        log_activity(
            lang(array(
                'string' => 'order ({var:1}) was changed on the order list: {var:2} from "{var:3}" to "{var:4}"',
                'vars'   => array((string) $order['order_number'], $columns['status']['label'], $columns['status']['options'][$previous], $columns['status']['options'][(string) $value]),
            )),
            $_SESSION['sessionusername'] ?? '');

        pg_announce('order.status_changed', array(
            'id'           => $order_id,
            'order_number' => $order['order_number'],
            'status'       => (string) $value,
            'previous'     => $previous,
        ));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
    $order['proof_waits'] = isset(pg_order_proofs_waiting(array($order_id))[$order_id]);
    $order['booking_gone'] = isset(pg_booking_cancel_order_marks(array($order_id))[$order_id]);

    return array(
        'ok'    => true,
        'value' => (string) $order['status'],
        'html'  => pg_order_list_status_html($order, array_key_exists('paid_at', $order)),
        'class' => 'align-middle',
        // The list sorts the status cell by its code (data-pg-sort-value).
        'sort'  => (string) $order['status'],
    );
}

/**
 * Resolve the CSS classes for an order-status badge.
 *
 * Designer-owned: the status badge part (pg_sw_part_order_status_badge())
 * gives each stage's badge the widget's own status_class_* setting, else
 * these defaults; once the part is in the tree its classes are edited there.
 * The defaults are mirrored in style_designer.js as
 * SD_OV_STATUS_CLASS_DEFAULTS — change one, change the other, or the
 * editor's part and the site's drift apart.
 *
 * Input is sanitised to class-name characters: the value lands unescaped-ish
 * inside a class attribute, and a designer pasting a quote shouldn't be able
 * to break out of it.
 *
 * @param string $stage One of the keys from _pg_order_status_stage()
 * @param array  $cfg   System widget config bag
 * @return string       Space-separated class list
 */
function _pg_order_status_badge_class($stage, $cfg = array())
{
    static $defaults = array(
        'complete'  => 'badge bg-success',
        'pending'   => 'badge bg-warning text-dark',
        'shipped'   => 'badge bg-info text-dark',
        'cancelled' => 'badge bg-danger',
        'refunded'  => 'badge bg-warning text-dark',
        'default'   => 'badge bg-secondary',
    );
    if (!isset($defaults[$stage])) $stage = 'default';

    $custom = '';
    if (is_array($cfg) && isset($cfg['status_class_' . $stage]) && is_string($cfg['status_class_' . $stage])) {
        $custom = trim(preg_replace('/[^A-Za-z0-9 _-]/', '', $cfg['status_class_' . $stage]));
    }
    return $custom !== '' ? $custom : $defaults[$stage];
}

/**
 * Turn whatever `orders.card_number` holds into a display-safe masked string.
 *
 * The column carries three different shapes depending on how the order was
 * paid (see submit_order.php ~4029):
 *   • already masked  — "************1111"  (gateway transaction succeeded;
 *                        submit_order stored protect_credit_card_number())
 *   • encrypted blob  — base64, longer than 16 chars (ENCRYPTION_KEY path)
 *   • plain digits    — no encryption configured
 *
 * The resolution order below is copied from get_order_receipt.php:1265 and
 * get_view_order_screen_content.php:1409 so the customer-facing system widget
 * shows exactly what the legacy receipt shows — including refusing to show
 * anything when an encrypted value can't be decrypted. Values written by the
 * old mcrypt implementation cannot be decrypted once PHP dropped mcrypt (7.2),
 * so for those the encrypted branch deliberately yields ''.
 *
 * Output shape: the BIN prefix is preserved when we actually have it
 * (plaintext / decrypted → "4111********1111"). When the stored value was
 * already masked the first digits are gone for good, so it stays
 * "************1111" — inventing a prefix would be a lie.
 *
 * @param string $stored Raw orders.card_number
 * @return string        Masked number, or '' when nothing can be shown.
 */
function _pg_mask_order_card_number($stored)
{
    $card = trim((string)$stored);
    if ($card === '') return '';

    // Already masked by submit_order — hand it back untouched.
    if (mb_substr($card, 0, 1) === '*') return $card;

    if (mb_strlen($card) > 16) {
        // Encrypted blob. Only attempt when encryption is genuinely
        // available; otherwise show nothing.
        if (credit_card_encryption_is_available()) {
            $card = decrypt_credit_card_number($card, ENCRYPTION_KEY);
            // A failed decrypt yields garbage, not digits — bail rather than
            // printing binary noise to the visitor.
            if (!is_numeric($card)) return '';
        } else {
            return '';
        }
    }

    $digits = preg_replace('/\D/', '', $card);
    if (mb_strlen($digits) < 4) return '';

    $last4 = mb_substr($digits, -4);
    // 12+ digits means we have a real BIN prefix worth showing.
    if (mb_strlen($digits) >= 12) {
        $bin = mb_substr($digits, 0, 4);
        return $bin . str_repeat('*', mb_strlen($digits) - 8) . $last4;
    }
    return str_repeat('*', max(0, mb_strlen($digits) - 4)) . $last4;
}

function protect_card_verification_number($card_verification_number)
{
    $protected_length = mb_strlen($card_verification_number);
    $protected_card_verification_number = '';
    for ($i = 1; $i <= $protected_length; $i++) {
        $protected_card_verification_number .= '*';
    }
    return $protected_card_verification_number;
}

// Orders cleared per batch by the general job's card data sweep, and the
// batches one pass may run.
if (!defined('PG_CARD_DATA_SWEEP_ROWS')) {
    define('PG_CARD_DATA_SWEEP_ROWS', 200);
}

if (!defined('PG_CARD_DATA_SWEEP_BATCHES')) {
    define('PG_CARD_DATA_SWEEP_BATCHES', 10);
}

/**
 * Splits a card's single Expiration field ("MM/YY" or "MM/YYYY") into its
 * month and year, each trimmed. A value without a slash, or with an empty
 * side, gives '' for the missing part instead of reading an array key that
 * is not there, so the caller refuses it as not valid without a PHP warning.
 *
 * @param string|null $expiration The posted Expiration value
 * @return string[] array(month, year)
 */
function pg_card_expiration_split($expiration): array
{
    $parts = explode('/', (string) $expiration);

    return array(trim($parts[0]), isset($parts[1]) ? trim($parts[1]) : '');
}

/**
 * Whether an order row still holds card data that clearing would change: a
 * card number that is not masked yet, or any stored security code (a masked
 * one included: the code is never kept, not even its length).
 *
 * @param string|null $card_number              orders.card_number
 * @param string|null $card_verification_number orders.card_verification_number
 * @return bool
 */
function pg_card_data_needs_clearing($card_number, $card_verification_number): bool
{
    $card_number = (string) $card_number;

    return (($card_number !== '') && (mb_substr($card_number, 0, 1) !== '*'))
        || ((string) $card_verification_number !== '');
}

/**
 * The card number an order keeps once its card data is cleared: the last four
 * digits behind asterisks, or '' when the stored value cannot be read (no key,
 * no openssl, a wrong key, a legacy mcrypt value).
 *
 * @param string|null $stored orders.card_number as stored: masked, plain digits or encrypted
 * @param string|null $key    encryption key; null reads ENCRYPTION_KEY when encryption is available
 * @return string
 */
function pg_card_number_cleared($stored, $key = null): string
{
    $stored = (string) $stored;

    if (($stored === '') || (mb_substr($stored, 0, 1) === '*')) {
        return $stored;
    }

    if (ctype_digit($stored)) {
        return protect_credit_card_number($stored);
    }

    if ($key === null) {
        $key = credit_card_encryption_is_available() ? (string) ENCRYPTION_KEY : '';
    }

    if (((string) $key === '') || !function_exists('openssl_decrypt')) {
        return '';
    }

    $number = (string) decrypt_credit_card_number($stored, (string) $key);

    return ctype_digit($number) ? protect_credit_card_number($number) : '';
}

/**
 * The card number a checkout writes on its order. With a payment gateway the
 * card is the gateway's to charge: the last four digits, whether or not
 * anything was charged. Without one, staff charge the card by hand: the
 * number sealed, cleared once the order is processed
 * (pg_order_card_data_clear()), never in clear.
 *
 * @param string|null $card_number the digits typed; '' or null for none
 * @param bool        $gateway     a payment gateway is chosen, or took the payment
 * @return string
 */
function pg_card_number_kept($card_number, $gateway): string
{
    $card_number = (string) $card_number;

    if ($card_number === '') {
        return '';
    }

    if ($gateway) {
        return protect_credit_card_number($card_number);
    }

    return credit_card_encryption_is_available() ? (string) encrypt_credit_card_number($card_number, ENCRYPTION_KEY) : '';
}

/**
 * Clear an order's card data: the number masked to its last four digits, the
 * security code emptied. Used once the order is processed (exported, cancelled,
 * or the panel's Remove Card Data).
 *
 * @param int $order_id
 * @return bool true when the row changed
 */
function pg_order_card_data_clear($order_id): bool
{
    $order_id = (int) $order_id;

    $row = db_item("SELECT card_number, card_verification_number FROM orders WHERE id = '" . $order_id . "'");

    if (!is_array($row) || !pg_card_data_needs_clearing($row['card_number'], $row['card_verification_number'])) {
        return false;
    }

    $audit_before = function_exists('pg_audit_fetch') ? pg_audit_fetch('orders', $order_id) : null;

    db("UPDATE orders
        SET
            card_number = '" . e(pg_card_number_cleared($row['card_number'])) . "',
            card_verification_number = ''
        WHERE id = '" . $order_id . "'");

    if (function_exists('pg_audit_record')) {
        pg_audit_record('update', 'orders', $order_id, $audit_before);
    }

    return true;
}

/**
 * The orders the card data sweep clears: any stored security code, and the
 * card number of an order that has left complete (exported or cancelled,
 * whichever path moved it there).
 *
 * @return string SQL condition on orders
 */
function pg_order_card_data_sweep_where(): string
{
    return "(card_verification_number <> '')
        OR (
            (status NOT IN ('incomplete', 'complete'))
            AND (card_number <> '')
            AND (card_number NOT LIKE '*%')
        )";
}

/**
 * The general job's card data sweep, at most once an hour (a tick between
 * passes reads one small file under data/temp). The export and Remove Card
 * Data clear at once; this catches every other path that processes an order
 * (status edits in the list, the external API, Workspace, ShipWorks). It runs
 * with the shop switched off too: its last orders are processed after that.
 *
 * @return int orders cleared
 */
function pg_order_card_data_sweep(): int
{
    $path = PG_FUNCTIONS_DIR . '/data/temp/card_data_swept.txt';
    $last = is_file($path) ? (int) @file_get_contents($path) : 0;
    $now = time();

    if (($now - $last) < 3600) {
        return 0;
    }

    @file_put_contents($path, (string) $now, LOCK_EX);

    $cleared = 0;

    for ($batch = 0; $batch < PG_CARD_DATA_SWEEP_BATCHES; $batch++) {
        $ids = db_values("SELECT id FROM orders WHERE " . pg_order_card_data_sweep_where() . " ORDER BY id LIMIT " . PG_CARD_DATA_SWEEP_ROWS);

        foreach ($ids as $id) {
            if (pg_order_card_data_clear($id)) {
                $cleared++;
            }
        }

        if (count($ids) < PG_CARD_DATA_SWEEP_ROWS) {
            break;
        }
    }

    return $cleared;
}


/**
 * The zones of an address that every product allows, in the address's own
 * order, so the zone charged does not follow the order a product's zones
 * were stored in. Pure.
 *
 * @param array $destination_zones get_valid_zones_for_destination()
 * @param array $product_zones     one list of zone ids for each cart line
 * @return array zone ids; none without a line
 */
function pg_shipping_zones_shared(array $destination_zones, array $product_zones)
{
    if (!$product_zones) {
        return array();
    }

    foreach ($product_zones as $zones) {
        $destination_zones = array_intersect($destination_zones, $zones);
    }

    return array_values($destination_zones);
}

/**
 * The question of pg_product_shipping_zone_ids(), in one place:
 * pg_product_shipping_zones_keep() answers it ahead. Pure.
 */
function pg_product_shipping_zones_sql($product_id)
{
    return "SELECT zone_id FROM products_zones_xref WHERE product_id = '" . (int) $product_id . "'";
}

/**
 * The shipping zones a product may go to.
 *
 * @param int $product_id
 * @return array zone ids
 */
function pg_product_shipping_zone_ids($product_id)
{
    return db_values(pg_product_shipping_zones_sql($product_id));
}

/**
 * Reads the shipping zones of several products in one query, so that
 * pg_product_shipping_zone_ids() asks nothing for them while the page is
 * drawn (pg_db_keeping()). Outside it nothing is read.
 *
 * @param array $product_ids
 */
function pg_product_shipping_zones_keep($product_ids)
{
    if (!pg_db_is_keeping()) {
        return;
    }

    $zones = array();

    foreach ($product_ids as $product_id) {
        if (((int) $product_id > 0) && (pg_db_kept_answer('db_values', pg_product_shipping_zones_sql($product_id)) === null)) {
            $zones[(int) $product_id] = array();
        }
    }

    if (count($zones) < 2) {
        return;
    }

    foreach (db_items("SELECT product_id, zone_id FROM products_zones_xref WHERE product_id IN (" . implode(',', array_keys($zones)) . ")") as $row) {
        $zones[(int) $row['product_id']][] = $row['zone_id'];
    }

    foreach ($zones as $product_id => $zone_ids) {
        pg_db_keep('db_values', pg_product_shipping_zones_sql($product_id), $zone_ids);
    }
}


/**
 * The shipping zones a recipient's cart lines may be sent by to an address,
 * the first one being the one that is charged
 * (pg_shipping_zones_shared()).
 *
 * @param int|string $ship_to_id
 * @param string     $country_code
 * @param string     $state_code
 * @return int[] zone ids
 */
function get_valid_zones($ship_to_id, $country_code, $state_code)
{
    // get all products in cart for this ship to
    $query = "SELECT product_id

             FROM order_items

             WHERE order_id = ? AND ship_to_id = ?" . pg_order_item_active_sql();
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $ship_to_id)) or output_error(lang('Query failed.'));
    $order_items = array();
    // add all items in cart to array
    while ($row = mysqli_fetch_assoc($result)) {
        $order_items[] = $row['product_id'];
    }
    // get all allowed zones for each order item, read once for all of them
    $zones_for_order_items = pg_db_keeping(function () use ($order_items) {
        pg_product_shipping_zones_keep($order_items);

        return array_map('pg_product_shipping_zone_ids', $order_items);
    });

    return pg_shipping_zones_shared(get_valid_zones_for_destination($country_code, $state_code), $zones_for_order_items);
}
/**
 * The shipping zones an address falls in, in the order they apply
 * (pg_zone_address_zones()): a zone that names the state, else a zone that
 * covers the whole country.
 *
 * @param string $country_code
 * @param string $state_code
 * @return int[] zone ids
 */
function get_valid_zones_for_destination($country_code, $state_code)
{
    return pg_zone_address_zone_ids('shipping', $country_code, $state_code);
}
/**
 * Whether a product may be shipped to an address: one of the product's
 * shipping zones is among the address's zones
 * (get_valid_zones_for_destination()), so a zone that names the state, or
 * one that covers the whole country, lets it go (owner, poll 29).
 *
 * @param int    $product_id
 * @param string $country_code
 * @param string $state_code
 * @return bool
 */
function validate_product_for_destination($product_id, $country_code, $state_code)
{
    $zones = array_map('intval', pg_product_shipping_zone_ids($product_id));

    if (!$zones) {
        return false;
    }

    return (bool) array_intersect($zones, get_valid_zones_for_destination($country_code, $state_code));
}

/**
 * validate_product_for_destination() of the lines a page draws for one
 * recipient: the products' zones and the address's are read once for all.
 *
 * @param array  $product_ids
 * @param string $country_code
 * @param string $state_code
 * @return array product id => bool
 */
function pg_products_for_destination($product_ids, $country_code, $state_code)
{
    $product_ids = array_unique(array_map('intval', $product_ids));

    return pg_db_keeping(function () use ($product_ids, $country_code, $state_code) {
        pg_product_shipping_zones_keep($product_ids);
        $may_go = array();

        foreach ($product_ids as $product_id) {
            $may_go[$product_id] = validate_product_for_destination($product_id, $country_code, $state_code);
        }

        return $may_go;
    });
}

// The condition that keeps a query to the lines that are in the cart. A line
// the shopper saved for later (order_items.saved_for_later, cart_action.php)
// stays on the order but is not listed, totalled, taxed, counted towards an
// offer, a shipping rate, a stock or a reservation check, or charged.
// Appended to a WHERE clause; $table is the name or alias order_items has in
// the query. Empty while the column does not exist yet (2026.1.28).
function pg_order_item_active_sql($table = 'order_items')
{
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $table) !== 1) {
        $table = 'order_items';
    }
    if (!pg_schema_has('order_items', 'saved_for_later')) {
        return '';
    }
    return " AND (" . $table . ".saved_for_later = 0)";
}

// The condition that keeps a query of ship_tos to the recipients something is
// sent to. One whose every line is saved for later stays on the order for the
// line's return, but is asked for no address or shipping method and holds up
// no checkout. Appended to a WHERE clause; empty while the column does not
// exist yet, as pg_order_item_active_sql().
function pg_ship_to_active_sql()
{
    $active = pg_order_item_active_sql('active_items');

    if ($active === '') {
        return '';
    }

    return " AND EXISTS (SELECT 1 FROM order_items AS active_items WHERE (active_items.ship_to_id = ship_tos.id)" . $active . ")";
}

// Whether a line coming back from "saved for later" joins the line the cart
// already holds of the same product, as a second add does. A line with
// answers of its own (a product form, its own or a set's part's, gift card
// recipients, a payment schedule) and an offer's gift stay lines of their own. Pure.
function pg_cart_restore_joins($line)
{
    foreach (array('added_by_offer', 'form', 'part_form', 'gift_card', 'recurring') as $own) {
        if ((int) ($line[$own] ?? 0) !== 0) {
            return false;
        }
    }

    return true;
}

/**
 * The units a cart needs once a saved line is back in it: both lists added up
 * by product. Pure.
 *
 * @param array $cart  product id => array('quantity', 'total') (pg_stock_pickup_cart_needs())
 * @param array $saved the saved line's own (pg_stock_pickup_line_needs())
 * @return array
 */
function pg_cart_restore_needs(array $cart, array $saved)
{
    foreach ($saved as $product_id => $need) {
        if (isset($cart[$product_id])) {
            $cart[$product_id]['quantity'] += $need['quantity'];
        } else {
            $cart[$product_id] = $need;
        }
    }

    return $cart;
}

/**
 * Whether a location covers the cart with a saved line back in it, as a
 * function of the location id: pg_stock_pickup_cart_covers(), which reads the
 * lines in the cart alone, with the saved line's units added.
 *
 * @param array $line the saved line: order_id, product_id, quantity,
 *                    inventory, backorder, inventory_quantity
 * @return callable function (int $location_id): bool
 */
function pg_cart_restore_covers(array $line)
{
    if (pg_bundles_ready() && pg_bundle_ids_among(array($line['product_id']))) {
        $line['components'] = pg_bundle_items((int) $line['product_id']);
    }

    $order_id = (int) $line['order_id'];
    $needs = pg_cart_restore_needs(pg_stock_pickup_cart_needs($order_id), pg_stock_pickup_line_needs(array($line)));
    $rows_by_product = array();

    foreach (array_keys($needs) as $product_id) {
        $rows_by_product[$product_id] = pg_stock_rows($product_id);
    }

    return function ($location_id) use ($needs, $rows_by_product, $order_id) {
        return pg_stock_pickup_covers($needs, $rows_by_product, (int) $location_id, pg_stock_default_location(),
            pg_stock_hold_held_for(array_keys($needs), (int) $location_id, $order_id));
    };
}

/**
 * The location the cart check will count at once a saved line is back
 * (pg_stock_pickup_cart_location()). A recipient whose every line is saved is
 * not sent anything yet, so that function finds no shipping method left to
 * choose; the line's return makes it a recipient again, and an open pickup
 * place may cover the cart then.
 *
 * @param int      $order_id
 * @param int      $ship_to_id the saved line's recipient, 0 for none
 * @param callable $covers     pg_cart_restore_covers()
 * @return int 0 without locations
 */
function pg_cart_restore_location($order_id, $ship_to_id, $covers)
{
    $order_id = (int) $order_id;
    $location_id = pg_stock_pickup_cart_location($order_id, $covers);

    if (($location_id <= 0) || ((int) $ship_to_id <= 0) || $covers($location_id)
        || ((int) db_value("SELECT stock_location_id FROM orders WHERE id = '" . $order_id . "'") > 0)) {
        return $location_id;
    }

    // The rule of pg_stock_pickup_method_open(): no recipient names a method
    // that exists, and none is complete.
    $chosen = (int) db_value(
        "SELECT COUNT(*)
        FROM ship_tos
        LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
        WHERE (ship_tos.order_id = '" . $order_id . "') AND ((shipping_methods.id IS NOT NULL) OR (ship_tos.complete = '1'))");

    return ($chosen === 0) ? pg_stock_pickup_pick_place($location_id, pg_stock_pickup_open_places(), $covers) : $location_id;
}

// The name of a saved line's product when the stock left beside the lines in
// the cart cannot cover it, '' when the line can come back. Counted where the
// cart check counts, so a line only a pickup place holds comes back. A ticket
// saved without its date (pg_event_ticket_only()) stays saved too.
function pg_cart_restore_unavailable($order_item_id)
{
    $line = db_item("SELECT order_items.order_id, order_items.ship_to_id, order_items.product_id, order_items.product_name, order_items.quantity, order_items.calendar_event_id,
            products.id AS found, products.short_description, products.enabled,
            products.inventory, products.inventory_quantity, products.backorder, products.minimum_quantity
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.id = '" . (int) $order_item_id . "') AND (order_items.saved_for_later = 1)");

    if (!$line) {
        return '';
    }

    $name = trim((string) $line['short_description']);
    if ($name === '') {
        $name = trim((string) $line['product_name']);
    }
    if ($name === '') {
        $name = lang('an item');
    }

    if (!$line['found'] || ((int) $line['enabled'] !== 1)) {
        return $name;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');

    if (((int) $line['calendar_event_id'] === 0) && pg_event_ticket_only(array($line['product_id']))) {
        return $name;
    }

    if (((int) $line['inventory'] !== 1) || ((int) $line['backorder'] === 1)) {
        return '';
    }

    $location_id = 0;

    if (pg_stock_has_locations()) {
        $covers = pg_cart_restore_covers($line);
        $location_id = pg_cart_restore_location($line['order_id'], $line['ship_to_id'], $covers);

        if (($location_id > 0) && $covers($location_id)) {
            return '';
        }
    }

    $at_location = pg_bundle_quantity_at($line['product_id'], $location_id)
        ?? pg_stock_quantity_at($line['product_id'], $location_id, $line['inventory_quantity']);
    $stock = (int) (($at_location !== null) ? $at_location : $line['inventory_quantity']);
    $in_cart = (int) db_value("SELECT COALESCE(SUM(quantity), 0) FROM order_items
        WHERE (order_id = '" . (int) $line['order_id'] . "') AND (product_id = '" . (int) $line['product_id'] . "')" . pg_order_item_active_sql());
    $left = pg_cart_line_stock_allowance($line['quantity'], $stock - $in_cart, $stock - $in_cart, ($in_cart > 0) ? 1 : $line['minimum_quantity']);

    return $left['remove'] ? $name : '';
}

// Brings a saved line back into the cart. When the cart holds the same
// product for the same recipient (and event date), its quantity, or a
// donation's amount, is added to that line: as a line beside it the product's
// maximum quantity, checked line by line, was passed.
function pg_cart_restore_line($order_item_id)
{
    $order_item_id = (int) $order_item_id;
    $line = db_item("SELECT order_items.*, products.form, products.gift_card, products.recurring, products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.id = '" . $order_item_id . "') AND (order_items.saved_for_later = 1)");

    if (!$line) {
        return;
    }

    $into = 0;

    if (pg_bundles_ready()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
        list($joins, $where) = pg_bundle_part_asks_sql();
        $line['part_form'] = db_value("SELECT COUNT(*) FROM product_bundle_items " . $joins . " WHERE (product_bundle_items.bundle_id = '" . (int) $line['product_id'] . "') AND " . $where);
    }

    if (pg_cart_restore_joins($line)) {
        $into = (int) db_value("SELECT id FROM order_items
            WHERE
                (order_id = '" . (int) $line['order_id'] . "')
                AND (id != '" . $order_item_id . "')
                AND (product_id = '" . (int) $line['product_id'] . "')
                AND (ship_to_id = '" . (int) $line['ship_to_id'] . "')
                AND (calendar_event_id = '" . (int) $line['calendar_event_id'] . "')
                AND (recurrence_number = '" . (int) $line['recurrence_number'] . "')
                AND (added_by_offer = '0')" . pg_order_item_active_sql() . "
            ORDER BY id LIMIT 1");
    }

    if ($into > 0) {
        if ($line['selection_type'] == 'donation') {
            db_q("UPDATE order_items SET price = price + ? WHERE id = ?", array((int) $line['price'], $into));
        } else {
            db_q("UPDATE order_items SET quantity = quantity + ? WHERE id = ?", array((int) $line['quantity'], $into));
        }

        remove_order_item($order_item_id);
        return;
    }

    db_q("UPDATE order_items SET saved_for_later = 0, saved_at = NULL WHERE id = ?", array($order_item_id));
}

// Takes the saved-for-later lines off an order that has just been placed,
// with their gift card and product form rows. They were not charged, and the
// shopper cannot reach them once the order has left the session, so the
// placed order holds what was bought: receipts, print-outs, the API, reorders
// and reviews read its lines without knowing about the flag. A recipient that
// held nothing else was charged nothing and is sent nothing: it goes too, or
// the order would wait for a parcel to it. The others, and the shipping, stay
// as they were charged.
function pg_order_drop_saved_lines($order_id)
{
    $order_id = (int) $order_id;
    if (($order_id <= 0) || !pg_schema_has('order_items', 'saved_for_later')) {
        return;
    }
    $ids = array_map('intval', (array) db_values("SELECT id FROM order_items WHERE (order_id = '" . $order_id . "') AND (saved_for_later = 1)"));
    if (!$ids) {
        return;
    }
    $list = implode(', ', $ids);
    $ship_to_ids = array_filter(array_map('intval', (array) db_values("SELECT DISTINCT ship_to_id FROM order_items WHERE id IN (" . $list . ")")));
    db("DELETE FROM order_item_gift_cards WHERE order_item_id IN (" . $list . ")");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    pg_pfu_remove_line_files($ids);
    db("DELETE FROM form_data WHERE (order_item_id IN (" . $list . ")) AND (order_item_id != '0')");
    db("DELETE FROM order_items WHERE id IN (" . $list . ")");
    pg_tax_parts_lines_left($ids);

    foreach ($ship_to_ids as $ship_to_id) {
        $empty = db_value("SELECT id FROM ship_tos
            WHERE (id = '" . $ship_to_id . "') AND (order_id = '" . $order_id . "') AND (shipping_cost = 0)
                AND NOT EXISTS (SELECT 1 FROM order_items WHERE order_items.ship_to_id = ship_tos.id)");

        if ($empty) {
            db("DELETE FROM form_data WHERE (ship_to_id = '" . $ship_to_id . "') AND (ship_to_id != '0')");
            db("DELETE FROM ship_tos WHERE id = '" . $ship_to_id . "'");
        }
    }
}

function get_order_subtotal()
{
    // The guest view (pg_offer_guest_view()) has an empty cart.
    if (pg_offer_guest_view()) {
        return 0;
    }
    $query = "SELECT price, quantity FROM order_items WHERE order_id = ?" . pg_order_item_active_sql();
    $order_subtotal = 0;
    foreach (db_q_rows($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) as $row) {
        $order_subtotal += $row['price'] * $row['quantity'];
    }
    return $order_subtotal;
}

// Whether a cart line is charged when the order is placed: every line but a
// recurring one that starts after $today, and every recurring line on the
// ClearCommerce gateway, which charges recurring payments itself; the test
// submit_order() puts its lines through. A recurring line gets its start date
// written when the order is submitted (express_order.php, shopping_cart.php);
// until then ('0000-00-00' or empty) it starts the product's $start_days after
// today, the date it will be given.
function pg_order_line_charged_today($recurring, $start_date, $start_days, $today, $clearcommerce)
{
    if (!$recurring) {
        return true;
    }
    if ($clearcommerce) {
        return false;
    }
    $start_date = (string) $start_date;
    if (($start_date === '') || ($start_date === '0000-00-00')) {
        $start_date = date('Y-m-d', strtotime($today . ' +' . max(0, (int) $start_days) . ' days'));
    }
    return ($start_date <= (string) $today);
}

// The part of the order discount that today's charge takes off, in minor
// units. The cart works the discount out over every line (get_order_subtotal()),
// but a recurring line that starts later, or any recurring line on the
// ClearCommerce gateway, is not charged today; $subtotal is what is, less the
// donations. The discount is never more than that subtotal and never below zero, so the
// order total does not drop below its tax and shipping.
function pg_order_charged_discount($discount, $subtotal)
{
    $discount = max(0, (int) round((float) $discount));
    $subtotal = (int) round((float) $subtotal);
    if ($discount > $subtotal) {
        $discount = max(0, $subtotal);
    }
    return $discount;
}
// Create function that is responsible for removing order items from an order
// if product no longer exists or is disabled and also updating order item prices.
function update_order_item_prices()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');
    // The order follows the visitor's market; its lines are priced in it.
    pg_market_cart_sync();
    // get all order items for this order
    $query = "SELECT

                order_items.id as id,

                order_items.offer_id,

                order_items.price,

                " . (pg_schema_has('order_items', 'saved_for_later') ? 'order_items.saved_for_later' : '0') . " AS saved,

                order_items.product_name,

                order_items.ship_to_id,

                products.name AS current_name,

                products.short_description,

                products.shippable,

                products.id as product_id,

                products.enabled AS product_enabled,

                products.price as product_price,

                products.selection_type as product_selection_type

             FROM order_items

             LEFT JOIN products ON order_items.product_id = products.id

             WHERE order_items.order_id = ?";
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
    $order_items = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $order_items[] = $row;
    }
    // The signed-in member's agreed prices (pg_erp_member_prices()): an item
    // no offer has touched costs that member their price, not the list price.
    $member_prices = pg_erp_member_prices();
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    // Where the prices hold their tax, a line whose buyer pays none is
    // charged the price without the shop's rate for it.
    $untaxed_before = pg_cart_untaxed_lines($order_id);
    $untaxed = array();

    foreach (pg_cart_tax_rule_follow($order_id) ? pg_cart_untaxed_rates($order_id) : array() as $untaxed_id => $untaxed_rate) {
        $untaxed[$untaxed_id] = array('rate' => $untaxed_rate, 'typed' => null);
    }

    pg_cart_untaxed_lines($order_id, $untaxed);
    $comparable = pg_cart_priced_as($order_id)
        && !pg_cart_payment_waits($_SESSION['ecommerce'] ?? null, $_SERVER['REQUEST_METHOD'] ?? '', pg_payment_is_return_mode($_GET['mode'] ?? ''));
    // loop through all order items
    foreach ($order_items as $key => $value) {
        // If the product of the order item can still be sold, or the line is
        // saved for later and may come back with its product, then continue
        // to determine if price needs to be updated.
        if (!pg_cart_line_gone($order_items[$key]['product_id'], $order_items[$key]['product_enabled'], $order_items[$key]['saved'])) {
            // The order names the product by the item code it has when it is
            // placed: the packing slip, the shipping export and the ERP read it.
            if ((string) $order_items[$key]['product_name'] !== (string) $order_items[$key]['current_name']) {
                db_q("UPDATE order_items SET product_name = ? WHERE id = ?", array((string) $order_items[$key]['current_name'], (string) $order_items[$key]['id']));
            }
            // A product that started to ship after it was added needs a
            // recipient, or the order is placed with no address and no shipping.
            if (pg_cart_line_needs_recipient(ECOMMERCE_SHIPPING == true, $order_items[$key]['shippable'], $order_items[$key]['ship_to_id'])) {
                pg_cart_line_give_recipient($order_items[$key]['id']);
            }
            // if order item was not modified by a special offer and order item is not a donation, update order item price
            if (($order_items[$key]['offer_id'] == 0) && ($order_items[$key]['product_selection_type'] != 'donation')) {
                // A member's agreed price is in base and spent at the
                // cart's rate; a list price is converted as the market rounds.
                $agreed = isset($member_prices[(int) $order_items[$key]['product_id']]);
                $price = $agreed
                    ? pg_market_cart_amount($member_prices[(int) $order_items[$key]['product_id']]['price'])
                    : pg_market_cart_price($order_items[$key]['product_price'], $order_items[$key]['product_id']);
                $list_price = $agreed ? pg_market_cart_price($order_items[$key]['product_price'], $order_items[$key]['product_id']) : $price;
                $typed_price = (int) $price;
                $price = pg_cart_line_price($order_items[$key]['id'], $price);
                $list_price = pg_cart_line_price($order_items[$key]['id'], $list_price);

                if (isset($untaxed[(int) $order_items[$key]['id']])) {
                    $untaxed[(int) $order_items[$key]['id']]['typed'] = $typed_price;
                }

                $price_was = pg_cart_line_price_was($order_items[$key]['price'], $untaxed_before[(int) $order_items[$key]['id']] ?? null, $typed_price, $price);
                // A price the shop changed is told on the next cart or
                // checkout page, before the shopper pays it.
                if (pg_cart_line_price_moved(array('product_price' => $list_price, 'price' => $price_was) + $order_items[$key], $price, $agreed, $comparable)) {
                    pg_cart_price_change_keep($order_id, $order_items[$key]['id'], $order_items[$key], $order_items[$key]['price'], $price);
                }
                if ((string) $order_items[$key]['price'] !== (string) $price) {
                    db_q("UPDATE order_items SET price = ? WHERE id = ?", array((string) $price, (string) $order_items[$key]['id'])) or output_error(lang('Query failed.'));
                }
            }
            // Otherwise a product was not found for order item (an admin recently deleted product),
            // or product of a line in the cart is now disabled, so remove order item.
        } else {
            pg_cart_gone_line_keep((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $order_items[$key]);
            remove_order_item($order_items[$key]['id']);
        }
    }

    pg_cart_untaxed_lines($order_id, $untaxed);
    // A product that stopped shipping after it was added needs no address and
    // no shipping. After the prices: a rate can depend on the subtotal.
    pg_cart_take_unshipped_lines((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
}
/**
 * The rate that applies to one product once the address has said tax is due.
 *
 * The tax zone answers WHETHER a sale is taxed; this answers HOW MUCH. A
 * destination-based sales tax has one rate for the whole basket and products
 * carry no rate of their own, which is the case NULL covers - the zone's rate
 * stands. A value-added tax puts the rate on the article instead, so a product
 * that names one wins over the zone.
 *
 * NULL and 0.000 are different answers: no opinion, versus zero-rated.
 *
 * @param  string|float|null $product_rate products.tax_rate
 * @param  float             $zone_rate    the rate resolved from the address
 * @return float
 */
/**
 * A product's stock or price changed. Tell whoever is selling it elsewhere.
 *
 * One line at every place that writes those two columns, and the reason it is a
 * function rather than the call itself is that the callers must not have to
 * know whether this installation has a marketplace at all. On a shop with no
 * accounts this is one indexed read that finds nothing.
 *
 * Deliberately only a queue write. The marketplace is not called here: this
 * runs inside checkout, inside a barcode scan, inside a bulk edit of four
 * hundred products, and none of those may wait on somebody else's server. The
 * accounting integration in this tree does exactly that and it is why an order
 * can take eleven seconds to save.
 *
 * @param int $product_id
 * @param int $priority 1 sends on the next pass, 5 is ordinary
 */
function pg_marketplace_product_changed($product_id, $priority = 5)
{
    $product_id = (int) $product_id;

    if (!$product_id or !defined('DB_CONNECTED')) {
        return 0;
    }

    // Every stock and price writer ends here, so the bundles that hold the
    // product follow it (includes/fn/bundles.php).
    pg_bundle_refresh_for($product_id);

    $connectors = PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php';

    if (!is_file($connectors)) {
        return 0;
    }

    require_once($connectors);

    // The sets a marketplace's order can take may be others while the
    // bundle's own figure, the most any place gives, stayed as it was.
    foreach ((pg_bundles_ready() && (pg_stock_web_asked('channel') !== null)) ? pg_bundle_ids_containing($product_id) : array() as $bundle_id) {
        mp_enqueue($bundle_id, 'stock_price', $priority);
    }

    return mp_enqueue($product_id, 'stock_price', $priority);
}

/**
 * Queues many products for the marketplaces at once, for a writer that
 * refreshes the bundles itself (the product import's pg_bundle_refresh_all()):
 * pg_marketplace_product_changed() without its per-product bundle refresh.
 *
 * @param array $product_ids
 * @return int queue rows written
 */
function pg_marketplace_products_changed($product_ids)
{
    $ids = array();

    foreach ((array) $product_ids as $product_id) {
        if (is_scalar($product_id) && ((int) $product_id > 0)) {
            $ids[(int) $product_id] = true;
        }
    }

    if (!$ids or !defined('DB_CONNECTED')) {
        return 0;
    }

    $connectors = PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php';

    if (!is_file($connectors)) {
        return 0;
    }

    require_once($connectors);

    $written = 0;

    foreach (array_keys($ids) as $product_id) {
        $written += (int) mp_enqueue($product_id, 'stock_price', 5);
    }

    return $written;
}


/**
 * The shop's low-stock threshold, 0 when it has none: how many units left
 * make a product low that has no minimum of its own, and what the cart's
 * "Last N left" goes by for every product.
 *
 * ECOMMERCE_LOW_STOCK_THRESHOLD in data/config.php wins where it is set; else
 * the box in Site Settings (config_text ecommerce_low_stock_threshold).
 *
 * @return int
 */
function pg_product_stock_threshold()
{
    $fixed = pg_product_stock_threshold_fixed() ? ECOMMERCE_LOW_STOCK_THRESHOLD : null;

    return pg_product_stock_threshold_pick($fixed, (($fixed === null) && function_exists('pg_config_text')) ? pg_config_text('ecommerce_low_stock_threshold') : '');
}


/**
 * Whether data/config.php sets the threshold, so that the box in Site
 * Settings only shows it.
 *
 * @return bool
 */
function pg_product_stock_threshold_fixed()
{
    return defined('ECOMMERCE_LOW_STOCK_THRESHOLD');
}


/**
 * The threshold out of the two places it can be set in. Pure.
 *
 * @param mixed  $fixed  config.php's value, null where it sets none
 * @param string $stored the box's value, '' for none
 * @return int
 */
function pg_product_stock_threshold_pick($fixed, $stored)
{
    return max(0, (int) (($fixed === null) ? $stored : $fixed));
}


/**
 * Whether a product's own minimum (erp_stock_minimums) counts: only while the
 * ERP is on, and once its table is there.
 *
 * @return bool
 */
function pg_product_stock_minimums_on()
{
    return defined('ERP_ENABLED') && ERP_ENABLED && pg_schema_has('erp_stock_minimums');
}


/**
 * Whether any product has a minimum that counts, asked once a request: a shop
 * without one keeps the plain condition of its threshold.
 *
 * @return bool
 */
function pg_product_stock_minimums_used()
{
    static $used = null;

    if ($used === null) {
        $used = pg_product_stock_minimums_on() && (db_value("SELECT product_id FROM erp_stock_minimums WHERE min_quantity > 0 LIMIT 1") != '');
    }

    return $used;
}


/**
 * A product's own minimum as a column of a query over products, 0 for none.
 *
 * @param bool|null $on null asks pg_product_stock_minimums_on()
 * @return string
 */
function pg_product_stock_minimum_sql($on = null)
{
    if (!(($on === null) ? pg_product_stock_minimums_on() : $on)) {
        return '0';
    }

    // What was typed on a set is the need of its parts, never its own.
    $set = pg_product_stock_set_minimums_used() ? "IF(products.bundle = '1', 0, " : '';

    return $set . "COALESCE((SELECT own_minimum.min_quantity FROM erp_stock_minimums AS own_minimum WHERE own_minimum.product_id = products.id), 0)" . (($set !== '') ? ')' : '');
}


/**
 * Whether a set on sale has a minimum: only then is a part asked what the
 * sets need of it, and every other shop keeps its plain queries.
 *
 * @param bool $again read again, after minimums were saved in this request
 * @return bool
 */
function pg_product_stock_set_minimums_used($again = false)
{
    static $used = null;

    if (($used === null) || $again) {
        $used = pg_product_stock_minimums_on() && pg_bundles_ready() && (db_value("SELECT set_minimum.product_id
            FROM erp_stock_minimums AS set_minimum
            INNER JOIN products AS minimum_set ON minimum_set.id = set_minimum.product_id AND minimum_set.bundle = '1' AND minimum_set.enabled = '1'" . pg_catalog_bin_live_sql('minimum_set') . "
            WHERE set_minimum.min_quantity > 0 LIMIT 1") != '');
    }

    return $used;
}


/**
 * How many units the sets that hold a product need of it, as a column: a
 * set's stock is what its parts allow, so a set at its minimum of M that
 * holds N of a part needs M x N of it on the shelf. The largest need of the
 * sets counts, not their sum: every set's stock, and the part sold alone,
 * reads the same units. Only sets on sale and out of the Recycle Bin ask.
 *
 * @param string    $table the products table or its alias in the query
 * @param bool|null $used  null asks pg_product_stock_set_minimums_used()
 * @return string
 */
function pg_product_stock_set_minimum_sql($table = 'products', $used = null)
{
    if (!(($used === null) ? pg_product_stock_set_minimums_used() : $used)) {
        return '0';
    }

    return "COALESCE((SELECT MAX(set_minimum.min_quantity * minimum_part.quantity)
        FROM product_bundle_items AS minimum_part
        INNER JOIN products AS minimum_set ON minimum_set.id = minimum_part.bundle_id AND minimum_set.bundle = '1' AND minimum_set.enabled = '1'" . pg_catalog_bin_live_sql('minimum_set') . "
        INNER JOIN erp_stock_minimums AS set_minimum ON set_minimum.product_id = minimum_part.bundle_id
        WHERE minimum_part.product_id = " . $table . ".id), 0)";
}


/**
 * The minimum a product is held to: the larger of its own, which counts while
 * it is on sale, and what the sets that hold it need, which counts while they
 * are, as a part switched off is still sold inside them. A set has none: its
 * minimum is its parts' need. Pure.
 *
 * @param array $product min_quantity, set_minimum, bundle and enabled; each
 *                       may be absent (none, none, no set, on sale)
 * @return int 0 for none
 */
function pg_product_stock_need($product)
{
    if ((string) ($product['bundle'] ?? '0') === '1') {
        return 0;
    }

    $own = ((string) ($product['enabled'] ?? '1') === '1') ? (int) ($product['min_quantity'] ?? 0) : 0;

    return max(0, $own, (int) ($product['set_minimum'] ?? 0));
}


/**
 * Whether a product is low in stock: the one answer of the panel and of the
 * ERP's Low badge. On sale and tracked, a product with a minimum of its own is
 * low at or under it, whatever the threshold says; one without a minimum is
 * low from the shop's threshold down to one unit, unless it is sold on
 * backorder. pg_product_low_stock_where() is its SQL twin and changes with
 * it. What a shopper reads goes by the threshold alone, not by this. Pure.
 *
 * @param array $product   inventory_quantity; min_quantity, set_minimum and
 *                         bundle (pg_product_stock_need()), backorder, and
 *                         enabled and inventory, which count as on when absent
 * @param int   $threshold pg_product_stock_threshold(), 0 for none
 * @return bool
 */
function pg_product_stock_low($product, $threshold)
{
    if ((string) ($product['inventory'] ?? '1') !== '1') {
        return false;
    }

    $quantity = (int) $product['inventory_quantity'];
    $minimum = pg_product_stock_need($product);

    if ($minimum > 0) {
        return $quantity <= $minimum;
    }

    if ((string) ($product['enabled'] ?? '1') !== '1') {
        return false;
    }

    return ((string) ($product['backorder'] ?? '0') !== '1') && ($quantity >= 1) && ($quantity <= (int) $threshold);
}


/**
 * pg_product_stock_low() as a condition over products, or '' when neither a
 * threshold nor a minimum is in use. Pure.
 *
 * @param int  $threshold pg_product_stock_threshold(), 0 for none
 * @param bool $minimums  pg_product_stock_minimums_used()
 * @param bool $sets      pg_product_stock_set_minimums_used()
 * @return string SQL over products, or ''
 */
function pg_product_low_stock_where($threshold, $minimums = false, $sets = false)
{
    $threshold = (int) $threshold;
    $base = "products.enabled = '1' AND products.inventory = '1'";
    $under = ($threshold > 0) ? "products.backorder != '1' AND products.inventory_quantity BETWEEN 1 AND " . $threshold : '';

    if (!$minimums) {
        return ($under !== '') ? '(' . $base . ' AND ' . $under . ')' : '';
    }

    $own = "EXISTS (SELECT 1 FROM erp_stock_minimums AS low_minimum WHERE low_minimum.product_id = products.id"
        . " AND low_minimum.min_quantity > 0 AND low_minimum.min_quantity >= products.inventory_quantity)";

    if ($sets) {
        // The need is worked out once a product, so it is compared, not joined.
        $need = pg_product_stock_set_minimum_sql('products', true);
        $any = "EXISTS (SELECT 1 FROM erp_stock_minimums AS any_minimum WHERE any_minimum.product_id = products.id AND any_minimum.min_quantity > 0)";

        return "(products.inventory = '1' AND (GREATEST(products.inventory_quantity, 1) <= " . $need
            . " OR (products.enabled = '1' AND ((products.bundle = '0' AND " . $own . ')'
            . (($under !== '') ? ' OR (' . $under . " AND NOT (products.bundle = '0' AND " . $any . ') AND ' . $need . ' = 0)' : '') . '))))';
    }

    if ($under === '') {
        return '(' . $base . ' AND ' . $own . ')';
    }

    return '(' . $base . ' AND (' . $own . ' OR (' . $under
        . " AND NOT EXISTS (SELECT 1 FROM erp_stock_minimums AS any_minimum WHERE any_minimum.product_id = products.id AND any_minimum.min_quantity > 0))))";
}


/**
 * This site's condition of a product low in stock, or '' when nothing can
 * be: what the dashboards count and the products list's "Running low" shows.
 *
 * @return string SQL over products, or ''
 */
function pg_product_low_stock_site_where()
{
    return pg_product_low_stock_where(pg_product_stock_threshold(), pg_product_stock_minimums_used(), pg_product_stock_set_minimums_used());
}


/**
 * The line a stock write is held against for stock.low: the product's own
 * minimum, else the shop's threshold; 0 for none. A product off sale is never
 * low by its minimum. Pure.
 *
 * @param int  $minimum   the product's own minimum, 0 for none
 * @param int  $threshold pg_product_stock_threshold(), 0 for none
 * @param bool $on_sale   products.enabled
 * @param int  $for_sets  pg_product_stock_set_minimum_sql()'s value
 * @return int
 */
function pg_product_stock_low_line($minimum, $threshold, $on_sale = true, $for_sets = 0)
{
    if ((int) $for_sets > 0) {
        return max((int) $for_sets, $on_sale ? (int) $minimum : 0);
    }

    if ((int) $minimum > 0) {
        return $on_sale ? (int) $minimum : 0;
    }

    return max(0, (int) $threshold);
}


/**
 * pg_product_stock_low_line() of a stored product, for a writer that has not
 * read its minimum. Reads nothing while no minimum counts.
 *
 * @param int $product_id
 * @return int
 */
function pg_product_stock_low_line_of($product_id)
{
    $row = pg_product_stock_minimums_on()
        ? db_item("SELECT enabled, " . pg_product_stock_minimum_sql(true) . " AS min_quantity, " . pg_product_stock_set_minimum_sql() . " AS set_minimum FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1")
        : null;

    return pg_product_stock_low_line($row ? $row['min_quantity'] : 0, pg_product_stock_threshold(), $row ? ((string) $row['enabled'] === '1') : true, $row ? $row['set_minimum'] : 0);
}


/**
 * Whether a stock write crossed the low-stock line: the stock left is at or
 * under it and the stock before was above it, or there was no level before
 * (tracking switched on by this write). One rule for every writer, so a
 * product is announced low once, whichever writer moved it. Pure.
 *
 * @param int      $threshold the low-stock line, 0 for none
 * @param int|null $before    stock before the write; null when it was not tracked
 * @param int      $after     stock left after the write
 * @return bool
 */
function pg_product_stock_low_crossed($threshold, $before, $after)
{
    $threshold = (int) $threshold;

    if (($threshold <= 0) || ((int) $after > $threshold)) {
        return false;
    }

    return ($before === null) || ((int) $before > $threshold);
}


/**
 * What one change of a product's stock announces: the events, in order, with
 * their payloads. Pure, so the writers and the tests read the same rule.
 *
 * inventory.changed goes out on every write of a tracked product, with the
 * same keys the stock API's own writer sends, plus the writer's name as
 * source. stock.low goes out once, on the crossing: a product sitting at two
 * with a threshold of five would otherwise raise it on every sale, and a
 * reorder notice that arrives four times a day stops being read. A product
 * that did not track stock before this write ($before null) had no level to
 * be above the line, so a count at or under it is a crossing - the stock API
 * and the Workspace switch tracking on with a count the same way.
 *
 * A product that does not track stock after the write announces nothing: a
 * gift card sold without a stock limit has no level to report and no low to
 * cross.
 *
 * @param int      $product_id
 * @param string   $name       products.name, carried by stock.low
 * @param bool     $tracked    products.inventory after the write
 * @param int|null $before     stock before the write; null when it was not tracked
 * @param int      $after      stock left after the write
 * @param int      $threshold  the low-stock line, 0 for none (pg_product_stock_low_line())
 * @param string   $source     the writer: checkout, local_sale, panel, barcode, bulk_edit
 * @param array|null $location id, name, quantity (left there) when the site keeps
 *                             stock per location; adds location_id, location_name
 *                             and location_quantity to both payloads
 * @return array   list of array(event name, payload)
 */
function pg_product_stock_events($product_id, $name, $tracked, $before, $after, $threshold, $source, $location = null)
{
    $product_id = (int) $product_id;
    $after = (int) $after;
    $threshold = (int) $threshold;

    if (($product_id <= 0) || !$tracked) {
        return array();
    }

    $events = array(
        array('inventory.changed', array(
            'product_id'   => $product_id,
            'quantity'     => $after,
            'out_of_stock' => ($after <= 0),
            'source'       => (string) $source,
        ) + pg_stock_event_location_fields($location)),
    );

    if (pg_product_stock_low_crossed($threshold, $before, $after)) {
        $events[] = array('stock.low', array(
            'product_id' => $product_id,
            'name'       => (string) $name,
            'quantity'   => $after,
            'threshold'  => $threshold,
        ) + pg_stock_event_location_fields($location));
    }

    return $events;
}


/**
 * Whether a save that may have touched a product's stock moved it, and what
 * to hand pg_product_stock_changed(): array($before, $after), or null when
 * there is nothing to announce. For the screens that write the whole row
 * (the product screen, the bulk edit) and cannot tell from the form alone.
 *
 * Tracking switched on with a count is a change from no level ($before
 * null), as the stock API's set and the Workspace treat it. Tracking
 * switched off is not a stock change: there is no level left to report. The
 * same count written again is nothing.
 *
 * @param bool       $was_tracked  products.inventory before the write
 * @param int|string $was_quantity products.inventory_quantity before the write
 * @param bool       $tracked      products.inventory after the write
 * @param int|string $quantity     products.inventory_quantity after the write
 * @return array|null array(before or null, after), or null for no change
 */
function pg_product_stock_delta($was_tracked, $was_quantity, $tracked, $quantity)
{
    if (!$tracked) {
        return null;
    }

    $after = (int) $quantity;

    if (!$was_tracked) {
        return array(null, $after);
    }

    if ((int) $was_quantity === $after) {
        return null;
    }

    return array((int) $was_quantity, $after);
}


/**
 * The products.out_of_stock assignment for a write that sets a stock count,
 * for an UPDATE's SET list: tracked with nothing left is out of stock, any
 * other row is not (the rule of pg_pb_apply_stock_flag()).
 *
 * out_of_stock_timestamp is the "out of stock since" column, so it is
 * stamped only on the way in: a row that was flagged already keeps the day
 * it ran out.
 *
 * @param bool       $tracked     products.inventory after the write
 * @param int|string $quantity    products.inventory_quantity after the write
 * @param bool|string $was_flagged products.out_of_stock before the write
 * @return string the assignment(s), without a trailing comma
 */
function pg_product_out_of_stock_sql($tracked, $quantity, $was_flagged)
{
    if (!$tracked || ((int) $quantity > 0)) {
        return "out_of_stock = '0'";
    }

    if (($was_flagged === true) || ((string) $was_flagged === '1')) {
        return "out_of_stock = '1'";
    }

    return "out_of_stock = '1', out_of_stock_timestamp = UNIX_TIMESTAMP()";
}


/**
 * A product's stock was written somewhere on the site: the checkout, a local
 * sale, the product screen and its list, a barcode scan, the bulk edit, the
 * file manager's catalogue (quick edit and bulk edit). One
 * call after the write does everything a stock change owes the outside:
 *
 *   - products.timestamp moves, so GET /products?updated_since= lists the
 *     product; a sale that left it alone was invisible to a system that
 *     syncs that way, which kept selling the old stock.
 *   - inventory.changed, and stock.low on the crossing, are announced the way
 *     the stock API's own writer announces them (pg_product_stock_events()).
 *   - the marketplace queue is told (pg_marketplace_product_changed()).
 *
 * The stock API, the Workspace and the ERP keep their own writers: each
 * stamps and announces inside its own statement already.
 *
 * A panel write, a barcode scan, a bulk edit or a count that raised the stock
 * is goods that came in: the orders that already wait take their units first
 * (pg_stock_give_waiting()), and what is left is announced and returned.
 *
 * Called once per product, after the row is written. $before is the stock as
 * the caller read it before its write, or null when the product did not
 * track stock until now. $after is what the write left; null reads it back
 * from the row, which a caller whose UPDATE did the arithmetic (the checkout's
 * decrement) cannot know otherwise. The stock left is returned, so a loop
 * that meets the same product twice (two recipients of one order) carries it
 * on as the next row's $before instead of the value read before the loop.
 *
 * Queued and recorded, never sent: a checkout must not wait on anybody's
 * server. Silent on a product that is not there.
 *
 * @param int      $product_id
 * @param int|null $before  stock before the write; null when it was not tracked
 * @param int|null $after   stock left after the write; null reads the row
 * @param string   $source  the writer: checkout, local_sale, panel, barcode, bulk_edit, bundle
 * @param array|null $location id, name, quantity (left there): the location the
 *                   write changed, carried by inventory.changed and stock.low
 * @return int|null the stock left, null when the product is not there
 */
function pg_product_stock_changed($product_id, $before, $after, $source, $location = null)
{
    $product_id = (int) $product_id;

    if (($product_id <= 0) || !defined('DB_CONNECTED')) {
        return null;
    }

    db("UPDATE products SET timestamp = UNIX_TIMESTAMP() WHERE id = '" . $product_id . "' LIMIT 1");

    if (in_array((string) $source, array('panel', 'barcode', 'bulk_edit', 'count'), true) && ($before !== null)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

        if (pg_stock_give_waiting($product_id, $before) > 0) {
            $after = null;

            if (is_array($location) && !empty($location['id'])) {
                $location['quantity'] = (int) (pg_stock_rows($product_id)[(int) $location['id']] ?? 0);
            }
        }
    }

    $row = db_item("SELECT name, enabled, inventory, inventory_quantity, " . pg_product_stock_minimum_sql() . " AS min_quantity, " . pg_product_stock_set_minimum_sql() . " AS set_minimum FROM products WHERE id = '" . $product_id . "' LIMIT 1");

    if (!$row) {
        return null;
    }

    if ($after === null) {
        $after = (int) $row['inventory_quantity'];
    }

    $events = pg_product_stock_events(
        $product_id,
        $row['name'],
        ((string) $row['inventory'] === '1'),
        ($before === null) ? null : (int) $before,
        $after,
        pg_product_stock_low_line($row['min_quantity'], pg_product_stock_threshold(), (string) $row['enabled'] === '1', $row['set_minimum']),
        $source,
        $location);

    if (function_exists('pg_announce')) {
        foreach ($events as $event) {
            pg_announce($event[0], $event[1]);
        }
    }

    // The product ran out or came back, or a location did while others kept
    // the total up: the stored pages say the other.
    if (((($before !== null) && (((int) $before <= 0) !== ((int) $after <= 0)))
        || (pg_stock_web_place_flips($before, $after, $location) && (pg_stock_web_asked('public') !== null))) && function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    pg_marketplace_product_changed($product_id);

    return (int) $after;
}


/**
 * The statements that put a catalogue row in the Recycle Bin.
 *
 * The catalogue's bin is a flag, not a move: the row is switched off and marked
 * recycled, what 'enabled' was is kept in recycled_enabled so that restoring
 * puts it back as it was, and recycle_bin holds the record the bin lists, the
 * countdown reads and the daily purge works from. Nothing else is touched -
 * images, groups, attributes, prices, barcodes, form fields and short links
 * stay where they are - so restoring is the flag going back and nothing has to
 * be rebuilt.
 *
 * Built apart from the queries that run them so that every screen and the API
 * write the same three, and so the unit tests can read them.
 *
 * "AND recycled = '0'" keeps a row that is already in the bin from being binned
 * again: the second pass would copy 'enabled', which binning forced to 0, over
 * the kept value, and the row would come back out of the bin unpublished. The
 * record is replaced rather than added to, so one row never has two.
 *
 * @param string $item_type 'product' or 'product_group'
 * @param int    $item_id   the row the bin record is for
 * @param array  $row_ids   the rows flagged with it: the product itself, or a group and the groups under it
 * @param int    $parent_id recycle_bin.original_parent_id
 * @param int    $user_id
 * @return array the statements in the order they run; empty when there is nothing to bin
 */
function pg_catalog_bin_statements($item_type, $item_id, $row_ids, $parent_id, $user_id)
{
    $item_type = ($item_type === 'product_group') ? 'product_group' : 'product';
    $table = ($item_type === 'product_group') ? 'product_groups' : 'products';
    $item_id = (int) $item_id;

    $ids = array();

    foreach ((array) $row_ids as $row_id) {
        $row_id = (int) $row_id;

        if ($row_id > 0) {
            $ids[$row_id] = $row_id;
        }
    }

    if (($item_id <= 0) || (count($ids) == 0)) {
        return array();
    }

    return array(
        "UPDATE " . $table . "
        SET recycled = '1', recycled_enabled = enabled, enabled = '0'
        WHERE (id IN (" . implode(',', $ids) . ")) AND (recycled = '0')",

        "DELETE FROM recycle_bin WHERE (item_type = '" . $item_type . "') AND (item_id = '" . $item_id . "')",

        "INSERT INTO recycle_bin (item_type, item_id, original_parent_id, deleted_at, deleted_by)
        VALUES ('" . $item_type . "', '" . $item_id . "', '" . (int) $parent_id . "', UNIX_TIMESTAMP(), '" . (int) $user_id . "')");
}

/**
 * Whether deleting a product or a product group sends it to the Recycle Bin.
 *
 * The catalogue's bin columns arrive with an upgrade; before it a deleted
 * product is simply gone, and the screens fall back to the permanent delete
 * rather than pretend otherwise. The Catalog Manager decides it, so the answer
 * is asked of the Catalog Manager.
 *
 * @return bool
 */
function pg_catalog_bin_ready()
{
    if (!function_exists('pg_catalog_recycle_ready')) {
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    }

    return (pg_catalog_recycle_ready() == true);
}

/**
 * The WHERE fragment that leaves catalogue rows in the Recycle Bin out of a
 * picker, a search or a count.
 *
 * A row in the bin is one the operator deleted; offering it again next to the
 * live ones, marked only as switched off, lets it be chosen for an order line,
 * an offer or a group as if nothing had happened. The Catalog Manager's own
 * filter, so every screen reads the bin the same way; empty before the upgrade
 * that adds the bin, so the same queries run either way.
 *
 * $keep_id is the row a form already points at, or the rows of a multiple
 * select. It stays in the list even from the bin: a <select> that no longer
 * has the stored value falls back to its first option, and the next save would
 * quietly point the setting somewhere else, or nowhere, while the row waits to
 * be restored.
 *
 * @param string    $table   'products' or 'product_groups', or the alias the query gives it
 * @param int|array $keep_id the row (or rows) to keep whatever their state, or 0
 * @return string " AND (<table>.recycled = '0')", or ''
 */
function pg_catalog_bin_live_sql($table, $keep_id = 0)
{
    if (pg_catalog_bin_ready() == false) {
        return '';
    }

    $keep_ids = pg_catalog_keep_ids($keep_id);

    if (count($keep_ids) > 0) {
        return " AND ((" . $table . ".recycled = '0') OR (" . $table . ".id IN (" . implode(',', $keep_ids) . ")))";
    }

    return pg_catalog_live_filter($table);
}

/**
 * The whole, positive ids in what a form says it points at.
 *
 * A stored setting is a number or a string of one, a multiple select posts a
 * list, and a hand-made request can post anything, a nested list included;
 * only what reads as an id is kept, once.
 *
 * @param mixed $value
 * @return int[]
 */
function pg_catalog_keep_ids($value)
{
    $ids = array();

    foreach ((array) $value as $id) {
        if (is_scalar($id) && ((int) $id > 0)) {
            $ids[(int) $id] = (int) $id;
        }
    }

    return array_values($ids);
}

/**
 * Hangs every group of a picker on the nearest group the picker lists.
 *
 * get_product_group_options() walks the tree from the top, so a group whose
 * parent is not on its list is never reached. With the bin left out that is
 * the binned group a setting already points at (kept so the setting is not
 * lost) when the group above it went to the bin with it, and a group restored
 * on its own while the one above it is still in the bin. Each is moved up past
 * the binned groups over it, to where it would sit if they were simply not
 * there. Only binned groups are skipped: a group left off for another reason
 * (switched off, on a list of live groups only) still hides what is under it.
 *
 * @param array $rows   the picker's groups, each with 'id' and 'parent_id'
 * @param array $binned the groups in the bin, keyed by id, each with 'parent_id'
 * @return array $rows, with parent_id moved up where it pointed into the bin
 */
function pg_catalog_group_rows_past_bin($rows, $binned)
{
    $listed = array();

    foreach ($rows as $row) {
        $listed[(int) $row['id']] = true;
    }

    foreach ($rows as $key => $row) {
        $parent_id = (int) $row['parent_id'];

        // Guarded against a parent_id loop, which a hand-edited database can
        // produce; the row is then left where it was.
        $guard = count($binned);

        while (($parent_id > 0) && (isset($listed[$parent_id]) == false) && isset($binned[$parent_id]) && ($guard-- > 0)) {
            $parent_id = (int) $binned[$parent_id]['parent_id'];
        }

        if (($guard >= 0) && ($parent_id !== (int) $row['parent_id'])) {
            $rows[$key]['parent_id'] = $parent_id;
        }
    }

    return $rows;
}

/**
 * Whether a product is in the Recycle Bin.
 *
 * @param int $product_id
 * @return bool
 */
function pg_catalog_product_binned($product_id)
{
    if (pg_catalog_bin_ready() == false) {
        return false;
    }

    return ((int) db_value("SELECT recycled FROM products WHERE id = '" . (int) $product_id . "'") === 1);
}

/**
 * Whether a product group is in the Recycle Bin, deleted itself or with a
 * group above it.
 *
 * @param int $group_id
 * @return bool
 */
function pg_catalog_group_binned($group_id)
{
    if (pg_catalog_bin_ready() == false) {
        return false;
    }

    return ((int) db_value("SELECT recycled FROM product_groups WHERE id = '" . (int) $group_id . "'") === 1);
}

/**
 * Move one product to the Recycle Bin, the way the Catalog Manager's Delete does.
 *
 * product.deleted goes out with recycled: true, as it does when the API bins a
 * product: the product leaves every listing, and an integration that only
 * learned of it through a listing would otherwise never hear that it went. The
 * marketplace queue is told for the same reason - the product is switched off.
 *
 * The caller has asked pg_catalog_bin_ready() first and writes its own activity
 * line, because every screen words it its own way.
 *
 * @param int $product_id
 * @param int $user_id
 * @param int $parent_id the variant set the product went into the bin with, or 0
 * @return string|false the product's name, or false when there was nothing to bin
 */
function pg_catalog_bin_product($product_id, $user_id, $parent_id = 0)
{
    $product_id = (int) $product_id;

    $product = db_item("SELECT id, name, recycled FROM products WHERE id = '" . $product_id . "'");

    // Already in the bin: binning it again would only restart its countdown.
    if ((is_array($product) == false) || ((int) $product['recycled'] === 1)) {
        return false;
    }

    // A component of a bundle stays in the shop until it is taken out of
    // the bundle (includes/fn/bundles.php).
    if (pg_bundle_is_component($product_id)) {
        return false;
    }

    foreach (pg_catalog_bin_statements('product', $product_id, array($product_id), $parent_id, $user_id) as $statement) {
        db($statement);
    }

    pg_announce('product.deleted', array(
        'id'       => $product_id,
        'name'     => (string) $product['name'],
        'recycled' => true));

    pg_marketplace_product_changed($product_id);

    return (string) $product['name'];
}

/**
 * Move a product group, and every group under it, to the Recycle Bin.
 *
 * The same move the Catalog Manager makes: the whole subtree is flagged, the
 * way a folder goes with everything inside it, and one record is written for
 * the group that was deleted - restoring it brings the subtree back. The
 * products in it are not binned; they stay on sale in whatever other groups
 * list them, and keep their link to this one for when it comes back.
 *
 * @param int $group_id
 * @param int $user_id
 * @return string|false the group's name, or false when there was nothing to bin
 *                      (no such group, the root, or already in the bin)
 */
function pg_catalog_bin_group($group_id, $user_id)
{
    $group_id = (int) $group_id;

    if (pg_catalog_bin_ready() == false) {
        return false;
    }

    $group = db_item("SELECT id, name, parent_id, recycled FROM product_groups WHERE id = '" . $group_id . "'");

    // The root is the catalogue itself; edit_product_group.php and the
    // Catalog Manager refuse to delete it too.
    if ((is_array($group) == false) || ((int) $group['parent_id'] === 0) || ((int) $group['recycled'] === 1)) {
        return false;
    }

    foreach (pg_catalog_bin_statements('product_group', $group_id, pg_catalog_subtree_ids($group_id), $group['parent_id'], $user_id) as $statement) {
        db($statement);
    }

    return (string) $group['name'];
}

/**
 * Runs one statement of a shared catalogue writer. The external API passes
 * 'api' => true in $opts: its own helpers (includes/api/db.php) answer a
 * failed query with the JSON 500 its contract promises, where db() prints
 * output_error()'s HTML page into the response.
 *
 * @param string $sql
 * @param string $answer 'exec' (a write), 'insert' (a write answered with the
 *                       new row's id), 'value' (one scalar or null), 'row'
 *                       (one row, or null) or 'rows' (a list of rows)
 * @param array  $opts   api: run through the external API's helpers
 * @return mixed
 */
function pg_catalog_query($sql, $answer, $opts = array())
{
    $api = !empty($opts['api']) && function_exists('api_query');

    if ($answer === 'rows') {
        return $api ? api_rows($sql) : (array) db_items($sql);
    }

    if ($answer === 'value') {
        return $api ? api_value($sql) : db_value($sql);
    }

    if ($answer === 'row') {
        $row = $api ? api_row($sql) : db_item($sql);

        return is_array($row) ? $row : null;
    }

    $result = $api ? api_exec($sql) : db($sql);

    if ($answer === 'insert') {
        return $api ? api_insert_id() : (int) mysqli_insert_id(db::$con);
    }

    return $result;
}

/**
 * Scores a product's or a product group's meta half now, rather than leaving
 * it to the list screens or the nightly job: a client or a person who reads
 * the record back next sees the score the write produced. A site whose SEO
 * upgrade has not run is left alone.
 *
 * @param string $type 'product' or 'product_group'
 * @param int    $id
 */
function pg_catalog_seo_rescore($type, $id)
{
    // The engine lives in the root seo.php, which only its screens, jobs and
    // writers load.
    if (!function_exists('pg_seo_schema_ready') && file_exists(PG_FUNCTIONS_DIR . '/seo.php')) {
        require_once(PG_FUNCTIONS_DIR . '/seo.php');
    }

    if (function_exists('pg_seo_schema_ready') && pg_seo_schema_ready()) {
        pg_seo_recalculate($type, array((int) $id));
    }
}

/**
 * The id of the top of the catalogue, where a group with no parent named is
 * filed (the catalogue screen files one there too); 0 on an empty catalogue.
 *
 * @param array $opts as pg_catalog_query()
 * @return int
 */
function pg_catalog_group_top_id($opts = array())
{
    return (int) pg_catalog_query("SELECT id FROM product_groups WHERE parent_id = '0' ORDER BY id ASC LIMIT 1", 'value', $opts);
}

/**
 * The parent a new group is filed under: the one named, else the top of the
 * catalogue ($top_id asked only then). A parent of 0 would make the group a
 * second root, which the Catalog Manager, the storefront, search and feeds
 * never reach; on an empty catalogue the top is 0 and the new group becomes
 * the root.
 *
 * @param mixed    $parent_id as posted or sent (0, '', null: none named)
 * @param callable $top_id    answers the top of the catalogue's id
 * @return int
 */
function pg_catalog_group_parent_id($parent_id, $top_id)
{
    $parent_id = (int) $parent_id;

    return ($parent_id > 0) ? $parent_id : (int) $top_id();
}

/**
 * The INSERT of a new browse group: variant selection on, no images, details
 * or code. Built apart from the writer so the unit tests can hold it to the
 * row POST /product-groups and the Workspace wrote before they shared it.
 *
 * @param array  $data         as pg_catalog_group_create(), full_description already prepared
 * @param int    $user_id      who the row is stamped with
 * @param int    $parent_id    resolved
 * @param string $address_name from prepare_catalog_item_address_name()
 * @return string
 */
function pg_catalog_group_insert_sql($data, $user_id, $parent_id, $address_name)
{
    $text = function ($key) use ($data) {
        return e((string) ($data[$key] ?? ''));
    };

    return "INSERT INTO product_groups (name, enabled, parent_id, short_description, full_description, details, code,
            keywords, image_name, display_type, address_name, title, meta_description, meta_keywords, attributes, user, timestamp)
        VALUES (
            '" . $text('name') . "',
            '" . (!empty($data['enabled']) ? '1' : '0') . "',
            '" . (int) $parent_id . "',
            '" . $text('short_description') . "',
            '" . $text('full_description') . "',
            '', '',
            '" . $text('keywords') . "',
            '',
            'browse',
            '" . e((string) $address_name) . "',
            '" . $text('title') . "',
            '" . $text('meta_description') . "',
            '" . $text('meta_keywords') . "',
            '1',
            '" . (int) $user_id . "',
            UNIX_TIMESTAMP())";
}

/**
 * One product filed in a group, first in its order.
 *
 * @param int $group_id
 * @param int $product_id
 * @return string
 */
function pg_catalog_group_xref_sql($group_id, $product_id)
{
    return "INSERT INTO products_groups_xref (product, product_group, sort_order)
        VALUES ('" . (int) $product_id . "', '" . (int) $group_id . "', '0')";
}

/**
 * What a new group is written with, settled before anything is written: the
 * user it is stamped with, its parent (none named: the top of the catalogue),
 * the text its address is made from (the short description, else the name),
 * the rich text prepared as the editor prepares it, and its products as ids.
 * Nothing here reads the database but $top_id, so the unit tests hold the
 * writer's rules here.
 *
 * @param array       $data   as pg_catalog_group_create()
 * @param array|int   $user   as pg_catalog_group_create()
 * @param callable    $top_id answers the top of the catalogue's id; asked only
 *                            when no parent is named
 * @param string|null $path   the site path the editor's addresses start with;
 *                            null: PATH
 * @return array data (name a string, full_description prepared), user_id,
 *               parent_id, address_source, product_ids
 */
function pg_catalog_group_create_input($data, $user, $top_id, $path = null)
{
    $data['name'] = (string) ($data['name'] ?? '');
    $data['full_description'] = prepare_rich_text_editor_content_for_input((string) ($data['full_description'] ?? ''), $path);

    $short = (string) ($data['short_description'] ?? '');
    return array(
        'data'           => $data,
        'user_id'        => is_array($user) ? (int) ($user['id'] ?? 0) : (int) $user,
        'parent_id'      => pg_catalog_group_parent_id($data['parent_id'] ?? 0, $top_id),
        'address_source' => ($short !== '') ? $short : $data['name'],
        'product_ids'    => array_map('intval', array_values((array) ($data['product_ids'] ?? array()))),
    );
}

/**
 * Writes the row of a new group, then files each of its products under the
 * new id, every statement through $run, which runs one statement as
 * pg_catalog_query() does (the writer hands it one bound to its $opts).
 *
 * @param array    $input   from pg_catalog_group_create_input()
 * @param string   $address from prepare_catalog_item_address_name()
 * @param callable $run     function ($sql, $answer), $answer 'insert' or 'exec'
 * @return int the new group's id; 0 when the row was not written
 */
function pg_catalog_group_write($input, $address, $run)
{
    $id = (int) $run(pg_catalog_group_insert_sql($input['data'], $input['user_id'], $input['parent_id'], $address), 'insert');

    if ($id <= 0) {
        return 0;
    }

    foreach ($input['product_ids'] as $product_id) {
        $run(pg_catalog_group_xref_sql($id, $product_id), 'exec');
    }

    return $id;
}

/**
 * A new product group, the one writer of POST /product-groups
 * (api_product_groups_create()) and a Workspace create
 * (ws_change_write_product_group()). add_product_group.php and the variant
 * set builder (pg_pb_create_group()) keep their own code.
 *
 * The caller has checked everything first (the name free, the parent and the
 * products there); this writes the row with an address made from the short
 * description or the name and the rich text prepared as the editor prepares
 * it, files the products, rebuilds the keyword clouds of the search results
 * pages that gather the group, scores it for SEO and announces
 * product_group.created once. The Site Log line is the caller's, in its own
 * words.
 *
 * @param array     $data name (as given, the caller trims), enabled, parent_id
 *                        (0: the top of the catalogue), short_description,
 *                        full_description, keywords, title, meta_description,
 *                        meta_keywords, product_ids
 * @param array|int $user the person or the key's owner (an array with id) or a user id
 * @param array     $opts api: run the statements through the external API's
 *                        helpers (pg_catalog_query())
 * @return int the new group's id; 0 when the row was not written
 */
function pg_catalog_group_create($data, $user, $opts = array())
{
    $run = function ($sql, $answer) use ($opts) {
        return pg_catalog_query($sql, $answer, $opts);
    };

    $input = pg_catalog_group_create_input($data, $user, function () use ($opts) {
        return pg_catalog_group_top_id($opts);
    });

    $id = pg_catalog_group_write($input, prepare_catalog_item_address_name($input['address_source']), $run);

    if ($id <= 0) {
        return 0;
    }

    pg_catalog_group_clouds($id, false, $opts);

    pg_catalog_seo_rescore('product_group', $id);

    pg_announce('product_group.created', array('id' => $id, 'name' => $input['data']['name']));

    return $id;
}

/**
 * Is this a whole, non-negative amount of minor units a price column holds?
 *
 * @param mixed $value
 * @return bool
 */
function pg_catalog_variant_set_minor_units($value)
{
    return is_int($value) && ($value >= 0) && ($value <= 2147483647);
}

/**
 * What would stop a variant set from being written, checked before anything
 * is: the product screen's group mode and POST /product-groups/variant-sets
 * meet the same refusals. Needs no database but for the attributes that tell
 * no variants apart (pg_product_attribute_several_axis_refusal()); the API
 * adds its own checks against the rows (names taken, parent, options) before
 * it writes.
 *
 * @param array $data see pg_catalog_variant_set_create()
 * @return array list of array('field' => ..., 'message' => ...); empty when
 *               the set can be written
 */
function pg_catalog_variant_set_check($data)
{
    $errors = array();

    if (pg_catalog_variant_set_name($data) === '') {
        $errors[] = array('field' => 'name', 'message' => lang(array('string' => '{var:1} is required', 'vars' => array('name'))));
    }

    if (isset($data['price_base']) && !pg_catalog_variant_set_minor_units($data['price_base'])) {
        $errors[] = array('field' => 'price', 'message' => lang('A price is a whole number of minor units, from 0 to 2147483647.'));
    }

    $variants = (isset($data['variants']) && is_array($data['variants'])) ? $data['variants'] : array();

    if (count($variants) < 2) {
        $errors[] = array('field' => 'variants', 'message' => lang('A variant set needs at least two variants.'));
    }

    foreach ($variants as $variant) {

        if (!is_array($variant) || !isset($variant['name']) || (trim((string) $variant['name']) === '')) {
            $errors[] = array('field' => 'variants', 'message' => lang('Every variant needs a product ID / SKU.'));
            break;
        }

        if (!array_key_exists('price', $variant) || !pg_catalog_variant_set_minor_units($variant['price'])) {
            $errors[] = array('field' => 'variants', 'message' => lang('A price is a whole number of minor units, from 0 to 2147483647.'));
            break;
        }
    }

    $refusal = pg_product_attribute_several_axis_refusal(pg_catalog_variant_set_attribute_ids($data));

    if ($refusal !== '') {
        $errors[] = array('field' => 'variants', 'message' => $refusal);
    }

    // What the rules give a row is a price too: a factor or a percentage can
    // take a base the column holds past its top, which the session (not
    // strict) would store as 2147483647 without a word.
    if (!$errors && !empty($data['price_rules'])) {

        $base = isset($data['price_base']) ? $data['price_base'] : 0;

        foreach ($variants as $variant) {

            $priced = pg_catalog_variant_set_priced($variant, $base, $data['price_rules']);

            if ($priced['too_large']) {
                $errors[] = array('field' => 'variants', 'message' => lang(array('string' => 'The price rules give {var:1} a price that is too large.', 'vars' => array(trim((string) $variant['name'])))));
                break;
            }
        }
    }

    return $errors;
}

/**
 * The attributes a variant set is written with: the ones its group lists
 * and the ones its rows name. Pure.
 *
 * @param array $data see pg_catalog_variant_set_create()
 * @return int[]
 */
function pg_catalog_variant_set_attribute_ids($data)
{
    $ids = array();

    foreach ((isset($data['attribute_meta']) && is_array($data['attribute_meta'])) ? $data['attribute_meta'] : array() as $meta) {
        $ids[] = (is_array($meta) && isset($meta['id'])) ? (int) $meta['id'] : 0;
    }

    foreach ((isset($data['variants']) && is_array($data['variants'])) ? $data['variants'] : array() as $variant) {
        foreach ((is_array($variant) && isset($variant['attributes']) && is_array($variant['attributes'])) ? $variant['attributes'] : array() as $pair) {
            $ids[] = (is_array($pair) && isset($pair['attribute_id'])) ? (int) $pair['attribute_id'] : 0;
        }
    }

    return array_values(array_unique(array_filter($ids)));
}

/**
 * The group's name: the short description, else the name (the screen's
 * Product ID / SKU field).
 *
 * @param array $data
 * @return string
 */
function pg_catalog_variant_set_name($data)
{
    $short = isset($data['short_description']) ? trim((string) $data['short_description']) : '';

    return ($short !== '') ? $short : (isset($data['name']) ? trim((string) $data['name']) : '');
}

/**
 * One variant's price in minor units: what the set's rules give it from the
 * base (pg_variant_price_compute()), unless its price was typed over them or
 * the set has no rules, when the row's own price stays.
 *
 * @param array      $variant    a row, price in minor units
 * @param int        $base_cents
 * @param array|null $rules      canonical rules
 * @return int
 */
function pg_catalog_variant_set_price($variant, $base_cents, $rules)
{
    $priced = pg_catalog_variant_set_priced($variant, $base_cents, $rules);

    return $priced['cents'];
}

/**
 * One variant's price as pg_variant_price_compute() reports it: the row's
 * own price when it was typed over the rules or the set has none.
 *
 * @param array      $variant    a row, price in minor units
 * @param int        $base_cents
 * @param array|null $rules      canonical rules
 * @return array 'cents' => int, 'clamped' => bool, 'too_large' => bool (the
 *               rules went past PG_PRODUCT_PRICE_MAX; 'cents' must not be
 *               written then)
 */
function pg_catalog_variant_set_priced($variant, $base_cents, $rules)
{
    if (!$rules || !empty($variant['price_manual'])) {
        return array('cents' => $variant['price'], 'clamped' => FALSE, 'too_large' => FALSE);
    }

    $selection = array();

    foreach ((isset($variant['attributes']) ? (array) $variant['attributes'] : array()) as $pair) {
        $selection[(int) $pair['attribute_id']] = (int) $pair['option_id'];
    }

    return pg_variant_price_compute($base_cents, $rules, $selection, pg_shop_money_step());
}

/**
 * The product row and links one variant of a set is written with, built
 * without a query.
 *
 * @param array      $data      see pg_catalog_variant_set_create()
 * @param array      $variant   one row of $data['variants']
 * @param int        $group_id  the set's group
 * @param array|null $ai_posted the texts an accepted "Write with AI" draft
 *                              filled in (pg_ai_fields_posted()), NULL for none
 * @return array 'product' => columns, 'relations' => for pg_pb_create_product()
 */
function pg_catalog_variant_set_product($data, $variant, $group_id, $ai_posted)
{
    $common = isset($data['common']) ? $data['common'] : array();

    $product = $common;

    $product['name']               = $variant['name'];
    $product['short_description']  = $variant['short_description'];
    $product['price']              = pg_catalog_variant_set_price($variant, isset($data['price_base']) ? $data['price_base'] : 0, isset($data['price_rules']) ? $data['price_rules'] : null);
    $product['full_description']   = prepare_rich_text_editor_content_for_input(isset($data['full_description']) ? $data['full_description'] : '');
    $product['details']            = prepare_rich_text_editor_content_for_input(isset($data['details']) ? $data['details'] : '');
    $product['title']              = isset($data['title']) ? trim($data['title']) : '';
    $product['meta_description']   = isset($data['meta_description']) ? trim($data['meta_description']) : '';
    $product['inventory']          = $variant['inventory'];
    $product['inventory_quantity'] = $variant['inventory_quantity'];

    // The shared GTIN field is hidden while a set is built, so whatever it
    // holds is stale: the row wins, empty included.
    $product['gtin'] = $variant['gtin'];

    // A "was" price of the variant's own stands before the set's.
    if (isset($variant['compare_at_price'])) {
        $product['compare_at_price'] = $variant['compare_at_price'];
    }

    // So does what an import's variation says of its own: weight, sizes, tax,
    // shipping and back order.
    foreach (array('weight', 'length', 'width', 'height', 'taxable', 'tax_class', 'shippable', 'backorder') as $own) {
        if (isset($variant[$own])) {
            $product[$own] = $variant[$own];
        }
    }

    // Each variant has its own address (sitemap, feed, JSON-LD): short
    // description first, SKU otherwise. An empty one would make the whole set
    // share one blank address with [1], [2] appended.
    $product['address_name'] = ($variant['short_description'] !== '') ? $variant['short_description'] : $variant['name'];

    // Per-variant recurring overrides, only for columns the shared set
    // carries: those are the ones the store's gateway allows.
    if (!empty($variant['recurring'])) {
        foreach ($variant['recurring'] as $recurring_column => $recurring_value) {
            if (array_key_exists($recurring_column, $common)) {
                $product[$recurring_column] = $recurring_value;
            }
        }
    }

    if ($ai_posted !== null) {
        $product['ai_fields'] = pg_ai_fields_after_save(
            'product',
            pg_ai_fields_for_variant($ai_posted, isset($data['short_description']) ? $data['short_description'] : '', $product['short_description']),
            null,
            pg_ai_fields_values('product', $product));
    }

    // The set is the only group a variant joins: it reaches the catalogue
    // through its parent, and filing every variant in a category too would
    // list the same article once per variant there. A variant without images
    // of its own shows the set's.
    return array(
        'product'   => $product,
        'relations' => array(
            'images'     => !empty($variant['images']) ? $variant['images'] : (isset($data['images']) ? $data['images'] : array()),
            'image_alts' => $data['image_alts'] ?? array(),
            'group_ids'  => array((int) $group_id),
            'zone_ids'   => isset($data['zone_ids']) ? $data['zone_ids'] : array(),
            'attributes' => $variant['attributes'],
        ),
    );
}

/**
 * The parent a new product group is really opened under: the one asked for,
 * or the top of the catalogue when that one is gone or is in the Recycle Bin.
 * A live group under such a parent is in neither the catalogue tree nor the
 * bin. The measure is the group screens' (pg_product_group_form_parent_ok()),
 * asked over the parent's row as it is now: pg_catalog_group_map() is kept
 * for the request and does not hold a group made in it.
 *
 * @param int $parent_id 0 stays 0
 * @return array id; reason ('' for the parent asked for, else 'gone' or
 *               'binned') and binned_id as pg_catalog_restore_target() gives
 *               them; live and binned, the groups its sentence names
 */
function pg_catalog_open_parent($parent_id)
{
    $parent_id = (int) $parent_id;
    $open = array('id' => $parent_id, 'reason' => '', 'binned_id' => 0, 'live' => array(), 'binned' => array());

    if ($parent_id <= 0) {
        return $open;
    }

    // The bin's filter loads the Catalog Manager's functions, which the
    // measure walks the groups with.
    $live_sql = pg_catalog_bin_live_sql('product_groups');

    if (!function_exists('pg_product_group_form_parent_ok')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');
    }

    $row_sql = "SELECT id, name, parent_id FROM product_groups WHERE id = '";
    $parent = db_item($row_sql . $parent_id . "'" . $live_sql);
    $open['live'] = is_array($parent) ? array($parent_id => $parent) : array();

    if (pg_product_group_form_parent_ok($open['live'], 0, $parent_id, 0)) {
        return $open;
    }

    $top_id = pg_catalog_group_top_id();
    $top = db_item($row_sql . $top_id . "'" . $live_sql);

    // No live top to open it under: the parent asked for is kept, as a
    // restore keeps it.
    if (!is_array($top)) {
        return $open;
    }

    $binned = db_item($row_sql . $parent_id . "'");

    return array(
        'id'        => $top_id,
        'reason'    => is_array($binned) ? 'binned' : 'gone',
        'binned_id' => is_array($binned) ? $parent_id : 0,
        'live'      => array($top_id => $top),
        'binned'    => is_array($binned) ? array($parent_id => $binned) : array(),
    );
}

/**
 * A variant set: one 'select' product group (pg_pb_create_group()) and one
 * product per variant filed in it (pg_pb_create_product(), which starts each
 * price history), the rows' barcodes, then the price rules kept with the
 * group. The writer of the product screen's group mode
 * (pg_pb_save_new_product()) and of POST /product-groups/variant-sets.
 * Nothing is announced and no marketplace is told: a new product is matched
 * to no listing yet, and the screen never announced a set.
 *
 * @param array $data name, short_description (the group's name when given),
 *                    full_description, details, parent_id, enabled, code,
 *                    keywords, images (file names, cover first),
 *                    address_name, title, meta_description, attribute_meta
 *                    (list of id, default_option_id), form, form_name,
 *                    form_label_column_width, form_quantity_type, common
 *                    (the columns every variant shares), zone_ids,
 *                    price_base (minor units), price_rules (canonical, or
 *                    null), variants (rows as pg_pb_decode_variants() gives
 *                    them, price in minor units)
 * @param array|int|null $user the person or the key's owner (an array with
 *                    id) or a user id; null: the session's user (USER_ID)
 * @param array $opts ai_fields (pg_ai_fields_posted(), null for none),
 *                    submit_form (the array form-field rows are read from;
 *                    absent: $_POST), barcode_auto (absent: the screen's
 *                    switch), price_source (pg_price_history_sources())
 * @return array group_id, product_ids, name, errors (pg_catalog_variant_set_check();
 *               nothing is written when there are any), parent_note (plain
 *               text: the sentence for a set opened under the top because
 *               its parent is gone or in the bin, else '')
 */
function pg_catalog_variant_set_create($data, $user = null, $opts = array())
{
    $name = pg_catalog_variant_set_name($data);

    $errors = pg_catalog_variant_set_check($data);

    if ($errors) {
        return array('group_id' => 0, 'product_ids' => array(), 'name' => $name, 'errors' => $errors, 'parent_note' => '');
    }

    if (!function_exists('pg_pb_create_group')) {
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }

    $user_id = null;

    if (is_array($user)) {
        $user_id = isset($user['id']) ? (int) $user['id'] : 0;
    } elseif ($user !== null) {
        $user_id = (int) $user;
    }

    $group = array('name' => $name);

    foreach (array('parent_id', 'enabled', 'short_description', 'full_description', 'details', 'code', 'keywords', 'images',
        'address_name', 'title', 'meta_description', 'attribute_meta',
        'form', 'form_name', 'form_label_column_width', 'form_quantity_type') as $key) {
        if (array_key_exists($key, $data)) {
            $group[$key] = $data[$key];
        }
    }

    // No parent named: under the top of the catalogue, never a second root.
    $open = pg_catalog_open_parent(pg_catalog_group_parent_id(isset($group['parent_id']) ? $group['parent_id'] : 0, function () {
        return pg_catalog_group_top_id();
    }));
    $group['parent_id'] = $open['id'];

    if ($user_id !== null) {
        $group['user'] = $user_id;
    }

    // Until its products are written nothing tells a set's attributes are
    // chosen by, so no mark is given meanwhile; one given since the check
    // above refuses the set.
    $locked = pg_product_attribute_several_ready() && pg_product_attribute_several_lock();

    if ($locked) {
        pg_product_attribute_several_ids(true);
        $refusal = pg_product_attribute_several_axis_refusal(pg_catalog_variant_set_attribute_ids($data));

        if ($refusal !== '') {
            pg_product_attribute_several_unlock();

            return array('group_id' => 0, 'product_ids' => array(), 'name' => $name, 'errors' => array(array('field' => 'variants', 'message' => $refusal)), 'parent_note' => '');
        }
    }

    $group_id = pg_pb_create_group($group);

    $ai_posted   = isset($opts['ai_fields']) ? $opts['ai_fields'] : null;
    $product_ids = array();

    foreach ($data['variants'] as $variant) {

        $built = pg_catalog_variant_set_product($data, $variant, $group_id, $ai_posted);

        if ($user_id !== null) {
            $built['product']['user'] = $user_id;
        }

        if (array_key_exists('submit_form', $opts)) {
            $built['relations']['submit_form'] = $opts['submit_form'];
        }

        if (isset($opts['price_source'])) {
            $built['relations']['price_source'] = $opts['price_source'];
        }

        $product_id = pg_pb_create_product($built['product'], $built['relations']);

        pg_pb_apply_barcode($product_id, isset($variant['barcode']) ? $variant['barcode'] : '', isset($opts['barcode_auto']) ? $opts['barcode_auto'] : null);

        $product_ids[] = $product_id;
    }

    if ($locked) {
        pg_product_attribute_several_unlock();
    }

    if (!empty($data['price_rules'])) {
        pg_variant_price_rules_store($group_id, $data['price_rules'], $data['price_base']);
    }

    // The search pages' tag clouds offer the set's own keywords.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
    pg_tag_cloud_follow_set($group_id);

    if ($open['reason'] !== '') {
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    }

    return array('group_id' => $group_id, 'product_ids' => $product_ids, 'name' => $name, 'errors' => array(),
        'parent_note' => ($open['reason'] !== '') ? pg_catalog_restore_note($name, $open, $open['live'], $open['binned']) : '');
}

/**
 * The search results pages whose keyword cloud is built from a catalogue that
 * takes in this group: their clouds are taken down, and built again unless
 * the group is on its way out, the order the group screens follow, so a page
 * never carries keywords from a group that is no longer there. Shared by the
 * external API (api_product_group_clouds()) and the Workspace
 * (ws_change_group_clouds()).
 *
 * @param int   $group_id
 * @param bool  $clear_only take the clouds down (before the group is deleted)
 * @param array $opts       as pg_catalog_query()
 * @return array the pages that gather it, for a rebuild after
 */
function pg_catalog_group_clouds($group_id, $clear_only = false, $opts = array())
{
    if (!function_exists('get_product_groups_in_product_group_tree')) {
        return array();
    }

    $pages = array();

    foreach (pg_catalog_query("SELECT page_id, product_group_id FROM search_results_pages WHERE search_catalog_items = '1'", 'rows', $opts) as $page) {
        foreach ((array) get_product_groups_in_product_group_tree($page['product_group_id']) as $group) {
            if ((int) $group['id'] === (int) $group_id) {
                $pages[] = $page;
                break;
            }
        }
    }

    foreach ($pages as $page) {
        delete_tag_cloud_keywords_for_search_results_page($page['page_id']);

        if (!$clear_only) {
            update_tag_cloud_keywords_for_search_results_page_product_group($page['page_id'], $page['product_group_id']);
        }
    }

    return $pages;
}


function get_effective_tax_rate($product_rate, $zone_rate)
{
    if ($product_rate === null || $product_rate === '') {
        return (float) $zone_rate;
    }

    return (float) $product_rate;
}

/**
 * Whether the site charges tax (the Commerce setting ECOMMERCE_TAX). With it
 * off the checkout takes no tax at all: the stored price is what the buyer
 * pays.
 *
 * @return bool
 */
function pg_tax_switched_on()
{
    return defined('ECOMMERCE_TAX') && (ECOMMERCE_TAX == true);
}

/**
 * The VAT rate an order line is taxed at, the checkout's rule
 * (update_order_item_taxes()) and the counter sale's (local_sale_line_rate()):
 * none while the site charges no tax, for a product that is not taxable, or
 * on an address in no tax zone (a zone rate of false, or 0); otherwise the
 * product's own rate, the zone's when it has none. Pure.
 *
 * @param bool        $tax_on       pg_tax_switched_on()
 * @param mixed       $taxable      products.taxable
 * @param mixed       $product_rate products.tax_rate (NULL = the zone's rate)
 * @param float|false $zone_rate    the address's zone rate, false in no zone
 * @return float
 */
function pg_order_line_tax_rate($tax_on, $taxable, $product_rate, $zone_rate)
{
    if (!$tax_on || !$taxable || !$zone_rate) {
        return 0.0;
    }

    return (float) get_effective_tax_rate($product_rate, $zone_rate);
}

/**
 * The rate that stands for a buyer address's tax zone at the checkout and the
 * express order, the $zone_rate pg_order_line_tax_rate() takes: the zone's own
 * rate while the address is in a zone (0 included); else, while "Rates by the
 * buyer's country" is on, the standard rate on $date of the EU member state
 * the address is in (pg_eu_vat_rate()); else false, no tax. The product's own
 * rate, an untaxable product and the Tax switch then apply as with a zone; an
 * exempt order never asks. The counter sale keeps its store's zone and does
 * not come here. Pure.
 *
 * @param mixed  $zone_rate  get_tax_rate_for_address(): false in no zone
 * @param string $country    the address's ISO country code
 * @param bool   $by_country pg_tax_by_country_on()
 * @param string $date       Y-m-d, the day the order is taxed
 * @return mixed the zone's rate as given, a member state's rate (float) or false
 */
function pg_tax_buyer_zone_rate($zone_rate, $country, $by_country, $date)
{
    if (($zone_rate !== false) || !$by_country) {
        return $zone_rate;
    }

    return pg_eu_vat_rate($country, 'standard', $date);
}

/**
 * The EU member state whose rate list taxes a buyer address, the one
 * pg_tax_buyer_zone_rate() took the standard rate of: the address in no tax
 * zone, "Rates by the buyer's country" on and the state in the list on $date.
 * '' otherwise, so a tax zone's rate is never read as the list's. Pure.
 *
 * @param mixed  $zone_rate  get_tax_rate_for_address(): false in no zone
 * @param string $country    the address's ISO country code
 * @param bool   $by_country pg_tax_by_country_on()
 * @param string $date       Y-m-d
 * @return string the ISO code in upper case (GR for EL), or ''
 */
function pg_tax_buyer_list_country($zone_rate, $country, $by_country, $date)
{
    $country = strtoupper(trim((string) $country));

    if ($country === 'EL') {
        $country = 'GR';
    }

    if (($zone_rate !== false) || !$by_country || (pg_eu_vat_rate($country, 'standard', $date) === false)) {
        return '';
    }

    return $country;
}

/**
 * The rate an order line is taxed at with its product's rate class
 * (products.tax_class): pg_order_line_tax_rate(), except that while the
 * line's rate comes from the EU list ($list_country set) and the product has
 * no rate of its own, a 'reduced' product takes the member state's reduced
 * rate (its standard one where the state has none, as Denmark) and a 'zero'
 * product no tax. A tax zone's rate and a product's own rate are taken as
 * they are, whatever the class. Pure.
 *
 * @param bool        $tax_on       pg_tax_switched_on()
 * @param mixed       $taxable      products.taxable
 * @param mixed       $product_rate products.tax_rate (NULL = the zone's rate)
 * @param float|false $zone_rate    pg_tax_buyer_zone_rate()
 * @param string      $list_country pg_tax_buyer_list_country()
 * @param string      $class        products.tax_class: standard, reduced or zero
 * @param string      $date         Y-m-d, the day the order is taxed
 * @return float
 */
function pg_tax_class_line_rate($tax_on, $taxable, $product_rate, $zone_rate, $list_country, $class, $date)
{
    $own = !(($product_rate === null) || ($product_rate === ''));

    if (!$own && ((string) $list_country !== '')) {
        if ($class === 'zero') {
            $product_rate = '0.000';
        } elseif ($class === 'reduced') {
            $reduced = pg_eu_vat_rate($list_country, 'reduced', $date);

            if ($reduced !== false) {
                $product_rate = $reduced;
            }
        }
    }

    return pg_order_line_tax_rate($tax_on, $taxable, $product_rate, $zone_rate);
}

/**
 * The EU member state an order line is taxed in, as order_items.tax_country
 * keeps it for the one-stop-shop report: the country of the address that
 * taxes the line (the recipient's, else the billing one) when it is a member
 * state on $date, whether its rate came from a tax zone, a product's own rate
 * or the EU list. '' when tax is switched off, the order is exempt (the
 * buyer accounts for the VAT) or the address is outside the EU. Pure.
 *
 * @param bool   $tax_on  pg_tax_switched_on()
 * @param mixed  $exempt  orders.tax_exempt
 * @param string $country the taxing address's ISO country code
 * @param string $date    Y-m-d, the day the order is taxed
 * @return string the ISO code in upper case (GR for EL), or ''
 */
function pg_tax_line_country($tax_on, $exempt, $country, $date)
{
    $country = strtoupper(trim((string) $country));

    if ($country === 'EL') {
        $country = 'GR';
    }

    if (!$tax_on || !empty($exempt) || (pg_eu_vat_rate($country, 'standard', $date) === false)) {
        return '';
    }

    return $country;
}

/**
 * pg_tax_buyer_zone_rate() for a buyer's address, read from the tax zones and
 * the Commerce switch.
 *
 * @param string      $country      ISO country code
 * @param string      $state        state code
 * @param string      $date         Y-m-d
 * @param string|null $list_country set to pg_tax_buyer_list_country()
 * @return mixed
 */
function pg_tax_rate_for_buyer_address($country, $state, $date, &$list_country = null)
{
    $zone_rate = get_tax_rate_for_address($country, $state);
    $by_country = pg_tax_by_country_on();
    $list_country = pg_tax_buyer_list_country($zone_rate, $country, $by_country, $date);

    return pg_tax_buyer_zone_rate($zone_rate, $country, $by_country, $date);
}


/**
 * The price a buyer pays for one unit, in minor units: the stored price plus
 * the tax the checkout adds on top of it.
 *
 * The shop keeps product prices without tax and update_order_item_taxes()
 * adds the rate's tax at the checkout (pg_tax_apply_rate()), so this is that
 * tax on a quantity of one. It is the figure to hand anybody who wants
 * the final price - a marketplace quotes its sale price with the tax inside -
 * and it is the price itself whenever the checkout would add nothing: the
 * shop has tax switched off, the product is not taxable, or the shop's
 * country is in no tax zone (a zone rate of false, as get_default_tax_rate()
 * answers it).
 *
 * It is the no-buyer twin of local_sale_line_rate(): with the ERP on the
 * till takes the ERP store's zone (state included), while a marketplace
 * always takes the shop country's zone, the same source its declared VAT
 * rate comes from (mp_applied_vat_rate()), so the price and the rate stated
 * beside it agree.
 *
 * @param  int|string   $price        minor units as stored in products.price
 * @param  int|string   $taxable      products.taxable
 * @param  mixed        $product_rate products.tax_rate (NULL = the zone's rate)
 * @param  float|false  $zone_rate    the shop country's zone rate, false in no zone
 * @param  bool         $tax_enabled  ECOMMERCE_TAX
 * @param  int          $step         the price's currency's smallest unit in hundredths: the price
 *                                    and its tax are whole units of a currency without decimals
 * @return int
 */
function get_tax_inclusive_price($price, $taxable, $product_rate, $zone_rate, $tax_enabled, $step = 1)
{
    $price = (int) pg_round_to_step((int) $price, $step);

    if (!$tax_enabled || !((int) $taxable) || $zone_rate === false || $zone_rate === null) {
        return $price;
    }

    $rate = get_effective_tax_rate($product_rate, $zone_rate);

    return $price + pg_round_to_step(pg_tax_apply_rate($price, $rate), $step);
}

/**
 * The largest price products.price holds: a signed INT of minor units. The
 * session is not strict, so MySQL would store this top for anything larger
 * without a word; every price writer refuses a larger amount first.
 */
define('PG_PRODUCT_PRICE_MAX', 2147483647);

/**
 * True when a price in minor units is more than products.price holds. A float
 * is compared as a float, so an amount past the integer range of a 32-bit
 * build is not wrapped before the check.
 *
 * @param int|float $minor
 * @return bool
 */
function pg_product_price_too_large($minor)
{
    return ((float) $minor > PG_PRODUCT_PRICE_MAX);
}

/**
 * The refusal of a price above products.price, with the largest one it
 * takes. Plain text when the label is.
 *
 * @param string $label  The box's name, translated
 * @return string
 */
function pg_product_price_too_large_text($label)
{
    return lang(array('string' => '{var:1} can be at most {var:2}.', 'vars' => array(
        $label,
        pg_format_number(PG_PRODUCT_PRICE_MAX / 100, pg_money_decimals(PG_PRODUCT_PRICE_MAX, pg_shop_currency_code())),
    )));
}

/**
 * The largest amount of an order in minor units: ten thousand million in a
 * currency of two decimals. The columns are bigint; what ends first is a
 * number of the API's JSON, exact up to 2^53 - 1, so about nine thousand of
 * the largest orders still add up in a report, and one times a rate of six
 * decimals stays under the end of a 64-bit integer before it is divided.
 */
define('PG_ORDER_AMOUNT_MAX', 1000000000000);

/**
 * The columns an order's amounts are kept in, one for each time a table was
 * widened: a table's columns change in one statement.
 *
 * @return array table => column names
 */
function pg_order_amount_columns()
{
    return array(
        'orders' => array('total', 'tax'),
        'ship_tos' => array('shipping_cost'),
        'order_items' => array('price'),
        'order_tax_parts' => array('amount'),
        'order_refunds' => array('amount_cents'),
        'order_refund_attempts' => array('amount'),
        'order_returns' => array('refund_amount'),
        'order_return_item_parts' => array('kept_amount'),
        'iyzipay_3ds_state' => array('base_total_cents'),
        'applied_gift_cards' => array('amount'),
        'commissions' => array('amount'),
        'recurring_commission_profiles' => array('amount'),
        'subscriptions' => array('amount'),
        'subscription_events' => array('amount'),
        'cart_recovery_touch' => array('completed_total'),
        'customer_rhythm' => array('expected_value'),
        'visitors' => array('order_total'),
    );
}

/**
 * The largest amount an order may have here. PG_ORDER_AMOUNT_MAX once every
 * column of pg_order_amount_columns() is bigint, else what a signed INT
 * holds: the files of a version land before its upgrade runs, the upgrade can
 * pause between two tables, and one column left would cut the amount.
 *
 * @return int
 */
function pg_order_amount_max()
{
    static $wide = false;

    // Only the wide answer is kept: a column never gets narrow again.
    if ($wide) {
        return PG_ORDER_AMOUNT_MAX;
    }

    $types = array();

    foreach (pg_order_amount_columns() as $table => $columns) {
        foreach ($columns as $column) {
            $types[] = pg_schema_column_type($table, $column);

            // One narrow column decides; the rest need not be read.
            if (pg_order_amount_max_from_types($types) !== PG_ORDER_AMOUNT_MAX) {
                return PG_PRODUCT_PRICE_MAX;
            }
        }
    }

    $wide = true;

    return PG_ORDER_AMOUNT_MAX;
}

/**
 * The answer of pg_order_amount_max() for the types of its columns, as
 * pg_schema_column_type() gives them ('' for one that is missing or cannot be
 * read). Pure.
 *
 * @param array $types
 * @param int   $int_size bytes of a PHP integer
 * @return int
 */
function pg_order_amount_max_from_types(array $types, $int_size = PHP_INT_SIZE)
{
    if (($int_size < 8) || !$types) {
        return PG_PRODUCT_PRICE_MAX;
    }

    foreach ($types as $type) {
        if (stripos((string) $type, 'bigint') !== 0) {
            return PG_PRODUCT_PRICE_MAX;
        }
    }

    return PG_ORDER_AMOUNT_MAX;
}

/**
 * The largest stock count products.inventory_quantity holds: an INT UNSIGNED.
 * The session is not strict, so MySQL would store this top for anything
 * larger without a word; every stock writer refuses a larger count first.
 */
define('PG_INVENTORY_QUANTITY_MAX', 4294967295);

/**
 * True when a stock count is more than products.inventory_quantity holds,
 * compared as a float, so a count past the integer range of a 32-bit build
 * is not wrapped before the check.
 *
 * @param int|float|string $quantity
 * @return bool
 */
function pg_inventory_quantity_too_large($quantity)
{
    return ((float) $quantity > PG_INVENTORY_QUANTITY_MAX);
}

/**
 * The price a bulk product edit (edit_products.php) gives a product.
 *
 * Methods: '1' decrease by an amount, '2' increase by an amount, '3' decrease
 * by a percentage, '4' increase by a percentage. The decrease methods refuse
 * any result at or below zero, a free or negative price included; the
 * increase methods refuse one only when the change lowers the price (a
 * negative value), so a free product raised by a percentage stays free. A
 * refused change keeps the old price. A price below zero would become an
 * order line below zero, which an e-document provider refuses on an invoice.
 * A result above PG_PRODUCT_PRICE_MAX is refused too ('too_large'), rather
 * than cut by the column to its top.
 *
 * The result is rounded to the shop currency's smallest unit ($step), so a
 * yen shop's 10% on 1,999 is 2,199 and never 2,198.90.
 *
 * @param int|string       $price   products.price, minor units
 * @param int|string       $method  '1' to '4'; any other changes nothing
 * @param int|float|string $value   minor units for '1' and '2' (rounded to whole ones), a percentage for '3' and '4'
 * @param int              $step    the shop currency's smallest unit in hundredths (pg_shop_money_step())
 * @return array  ['price' => int, the new price or the old one when refused, 'refused' => bool, 'too_large' => bool]
 */
function pg_bulk_price_change($price, $method, $value, $step = 1)
{
    $price = (int) $price;
    $method = (string) $method;

    if (!in_array($method, array('1', '2', '3', '4'), true)) {
        return array('price' => $price, 'refused' => false, 'too_large' => false);
    }

    // A percentage is the exact product, what is left rounded half away from
    // zero by pg_percent_off(), so the result does not depend on the PHP
    // version's round(); an increase is a negative percentage off. The result
    // is bounded before the int cast, which wraps on a 32-bit build.
    switch ($method) {
        case '1':
            $new = pg_round_to_step($price - round((float) $value), $step);
            break;
        case '2':
            $new = pg_round_to_step($price + round((float) $value), $step);
            break;
        case '3':
            $new = pg_percent_off($price, (float) $value, $step);
            break;
        default:
            $new = pg_percent_off($price, -(float) $value, $step);
            break;
    }

    if (pg_product_price_too_large($new)) {
        return array('price' => $price, 'refused' => true, 'too_large' => true);
    }

    $new = (int) $new;
    $decrease = ($method === '1') || ($method === '3');

    if (($new <= 0) && ($decrease || ($new < $price))) {
        return array('price' => $price, 'refused' => true, 'too_large' => false);
    }

    return array('price' => $new, 'refused' => false, 'too_large' => false);
}


/**
 * A typed tax rate as it is stored, or NULL when the field was left empty.
 *
 * Empty is not zero. Empty means the product has no rate of its own and the
 * buyer's tax zone decides, which is how every product behaved before the
 * column existed; zero means zero-rated, taxed at 0% wherever tax applies.
 *
 * A comma is accepted as the decimal separator because that is what a Turkish
 * keyboard produces and MySQL would read "8,25" as 8.
 *
 * @param  string $raw
 * @return string|null
 */
function parse_tax_rate($raw)
{
    $raw = trim((string) $raw);

    if ($raw === '') {
        return NULL;
    }

    $raw = str_replace(',', '.', $raw);

    if (!is_numeric($raw)) {
        return NULL;
    }

    $rate = (float) $raw;

    if ($rate < 0) {
        $rate = 0;
    }

    // The column is DECIMAL(6,3) and a rate is a percentage; anything past a
    // hundred is a typo, and letting it through would overcharge a customer.
    if ($rate > 100) {
        $rate = 100;
    }

    return number_format($rate, 3, '.', '');
}


/**
 * The attributes that make an input the box of a percentage from 0 to 100
 * with up to three decimals, comma or point. A text box: a number box drops
 * the comma of "7,5" in a browser of another language and posts 75. The
 * pattern keeps the bounds the number box had, the title is the message.
 *
 * @return string HTML attributes
 */
function pg_tax_rate_box_attributes()
{
    return 'type="text" inputmode="decimal" autocomplete="off" pattern="\s*(100([.,]0{1,3})?|[0-9]{1,2}([.,][0-9]{1,3})?)\s*" title="' . h(lang('Enter a tax rate between 0 and 100.')) . '"';
}

/**
 * Why a typed tax rate cannot be stored as it is, or '' when it can (empty
 * included: it follows the tax zone). 'not_number' for text that is no
 * number, 'out_of_range' for one below 0 or above 100. parse_tax_rate()
 * holds such a value to the bound; a screen or an import that must not
 * store a rate nobody typed asks here first.
 *
 * @param  mixed $raw
 * @return string  '', 'not_number' or 'out_of_range'
 */
function pg_tax_rate_problem($raw)
{
    $raw = str_replace(',', '.', trim((string) $raw));

    if ($raw === '') {
        return '';
    }

    if (!is_numeric($raw)) {
        return 'not_number';
    }

    if (((float) $raw < 0) || ((float) $raw > 100)) {
        return 'out_of_range';
    }

    return '';
}



/**
 * Site Settings' card surcharge percentage as
 * config.ecommerce_surcharge_percentage (decimal(6,3) unsigned) stores it:
 * read like a tax rate (decimal comma, 0..100), and blank or unreadable is no
 * surcharge, which the settings screen shows as an empty box.
 *
 * @param  mixed $raw
 * @return string
 */
function pg_settings_surcharge_percentage($raw)
{
    $rate = parse_tax_rate($raw);

    return ($rate === NULL) ? '0' : $rate;
}

/**
 * The figures of Site Settings > E-Commerce past their limit. Cut to it
 * without a word, 300 days until an unpaid order is cancelled became 255 and
 * a bonus of 1.500 percent became 100. A box left empty, or not posted, is
 * fine.
 *
 * @param  array $post $_POST
 * @return array field => refusal
 */
function pg_settings_commerce_figure_refusals($post)
{
    $refused = array();

    foreach (array(
        'ecommerce_offline_payment_cancel_days' => array(lang('Cancel unpaid bank transfer orders after'), 0, 255),
        'ecommerce_gift_card_validity_days'     => array(lang('Validity length'), 0, 65535),
    ) as $field => $rule) {
        if (isset($post[$field]) && ($post[$field] !== '') && (pg_whole_number_in_range($post[$field], $rule[1], $rule[2]) === null)) {
            $refused[$field] = lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => $rule));
        }
    }

    foreach (array(
        'ecommerce_surcharge_percentage' => array(lang('Surcharge'), 'pg_parse_commission_rate'),
        'credit_refund_bonus'            => array(lang('Bonus on refunds given as store credit'), 'pg_parse_amount'),
    ) as $field => $rule) {
        if (isset($post[$field]) && is_scalar($post[$field]) && ((float) $rule[1]($post[$field]) > 100)) {
            $refused[$field] = lang(array('string' => '{var:1} must be from 0 to 100 percent.', 'vars' => array($rule[0])));
        }
    }

    return $refused;
}


/**
 * A commission rate typed in Site Settings (Default Commission Rate) as a
 * decimal(5,2) unsigned column stores it. The last "." or "," is the decimal
 * separator, as on the product screen's commission boxes, so "7,5" and "7.5"
 * are both 7.50; the value is rounded to two places and held to 0..999.99.
 *
 * @param  mixed $raw
 * @return string
 */
function pg_parse_commission_rate($raw)
{
    $value = preg_replace('/[^0-9.,]/', '', trim((string) $raw));
    $rate = 0.0;

    if ($value !== '') {
        // The later of the two; strrpos() answers false for one not there,
        // which max() kept over a separator at position 0 (",5" read as 0).
        $dot = strrpos($value, '.');
        $comma = strrpos($value, ',');
        $pos = ($dot === false) ? $comma : (($comma === false) ? $dot : max($dot, $comma));

        if ($pos === false) {
            $rate = (float) $value;
        } else {
            $whole = preg_replace('/[.,]/', '', substr($value, 0, $pos));
            $fraction = substr($value, $pos + 1);
            $rate = (float) (($whole === '' ? '0' : $whole) . '.' . ($fraction === '' ? '0' : $fraction));
        }
    }

    $rate = min(999.99, max(0, round($rate, 2)));

    return number_format($rate, 2, '.', '');
}

/**
 * One cell of a contact row in the contact or user importer, trimmed, as the
 * contacts column stores it (pg_import_contact_value() without its problem).
 *
 * @param string $column_name contacts column
 * @param mixed  $value
 * @return string
 */
function pg_import_contact_cell($column_name, $value)
{
    $read = pg_import_contact_value($column_name, $value);

    return $read['value'];
}

/**
 * The yes/no columns of a contact row and what an empty or unknown cell is
 * stored as: 0, so a contact is never opted in or approved on a guess.
 *
 * @return array column => true
 */
function pg_import_contact_yes_no_columns()
{
    return array('opt_in' => true, 'affiliate_approved' => true);
}

/**
 * A yes/no cell as 1 or 0: 1/0, y/n, true/false, on/off, the Turkish e/h,
 * yes and no in every shipped language (pg_yes_no_words()) and what a
 * spreadsheet writes for TRUE and FALSE in them, in any case, with or without
 * the accents; null for anything else.
 *
 * @param string $value the trimmed cell
 * @return int|null
 */
function pg_import_yes_no($value)
{
    $word = function_exists('pg_list_search_fold') ? pg_list_search_fold($value) : mb_strtolower($value, 'UTF-8');

    if (in_array($word, array('1', 'yes', 'y', 'true', 'on', 'evet', 'e', 'x'), true)) {
        return 1;
    }

    if (in_array($word, array('0', 'no', 'n', 'false', 'off', 'hayir', 'h', '-'), true)) {
        return 0;
    }

    $words = pg_yes_no_words() + array(
        'dogru' => true, 'yanlis' => false,
        'wahr' => true, 'falsch' => false,
        'verdadero' => true, 'falso' => false,
        'vrai' => true, 'faux' => false,
    );
    $yes = $words[$word] ?? $words[pg_list_search_bare($word)] ?? null;

    return ($yes === null) ? null : (int) $yes;
}

/**
 * One cell of a contact row read for the contacts column, with the problem
 * the result names for its line. The cell is trimmed and loses the
 * apostrophe the export's formula guard put in front of = + - @
 * (pg_csv_formula_unguard()), so an export imports back unchanged.
 * - affiliate_commission_rate: pg_parse_commission_rate() ("12,5" from a
 *   Turkish spreadsheet is 12.50; empty is 0.00).
 * - opt_in, affiliate_approved: pg_import_yes_no(); empty or unknown is 0,
 *   an unknown one with a problem ("Evet" stored as 0 before, silently).
 * - expiration_date: pg_date_input_iso() (site order with / - , . or ISO);
 *   empty, zeros only (pg_date_input_zero()) or unreadable is 0000-00-00 (no
 *   end), an unreadable one with a problem ("31.12.2026" was stored as no
 *   end, silently).
 * - a text cell longer than $max_length is cut there, with a problem (the
 *   non-strict session cut it without a word).
 *
 * @param string $column_name contacts column
 * @param mixed  $value       the cell
 * @param int    $max_length  the column's length in characters, 0 for none
 * @param string $heading     the file's heading, named in the problem
 * @return array array('value' => string, 'problem' => '' or a sentence)
 */
function pg_import_contact_value($column_name, $value, $max_length = 0, $heading = '')
{
    $value = trim((string) pg_csv_formula_unguard(trim((string) $value)));
    $heading = ($heading !== '') ? $heading : $column_name;

    if ($column_name === 'affiliate_commission_rate') {
        return array('value' => pg_parse_commission_rate($value), 'problem' => '');
    }

    if (isset(pg_import_contact_yes_no_columns()[$column_name])) {
        if ($value === '') {
            return array('value' => '0', 'problem' => '');
        }

        $yes = pg_import_yes_no($value);

        if ($yes === null) {
            return array('value' => '0', 'problem' => lang(array('string' => 'Column {var:1}: "{var:2}" is not yes or no, so it was imported as no.', 'vars' => array($heading, $value))));
        }

        return array('value' => (string) $yes, 'problem' => '');
    }

    if ($column_name === 'expiration_date') {
        // A date of zeros only, with or without a time, is how other systems
        // write "no end".
        if (($value === '') || pg_date_input_zero($value)) {
            return array('value' => '0000-00-00', 'problem' => '');
        }

        $date = pg_date_input_iso($value);

        if ($date === '') {
            return array('value' => '0000-00-00', 'problem' => lang(array('string' => 'Column {var:1}: "{var:2}" is not a date, so it was left empty.', 'vars' => array($heading, $value))));
        }

        return array('value' => $date, 'problem' => '');
    }

    if (((int) $max_length > 0) && (mb_strlen($value, 'UTF-8') > (int) $max_length)) {
        return array('value' => mb_substr($value, 0, (int) $max_length, 'UTF-8'), 'problem' => lang(array('string' => 'Column {var:1}: the value was longer than {var:2} characters and was cut.', 'vars' => array($heading, (int) $max_length))));
    }

    return array('value' => $value, 'problem' => '');
}

/**
 * An imported affiliate code, left empty when another contact already holds
 * it: checkout and the commission screens find the affiliate by the code, so
 * a second contact with it would take the first one's orders. The contact
 * form refuses such a code the same way (pg_contact_form_affiliate_code()).
 *
 * @param string   $code    The cell as pg_import_contact_value() read it
 * @param string   $heading The file's heading, named in the problem
 * @param callable $taken   Whether a stored contact holds the code (tests stub it)
 * @return array array('value' => string, 'problem' => string)
 */
function pg_import_affiliate_code($code, $heading, $taken = 'pg_import_affiliate_code_taken')
{
    $code = (string) $code;

    if (($code === '') || !$taken($code)) {
        return array('value' => $code, 'problem' => '');
    }

    return array('value' => '', 'problem' => lang(array('string' => 'Column {var:1}: the affiliate code "{var:2}" belongs to another contact, so it was left empty.', 'vars' => array($heading, $code))));
}

/**
 * Whether a stored contact holds the affiliate code, compared as checkout
 * compares it (the column's collation). Rows an import wrote earlier count,
 * so a file that repeats a code keeps it on its first row only.
 *
 * @param string $code
 * @return bool
 */
function pg_import_affiliate_code_taken($code)
{
    return (bool) db_value("SELECT id FROM contacts WHERE affiliate_code = '" . escape((string) $code) . "' LIMIT 1");
}

/**
 * The contact of one Import Users row, read as Import Contacts reads its
 * cells: each column through pg_contact_import_value()
 * (includes/fn/contact_import.php, loaded by the screen) with its length and
 * heading, the affiliate code through pg_import_affiliate_code(). The
 * username column belongs to the account and is left out. Before, the
 * importer kept only the values, so a cut cell, an unknown yes/no, an
 * unreadable date or a taken affiliate code was changed without a word.
 *
 * @param array    $row           the file row
 * @param array    $column_names  file column index => contacts column
 * @param array    $columns       file column index => heading as written
 * @param array    $column_lengths contacts column => length (pg_import_column_lengths())
 * @param callable $taken         whether a stored contact holds an affiliate code
 * @return array array('values' => column => value, 'problems' => list of sentences)
 */
function pg_user_import_contact_row($row, $column_names, $columns, $column_lengths, $taken = 'pg_import_affiliate_code_taken')
{
    $values = array();
    $problems = array();

    foreach ($column_names as $key => $column) {
        if ($column === 'username') {
            continue;
        }

        $heading = trim((string) ($columns[$key] ?? $column));
        $read = pg_contact_import_value($column, $row[$key] ?? '', $column_lengths[$column] ?? 0, $heading);

        if ($read['problem'] !== '') {
            $problems[] = $read['problem'];
        }

        // One contact per affiliate code, as the contact form keeps it.
        if ($column === 'affiliate_code') {
            $read = pg_import_affiliate_code($read['value'], $heading, $taken);

            if ($read['problem'] !== '') {
                $problems[] = $read['problem'];
            }
        }

        $values[$column] = $read['value'];
    }

    return array('values' => $values, 'problems' => $problems);
}

/**
 * The character lengths of a table's text columns from SHOW COLUMNS rows:
 * varchar(n) and char(n) give n; other types are left out.
 *
 * @param array $rows SHOW COLUMNS rows (Field, Type)
 * @return array column => length
 */
function pg_import_column_lengths($rows)
{
    $lengths = array();

    foreach ((array) $rows as $row) {
        if (isset($row['Field'], $row['Type']) && preg_match('/^(?:var)?char\((\d+)\)/i', (string) $row['Type'], $match)) {
            $lengths[(string) $row['Field']] = (int) $match[1];
        }
    }

    return $lengths;
}

/**
 * The file's columns kept for the insert: the first heading for each
 * contacts column; a later one that names the same column (Outlook writes
 * both "Title" and "Job Title") is left out, as the insert named the column
 * twice and MySQL refused the whole import.
 *
 * @param array $column_names file column index => contacts column or false
 * @return array array('columns' => index => column, 'repeated' => list of
 *               indexes left out for repeating a column)
 */
function pg_import_unique_columns($column_names)
{
    $columns = array();
    $taken = array();
    $repeated = array();

    foreach ((array) $column_names as $key => $column) {
        if ($column === false) {
            continue;
        }

        if (isset($taken[$column])) {
            $repeated[] = $key;
            continue;
        }

        $taken[$column] = true;
        $columns[$key] = $column;
    }

    return array('columns' => $columns, 'repeated' => $repeated);
}

/**
 * The reward program goal (points) typed in Site Settings as
 * config.ecommerce_reward_program_points (int(10) unsigned) stores it: read
 * through pg_parse_amount(), so a goal grouped with the panel's thousands
 * separator ("1.000" on a Turkish panel) is a thousand, never 1.
 *
 * @param  mixed $raw
 * @return int
 */
function pg_parse_reward_goal($raw)
{
    return pg_parse_whole_number($raw, 4294967295);
}

/**
 * A stored rate as an operator should see it.
 *
 * 20.000 reads as 20 and 8.250 as 8.25, but 0.000 reads as 0 rather than
 * collapsing to an empty box: empty and zero are different answers on this
 * field, and a display that blurred them would let a save turn a zero-rated
 * product back into one that follows the zone.
 *
 * @param  string|float|null $rate
 * @return string
 */
function format_tax_rate($rate)
{
    if ($rate === NULL || $rate === '') {
        return '';
    }

    $formatted = rtrim(rtrim(number_format((float) $rate, 3, '.', ''), '0'), '.');

    return ($formatted === '') ? '0' : $formatted;
}


/**
 * The rate of the tax zone the shop stands in, its state included
 * (pg_shop_zone_rate()).
 *
 * Used where there is no buyer yet - the cart summary before checkout, the
 * placeholder on the product screen, the figure the external API reports so an
 * integration can work out what a product with no rate of its own is charged
 * at. The order calculation never uses this: it resolves the rate from the
 * address, which is the entire point of the zone table.
 *
 * Answers false when the shop's address is in no zone, which is the same
 * "no tax here" that get_tax_rate_for_address() returns.
 *
 * @return float|false
 */
function get_default_tax_rate()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_shop_rate.php');

    return pg_shop_zone_rate();
}

/**
 * A decimal as whole units of 1/10^$places, rounded half away from zero on
 * the digits sprintf() writes it with: 2.3 at three places is 2300, although
 * 2.3 is 2.2999... in binary.
 *
 * The checkout's copy of the ERP's erp_decimal_units() (includes/erp/money.php),
 * which a store without the ERP never loads; tests/tax_apply_rate_test.php
 * holds the two sources equal. A float, so it stays whole past PHP_INT_MAX on
 * a 32-bit build.
 *
 * @param float|int|string $value
 * @param int              $places  0 to 10
 * @return float
 */
function pg_decimal_units($value, $places)
{
    $value = (float) $value;
    $places = max(0, min(10, (int) $places));
    $parts = explode('.', sprintf('%.10F', abs($value)));
    $units = (float) ($parts[0] . substr($parts[1], 0, $places));

    if ((int) substr($parts[1], $places, 1) >= 5) {
        $units += 1;
    }

    // A negative value that rounds to nothing is 0.0, not -0.0.
    return (($value < 0) && ($units > 0)) ? -$units : $units;
}

/**
 * An amount times a decimal held as whole units of 1/$scale, rounded half
 * away from zero on the exact product, in whole numbers only.
 *
 * The checkout's copy of the ERP's erp_multiply_units() (includes/erp/money.php);
 * tests/tax_apply_rate_test.php holds the two sources equal, so the float
 * steps a 32-bit build takes stay the ERP's although CI never runs them. Both
 * factors are split at the scale, so no partial product outgrows an integer
 * while the result fits; on a 32-bit build the same steps run on whole
 * floats, exact below 2^53.
 *
 * @param int|float $amount  A whole number
 * @param int|float $units   A whole number
 * @param int       $scale   100000 for a percentage at three places
 * @return int|float  An int; a float only on a 32-bit build, for a result past PHP_INT_MAX
 */
function pg_multiply_units($amount, $units, $scale)
{
    $amount = is_int($amount) ? $amount : (float) $amount;
    $units = is_int($units) ? $units : (float) $units;
    $scale = max(1, (int) $scale);
    $negative = (($amount < 0) xor ($units < 0));

    $amount = abs($amount);
    $units = abs($units);

    // Whole units held in a float (pg_decimal_units()) take the integer
    // steps when they fit a 64-bit int.
    if ((PHP_INT_SIZE >= 8) && is_float($amount) && ($amount < PHP_INT_MAX)) {
        $amount = (int) $amount;
    }

    if ((PHP_INT_SIZE >= 8) && is_float($units) && ($units < PHP_INT_MAX)) {
        $units = (int) $units;
    }

    if (is_int($amount) && is_int($units) && (PHP_INT_SIZE >= 8)) {
        $amount_rest = $amount % $scale;
        $amount_whole = intdiv($amount, $scale);
        $units_rest = $units % $scale;
        $units_whole = intdiv($units, $scale);
        $rest = $amount_rest * $units_rest;
        $rest_rest = $rest % $scale;

        $result = ($amount_whole * $units_whole * $scale) + ($amount_whole * $units_rest)
            + ($amount_rest * $units_whole) + intdiv($rest, $scale);
    } else {
        $amount = (float) $amount;
        $units = (float) $units;
        $amount_rest = fmod($amount, $scale);
        $amount_whole = ($amount - $amount_rest) / $scale;
        $units_rest = fmod($units, $scale);
        $units_whole = ($units - $units_rest) / $scale;
        $rest = $amount_rest * $units_rest;
        $rest_rest = fmod($rest, $scale);

        $result = ($amount_whole * $units_whole * $scale) + ($amount_whole * $units_rest)
            + ($amount_rest * $units_whole) + (($rest - $rest_rest) / $scale);
    }

    if (($rest_rest * 2) >= $scale) {
        $result += 1;
    }

    if (is_float($result) && ($result < PHP_INT_MAX)) {
        $result = (int) $result;
    }

    return ($negative && ($result > 0)) ? -$result : $result;
}

/**
 * The tax at a rate on an amount: the rate at the three places the rate
 * columns keep, the exact product rounded half away from zero. 2.3% of 15.00
 * is 0.345, so 0.35, on every PHP version; round(1500 * 2.3 / 100) is 34 on
 * PHP 8.4 and later, where round() no longer pre-rounds 34.4999... The ERP's
 * erp_apply_rate(), so an order's tax is its invoice's.
 *
 * The amount is taken as it comes, not cut to an int: on a 32-bit build the
 * lines of one rate past 21,474,836.47 add up to a float, which
 * pg_multiply_units() takes whole.
 *
 * @param int|float        $amount  minor units, a whole number
 * @param float|int|string $rate    percent
 * @return int|float  minor units; a float only on a 32-bit build, past PHP_INT_MAX
 */
function pg_tax_apply_rate($amount, $rate)
{
    return pg_multiply_units($amount, pg_decimal_units($rate, 3), 100000);
}

/**
 * A percentage of an amount, the exact product rounded half away from zero:
 * what an offer's percentage takes off the order. pg_tax_apply_rate()'s rule,
 * the percentage at three places. 35% of 13.10 is 4.585, so 4.59 on every PHP
 * version; round(1310 * (35 / 100)) is 458 on PHP 8.4 and later, where
 * round() no longer pre-rounds 458.49999...
 *
 * @param int|float        $amount   minor units, a whole number
 * @param float|int|string $percent
 * @return int|float  minor units; a float only on a 32-bit build, past PHP_INT_MAX
 */
function pg_percent_of($amount, $percent)
{
    return pg_multiply_units($amount, pg_decimal_units($percent, 3), 100000);
}

/**
 * An amount less a percentage of it: what is left, rounded half away from
 * zero on the exact figure. The price or shipping cost an offer's percentage
 * leaves. What is left is rounded, as round($amount - $amount * $percent /
 * 100) always did, not the amount less pg_percent_of(): 55% off 6.50 leaves
 * 2.925, so 2.93, not 6.50 - 3.58 = 2.92. With a $step the exact figure is
 * rounded once, to that unit: 0.5% off 101 yen is 100.495, so 100, where
 * rounding to hundredths first would make it 101.
 *
 * @param int|float        $amount   minor units, a whole number
 * @param float|int|string $percent
 * @param int              $step     smallest unit of the result (pg_currency_minor_step())
 * @return int|float  minor units; a float only on a 32-bit build, past PHP_INT_MAX
 */
function pg_percent_off($amount, $percent, $step = 1)
{
    $step = max(1, (int) $step);

    return pg_multiply_units($amount, 100000 - pg_decimal_units($percent, 3), 100000 * $step) * $step;
}

/**
 * The tax of an order's lines, taken once on the sum of the lines at each
 * rate and spread back over them.
 *
 * Lines at one rate are a group: the group's tax is the rate on the sum of
 * their amounts, rounded half away from zero (pg_tax_apply_rate()), and it
 * is shared out over them in proportion to their amounts (pg_tax_spread()).
 * The lines add up to their group and each stays within a minor unit of what
 * it would carry alone. It is how an e-document provider that works the tax
 * out from the rates comes to its figures, and how the ERP takes a
 * document's taxes (erp_rate_vat(), which gives the same figures for lines
 * of zero or more without withholding). A line with a negative amount is
 * taxed alone, so a group's shares never run backwards.
 *
 * In a currency without decimals ($step 100, pg_currency_minor_step()) each
 * group's tax is rounded to whole units and shared out in whole units, so
 * every line's tax and the order's are whole.
 *
 * @param array $lines  key => ['amount' => int minor units, 'rate' => float percent]; no rate, or 0, is no tax
 * @param int   $step   the order currency's smallest unit in hundredths
 * @return array  key => int tax, in the order given
 */
function pg_tax_by_rate($lines, $step = 1)
{
    $step = max(1, (int) $step);
    $taxes = array();
    $groups = array();

    foreach ((array) $lines as $key => $line) {
        $amount = (int) ($line['amount'] ?? 0);
        $rate = (float) ($line['rate'] ?? 0);
        $taxes[$key] = 0;

        if ($rate <= 0) {
            continue;
        }

        if ($amount < 0) {
            $taxes[$key] = pg_tax_apply_rate($amount, $rate);
            if ($step > 1) {
                $taxes[$key] = pg_round_to_step($taxes[$key], $step);
            }
            continue;
        }

        // Three places, the scale the rates are kept at.
        $group = sprintf('%.3F', $rate);

        if (!isset($groups[$group])) {
            $groups[$group] = array('rate' => $rate, 'amount' => 0, 'members' => array());
        }

        $groups[$group]['amount'] += $amount;
        $groups[$group]['members'][$key] = $amount;
    }

    foreach ($groups as $group) {
        $tax = pg_tax_apply_rate($group['amount'], $group['rate']);

        if ($step === 1) {
            foreach (pg_tax_spread($tax, $group['members']) as $key => $share) {
                $taxes[$key] = $share;
            }
            continue;
        }

        // Whole units of the currency, shared out in whole units.
        foreach (pg_tax_spread(intdiv((int) pg_round_to_step($tax, $step), $step), $group['members']) as $key => $share) {
            $taxes[$key] = $share * $step;
        }
    }

    return $taxes;
}

/**
 * Split an amount over weights: each its floor share, the minor units left
 * over to the largest remainders, the first of equal ones first. The shares
 * always add up to the amount. The same rule as the ERP's erp_allocate(), so
 * an order and its invoice share a group's tax out alike. An amount that is
 * whole units of $step is shared out in whole units.
 *
 * @param int   $total
 * @param array $weights  key => int, zero or more
 * @param int   $step     the currency's smallest unit in hundredths
 * @return array  key => int
 */
function pg_tax_spread($total, $weights, $step = 1)
{
    $total = (int) $total;

    if (((int) $step > 1) && (($total % (int) $step) === 0)) {
        return array_map(function ($share) use ($step) {
            return $share * (int) $step;
        }, pg_tax_spread(intdiv($total, (int) $step), $weights));
    }

    $shares = array();
    $sum = 0;

    foreach ($weights as $key => $weight) {
        $shares[$key] = 0;
        $sum += (int) $weight;
    }

    if ($sum <= 0) {
        // Nothing to go on: the whole amount on the first line rather than
        // lost.
        foreach (array_keys($shares) as $key) {
            $shares[$key] = $total;
            break;
        }

        return $shares;
    }

    $remainders = array();
    $order = array();
    $allocated = 0;

    foreach ($weights as $key => $weight) {
        $exact = ($total * (int) $weight) / $sum;
        $floor = (int) floor($exact);
        $shares[$key] = $floor;
        $remainders[$key] = $exact - $floor;
        $order[$key] = count($order);
        $allocated += $floor;
    }

    $left = $total - $allocated;

    if ($left !== 0) {
        // Largest remainder first, equal ones in their own order.
        $keys = array_keys($remainders);
        usort($keys, function ($a, $b) use ($remainders, $order) {
            if ($remainders[$a] == $remainders[$b]) {
                return $order[$a] - $order[$b];
            }
            return ($remainders[$a] < $remainders[$b]) ? 1 : -1;
        });

        if ($left < 0) {
            $keys = array_reverse($keys);
        }

        $step = ($left > 0) ? 1 : -1;

        for ($index = 0; $left !== 0; $index++) {
            $shares[$keys[$index % count($keys)]] += $step;
            $left -= $step;
        }
    }

    return $shares;
}

/**
 * The tax an order charges on its lines once the order discount is off.
 *
 * The discount is shared over the lines in proportion to their amounts
 * (pg_tax_spread(), the share the order's invoice gives each line) and the
 * tax is taken again per rate on what is left of them (pg_tax_by_rate()), so
 * the order's tax is the one its invoice and an e-document provider come to.
 * Without a discount it is the lines' own tax, which update_order_item_taxes()
 * took per rate already. A line whose rate was not kept (one placed before
 * order_items.tax_rate, or with tax switched off) cannot be taxed again; the
 * tax is then lowered by the discount's share of the subtotal. A line marked
 * 'donation' takes no share and keeps its tax (pg_order_discount_shares()).
 * Never below zero; the discount counts up to the other lines' subtotal.
 *
 * @param array $lines     key => ['amount' => int minor units, 'rate' => float|string|null, 'tax' => int,
 *                         'donation' => bool],
 *                         the lines charged today in the order of their ids
 * @param int   $discount  the order discount charged today, minor units
 * @param int   $step      the order currency's smallest unit in hundredths (pg_tax_by_rate())
 * @param mixed $include   whether the amounts hold their tax (pg_order_include_tax())
 * @return int
 */
function pg_order_charged_tax($lines, $discount, $step = 1, $include = 0)
{
    $amounts = array();
    $subtotal = array_sum(pg_order_discount_amounts($lines));
    $tax = 0;
    $donation_tax = 0;
    $rated = true;

    foreach ((array) $lines as $key => $line) {
        $amounts[$key] = (int) ($line['amount'] ?? 0);
        $tax += (int) ($line['tax'] ?? 0);

        if (!empty($line['donation'])) {
            $donation_tax += (int) ($line['tax'] ?? 0);
        }

        if (!isset($line['rate']) || ($line['rate'] === '')) {
            $rated = false;
        }
    }

    $tax = max(0, $tax);
    $discount = min((int) $discount, $subtotal);

    if (($discount <= 0) || ($subtotal <= 0)) {
        return $tax;
    }

    if (!$rated) {
        // A marketplace's line came with the tax its own discount left.
        if (pg_order_discount_own($lines)) {
            return $tax;
        }

        $less = (int) round(max(0, $tax - $donation_tax) * ($discount / $subtotal));

        return max(0, $tax - (((int) $step > 1) ? pg_round_to_step($less, $step) : $less));
    }

    $shares = pg_order_discount_shares($discount, $lines);
    $taxed = array();

    foreach ($lines as $key => $line) {
        $taxed[$key] = array('amount' => $amounts[$key] - $shares[$key], 'rate' => (float) $line['rate']);
    }

    return max(0, array_sum(pg_tax_lines_by_rule($include, $taxed, $step)));
}

/**
 * pg_order_charged_tax() line by line: the tax each line carries once the
 * order discount is off, for exports whose lines must add up to the order.
 *
 * The same rule: the discount is shared over the lines by their amounts
 * (pg_tax_spread()) and the tax taken again per rate on what is left
 * (pg_tax_by_rate()); lines without a kept rate share the lowered tax out by
 * their own tax. A line marked 'alone' (a recurring line not charged with the
 * order) keeps its own tax and takes no share, nor does one marked
 * 'donation' (pg_order_discount_shares()). Without a discount the lines
 * keep their tax. When $order_tax is given and the lines end a rounding step
 * away from it (a minor unit per taxed line, as the ERP's order bridge
 * allows), the difference goes to the lines holding tax; a wider gap is left
 * as it is, as the order's own figures then disagree.
 *
 * @param array    $lines      key => ['amount' => int, 'rate' => float|string|null, 'tax' => int, 'alone' => bool,
 *                             'donation' => bool]
 * @param int      $discount   the order discount, minor units
 * @param int|null $order_tax  orders.tax, minor units
 * @param int      $step       the order currency's smallest unit in hundredths: whole units, as
 *                             pg_order_charged_tax() charged them, unless the order was charged
 *                             in hundredths (pg_money_step_kept())
 * @param mixed    $include    whether the amounts hold their tax (orders.prices_include_tax)
 * @return array  key => int, in the order given
 */
function pg_order_line_charged_taxes($lines, $discount, $order_tax = null, $step = 1, $include = 0)
{
    $step = pg_money_step_kept($step, array_merge(array((int) $order_tax), array_column((array) $lines, 'tax')));
    $taxes = array();
    $charged = array();

    foreach ((array) $lines as $key => $line) {
        $taxes[$key] = (int) ($line['tax'] ?? 0);
        if (empty($line['alone'])) {
            $charged[$key] = $line;
        }
    }

    $amounts = array();
    $own = array();
    $donation_tax = 0;
    $subtotal = array_sum(pg_order_discount_amounts($charged));
    $rated = true;

    foreach ($charged as $key => $line) {
        $amounts[$key] = (int) ($line['amount'] ?? 0);
        if (empty($line['donation'])) {
            $own[$key] = max(0, (int) ($line['tax'] ?? 0));
        } else {
            $donation_tax += (int) ($line['tax'] ?? 0);
        }
        if (!isset($line['rate']) || ($line['rate'] === '')) {
            $rated = false;
        }
    }

    $discount = min((int) $discount, $subtotal);

    if ($charged && ($discount > 0) && ($subtotal > 0)) {
        if ($rated) {
            $shares = pg_order_discount_shares($discount, $charged);
            $taxed = array();
            foreach ($charged as $key => $line) {
                $taxed[$key] = array('amount' => $amounts[$key] - $shares[$key], 'rate' => (float) $line['rate']);
            }
            foreach (pg_tax_lines_by_rule($include, $taxed, $step) as $key => $tax) {
                $taxes[$key] = $tax;
            }
        } else {
            foreach (pg_tax_spread(pg_order_charged_tax($charged, $discount, $step, $include) - $donation_tax, $own, $step) as $key => $tax) {
                $taxes[$key] = $tax;
            }
        }
    }

    if ($order_tax !== null) {
        $holding = array();
        foreach ($charged as $key => $line) {
            if ($taxes[$key] > 0) {
                $holding[$key] = $taxes[$key];
            }
        }
        $residual = (int) $order_tax - array_sum($taxes);
        if (($residual !== 0) && $holding && (abs($residual) <= (count($holding) + 1) * $step)) {
            foreach (pg_tax_spread($residual, $holding, $step) as $key => $share) {
                $taxes[$key] += $share;
            }
        }
    }

    return $taxes;
}

/**
 * pg_order_charged_tax() for order lines given by id, read from the order:
 * for the pages that show an order's totals while drawing its lines.
 *
 * @param int[] $item_ids  the order_items charged today
 * @param int   $discount  minor units
 * @return int
 */
function pg_order_items_charged_tax($item_ids, $discount)
{
    $ids = array_values(array_filter(array_map('intval', (array) $item_ids)));

    if (!$ids) {
        return 0;
    }

    $with_rate = pg_schema_has('order_items', 'tax_rate');
    $lines = array();
    $order_id = 0;

    foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.price, order_items.quantity, order_items.tax_total"
        . ($with_rate ? ", order_items.tax_rate" : "") . ", products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.id IN (" . implode(', ', $ids) . ")
        ORDER BY order_items.id") as $item) {
        $order_id = (int) $item['order_id'];
        $lines[(int) $item['id']] = array(
            'amount' => (int) $item['price'] * max(1, (int) $item['quantity']),
            'rate' => $with_rate ? $item['tax_rate'] : null,
            'tax' => (int) $item['tax_total'],
            'donation' => ($item['selection_type'] === 'donation'),
        );
    }

    return pg_order_charged_tax(pg_order_discount_order_lines($lines, $order_id), $discount, pg_order_money_step($order_id), pg_order_include_tax($order_id));
}

/**
 * The smallest unit of an order's currency in stored hundredths
 * (pg_market_cart_step()): 100 for an order of a market in a currency
 * without decimals, 1 for any other order.
 *
 * @param int $order_id
 * @return int
 */
function pg_order_money_step($order_id)
{
    return (((int) $order_id > 0) && function_exists('pg_market_cart_step')) ? pg_market_cart_step((int) $order_id) : 1;
}

/**
 * The order discount, tax and total an order's page shows (the order view in
 * My Account, the receipt page and e-mail), in minor units.
 *
 * A placed order shows what it was charged: submit_order() writes the
 * discount, tax and total to the order, and the order history, the panel and
 * the order view widget read them there. The session's order_discount is the
 * visitor's cart's, worked out by apply_offers_to_cart(); it is shown only on
 * that cart while it is not placed, whose tax and total the page works out
 * from its lines (null here). Any other unplaced order, a cart saved on the
 * account, has no discount until it is opened as the cart again.
 *
 * @param array      $order    the orders row: id, status, discount, tax, total
 * @param array|null $session  $_SESSION['ecommerce']: order_id, order_discount
 * @return array  ['discount' => int, 'tax' => int|null, 'total' => int|null]
 */
function pg_order_page_figures($order, $session)
{
    if ((string) ($order['status'] ?? 'incomplete') !== 'incomplete') {
        return array(
            'discount' => (int) ($order['discount'] ?? 0),
            'tax' => (int) ($order['tax'] ?? 0),
            'total' => (int) ($order['total'] ?? 0),
        );
    }

    $discount = 0;
    $cart_id = (int) ($session['order_id'] ?? 0);

    if (($cart_id > 0) && ($cart_id === (int) ($order['id'] ?? 0))) {
        $discount = max(0, (int) round((float) ($session['order_discount'] ?? 0)));
    }

    return array('discount' => $discount, 'tax' => null, 'total' => null);
}

/**
 * The tax of each of an order's lines, as the checkout writes it
 * (update_order_item_taxes()).
 *
 * The lines charged together, when the order is placed, take their tax per
 * rate on their sum (pg_tax_by_rate()): the way the order's invoice and an
 * e-document provider take it. A line charged on its own takes its own tax
 * alone - a recurring line that starts later, whose payments are taken one by
 * one (pg_order_line_charged_today()), and one that is not charged at all.
 * The lines go in the order of their ids, as the order's invoice reads them,
 * so a rate's minor unit left over by the spread lands on the same line there.
 *
 * @param array $lines  id => ['amount' => int minor units, 'rate' => float percent, 'alone' => bool]
 * @param int   $step   the order currency's smallest unit in hundredths (pg_tax_by_rate())
 * @param mixed $include whether the amounts hold their tax (pg_order_include_tax())
 * @return array  id => int, in the order of the ids
 */
function pg_order_line_taxes($lines, $step = 1, $include = 0)
{
    $lines = (array) $lines;
    ksort($lines);
    $together = array();
    $taxes = array();

    foreach ($lines as $id => $line) {
        if (!empty($line['alone'])) {
            $taxes[$id] = pg_tax_lines_by_rule($include, array($id => $line), $step)[$id];
        } else {
            $together[$id] = $line;
        }
    }

    foreach (pg_tax_lines_by_rule($include, $together, $step) as $id => $tax) {
        $taxes[$id] = $tax;
    }

    ksort($taxes);

    return $taxes;
}

/**
 * Whether an order's shipping and surcharges hold tax: the checkout adds none
 * to them, and on the order's invoice the tax is inside the amount charged, at
 * the goods' rate. Where VAT applies the charge for delivering goods is part of
 * the supply and is taxed with them; a United States store's checkout collects
 * sales tax on the goods alone, so there the charges are left untaxed unless
 * the settings say otherwise (config.erp_shipping_tax: 'included', 'none', or
 * empty for the store's country to decide). The ERP asks the same
 * (erp_shipping_taxed()). Read once per request.
 *
 * @return bool
 */
function pg_order_charges_taxed()
{
    static $taxed = null;

    if ($taxed === null) {
        $setting = pg_schema_has('config', 'erp_shipping_tax')
            ? trim((string) db_value("SELECT erp_shipping_tax FROM config LIMIT 1"))
            : '';

        if (($setting === 'included') || ($setting === 'none')) {
            $taxed = ($setting === 'included');
        } else {
            $country = strtoupper(trim((string) db_value("SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1")));
            $taxed = ($country !== 'US');
        }
    }

    return $taxed;
}

/**
 * Whether the checkout keeps the total of every rate on its orders one that
 * the tax, taken on the whole, can reach (pg_order_charges_reachable()): the
 * store invoices its orders in the ERP, or sends them to Paraşüt from the
 * order screen without it (parasut_order_buttons_on(); those invoices carry
 * the ERP's lines, parasut_create_invoice()), charges tax, and its shipping
 * and surcharges hold tax (pg_order_charges_taxed()).
 *
 * @return bool
 */
function pg_order_charges_settle_rates()
{
    $invoiced = defined('ERP_ENABLED') && ERP_ENABLED;

    if (!$invoiced) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');
        $invoiced = parasut_order_buttons_on();
    }

    return $invoiced
        && defined('ECOMMERCE_TAX') && (ECOMMERCE_TAX == true)
        && pg_order_charges_taxed();
}

/**
 * The amount before tax that comes to a total once the tax at the rate is
 * taken on the whole of it, rounded half away from zero; null when no amount
 * does. There is one at most: a minor unit more on the amount puts one or two
 * on the total, so at 20% one total in six (57.93) is never reached. The ERP's
 * erp_rate_amount(), here for the checkout, which runs without the ERP.
 *
 * @param int   $total  minor units, tax included
 * @param float $rate   percent
 * @return int|null
 */
function pg_tax_rate_amount($total, $rate)
{
    $total = (int) $total;
    $near = (int) round($total * 100 / (100 + (float) $rate));

    foreach (array($near, $near - 1, $near + 1) as $amount) {
        if (($amount >= 0) && (($amount + pg_tax_apply_rate($amount, $rate)) === $total)) {
            return $amount;
        }
    }

    return null;
}

/**
 * How a charge holding tax is shared between the rates of an order's goods.
 *
 * In proportion to what the goods of each rate come to after the order
 * discount (pg_tax_spread()). Where a rate's share would leave its total one
 * the tax, taken on the whole, never reaches (pg_tax_rate_amount()), a minor
 * unit of the charge goes to the first other rate whose total stays one it
 * reaches with it, else comes from the first that stays reachable without
 * it: one total in six is out of reach at 20%, never two in a row, so with a
 * second rate there is always a way. With a single rate nothing moves; the
 * checkout then lowers the charge (pg_order_charges_reachable()). The order's
 * invoice shares its charges this way (erp_order_charge_lines()).
 *
 * @param int   $gross   minor units, tax inside
 * @param array $groups  rate key => ['rate' => float percent, 'net' => int, what the goods of the rate
 *                       come to after the discount, above zero, 'total' => int, the rate's lines so
 *                       far with their tax], in the order the rates first appear on the lines
 * @return array  rate key => int minor units, adding up to $gross
 */
function pg_order_charge_shares($gross, $groups)
{
    $weights = array();

    foreach ($groups as $key => $group) {
        $weights[$key] = (int) $group['net'];
    }

    $shares = pg_tax_spread((int) $gross, $weights);

    if (count($groups) < 2) {
        return $shares;
    }

    $fits = function ($key, $share) use ($groups) {
        $rate = (float) $groups[$key]['rate'];

        return ($rate <= 0) || ($share <= 0) || (pg_tax_rate_amount((int) $groups[$key]['total'] + $share, $rate) !== null);
    };

    foreach (array_keys($groups) as $key) {
        if ($fits($key, $shares[$key])) {
            continue;
        }

        foreach (array_keys($groups) as $other) {
            if (($other !== $key) && $fits($other, $shares[$other] + 1)) {
                $shares[$key]--;
                $shares[$other]++;
                continue 2;
            }
        }

        foreach (array_keys($groups) as $other) {
            if (($other !== $key) && ($shares[$other] > 0) && $fits($other, $shares[$other] - 1)) {
                $shares[$key]++;
                $shares[$other]--;
                continue 2;
            }
        }
    }

    return $shares;
}

/**
 * The charges an order adds to its lines - the shipping, then the card
 * surcharge - each lowered by the fewest minor units that leave the total of
 * every rate one the tax, taken on the whole, can reach.
 *
 * A charge holding tax is shared on the order's invoice between the rates of
 * the goods (pg_order_charge_shares()), and its tax is taken with the goods of
 * the rate on their sum (erp_order_charge_lines()), the way an e-document provider
 * takes it. Some totals no amount reaches: 39.95 with 7.99 of tax and
 * shipping 9.99 come to 57.93, which no amount at 20% does. The shipping is
 * then charged at 9.98: the customer never pays more than the page showed,
 * and the invoice is the payment. A minor unit off is all it ever takes in
 * practice; the first of ten that serves is taken, else the charge stays as
 * it is. Lines without a kept rate leave the charges alone. The shipping of a
 * recipient who pays no tax beside goods that are taxed holds none
 * (pg_order_shipping_apart()): it is set aside, and the rest of the shipping
 * is not shared with that recipient's goods, which are all at 0. Nor is it
 * shared with the lines sent to nobody ('unsent') beside goods that are sent.
 * Where the discount leaves nothing of any line the charges are shared by what
 * the lines came to before it ('whole', pg_order_charge_whole_groups()).
 *
 * @param array $lines     key => ['amount' => int minor units, 'rate' => float|string|null, 'donation' => bool,
 *                         'apart' => int, on the lines of such a recipient alone,
 *                         'unsent' => true and 'whole' => int, on the lines pg_order_shipping_apart() marks],
 *                         the lines charged today in the order of their ids
 * @param int   $discount  the order discount charged today, minor units
 * @param array $charges   name => int minor units, tax inside, in the order they are settled
 * @param int   $step      the order currency's smallest unit in hundredths: above 1 (a
 *                         currency without decimals) the charges stay as they are, as a
 *                         minor unit lower would leave a fraction of a unit
 * @param mixed $include   whether the amounts hold their tax (pg_order_include_tax())
 * @return array  name => int, as they are charged
 */
function pg_order_charges_reachable($lines, $discount, $charges, $step = 1, $include = 0)
{
    $charged = array_map('intval', (array) $charges);

    if ((int) $step > 1) {
        return $charged;
    }
    $amounts = array();

    foreach ((array) $lines as $key => $line) {
        if (!isset($line['rate']) || ($line['rate'] === '')) {
            return $charged;
        }

        $amounts[$key] = (int) ($line['amount'] ?? 0);
    }

    $shares = pg_order_discount_shares($discount, $lines);

    // What the lines of each rate come to after the discount with their tax
    // as the checkout takes it (pg_tax_by_rate(): once on the sum of a rate's
    // lines): the rates' totals the invoice starts from. The rates a charge
    // is shared by are those whose lines come to something, in the order they
    // first do so.
    $nets = array();

    foreach ((array) $lines as $key => $line) {
        $nets[$key] = array('amount' => $amounts[$key] - (int) ($shares[$key] ?? 0), 'rate' => max(0, (float) $line['rate']));
    }

    $taxes = pg_tax_lines_by_rule($include, $nets);
    $totals = array();
    $groups = array();
    $unsent = array();

    foreach ($nets as $key => $net) {
        $group = number_format($net['rate'], 3, '.', '');
        $totals[$group] = ($totals[$group] ?? 0) + $net['amount'] + pg_order_tax_added($include, $taxes[$key]);

        if ($net['amount'] > 0) {
            if (!isset($groups[$group])) {
                $groups[$group] = array('rate' => $net['rate'], 'net' => 0, 'total' => 0);
            }

            $without_tax = pg_line_amount_without_tax($include, $net['amount'], $taxes[$key]);
            $groups[$group]['net'] += $without_tax;

            if (!empty($lines[$key]['unsent'])) {
                $unsent[$group] = ($unsent[$group] ?? 0) + $without_tax;
            }
        }
    }

    $apart = array_intersect_key($nets, array_filter((array) $lines, function ($line) {
        return isset($line['apart']);
    }));
    $apart_net = array_sum(array_map(function ($net) {
        return max(0, $net['amount']);
    }, $apart));

    if (!$groups) {
        list($groups, $apart_net, $unsent) = pg_order_charge_whole_groups((array) $lines);
    }

    if (!$groups) {
        return $charged;
    }

    foreach (array_keys($groups) as $group) {
        $groups[$group]['total'] = $totals[$group];
    }

    foreach ($charged as $name => $gross) {
        $parts = array();
        $aside = 0;
        $every = $groups;

        if (($name === 'shipping') && ($apart || $unsent)) {
            $aside = min($gross, (int) array_sum(array_column((array) $lines, 'apart')));
            $gross -= $aside;
            $charged[$name] = $gross;
            $groups = pg_order_charge_shipping_groups($groups, $apart_net, $unsent);
        }

        for ($less = 0; ($less <= 10) && ($less < $gross); $less++) {
            $parts = pg_order_charge_shares($gross - $less, $groups);
            $reached = true;

            foreach ($parts as $group => $part) {
                if (($part > 0) && ($groups[$group]['rate'] > 0)
                    && (pg_tax_rate_amount($groups[$group]['total'] + $part, $groups[$group]['rate']) === null)) {
                    $reached = false;
                    break;
                }
            }

            if ($reached) {
                $charged[$name] = $gross - $less;
                break;
            }
        }

        if ($charged[$name] > 0) {
            if (array_sum($parts) !== $charged[$name]) {
                $parts = pg_order_charge_shares($charged[$name], $groups);
            }

            foreach ($parts as $group => $part) {
                $every[$group]['total'] += $part;
            }
        }

        $charged[$name] += $aside;
        $groups = $every;
    }

    return $charged;
}

/**
 * The rates' groups the charges of an order are shared by when its discount
 * left nothing of any line: by what the lines came to before it. The charges
 * are a price that goes along with the goods, so they keep the goods' rates
 * when the goods come free. Pure.
 *
 * @param array $lines  of ['rate', 'whole' => int (pg_orders_shipping_apart()), 'apart', 'unsent']
 * @return array  [rate key => ['rate', 'net', 'total' => 0], what the goods of the recipients apart
 *                come to, rate key => what the lines sent to nobody come to]; no groups for lines
 *                without the mark
 */
function pg_order_charge_whole_groups(array $lines)
{
    $groups = array();
    $apart = 0;
    $unsent = array();

    foreach ($lines as $line) {
        $whole = (int) ($line['whole'] ?? 0);

        if ($whole <= 0) {
            continue;
        }

        $rate = max(0, (float) $line['rate']);
        $key = number_format($rate, 3, '.', '');
        $groups[$key] = array('rate' => $rate, 'net' => ($groups[$key]['net'] ?? 0) + $whole, 'total' => 0);
        $apart += isset($line['apart']) ? $whole : 0;

        if (!empty($line['unsent'])) {
            $unsent[$key] = ($unsent[$key] ?? 0) + $whole;
        }
    }

    return array($groups, $apart, $unsent);
}

/**
 * What lines weigh when nothing is left of them: what they came to before the
 * discount, each the same where that is nothing either (goods without a
 * price). Pure.
 *
 * @param array $amounts  key => int minor units without tax
 * @return array  key => int
 */
function pg_order_charge_whole_weights(array $amounts)
{
    $weights = array_map(function ($amount) {
        return max(0, (int) $amount);
    }, $amounts);

    return array_sum($weights) ? $weights : array_fill_keys(array_keys($weights), 1);
}

/**
 * The rates' groups less what some of their goods come to. Pure.
 *
 * @param array $groups rate key => ['rate', 'net', 'total']
 * @param array $nets   rate key => int, what those goods come to
 * @return array  the groups with something left
 */
function pg_order_charge_groups_without(array $groups, array $nets)
{
    foreach (array_intersect_key($nets, $groups) as $key => $net) {
        $groups[$key]['net'] -= (int) $net;

        if ($groups[$key]['net'] <= 0) {
            unset($groups[$key]);
        }
    }

    return $groups;
}

/**
 * The rates' groups the shipping is shared by: without the goods at 0 of the
 * recipients whose shipping holds no tax, and without the lines that are sent
 * to nobody (a gift card, a download) while a line that is sent comes to
 * something. Pure.
 *
 * @param array $groups rate key => ['rate', 'net', 'total']
 * @param int   $apart  what the goods of those recipients come to
 * @param array $unsent rate key => int, what the lines sent to nobody come to
 * @return array
 */
function pg_order_charge_shipping_groups(array $groups, $apart, array $unsent)
{
    $groups = pg_order_charge_groups_without($groups, array('0.000' => (int) $apart));

    return pg_order_charge_groups_without($groups, $unsent) ?: $groups;
}

/**
 * pg_order_charges_reachable() for order lines given by id, read from the
 * order with the rate each was taxed at: for the pages that show an order's
 * totals while drawing its lines.
 *
 * @param int[] $item_ids  the order_items charged today
 * @param int   $discount  the order discount charged today, minor units
 * @param array $charges   name => int minor units, tax inside, in the order they are settled
 * @return array  name => int, as they are charged
 */
function pg_order_items_charges_reachable($item_ids, $discount, $charges)
{
    $ids = array_values(array_filter(array_map('intval', (array) $item_ids)));

    if (!$ids || !pg_schema_has('order_items', 'tax_rate')) {
        return array_map('intval', (array) $charges);
    }

    $lines = array();
    $order_id = 0;

    foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.price, order_items.quantity,
            order_items.tax_rate, products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.id IN (" . implode(', ', $ids) . ")
        ORDER BY order_items.id") as $item) {
        $order_id = (int) $item['order_id'];
        $lines[(int) $item['id']] = array(
            'amount' => (int) $item['price'] * max(1, (int) $item['quantity']),
            'rate' => $item['tax_rate'],
            'donation' => ($item['selection_type'] === 'donation'),
        );
    }

    return pg_order_charges_reachable(pg_order_shipping_apart($order_id, pg_order_discount_order_lines($lines, $order_id), 'rate', $discount), $discount, $charges, pg_order_money_step($order_id), pg_order_include_tax($order_id));
}

/**
 * The instalment charge a card payment takes: the one the bank quoted,
 * lowered by the fewest minor units that leave the total of every rate one
 * the tax, taken on the whole, can reach (pg_order_charges_reachable(), after
 * the shipping and the surcharge as they are charged). Like those charges it
 * is shared between the goods' rates on the order's invoice, so with two
 * rates or more a minor unit moves to another rate instead; with one the
 * customer pays a minor unit less, and the invoice is still the payment.
 *
 * @param array $lines        the lines charged today, as pg_order_charges_reachable() takes them
 * @param int   $discount     the order discount charged today, minor units
 * @param array $charges      name => int minor units charged, tax inside: the shipping, the surcharge
 * @param int   $installment  the instalment charge the bank quoted, minor units
 * @param int   $step         the order currency's smallest unit in hundredths; in whole units it is
 *                            taken as quoted, like the other charges
 * @param mixed $include      whether the lines' amounts hold their tax (pg_order_include_tax())
 * @return int  the instalment charge to take
 */
function pg_order_installment_charge($lines, $discount, $charges, $installment, $step = 1, $include = 0)
{
    $installment = (int) $installment;

    if (($installment <= 0) || empty($lines)) {
        return $installment;
    }

    $charges = array_map('intval', (array) $charges);
    $charges['installment'] = $installment;

    return (int) pg_order_charges_reachable($lines, $discount, $charges, $step, $include)['installment'];
}

/**
 * Whether a line's row holds exactly the tax update_order_item_taxes() would
 * write to it. A column the database does not have yet is no difference; one
 * that is NULL is. Pure.
 *
 * @param array  $row       held_tax_total, held_tax and, where the columns
 *                          exist, held_tax_rate, held_tax_country and
 *                          held_tax_reason, as read
 * @param int    $tax_total
 * @param float  $rate
 * @param string $country   pg_tax_line_country()
 * @param string $reason    pg_order_tax_reason()
 * @return bool
 */
function pg_order_line_tax_held(array $row, $tax_total, $rate, $country, $reason = '')
{
    $written = array(
        'held_tax_total' => (string) (int) $tax_total,
        'held_tax' => '0',
        'held_tax_rate' => number_format((float) $rate, 3, '.', ''),
        'held_tax_country' => (string) $country,
        'held_tax_reason' => (string) $reason,
    );

    foreach (array_intersect_key($written, $row) as $column => $value) {
        if (($row[$column] === null) || ((string) $row[$column] !== $value)) {
            return false;
        }
    }

    return true;
}

/**
 * Takes the tax of every line of the session's order and writes it to
 * order_items.tax_total (and tax_rate) where the row holds another: a line
 * with a recipient on the recipient's address, a line without one on the
 * billing address. Its named parts are written beside it
 * (pg_order_line_tax_parts_save()).
 *
 * @param array $ship_to_addresses ship_to_id => [country, state] taken instead of the
 *                                 stored ship_tos address. The express order widget passes
 *                                 the address its form shows, to take the render-time tax
 *                                 on it before the visitor has submitted one; nothing is
 *                                 written to ship_tos, and submit_order() recomputes from
 *                                 the stored rows. Empty for every other caller.
 */
function update_order_item_taxes($ship_to_addresses = array())
{
    // The shipping of a recipient who pays no tax follows the same addresses.
    pg_order_tax_addresses($ship_to_addresses);
    // Where the prices hold their tax, a buyer the addresses leave without
    // tax is charged the price without the shop's.
    pg_cart_prices_settle((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $ship_to_addresses);

    // get information from order
    $query = "SELECT

                billing_state,

                billing_country,

                tax_exempt" . (function_exists('pg_vat_order_ready') && pg_vat_order_ready() ? ",

                vat_id" : "") . "

             FROM orders

             WHERE id = ?";
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);

    // $row is null when there is no order in the session yet.
    $billing_state = isset($row['billing_state']) ? $row['billing_state'] : '';
    $billing_country = isset($row['billing_country']) ? $row['billing_country'] : '';
    $tax_exempt = isset($row['tax_exempt']) ? $row['tax_exempt'] : '';
    // The tax-exempt box exempts the whole order; the reverse charge of a VAT
    // id VIES confirmed is decided per line (pg_vat_reverse_charge_lines()).
    $tax_mode = function_exists('pg_vat_order_tax_mode')
        ? pg_vat_order_tax_mode($tax_exempt, (string) ($row['vat_id'] ?? ''))
        : ($tax_exempt ? 'exempt' : 'taxed');
    // A certificate exempts the lines taxed in its place, not the order.
    $exempt_places = pg_checkout_exempt_places($tax_mode, (int) ($_SESSION['ecommerce']['order_id'] ?? 0));

    // The rate each line is charged at goes with its tax (order_items.tax_rate,
    // 11.0.59): the order's invoice prints it and takes the line's tax at it
    // again, and a rate worked back out of two rounded amounts can be wrong.
    $rate_sql = function ($rate) {
        return pg_schema_has('order_items', 'tax_rate')
            ? ", tax_rate = '" . number_format((float) $rate, 3, '.', '') . "'"
            : '';
    };
    // And the EU member state it was taxed in (order_items.tax_country,
    // 11.0.287), which the one-stop-shop report groups by.
    $country_sql = function ($country) {
        return pg_schema_has('order_items', 'tax_country')
            ? ", tax_country = '" . escape(pg_tax_line_country(pg_tax_switched_on(), false, $country, date('Y-m-d'))) . "'"
            : '';
    };
    // And why it is charged none (order_items.tax_reason), '' on a taxed line.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_reason.php');

    // if order is tax-exempt by the box, clear tax from all order items
    if (($tax_mode === 'exempt') && ($exempt_places === null)) {
        $query = "UPDATE order_items

                 SET tax_total = 0, tax = 0" . $rate_sql(0) . $country_sql('')
                    . pg_order_tax_reason_exempt_sql((int) ($_SESSION['ecommerce']['order_id'] ?? 0), $ship_to_addresses, date('Y-m-d')) . "

                 WHERE order_id = ?";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
        pg_order_line_tax_parts_save((int) ($_SESSION['ecommerce']['order_id'] ?? 0), array(), array());
        // else order is not tax-exempt, so we need to apply taxes to order items
    } else {
        // Each line's amount and the rate it is charged at, gathered over every
        // recipient, and whether it is charged with the order: the taxes are
        // then taken together (pg_order_line_taxes()).
        $lines = array();
        // What each line's row holds of its tax now.
        $held = array();
        $with_rate = pg_schema_has('order_items', 'tax_rate');
        $with_country = pg_schema_has('order_items', 'tax_country');
        $with_saved = pg_schema_has('order_items', 'saved_for_later');
        $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD
            && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
        $today = date('Y-m-d');
        // The billing address's zone rate; in no zone, an EU member state's
        // standard rate while Rates by the buyer's country is on, and that
        // state, whose list then gives a product's rate class its rate.
        $billing_list_country = '';
        $billing_address_tax_rate = pg_tax_rate_for_buyer_address($billing_country, $billing_state, $today, $billing_list_country);
        $with_class = pg_schema_has('products', 'tax_class');
        $site_country = (($tax_mode === 'reverse_charge') && function_exists('pg_erp_store_country')) ? (string) pg_erp_store_country() : '';
        // get all ship tos
        $query = "SELECT

                    DISTINCT order_items.ship_to_id,

                    ship_tos.state,

                    ship_tos.country

                 FROM order_items

                 LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id

                 WHERE order_items.order_id = ?

                 ORDER BY order_items.ship_to_id";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
        $ship_tos = array();
        // foreach ship to, add ship to to array
        while ($row = mysqli_fetch_assoc($result)) {
            $ship_tos[] = $row;
        }
        // loop through all ship tos
        foreach ($ship_tos as $ship_to) {
            // Cleared every pass so a recipient in no tax zone cannot inherit
            // the rate resolved for the previous one.
            $shipping_address_tax_rate = false;
            $shipping_list_country = '';
            $line_country = $billing_country;
            $line_state = $billing_state;
            // if this ship to is a real recipient, get tax rate for shipping address
            if ($ship_to['ship_to_id'] > 0) {
                $ship_to_address = isset($ship_to_addresses[(int) $ship_to['ship_to_id']])
                    ? $ship_to_addresses[(int) $ship_to['ship_to_id']]
                    : array('country' => $ship_to['country'], 'state' => $ship_to['state']);
                $shipping_address_tax_rate = pg_tax_rate_for_buyer_address((string) ($ship_to_address['country'] ?? ''), (string) ($ship_to_address['state'] ?? ''), $today, $shipping_list_country);
                $line_country = (string) ($ship_to_address['country'] ?? '');
                $line_state = (string) ($ship_to_address['state'] ?? '');
            }
            $line_mode = pg_tax_mode_at($tax_mode, $exempt_places, $line_country, $line_state);
            // get all order items for this ship to
            $query = "SELECT

                        order_items.id,

                        order_items.price,

                        order_items.quantity,

                        order_items.recurring_start_date,

                        order_items.tax_total AS held_tax_total,

                        order_items.tax AS held_tax," . ($with_rate ? "

                        order_items.tax_rate AS held_tax_rate," : "") . ($with_country ? "

                        order_items.tax_country AS held_tax_country," : "") . (pg_order_tax_reason_ready() ? "

                        order_items.tax_reason AS held_tax_reason," : "") . ($with_saved ? "

                        order_items.saved_for_later," : "") . "

                        products.taxable,

                        products.tax_rate," . ($with_class ? "

                        products.tax_class," : "") . "

                        products.recurring,

                        products.start

                     FROM order_items

                     LEFT JOIN products ON order_items.product_id = products.id

                     WHERE order_id = ? AND ship_to_id = ?";
            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $ship_to['ship_to_id'])) or output_error(lang('Query failed.'));
            $order_items = array();
            // foreach order item for this ship to, add order item to array
            while ($row = mysqli_fetch_assoc($result)) {
                $order_items[] = $row;
            }
            // A line with a recipient is taxed on the recipient's address,
            // one without on the billing address.
            $zone_rate = ($ship_to['ship_to_id'] > 0) ? $shipping_address_tax_rate : $billing_address_tax_rate;
            $list_country = ($ship_to['ship_to_id'] > 0) ? $shipping_list_country : $billing_list_country;

            foreach ($order_items as $order_item) {
                // The zone says whether tax is due, the product at what rate
                // (pg_order_line_tax_rate(), the counter sale's rule too; its
                // rate class where the EU list sets the rate). The
                // base is the whole line, not one unit: rounding a unit and then
                // multiplying gives a different answer above quantity one.
                $line_quantity = max(1, (int) $order_item['quantity']);
                $held[(int) $order_item['id']] = $order_item;
                $lines[(int) $order_item['id']] = array(
                    'amount' => (int) $order_item['price'] * $line_quantity,
                    'country' => ($line_mode === 'exempt') ? '' : $line_country,
                    'ship_to_id' => (int) $ship_to['ship_to_id'],
                    // Whose zone's named taxes the line's tax is split over.
                    'place' => array((string) $line_country, (string) $line_state),
                    'rate' => pg_buyer_line_tax_rate($order_item, $line_mode, (int) $ship_to['ship_to_id'], $line_country, $site_country, $zone_rate, $list_country, $today, pg_tax_switched_on()),
                    // A line saved for later is no part of the sale.
                    'alone' => !empty($order_item['saved_for_later'])
                        || !pg_order_line_charged_today($order_item['recurring'], $order_item['recurring_start_date'], $order_item['start'], $today, $clearcommerce),
                );
                $lines[(int) $order_item['id']]['reason'] = pg_order_tax_reason($order_item, array('tax_on' => pg_tax_switched_on(), 'rate' => $lines[(int) $order_item['id']]['rate'],
                    'mode' => $line_mode, 'ship_to_id' => (int) $ship_to['ship_to_id'], 'country' => $line_country, 'site_country' => $site_country,
                    'zone_rate' => $zone_rate, 'list_country' => $list_country, 'date' => $today));
            }
        }

        // Under the reverse charge a line delivered outside the seller's
        // country, or without a recipient, is charged no tax.
        if ($tax_mode === 'reverse_charge') {
            $lines = pg_vat_reverse_charge_lines($lines, $tax_mode, $site_country);
        }

        // tax is left at zero. It held the unit amount and is no longer
        // written, so anything still reading it shows nothing rather than
        // quietly multiplying a line amount by the quantity again.
        $taxed_order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
        $taxes = pg_order_line_taxes($lines, pg_order_money_step($taxed_order_id), pg_order_include_tax($taxed_order_id));

        foreach ($lines as $id => $line) {
            // A page that only shows the cart again works out what the row
            // holds already: that is not written.
            if (pg_order_line_tax_held($held[$id], (int) $taxes[$id], $line['rate'], pg_tax_line_country(pg_tax_switched_on(), false, $line['country'], $today), $line['reason'])) {
                continue;
            }

            $query = "UPDATE order_items

                     SET tax_total = ?, tax = '0'" . $rate_sql($line['rate']) . $country_sql($line['country']) . pg_order_tax_reason_set_sql($line['reason']) . "

                     WHERE id = ?";
            $result = db_q($query, array((string) (int) $taxes[$id], (string) (int) $id)) or output_error(lang('Query failed.'));
        }

        pg_order_line_tax_parts_save($taxed_order_id, $lines, $taxes, pg_order_money_step($taxed_order_id));
    }
}
// Does this shopper meet the conditions an offer sets on them?
//
// offer_rules asks what is in the basket; these ask who is holding it. The
// rows live in offer_conditions, one offer's own, and an offer with none of
// them - which is nearly all of them - costs a single cached query per
// request.
//
// A visitor with no account passes "has never ordered": there is no order
// history to hold against them. "Registered in the last N days" needs a
// registration date, so it is false for a visitor with no account and for
// accounts made before the software started recording it (user_created = 0) -
// an offer for new customers must not fall out to everyone.
/**
 * The groups whose products count for an offer on product group $group_id:
 * the group itself and every group under it, however deep, variant sets
 * included. A group under it that is in the Recycle Bin gives none of its
 * products, but a live group below that one still counts. Pure.
 *
 * @param array $children parent group id => list of the group ids under it
 * @param array $binned   the groups in the Recycle Bin, keyed by id
 * @param int   $group_id
 * @return int[]
 */
function pg_offer_group_tree_ids($children, $binned, $group_id)
{
    $seen = array();
    $queue = array((int) $group_id);
    while ($queue) {
        $id = array_pop($queue);
        // A group that is its own ancestor would loop.
        if (isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        foreach ($children[$id] ?? array() as $child_id) {
            $queue[] = (int) $child_id;
        }
    }
    unset($binned[(int) $group_id]);
    return array_keys(array_diff_key($seen, $binned));
}

/**
 * The products an offer on each of these product groups reaches
 * (pg_offer_group_tree_ids()), products in the Recycle Bin left out. The
 * group tree is read once per request and each group's products once: the
 * discount loops ask for the same group on every order item they walk past.
 *
 * @param array $group_ids
 * @return array group id => list of product ids
 */
function pg_offer_products_by_group($group_ids)
{
    static $children = null;
    static $binned = array();
    static $cache = array();
    $wanted = array();
    foreach ((array) $group_ids as $group_id) {
        if ((int) $group_id > 0) {
            $wanted[(int) $group_id] = array();
        }
    }
    $new_ids = array_keys(array_diff_key($wanted, $cache));
    if ($new_ids) {
        if ($children === null) {
            $children = array();
            foreach ((array) db_items("SELECT id, parent_id, " . (pg_catalog_bin_ready() ? "recycled" : "'0' AS recycled") . " FROM product_groups") as $row) {
                $children[(int) $row['parent_id']][] = (int) $row['id'];
                if ((int) $row['recycled'] === 1) {
                    $binned[(int) $row['id']] = true;
                }
            }
        }
        $trees = array();
        $read = array();
        foreach ($new_ids as $group_id) {
            $trees[$group_id] = pg_offer_group_tree_ids($children, $binned, $group_id);
            $read += array_flip($trees[$group_id]);
        }
        $placed = array();
        foreach ((array) db_items(
            "SELECT products_groups_xref.product_group, products_groups_xref.product

            FROM products_groups_xref

            INNER JOIN products ON products.id = products_groups_xref.product

            WHERE (products_groups_xref.product_group IN (" . implode(',', array_keys($read)) . "))" . pg_catalog_bin_live_sql('products')) as $row) {
            $placed[(int) $row['product_group']][(int) $row['product']] = true;
        }
        foreach ($trees as $group_id => $tree_ids) {
            $products = array();
            foreach ($tree_ids as $tree_id) {
                $products += $placed[$tree_id] ?? array();
            }
            $cache[$group_id] = array_keys($products);
        }
    }
    return array_intersect_key($cache, $wanted);
}

// The products an offer on one product group, or on any of a list of groups,
// reaches, as a flat list of ids, each once (pg_offer_products_by_group()).
function pg_offer_group_products($group_ids)
{
    $by_group = pg_offer_products_by_group($group_ids);
    if (count($by_group) === 1) {
        return reset($by_group);
    }
    $products = array();
    foreach ($by_group as $product_ids) {
        $products += array_flip($product_ids);
    }
    return array_keys($products);
}

// Does this 'discount product' action apply to this cart item? The action
// names either one product or a product group; a group behaves as though every
// product in it and in the groups under it had been named by hand, and a
// product added to one of them later is in the campaign without the offer
// being edited.
function pg_offer_action_targets_product($offer_action, $product_id)
{
    $group_id = isset($offer_action['discount_product_group_id']) ? (int) $offer_action['discount_product_group_id'] : 0;
    if ($group_id > 0) {
        return in_array((int) $product_id, pg_offer_group_products($group_id));
    }
    return ($offer_action['discount_product_product_id'] == $product_id);
}

// Which way the action is aimed. Rows written before the column existed, and
// installations that have not run the upgrade, read as 'product', which is what
// they have always meant. The cheapest item has four stored values
// (pg_offer_cheapest_target_value()); all of them answer 'cheapest' here, and
// pg_offer_cheapest_options() tells them apart.
function pg_offer_action_target($offer_action)
{
    $target = isset($offer_action['discount_product_target']) ? (string) $offer_action['discount_product_target'] : '';
    if (in_array($target, array('cheapest', 'cheapest_each', 'cheapest_group', 'cheapest_group_each'), true)) {
        return 'cheapest';
    }
    return ($target === 'group') ? 'group' : 'product';
}

// The two switches of a "cheapest item" result, read from its stored target:
// 'repeat', one item for every full quantity the offer's rule asks instead of
// one in all, and 'group', the cheapest among the products the rule counts
// instead of the whole cart. Both are off for any other target. Pure.
function pg_offer_cheapest_options($offer_action)
{
    $target = isset($offer_action['discount_product_target']) ? (string) $offer_action['discount_product_target'] : '';
    return array(
        'repeat' => in_array($target, array('cheapest_each', 'cheapest_group_each'), true),
        'group'  => in_array($target, array('cheapest_group', 'cheapest_group_each'), true));
}

// The value offer_actions.discount_product_target (varchar(20)) holds for a
// "cheapest item" result with these switches. Pure.
function pg_offer_cheapest_target_value($repeat, $group)
{
    return 'cheapest' . ($group ? '_group' : '') . ($repeat ? '_each' : '');
}

// Whether a cart line is money in another form rather than an item: a donation
// (the amount the visitor typed) or a gift card, whose balance is the line's
// price (pg_order_gift_card_value()), so one freed by an offer is worth
// nothing. $line holds product_selection_type and product_gift_card. Pure.
function pg_offer_line_is_money($line)
{
    return (($line['product_selection_type'] ?? '') === 'donation') || ((int) ($line['product_gift_card'] ?? 0) === 1);
}

// The cheapest $units pieces the customer is paying for, out of $lines (id,
// price, quantity, added_by_offer, product_selection_type, product_gift_card),
// as cart line id => pieces of that line. Lines an offer put in the cart are
// skipped - a gift is already free, and discounting it again would let one
// offer eat another's - and so is money in another form
// (pg_offer_line_is_money()). A tie goes to the lowest row id so the same
// lines win every time the cart is recalculated. Empty when no line counts.
// Pure.
function pg_offer_cheapest_line_units($lines, $units)
{
    $paid = array_filter((array) $lines, 'pg_offer_line_is_paid_piece');
    usort($paid, function ($a, $b) {
        return ((int) $a['price'] <=> (int) $b['price']) ?: ((int) $a['id'] <=> (int) $b['id']);
    });
    $picked = array();
    foreach ($paid as $line) {
        if ($units <= 0) {
            break;
        }
        $take = min((int) $units, (int) $line['quantity']);
        if ($take > 0) {
            $picked[(int) $line['id']] = $take;
            $units -= $take;
        }
    }
    return $picked;
}

// Whether a cart line is an item the shopper pays for: not a line an offer
// added, not money in another form (pg_offer_line_is_money()) and not free.
// Pure.
function pg_offer_line_is_paid_piece($line)
{
    return ((int) $line['added_by_offer'] === 0) && ((int) $line['price'] > 0) && !pg_offer_line_is_money($line);
}

// The quantities an offer's rule asks, as a list of array('quantity' => N,
// 'products' => ids, or null when every product counts): the rule row's
// required products, and the "product group" and "cart quantity" conditions.
// Empty when the offer asks for no quantity.
function pg_offer_rule_counts($offer_id)
{
    $counts = array();
    $rule = db_item("SELECT offer_rules.id, offer_rules.required_quantity

        FROM offers

        INNER JOIN offer_rules ON offer_rules.id = offers.offer_rule_id

        WHERE offers.id = '" . e($offer_id) . "'");
    if ($rule) {
        $product_ids = array_map('intval', (array) db_values("SELECT product_id FROM offer_rules_products_xref WHERE offer_rule_id = '" . e($rule['id']) . "'"));
        if ($product_ids) {
            $counts[] = array('quantity' => max(1, (int) $rule['required_quantity']), 'products' => $product_ids);
        }
    }
    foreach (pg_offer_conditions($offer_id) as $condition) {
        if ($condition['type'] == 'cart quantity') {
            $counts[] = array('quantity' => max(1, (int) $condition['int_value']), 'products' => null);
        } elseif ($condition['type'] == 'product group') {
            $group_ids = array_filter(array_map('intval', explode(',', (string) $condition['text_value'])));
            $counts[] = array(
                'quantity' => max(1, (int) $condition['int_value']),
                'products' => $group_ids ? array_map('intval', pg_offer_group_products($group_ids)) : array());
        }
    }
    return $counts;
}

// How many times the paid pieces of $lines fill the quantities an offer's rule
// asks ($counts, pg_offer_rule_counts()): with several quantities, the one
// filled the fewest times decides. Never below 1, since the caller asks about
// an offer that applies, and 1 for a rule that asks for no more than one
// piece: repeating that would discount every piece in the cart. Pure.
function pg_offer_rule_times($counts, $lines)
{
    $times = null;
    $repeats = false;
    foreach ((array) $counts as $count) {
        $products = ($count['products'] === null) ? null : array_flip($count['products']);
        $pieces = 0;
        foreach ((array) $lines as $line) {
            if (pg_offer_line_is_paid_piece($line) && (($products === null) || isset($products[(int) $line['product_id']]))) {
                $pieces += (int) $line['quantity'];
            }
        }
        $filled = intdiv($pieces, max(1, (int) $count['quantity']));
        $times = ($times === null) ? $filled : min($times, $filled);
        $repeats = $repeats || ((int) $count['quantity'] >= 2);
    }
    return $repeats ? max(1, $times) : 1;
}

// The pieces a "cheapest item" result discounts, as cart line id => pieces.
// "Cheapest of the group" looks only at the products the rule names; a rule
// that names none (a quantity of the whole cart) counts them all. Pure.
function pg_offer_cheapest_pick($offer_action, $counts, $lines)
{
    $options = pg_offer_cheapest_options($offer_action);
    $units = $options['repeat'] ? pg_offer_rule_times($counts, $lines) : 1;
    if ($options['group']) {
        $named = null;
        foreach ((array) $counts as $count) {
            if ($count['products'] !== null) {
                $named = (array) $named + array_flip($count['products']);
            }
        }
        if ($named !== null) {
            $lines = array_filter((array) $lines, function ($line) use ($named) {
                return isset($named[(int) $line['product_id']]);
            });
        }
    }
    return pg_offer_cheapest_line_units($lines, $units);
}

// pg_offer_cheapest_pick() for an offer that applies to the current cart;
// empty for a result aimed at a product or a group. $ship_to_id: the pieces of
// that recipient alone, for an offer judged by each recipient's items
// (pg_offer_action_target_shippable()); 0 is the whole cart.
//
// Read fresh on every call, since the cart moves between two passes of one
// request. A line that already carries an offer's discount counts at the price
// it goes back to: get_best_offer_id() is also asked after the discounts are
// written, and a freed line, then at 0, would drop out of the count and make
// the same offer worth less than when it was applied.
function pg_offer_cheapest_units($offer_id, $offer_action, $ship_to_id = 0)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    if (($order_id <= 0) || (pg_offer_action_target($offer_action) != 'cheapest')) {
        return array();
    }
    $sql_recipient = ((int) $ship_to_id > 0) ? "AND (order_items.ship_to_id = '" . e($ship_to_id) . "')" : '';
    $lines = (array) db_items("SELECT

            order_items.id,
            order_items.product_id,
            order_items.price,
            order_items.quantity,
            order_items.added_by_offer,
            order_items.discounted_by_offer,
            products.price AS product_price,
            products.selection_type AS product_selection_type,
            products.gift_card AS product_gift_card

        FROM order_items

        LEFT JOIN products ON order_items.product_id = products.id

        WHERE (order_items.order_id = '" . e($order_id) . "') AND (order_items.added_by_offer = '0')" . pg_order_item_active_sql() . " $sql_recipient");
    $member_prices = null;
    foreach ($lines as $key => $line) {
        if (((int) $line['discounted_by_offer'] !== 1) || ($line['product_price'] === null)) {
            continue;
        }
        if ($member_prices === null) {
            $member_prices = pg_market_cart_member_prices(pg_erp_member_prices());
        }
        $lines[$key]['price'] = pg_offer_restored_line_price(pg_cart_line_offer_row($line), $member_prices) ?? $line['price'];
    }
    $options = pg_offer_cheapest_options($offer_action);
    return pg_offer_cheapest_pick($offer_action, ($options['repeat'] || $options['group']) ? pg_offer_rule_counts($offer_id) : array(), $lines);
}

// Does this product discount apply to this cart line? A cheapest-line target
// cannot answer from the product alone: $cheapest_units says which lines it
// takes (pg_offer_cheapest_units()).
function pg_offer_action_targets_item($offer_action, $order_item, $cheapest_units = array())
{
    // A donation is the amount the visitor typed: no product discount takes
    // it, even one that names the donation product.
    if (($order_item['product_selection_type'] ?? '') === 'donation') {
        return false;
    }
    if (pg_offer_action_target($offer_action) == 'cheapest') {
        return isset($cheapest_units[(int) $order_item['id']]);
    }
    return pg_offer_action_targets_product($offer_action, $order_item['product_id']);
}

// The unit price a line an offer discounted goes back to when
// apply_offers_to_cart() takes the discounts off before weighing the offers
// again: the member's agreed price (pg_erp_member_prices()) or the list price.
// null for a donation, which keeps its own price: the product's price is 0
// there, and putting it back threw away the amount the visitor typed.
function pg_offer_restored_line_price($order_item, $member_prices)
{
    if (($order_item['product_selection_type'] ?? '') === 'donation') {
        return null;
    }
    $product_id = (int) $order_item['product_id'];
    return isset($member_prices[$product_id]) ? pg_cart_line_price($order_item['id'] ?? 0, $member_prices[$product_id]['price']) : $order_item['product_price'];
}

// How many units of a cart line a product discount covers. "The cheapest item
// is free" frees the pieces picked on that line ($line_units, one unless the
// offer repeats), not every unit of it; a product or group target discounts
// the whole line.
function pg_offer_action_discounted_units($offer_action, $quantity, $line_units = 1)
{
    if (pg_offer_action_target($offer_action) == 'cheapest') {
        return min((int) $line_units, (int) $quantity);
    }
    return (int) $quantity;
}

// The unit price of a cart line when an offer discounts only some of its
// units: the cheapest item, or a gift taken from a line the shopper is already
// paying for. A line carries one unit price, so the discount on those units is
// spread over the whole line: one free item on a line of two charges each
// unit half. The spread price rounds down, so the line never costs more than
// its units at their own prices; the customer keeps at most quantity - 1
// minor units of the rounding. A line whose every unit is discounted gets the
// discounted price unchanged. $step: the cart currency's smallest unit in
// hundredths (pg_market_cart_step()); in a currency without decimals the
// price rounds down to a whole unit, so the line and the order total stay
// amounts a payment service charges.
function pg_offer_spread_unit_price($unit_price, $quantity, $discounted_unit_price, $discounted_units, $step = 1)
{
    $quantity = (int) $quantity;
    $discounted_units = (int) $discounted_units;
    if ($discounted_units >= $quantity) {
        return $discounted_unit_price;
    }
    if ($discounted_units <= 0) {
        return $unit_price;
    }
    $line_total = ((float) $unit_price * ($quantity - $discounted_units)) + (round((float) $discounted_unit_price) * $discounted_units);
    return pg_offer_unit_price_down($line_total / $quantity, $step);
}

// A spread unit price rounded down to the cart currency's smallest unit
// ($step in hundredths, 1 for a currency with decimals). Pure.
function pg_offer_unit_price_down($unit_price, $step = 1)
{
    $step = max(1, (int) $step);
    return (int) (floor((float) $unit_price / $step) * $step);
}

// The unit price of a cart line after a gift (an 'add product' result) is
// taken from it: $gift_units of the line are charged at $gift_unit_price,
// the rest stay at $paid_unit_price, the price the paid units stand at (list,
// member or a uniform product discount's price). Worked out from the line's
// total, $line_unit_price times the quantity, because that unit price may
// already be an average: "the cheapest item is free" or an earlier gift spread
// over the line (Y x3 at 10,00 with one free -> 666). Spreading a second gift
// from that average would count 666 as what a paid unit costs and lose part
// of the first discount; taking the gift's units off the total at the paid
// units' own price frees a second unit in full. The result rounds down, as
// pg_offer_spread_unit_price() does (at most quantity - 1 minor units per
// spread stay with the customer). A gift never raises the line's price, and
// one as large as a line without discounted units charges every unit the
// gift price. $step as in
// pg_offer_spread_unit_price(). $covered_units of the line already stand at
// $covered_unit_price ("the cheapest item" at a part of its price, for more
// than one piece): a gift takes the units at the paid price first, and one of
// those only for what is still paid on it.
function pg_offer_gift_line_unit_price($line_unit_price, $quantity, $paid_unit_price, $gift_unit_price, $gift_units, $step = 1, $covered_units = 0, $covered_unit_price = 0)
{
    $quantity = (int) $quantity;
    $gift_units = (int) $gift_units;
    $gift_unit_price = min((float) $gift_unit_price, (float) $paid_unit_price);
    if (($gift_units >= $quantity) && ((int) $covered_units <= 0)) {
        return (int) round(min($gift_unit_price, (float) $line_unit_price));
    }
    if ($gift_units <= 0) {
        return (int) round((float) $line_unit_price);
    }
    $taken = pg_offer_take_pieces(pg_offer_line_pieces($quantity, $paid_unit_price, $covered_units, $covered_unit_price), $gift_units, $gift_unit_price);
    return pg_offer_unit_price_down(max(0, ((float) $line_unit_price * $quantity) - $taken['off']) / $quantity, $step);
}

// The pieces of a cart line by the price they stand at: $covered_units at
// $covered_unit_price, the others at $paid_unit_price. Pure.
function pg_offer_line_pieces($quantity, $paid_unit_price, $covered_units = 0, $covered_unit_price = 0)
{
    $quantity = max(0, (int) $quantity);
    $covered_units = min($quantity, max(0, (int) $covered_units));
    return array(
        array('units' => $quantity - $covered_units, 'price' => (float) $paid_unit_price),
        array('units' => $covered_units, 'price' => (float) $covered_unit_price));
}

// Take $units pieces of a line at $unit_price each: the dearest pieces first,
// each once, and only for what is still paid on it, so a piece that already
// stands at or below $unit_price gives nothing. Answers the pieces as they
// then stand ('pieces') and what came off the line in all ('off'). Pure.
function pg_offer_take_pieces($pieces, $units, $unit_price)
{
    usort($pieces, function ($a, $b) {
        return $b['price'] <=> $a['price'];
    });
    $units = max(0, (int) $units);
    $unit_price = round((float) $unit_price);
    $left = array();
    $off = 0;
    foreach ($pieces as $piece) {
        $taken = min($units, $piece['units']);
        $units -= $taken;
        if ($taken > 0) {
            $price = min($piece['price'], $unit_price);
            $off += $taken * ($piece['price'] - $price);
            $left[] = array('units' => $taken, 'price' => $price);
        }
        if ($piece['units'] > $taken) {
            $left[] = array('units' => $piece['units'] - $taken, 'price' => $piece['price']);
        }
    }
    return array('pieces' => $left, 'off' => $off);
}

// The unit price of a paid cart line all of $gifts ('units', 'unit_price') are
// taken from. $line is the line before the first of them: 'unit_price',
// 'quantity', 'paid_unit_price', 'covered_units', 'covered_unit_price' as in
// pg_offer_gift_line_unit_price(), which answers for a single gift. Several
// gifts share the line's pieces (pg_offer_take_pieces()): one that finds no
// full-price piece left takes a discounted one for what is still paid on it.
// They are taken cheapest first, whatever order the offers were walked in, so
// the rounding of each spread falls the same way too. Pure.
function pg_offer_gifts_line_unit_price($line, $gifts, $step = 1)
{
    $gifts = array_values($gifts);
    if (count($gifts) == 1) {
        return pg_offer_gift_line_unit_price($line['unit_price'], $line['quantity'], $line['paid_unit_price'], $gifts[0]['unit_price'], $gifts[0]['units'], $step, $line['covered_units'], $line['covered_unit_price']);
    }
    $quantity = (int) $line['quantity'];
    $unit_price = (int) round((float) $line['unit_price']);
    if ($quantity <= 0) {
        return $unit_price;
    }
    usort($gifts, function ($a, $b) {
        return array((float) $a['unit_price'], (int) $b['units']) <=> array((float) $b['unit_price'], (int) $a['units']);
    });
    $pieces = pg_offer_line_pieces($quantity, $line['paid_unit_price'], $line['covered_units'], $line['covered_unit_price']);
    foreach ($gifts as $gift) {
        $taken = pg_offer_take_pieces($pieces, $gift['units'], $gift['unit_price']);
        $pieces = $taken['pieces'];
        $unit_price = pg_offer_unit_price_down(max(0, ($unit_price * $quantity) - $taken['off']) / $quantity, $step);
    }
    return $unit_price;
}

// How many units of a line stand at $covered_unit_price, out of the line's
// average unit price: the discount the whole line carries over the discount of
// one unit. The average is rounded down by less than one minor unit, so the
// nearest whole number is the count. Pure.
function pg_offer_covered_units($line_unit_price, $quantity, $paid_unit_price, $covered_unit_price)
{
    $off = (float) $paid_unit_price - (float) $covered_unit_price;
    if ($off <= 0) {
        return 0;
    }
    return max(0, min((int) $quantity, (int) round(((float) $paid_unit_price - (float) $line_unit_price) * (int) $quantity / $off)));
}

// The unit price a gift (an 'add product' result) is charged at: the product's
// price less the action's amount, or less its percentage (pg_percent_off()),
// in minor units. Never below zero: an amount larger than the price, or a
// price lowered after the offer was set up, would otherwise leave a line that
// takes money off the order. $step: the cart currency's smallest unit in
// hundredths (pg_market_cart_step()), whole units of a currency without
// decimals.
function pg_offer_gift_price($product_price, $discount_amount, $discount_percentage, $step = 1)
{
    if ($discount_amount != 0) {
        $price = $product_price - $discount_amount;
    } else {
        $price = pg_percent_off($product_price, $discount_percentage);
    }
    if ($price < 0) {
        $price = 0;
    }
    return ((int) $step > 1) ? pg_round_to_step((int) round($price), $step) : (int) round($price);
}

/**
 * The price of one unit a 'discount product' action leaves: the price less
 * the action's amount, or less its percentage (pg_percent_off()), in minor
 * units. An amount typed with a fraction (400.50) is rounded to the
 * currency's smallest unit before it is taken off, as the cart takes it
 * (pg_market_cart_amount_for()), so a product page, a quantity price and the
 * cart name one figure. Never below zero: a discount is at most the price.
 * Pure.
 *
 * @param int|string       $price
 * @param int|float|string $amount      0 for a percentage
 * @param int|float|string $percentage
 * @param int              $step        the currency's smallest unit in hundredths
 * @return int|float
 */
function pg_offer_product_discount_price($price, $amount, $percentage, $step = 1)
{
    $price = ($amount != 0)
        ? $price - pg_round_to_step($amount, $step)
        : pg_round_to_step(pg_percent_off($price, $percentage), $step);

    return max(0, $price);
}

// An action with nothing to discount is skipped before the cart is walked. A
// group target counts as "has a target" even when the group is empty today;
// the item loop simply finds nothing to discount.
function pg_offer_action_has_product_target($offer_action)
{
    if (pg_offer_action_target($offer_action) == 'cheapest') {
        return true;
    }
    if ((isset($offer_action['discount_product_group_id'])) && ((int) $offer_action['discount_product_group_id'] > 0)) {
        return true;
    }
    return (isset($offer_action['discount_product_id']) && ($offer_action['discount_product_id'] != ''));
}

// Order scope or recipient scope for a product discount. A product that is not
// shipped has no recipient, so the discount belongs to the order. A group
// answers with its products: if none of them ships, the group is in the same
// position as a single unshippable product. The cheapest item is looked for
// among each recipient's items, so it answers with the cart ($ship_tos, by id):
// 1 when a line of it goes to a recipient.
function pg_offer_action_target_shippable($offer_action, $ship_tos = array())
{
    if (pg_offer_action_target($offer_action) == 'cheapest') {
        return array_filter(array_keys((array) $ship_tos)) ? 1 : 0;
    }
    $group_id = isset($offer_action['discount_product_group_id']) ? (int) $offer_action['discount_product_group_id'] : 0;
    if ($group_id > 0) {
        $product_ids = pg_offer_group_products($group_id);
        if (!$product_ids) {
            return 0;
        }
        return (int) db_value("SELECT id FROM products

            WHERE (id IN ('" . implode("', '", array_map('e', $product_ids)) . "')) AND (shippable = '1')

            LIMIT 1") ? 1 : 0;
    }
    return isset($offer_action['discount_product_shippable']) ? (int) $offer_action['discount_product_shippable'] : 0;
}

// The groups of $ship_tos (by id) a product discount is judged for. The items
// that are not shipped stand under id 0, which is no recipient: asked about it,
// validate_offer() answers for the whole order, so "the cheapest item" of an
// offer judged by recipient leaves the group out. Pure.
function pg_offer_action_ship_tos($offer_action, $scope, $ship_tos)
{
    if (($scope == 'recipient') && (pg_offer_action_target($offer_action) == 'cheapest')) {
        unset($ship_tos[0]);
    }
    return $ship_tos;
}

// What the customer is shown for an offer in the cart's "Applied offers" list.
// The message is optional in the offer editor, and an offer without one used to
// print an empty bullet; the code is the next best thing the customer can
// recognise, since it is what they typed when the offer asks for a code.
function pg_offer_public_label($offer)
{
    if (!is_array($offer)) {
        return '';
    }
    $description = isset($offer['description']) ? trim((string) $offer['description']) : '';
    if ($description != '') {
        return $description;
    }
    return isset($offer['code']) ? trim((string) $offer['code']) : '';
}

// The offer_conditions rows of one offer. The table arrived with 2026.4.4, so
// an installation that has not run the upgrade answers with an empty list and
// every caller behaves as it did before. Rows do not change while a request
// runs, so they are read once per offer.
function pg_offer_conditions($offer_id)
{
    static $rows = array();
    static $table_exists = null;
    $offer_id = (int) $offer_id;
    if ($table_exists === null) {
        $table_exists = pg_schema_has('offer_conditions');
    }
    if (!$table_exists) {
        return array();
    }
    if (!isset($rows[$offer_id])) {
        $rows[$offer_id] = (array) db_items("SELECT type, int_value, text_value

            FROM offer_conditions

            WHERE offer_id = '" . e($offer_id) . "'");
    }
    return $rows[$offer_id];
}

// The contact groups the signed-in customer's contact is in, read once per
// customer per request. A user without a contact is in none.
function pg_offer_customer_contact_groups($user_id)
{
    static $cache = array();
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return array();
    }
    if (!isset($cache[$user_id])) {
        $contact_id = (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . e($user_id) . "'");
        $cache[$user_id] = ($contact_id > 0) ? array_map('intval', (array) db_values("SELECT contact_group_id FROM contacts_contact_groups_xref

            WHERE contact_id = '" . e($contact_id) . "'")) : array();
    }
    return $cache[$user_id];
}

// "The customer is in the contact group": $customer_groups is the list of
// pg_offer_customer_contact_groups(), null for a visitor who is not signed
// in, who never matches. A condition naming no group (0) matches nobody, and
// so does a deleted group: no contact is in it any more.
function pg_offer_contact_group_met($group_id, $customer_groups)
{
    $group_id = (int) $group_id;
    if (($group_id <= 0) || !is_array($customer_groups)) {
        return false;
    }
    return in_array($group_id, array_map('intval', $customer_groups), true);
}

/**
 * The offers whose "The customer is in the contact group" condition names
 * this group, by name (offers.code), in name order. Deleting the group sets
 * the condition to 0, so these offers then apply to nobody.
 *
 * @param int $id
 * @return string[]
 */
function pg_contact_group_offer_names($id)
{
    $id = (int) $id;

    if (($id < 1) || !pg_schema_has('offer_conditions')) {
        return array();
    }

    $result = db_q("SELECT DISTINCT offers.code FROM offer_conditions INNER JOIN offers ON offers.id = offer_conditions.offer_id WHERE (offer_conditions.type = 'contact group') AND (offer_conditions.int_value = ?) ORDER BY offers.code", array($id));
    $names = array();

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $names[] = (string) $row['code'];
        }
    }

    return $names;
}

/**
 * The sentence the Delete confirmation adds for the offers that will apply
 * to nobody: the first $shown names and the count of the rest. None for no
 * offer, so the plain warning stays. Pure; each entry is a lang() argument.
 *
 * @param string[] $names  From pg_contact_group_offer_names()
 * @param int $shown
 * @return array[]
 */
function pg_contact_group_delete_offer_sentences(array $names, $shown = 5)
{
    $names = array_values($names);
    $total = count($names);

    if ($total === 0) {
        return array();
    }

    $list = implode(', ', array_slice($names, 0, $shown));

    if ($total <= $shown) {
        return array(array(
            'string' => 'Offers that will apply to nobody once this contact group is deleted: {var:1}.',
            'vars' => array($list),
        ));
    }

    return array(array(
        'string' => 'Offers that will apply to nobody once this contact group is deleted: {var:1} and {var:2} more.',
        'vars' => array($list, $total - $shown),
    ));
}

/**
 * The SQL condition on the orders table for the earlier orders of one
 * customer, as the offers' "new customer" and "per customer" conditions
 * count them. A member's are the account's orders, the counter sales made to
 * the account's contact and the guest orders given with the account's e-mail
 * address; a guest's are every order whose billing address is the cart's,
 * whatever account the order carries, counter sales included. A counter sale
 * (type 'local') keeps the operator who rang it up in user_id and its buyer
 * in contact_id, so it is never the operator's own order. '' for nobody in
 * particular.
 *
 * Addresses are compared folded as pg_referral_fold_email() folds them: the
 * column's collation ignores letter case, the +tag and the Gmail dots are
 * taken off here. The LIKE prefixes in front only narrow the search, so that
 * the index on billing_email_address is read and not the whole table; for
 * Gmail they cover one dot between any of the first four characters.
 *
 * @param int    $user_id    the account, 0 for a guest
 * @param string $email      the account's address, or the guest's billing address
 * @param int    $contact_id the account's contact, 0 for none
 * @return string
 */
function pg_offer_customer_orders_sql($user_id, $email, $contact_id = 0)
{
    $user_id = (int) $user_id;
    $email = trim((string) $email);
    $who = '';
    if ($user_id > 0) {
        $who = "((orders.user_id = '" . $user_id . "') AND (orders.type <> 'local'))";
        if ((int) $contact_id > 0) {
            $who = "(" . $who . " OR ((orders.type = 'local') AND (orders.contact_id = '" . (int) $contact_id . "')" . pg_contact_since_sql('orders', $contact_id) . "))";
        }
    }
    if ($email === '') {
        return $who;
    }
    $folded = (strpos($email, '@') === false) ? '' : pg_referral_fold_email($email);
    if ($folded === '') {
        // Nothing to fold: compared as it is written.
        $address = "(" . pg_email_address_sql('orders.billing_email_address', $email) . ")";
    } else {
        $at = strrpos($folded, '@');
        $local = substr($folded, 0, $at);
        $domain = substr($folded, $at + 1);
        $gmail = ($domain === 'gmail.com');
        if ($gmail) {
            $starts = array(mb_substr($local, 0, 1, 'UTF-8'));
            for ($i = 1; $i < min(4, mb_strlen($local, 'UTF-8')); $i++) {
                $char = mb_substr($local, $i, 1, 'UTF-8');
                $longer = array();
                foreach ($starts as $start) {
                    $longer[] = $start . $char;
                    $longer[] = $start . '.' . $char;
                }
                $starts = $longer;
            }
        } else {
            $starts = array($local . '@' . $domain, $local . '+');
        }
        $likes = array();
        foreach ($starts as $start) {
            $likes[] = "(orders.billing_email_address LIKE '" . e(escape_like($start)) . "%')";
        }
        $local_sql = "SUBSTRING_INDEX(SUBSTRING_INDEX(TRIM(orders.billing_email_address), '@', 1), '+', 1)";
        if ($gmail) {
            $local_sql = "REPLACE(" . $local_sql . ", '.', '')";
        }
        $address = "(" . implode(' OR ', $likes) . ")"
            . " AND (" . $local_sql . " = '" . e($local) . "')"
            . " AND (SUBSTRING_INDEX(TRIM(orders.billing_email_address), '@', -1) IN (" . ($gmail ? "'gmail.com', 'googlemail.com'" : "'" . e($domain) . "'") . "))";
    }
    if ($who === '') {
        return "(" . $address . ")";
    }
    return "(" . $who . " OR ((orders.user_id = '0') AND (" . $address . ")))";
}

// pg_offer_customer_orders_sql() for the shopper in front of us: the signed-in
// account, or the billing address on the cart. The address is read on every
// call, because a request can write it to the cart between two checks. The
// guest view (pg_offer_guest_view()) has no account and no cart, so it is
// nobody in particular.
function pg_offer_current_customer_orders_sql()
{
    static $accounts = array();
    if (pg_offer_guest_view()) {
        return '';
    }
    $user_id = pg_buyer()['id'];
    if ($user_id) {
        if (!isset($accounts[$user_id])) {
            $accounts[$user_id] = array(
                (string) db_value("SELECT user_email FROM user WHERE user_id = '" . e($user_id) . "'"),
                (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . e($user_id) . "'"),
            );
        }
        return pg_offer_customer_orders_sql($user_id, $accounts[$user_id][0], $accounts[$user_id][1]);
    }
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    if ($order_id <= 0) {
        return '';
    }
    return pg_offer_customer_orders_sql(0, (string) db_value("SELECT billing_email_address FROM orders WHERE id = '" . e($order_id) . "'"));
}

// $anew asks again: another order may have used the offer since the answer
// this request keeps.
function pg_offer_customer_conditions_met($offer_id, $anew = false)
{
    static $answers = array();
    $offer_id = (int) $offer_id;
    $conditions = pg_offer_conditions($offer_id);
    if (!$conditions) {
        return true;
    }
    // An answer belongs to the customer it was worked out for: the same
    // request can ask for the guest view (pg_offer_guest_view()) and for the
    // visitor in front of it, before and after the cart has an address.
    $customer_orders = pg_offer_current_customer_orders_sql();
    $key = $offer_id . ':' . $customer_orders;
    if (!$anew && isset($answers[$key])) {
        return $answers[$key];
    }
    $user_id = pg_offer_guest_view() ? 0 : pg_buyer()['id'];
    $met = true;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    foreach ($conditions as $condition) {
        switch ($condition['type']) {
            case 'new customer':
                $mode = ($condition['text_value'] != '') ? $condition['text_value'] : 'no_orders';
                // A cancelled or unfinished order is not a purchase, so it
                // does not spend the customer's "new" status.
                $no_orders = ($customer_orders === '') || !db_value("SELECT orders.id FROM orders

                    WHERE

                        " . $customer_orders . "

                        AND (orders.status IN ('complete', 'exported'))" . pg_order_own_sale_sql() . "

                    LIMIT 1");
                $registered_recently = false;
                if ($user_id) {
                    $created = (int) db_value("SELECT user_created FROM user WHERE user_id = '" . e($user_id) . "'");
                    $days = ((int) $condition['int_value'] > 0) ? (int) $condition['int_value'] : 30;
                    $registered_recently = ($created > 0) && ($created >= (time() - ($days * 86400)));
                }
                if ($mode == 'registered') {
                    $met = $registered_recently;
                } else if ($mode == 'both') {
                    $met = ($no_orders && $registered_recently);
                } else {
                    $met = $no_orders;
                }
                break;

            // int_value is the ceiling for the whole shop, text_value the one
            // for a single customer; 0 on either side means no ceiling there.
            case 'usage limit':
                $total_limit = (int) $condition['int_value'];
                $customer_limit = (int) $condition['text_value'];
                if (($total_limit > 0) || ($customer_limit > 0)) {
                    $counts = pg_offer_usage_counts($offer_id, $anew);
                    if (($total_limit > 0) && ($counts['total'] >= $total_limit)) {
                        $met = false;
                    } elseif (($customer_limit > 0) && ($counts['customer'] >= $customer_limit)) {
                        $met = false;
                    }
                }
                break;

            // int_value is the contact group. The guest view (feeds, the
            // price history, anything kept for everybody) has no customer,
            // so a group offer never reaches a public price.
            case 'contact group':
                $met = pg_offer_contact_group_met($condition['int_value'], $user_id ? pg_offer_customer_contact_groups($user_id) : null);
                break;
        }
        if (!$met) {
            break;
        }
    }
    $answers[$key] = $met;
    return $met;
}

// "The cart holds at least N products from these groups." The groups are
// expanded into their products (pg_offer_group_products()) and handed to the
// same cart check the offer_rules product list uses, so a group behaves
// exactly like listing every product in it and under it by hand. The answer depends on the cart, which changes while
// apply_offers_to_cart() runs, so nothing here is cached.
// How many finished orders this offer has already discounted, in total and
// for the shopper in front of us.
//
// "Used" means the offer actually changed an order, not that somebody typed
// its code: an order discount leaves orders.discount_offer_id, a product
// discount or a gift leaves order_items.offer_id, a shipping discount leaves
// ship_tos.offer_id. Between them they cover every result type, and they are
// written whether the offer came from a typed code, a key code or by itself -
// which is what the limit is meant to catch.
//
// The shopper's orders are pg_offer_current_customer_orders_sql(); a visitor
// who is neither signed in nor has given an address yet cannot be recognised,
// and the per-customer limit does not hold them back.
// Finished orders do not change while a request runs, so this is read once;
// $anew counts again, for the request that finished one itself or that waited
// for another checkout's lock.
function pg_offer_usage_counts($offer_id, $anew = false)
{
    static $answers = array();
    $offer_id = (int) $offer_id;
    $who = pg_offer_current_customer_orders_sql();
    $key = $offer_id . ':' . $who;
    if (!$anew && isset($answers[$key])) {
        return $answers[$key];
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $used = "(orders.status IN ('complete', 'exported'))" . pg_order_own_sale_sql() . "

        AND (
            (orders.discount_offer_id = '" . e($offer_id) . "')

            OR (orders.id IN (SELECT order_id FROM order_items WHERE offer_id = '" . e($offer_id) . "'" . pg_order_item_active_sql() . "))

            OR (orders.id IN (SELECT order_id FROM ship_tos WHERE offer_id = '" . e($offer_id) . "'))
        )";

    $counts = array('total' => 0, 'customer' => 0);
    $counts['total'] = (int) db_value("SELECT COUNT(DISTINCT orders.id) FROM orders WHERE " . $used);

    if ($who != '') {
        $counts['customer'] = (int) db_value("SELECT COUNT(DISTINCT orders.id) FROM orders WHERE " . $used . " AND " . $who);
    }
    $answers[$key] = $counts;
    return $counts;
}

/**
 * The offers of an order that no longer hold when it is submitted: the cart
 * worked their discount out earlier, and since then the offer may have
 * ended, been disabled or deleted, reached its usage limit (another order
 * was completed meanwhile) or lost the code it needs (a single-use key code
 * another order used). Pure.
 *
 * @param array  $offers     rows of id, status, start_date, end_date,
 *                           require_code, code and conditions_met (the
 *                           customer conditions, pg_offer_customer_conditions_met());
 *                           null offer columns for an offer that is gone
 * @param string $today      Y-m-d
 * @param string $offer_code the offer code the order's special offer code
 *                           names now (get_offer_code_for_special_offer_code())
 * @return array the ids that no longer hold, in the order given
 */
function pg_offer_use_refused(array $offers, $today, $offer_code)
{
    $refused = array();
    foreach ($offers as $offer) {
        $holds = pg_offer_is_running($offer, $today)
            && !empty($offer['conditions_met'])
            && (empty($offer['require_code'])
                || (mb_strtolower((string) $offer['code']) === mb_strtolower((string) $offer_code)));
        if (!$holds) {
            $refused[] = (int) $offer['id'];
        }
    }
    return $refused;
}

/**
 * The named locks a submit holds while it checks an order's offers, takes
 * the payment and completes the order: one per offer with a usage limit and
 * one for a single-use key code, so of two checkouts using the last use only
 * the first is completed and the second finds the limit reached. Sorted, so
 * two submits take them in the same order. Pure.
 *
 * @param array      $offers   rows of id and usage_limit (bool)
 * @param array|null $key_code pg_order_key_code()
 * @return array
 */
function pg_offer_use_lock_names(array $offers, $key_code)
{
    $names = array();
    foreach ($offers as $offer) {
        if (!empty($offer['usage_limit'])) {
            $names[] = 'pg_offer_use_' . (int) $offer['id'];
        }
    }
    if ($key_code && !empty($key_code['single_use'])) {
        $names[] = 'pg_key_code_use_' . (int) $key_code['id'];
    }
    $names = array_values(array_unique($names));
    sort($names, SORT_STRING);
    return $names;
}

/**
 * The offers an order uses, as pg_offer_use_refused() and
 * pg_offer_use_lock_names() read them: the same three marks
 * pg_offer_usage_counts() counts (orders.discount_offer_id,
 * order_items.offer_id, ship_tos.offer_id).
 *
 * @param int $order_id
 * @return array
 */
function pg_order_used_offers($order_id)
{
    $order_id = (int) $order_id;
    $ids = array();
    $discount_offer_id = (int) db_value("SELECT discount_offer_id FROM orders WHERE id = '" . e($order_id) . "'");
    if ($discount_offer_id > 0) {
        $ids[$discount_offer_id] = true;
    }
    foreach (db_items("SELECT DISTINCT offer_id AS id FROM order_items WHERE (order_id = '" . e($order_id) . "') AND (offer_id != '0')" . pg_order_item_active_sql()) as $row) {
        $ids[(int) $row['id']] = true;
    }
    if (ECOMMERCE_SHIPPING == true) {
        foreach (db_items("SELECT DISTINCT offer_id AS id FROM ship_tos WHERE (order_id = '" . e($order_id) . "') AND (offer_id != '0')") as $row) {
            $ids[(int) $row['id']] = true;
        }
    }
    $offers = array();
    foreach (array_keys($ids) as $offer_id) {
        $row = db_item("SELECT status, start_date, end_date, require_code, code FROM offers WHERE id = '" . e($offer_id) . "'");
        $usage_limit = false;
        foreach (pg_offer_conditions($offer_id) as $condition) {
            if (($condition['type'] == 'usage limit') && (((int) $condition['int_value'] > 0) || ((int) $condition['text_value'] > 0))) {
                $usage_limit = true;
            }
        }
        $offers[] = array(
            'id' => $offer_id,
            'status' => $row['status'] ?? null,
            'start_date' => $row['start_date'] ?? null,
            'end_date' => $row['end_date'] ?? null,
            'require_code' => $row['require_code'] ?? 0,
            'code' => $row['code'] ?? '',
            'usage_limit' => $usage_limit,
        );
    }
    return $offers;
}

/**
 * The submit's check of the offers an order uses, made before the payment.
 * Locks the limited offers and a single-use key code (pg_offer_use_lock_names())
 * for the rest of the request, then asks whether each offer still holds.
 * 'changed': an offer no longer holds; it has been taken off the cart
 * (apply_offers_to_cart()), so the total the shopper saw is not the total
 * now. 'busy': another checkout held a lock for longer than ten seconds.
 *
 * @param int $order_id
 * @return string 'ok', 'changed' or 'busy'
 */
function pg_order_offer_use_check($order_id)
{
    $offers = pg_order_used_offers($order_id);
    $special_offer_code = (string) db_value("SELECT special_offer_code FROM orders WHERE id = '" . e((int) $order_id) . "'");
    $key_code = ($special_offer_code !== '') ? pg_order_key_code($special_offer_code) : null;
    if (!$offers && !$key_code) {
        return 'ok';
    }
    foreach (pg_offer_use_lock_names($offers, $key_code) as $lock) {
        if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
            return 'busy';
        }
    }
    foreach ($offers as $key => $offer) {
        // Asked anew: the shipping cost of this request may have read the limit
        // before the lock, while another checkout was using its last use.
        $offers[$key]['conditions_met'] = pg_offer_customer_conditions_met($offer['id'], true);
    }
    $offer_code = ($special_offer_code !== '') ? get_offer_code_for_special_offer_code($special_offer_code) : '';
    if (pg_offer_use_refused($offers, (string) db_value("SELECT CURRENT_DATE()"), $offer_code)) {
        apply_offers_to_cart();
        return 'changed';
    }
    return 'ok';
}

/**
 * The join an 'add product' result reads its gift with: a product that was
 * deleted, switched off or put in the Recycle Bin (which switches it off)
 * comes back empty, so the offer gives nothing. The cart takes the line of a
 * product that is not on sale off with a notice; an offer that still gave it
 * put the line back, and the notice with it, on every pass. Pure.
 *
 * @param string $alias the name the query reads the product under
 * @return string
 */
function pg_offer_gift_product_join_sql($alias)
{
    return "LEFT JOIN products AS " . $alias . " ON (" . $alias . ".id = offer_actions.add_product_product_id) AND (" . $alias . ".enabled = 1)";
}

/**
 * What that join adds, so an offer never gives a product that is only an
 * event's ticket: without a date it would hold no place.
 *
 * @param string $alias the name the query reads the product under
 * @return string
 */
function pg_offer_gift_dated_sql($alias)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');

    return pg_event_ticket_only_gift_sql($alias);
}

/**
 * Whether an offer's gift line names a product that was deleted: the
 * product row its LEFT JOIN reads is gone. Such a line is taken off the
 * cart, as a line an offer discounted is when its product is gone. Pure.
 *
 * @param array $order_item a row with product_price from LEFT JOIN products
 * @return bool
 */
function pg_offer_gift_line_product_gone($order_item)
{
    return !isset($order_item['product_price']);
}

// A tiered order discount: "spend 100 get 5%, spend 250 get 10%". The ladder
// is one offer_conditions row, "<cents>:<percent>" pairs separated by commas,
// read back sorted so the richest tier the cart reaches is found first.
//
// It is stored next to the offer rather than on the action because the action
// row can be shared between offers, and a ladder belongs to one campaign. The
// action keeps the first tier's percentage, so an installation that has not run
// the upgrade still discounts - at the entry rate, never at a higher one.
function pg_offer_tiers($offer_id)
{
    $tiers = array();
    foreach (pg_offer_conditions($offer_id) as $condition) {
        if ($condition['type'] != 'tiers') {
            continue;
        }
        foreach (explode(',', (string) $condition['text_value']) as $pair) {
            $parts = explode(':', $pair);
            if (count($parts) != 2) {
                continue;
            }
            $min = (int) $parts[0];
            $percent = (int) $parts[1];
            if (($min < 0) || ($percent <= 0) || ($percent > 100)) {
                continue;
            }
            $tiers[] = array('min' => $min, 'percent' => $percent);
        }
    }
    if ($tiers) {
        usort($tiers, function ($a, $b) {
            return ($b['min'] == $a['min']) ? 0 : (($b['min'] < $a['min']) ? -1 : 1);
        });
    }
    // The rungs are compared with the cart's subtotal, in its currency.
    return pg_market_cart_tiers_for(pg_market_cart(), $tiers);
}

// The percentage an order discount takes off this subtotal. A ladder replaces
// the action's own percentage: the rung the subtotal has reached, and nothing
// below the first rung. The action row keeps the first rung's percentage only
// so the action reads as one that discounts something (edit_offer_f.php), so
// it must not stand in for a rung the cart has not reached. Without a ladder
// the action's percentage stands. $tiers is pg_offer_tiers()' list, highest
// rung first.
function pg_offer_order_discount_percentage($tiers, $subtotal, $action_percentage)
{
    if (!$tiers) {
        return $action_percentage;
    }
    foreach ($tiers as $tier) {
        if ($subtotal >= $tier['min']) {
            return $tier['percent'];
        }
    }
    return 0;
}

// What one 'discount order' action takes off this subtotal, in minor units:
// its amount when it has one, otherwise its percentage (the ladder's rung when
// there is a ladder) of the subtotal (pg_percent_of()). Never more than the
// subtotal, so an order total is never shown below zero. A percentage is
// rounded to the cart currency's smallest unit ($step, pg_market_cart_step()).
function pg_offer_order_discount_value($amount, $percentage, $tiers, $subtotal, $step = 1)
{
    if ($amount != 0) {
        $discount = $amount;
    } else {
        $discount = pg_percent_of($subtotal, pg_offer_order_discount_percentage($tiers, $subtotal, $percentage));
        if ((int) $step > 1) {
            $discount = pg_round_to_step($discount, $step);
        }
    }
    if ($discount > $subtotal) {
        $discount = $subtotal;
    }
    return (int) round($discount);
}

// The order discount that takes the most off this subtotal, as array(offer id,
// discount); array(0, 0) when none takes anything off. Each candidate is
// array('offer_id', 'amount', 'percentage', 'tiers'), in the order the offers
// were weighed; the first one wins a tie.
function pg_offer_best_order_discount($candidates, $subtotal, $step = 1)
{
    $best = array(0, 0);
    foreach ($candidates as $candidate) {
        $discount = pg_offer_order_discount_value($candidate['amount'], $candidate['percentage'], $candidate['tiers'], $subtotal, $step);
        if ($discount > $best[1]) {
            $best = array($candidate['offer_id'], $discount);
        }
    }
    return $best;
}

// The statement that stores an order's order discount offer: the winner
// apply_offers_to_cart() found, or 0 when none applies. Clearing touches only
// an order that still names an offer, so a cart without one is not written
// on every view.
function pg_order_discount_offer_update_sql($order_id, $offer_id)
{
    $order_id = ctype_digit((string) $order_id) ? (int) $order_id : 0;
    $offer_id = ctype_digit((string) $offer_id) ? (int) $offer_id : 0;
    if ($offer_id > 0) {
        return "UPDATE orders SET discount_offer_id = '" . $offer_id . "' WHERE id = '" . $order_id . "'";
    }
    return "UPDATE orders SET discount_offer_id = '0' WHERE (id = '" . $order_id . "') AND (discount_offer_id != '0')";
}

// Whether one of an offer's results is "the cheapest item". The pieces such an
// offer asks for are items the shopper buys: money in another form
// (pg_offer_line_is_money()) fills none of its quantities. Results do not
// change while a request runs, so they are read once per offer.
function pg_offer_frees_cheapest($offer_id)
{
    static $answers = array();
    $offer_id = (int) $offer_id;
    if (!isset($answers[$offer_id])) {
        $answers[$offer_id] = false;
        foreach ((array) db_items("SELECT offer_actions.discount_product_target

            FROM offers_offer_actions_xref

            INNER JOIN offer_actions ON offer_actions.id = offers_offer_actions_xref.offer_action_id

            WHERE (offers_offer_actions_xref.offer_id = '" . $offer_id . "') AND (offer_actions.type = 'discount product')") as $offer_action) {
            if (pg_offer_action_target($offer_action) == 'cheapest') {
                $answers[$offer_id] = true;
            }
        }
    }
    return $answers[$offer_id];
}

// Conditions about the cart that do not fit the offer_rules row. The answer
// depends on what is in the basket right now, and apply_offers_to_cart() moves
// the basket while it runs, so nothing here is cached.
function pg_offer_cart_conditions_met($offer_id, $ship_to_id = 0)
{
    $conditions = pg_offer_conditions($offer_id);
    if (!$conditions) {
        return true;
    }
    require_once(PG_FUNCTIONS_DIR . '/check_for_products_in_cart.php');
    foreach ($conditions as $condition) {
        if ($condition['type'] == 'cart quantity') {
            $needed = ((int) $condition['int_value'] > 0) ? (int) $condition['int_value'] : 1;
            if (pg_offer_cart_quantity($ship_to_id, pg_offer_frees_cheapest($offer_id)) < $needed) {
                return false;
            }
            continue;
        }
        if ($condition['type'] != 'product group') {
            continue;
        }
        $group_ids = array();
        foreach (explode(',', (string) $condition['text_value']) as $group_id) {
            $group_id = (int) $group_id;
            if ($group_id > 0) {
                $group_ids[] = $group_id;
            }
        }
        // A condition that names no group left (the groups were deleted) is
        // not something the customer can satisfy, so the offer does not apply.
        if (!$group_ids) {
            return false;
        }
        $product_ids = pg_offer_group_products($group_ids);
        if (!$product_ids) {
            return false;
        }
        $products = array();
        foreach ($product_ids as $product_id) {
            $products[] = array('id' => (int) $product_id);
        }
        $quantity = ((int) $condition['int_value'] > 0) ? (int) $condition['int_value'] : 1;
        if (check_for_products_in_cart(array(
            'products'   => $products,
            'quantity'   => $quantity,
            'items_only' => pg_offer_frees_cheapest($offer_id),
            'recipient'  => array('id' => $ship_to_id))) == false) {
            return false;
        }
    }
    return true;
}

// The pieces among $lines (quantity, product_selection_type,
// product_gift_card) that count toward a "cart quantity" condition. A donation
// line is left out: its price is the amount the visitor typed, not a piece,
// and since a donation is never the cheapest item, counting it let a donation
// of 1 minor unit complete "buy N, cheapest free" and make a real product
// free. $items_only leaves out every line that is money in another form, a
// gift card too, for an offer that frees the cheapest item
// (pg_offer_frees_cheapest()). A line whose product was deleted (no selection
// type) still counts.
function pg_offer_counted_quantity($lines, $items_only = false)
{
    $quantity = 0;
    foreach ((array) $lines as $line) {
        if ((($line['product_selection_type'] ?? '') === 'donation') || ($items_only && pg_offer_line_is_money($line))) {
            continue;
        }
        $quantity += (int) $line['quantity'];
    }
    return $quantity;
}

// Everything in the cart, counted by the piece (pg_offer_counted_quantity()).
// A gift the offer itself put there does not help the customer reach the
// threshold that earns it, so rows an offer added are left out, and so are
// donations.
function pg_offer_cart_quantity($ship_to_id = 0, $items_only = false)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    if (($order_id <= 0) || pg_offer_guest_view()) {
        return 0;
    }
    $sql_recipient = ((int) $ship_to_id > 0) ? "AND (order_items.ship_to_id = '" . e($ship_to_id) . "')" : '';
    return pg_offer_counted_quantity(db_items("SELECT

            order_items.quantity,
            products.selection_type AS product_selection_type,
            products.gift_card AS product_gift_card

        FROM order_items

        LEFT JOIN products ON order_items.product_id = products.id

        WHERE (order_items.order_id = '" . e($order_id) . "') AND (order_items.added_by_offer = '0')" . pg_order_item_active_sql() . " $sql_recipient"), $items_only);
}

// What the lines an offer put in the cart cost, in minor units, out of $lines
// (price, quantity, added_by_offer). A required subtotal leaves it out, as
// the required products and the "cart quantity" condition leave the lines
// out: a gift charged at a price must not help the cart reach the subtotal
// that earns it. Pure.
function pg_offer_added_lines_amount($lines)
{
    $amount = 0;
    foreach ((array) $lines as $line) {
        if ((int) ($line['added_by_offer'] ?? 0) === 0) {
            continue;
        }
        $amount += (int) $line['price'] * (int) $line['quantity'];
    }
    return $amount;
}

// pg_offer_added_lines_amount() of the cart's active lines. The guest view
// (pg_offer_guest_view()) has an empty cart.
function pg_offer_cart_added_lines_amount()
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    if (($order_id <= 0) || pg_offer_guest_view()) {
        return 0;
    }
    return pg_offer_added_lines_amount(db_items("SELECT price, quantity, added_by_offer

        FROM order_items

        WHERE (order_id = '" . e($order_id) . "') AND (added_by_offer = '1')" . pg_order_item_active_sql()));
}

function validate_offer($offer_id, $ship_to_id = 0, $subtotal = '')
{
    // get offer info
    $query = "SELECT

            offers.scope,

            offer_rules.id AS offer_rule_id,

            offer_rules.required_subtotal,

            offer_rules.required_quantity

        FROM offers

        LEFT JOIN offer_rules ON offer_rules.id = offers.offer_rule_id

        WHERE

            (offers.id = ?)

            AND (offers.status = 'enabled')

            AND (offers.start_date <= CURRENT_DATE())

            AND (CURRENT_DATE() <= offers.end_date)";
    $rows = db_q_rows($query, array((string) $offer_id));
    // if an offer was not found, then the offer is not valid, so return false
    if (!$rows) {
        return false;
    }
    // The required subtotal in the cart's currency.
    $row = pg_market_cart_offer_row($rows[0]);
    $scope = $row['scope'];
    // Conditions that live outside the offer_rules row are checked before
    // anything else: an offer with no rule at all is otherwise valid for
    // everybody. The recipient only narrows the cart for a recipient-scope
    // offer; an order-scope offer looks at the whole cart.
    if (pg_offer_customer_conditions_met($offer_id) == false) {
        return false;
    }
    $group_ship_to_id = 0;
    if ((ECOMMERCE_SHIPPING == true) && (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient') && ($scope == 'recipient')) {
        $group_ship_to_id = $ship_to_id;
    }
    if (pg_offer_cart_conditions_met($offer_id, $group_ship_to_id) == false) {
        return false;
    }
    $offer_rule_id = $row['offer_rule_id'];
    $required_subtotal = $row['required_subtotal'];
    $required_quantity = $row['required_quantity'];
    // If this offer does not have an offer rule, then offer is valid.
    if (!$offer_rule_id) {
        return true;
    }
    $required_products = db_items("

        SELECT product_id AS id FROM offer_rules_products_xref

        WHERE offer_rule_id = '" . e($offer_rule_id) . "'");
    // Nobody can put a deleted product in the cart, so the offer does not
    // apply, as with a condition whose product groups were all deleted.
    if (pg_offer_rule_products_gone($required_quantity, $required_products)) {
        return false;
    }
    // If there is no required subtotal and no required products, then the offer is valid.
    if (!$required_subtotal and !$required_products) {
        return true;
    }
    // if this offer needs to be validated at a recipient level
    if ((ECOMMERCE_SHIPPING == true) && (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient') && ($scope == 'recipient') && ($ship_to_id)) {
        // Assume that required subtotal is not valid until we find otherwise.
        $required_subtotal_valid = false;
        // If there is a required subtotal for the recipient,
        // then determine if this recipient has that subtotal.
        if ($required_subtotal) {
            // Since the scope is recipient, we consider the subtotal requirement
            // to be the recipient's subtotal and not the entire order subtotal.
            // A line an offer added is left out (pg_offer_added_lines_amount()).
            $recipient_subtotal = db_value("SELECT SUM(price * CAST(quantity AS signed))

                FROM order_items

                WHERE ship_to_id = '" . e($ship_to_id) . "' AND (added_by_offer = '0')" . pg_order_item_active_sql());
            if ($recipient_subtotal >= $required_subtotal) {
                $required_subtotal_valid = true;
            }
            // Otherwise there is no subtotal rule, so subtotal is valid.
        } else {
            $required_subtotal_valid = true;
        }
        // Assume that required product is not valid until we find otherwise.
        $required_product_valid = false;
        // If the required subtotal is valid then continue to check if required product is valid.
        if ($required_subtotal_valid) {
            // If there is a required product for the recipient,
            // then determine if recipient has that product quantity.
            if ($required_products) {
                require_once(PG_FUNCTIONS_DIR . '/check_for_products_in_cart.php');
                if (
                    check_for_products_in_cart(array(
                        'products' => $required_products,
                        'quantity' => $required_quantity,
                        'items_only' => pg_offer_frees_cheapest($offer_id),
                        'recipient' => array(
                            'id' => $ship_to_id
                        )
                    ))
                ) {
                    $required_product_valid = true;
                }
                // Otherwise there is no required product, so it is valid.
            } else {
                $required_product_valid = true;
            }
        }
        // If both the required subtotal and required product requirements
        // have been met, then the offer is valid.
        if ($required_subtotal_valid and $required_product_valid) {
            return true;
        } else {
            return false;
        }
        // else this offer needs to be validated at an order level
    } else {
        // if a subtotal was not passed then get dynamic subtotal
        if ($subtotal === '') {
            $subtotal = get_order_subtotal();
        }
        // The lines an offer added are in every subtotal the callers pass:
        // they are taken back out (pg_offer_added_lines_amount()).
        $subtotal = $subtotal - pg_offer_cart_added_lines_amount();
        require_once(PG_FUNCTIONS_DIR . '/check_for_products_in_cart.php');
        // If required subtotal is valid and there are no required products or required products
        // and quantity are in cart, then offer is valid.
        if (
            $subtotal >= $required_subtotal and (!$required_products or check_for_products_in_cart(array(
                'products' => $required_products,
                'quantity' => $required_quantity,
                'items_only' => pg_offer_frees_cheapest($offer_id)
            )))
        ) {
            return true;
            // else offer is not valid
        } else {
            return false;
        }
    }
}
function get_offer_code_for_special_offer_code($special_offer_code)
{
    $offer_code = '';
    $query = "SELECT code FROM offers WHERE code = ?";
    $rows = db_q_rows($query, array((string) $special_offer_code));
    // If an offer was found, use that code.
    if ($rows) {
        $offer_code = $rows[0]['code'];
        // Otherwise an offer was not found, so check if there is an active key code.
    } else {
        $offer_code = db_value("SELECT offers.code

            FROM key_codes

            LEFT JOIN offers ON key_codes.offer_code = offers.code

            WHERE

                (key_codes.code = '" . e($special_offer_code) . "')

                AND (key_codes.enabled = '1')

                AND

                (

                    (key_codes.expiration_date = '0000-00-00')

                    OR (key_codes.expiration_date >= CURRENT_DATE())

                )");
    }
    return $offer_code;
}
/**
 * An offer code as the database compares it: offers.code is matched without
 * regard to case or trailing spaces (utf8mb4_unicode_ci, PAD SPACE), so
 * "YAZ" and "yaz " are one code. Offers that share a code compete when they
 * apply only the best offer; told apart by PHP's own comparison, two of them
 * were both applied and their discounts added up. Pure.
 *
 * @param mixed $code
 * @return string
 */
function pg_offer_code_key($code)
{
    return mb_strtolower(rtrim((string) $code, ' '));
}

/**
 * Whether two offer codes are the same code (pg_offer_code_key()). Pure.
 *
 * @param mixed $a
 * @param mixed $b
 * @return bool
 */
function pg_offer_codes_same($a, $b)
{
    return pg_offer_code_key($a) === pg_offer_code_key($b);
}

/**
 * Whether an offer runs on the given day: enabled and inside its start and
 * end dates. The one rule the cart, express order and the affiliate link ask.
 *
 * @param array  $offer an offers row with status, start_date and end_date
 *                      (null columns when no offer was found)
 * @param string $today Y-m-d
 * @return bool
 */
function pg_offer_is_running($offer, $today)
{
    return ((string) ($offer['status'] ?? '') === 'enabled')
        && ((string) ($offer['start_date'] ?? '') !== '')
        && ((string) $offer['start_date'] <= (string) $today)
        && ((string) $today <= (string) ($offer['end_date'] ?? ''));
}

/**
 * Whether at least one of the offers that share a code runs on the given day.
 *
 * @param array  $offers offers rows as pg_offer_is_running() reads them
 * @param string $today  Y-m-d
 * @return bool
 */
function pg_offers_any_running($offers, $today)
{
    foreach ((array) $offers as $offer) {
        if (pg_offer_is_running($offer, $today)) {
            return true;
        }
    }

    return false;
}

/**
 * The quantity prices of one product: from $candidates (quantity, amount,
 * percentage: "contains this many" and the product discount of an offer
 * that holds for the visitor), the price of one piece at each quantity,
 * worked out on the list price as the cart does (an amount off, or a
 * percentage off rounded half away from zero, never below zero), the
 * lowest for one quantity, ordered by quantity. A break is kept only when
 * it is cheaper than $own_cents (the visitor's price without an offer: the
 * list price, or a member's agreed price, which never stacks with an
 * offer) and than every break for fewer pieces: the cart would charge
 * neither.
 *
 * @param array $candidates
 * @param int   $list_cents
 * @param int   $own_cents
 * @param int   $step  the prices' currency's smallest unit in hundredths, as the cart rounds them
 * @return array list of ['quantity' => int, 'price' => int]
 */
function pg_offer_quantity_break_rows($candidates, $list_cents, $own_cents, $step = 1)
{
    $list_cents = (int) pg_round_to_step((int) $list_cents, $step);
    $best = array();
    if ($list_cents <= 0) {
        return array();
    }
    foreach ((array) $candidates as $candidate) {
        if (!is_array($candidate)) {
            continue;
        }
        $quantity = isset($candidate['quantity']) ? (int) $candidate['quantity'] : 0;
        $amount = isset($candidate['amount']) ? (int) round((float) $candidate['amount']) : 0;
        $percentage = isset($candidate['percentage']) ? (string) $candidate['percentage'] : '0';
        if (($quantity <= 0) || (($amount == 0) && ((float) $percentage == 0))) {
            continue;
        }
        $price = (int) pg_offer_product_discount_price($list_cents, $amount, $percentage, $step);
        if (!isset($best[$quantity]) || ($price < $best[$quantity])) {
            $best[$quantity] = $price;
        }
    }
    ksort($best);
    $out = array();
    $ceiling = (int) pg_round_to_step((int) $own_cents, $step);
    foreach ($best as $quantity => $price) {
        if ($price < $ceiling) {
            $out[] = array('quantity' => (int) $quantity, 'price' => (int) $price);
            $ceiling = $price;
        }
    }
    return $out;
}

/**
 * The lowest price of one piece the visitor pays without a cart rule:
 * $own_cents (the list price, or a member's agreed price) or a running
 * campaign from $campaigns (amount, percentage: the product discount of an
 * offer with no rule), worked out on the list price as the cart does. The
 * cart keeps the cheapest offer per line, so a quantity break is charged
 * only below this price.
 *
 * @param int   $list_cents
 * @param int   $own_cents
 * @param array $campaigns
 * @param int   $step  as pg_offer_quantity_break_rows() takes it
 * @return int
 */
function pg_offer_quantity_ceiling($list_cents, $own_cents, $campaigns, $step = 1)
{
    $list_cents = (int) pg_round_to_step((int) $list_cents, $step);
    $ceiling = (int) pg_round_to_step((int) $own_cents, $step);
    foreach ((array) $campaigns as $campaign) {
        if (!is_array($campaign)) {
            continue;
        }
        $amount = isset($campaign['amount']) ? (int) round((float) $campaign['amount']) : 0;
        $percentage = isset($campaign['percentage']) ? (string) $campaign['percentage'] : '0';
        if (($amount == 0) && ((float) $percentage == 0)) {
            continue;
        }
        $price = (int) pg_offer_product_discount_price($list_cents, $amount, $percentage, $step);
        if ($price < $ceiling) {
            $ceiling = $price;
        }
    }
    return $ceiling;
}

/**
 * The quantity prices of product $product_id for the visitor in front of
 * the page (pg_offer_quantity_break_rows()). A break is a running offer
 * that applies without a code, asks for this many of a list of products
 * holding this one (and no subtotal), and discounts this product or its
 * product group. Its customer conditions (the contact group, a new
 * customer, a usage limit) must hold for the visitor; an offer that also
 * asks about the rest of the cart (cart quantity, product groups) is not a
 * price of this product and is left out. Nothing appears by itself: with
 * no such offer the list is empty. A running campaign that discounts this
 * product without a rule lowers the visitor's own price
 * (pg_offer_quantity_ceiling()): a break above it is never charged.
 * For a visitor in a market the prices are in its currency, worked out on
 * the product's price there (pg_shown_money_text() prints them).
 *
 * @param int $product_id
 * @param int $list_cents the product's list price
 * @param int $own_cents  the visitor's price without an offer
 * @return array list of ['quantity' => int, 'price' => int]
 */
function pg_offer_quantity_breaks($product_id, $list_cents, $own_cents)
{
    $product_id = (int) $product_id;
    if (($product_id <= 0) || ((int) $list_cents <= 0)) {
        return array();
    }
    $rows = db_items("SELECT

            offers.id,
            offers.status,
            offers.start_date,
            offers.end_date,
            offer_rules.required_quantity,
            offer_actions.discount_product_product_id,
            offer_actions.discount_product_group_id,
            offer_actions.discount_product_target,
            offer_actions.discount_product_amount,
            offer_actions.discount_product_percentage

        FROM offers

        INNER JOIN offer_rules ON offer_rules.id = offers.offer_rule_id

        INNER JOIN offer_rules_products_xref x ON x.offer_rule_id = offer_rules.id

        INNER JOIN offers_offer_actions_xref ON offers_offer_actions_xref.offer_id = offers.id

        INNER JOIN offer_actions ON offer_actions.id = offers_offer_actions_xref.offer_action_id

        WHERE

            (x.product_id = '" . e($product_id) . "')

            AND (offers.status = 'enabled')

            AND (offers.require_code = 0)

            AND (offer_rules.required_subtotal = 0)

            AND (offer_actions.type = 'discount product')

            AND ((offer_actions.discount_product_amount != 0) OR (offer_actions.discount_product_percentage != 0))");
    $today = date('Y-m-d');
    $candidates = array();
    foreach ((array) $rows as $row) {
        if (!pg_offer_is_running($row, $today)
            || (pg_offer_action_target($row) == 'cheapest')
            || !pg_offer_action_targets_product($row, $product_id)) {
            continue;
        }
        $on_cart = false;
        foreach (pg_offer_conditions($row['id']) as $condition) {
            if (in_array($condition['type'], array('cart quantity', 'product group'), true)) {
                $on_cart = true;
                break;
            }
        }
        if ($on_cart || !pg_offer_customer_conditions_met($row['id'])) {
            continue;
        }
        $candidates[] = array(
            'quantity'   => (int) $row['required_quantity'],
            'amount'     => $row['discount_product_amount'],
            'percentage' => $row['discount_product_percentage'],
        );
    }
    if (!$candidates) {
        return array();
    }
    $campaigns = pg_offer_quantity_campaigns($product_id, $today);
    $market = pg_market_visitor_state();
    if ($market !== null) {
        $own = pg_market_product_price_for($market, $list_cents, pg_market_fixed_price($market['market_id'], $product_id), array(), pg_erp_member_prices()[$product_id] ?? null);
        $list_cents = $own['list'];
        $own_cents = $own['price'];
        $candidates = pg_market_offers_for($market, $candidates, $list_cents);
        $campaigns = pg_market_offers_for($market, $campaigns, $list_cents);
    }
    $step = pg_market_cart_step_for($market);

    return pg_offer_quantity_break_rows($candidates, $list_cents, pg_offer_quantity_ceiling($list_cents, $own_cents, $campaigns, $step), $step);
}

/**
 * The running campaigns on product $product_id for the visitor, as
 * pg_offer_quantity_ceiling() reads them: offers that need no code, have
 * no rule, an order scope and a "discount product" action aimed at this
 * product or its product group; the customer conditions hold for the
 * visitor and no condition asks about the cart. The same offers
 * get_discounted_product_prices() shows the price of one piece with.
 *
 * @param int    $product_id
 * @param string $today Y-m-d
 * @return array list of ['amount' => mixed, 'percentage' => mixed]
 */
function pg_offer_quantity_campaigns($product_id, $today)
{
    $rows = db_items("SELECT

            offers.id,
            offers.status,
            offers.start_date,
            offers.end_date,
            offer_actions.discount_product_product_id,
            offer_actions.discount_product_group_id,
            offer_actions.discount_product_target,
            offer_actions.discount_product_amount,
            offer_actions.discount_product_percentage

        FROM offers

        LEFT JOIN offer_rules ON offer_rules.id = offers.offer_rule_id

        INNER JOIN offers_offer_actions_xref ON offers_offer_actions_xref.offer_id = offers.id

        INNER JOIN offer_actions ON offer_actions.id = offers_offer_actions_xref.offer_action_id

        WHERE

            (offer_rules.id IS NULL)

            AND (offers.status = 'enabled')

            AND (offers.require_code = 0)

            AND (offers.scope = 'order')

            AND (offer_actions.type = 'discount product')

            AND ((offer_actions.discount_product_amount != 0) OR (offer_actions.discount_product_percentage != 0))");
    $campaigns = array();
    foreach ((array) $rows as $row) {
        if (!pg_offer_is_running($row, $today)
            || (pg_offer_action_target($row) == 'cheapest')
            || !pg_offer_action_targets_product($row, (int) $product_id)) {
            continue;
        }
        $on_cart = false;
        foreach (pg_offer_conditions($row['id']) as $condition) {
            if (in_array($condition['type'], array('cart quantity', 'product group'), true)) {
                $on_cart = true;
                break;
            }
        }
        if ($on_cart || !pg_offer_customer_conditions_met($row['id'])) {
            continue;
        }
        $campaigns[] = array(
            'amount'     => $row['discount_product_amount'],
            'percentage' => $row['discount_product_percentage'],
        );
    }
    return $campaigns;
}

/**
 * Whether a typed special offer code (an offer code or a key code) leads to
 * an offer that runs today. A key code of a disabled or out-of-date offer
 * resolves through get_offer_code_for_special_offer_code() but is refused by
 * the cart, so it must not be put into the session for the visitor.
 *
 * @param string $special_offer_code
 * @return bool
 */
function pg_special_offer_code_running($special_offer_code)
{
    $offer_code = (string) get_offer_code_for_special_offer_code($special_offer_code);
    if ($offer_code === '') {
        return false;
    }

    $result = db_q("SELECT status, start_date, end_date FROM offers WHERE code = ?", array($offer_code));
    if ($result === false) {
        return false;
    }

    return pg_offers_any_running(mysqli_fetch_all($result, MYSQLI_ASSOC), date('Y-m-d'));
}

/**
 * What a cart view does with the special offer code a link left in the
 * session (?o=, an affiliate's or a referral link): 'none' without a code,
 * 'write' when one of its offers runs today, 'wait' while the visitor has no
 * order or the offer does not run yet, 'drop' otherwise. A dropped code is
 * not written, so it never replaces the code already applied with one that
 * gives no discount and stops the checkout. Pure.
 *
 * @param string $code     $_SESSION['ecommerce']['special_offer_code']
 * @param int    $order_id $_SESSION['ecommerce']['order_id']
 * @param string $state    pg_offers_state() of the code's offers
 * @return string 'none', 'wait', 'write' or 'drop'
 */
function pg_session_offer_code_step($code, $order_id, $state)
{
    if (!is_string($code) || (trim($code) === '')) {
        return 'none';
    }
    if ((int) $order_id <= 0) {
        return 'wait';
    }
    if ($state === 'running') {
        return 'write';
    }
    return ($state === 'later') ? 'wait' : 'drop';
}

/**
 * Moves the special offer code a link left in the session onto the
 * visitor's order (pg_session_offer_code_step()). A code whose offer does
 * not run yet waits beside the cart, in a place of its own, so that a later
 * link's code is taken meanwhile (pg_cart_waiting_offer_code_look()). The
 * shopper is not told of it: no page shows an offer before it starts. Every
 * cart view calls this before apply_offers_to_cart(): the classic cart and
 * express order pages and the designer's cart and express order widgets. The
 * classic pages open a cart that comes back by itself here, before they read
 * it; the widgets have done so by now (pg_cart_link_note_add()).
 *
 * @return void
 */
function pg_cart_take_session_offer_code()
{
    pg_cart_saved_on_page(new liveform(empty($_SESSION['ecommerce']['express_order_page_id']) ? 'shopping_cart' : 'express_order'));
    $code = $_SESSION['ecommerce']['special_offer_code'] ?? '';
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $code = is_string($code) ? trim($code) : '';
    if (($code === '') && !isset($_SESSION['ecommerce']['waiting_offer_code'])) {
        unset($_SESSION['ecommerce']['special_offer_code']);
        return;
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_offer_code.php');
    $step = pg_session_offer_code_step($code, $order_id, (($code !== '') && ($order_id > 0)) ? pg_special_offer_code_state($code) : '');
    if ($step == 'write') {
        db_q("UPDATE orders SET special_offer_code = ? WHERE id = ?", array($code, (string) $order_id)) or output_error(lang('Query failed.'));
        unset($_SESSION['ecommerce']['waiting_offer_code']);
    } else if (($step == 'wait') && ($order_id > 0)) {
        $_SESSION['ecommerce']['waiting_offer_code'] = array(
            'code'       => $code,
            'order_id'   => $order_id,
            'order_code' => (string) db_value("SELECT special_offer_code FROM orders WHERE id = '" . $order_id . "'")
        );
    }
    if (($step != 'wait') || ($order_id > 0)) {
        unset($_SESSION['ecommerce']['special_offer_code']);
    }
    pg_cart_waiting_offer_code_look($order_id);
}
// Create function that is responsible for updating and applying offers to an order.
function apply_offers_to_cart()
{
    // An empty cart is a fresh start: gifts the shopper refused earlier in this
    // order are forgotten with the items they belonged to.
    if (!db_value("SELECT id FROM order_items WHERE order_id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "'" . pg_order_item_active_sql() . " LIMIT 1")) {
        unset($_SESSION['ecommerce']['declined_offer_gifts']);
    }
    // get all order items that are discounted by an offer in order to remove discount so we can add discounts later
    // this does not include order items that were added and discounted by an offer, because we will deal with those later
    $query = "SELECT

            order_items.id,

            order_items.added_by_offer,

            products.id AS product_id,

            products.price AS product_price,

            products.selection_type AS product_selection_type

        FROM order_items

        LEFT JOIN products ON order_items.product_id = products.id

        WHERE

            (order_items.order_id = ?)

            AND (order_items.discounted_by_offer = '1')

            AND (order_items.added_by_offer = '0')";
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
    $order_items = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $order_items[] = pg_cart_line_offer_row($row);
    }
    // The signed-in member's agreed prices (pg_erp_member_prices()): an item
    // stripped of its offer goes back to that member's price, and an offer
    // below only takes an item it makes cheaper still.
    $member_prices = pg_market_cart_member_prices(pg_erp_member_prices());
    // loop through the order items that are discounted by offers in order to remove discount
    foreach ($order_items as $order_item) {
        // if a product was found for this order item, then remove discount
        if ($order_item['product_id'] != '') {
            $restored_price = pg_offer_restored_line_price($order_item, $member_prices);
            $values = ($restored_price !== null) ? array((string) $restored_price) : array();
            $values[] = (string) $order_item['id'];
            $query = "UPDATE order_items

                SET

                    " . (($restored_price !== null) ? "price = ?," : '') . "

                    offer_id = '0',

                    discounted_by_offer = '0'

                WHERE id = ?";
            $result = db_q($query, $values) or output_error(lang('Query failed.'));
            // else a product was not found for this order item (e.g. an admin recently deleted product), so remove order item from order
        } else {
            remove_order_item($order_item['id']);
        }
    }
    // if shipping is on, then remove shipping discounts so we can cleanly add shipping discounts later
    if (ECOMMERCE_SHIPPING == true) {
        $query = "UPDATE ship_tos

            SET

                shipping_cost = original_shipping_cost,

                original_shipping_cost = '0',

                offer_id = '0'

            WHERE

                (order_id = ?)

                AND (offer_id != '0')";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
    }
    // get special offer code for this order
    $query = "SELECT special_offer_code FROM orders WHERE id = ?";
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);

    // $row is null when there is no order in the session yet.
    $special_offer_code = isset($row['special_offer_code']) ? $row['special_offer_code'] : '';
    $offer_code = '';
    // if there is a special offer code for this order, then get offer code because the special offer code might just be a key code
    if ($special_offer_code != '') {
        $offer_code = get_offer_code_for_special_offer_code($special_offer_code);
    }
    // Get all active offers so we can apply offers to order.
    // We order by offer code in order to help us process competing offers later.
    $query = "SELECT

            offers.id,

            offers.code,

            offers.scope,

            offers.multiple_recipients,

            offers.description,

            offers.upsell,

            offers.upsell_message,

            offers.upsell_trigger_subtotal,

            offers.upsell_trigger_quantity,

            offers.upsell_action_button_label,

            offers.upsell_action_page_id,

            offers.only_apply_best_offer,

            offer_rules.id AS offer_rule_id,

            offer_rules.required_subtotal AS offer_rule_required_subtotal,

            offer_rules.required_quantity AS offer_rule_required_quantity

        FROM offers

        LEFT JOIN offer_rules ON offers.offer_rule_id = offer_rules.id

        WHERE

            (offers.status = 'enabled')

            AND (offers.start_date <= CURRENT_DATE())

            AND (CURRENT_DATE() <= offers.end_date)

            AND ((offers.require_code = 0) OR (offers.code = ?))

        ORDER BY offers.code ASC";
    $result = db_q($query, array((string) $offer_code)) or output_error(lang('Query failed.'));
    $offers = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $offers[] = pg_market_cart_offer_row($row);
    }
    // prepare to get best offers (including non-competing offers and competing offers that are the best offer)
    // competing offers are offers that share the same code but where only the best offer will be applied
    $best_offers = array();
    // create array to store the best offer id's for offer codes, so we don't have to look up the best offer multiple times
    $best_offer_ids = array();
    // loop through the offers in order to get best offers
    foreach ($offers as $key => $offer) {
        $previous_offer_code = '';
        // if this is not the first offer, then get previous offer code
        if ($key != 0) {
            $previous_offer_code = $offers[$key - 1]['code'];
        }
        $next_offer_code = '';
        // if this is not the last offer, then get next offer code
        if ($key != (count($offers) - 1)) {
            $next_offer_code = $offers[$key + 1]['code'];
        }
        // if this is not the first offer and the previous offer had the same code,
        // or if this is not the last offer and the next offer had the same code,
        // and if this offer is set so only the best offer is applied,
        // then this is a competing offer, so determine if offer is the best offer
        if ((($key != 0) && pg_offer_codes_same($offer['code'], $previous_offer_code) || ($key != (count($offers) - 1)) && pg_offer_codes_same($offer['code'], $next_offer_code)) && ($offer['only_apply_best_offer'] == 1)) {
            $best_offer_id = '';
            // if the best offer id has already been found for this offer code, then get it
            if (isset($best_offer_ids[pg_offer_code_key($offer['code'])]) == true) {
                $best_offer_id = $best_offer_ids[pg_offer_code_key($offer['code'])];
                // else the best offer id has not already been found for this offer code, so get it
                // and then remember it by adding to array
            } else {
                $best_offer_id = get_best_offer_id($offer['code']);
                $best_offer_ids[pg_offer_code_key($offer['code'])] = $best_offer_id;
            }
            // if this offer is the best offer, then add it to array
            if ($offer['id'] == $best_offer_id) {
                $best_offers[] = $offer;
            }
            // else this is not a competing offer, so it is a best offer, so add it to array
        } else {
            $best_offers[] = $offer;
        }
    }
    // set active offers to all the best offers
    $offers = $best_offers;
    // get order items so we can prepare array for ship tos and order items so we can loop through them later when preparing to apply offers
    $query = "SELECT

            order_items.id,

            order_items.product_id,

            order_items.added_by_offer,

            order_items.ship_to_id,

            order_items.quantity,

            products.price AS product_price,

            products.selection_type AS product_selection_type,

            ship_tos.complete,

            ship_tos.shipping_method_id,

            ship_tos.shipping_cost

        FROM order_items

        LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id

        LEFT JOIN products ON order_items.product_id = products.id

        WHERE order_items.order_id = ?" . pg_order_item_active_sql();
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
    $ship_tos = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $row = pg_cart_line_offer_row($row);
        // if this ship to has not been added yet, then add it
        if (isset($ship_tos[$row['ship_to_id']]) == false) {
            $ship_tos[$row['ship_to_id']] = array();
            $ship_tos[$row['ship_to_id']]['id'] = $row['ship_to_id'];
            $ship_tos[$row['ship_to_id']]['complete'] = $row['complete'];
            $ship_tos[$row['ship_to_id']]['shipping_method_id'] = $row['shipping_method_id'];
            $ship_tos[$row['ship_to_id']]['shipping_cost'] = $row['shipping_cost'];
            $ship_tos[$row['ship_to_id']]['order_items'] = array();
        }
        $ship_tos[$row['ship_to_id']]['order_items'][] = $row;
    }
    // loop through all active offers in order to get offer actions
    foreach ($offers as $key => $offer) {
        $query = "SELECT

                offer_actions.id,

                offer_actions.name,

                offer_actions.type,

                offer_actions.discount_order_amount,

                offer_actions.discount_order_percentage,

                offer_actions.discount_product_product_id,

                offer_actions.discount_product_group_id,

                offer_actions.discount_product_target,

                offer_actions.discount_product_amount,

                offer_actions.discount_product_percentage,

                offer_actions.add_product_product_id,

                offer_actions.add_product_quantity,

                offer_actions.add_product_discount_amount,

                offer_actions.add_product_discount_percentage,

                offer_actions.discount_shipping_percentage,

                discount_products.id AS discount_product_id,

                discount_products.shippable AS discount_product_shippable,

                add_products.id AS add_product_id,

                add_products.shippable AS add_product_shippable

            FROM offers_offer_actions_xref

            LEFT JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id

            LEFT JOIN products AS discount_products ON offer_actions.discount_product_product_id = discount_products.id

            " . pg_offer_gift_product_join_sql('add_products') . pg_offer_gift_dated_sql('add_products') . "

            WHERE offers_offer_actions_xref.offer_id = ?";
        $result = db_q($query, array((string) $offer['id'])) or output_error(lang('Query failed.'));
        $offers[$key]['offer_actions'] = array_map('pg_market_cart_offer_row', mysqli_fetch_items($result));
    }
    $discounted_order_items = array();
    // get subtotal
    // we need the subtotal because we need to keep track of how the subtotal is changed as order items are discounted
    // in order for us to determine if offers are valid
    $subtotal = get_order_subtotal();
    // prepare array to store upsell offers
    // upsell offers are offers that have not had their requirements met but have hit their offer upsell triggers
    $upsell_offers = array();
    // loop through the offers in order to prepare to discount order items
    // we have to discount order items before we apply other offers,
    // because discounted order items affect the subtotal which might affect the rules for an offer
    // we are not actually discounting order items in the database in this loop for database efficiency,
    // since multiple offers might discount the same order item
    foreach ($offers as $offer) {
        // loop through the offers actions for this offer, in order to discount order items
        foreach ($offer['offer_actions'] as $offer_action) {
            // if this offer action discounts order items, then continue
            if (($offer_action['type'] == 'discount product') && (pg_offer_action_has_product_target($offer_action)) && (($offer_action['discount_product_amount'] != 0) || ($offer_action['discount_product_percentage'] != 0))) {
                $scope = '';
                // if this offer should be applied at the order level then remember that
                if ((ECOMMERCE_SHIPPING == false) || (ECOMMERCE_RECIPIENT_MODE == 'single recipient') || ($offer['scope'] == 'order') || (pg_offer_action_target_shippable($offer_action, $ship_tos) == 0)) {
                    $scope = 'order';
                    // else this offer should be applied at the recipient level, so remember that
                } else {
                    $scope = 'recipient';
                }
                // if the scope is order and the offer is valid or the scope is recipient,
                // then prepare to discount order items
                if ((($scope == 'order') && (validate_offer($offer['id'], 0, $subtotal) == true)) || ($scope == 'recipient')) {
                    $cheapest_units = ($scope == 'order') ? pg_offer_cheapest_units($offer['id'], $offer_action) : array();
                    // loop through ship tos in order to loop through order items
                    foreach (pg_offer_action_ship_tos($offer_action, $scope, $ship_tos) as $ship_to) {
                        // if the scope is recipient and the offer is valid for this recipient or the scope is order,
                        // then prepare to discount order items
                        if ((($scope == 'recipient') && (validate_offer($offer['id'], $ship_to['id'], $subtotal) == true)) || ($scope == 'order')) {
                            if ($scope == 'recipient') {
                                $cheapest_units = pg_offer_cheapest_units($offer['id'], $offer_action, $ship_to['id']);
                            }
                            // loop through order items for this ship to in order to prepare to discount them
                            foreach ($ship_to['order_items'] as $order_item) {
                                // if this offer discounts this product
                                // and this order item was not added by an offer,
                                // then prepare to discount it
                                if ((pg_offer_action_targets_item($offer_action, $order_item, $cheapest_units)) && ($order_item['added_by_offer'] == 0)) {
                                    $discounted_price = pg_offer_product_discount_price($order_item['product_price'], $offer_action['discount_product_amount'], $offer_action['discount_product_percentage'], pg_market_cart_step());
                                    // The price the item stands at without an offer: the list
                                    // price, or the member's agreed price, which an offer has to
                                    // beat to take the item (erp_storefront_price()).
                                    $line_price = $order_item['product_price'];
                                    if (isset($member_prices[(int) $order_item['product_id']])) {
                                        $member = pg_cart_line_member_price($order_item['id'], $member_prices[(int) $order_item['product_id']]);
                                        if (erp_storefront_price($member['list'], $member['terms'], $discounted_price)['source'] !== 'offer') {
                                            continue;
                                        }
                                        $line_price = $member['price'];
                                    }
                                    // The cheapest-item target discounts the units it picked;
                                    // the others of the line keep the line's price.
                                    $discounted_price = pg_offer_spread_unit_price($line_price, $order_item['quantity'], $discounted_price, pg_offer_action_discounted_units($offer_action, $order_item['quantity'], $cheapest_units[(int) $order_item['id']] ?? 0), pg_market_cart_step());
                                    // if this offer is going to discount the product more than any previous offer so far, use this offer
                                    if ((isset($discounted_order_items[$order_item['id']]) == false) || ($discounted_price < $discounted_order_items[$order_item['id']]['price'])) {
                                        // if this is the first offer that has discounted this order item, then prepare array
                                        if (isset($discounted_order_items[$order_item['id']]) == false) {
                                            $discounted_order_items[$order_item['id']] = array();
                                            $discounted_order_items[$order_item['id']]['id'] = $order_item['id'];
                                        }
                                        $discounted_order_items[$order_item['id']]['price'] = $discounted_price;
                                        $discounted_order_items[$order_item['id']]['offer_id'] = $offer['id'];
                                        $discounted_order_items[$order_item['id']]['offer_action_id'] = $offer_action['id'];
                                        // add previous discount for this order item (if one exists) back to subtotal
                                        $subtotal = $subtotal + ($discounted_order_items[$order_item['id']]['discount'] ?? 0);
                                        // set new discount for this order item
                                        $discounted_order_items[$order_item['id']]['discount'] = ($line_price - $discounted_price) * $order_item['quantity'];
                                        // reduce subtotal by new discount for this order item
                                        // we do this so when we validate other offers, we will be validating with the most recent subtotal that we know about
                                        $subtotal = $subtotal - $discounted_order_items[$order_item['id']]['discount'];
                                    }
                                }
                            }
                            // else this offer is not valid, so if an upsell has not already been added for it,
                            // and there is an upsell, then add upsell
                        } else if ((isset($upsell_offers[$offer['id']]) == false) && (check_upsell($offer, $ship_to['id'], $subtotal) == true)) {
                            $upsell_offers[$offer['id']] = $offer;
                        }
                    }
                    // else this offer is not valid, so if an upsell has not already been added for it,
                    // and there is an upsell, then add upsell
                } else if ((isset($upsell_offers[$offer['id']]) == false) && (check_upsell($offer, 0, $subtotal) == true)) {
                    $upsell_offers[$offer['id']] = $offer;
                }
            }
        }
    }
    // loop through discounted order items in order to discount them
    foreach ($discounted_order_items as $discounted_order_item) {
        $query = "UPDATE order_items

            SET

                price = ?,

                offer_id = ?,

                offer_action_id = ?,

                discounted_by_offer = 1

            WHERE id = ?";
        $result = db_q($query, array((string) $discounted_order_item['price'], (string) $discounted_order_item['offer_id'], (string) $discounted_order_item['offer_action_id'], (string) $discounted_order_item['id'])) or output_error(lang('Query failed.'));
    }
    // Get all order items that were added by an offer in order to determine if they are still valid.
    // We don't just want to remove them all and then add them down below because it would be too
    // much thrashing on the database and we would lose info about recipient it was added to and etc.
    // We join the offers_offer_actions_xref in order to join the offer actions table in order to
    // verify that offer action is still allowed for offer.
    $query = "SELECT

            order_items.id,

            order_items.ship_to_id,

            order_items.offer_id,

            order_items.product_id,

            offers.require_code AS offer_require_code,

            offers.code AS offer_code,

            offers.scope AS offer_scope,

            offers.multiple_recipients AS offer_multiple_recipients,

            offers.only_apply_best_offer AS offer_only_apply_best_offer,

            products.shippable AS product_shippable,

            products.price AS product_price,

            offer_actions.id AS offer_action_id,

            offer_actions.type AS offer_action_type,

            offer_actions.add_product_product_id AS offer_action_add_product_product_id,

            offer_actions.add_product_quantity AS offer_action_add_product_quantity,

            offer_actions.add_product_discount_amount AS offer_action_add_product_discount_amount,

            offer_actions.add_product_discount_percentage AS offer_action_add_product_discount_percentage

        FROM order_items

        LEFT JOIN offers ON order_items.offer_id = offers.id

        LEFT JOIN offers_offer_actions_xref ON ((order_items.offer_id = offers_offer_actions_xref.offer_id) AND (order_items.offer_action_id = offers_offer_actions_xref.offer_action_id))

        LEFT JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id

        LEFT JOIN products ON order_items.product_id = products.id

        WHERE

            (order_items.order_id = ?)

            AND (order_items.added_by_offer = '1')

        ORDER BY order_items.id ASC";
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
    $order_items = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $order_items[] = pg_cart_line_offer_row($row);
    }
    // create array that will keep track of offers and actions that have added products
    $offers_and_offer_actions = array();
    // loop through the order items that were added by offers in order to determine if they are still valid
    foreach ($order_items as $order_item) {
        // if the gift's product still exists (a deleted product's line goes),
        // and this offer does not require a code or it has the same code that the customer entered,
        // and this offer is valid,
        // and not only the best offer should be applied for this code or it is the best offer for the code,
        // and the action is still set to add product,
        // and the action still adds the same product as the product for this order item,
        // and
        // if this product has not already been added for this offer and action,
        // or the product is allowed to be added multiple times,
        // then the order item is valid, so update quantity and discount for product
        if (!pg_offer_gift_line_product_gone($order_item) && (($order_item['offer_require_code'] == 0) || (mb_strtolower((string) $order_item['offer_code']) == mb_strtolower((string) $offer_code))) && (validate_offer($order_item['offer_id'], $order_item['ship_to_id']) == true) && (($order_item['offer_only_apply_best_offer'] == 0) || ($order_item['offer_id'] == get_best_offer_id($order_item['offer_code']))) && ($order_item['offer_action_type'] == 'add product') && ($order_item['offer_action_add_product_product_id'] == $order_item['product_id']) && ((in_array($order_item['offer_id'] . '_' . $order_item['offer_action_id'], $offers_and_offer_actions) == false) || (ECOMMERCE_SHIPPING == false) || (ECOMMERCE_RECIPIENT_MODE == 'single recipient') || ($order_item['offer_scope'] == 'order') || ($order_item['product_shippable'] == 0) || ($order_item['offer_multiple_recipients'] == 1))) {
            $discounted_price = pg_offer_gift_price($order_item['product_price'], $order_item['offer_action_add_product_discount_amount'], $order_item['offer_action_add_product_discount_percentage'], pg_market_cart_step());
            // A free gift left alone in its recipient (the last paid line
            // there was taken out) would stop the checkout, so it goes too;
            // the offer still applies, and the loop below puts it among the
            // pending ones for the claim button, as when it first qualified.
            if (($discounted_price <= 0) && ((int) $order_item['ship_to_id'] > 0) && !pg_ship_to_has_paid_line($order_item['ship_to_id'], $order_item['id'])) {
                remove_order_item($order_item['id']);
                continue;
            }
            $discounted_by_offer = 0;
            // if the product that was added is also being discounted, prepare to mark order item accordingly
            if (($order_item['offer_action_add_product_discount_amount'] != 0) || ($order_item['offer_action_add_product_discount_percentage'] != 0)) {
                $discounted_by_offer = 1;
            }
            // The pieces the stock leaves. With none left the line stays as it
            // is: the cart's check takes it out and tells the shopper, once.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/offer_gift_stock.php');
            $gift_units = pg_offer_gift_units($_SESSION['ecommerce']['order_id'] ?? 0, $order_item['product_id'], $order_item['offer_action_add_product_quantity'], $order_item['id']);
            if ($gift_units <= 0) {
                $gift_units = $order_item['offer_action_add_product_quantity'];
            }
            // update order item quantity and price and mark order item as having been affected by an offer
            $query = "UPDATE order_items

                SET

                    quantity = ?,

                    price = ?,

                    discounted_by_offer = ?

                WHERE id = ?";
            $result = db_q($query, array((string) $gift_units, (string) $discounted_price, (string) $discounted_by_offer, (string) $order_item['id'])) or output_error(lang('Query failed.'));
            // if it has not already been remembered that this offer and action have added a product, then remember that
            if (in_array($order_item['offer_id'] . '_' . $order_item['offer_action_id'], $offers_and_offer_actions) == false) {
                $offers_and_offer_actions[] = $order_item['offer_id'] . '_' . $order_item['offer_action_id'];
            }
            // else the order item is no longer valid, so remove order item
        } else {
            remove_order_item($order_item['id']);
        }
    }
    // Every order discount the cart qualifies for. The winner is chosen after
    // the loop, against the cart as it then stands (below).
    $order_discount_candidates = array();
    // pending offers are offers that add product(s) that are ready for the customer to select to add them to the order
    $pending_offers = array();
    $discounted_ship_tos = array();
    // the paid lines gifts are taken from in this pass (apply_offer_gift_to_cart())
    $gift_lines = array();
    // loop through the offers in order prepare to apply offers that discount order, add product, and/or discount shipping
    foreach ($offers as $offer) {
        // loop through the offers actions for this offer, in order to prepare to apply offers
        foreach ($offer['offer_actions'] as $offer_action) {
            // apply offer differently depending on the type of action
            switch ($offer_action['type']) {
                case 'discount order':
                    // if this action actually discounts the order,
                    // then prepare to apply discount
                    if (($offer_action['discount_order_amount'] != 0) || ($offer_action['discount_order_percentage'] != 0)) {
                        // Every order discount is a candidate. Whether the
                        // cart qualifies for it (its required subtotal) is
                        // settled after the loop, against the subtotal the
                        // cart then has: a gift further down this loop taken
                        // from a paid line lowers it, a gift line at a price
                        // raises it, and the answer must not depend on the
                        // order the offers are walked in.
                        $order_discount_candidates[] = array(
                            'offer_id' => $offer['id'],
                            'amount' => $offer_action['discount_order_amount'],
                            'percentage' => $offer_action['discount_order_percentage'],
                            'tiers' => pg_offer_tiers($offer['id']));
                        // if this offer is not valid for the cart as it stands, then if an upsell
                        // has not already been added for it, and there is an upsell, then add upsell
                        if ((validate_offer($offer['id']) == false) && (isset($upsell_offers[$offer['id']]) == false) && (check_upsell($offer) == true)) {
                            $upsell_offers[$offer['id']] = $offer;
                        }
                    }
                    break;
                case 'add product':
                    // if this action actually adds a product, then continue to add pending offer
                    if (($offer_action['add_product_id'] != '') && ($offer_action['add_product_quantity'] != 0)) {
                        // if this offer should be applied at the order level then continue to add pending offer
                        if ((ECOMMERCE_SHIPPING == false) || (ECOMMERCE_RECIPIENT_MODE == 'single recipient') || ($offer['scope'] == 'order') || ($offer_action['add_product_shippable'] == 0)) {
                            // if this offer is valid at the order level, then continue to add pending offer
                            if (validate_offer($offer['id']) == true) {
                                // check if this offer and action have already been applied to this order
                                $query = "SELECT id

                                    FROM order_items

                                    WHERE

                                        (order_id = ?)

                                        AND (offer_id = ?)

                                        AND (offer_action_id = ?)";
                                $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $offer['id'], (string) $offer_action['id'])) or output_error(lang('Query failed.'));
                                // The offer applies, so the gift is placed by the
                                // software: either as a discount on the line the
                                // shopper is already paying for, or as a line of
                                // its own. A recipient that cannot be worked out
                                // is the only thing that still needs asking, and
                                // then the claim button appears as before.
                                if (mysqli_num_rows($result) == 0) {
                                    $gift_ship_to_id = 0;
                                    $gift_needs_recipient = (ECOMMERCE_SHIPPING == true)
                                        && (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient')
                                        && ($offer_action['add_product_shippable'] == 1);
                                    if ($gift_needs_recipient) {
                                        $gift_ship_to_id = get_ship_to_id_for_offer_gift($offer['id']);
                                    }
                                    if ((!$gift_needs_recipient || $gift_ship_to_id)
                                        && (apply_offer_gift_to_cart($offer['id'], $offer_action['id'], $gift_ship_to_id, $gift_lines) == true)) {
                                        // placed
                                    } else {
                                        // if this offer has not been added as a pending offer yet, then prepare array
                                        if (isset($pending_offers[$offer['id']]) == false) {
                                            $pending_offers[$offer['id']] = $offer;
                                            $pending_offers[$offer['id']]['offer_actions'] = array();
                                        }
                                        $pending_offers[$offer['id']]['offer_actions'][] = $offer_action;
                                    }
                                }
                                // else this offer is not valid, so a gift the
                                // shopper refused is forgotten - the reason for
                                // the refusal is gone - and if an upsell has not
                                // already been added for it, and there is an
                                // upsell, then add upsell
                            } else {
                                pg_offer_gift_refused($offer['id'], $offer_action['id'], true);
                                if ((isset($upsell_offers[$offer['id']]) == false) && (check_upsell($offer) == true)) {
                                    $upsell_offers[$offer['id']] = $offer;
                                }
                            }
                            // else this offer should be applied at the recipient level, so continue to add pending offer
                        } else {
                            // check if this offer and action have already been applied to this order
                            $query = "SELECT id

                                FROM order_items

                                WHERE

                                    (order_id = ?)

                                    AND (offer_id = ?)

                                    AND (offer_action_id = ?)";
                            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $offer['id'], (string) $offer_action['id'])) or output_error(lang('Query failed.'));
                            // if this offer and action have not already been applied to order or offer is allowed to be applied to multiple recipients, then continue to add pending offer
                            if ((mysqli_num_rows($result) == 0) || ($offer['multiple_recipients'] == 1)) {
                                $recipient_qualifies = array();
                                // loop through recipients
                                foreach ($ship_tos as $ship_to) {
                                    // The items that are not shipped share the
                                    // id 0 group; it is no recipient, and a
                                    // shippable gift cannot be sent with it.
                                    if (!$ship_to['id']) {
                                        continue;
                                    }
                                    // if offer is valid for this recipient
                                    $qualifies = (validate_offer($offer['id'], $ship_to['id']) == true);
                                    $recipient_qualifies[] = $qualifies;
                                    if ($qualifies) {
                                        // check if this offer and action have already been applied to this recipient
                                        $query = "SELECT id

                                            FROM order_items

                                            WHERE

                                                (order_id = ?)

                                                AND (ship_to_id = ?)

                                                AND (offer_id = ?)

                                                AND (offer_action_id = ?)";
                                        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $ship_to['id'], (string) $offer['id'], (string) $offer_action['id'])) or output_error(lang('Query failed.'));
                                        // The recipient is known here - the offer
                                        // qualified for this one - so the gift is
                                        // placed rather than offered.
                                        if (mysqli_num_rows($result) == 0) {
                                            if (apply_offer_gift_to_cart($offer['id'], $offer_action['id'], $ship_to['id'], $gift_lines) == false) {
                                                // if this offer has not been added as a pending offer yet, then prepare array
                                                if (isset($pending_offers[$offer['id']]) == false) {
                                                    $pending_offers[$offer['id']] = $offer;
                                                    $pending_offers[$offer['id']]['offer_actions'] = array();
                                                }
                                                // if this offer action has not been added as a pending offer action yet, then add it and prepare allowed recipients
                                                if (isset($pending_offers[$offer['id']]['offer_actions'][$offer_action['id']]) == false) {
                                                    $pending_offers[$offer['id']]['offer_actions'][$offer_action['id']] = $offer_action;
                                                    $pending_offers[$offer['id']]['offer_actions'][$offer_action['id']]['allowed_recipients'] = array();
                                                }
                                                $pending_offers[$offer['id']]['offer_actions'][$offer_action['id']]['allowed_recipients'][] = $ship_to['id'];
                                            }
                                        }
                                        // else this offer is not valid for this
                                        // recipient, so an upsell is offered
                                    } else {
                                        if ((isset($upsell_offers[$offer['id']]) == false) && (check_upsell($offer, $ship_to['id']) == true)) {
                                            $upsell_offers[$offer['id']] = $offer;
                                        }
                                    }
                                }
                                // A refused gift is forgotten only when no
                                // recipient qualifies any more.
                                pg_offer_gift_refusal_settle($offer['id'], $offer_action['id'], $recipient_qualifies);
                            }
                        }
                    }
                    break;
                case 'discount shipping':
                    // if shipping is on and there is an actual discount shipping percentage, then continue to discount shipping
                    if ((ECOMMERCE_SHIPPING == true) && ($offer_action['discount_shipping_percentage'] != 0)) {
                        $scope = '';
                        // if this offer should be applied at the order level then remember that
                        if ((ECOMMERCE_RECIPIENT_MODE == 'single recipient') || ($offer['scope'] == 'order')) {
                            $scope = 'order';
                            // else this offer should be applied at the recipient level, so remember that
                        } else {
                            $scope = 'recipient';
                        }
                        // if the scope is order and the offer is valid or the scope is recipient,
                        // then prepare to discount shipping
                        if ((($scope == 'order') && (validate_offer($offer['id']) == true)) || ($scope == 'recipient')) {
                            // loop through the ship tos in order to discount shipping
                            foreach ($ship_tos as $ship_to) {
                                // if this is a real ship to,
                                // and the ship to is complete,
                                // and if the scope is recipient and the offer is valid for this recipient,
                                // or the scope is order,
                                // then prepare to discount shipping
                                if (($ship_to['id'] != 0) && ($ship_to['complete'] == 1) && ((($scope == 'recipient') && (validate_offer($offer['id'], $ship_to['id']) == true)) || ($scope == 'order'))) {
                                    // check if this offer and action is valid for the shipping method
                                    $query = "SELECT offer_action_id

                                        FROM offer_actions_shipping_methods_xref

                                        WHERE

                                            (offer_action_id = ?)

                                            AND (shipping_method_id = ?)";
                                    $result = db_q($query, array((string) $offer_action['id'], (string) $ship_to['shipping_method_id'])) or output_error(lang('Query failed.'));
                                    // if this offer and action is valid for the shipping method then continue to prepare to discount shipping
                                    if (mysqli_num_rows($result) != 0) {
                                        $original_shipping_cost = $ship_to['shipping_cost'];
                                        $discounted_shipping_cost = pg_market_cart_round(pg_percent_off($original_shipping_cost, $offer_action['discount_shipping_percentage']));
                                        // if this offer is going to discount the ship to more than any previous offer so far, use this offer
                                        if ((isset($discounted_ship_tos[$ship_to['id']]) == false) || ($discounted_shipping_cost < $discounted_ship_tos[$ship_to['id']]['shipping_cost'])) {
                                            // if this is the first offer that has discounted this ship to, then prepare array
                                            if (isset($discounted_ship_tos[$ship_to['id']]) == false) {
                                                $discounted_ship_tos[$ship_to['id']] = array();
                                                $discounted_ship_tos[$ship_to['id']]['id'] = $ship_to['id'];
                                            }
                                            $discounted_ship_tos[$ship_to['id']]['shipping_cost'] = $discounted_shipping_cost;
                                            $discounted_ship_tos[$ship_to['id']]['original_shipping_cost'] = $original_shipping_cost;
                                            $discounted_ship_tos[$ship_to['id']]['offer_id'] = $offer['id'];
                                        }
                                    }
                                    // else this offer is not valid, so if an upsell has not already been added for it,
                                    // and there is an upsell, then add upsell
                                } else if ((isset($upsell_offers[$offer['id']]) == false) && (check_upsell($offer, $ship_to['id']) == true)) {
                                    $upsell_offers[$offer['id']] = $offer;
                                }
                            }
                            // else this offer is not valid, so if an upsell has not already been added for it,
                            // and there is an upsell, then add upsell
                        } else if ((isset($upsell_offers[$offer['id']]) == false) && (check_upsell($offer) == true)) {
                            $upsell_offers[$offer['id']] = $offer;
                        }
                    }
                    break;
            }
        }
    }
    // The loop can lower an item's price after an order discount was found - a
    // gift taken from a paid line - so the candidates are judged against the
    // cart as it now stands: each one's required subtotal with the subtotal
    // that is left (one answer whatever the order the offers came in), then
    // the best one, a ladder's rung for what is left, a percentage of what is
    // left beside the donations, and never more than that.
    $best_order_discount_offer_id = 0;
    $best_order_discount = 0;
    if ($order_discount_candidates) {
        $final_subtotal = get_order_subtotal();
        $qualified_candidates = array();
        foreach ($order_discount_candidates as $candidate) {
            if (validate_offer($candidate['offer_id'], 0, $final_subtotal) == true) {
                $qualified_candidates[] = $candidate;
            }
        }
        list($best_order_discount_offer_id, $best_order_discount) = pg_order_discount_pick($qualified_candidates, $final_subtotal, pg_cart_discount_base()['all'], pg_market_cart_step());
    }
    // The order keeps the winning offer, or none. A stored offer is cleared
    // also when the session holds no amount for it: a cart retrieved in a new
    // session (a saved cart link, the order history) still names the offer
    // its earlier session won, which the cart would list as applied and the
    // usage limit would count once the order is placed without the discount.
    db(pg_order_discount_offer_update_sql($_SESSION['ecommerce']['order_id'] ?? 0, $best_order_discount_offer_id));
    if ($best_order_discount_offer_id != 0) {
        $_SESSION['ecommerce']['order_discount'] = $best_order_discount;
    } else {
        unset($_SESSION['ecommerce']['order_discount']);
    }
    // if shipping is on, then loop through discounted ship tos in order to discount them
    if (ECOMMERCE_SHIPPING == true) {
        foreach ($discounted_ship_tos as $discounted_ship_to) {
            $query = "UPDATE ship_tos

                SET

                    shipping_cost = ?,

                    original_shipping_cost = ?,

                    offer_id = ?

                WHERE id = ?";
            $result = db_q($query, array((string) $discounted_ship_to['shipping_cost'], (string) $discounted_ship_to['original_shipping_cost'], (string) $discounted_ship_to['offer_id'], (string) $discounted_ship_to['id'])) or output_error(lang('Query failed.'));
        }
    }
    // The order discount was worked out over every line, but today's charge
    // holds only the lines charged today: a recurring line that starts later
    // is not. It is never more than that charge, so the cart, the order pages
    // and submit_order() agree on a total that does not drop below its tax
    // and shipping, nor below a donation in it. A discount that comes to
    // nothing uses up no offer.
    if (!empty($_SESSION['ecommerce']['order_discount'])) {
        $charged_discount = pg_order_charged_discount($_SESSION['ecommerce']['order_discount'], pg_cart_discount_base()['today']);
        if ($charged_discount > 0) {
            $_SESSION['ecommerce']['order_discount'] = $charged_discount;
        } else {
            db("UPDATE orders SET discount_offer_id = '0' WHERE id = '" . e($_SESSION['ecommerce']['order_id'] ?? '') . "'");
            unset($_SESSION['ecommerce']['order_discount']);
        }
    }
    // An up-sell message has no button when its page was deleted or lies in
    // the Recycle Bin: it would lead to the home page or an error page.
    foreach ($upsell_offers as $key => $upsell_offer) {
        if (pg_live_page_name($upsell_offer['upsell_action_page_id']) === '') {
            $upsell_offers[$key]['upsell_action_page_id'] = 0;
        }
    }
    return array(
        'pending_offers' => $pending_offers,
        'upsell_offers' => $upsell_offers
    );
}
// "Almost there" for a product-group condition: the cart already holds the
// required count minus the trigger. Same shape as the offer_rules product
// check, so an offer that names a group nudges the customer the same way one
// that lists the products does.
function pg_offer_group_upsell_met($offer_id, $trigger_quantity, $ship_to_id = 0)
{
    $conditions = pg_offer_conditions($offer_id);
    if (!$conditions) {
        return true;
    }
    require_once(PG_FUNCTIONS_DIR . '/check_for_products_in_cart.php');
    foreach ($conditions as $condition) {
        if ($condition['type'] != 'product group') {
            continue;
        }
        $group_ids = array();
        foreach (explode(',', (string) $condition['text_value']) as $group_id) {
            $group_id = (int) $group_id;
            if ($group_id > 0) {
                $group_ids[] = $group_id;
            }
        }
        if (!$group_ids) {
            return false;
        }
        $needed = ((int) $condition['int_value'] > 0) ? (int) $condition['int_value'] : 1;
        $needed = $needed - (int) $trigger_quantity;
        // The trigger reaches back further than the condition asks for, so
        // there is nothing left to nudge about: the condition is already met.
        if ($needed < 1) {
            continue;
        }
        $product_ids = pg_offer_group_products($group_ids);
        if (!$product_ids) {
            return false;
        }
        $products = array();
        foreach ($product_ids as $product_id) {
            $products[] = array('id' => (int) $product_id);
        }
        if (check_for_products_in_cart(array(
            'products'   => $products,
            'quantity'   => $needed,
            'items_only' => pg_offer_frees_cheapest($offer_id),
            'recipient'  => array('id' => $ship_to_id))) == false) {
            return false;
        }
    }
    return true;
}

function check_upsell($offer, $ship_to_id = 0, $subtotal = '')
{
    // if upsell is disabled for offer, then return false
    if (!$offer['upsell']) {
        return false;
    }
    // A condition about the customer is not something the cart can fix, so an
    // offer they do not qualify for is never offered as an up-sell.
    if (pg_offer_customer_conditions_met($offer['id']) == false) {
        return false;
    }
    if (pg_offer_group_upsell_met($offer['id'], $offer['upsell_trigger_quantity'], $ship_to_id) == false) {
        return false;
    }
    // if a subtotal was not passed then get dynamic subtotal
    if ($subtotal === '') {
        $subtotal = get_order_subtotal();
    }
    $required_products = db_items("

        SELECT product_id AS id FROM offer_rules_products_xref

        WHERE offer_rule_id = '" . e($offer['offer_rule_id']) . "'");
    if (pg_offer_rule_products_gone($offer['offer_rule_required_quantity'], $required_products)) {
        return false;
    }
    require_once(PG_FUNCTIONS_DIR . '/check_for_products_in_cart.php');
    // if required subtotal is valid and required product and quantity is valid with triggers taken into account,
    // then offer should be displayed as an upsell offer
    if (
        (($offer['upsell_trigger_subtotal'] == 0) or ($offer['offer_rule_required_subtotal'] == 0) or ($subtotal >= $offer['offer_rule_required_subtotal'] - $offer['upsell_trigger_subtotal'])) and (!$offer['upsell_trigger_quantity'] or !$offer['offer_rule_required_quantity'] or !$required_products or check_for_products_in_cart(array(
            'products' => $required_products,
            'quantity' => $offer['offer_rule_required_quantity'] - $offer['upsell_trigger_quantity'],
            'items_only' => pg_offer_frees_cheapest($offer['id']),
            'recipient' => array(
                'id' => $ship_to_id
            )
        )))
    ) {
        return true;
    }
    return false;
}

// Whether a rule asked for a quantity of products that are all deleted since:
// a deleted product leaves the rule's list, and an empty list otherwise reads
// as "no product required", which gave the offer to every cart. The editor
// writes quantity 0 for a rule without a products condition. Pure.
function pg_offer_rule_products_gone($required_quantity, $required_products)
{
    return ((int) $required_quantity > 0) && !$required_products;
}

// get the best offer for offers that share the same offer code
// we determine the best offer by finding the offer which gives the largest discount
function get_best_offer_id($offer_code, $scope = '')
{
    $sql_scope = "";
    // if scope is defined, then prepare to only get offers for that scope
    if ($scope != '') {
        $sql_scope = "AND (offers.scope = '" . $scope . "')";
    }
    // Get all active offers for the offer code so we can determine which is the best.
    $query = "SELECT

            offers.id,

            offers.scope,

            offers.multiple_recipients

        FROM offers

        WHERE

            (offers.status = 'enabled')

            AND (offers.start_date <= CURRENT_DATE())

            AND (CURRENT_DATE() <= offers.end_date)

            AND (offers.code = '" . escape($offer_code) . "')

            " . $sql_scope;
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    $offers = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $offers[] = pg_market_cart_offer_row($row);
    }
    // if there is one offer, it is the best offer, so return id
    if (count($offers) == 1) {
        return $offers[0]['id'];
    }
    $best_order_discount = 0;
    $best_order_discount_offer_id = 0;
    // The guest view (pg_offer_guest_view()) weighs the offers against an
    // empty cart.
    $cart_order_id = pg_offer_guest_view() ? '' : ($_SESSION['ecommerce']['order_id'] ?? '');
    // get order items so we can prepare array for ship tos and order items so we can loop through them later to determine discounts
    $query = "SELECT

            order_items.id,

            order_items.product_id,

            order_items.added_by_offer,

            order_items.ship_to_id,

            order_items.quantity,

            products.price AS product_price,

            products.selection_type AS product_selection_type,

            ship_tos.complete,

            ship_tos.shipping_method_id,

            ship_tos.shipping_cost,

            ship_tos.original_shipping_cost

        FROM order_items

        LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id

        LEFT JOIN products ON order_items.product_id = products.id

        WHERE order_items.order_id = ?" . pg_order_item_active_sql();
    $result = db_q($query, array((string) $cart_order_id)) or output_error(lang('Query failed.'));
    $ship_tos = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $row = pg_cart_line_offer_row($row);
        // if this ship to has not been added yet, then add it
        if (isset($ship_tos[$row['ship_to_id']]) == false) {
            $ship_tos[$row['ship_to_id']] = array();
            $ship_tos[$row['ship_to_id']]['id'] = $row['ship_to_id'];
            $ship_tos[$row['ship_to_id']]['complete'] = $row['complete'];
            $ship_tos[$row['ship_to_id']]['shipping_method_id'] = $row['shipping_method_id'];
            $ship_tos[$row['ship_to_id']]['shipping_cost'] = $row['shipping_cost'];
            $ship_tos[$row['ship_to_id']]['original_shipping_cost'] = $row['original_shipping_cost'];
            $ship_tos[$row['ship_to_id']]['order_items'] = array();
        }
        $ship_tos[$row['ship_to_id']]['order_items'][] = $row;
    }
    // An order discount leaves the cart's donations alone; no item discount
    // lowers them either.
    $donations = get_order_subtotal() - pg_cart_discount_base()['all'];
    $largest_discount_amount = 0;
    $largest_number_of_added_products = 0;
    $best_offer_id = 0;
    // loop through active offers so we can determine which offer gives the largest discount
    foreach ($offers as $offer) {
        // get offer actions for this offer
        $query = "SELECT

                offer_actions.id,

                offer_actions.type,

                offer_actions.discount_order_amount,

                offer_actions.discount_order_percentage,

                offer_actions.discount_product_product_id,

                offer_actions.discount_product_group_id,

                offer_actions.discount_product_target,

                offer_actions.discount_product_amount,

                offer_actions.discount_product_percentage,

                offer_actions.add_product_product_id,

                offer_actions.add_product_quantity,

                offer_actions.add_product_discount_amount,

                offer_actions.add_product_discount_percentage,

                offer_actions.discount_shipping_percentage,

                discount_products.id AS discount_product_id,

                discount_products.shippable AS discount_product_shippable,

                add_products.id AS add_product_id,

                add_products.shippable AS add_product_shippable,

                add_products.price AS add_product_price

            FROM offers_offer_actions_xref

            LEFT JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id

            LEFT JOIN products AS discount_products ON offer_actions.discount_product_product_id = discount_products.id

            " . pg_offer_gift_product_join_sql('add_products') . pg_offer_gift_dated_sql('add_products') . "

            WHERE offers_offer_actions_xref.offer_id = ?";
        $result = db_q($query, array((string) $offer['id'])) or output_error(lang('Query failed.'));
        $offer_actions = array();
        while ($row = mysqli_fetch_assoc($result)) {
            $offer_actions[] = pg_market_cart_offer_row($row);
        }
        $discounted_order_items = array();
        // The member's agreed prices count as in apply_offers_to_cart(): an
        // offer is worth only what it takes off below them.
        $member_prices = pg_market_cart_member_prices(pg_erp_member_prices());
        // get subtotal
        // we need the subtotal because we need to keep track of how the subtotal is changed as order items are discounted
        // in order for us to determine if offers are valid
        $subtotal = get_order_subtotal();
        // loop through the offer actions in order to determine order item discounts
        // we check for order item discounts first, because they will affect the subtotal which could affect the validity of other types of offers
        foreach ($offer_actions as $offer_action) {
            // if this offer action discounts order items, then continue
            if (($offer_action['type'] == 'discount product') && (pg_offer_action_has_product_target($offer_action)) && (($offer_action['discount_product_amount'] != 0) || ($offer_action['discount_product_percentage'] != 0))) {
                $scope = '';
                // if this offer should be applied at the order level then remember that
                if ((ECOMMERCE_SHIPPING == false) || (ECOMMERCE_RECIPIENT_MODE == 'single recipient') || ($offer['scope'] == 'order') || (pg_offer_action_target_shippable($offer_action, $ship_tos) == 0)) {
                    $scope = 'order';
                    // else this offer should be applied at the recipient level, so remember that
                } else {
                    $scope = 'recipient';
                }
                // if the scope is order and the offer is valid or the scope is recipient,
                // then determine discount amount
                if ((($scope == 'order') && (validate_offer($offer['id'], 0, $subtotal) == true)) || ($scope == 'recipient')) {
                    $cheapest_units = ($scope == 'order') ? pg_offer_cheapest_units($offer['id'], $offer_action) : array();
                    // loop through ship tos in order to loop through order items
                    foreach (pg_offer_action_ship_tos($offer_action, $scope, $ship_tos) as $ship_to) {
                        // if the scope is recipient and the offer is valid for this recipient or the scope is order,
                        // then determine discount amount
                        if ((($scope == 'recipient') && (validate_offer($offer['id'], $ship_to['id'], $subtotal) == true)) || ($scope == 'order')) {
                            if ($scope == 'recipient') {
                                $cheapest_units = pg_offer_cheapest_units($offer['id'], $offer_action, $ship_to['id']);
                            }
                            // loop through order items for this ship to in order to determine discount amount
                            foreach ($ship_to['order_items'] as $order_item) {
                                // if this offer discounts this product
                                // and this order item was not added by an offer,
                                // then determine discount
                                if ((pg_offer_action_targets_item($offer_action, $order_item, $cheapest_units)) && ($order_item['added_by_offer'] == 0)) {
                                    $discounted_price = pg_offer_product_discount_price($order_item['product_price'], $offer_action['discount_product_amount'], $offer_action['discount_product_percentage'], pg_market_cart_step());
                                    // The price the item stands at without an offer: the list
                                    // price, or the member's agreed price, which an offer has to
                                    // beat to take the item (erp_storefront_price()).
                                    $line_price = $order_item['product_price'];
                                    if (isset($member_prices[(int) $order_item['product_id']])) {
                                        $member = pg_cart_line_member_price($order_item['id'], $member_prices[(int) $order_item['product_id']]);
                                        if (erp_storefront_price($member['list'], $member['terms'], $discounted_price)['source'] !== 'offer') {
                                            continue;
                                        }
                                        $line_price = $member['price'];
                                    }
                                    // Worked out as apply_offers_to_cart() charges it: the
                                    // cheapest-item target is worth the units it picked.
                                    $discounted_price = pg_offer_spread_unit_price($line_price, $order_item['quantity'], $discounted_price, pg_offer_action_discounted_units($offer_action, $order_item['quantity'], $cheapest_units[(int) $order_item['id']] ?? 0), pg_market_cart_step());
                                    // if this offer is going to discount the product more than any previous offer so far, use this offer
                                    if ((isset($discounted_order_items[$order_item['id']]) == false) || ($discounted_price < $discounted_order_items[$order_item['id']]['price'])) {
                                        // if this is the first offer that has discounted this order item, then prepare array
                                        if (isset($discounted_order_items[$order_item['id']]) == false) {
                                            $discounted_order_items[$order_item['id']] = array();
                                        }
                                        $discounted_order_items[$order_item['id']]['price'] = $discounted_price;
                                        // add previous discount for this order item (if one exists) back to subtotal
                                        $subtotal = $subtotal + ($discounted_order_items[$order_item['id']]['discount'] ?? 0);
                                        // set new discount for this order item
                                        $discounted_order_items[$order_item['id']]['discount'] = ($line_price - $discounted_price) * $order_item['quantity'];
                                        // reduce subtotal by new discount for this order item
                                        // we do this so when we validate other offers, we will be validating with the most recent subtotal that we know about
                                        $subtotal = $subtotal - $discounted_order_items[$order_item['id']]['discount'];
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        $best_order_discount = 0;
        $add_product_discount = 0;
        $discounted_ship_tos = array();
        $number_of_added_products = 0;
        // loop through the offer actions in order to determine the discount amount for discount order, add product, and/or discount shipping actions
        foreach ($offer_actions as $offer_action) {
            // determine discount amount differently based on the type of action
            switch ($offer_action['type']) {
                case 'discount order':
                    // if this action actually discounts the order,
                    // then continue to determine discount amount
                    if (($offer_action['discount_order_amount'] != 0) || ($offer_action['discount_order_percentage'] != 0)) {
                        // if this offer is valid,
                        // then determine discount amount
                        if (validate_offer($offer['id'], 0, $subtotal) == true) {
                            // The same value the cart is charged: below a
                            // ladder's first rung this offer takes nothing off.
                            $order_discount = pg_order_discount_pick(array(array(
                                'offer_id' => $offer['id'],
                                'amount' => $offer_action['discount_order_amount'],
                                'percentage' => $offer_action['discount_order_percentage'],
                                'tiers' => pg_offer_tiers($offer['id']),
                            )), $subtotal, $subtotal - $donations, pg_market_cart_step())[1];
                            // if this is the best order discount, then remember that
                            if ($order_discount > $best_order_discount) {
                                $best_order_discount = $order_discount;
                            }
                        }
                    }
                    break;
                case 'add product':
                    // If this action actually adds a product, then continue to determine discount
                    // amount and number of products added.
                    if (($offer_action['add_product_id'] != '') && ($offer_action['add_product_quantity'] != 0)) {
                        // if this offer should be applied at the order level then continue to determine discount amount
                        if ((ECOMMERCE_SHIPPING == false) || (ECOMMERCE_RECIPIENT_MODE == 'single recipient') || ($offer['scope'] == 'order') || ($offer_action['add_product_shippable'] == 0)) {
                            // if this offer is valid at the order level, then continue to to determine discount amount
                            if (validate_offer($offer['id'], 0, $subtotal) == true) {
                                // If the product is discounted then get discount.
                                if ($offer_action['add_product_discount_amount'] or $offer_action['add_product_discount_percentage']) {
                                    $discounted_price = pg_offer_gift_price($offer_action['add_product_price'], $offer_action['add_product_discount_amount'], $offer_action['add_product_discount_percentage'], pg_market_cart_step());
                                    // add discount for this added product to add product discount (multiply discount by quantity)
                                    $add_product_discount = $add_product_discount + (($offer_action['add_product_price'] - $discounted_price) * $offer_action['add_product_quantity']);
                                }
                                $number_of_added_products += $offer_action['add_product_quantity'];
                            }
                            // else this offer should be applied at the recipient level, so continue to determine discount amount for added product
                        } else {
                            // loop through recipients in order to determine the discount amount for the added product
                            foreach ($ship_tos as $ship_to) {
                                // if offer is valid for this recipient then continue to determine the discount amount for the added product
                                if (validate_offer($offer['id'], $ship_to['id'], $subtotal) == true) {
                                    // If the product is discounted then get discount.
                                    if ($offer_action['add_product_discount_amount'] or $offer_action['add_product_discount_percentage']) {
                                        $discounted_price = pg_offer_gift_price($offer_action['add_product_price'], $offer_action['add_product_discount_amount'], $offer_action['add_product_discount_percentage'], pg_market_cart_step());
                                        // add discount for this added product to discount amount (multiply discount by quantity)
                                        $add_product_discount = $add_product_discount + (($offer_action['add_product_price'] - $discounted_price) * $offer_action['add_product_quantity']);
                                    }
                                    $number_of_added_products += $offer_action['add_product_quantity'];
                                    // if this offer is not allowed to be applied to multiple recipients,
                                    // then we don't need to loop through any more recipients so break out of the loop
                                    if ($offer['multiple_recipients'] == 0) {
                                        break;
                                    }
                                }
                            }
                        }
                    }
                    break;
                case 'discount shipping':
                    // if shipping is on and there is an actual discount shipping percentage, then continue to determine discount amount
                    if ((ECOMMERCE_SHIPPING == true) && ($offer_action['discount_shipping_percentage'] != 0)) {
                        $scope = '';
                        // if this offer should be applied at the order level then remember that
                        if ((ECOMMERCE_RECIPIENT_MODE == 'single recipient') || ($offer['scope'] == 'order')) {
                            $scope = 'order';
                            // else this offer should be applied at the recipient level, so remember that
                        } else {
                            $scope = 'recipient';
                        }
                        // if the scope is order and the offer is valid or the scope is recipient,
                        // then continue to determine discount amount
                        if ((($scope == 'order') && (validate_offer($offer['id'], 0, $subtotal) == true)) || ($scope == 'recipient')) {
                            // loop through the ship tos in order to determine discount amount
                            foreach ($ship_tos as $ship_to) {
                                // if this is a real ship to,
                                // and the ship to is complete,
                                // and if the scope is recipient and the offer is valid for this recipient,
                                // or the scope is order,
                                // then determine discount amount
                                if (($ship_to['id'] != 0) && ($ship_to['complete'] == 1) && ((($scope == 'recipient') && (validate_offer($offer['id'], $ship_to['id'], $subtotal) == true)) || ($scope == 'order'))) {
                                    // check if this offer and action is valid for the shipping method
                                    $query = "SELECT offer_action_id

                                        FROM offer_actions_shipping_methods_xref

                                        WHERE

                                            (offer_action_id = ?)

                                            AND (shipping_method_id = ?)";
                                    $result = db_q($query, array((string) $offer_action['id'], (string) $ship_to['shipping_method_id'])) or output_error(lang('Query failed.'));
                                    // if this offer and action is valid for the shipping method then determine discount amount
                                    if (mysqli_num_rows($result) != 0) {
                                        // if there is an original shipping cost, then use that for the original shipping cost
                                        if ($ship_to['original_shipping_cost'] != 0) {
                                            $original_shipping_cost = $ship_to['original_shipping_cost'];
                                            // else there is not an original shipping cost, so use shipping cost for original shipping cost
                                        } else {
                                            $original_shipping_cost = $ship_to['shipping_cost'];
                                        }
                                        $discounted_shipping_cost = pg_market_cart_round(pg_percent_off($original_shipping_cost, $offer_action['discount_shipping_percentage']));
                                        // if this offer is going to discount the ship to more than any previous offer so far, use this offer
                                        if ((isset($discounted_ship_tos[$ship_to['id']]) == false) || ($discounted_shipping_cost < $discounted_ship_tos[$ship_to['id']]['shipping_cost'])) {
                                            // if this is the first offer that has discounted this ship to, then prepare array
                                            if (isset($discounted_ship_tos[$ship_to['id']]) == false) {
                                                $discounted_ship_tos[$ship_to['id']] = array();
                                            }
                                            $discounted_ship_tos[$ship_to['id']]['shipping_cost'] = $discounted_shipping_cost;
                                            // set new discount for this order item
                                            $discounted_ship_tos[$ship_to['id']]['discount'] = $original_shipping_cost - $discounted_shipping_cost;
                                        }
                                    }
                                }
                            }
                        }
                    }
                    break;
            }
        }
        // start discount amount off with best order discount for this offer
        $discount_amount = $best_order_discount;
        // loop through the discounted order items for this offer in order to add to discount amount
        foreach ($discounted_order_items as $discounted_order_item) {
            $discount_amount += $discounted_order_item['discount'];
        }
        // add the add product discount to the discount amount
        $discount_amount += $add_product_discount;
        // loop through the discounted ship tos for this offer in order to add to discount amount
        foreach ($discounted_ship_tos as $discounted_ship_to) {
            $discount_amount += $discounted_ship_to['discount'];
        }
        // If this offer is the first offer in this group or if the discount amount for this offer
        // is the largest discount amount, or if this offer has the same discount however it adds
        // more products, then remember that this is the best offer so far.  We take into account
        // added products, because sometimes an offer will add a free product, where the price of
        // the product is already zero, and is not discounted by the offer.  Therefore, we want
        // to give some credit to the offer as possibly being the best offer if it adds products.
        // A discount has the highest importance, and the number of added products has a
        // secondary importance.
        if (($best_offer_id == 0) or ($discount_amount > $largest_discount_amount) or ($discount_amount == $largest_discount_amount and $number_of_added_products > $largest_number_of_added_products)) {
            $largest_discount_amount = $discount_amount;
            $largest_number_of_added_products = $number_of_added_products;
            $best_offer_id = $offer['id'];
        }
    }
    return $best_offer_id;
}
function get_best_shipping_discount_offer($ship_to_id, $shipping_method_id)
{
    // get special offer code that shopper might have entered
    $query = "SELECT special_offer_code FROM orders WHERE id = ?";
    $rows = db_q_rows($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? '')));

    // No row when there is no order in the session yet.
    $special_offer_code = isset($rows[0]['special_offer_code']) ? $rows[0]['special_offer_code'] : '';
    $offer_code = '';
    // if there is a special offer code for this order, then get offer code because the special offer code might just be a key code
    if ($special_offer_code != '') {
        $offer_code = get_offer_code_for_special_offer_code($special_offer_code);
    }
    // get all active offers so we can find the best shipping discount
    $query = "SELECT

            offers.id,

            offers.code,

            offers.only_apply_best_offer

        FROM offers

        WHERE

            (offers.status = 'enabled')

            AND (offers.start_date <= CURRENT_DATE())

            AND (CURRENT_DATE() <= offers.end_date)

            AND ((offers.require_code = 0) OR (offers.code = ?))

        ORDER BY offers.code ASC";
    $offers = db_q_rows($query, array((string) $offer_code));
    // prepare to get best offers (including non-competing offers and competing offers that are the best offer)
    // competing offers are offers that share the same code but where only the best offer will be applied
    $best_offers = array();
    // create array to store the best offer id's for offer codes, so we don't have to look up the best offer multiple times
    $best_offer_ids = array();
    // loop through the offers in order to get best offers
    foreach ($offers as $key => $offer) {
        $previous_offer_code = '';
        // if this is not the first offer, then get previous offer code
        if ($key != 0) {
            $previous_offer_code = $offers[$key - 1]['code'];
        }
        $next_offer_code = '';
        // if this is not the last offer, then get next offer code
        if ($key != (count($offers) - 1)) {
            $next_offer_code = $offers[$key + 1]['code'];
        }
        // if this is not the first offer and the previous offer had the same code,
        // or if this is not the last offer and the next offer had the same code,
        // and if this offer is set so only the best offer is applied,
        // then this is a competing offer, so determine if offer is the best offer
        if ((($key != 0) && pg_offer_codes_same($offer['code'], $previous_offer_code) || ($key != (count($offers) - 1)) && pg_offer_codes_same($offer['code'], $next_offer_code)) && ($offer['only_apply_best_offer'] == 1)) {
            $best_offer_id = '';
            // if the best offer id has already been found for this offer code, then get it
            if (isset($best_offer_ids[pg_offer_code_key($offer['code'])]) == true) {
                $best_offer_id = $best_offer_ids[pg_offer_code_key($offer['code'])];
                // else the best offer id has not already been found for this offer code, so get it
                // and then remember it by adding to array
            } else {
                $best_offer_id = get_best_offer_id($offer['code']);
                $best_offer_ids[pg_offer_code_key($offer['code'])] = $best_offer_id;
            }
            // if this offer is the best offer, then add it to array
            if ($offer['id'] == $best_offer_id) {
                $best_offers[] = $offer;
            }
            // else this is not a competing offer, so it is a best offer, so add it to array
        } else {
            $best_offers[] = $offer;
        }
    }
    // set active offers to all the best offers
    $offers = $best_offers;
    $best_offer_id = 0;
    $best_discount_shipping_percentage = 0;
    // loop through all active offers so we can find the best shipping discount
    foreach ($offers as $offer) {
        // if the offer is valid for this recipient, then continue to check if this offer has the best shipping discount
        if (validate_offer($offer['id'], $ship_to_id) == true) {
            // get offer actions for this offer that discount shipping and that are valid for this shipping method
            $query = "SELECT offer_actions.discount_shipping_percentage

                FROM offers_offer_actions_xref

                LEFT JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id

                LEFT JOIN offer_actions_shipping_methods_xref ON offer_actions.id = offer_actions_shipping_methods_xref.offer_action_id

                WHERE

                    (offers_offer_actions_xref.offer_id = ?)

                    AND (offer_actions.type = 'discount shipping')

                    AND (offer_actions.discount_shipping_percentage != '0')

                    AND (offer_actions_shipping_methods_xref.shipping_method_id = ?)";
            $offer_actions = db_q_rows($query, array((string) $offer['id'], (string) $shipping_method_id));
            // loop through the offer actions in order to find the best shipping discount
            foreach ($offer_actions as $offer_action) {
                // if this offer provides the best shipping discount so far then remember that
                if ($offer_action['discount_shipping_percentage'] > $best_discount_shipping_percentage) {
                    $best_offer_id = $offer['id'];
                    $best_discount_shipping_percentage = $offer_action['discount_shipping_percentage'];
                }
            }
        }
    }
    // if an offer was found, then return it
    if ($best_discount_shipping_percentage > 0) {
        return array(
            'id' => $best_offer_id,
            'discount_shipping_percentage' => $best_discount_shipping_percentage
        );
        // else an offer was not found, so return false
    } else {
        return false;
    }
}
// create function that will check if there are any active shipping discounts
// we do this in order to improve performance by not running unnecessary queries
function check_if_active_shipping_discount_offer_exists()
{
    // get special offer code that shopper might have entered
    $query = "SELECT special_offer_code FROM orders WHERE id = ?";
    $rows = db_q_rows($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? '')));

    // No row when there is no order in the session yet.
    $special_offer_code = isset($rows[0]['special_offer_code']) ? $rows[0]['special_offer_code'] : '';
    $offer_code = '';
    // if there is a special offer code for this order, then get offer code because the special offer code might just be a key code
    if ($special_offer_code != '') {
        $offer_code = get_offer_code_for_special_offer_code($special_offer_code);
    }
    $query = "SELECT COUNT(offers_offer_actions_xref.offer_action_id)

        FROM offers_offer_actions_xref

        LEFT JOIN offers ON offers_offer_actions_xref.offer_id = offers.id

        LEFT JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id

        WHERE

            (offers.status = 'enabled')

            AND (offers.start_date <= CURRENT_DATE())

            AND (CURRENT_DATE() <= offers.end_date)

            AND ((offers.require_code = 0) OR (offers.code = ?))

            AND (offer_actions.type = 'discount shipping')

            AND (offer_actions.discount_shipping_percentage != '0')";
    $result = db_q($query, array((string) $offer_code)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_row($result);
    // if there is at least one active shipping discount offer, then return that
    if ($row[0] > 0) {
        return true;
        // else there is not an active shipping discount offer, so return that
    } else {
        return false;
    }
}
/**
 * Adds the campaign gift (pending offer) whose add_pending_offer_<offer>_<action>
 * button was posted.
 *
 * @param liveform $liveform Collects the refusals shown on the next page
 * @param bool     $redirect Send the visitor to the page named by the posted
 *                           page_id and exit, as the classic Shopping Cart and
 *                           Express Order pages expect. The designer cart's
 *                           handler (cart_action.php) posts no page_id and
 *                           redirects to its own send_to, so it passes false.
 */
function add_pending_offers($liveform, $redirect = true)
{
    // if pending offers form was submitted
    if (!empty($_POST['pending_offers'])) {
        // loop through all submitted fields in order to determine if a pending offer was requested to be added
        foreach ($_POST as $key => $value) {
            // if the name of the field starts with "add_pending_offer_",
            // then a pending offer was requested to be added, so continue to add pending offers
            if (mb_substr($key, 0, 18) == 'add_pending_offer_') {
                // get the offer id and offer action id from the field name
                $offer_id_and_offer_action_id = mb_substr($key, 18);
                $offer_id_and_offer_action_id_parts = explode('_', $offer_id_and_offer_action_id);
                $offer_id = $offer_id_and_offer_action_id_parts[0];
                $offer_action_id = $offer_id_and_offer_action_id_parts[1];
                // get special offer code for this order
                $query = "SELECT special_offer_code FROM orders WHERE id = ?";
                $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
                $row = mysqli_fetch_assoc($result);
                $special_offer_code = $row['special_offer_code'] ?? '';
                $offer_code = '';
                // if there is a special offer code for this order, then get offer code because the special offer code might just be a key code
                if ($special_offer_code != '') {
                    $offer_code = get_offer_code_for_special_offer_code($special_offer_code);
                }
                // get offer and action info for the pending offer that the customer requested to add
                $query = "SELECT

                        offer_actions.id,

                        offer_actions.add_product_product_id,

                        offer_actions.add_product_quantity,

                        offer_actions.add_product_discount_amount,

                        offer_actions.add_product_discount_percentage,

                        offers.id AS offer_id,

                        offers.scope AS offer_scope,

                        offers.multiple_recipients AS offer_multiple_recipients,

                        add_products.shippable AS add_product_shippable,

                        add_products.price AS add_product_price,

                        add_products.name AS add_product_name

                    FROM offers_offer_actions_xref

                    LEFT JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id

                    LEFT JOIN offers ON offers_offer_actions_xref.offer_id = offers.id

                    " . pg_offer_gift_product_join_sql('add_products') . pg_offer_gift_dated_sql('add_products') . "

                    WHERE

                        (offer_actions.id = ?)

                        AND (offers.id = ?)

                        AND (offers.status = 'enabled')

                        AND (offers.start_date <= CURRENT_DATE())

                        AND (CURRENT_DATE() <= offers.end_date)

                        AND ((offers.require_code = 0) OR (offers.code = ?))

                        AND (offer_actions.type = 'add product')

                        AND (add_products.id IS NOT NULL)

                        AND (offer_actions.add_product_quantity != '0')";
                $result = db_q($query, array((string) $offer_action_id, (string) $offer_id, (string) $offer_code)) or output_error(lang('Query failed.'));
                // if an offer was not found
                if (mysqli_num_rows($result) == 0) {
                    $liveform->mark_error('pending_offer', lang('The offer that you tried to add no longer exists or is no longer active.'));
                }
                // if there are no errors so far, continue
                if ($liveform->check_form_errors() == false) {
                    $offer_action = pg_market_cart_offer_row(mysqli_fetch_assoc($result));
                    // Only the multi-recipient branch below resolves a recipient; every other
                    // path inserts the item without one.
                    $ship_to_id = 0;
                    $ship_to = '';
                    $add_name = '';
                    // if shipping is on, recipient mode is multi-recipient, and the offer is adding a product that is shippable
                    // make sure that a recipient was selected or entered
                    if ((ECOMMERCE_SHIPPING == true) && (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient') && ($offer_action['add_product_shippable'] == 1)) {
                        // One value each; one posted as an array counts as not given.
                        $ship_to = $_POST['pending_offer_' . $offer_action['offer_id'] . '_' . $offer_action['id'] . '_ship_to'] ?? '';
                        $add_name = $_POST['pending_offer_' . $offer_action['offer_id'] . '_' . $offer_action['id'] . '_add_name'] ?? '';
                        $ship_to = is_string($ship_to) ? $ship_to : '';
                        $add_name = is_string($add_name) ? $add_name : '';
                        if ($add_name == lang('or add name')) {
                            $add_name = '';
                        }
                        // Nothing was chosen because the screen had nothing to
                        // ask: the gift belongs to whoever is paying for what
                        // earned it, and the software knows that recipient.
                        if (!$ship_to && !$add_name) {
                            $ship_to_id = get_ship_to_id_for_offer_gift($offer_action['offer_id']);
                            if ($ship_to_id) {
                                $ship_to = (string) db_value("SELECT ship_to_name FROM ship_tos WHERE id = '" . e($ship_to_id) . "'");
                            }
                        }
                        // if ship to was not selected and a name was not entered, then prepare error
                        if (!$ship_to && !$add_name) {
                            $liveform->mark_error('pending_offer_' . $offer_action['offer_id'] . '_' . $offer_action['id'] . '_ship_to', lang('The offer that you attempted to add requires a recipient.'));
                            $liveform->mark_error('pending_offer_' . $offer_action['offer_id'] . '_' . $offer_action['id'] . '_add_name', '');
                            $liveform->assign_field_value('pending_offer_' . $offer_action['offer_id'] . '_' . $offer_action['id'] . '_add_name', lang('or add name'));
                            // else get ship to id
                        } else {
                            // 0 for a name the order has no recipient of yet
                            $ship_to_id = pg_ship_to_find_id(pg_ship_to_name_for_add($ship_to, $add_name));
                        }
                    }
                    // if there are no errors so far, continue
                    if ($liveform->check_form_errors() == false) {
                        // if this offer should be applied at the order level then continue to add pending offer
                        if ((ECOMMERCE_SHIPPING == false) || (ECOMMERCE_RECIPIENT_MODE == 'single recipient') || ($offer_action['offer_scope'] == 'order') || ($offer_action['add_product_shippable'] == 0)) {
                            // if offer is valid for order
                            if (validate_offer($offer_action['offer_id']) == true) {
                                // check if this offer and action have already been applied to order
                                $query = "SELECT id

                                    FROM order_items

                                    WHERE

                                        (order_id = ?)

                                        AND (offer_id = ?)

                                        AND (offer_action_id = ?)";
                                $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $offer_action['offer_id'], (string) $offer_action['id'])) or output_error(lang('Query failed.'));
                                // if this offer and action have not already been applied to this order, add pending offer
                                if (mysqli_num_rows($result) == 0) {
                                    $discounted_price = pg_offer_gift_price($offer_action['add_product_price'], $offer_action['add_product_discount_amount'], $offer_action['add_product_discount_percentage'], pg_market_cart_step());
                                    // if product that is being added is also being discounted, prepare to mark order item accordingly
                                    if (($offer_action['add_product_discount_amount'] > 0) || ($offer_action['add_product_discount_percentage'] > 0)) {
                                        $discounted_by_offer = 1;
                                    } else {
                                        $discounted_by_offer = 0;
                                    }
                                    if ((ECOMMERCE_SHIPPING == true) && $offer_action['add_product_shippable']) {
                                        $ship_to_id = create_or_get_ship_to($ship_to, $add_name);
                                    }
                                    $query = "INSERT INTO order_items (

                                            order_id,

                                            ship_to_id,

                                            product_id,

                                            product_name,

                                            quantity,

                                            price,

                                            offer_id,

                                            offer_action_id,

                                            added_by_offer,

                                            discounted_by_offer

                                        ) VALUES (

                                            ?,

                                            ?,

                                            ?,

                                            ?,

                                            ?,

                                            ?,

                                            ?,

                                            ?,

                                            1,

                                            ?)";
                                    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) (int) $ship_to_id, (string) $offer_action['add_product_product_id'], (string) $offer_action['add_product_name'], (string) $offer_action['add_product_quantity'], (string) $discounted_price, (string) $offer_action['offer_id'], (string) $offer_action['id'], (int) $discounted_by_offer)) or output_error(lang('Query failed.'));
                                    $order_item_id = mysqli_insert_id(db::$con);
                                    // if there is a ship to for this order item
                                    if ($ship_to_id) {
                                        // get ship to information
                                        $query = "SELECT

                                                complete,

                                                country,

                                                state

                                            FROM ship_tos

                                            WHERE id = ?";
                                        $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
                                        $row = mysqli_fetch_assoc($result);
                                        $complete = $row['complete'];
                                        $country_code = $row['country'];
                                        $state_code = $row['state'];
                                        // if ship to is complete, then do some checks
                                        if ($complete == 1) {
                                            // if order item is valid for destination and arrival date, then update shipping for ship to
                                            if ((validate_product_for_destination($offer_action['add_product_product_id'], $country_code, $state_code) == true) && (validate_order_item_for_arrival_date($order_item_id) == true)) {
                                                require_once(PG_FUNCTIONS_DIR . '/shipping.php');
                                                update_shipping_cost_for_ship_to($ship_to_id);
                                                // else there are problems, so mark ship to as incomplete
                                            } else {
                                                $query = "UPDATE ship_tos SET complete = 0 WHERE id = ?";
                                                $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
                                            }
                                        }
                                    }
                                }
                            }
                            // else this offer should be applied at the recipient level, so continue to add pending offer
                        } else {
                            // check if this offer and action have already been applied to order
                            $query = "SELECT id

                                FROM order_items

                                WHERE

                                    (order_id = ?)

                                    AND (offer_id = ?)

                                    AND (offer_action_id = ?)";
                            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $offer_action['offer_id'], (string) $offer_action['id'])) or output_error(lang('Query failed.'));
                            // if offer has not already been applied to order or offer is allowed to be applied to multiple recipients, then continue
                            if ((mysqli_num_rows($result) == 0) || ($offer_action['offer_multiple_recipients'] == 1)) {
                                // if offer is valid for this recipient
                                if (validate_offer($offer_action['offer_id'], $ship_to_id) == true) {
                                    // check if offer and action have already been applied to this recipient
                                    $query = "SELECT id

                                        FROM order_items

                                        WHERE

                                            (order_id = ?)

                                            AND (ship_to_id = ?)

                                            AND (offer_id = ?)

                                            AND (offer_action_id = ?)";
                                    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $ship_to_id, (string) $offer_action['offer_id'], (string) $offer_action['id'])) or output_error(lang('Query failed.'));
                                    // if offer has not already been applied to this recipient, then add pending offer
                                    if (mysqli_num_rows($result) == 0) {
                                        $discounted_price = pg_offer_gift_price($offer_action['add_product_price'], $offer_action['add_product_discount_amount'], $offer_action['add_product_discount_percentage'], pg_market_cart_step());
                                        // if product that is being added is also being discounted, prepare to mark order item accordingly
                                        if (($offer_action['add_product_discount_amount'] > 0) || ($offer_action['add_product_discount_percentage'] > 0)) {
                                            $discounted_by_offer = 1;
                                        } else {
                                            $discounted_by_offer = 0;
                                        }
                                        $query = "INSERT INTO order_items (

                                                order_id,

                                                ship_to_id,

                                                product_id,

                                                product_name,

                                                quantity,

                                                price,

                                                offer_id,

                                                offer_action_id,

                                                added_by_offer,

                                                discounted_by_offer

                                            ) VALUES (

                                                ?,

                                                ?,

                                                ?,

                                                ?,

                                                ?,

                                                ?,

                                                ?,

                                                ?,

                                                1,

                                                ?)";
                                        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $ship_to_id, (string) $offer_action['add_product_product_id'], (string) $offer_action['add_product_name'], (string) $offer_action['add_product_quantity'], (string) $discounted_price, (string) $offer_action['offer_id'], (string) $offer_action['id'], (int) $discounted_by_offer)) or output_error(lang('Query failed.'));
                                        $order_item_id = mysqli_insert_id(db::$con);
                                        // if there is a ship to for this order item
                                        if ($ship_to_id) {
                                            // get ship to information
                                            $query = "SELECT

                                                    complete,

                                                    country,

                                                    state

                                                FROM ship_tos

                                                WHERE id = ?";
                                            $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
                                            $row = mysqli_fetch_assoc($result);
                                            $complete = $row['complete'];
                                            $country_code = $row['country'];
                                            $state_code = $row['state'];
                                            // if ship to is complete, then do some checks
                                            if ($complete == 1) {
                                                // if order item is valid for destination and arrival date, then update shipping for ship to
                                                if ((validate_product_for_destination($offer_action['add_product_product_id'], $country_code, $state_code) == true) && (validate_order_item_for_arrival_date($order_item_id) == true)) {
                                                    require_once(PG_FUNCTIONS_DIR . '/shipping.php');
                                                    update_shipping_cost_for_ship_to($ship_to_id);
                                                    // else there are problems, so mark ship to as incomplete
                                                } else {
                                                    $query = "UPDATE ship_tos SET complete = 0 WHERE id = ?";
                                                    $result = db_q($query, array((string) $ship_to_id)) or output_error(lang('Query failed.'));
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                if ($redirect) {
                    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name($_POST['page_id']));
                    exit();
                }
                return;
            }
        }
    }
}
// $view: a page that only shows the cart brings its owner up to date; it changes
// nothing in it.
function initialize_order($view = false)
{
    // A visit without a cart goes on with the one the visitor left.
    pg_cart_saved_before_write();
    // If the visitor already has an order in the session, then use it. We have already verified
    // the status of the order in init.php, to make sure it is still incomplete, so we don't need
    // to do that here.
    if (($_SESSION['ecommerce']['order_id'] ?? '')) {
        // If the user is logged in and not ghosting, then check if we should update user/contact
        // for order, because this function is run when an update is made to the order, and we want
        // to set the user/contact for an order when a user updates the order.
        $buyer = pg_buyer();
        if ($buyer['signed_in'] and empty($_SESSION['software']['ghost'])) {
            $order = db_item("SELECT user_id, contact_id FROM orders

                WHERE id = '" . e(($_SESSION['ecommerce']['order_id'] ?? '')) . "'");
            // If the order's user/contact info is different from this user, then update
            // user/contact info for order. Both sides are numbers: a user with no
            // contact has none where the row holds 0, and compared as text the
            // order was rewritten (with '', warning 1366) on every change.
            if ($order && (((int) $order['user_id'] !== $buyer['id']) || ((int) $order['contact_id'] !== $buyer['contact_id'])) && pg_order_under_payment_may_bind((int) $_SESSION['ecommerce']['order_id'])) {
                db_q("UPDATE orders SET user_id = ?, contact_id = ? WHERE id = ?", array($buyer['id'], $buyer['contact_id'], (int) $_SESSION['ecommerce']['order_id']));
                pg_payment_order_unlock((int) $_SESSION['ecommerce']['order_id']);
                pg_cart_saved_remember();
            }
        }
        // Otherwise the visitor does not have an active order in session, so create order.
    } else {
        $reference_code = generate_order_reference_code();
        $offline_payment_allowed = '0';
        // if offline payment is on, and if only on specific orders is off, then set the allow offline payment to 1
        if ((ECOMMERCE_OFFLINE_PAYMENT == true) && (ECOMMERCE_OFFLINE_PAYMENT_ONLY_SPECIFIC_ORDERS == false)) {
            $offline_payment_allowed = '1';
        }
        $query = "INSERT INTO orders (

                    order_date,

                    last_modified_timestamp,

                    user_id,

                    contact_id,

                    reference_code,

                    tracking_code,

                    utm_source,

                    utm_medium,

                    utm_campaign,

                    utm_term,

                    utm_content,

                    currency_code,

                    affiliate_code,

                    http_referer,

                    ip_address,

                    offline_payment_allowed,

                    opt_in)

                 VALUES (

                    UNIX_TIMESTAMP(),

                    UNIX_TIMESTAMP(),

                    ?,

                    ?,

                    ?,

                    ?,

                    ?,

                    ?,

                    ?,

                    ?,

                    ?,

                    ?,

                    ?,

                    ?,

                    IFNULL(INET_ATON(?), 0),

                    ?,

                    1)";
        // opt_in is what the checkout's box starts with until it is answered.
        $buyer = pg_buyer();
        $result = db_q($query, array($buyer['id'], $buyer['contact_id'], (string) $reference_code, (string) get_tracking_code(), (string) ($_SESSION['software']['utm_source'] ?? ''), (string) ($_SESSION['software']['utm_medium'] ?? ''), (string) ($_SESSION['software']['utm_campaign'] ?? ''), (string) ($_SESSION['software']['utm_term'] ?? ''), (string) ($_SESSION['software']['utm_content'] ?? ''), (string) VISITOR_CURRENCY_CODE, (string) get_affiliate_code(), (string) ($_SESSION['software']['http_referer'] ?? ''), (string) pg_auth_request_address(), (string) $offline_payment_allowed)) or output_error(lang('Query failed.'));
        // store order id in session
        $_SESSION['ecommerce']['order_id'] = mysqli_insert_id(db::$con);
        // if visitor tracking is on, update visitor record with order information, if visitor has not already created a previous order
        // (a bot, or staff ringing up a counter sale, may have no visitor record)
        if ((VISITOR_TRACKING == true) && !empty($_SESSION['software']['visitor_id'])) {
            $query = "UPDATE visitors

                     SET

                        order_id = ?,

                        order_created = '1',

                        stop_timestamp = UNIX_TIMESTAMP()

                     WHERE (id = ?) AND (order_created = '0')";
            $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $_SESSION['software']['visitor_id'])) or output_error(lang('Query failed.'));
        }
    }
    pg_cart_saved_after_write();

    if (!$view) {
        pg_cart_staff_unreminded((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    }
}
// $read: the groups and products of several groups read together
// (_pg_sw_search_groups_read()), so that a list asks once for all of its groups;
// null reads this group's own.
function get_price_range($product_group_id, $discounted_product_prices, $read = null)
{
    // in order to resolve an apparent bug in Zend Guard, we had to rename $largest_price to $large_price for some reason
    // assume that there are not any non-donation products, until we find out otherwise
    $non_donation_products_exist = false;
    // assume that there are 0 products in this product group, until we find out otherwise
    // we use this to be able to show when there is a discount when there is only one product in a product group
    $number_of_products = 0;
    // assume that there are no discounted products until we find out otherwise
    // we use this to be able to show when there is a discount when there is only one product in a product group
    $discounted_products_exist = false;
    // initialize variable for storing the original price for a discounted product
    // we use this to be able to show when there is a discount when there is only one product in a product group
    $original_price = 0;
    // The same figures in the visitor's market, null outside one: the
    // cheapest product in base is not always the cheapest there
    // (pg_price_range_shown()).
    $market_range = null;
    // Whether one of the prices holds a tax the page says (pg_tax_note_range_html()).
    $holds_tax = false;
    // The lowest price as it is shown, with its price per kilo, litre, metre
    // or piece (pg_unit_price_lowest()).
    $unit_price = null;
    $product_groups = array();
    if ($read !== null) {
        $product_groups = $read['groups'][$product_group_id] ?? array();
    } else {
        // get all product groups in this product group
        $query = "SELECT id

            FROM product_groups

            WHERE

                (parent_id = ?)

                AND (enabled = '1')";
        $result = db_q($query, array((string) $product_group_id)) or output_error(lang('Query failed.'));
        // loop through all product groups in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $product_groups[] = $row;
        }
    }
    // loop through all product groups in order to get price range
    foreach ($product_groups as $product_group) {
        $price_range = get_price_range($product_group['id'], $discounted_product_prices, $read);
        // if non donation products exist in this product, then store that and determine if the smallest and largest prices need to be updated
        if ($price_range['non_donation_products_exist'] == true) {
            $non_donation_products_exist = true;
            // if smallest price is not set or the smallest price of this product group is the smallest price so far, then store smallest price
            if ((isset($smallest_price) == false) || ($price_range['smallest_price'] < $smallest_price)) {
                $smallest_price = $price_range['smallest_price'];
            }
            // if largest price is not set or the largest price of this product group is the largest price so far, then store largest price
            if ((isset($large_price) == false) || ($price_range['largest_price'] > $large_price)) {
                $large_price = $price_range['largest_price'];
            }
        }
        if ($price_range['market'] !== null) {
            foreach (array('smallest_price', 'largest_price') as $market_end) {
                $market_range = pg_market_range_with($market_range, array('price' => $price_range['market'][$market_end]), $price_range['market']['original_price'], $price_range['market']['discounted']);
            }
        }
        $number_of_products = $number_of_products + $price_range['number_of_products'];
        $holds_tax = $holds_tax || $price_range['holds_tax'];
        $unit_price = pg_unit_price_lowest($unit_price, $price_range['unit_price']['price'] ?? null, $price_range['unit_price']['text'] ?? '');
        // if a discounted product exists in this product group, then remember that and store original price
        if ($price_range['discounted_products_exist'] == true) {
            $discounted_products_exist = true;
            $original_price = $price_range['original_price'];
        }
    }
    $products = array();
    if ($read !== null) {
        $products = $read['products'][$product_group_id] ?? array();
    } else {
        // get all non-donation products that are in this product group
        $query = "SELECT

                products.id,

                products.price

            FROM products_groups_xref

            LEFT JOIN products ON products.id = products_groups_xref.product

            WHERE

                (products_groups_xref.product_group = ?)

                AND (products.enabled = '1')

                AND (products.selection_type != 'donation')";
        $result = db_q($query, array((string) $product_group_id)) or output_error(lang('Query failed.'));
        // loop through all products in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $products[] = $row;
        }
    }
    // update the number of products in this product group
    $number_of_products = $number_of_products + count($products);
    pg_market_prices_read($products);
    $holds_tax = $holds_tax || pg_tax_note_due(array_column($products, 'id'));
    // loop through all products in order to get price range
    foreach ($products as $product) {
        $shown = pg_product_price_shown($product['id'], $product['price'], $discounted_product_prices[$product['id']] ?? null);
        $unit_price = pg_unit_price_lowest($unit_price, $shown['price'], pg_unit_price_of($product['id'], $shown['price']));
        if ($shown['market']) {
            $market_range = pg_market_range_with($market_range, $shown);
        }
        // remember that non-donation products exist
        $non_donation_products_exist = true;
        // if this product is discounted by an offer, then remember that discounted products exist, store original price, and set the product price to the discounted price
        if (isset($discounted_product_prices[$product['id']]) == true) {
            $discounted_products_exist = true;
            $original_price = $product['price'];
            $product['price'] = $discounted_product_prices[$product['id']];
        }
        // if smallest price is not set or the price of this product is the smallest price so far, then store smallest price
        if ((isset($smallest_price) == false) || ($product['price'] < $smallest_price)) {
            $smallest_price = $product['price'];
        }
        // if largest price is not set or the price of this product is the largest price so far, then store largest price
        if ((isset($large_price) == false) || ($product['price'] > $large_price)) {
            $large_price = $product['price'];
        }
    }
    // if a smallest price has not been found, then set to 0
    if (isset($smallest_price) == false) {
        $smallest_price = 0;
    }
    // if a largest price has not been found, then set to 0
    if (isset($large_price) == false) {
        $large_price = 0;
    }
    $price_range = array(
        'smallest_price' => $smallest_price,
        'largest_price' => $large_price,
        'non_donation_products_exist' => $non_donation_products_exist,
        'number_of_products' => $number_of_products,
        'discounted_products_exist' => $discounted_products_exist,
        'original_price' => $original_price,
        'holds_tax' => $holds_tax,
        'unit_price' => $unit_price,
        'market' => $market_range
    );
    return $price_range;
}
// Gets the price or price range for a product or product group,
// that is ready to be outputted for a catalog page.
function get_price_info($properties)
{
    $item = $properties['item'];
    $discounted_product_prices = $properties['discounted_product_prices'];
    // if this item is a product group, then get price range for all product groups and products in this product group
    if ($item['type'] == 'product group') {
        // in a market, the range of its prices there
        $item['price_range'] = pg_price_range_shown($item['price_range']);
        $tax_note = pg_unit_price_range_html($item['price_range'], $item['display_type']) . pg_tax_note_range_html($item['price_range']);
        // if there are non-donation products in product group, then output price range
        if ($item['price_range']['non_donation_products_exist'] == true) {
            // if the smallest price and largest price are the same, then just output a price without a range
            if ($item['price_range']['smallest_price'] == $item['price_range']['largest_price']) {
                // if there is only one product and it is discounted, then prepare to show original price and discounted price
                if (($item['price_range']['number_of_products'] == 1) && ($item['price_range']['discounted_products_exist'] == true)) {
                    return pg_shown_price_output($item['price_range']['original_price'], true, $item['price_range']['smallest_price'], 'html') . $tax_note;
                    // else there is more than one product or there are no discounted products, so prepare to just show original price
                } else {
                    // if this product group has a select display type and there are discounted products in it, then prepare to output single price with discounted styling
                    if (($item['display_type'] == 'select') && ($item['price_range']['discounted_products_exist'] == true)) {
                        return '<span class="software_discounted_price">' . pg_shown_price_output($item['price_range']['smallest_price'], false, $discounted_price = '', 'html') . '</span>' . $tax_note;
                        // else this product group does not have a select display type or there are no discounted products in it, so prepare to output single price without discounted styling
                    } else {
                        return pg_shown_price_output($item['price_range']['smallest_price'], false, $discounted_price = '', 'html') . $tax_note;
                    }
                }
                // else the smallest price and largest price are not the same, so output price range
            } else {
                // if this product group has a select display type and there are discounted products in it, then prepare to output price range with discounted styling
                if (($item['display_type'] == 'select') && ($item['price_range']['discounted_products_exist'] == true)) {
                    return '<span class="software_discounted_price">' . pg_shown_price_output($item['price_range']['smallest_price'], false, $discounted_price = '', 'html', $show_code = false) . ' - ' . pg_shown_price_output($item['price_range']['largest_price'], false, $discounted_price = '', 'html') . '</span>' . $tax_note;
                    // else this product group does not have a select display type or there are no discounted products in it, so prepare to output price without discounted styling
                } else {
                    return pg_shown_price_output($item['price_range']['smallest_price'], false, $discounted_price = '', 'html', $show_code = false) . ' - ' . pg_shown_price_output($item['price_range']['largest_price'], false, $discounted_price = '', 'html') . $tax_note;
                }
            }
        }
        // else this item is a product, so if product is not a donation, then output product's price
    } elseif ($item['selection_type'] != 'donation') {
        // assume that the product is not discounted, until we find out otherwise
        $discounted = false;
        $discounted_price = '';
        // if the product is discounted, then prepare to show that
        if (isset($discounted_product_prices[$item['id']]) == true) {
            $discounted = true;
            $discounted_price = $discounted_product_prices[$item['id']];
        }
        return pg_product_price_output($item['id'], $item['price'], $discounted, $discounted_price, 'html');
    }
    return '';
}
function get_number_of_payments_message()
{
    // if credit/debit card is selected as a payment method and a payment gateway is selected, then get message
    if ((ECOMMERCE_CREDIT_DEBIT_CARD == true) && (ECOMMERCE_PAYMENT_GATEWAY != '')) {
        switch (ECOMMERCE_PAYMENT_GATEWAY) {
            case 'Authorize.Net':
                return ' (' . lang(array('string' => '{var:1} or leave blank for no limit', 'vars' => array('1-9999'))) . ')';
            case 'ClearCommerce':
                return ' (2-999)';
            case 'First Data Global Gateway':
                return ' (1-99)';
            case 'PayPal Payflow Pro':
            case 'PayPal Payments Pro':
                return ' (' . lang('leave blank for no limit') . ')';
        }
    }
    return ' (' . lang('leave blank for no limit') . ')';
}
function send_givex_request($type, $gift_card_code, $amount = 0)
{
    $result = array();
    // if the request is a balance check, then prepare for request in a certain way
    if ($type == 'balance') {
        $method = 'balance';
        $params = array(
            '0',
            'G',
            ECOMMERCE_GIVEX_USER_ID,
            $gift_card_code
        );
        // else if the request is a redemption, so prepare for request in a different way
    } elseif ($type == 'redemption') {
        $method = 'secureRedemption';
        $params = array(
            '0',
            'G',
            ECOMMERCE_GIVEX_USER_ID,
            ECOMMERCE_GIVEX_PASSWORD,
            $gift_card_code,
            $amount
        );
    }
    $xml_params = '';
    // loop through the params in order to prepare XML for them
    foreach ($params as $param) {
        $xml_params .= '<param>

                <value>

                    <string>' . h($param) . '</string>

                </value>

            </param>';
    }
    $request = '<?xml version="1.0" ?>

        <methodCall>

            <methodName>' . $method . '</methodName>

            <params>

                ' . $xml_params . '

            </params>

        </methodCall>';
    // send the request to the primary Givex server, and to the secondary one when cURL fails on the primary
    foreach (array(ECOMMERCE_GIVEX_PRIMARY_HOSTNAME, ECOMMERCE_GIVEX_SECONDARY_HOSTNAME) as $hostname) {
        $response = pg_curl_run('POST', 'https://' . $hostname . ':50042', array(
            'body' => $request,
            'headers' => array('Content-Type: text/xml'),
            'timeout' => 15,
            'forbid_reuse' => true,
        ));
        if ($response['errno'] == 0) {
            return pg_givex_parse_response($type, $response['body']);
        }
    }
    // there was also a cURL error for the secondary Givex server, so return error
    $result['curl_errno'] = $response['errno'];
    $result['curl_error'] = $response['error'];
    return $result;
}
// Turns a Givex amount (a decimal string in major units) into integer minor units. The
// product is rounded: 19.99 * 100 is 1998.999... as a float, and kept as it was it left a
// fraction of the order to charge after a card that covered the whole total.
function pg_givex_minor_units($amount)
{
    return (int) round((float) $amount * 100);
}
// Reads a Givex reply: a list of strings, the transaction code, the result (0 for success),
// then the balance of a balance check, or the authorization number and the new balance of a
// redemption; a failure has the error text third, a non-standard reply first. The result has
// either error_message or the values. A reply that is none of these (empty, an HTML error page,
// a cut-off body, a balance that is not a number) is an error_message too: callers read and
// multiply the balance. A redemption with result 0 went through at Givex whatever follows it,
// so it stays a success; a new balance that cannot be read is left out (null).
function pg_givex_parse_response($type, $response_data)
{
    $unreadable = lang('The gift card service sent a reply that could not be read');

    preg_match_all('/<string>(.*?)<\/string>/s', (string) $response_data, $matches);
    $response = $matches[1];

    if (!isset($response[1])) {
        return array('error_message' => (isset($response[0]) && ($response[0] !== '')) ? $response[0] : $unreadable);
    }

    if ($response[1] != 0) {
        return array('error_message' => (isset($response[2]) && ($response[2] !== '')) ? $response[2] : $unreadable);
    }

    if ($type == 'redemption') {
        return array(
            'authorization_number' => $response[2] ?? '',
            'balance' => (isset($response[3]) && is_numeric($response[3])) ? $response[3] : null);
    }

    if (!isset($response[2]) || !is_numeric($response[2]) || ($response[2] < 0)) {
        return array('error_message' => $unreadable);
    }

    return array('balance' => $response[2]);
}
function protect_gift_card_code($gift_card_code)
{
    return '************' . mb_substr($gift_card_code, -4);
}
function protect_givex_gift_card_code($gift_card_code)
{
    // first 6 digits + next 5 digits hidden + next variable number of digits up until the last digit + last digit hidden
    return mb_substr($gift_card_code, 0, 6) . '*****' . mb_substr($gift_card_code, 11, -1) . '*';
}
/**
 * Whether the offer checks are working out prices for everybody: the view of
 * a visitor with no account, no offer code and an empty cart, whoever's
 * request runs them. get_discounted_product_prices(false) switches it on
 * while it runs; the checks that read the signed-in user or the shopping
 * session (pg_offer_customer_conditions_met(), pg_offer_usage_counts(),
 * pg_offer_cart_quantity(), get_order_subtotal(),
 * check_for_products_in_cart(), get_best_offer_id()) read neither while it
 * is on.
 *
 * @param bool|null $on true or false switches it, null only reads it
 * @return bool
 */
function pg_offer_guest_view($on = null)
{
    static $guest = false;
    if ($on !== null) {
        $guest = (bool) $on;
    }
    return $guest;
}
// create function that will be used to get discounted product prices based on products that are discounted by offers
// $for_member: also the signed-in member's agreed prices (pg_erp_member_prices()); false
// for what is published to everyone, such as the product feeds: the prices of
// a visitor with no account, no offer code and an empty cart
// (pg_offer_guest_view()), whoever's request builds them, so a manager's
// session never reaches a feed.
// $offer_ends: filled with product id => end_date (Y-m-d) of the offer that
// gives each campaign price, for a Product block's priceValidUntil; a member's
// agreed price has none.
// For a market the offers on each product are also kept for the product's price
// there (pg_market_visitor_offers()); what is returned stays in base.
function get_discounted_product_prices($for_member = true, &$offer_ends = null)
{
    if (!$for_member && !pg_offer_guest_view()) {
        pg_offer_guest_view(true);
        try {
            return get_discounted_product_prices(false, $offer_ends);
        } finally {
            pg_offer_guest_view(false);
        }
    }
    $discounted_product_prices = array();
    $offer_ends = array();
    $product_offers = array();
    $special_offer_code = '';
    $offer_code = '';
    $guest = pg_offer_guest_view();
    // if the visitor has an order, then get special offer code from order in database
    if (!$guest && (isset($_SESSION['ecommerce']['order_id']) == true)) {
        $query = "SELECT special_offer_code FROM orders WHERE id = ?";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);
        $special_offer_code = $row['special_offer_code'] ?? '';
        // else the visitor does not have an order, so if there is a special offer code in the visitor's session (e.g. passed via the query string), then set special offer code
    } else if (!$guest && (isset($_SESSION['ecommerce']['special_offer_code']) == true)) {
        $special_offer_code = $_SESSION['ecommerce']['special_offer_code'];
    }
    // if there is a special offer code for this order, then get offer code because the special offer code might just be a key code
    if ($special_offer_code != '') {
        $offer_code = get_offer_code_for_special_offer_code($special_offer_code);
    }
    // get all active offers that have an order scope so we can get discounted product prices
    // we can't get offers that have a recipient scope, because when we show a discounted product, we don't know which recipient it might eventually be added to
    $query = "SELECT

            offers.id,

            offers.code,

            offers.only_apply_best_offer,

            offers.end_date

        FROM offers

        WHERE

            (offers.status = 'enabled')

            AND (offers.start_date <= CURRENT_DATE())

            AND (CURRENT_DATE() <= offers.end_date)

            AND ((offers.require_code = 0) OR (offers.code = ?))

            AND (offers.scope = 'order')

        ORDER BY offers.code ASC";
    $result = db_q($query, array((string) $offer_code)) or output_error(lang('Query failed.'));
    $offers = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $offers[] = $row;
    }
    // prepare to get best offers (including non-competing offers and competing offers that are the best offer)
    // competing offers are offers that share the same code but where only the best offer will be applied
    $best_offers = array();
    // create array to store the best offer id's for offer codes, so we don't have to look up the best offer multiple times
    $best_offer_ids = array();
    // loop through the offers in order to get best offers
    foreach ($offers as $key => $offer) {
        $previous_offer_code = '';
        // if this is not the first offer, then get previous offer code
        if ($key != 0) {
            $previous_offer_code = $offers[$key - 1]['code'];
        }
        $next_offer_code = '';
        // if this is not the last offer, then get next offer code
        if ($key != (count($offers) - 1)) {
            $next_offer_code = $offers[$key + 1]['code'];
        }
        // if this is not the first offer and the previous offer had the same code,
        // or if this is not the last offer and the next offer had the same code,
        // and if this offer is set so only the best offer is applied,
        // then this is a competing offer, so determine if offer is the best offer
        if ((($key != 0) && pg_offer_codes_same($offer['code'], $previous_offer_code) || ($key != (count($offers) - 1)) && pg_offer_codes_same($offer['code'], $next_offer_code)) && ($offer['only_apply_best_offer'] == 1)) {
            $best_offer_id = '';
            // if the best offer id has already been found for this offer code, then get it
            if (isset($best_offer_ids[pg_offer_code_key($offer['code'])]) == true) {
                $best_offer_id = $best_offer_ids[pg_offer_code_key($offer['code'])];
                // else the best offer id has not already been found for this offer code, so get it
                // and then remember it by adding to array
            } else {
                $best_offer_id = get_best_offer_id($offer['code']);
                $best_offer_ids[pg_offer_code_key($offer['code'])] = $best_offer_id;
            }
            // if this offer is the best offer, then add it to array
            if ($offer['id'] == $best_offer_id) {
                $best_offers[] = $offer;
            }
            // else this is not a competing offer, so it is a best offer, so add it to array
        } else {
            $best_offers[] = $offer;
        }
    }
    // set active offers to all the best offers
    $offers = $best_offers;
    // The prices are the shop's own: in a currency without decimals they are
    // whole, as its cart charges them.
    $step = pg_shop_money_step();
    // loop through all active offers so we can get discounted product prices
    foreach ($offers as $offer) {
        // if the offer is valid, then continue to get discounted product prices for this offer
        if (validate_offer($offer['id']) == true) {
            // get offer actions for this offer that discount a product
            // The product join is not part of the filter any more: an action
            // that names a product group has no single product to join to, and
            // its targets are read below instead.
            $query = "SELECT

                    offer_actions.discount_product_product_id,

                    offer_actions.discount_product_group_id,

                    offer_actions.discount_product_amount,

                    offer_actions.discount_product_percentage

                FROM offers_offer_actions_xref

                LEFT JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id

                WHERE

                    (offers_offer_actions_xref.offer_id = ?)

                    AND (offer_actions.type = 'discount product')

                    AND ((offer_actions.discount_product_product_id != '0') OR (offer_actions.discount_product_group_id != '0'))

                    AND ((offer_actions.discount_product_amount != 0) OR (offer_actions.discount_product_percentage != 0))";
            $result = db_q($query, array((string) $offer['id'])) or output_error(lang('Query failed.'));
            $offer_actions = array();
            while ($row = mysqli_fetch_assoc($result)) {
                $offer_actions[] = $row;
            }
            // loop through the offer actions in order to apply offers to order
            foreach ($offer_actions as $offer_action) {
                // One action names either one product or every product of a
                // group; both end up as a list of products with their prices,
                // so the discount is worked out the same way for both.
                if ((int) $offer_action['discount_product_group_id'] > 0) {
                    $target_ids = pg_offer_group_products($offer_action['discount_product_group_id']);
                } else {
                    $target_ids = array((int) $offer_action['discount_product_product_id']);
                }
                if (!$target_ids) {
                    continue;
                }
                $targets = (array) db_items("SELECT id, price FROM products

                    WHERE (id IN ('" . implode("', '", array_map('e', $target_ids)) . "')) AND (price != '0')");
                foreach ($targets as $target) {
                    $product_id = (int) $target['id'];
                    $price = pg_round_to_step($target['price'], $step);
                    $product_offers[$product_id][] = array(
                        'amount' => $offer_action['discount_product_amount'],
                        'percentage' => $offer_action['discount_product_percentage'],
                        'end_date' => (string) $offer['end_date'],
                    );
                    $discounted_price = pg_offer_product_discount_price($price, $offer_action['discount_product_amount'], $offer_action['discount_product_percentage'], $step);
                    // if this offer and action provides the greatest discount so far, then store discount information in array
                    if ((isset($discounted_product_prices[$product_id]) == false) || ($discounted_price < $discounted_product_prices[$product_id])) {
                        $discounted_product_prices[$product_id] = $discounted_price;
                        $offer_ends[$product_id] = (string) $offer['end_date'];
                    }
                }
            }
        }
    }
    pg_market_visitor_offers($for_member, $product_offers);
    // The signed-in member's agreed prices (pg_erp_member_prices()) where
    // they are lower than the campaign's; the two never stack. Feeds pass
    // false: what they publish is the store's price, not one customer's.
    if ($for_member) {
        foreach (pg_erp_member_prices() as $product_id => $member) {
            $pick = erp_storefront_price($member['list'], $member['terms'], isset($discounted_product_prices[$product_id]) ? $discounted_product_prices[$product_id] : null);
            if ($pick['source'] === 'account') {
                $discounted_product_prices[$product_id] = $pick['price'];
                unset($offer_ends[$product_id]);
            }
        }
    }
    return $discounted_product_prices;
}

/**
 * get_discounted_product_prices() for the parts of a drawn page (the product,
 * the products beside it, its structured data), worked out once a page
 * (pg_page_read()). A visitor with no account, no cart and no offer code sees
 * the prices everybody gets, so one answer serves the page and its structured
 * data.
 *
 * @param bool       $for_member false: the prices everybody gets
 * @param array|null $offer_ends filled with product id => end date (Y-m-d)
 * @return array product id => minor units
 */
function pg_page_offer_prices($for_member = true, &$offer_ends = null)
{
    $visitor = array(
        defined('USER_ID') ? (int) USER_ID : 0,
        (string) ($_SESSION['ecommerce']['order_id'] ?? ''),
        (string) ($_SESSION['ecommerce']['special_offer_code'] ?? ''),
    );
    $everybody = !$for_member || ($visitor === array(0, '', ''));

    // The tables the prices come from, for pg_page_read().
    $answer = pg_page_read(
        'offers offer_actions offers_offer_actions_xref offer_rules offer_rules_products_xref offer_conditions key_codes'
            . ' products product_groups products_groups_xref orders order_items ship_tos user contacts_contact_groups_xref'
            . ' erp_accounts erp_account_prices currencies ' . ($everybody ? 'everybody' : json_encode($visitor)),
        function () use ($everybody) {
            $ends = array();
            $prices = get_discounted_product_prices(!$everybody, $ends);

            return array(is_array($prices) ? $prices : array(), (array) $ends);
        }
    );

    // The visitor's own offers in a market are the same rows then.
    if ($for_member && $everybody) {
        pg_market_visitor_offers(true, pg_market_visitor_offers(false));
    }

    $offer_ends = $answer[1];

    return $answer[0];
}

// ── Money and number display ────────────────────────────────────────────
//
// One rule for every figure a person reads, the one the ERP uses too
// (erp_number_separators()). The software writes 1,234.56; a language file
// that writes figures differently says so by translating the sample
// "1,234.56" (tr.json: "1.234,56"), and the separators are read from that
// translation. The currency symbol stands where the language writes it
// (pg_money_placed(): $1,234.56, 1.234,56 €). Only display follows this: typed amounts are read with either
// separator (pg_parse_amount()), and form values, files and the API keep the
// machine format 1234.56.

/**
 * The sample figure of a panel language in a store's country. Spanish is one
 * language with two ways of writing a figure: 1.234,56 in Spain and most of
 * South America, 1,234.56 from Mexico to Panama, in the Caribbean, in Peru
 * and in the United States. Every other language keeps its own sample. Pure.
 *
 * @param string $language
 * @param string $sample  the language file's "1,234.56"
 * @param string $country two letters, '' when the store names none
 * @return string
 */
function pg_number_sample_for_country($language, $sample, $country)
{
    $point = array('MX', 'GT', 'HN', 'SV', 'NI', 'PA', 'DO', 'PR', 'PE', 'US');

    return (($language === 'es') && in_array(strtoupper((string) $country), $point, true)) ? '1,234.56' : (string) $sample;
}

/**
 * The store's country as two letters, the one the country list opens with
 * (the ERP reads the same row, erp_default_country_code()).
 *
 * @return string '' when the list names none, no database is open or it has no such table yet
 */
function pg_number_store_country()
{
    // A figure may be written before there is a database (the installer).
    if (!class_exists('db', false) || empty(db::$con)) {
        return '';
    }

    // The installer writes figures while the tables are still being loaded:
    // db_value() would end the request on the missing table, db_q() does not.
    $result = db_q("SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1");
    $row = $result ? mysqli_fetch_row($result) : null;

    return $row ? strtoupper(trim((string) $row[0])) : '';
}

/**
 * Decimal and thousands separators of the language being written
 * (pg_page_language()). The panel's are read from the translation of the
 * sample figure "1,234.56"; a page or an e-mail in another language takes
 * that language's sample (pg_tr_number_sample()), whether or not the
 * software has texts for it. A sample that is missing or does not have that
 * shape leaves the software's own separators.
 *
 * @return array ['decimal' => string, 'thousands' => string]
 */
function pg_number_separators()
{
    static $kept = array();

    // Kept per language: a request can hold another one for a part of it (a
    // customer's e-mail, pg_tr_hold_language()) and go on in its own.
    $language = function_exists('pg_page_language') ? pg_page_language() : '';
    $other = function_exists('pg_tr_active') && (pg_tr_active() || ($language !== pg_software_language_spoken()));
    $key = $language . ($other ? '|page' : '');

    if (!isset($kept[$key])) {
        $separators = array('decimal' => '.', 'thousands' => ',');
        $sample = function_exists('lang') ? (string) lang('1,234.56') : '1,234.56';
        // Settings > Languages and Translation, else the known languages.
        $own = $other ? pg_tr_number_sample($language) : '';
        if ($own !== '') $sample = $own;
        elseif ($language === 'es') $sample = pg_number_sample_for_country($language, $sample, pg_number_store_country());
        // "1<thousands>234<decimal>56"; the thousands separator may be empty
        // ("1234,56") or a space.
        if (preg_match('/^1(\D?)234(\D)56$/u', $sample, $m) && ($m[1] !== $m[2])) {
            $thousands = $m[1];
            // A plain space would let a figure wrap at its grouping.
            if ($thousands === ' ') $thousands = "\u{00A0}";
            $separators = array('decimal' => $m[2], 'thousands' => $thousands);
        }
        $kept[$key] = $separators;
    }

    return $kept[$key];
}

/**
 * A number for display with the site's separators.
 *
 * @param float|int|string $amount
 * @param int              $decimals
 * @return string
 */
function pg_format_number($amount, $decimals = 2)
{
    $s = pg_number_separators();
    $amount = is_numeric($amount) ? (float) $amount : 0.0;
    return number_format($amount, (int) $decimals, $s['decimal'], $s['thousands']);
}

/**
 * A stored currency name for display. The starter data stores the names
 * below in English (the Turkish starter data too), so they go through lang();
 * the Turkish starter data spells the first one 'US Dolar', read as the same
 * currency. A name the site owner wrote is printed as written. The stored
 * value is never changed.
 *
 * @param string $name
 * @return string
 */
function pg_currency_label($name)
{
    $name = (string) $name;

    switch ($name) {
        case 'US Dollar':
        case 'US Dolar':
            return lang('US Dollar');
        case 'British pound':
            return lang('British pound');
        case 'Canadian dollar':
            return lang('Canadian dollar');
        case 'Euro':
            return lang('Euro');
        case 'Japanese yen':
            return lang('Japanese yen');
        case 'Australian dollar':
            return lang('Australian dollar');
    }

    return $name;
}

/**
 * The base currency's name as a visitor or the panel reads it
 * (pg_currency_label()), for the note under a converted total: "based on
 * our current exchange rate to {name}". A store without a base row is
 * priced in USD (init.php), so it is named as that.
 *
 * @return string plain text
 */
function pg_base_currency_label()
{
    $name = defined('BASE_CURRENCY_ID') ? (string) db_value("SELECT name FROM currencies WHERE id = '" . (int) BASE_CURRENCY_ID . "'") : '';

    return pg_currency_label(($name !== '') ? $name : 'US Dollar');
}

/**
 * The rows of the currency list (view_currencies.php) in the order of its
 * sort levels, as the screen shows them: the name by its displayed label
 * (pg_currency_label()) and the symbol by its character, not the stored
 * HTML entity, both in the panel language's alphabet
 * (pg_geo_label_compare()). Other columns compare by value. Rows that tie
 * on every level keep their order.
 *
 * @param array $rows   currencies rows (name, base, code, symbol,
 *                      exchange_rate, created_timestamp,
 *                      last_modified_timestamp)
 * @param array $levels list of array('sort' => code, 'order' => 'asc'|'desc'),
 *                      as pg_list_state() returns them
 * @return array
 */
function pg_currency_list_sort(array $rows, array $levels)
{
    $numeric = array(
        'base' => 'base',
        'exchange_rate' => 'exchange_rate',
        'keep_rate' => 'keep_rate',
        'created' => 'created_timestamp',
        'last_modified' => 'last_modified_timestamp',
    );

    $key = function ($row, $code) use ($numeric) {
        switch ($code) {
            case 'name':
                return pg_currency_label((string) ($row['name'] ?? ''));
            case 'symbol':
                return html_entity_decode((string) ($row['symbol'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            case 'code':
                return (string) ($row['code'] ?? '');
        }

        return (float) ($row[$numeric[$code]] ?? 0);
    };

    $keyed = array();

    foreach (array_values($rows) as $index => $row) {
        $keyed[] = array($index, $row);
    }

    usort($keyed, function ($a, $b) use ($levels, $numeric, $key) {
        foreach ($levels as $level) {
            $code = (string) ($level['sort'] ?? '');

            if (!in_array($code, array('name', 'symbol', 'code'), true) && !isset($numeric[$code])) {
                continue;
            }

            $x = $key($a[1], $code);
            $y = $key($b[1], $code);
            $compare = is_string($x) ? pg_geo_label_compare($x, $y) : ($x <=> $y);

            if ($compare !== 0) {
                return ((($level['order'] ?? '') === 'desc') ? -1 : 1) * (($compare < 0) ? -1 : 1);
            }
        }

        return $a[0] <=> $b[0];
    });

    $sorted = array();

    foreach ($keyed as $pair) {
        $sorted[] = $pair[1];
    }

    return $sorted;
}

/**
 * An amount for an input box the person edits: the site's decimal separator
 * and no grouping, so 1250,00 (tr) or 1250.00 (en). pg_parse_amount() reads
 * it back either way.
 *
 * @param float|int|string $amount
 * @param int              $decimals 2 for money; 8 for an exchange rate
 *                                   (currencies.exchange_rate is DECIMAL(18,8))
 * @return string
 */
function pg_format_input_amount($amount, $decimals = 2)
{
    $s = pg_number_separators();
    $amount = is_numeric($amount) ? (float) $amount : 0.0;
    return number_format($amount, max(0, (int) $decimals), $s['decimal'], '');
}

/**
 * The attributes of a panel money box with the currency input mask
 * (Inputmask "currency", bound by data attributes): two decimals and the
 * decimal and thousands separators the panel writes figures with
 * (pg_number_separators()), so a Turkish panel reads "12.500" as twelve
 * thousand five hundred and "1.234,56" as 1234.56. The mask on its own reads
 * "." as the decimal point in every language. backend.src.js keeps a typed
 * thousands separator from being taken as the decimal point.
 *
 * The box is filled with pg_format_input_amount() (the mask reads a value
 * written with its own decimal separator; "1234.56" on a Turkish panel would
 * be 123456,00) and read back with pg_normalize_amount() or
 * pg_pb_price_to_cents(), which take either way of writing.
 *
 * The exchange rate box passes 8 decimals, the scale of
 * currencies.exchange_rate (DECIMAL(18,8)) and of what the rate updater
 * writes; with two, a rate of 0.02853 was saved as 0.03.
 *
 * @param array|null $separators pg_number_separators(); null for the panel's
 * @param int        $decimals   decimals the box always shows (2 for money)
 * @return array attribute => value, as $liveform->output_field() takes them
 */
function pg_money_mask_attributes($separators = null, $decimals = 2)
{
    $s = is_array($separators) ? $separators : pg_number_separators();

    return array(
        'data-inputmask-alias'          => 'currency',
        'data-inputmask-radixPoint'     => (string) $s['decimal'],
        'data-inputmask-groupSeparator' => (string) $s['thousands'],
        'data-inputmask-digits'         => (string) max(0, (int) $decimals),
        'data-inputmask-digitsOptional' => 'false',
        'data-inputmask-placeholder'    => '0',
    );
}

/**
 * pg_money_mask_attributes() written into a tag, each value escaped, with a
 * space in front of each attribute.
 *
 * @param array|null $separators pg_number_separators(); null for the panel's
 * @param int        $decimals   decimals the box always shows (2 for money)
 * @return string HTML
 */
function pg_money_mask_html($separators = null, $decimals = 2)
{
    $html = '';

    foreach (pg_money_mask_attributes($separators, $decimals) as $name => $value) {
        $html .= ' ' . $name . '="' . h($value) . '"';
    }

    return $html;
}

/**
 * An amount of money for display: the figure with its minus sign and symbol
 * where the language writes them (pg_money_placed()).
 *
 * The amount is in major units (lira, not kuruş) and already in the currency
 * the symbol belongs to - no conversion happens here.
 *
 * @param float|int|string $amount
 * @param string|null      $symbol  Currency symbol as stored (it may be an
 *                                  entity such as &#8378;); null = the
 *                                  visitor's currency.
 * @param string           $suffix  Written after the figure, e.g. " USD"
 * @param string|null      $code    the amount's currency, for the decimals it
 *                                  prints with; null = as the symbol and the
 *                                  suffix tell it (pg_money_code_of())
 * @return string  HTML-safe as long as $symbol and $suffix are
 */
function pg_format_money($amount, $symbol = null, $suffix = '', $code = null)
{
    $code = ($code === null) ? pg_money_code_of($symbol, $suffix) : $code;
    if ($symbol === null) {
        $symbol = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '';
    }
    $amount = is_numeric($amount) ? (float) $amount : 0.0;
    $negative = '';
    // Round first: -0.004 would otherwise print as "-₺0,00".
    if (round($amount, 2) < 0) {
        $negative = '-';
        $amount = abs($amount);
    }
    return pg_money_placed(pg_money_figure($amount, $code), $symbol, $suffix, $negative);
}

/**
 * A base-currency amount in the visitor's currency (major units): the stored
 * price times the visitor's exchange rate. 1 when the visitor has not picked
 * another currency.
 *
 * @param float|int|string $base_amount
 * @return float
 */
function pg_visitor_amount($base_amount)
{
    $display = function_exists('pg_order_display') ? pg_order_display() : null;
    $rate = ($display !== null) ? (float) $display['rate']
        : ((defined('VISITOR_CURRENCY_EXCHANGE_RATE') && ((float) VISITOR_CURRENCY_EXCHANGE_RATE > 0))
            ? (float) VISITOR_CURRENCY_EXCHANGE_RATE : 1.0);
    return (is_numeric($base_amount) ? (float) $base_amount : 0.0) * $rate;
}

/**
 * The symbol and code suffix the site writes money with: the visitor's
 * currency, or the order's own while pg_order_display_begin() draws an order
 * kept in another currency (its amounts are then printed as they are).
 *
 * @param string|null $symbol  null = the visitor's currency symbol
 * @return array  symbol (as stored, maybe an entity), suffix (plain text), code
 */
function pg_visitor_currency_parts($symbol = null)
{
    $display = function_exists('pg_order_display') ? pg_order_display() : null;

    if ($display !== null) {
        return array('symbol' => (string) $display['symbol'], 'suffix' => (string) $display['suffix'], 'code' => (string) ($display['code'] ?? ''));
    }

    // The visitor's currency depends on their country on a site with
    // markets, so the page is kept per country (pg_market_cache_note()).
    if (function_exists('pg_market_cache_note')) {
        pg_market_cache_note();
    }

    return array(
        'symbol' => ($symbol === null) ? (defined('VISITOR_CURRENCY_SYMBOL') ? (string) VISITOR_CURRENCY_SYMBOL : '') : (string) $symbol,
        'suffix' => defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? (string) VISITOR_CURRENCY_CODE_FOR_OUTPUT : '',
        'code'   => defined('VISITOR_CURRENCY_CODE') ? (string) VISITOR_CURRENCY_CODE : '',
    );
}

/**
 * A base-currency amount shown to the visitor: converted to the currency they
 * picked, written like pg_format_money(), with the currency code after it
 * when that is not the base currency ("€12,50 EUR") - the same thing
 * prepare_price_for_output() writes.
 *
 * @param float|int|string $base_amount  Major units, base currency
 * @param string|null      $symbol       null = the visitor's currency symbol
 * @return string HTML
 */
function pg_visitor_money($base_amount, $symbol = null)
{
    $parts = pg_visitor_currency_parts($symbol);
    return pg_format_money(pg_money_converted(pg_visitor_price($base_amount)), $parts['symbol'], h($parts['suffix']), $parts['code']);
}

/**
 * The same as pg_format_money(), as plain text: a symbol stored as an entity
 * (&#8378;) becomes the character, for text that is escaped later (h(),
 * plain-text e-mail, PDF text).
 *
 * @param float|int|string $amount
 * @param string|null      $symbol  null = the visitor's currency
 * @param string           $suffix
 * @param string|null      $code    as in pg_format_money()
 * @return string
 */
function pg_money_text($amount, $symbol = null, $suffix = '', $code = null)
{
    $code = ($code === null) ? pg_money_code_of($symbol, $suffix) : $code;
    if ($symbol === null) {
        $symbol = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '';
    }
    if (mb_substr((string) $symbol, 0, 1) === '&') {
        $symbol = html_entity_decode((string) $symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return pg_format_money($amount, (string) $symbol, $suffix, $code);
}

/**
 * The same as pg_visitor_money(), as plain text: for a value escaped later,
 * such as a widget token that pg_sw_escape_token_values() escapes. A symbol
 * stored as an entity (&#8378;) becomes the character, so it shows once.
 *
 * @param float|int|string $base_amount  Major units, base currency
 * @param string|null      $symbol       null = the visitor's currency symbol
 * @return string
 */
function pg_visitor_money_text($base_amount, $symbol = null)
{
    $parts = pg_visitor_currency_parts($symbol);
    return pg_money_text(pg_money_converted(pg_visitor_price($base_amount)), $parts['symbol'], $parts['suffix'], $parts['code']);
}

/**
 * Read an amount a person typed: 1.234,56, 1,234.56, 1234,5, 1234.50 or
 * 1 234,56 all come out as 1234.56.
 *
 * When both separators appear, the last one is the decimal one. A separator
 * that appears more than once groups thousands. A single separator with one
 * or two digits after it is the decimal one; with three digits (1.500,
 * 1,500) the site language decides, as it does for how figures are shown,
 * but only when one to three digits with no leading zero stand before it:
 * 0,025, .025 and 1234.567 can only be decimals, never a thousands group.
 * Anything else that is not a digit or a minus sign is ignored (symbols,
 * spaces).
 *
 * @param mixed $value
 * @return float
 */
function pg_parse_amount($value)
{
    return (float) pg_amount_typed_figure($value);
}

/**
 * The Merchant Center shipping rate of SEO › Structured data as stored: -1
 * for a blank box (nothing is told), else the rate in minor units, read
 * through pg_parse_amount(). A box with no figure in it or a negative one
 * answers null and is refused: read as 0, it told Google that every product
 * ships free.
 *
 * @param mixed $text
 * @return int|null
 */
function pg_merchant_shipping_rate_minor($text)
{
    $text = trim(str_replace("\u{00A0}", ' ', (string) $text));

    if ($text === '') {
        return -1;
    }

    if (!preg_match('/\d/', $text) || (strpos($text, '-') !== false)) {
        return null;
    }

    return (int) round(pg_parse_amount($text) * 100);
}

/**
 * A whole number a person typed into a settings box, read through
 * pg_parse_amount(): a figure grouped with the panel's thousands separator
 * ("2.400" on a Turkish panel) is 2400, never 2. A fraction is rounded; a
 * blank, unreadable or negative entry is 0; the result is held to $max, the
 * widest value the column or the caller's clamp accepts.
 *
 * @param  mixed     $raw
 * @param  int|float $max
 * @return int
 */
function pg_parse_whole_number($raw, $max)
{
    $number = round(pg_parse_amount($raw));

    if ($number <= 0) {
        return 0;
    }

    return ($number >= $max) ? (int) $max : (int) $number;
}

/**
 * Check a settings box that must hold a whole number from $min to $max. The
 * figure is read as pg_parse_whole_number() reads it ("2.400" on a Turkish
 * panel is 2400), but a blank entry, a letter, a sign, a fraction or a figure
 * outside the range gives null, so the save can refuse it instead of storing
 * a bound nobody typed (an emptied box read as 0 became the strictest limit).
 *
 * @param  mixed $raw
 * @param  int   $min
 * @param  int   $max
 * @return int|null
 */
function pg_whole_number_in_range($raw, $min, $max)
{
    if (!is_scalar($raw)) {
        return null;
    }

    $value = str_replace(array("\u{00A0}", ' '), '', trim((string) $raw));

    if (!preg_match('/^[0-9]([0-9.,]*[0-9])?$/D', $value)) {
        return null;
    }

    $number = pg_parse_amount($value);

    if (($number != floor($number)) || ($number < $min) || ($number > $max)) {
        return null;
    }

    return (int) $number;
}

/**
 * An amount typed into a form, in the machine format ("1.234,56" ->
 * "1234.56"), for the handlers that validate with is_numeric() before they
 * store it. A value that is not a number is returned trimmed and otherwise
 * untouched, so that validation still rejects it.
 *
 * @param mixed $value
 * @return string
 */
function pg_normalize_amount($value)
{
    $raw = trim(str_replace(array("\u{00A0}", "\u{202F}", "\u{2009}", ' '), '', (string) $value));
    if (($raw === '') || !preg_match('/^-?[0-9.,]+$/', $raw) || !preg_match('/[0-9]/', $raw)) {
        return $raw;
    }
    return (string) pg_parse_amount($raw);
}

/**
 * What the storefront scripts need to write money the same way: a data
 * attribute value (JSON) with the separators, the place of the sign
 * (pg_money_sign_pattern()), the visitor's symbol and how
 * many decimals a whole amount prints with (pg_currency_written_decimals()) in the
 * visitor's currency and in the base one. "whole" is true when a converted
 * amount is shown in whole units (pg_money_converted()), "float_halves" when
 * this PHP rounds a half by the float itself, as 8.4 and later do: 200.50 at a
 * rate of 0.85 prints 170.42 there, 170.43 where 15 digits are rounded.
 *
 * @return string JSON
 */
function pg_money_format_json()
{
    $s = pg_number_separators();
    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $code = defined('VISITOR_CURRENCY_CODE') ? (string) VISITOR_CURRENCY_CODE : $base;
    $symbol = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '';
    if (mb_substr($symbol, 0, 1) === '&') {
        $symbol = html_entity_decode($symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return json_encode(array(
        'decimal'   => $s['decimal'],
        'thousands' => $s['thousands'],
        'sign'      => pg_money_sign_pattern(),
        'symbol'    => $symbol,
        'suffix'    => defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? VISITOR_CURRENCY_CODE_FOR_OUTPUT : '',
        'rate'      => pg_visitor_amount(1),
        'decimals'  => pg_currency_written_decimals($code),
        'whole'     => (pg_currency_decimals($code) === 0) && pg_money_converts(),
        'float_halves' => number_format(200.5 * 0.85, 2, '.', '') === '170.42',
        'base'      => array(
            'symbol'   => pg_plain_text_currency_symbol(defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : ''),
            'code'     => $base,
            'decimals' => pg_currency_written_decimals($base),
        ),
    ), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}

/**
 * A currency symbol for plain text: one stored as an HTML entity (&#8378;,
 * &euro;) as its character, any other as it is. Pure.
 *
 * @param string $symbol
 * @return string
 */
function pg_plain_text_currency_symbol($symbol)
{
    $symbol = (string) $symbol;

    return (mb_substr($symbol, 0, 1) === '&') ? html_entity_decode($symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $symbol;
}

function prepare_price_for_output($original_price, $discounted, $discounted_price, $format, $show_code = true, $show_html_entity_symbol = true)
{
    // While an order kept in another currency is drawn, its amounts are
    // printed as they are, in that currency (pg_order_display_begin()).
    $display = function_exists('pg_order_display') ? pg_order_display() : null;
    $exchange_rate = ($display !== null) ? (float) $display['rate'] : VISITOR_CURRENCY_EXCHANGE_RATE;
    $currency = pg_visitor_currency_parts();
    // In a market a price is converted and rounded by the market's rule
    // (pg_visitor_price()); an order drawn in its own currency is as it is.
    $market = ($display === null) && function_exists('pg_market_pricing') && pg_market_pricing();
    $original_amount = $market ? pg_visitor_price($original_price / 100) : pg_money_converted(get_currency_amount($original_price / 100, $exchange_rate));
    $original_negative = '';
    // A negative amount shows its sign before the symbol; one that rounds to
    // 0.00 in the visitor's currency (a cent of the base at a small rate)
    // has none, or it read "-$0.00".
    if (round($original_amount, 2) < 0) {
        $original_negative = '-';
    }
    $original_amount = abs($original_amount);
    if ($discounted) {
        $discounted_amount = $market ? pg_visitor_price($discounted_price / 100) : pg_money_converted(get_currency_amount($discounted_price / 100, $exchange_rate));
        $discounted_negative = '';
        // The sign as for the original amount above.
        if (round($discounted_amount, 2) < 0) {
            $discounted_negative = '-';
        }
        $discounted_amount = abs($discounted_amount);
    }
    // A plain-text receipt cannot carry an entity (&#8378;): it is written
    // as its character, never left out.
    $output_symbol = ($show_html_entity_symbol == true) ? $currency['symbol'] : pg_plain_text_currency_symbol($currency['symbol']);
    $output_code = '';
    // if the code should be shown, then prepare to show code
    if ($show_code == true) {
        $output_code = h($currency['suffix']);
    }
    // prepare to output product price differently based on the format
    switch ($format) {
        // if the format is HTML then prepare to show price with detailed styling (e.g. strike-through)
        case 'html':
            // if the product is discounted by an offer, then prepare to show original price and discounted price
            if ($discounted == true) {
                return '<span style="text-decoration: line-through; white-space: nowrap">' . pg_money_placed(pg_money_figure($original_amount, $currency['code']), $output_symbol, $output_code, $original_negative) . '</span> <span style="white-space: nowrap" class="software_discounted_price">' . pg_money_placed(pg_money_figure($discounted_amount, $currency['code']), $output_symbol, $output_code, $discounted_negative) . '</span>';
                // else the product is not discounted by an offer, so prepare to just show the product price
            } else {
                return '<span style="white-space: nowrap">' . pg_money_placed(pg_money_figure($original_amount, $currency['code']), $output_symbol, $output_code, $original_negative) . '</span>';
            }
            break;
        // if the format is plain text then prepare to show price with no styling
        case 'plain_text':
            // if the product is discounted by an offer, then prepare to show original price and discounted price
            if ($discounted == true) {
                return lang(array('string' => '{var:1} (was {var:2})', 'vars' => array(pg_money_placed(pg_money_figure($discounted_amount, $currency['code']), $output_symbol, $output_code, $discounted_negative), pg_money_placed(pg_money_figure($original_amount, $currency['code']), $output_symbol, $output_code, $original_negative))));
                // else the product is not discounted by an offer, so prepare to just show the product price
            } else {
                return pg_money_placed(pg_money_figure($original_amount, $currency['code']), $output_symbol, $output_code, $original_negative);
            }
            break;
    }
}
// Takes an amount in dollars (not cents) for base currency, and returns negative symbol,
// if necessary, base currency symbol, and the amount (e.g. -$10.00), each where the
// language writes it (pg_money_placed()).  This is used
// by various screens where currency conversion is not necessary and
// the amount is never discounted.
function prepare_amount($amount)
{
    // Remove any commas that might exist in amount, because number_format()
    // below won't work correctly when commas exist.  number_format() below
    // will add the commas back properly.
    // A missing amount (e.g. a submitted form that lacked the field) counts
    // as zero: PHP 8 compares '' < 0 as strings, which is true, and abs('')
    // then threw a TypeError that ended the whole request.
    $amount = str_replace(',', '', (string)$amount);
    $amount = is_numeric($amount) ? (float)$amount : 0.0;
    $negative_symbol = '';
    // If the amount is negative, then prepare to show negative sign before amount,
    // and convert amount to positive value.
    if ($amount < 0) {
        $negative_symbol = '-';
        $amount = abs($amount);
    }
    return pg_money_placed(pg_money_figure($amount, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''), BASE_CURRENCY_SYMBOL, '', $negative_symbol);
}
// Create function that is responsible for checking minimum and maximum quantity for products
// and adjusting order items as necessary.
/**
 * The quantity a cart line is held to by its product's minimum and maximum
 * quantity, for check_quantity(). A line an offer placed (an 'add product'
 * gift, added_by_offer 1) keeps the offer's quantity: apply_offers_to_cart()
 * writes it back on every cart pass, so raising it gave the shopper extra
 * free units, and the two kept undoing each other at checkout. Pure.
 *
 * @param int        $quantity       the line's quantity
 * @param int        $minimum        products.minimum_quantity (0 for none)
 * @param int        $maximum        products.maximum_quantity (0 for none)
 * @param int|string $added_by_offer order_items.added_by_offer
 * @return array quantity (int) and kind: 'fixed' (minimum and maximum are
 *               the same), 'minimum', 'maximum', or '' when nothing changes
 */
function pg_cart_line_quantity_limit($quantity, $minimum, $maximum, $added_by_offer)
{
    $quantity = (int) $quantity;
    $minimum = (int) $minimum;
    $maximum = (int) $maximum;

    if ((int) $added_by_offer !== 0) {
        return array('quantity' => $quantity, 'kind' => '');
    }
    if (($minimum !== 0) && ($minimum === $maximum) && ($quantity !== $minimum)) {
        return array('quantity' => $minimum, 'kind' => 'fixed');
    }
    if (($minimum !== 0) && ($quantity < $minimum)) {
        return array('quantity' => $minimum, 'kind' => 'minimum');
    }
    if (($maximum !== 0) && ($quantity > $maximum)) {
        return array('quantity' => $maximum, 'kind' => 'maximum');
    }
    return array('quantity' => $quantity, 'kind' => '');
}

/**
 * The product of a cart line as a notice to the shopper names it: the name
 * the line itself shows (pg_product_store_name()), in the page's language.
 * The product's own code is left to the shop's screens. Plain text.
 *
 * @param string|null $short_description products.short_description
 * @param string|null $name              products.name, the SKU
 * @return string never empty
 */
function pg_cart_notice_product_name($short_description, $name)
{
    $text = trim((string) pg_tr_data_text(pg_product_store_name($short_description, $name)));

    return ($text === '') ? (string) lang('an item') : $text;
}

function check_quantity($liveform)
{
    // Every cart and checkout page comes here first: the shopper reads which
    // lines left the cart because their product can no longer be sold, now or
    // in an earlier request that priced the cart.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');
    pg_cart_take_gone_lines((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    foreach (pg_cart_gone_line_notices((int) ($_SESSION['ecommerce']['order_id'] ?? 0)) as $gone_notice) {
        $liveform->add_notice($gone_notice);
    }
    // The same for a line whose product is no longer shipped: it stays, its
    // address and shipping go.
    pg_cart_take_unshipped_lines((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    foreach (pg_cart_unshipped_line_notices((int) ($_SESSION['ecommerce']['order_id'] ?? 0)) as $unshipped_notice) {
        $liveform->add_notice($unshipped_notice);
    }
    // The same for a line whose price the shop changed, up or down.
    foreach (pg_cart_price_change_notices((int) ($_SESSION['ecommerce']['order_id'] ?? 0)) as $price_notice) {
        $liveform->add_notice($price_notice);
    }
    // Get order items that have a minimum or maximum quantity, or whose
    // product one account needs only once (access without an end).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');
    $order_items = db_items("SELECT

            order_items.id,

            order_items.quantity,

            order_items.added_by_offer,

            order_items.ship_to_id,

            ship_tos.complete AS ship_to_complete,

            products.minimum_quantity,

            products.maximum_quantity,

            IF(" . pg_order_access_one_is_enough_sql() . ", 1, 0) AS one_is_enough,

            products.name,

            products.short_description

        FROM order_items

        LEFT JOIN products ON order_items.product_id = products.id

        LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id

        WHERE 

            (order_items.order_id = '" . ($_SESSION['ecommerce']['order_id'] ?? '') . "')" . pg_order_item_active_sql() . "

            AND

            (

                (products.minimum_quantity != '0')

                OR (products.maximum_quantity != '0')

                OR " . pg_order_access_one_is_enough_sql() . "

            )");
    foreach ($order_items as $order_item) {
        $one_is_enough = !empty($order_item['one_is_enough']);
        $limit = pg_cart_line_quantity_limit($order_item['quantity'], $order_item['minimum_quantity'], $one_is_enough ? 1 : $order_item['maximum_quantity'], $order_item['added_by_offer']);
        if ($limit['kind'] === '') {
            continue;
        }
        db("UPDATE order_items SET quantity = '" . $limit['quantity'] . "' WHERE id = '" . e($order_item['id']) . "'");
        // A lowered quantity drops the uploaded files of the units above it.
        if ($limit['quantity'] < (int) $order_item['quantity']) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
            pg_pfu_quantity_lowered($order_item['id'], $order_item['quantity'], $limit['quantity']);
        }
        // A recipient whose shipping is already chosen is charged for the new
        // quantity, as after every other quantity the cart changes.
        if ($order_item['ship_to_id'] && ($order_item['ship_to_complete'] == 1)) {
            require_once(PG_FUNCTIONS_DIR . '/shipping.php');
            update_shipping_cost_for_ship_to($order_item['ship_to_id']);
        }
        $product_description = pg_cart_notice_product_name($order_item['short_description'], $order_item['name']);
        $vars = array(pg_format_number($limit['quantity'], 0), h($product_description));
        if ($one_is_enough) {
            $liveform->add_notice(pg_order_access_one_is_enough_html($product_description));
        } elseif ($limit['kind'] === 'fixed') {
            $liveform->add_notice(lang(array('string' => 'We\'re sorry, we require a quantity of {var:1} for {var:2}, so we have updated the quantity for you.', 'vars' => $vars)));
        } elseif ($limit['kind'] === 'minimum') {
            $liveform->add_notice(lang(array('string' => 'We\'re sorry, we require a minimum quantity of {var:1} for {var:2}, so we have increased the quantity for you.', 'vars' => $vars)));
        } else {
            $liveform->add_notice(lang(array('string' => 'We\'re sorry, we allow a maximum quantity of {var:1} for {var:2}, so we have decreased the quantity for you.', 'vars' => $vars)));
        }
    }

    // A maximum that counts the customer's earlier orders.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');
    pg_customer_quantity_hold_cart($liveform);
}
/**
 * How much of a cart line with no bundle the stock lets through, for
 * check_inventory(). A line the stock would cut below its product's minimum
 * quantity allows 0 and is removed, so its units go to the lines after it;
 * cut under the minimum, check_quantity() would raise it back on the next
 * submit and the order would never go through. Same rule as a cart with a
 * bundle (pg_bundle_cart_allowance()).
 *
 * @param int $wanted   the line's quantity
 * @param int $left     stock left after the lines before it
 * @param int $starting stock before any line
 * @param int $minimum  products.minimum_quantity (0 for none)
 * @return array allowed (int), remove (bool) and unavailable (bool: the stock
 *               alone could not cover the line, so "not currently available"
 *               rather than "limited")
 */
function pg_cart_line_stock_allowance($wanted, $left, $starting, $minimum)
{
    $wanted = max(0, (int) $wanted);
    $left = max(0, (int) $left);
    $minimum = max(1, (int) $minimum);
    $allowed = min($wanted, $left);

    if (($allowed < $wanted) && ($allowed < $minimum)) {
        $allowed = 0;
    }

    return array(
        'allowed' => $allowed,
        'remove' => ($left === 0) || (($allowed === 0) && ($wanted > 0)),
        'unavailable' => ((int) $starting < max(1, min($wanted, $minimum))),
    );
}

/**
 * Why a shopper's add of a product is refused for its stock: 'unavailable'
 * when it tracks stock, has none left and takes no back orders; 'short' when
 * the quantity asked is more than the stock; '' when the stock does not stop
 * the add (not tracked, back orders on, a donation, or enough left). The
 * rule of the catalogue's add (catalog_detail.php). Pure.
 *
 * @param array $product  inventory, inventory_quantity, backorder, selection_type
 * @param int   $quantity units asked for
 * @return string '', 'unavailable' or 'short'
 */
function pg_cart_add_stock_refusal($product, $quantity)
{
    if (((string) ($product['selection_type'] ?? '') === 'donation')
        || ((int) ($product['inventory'] ?? 0) !== 1)
        || ((int) ($product['backorder'] ?? 0) === 1)) {
        return '';
    }

    $stock = (int) ($product['inventory_quantity'] ?? 0);

    if ($stock <= 0) {
        return 'unavailable';
    }

    return ((int) $quantity > $stock) ? 'short' : '';
}

/**
 * Whether the checks of stock and event places leave the cart as it is: the
 * order is being paid (pg_cart_payment_waits()). A cart page opened in
 * another tab meanwhile would take off a line that is already paid for, and
 * the order would then be refused on the return and on the payment service's
 * message. The next submit checks again.
 *
 * @return bool
 */
function pg_cart_checks_wait()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');

    return pg_cart_payment_waits($_SESSION['ecommerce'] ?? null, $_SERVER['REQUEST_METHOD'] ?? '', pg_payment_is_return_mode($_GET['mode'] ?? ''));
}

// create function for checking if order items are still valid based on inventory levels
// while the order is being paid no line is cut (pg_cart_checks_wait())
function check_inventory($liveform)
{
    if (pg_cart_checks_wait()) {
        return;
    }

    // A pre-order with a limit first: its lines are on the back order path,
    // so no stock check below reads them (includes/fn/preorder.php).
    pg_preorder_cart_check($liveform);

    // A cart with a bundle is checked against one stock pool, so a component
    // in a bundle and bought alone counts once (includes/fn/bundles.php).
    if (pg_bundles_ready()) {
        $cart_order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
        $bundle_ids = pg_bundle_ids_among(db_values(
            "SELECT DISTINCT order_items.product_id FROM order_items WHERE (order_items.order_id = '" . $cart_order_id . "')" . pg_order_item_active_sql()));

        if ($bundle_ids) {
            pg_bundle_check_inventory($liveform, $cart_order_id, $bundle_ids);
            return;
        }
    }

    // get all of the products that are in the order that have inventory enabled
    $query = "SELECT

            DISTINCT(order_items.product_id),

            products.id,

            products.name,

            products.short_description,

            products.inventory_quantity,

            products.minimum_quantity,

            products.out_of_stock_message

        FROM order_items

        LEFT JOIN products ON order_items.product_id = products.id

        WHERE

            (order_items.order_id = ?)

            AND (products.inventory = '1')

            AND (products.backorder = '0')" . pg_order_item_active_sql();
    $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
    $products = array();
    // loop through products in order to add them to array
    while ($row = mysqli_fetch_assoc($result)) {
        $products[] = $row;
    }
    // With stock per location the cart is checked against the location the
    // order will take its units from: what that location cannot cover is
    // refused as the total's shortfall is, and nothing counts from another
    // location. While no shipping method is chosen that may be a pickup place
    // that covers the cart alone (includes/fn/stock_pickup.php). Without
    // locations the total is counted as before.
    $cart_order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $stock_location_id = pg_stock_pickup_cart_location($cart_order_id);
    // Units other checkouts hold for their payment are not free for this
    // cart (includes/fn/stock_holds.php): read once for every product and
    // taken off the stock at the location. With no holds nothing changes.
    $held = pg_stock_hold_held_for(array_column($products, 'id'), $stock_location_id, $cart_order_id);
    // Where the cart can be collected whole on another day: read at the first
    // line cut, while the cart is still whole.
    $later = null;
    // loop through products in order to check inventory for order items
    foreach ($products as $product) {
        $at_location = pg_stock_quantity_at($product['id'], $stock_location_id, $product['inventory_quantity']);
        if ($at_location !== null) {
            $product['inventory_quantity'] = $at_location;
        }
        // The stock before the holds came off: a line cut while it had units
        // that other checkouts hold says they may free up.
        $product['stock_before_holds'] = $product['inventory_quantity'];
        $held_words = pg_stock_hold_notice_words(pg_stock_hold_line_held(array($product['id']), array($product['id'] => $product['stock_before_holds']), $held));
        $product['inventory_quantity'] = pg_stock_hold_less_held($product['inventory_quantity'], isset($held[$product['id']]) ? $held[$product['id']] : 0);
        // set the starting inventory quantity
        // so later we know if the product was completely out of stock to begin with before we started looking at order items
        $product['starting_inventory_quantity'] = $product['inventory_quantity'];
        // get all order items in order to check if there is enough inventory quantity for them
        $query = "SELECT

                order_items.id,

                order_items.quantity,

                ship_tos.id as ship_to_id,

                ship_tos.complete as ship_to_complete

            FROM order_items

            LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id

            WHERE

                (order_items.order_id = ?)" . pg_order_item_active_sql() . "

                AND (order_items.product_id = ?)

            ORDER BY order_items.id ASC";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''), (string) $product['id'])) or output_error(lang('Query failed.'));
        $order_items = array();
        // loop through order items in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $order_items[] = $row;
        }
        // loop through order items in order to check if there is enough inventory quantity for them
        foreach ($order_items as $order_item) {
            $product_description = pg_cart_notice_product_name($product['short_description'], $product['name']);
            $stock = pg_cart_line_stock_allowance($order_item['quantity'], $product['inventory_quantity'], $product['starting_inventory_quantity'], $product['minimum_quantity']);
            if (($later === null) && ($stock['remove'] || ($stock['allowed'] < $order_item['quantity']))) {
                $later = pg_stock_pickup_later($cart_order_id);
            }
            if ($stock['remove']) {
                remove_order_item($order_item['id']);
                if ($later) {
                    $liveform->add_notice(pg_stock_pickup_later_notice($later, h($product_description), true));
                } elseif ($stock['unavailable']) {
                    $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order because it is not currently available.', 'vars' => h($product_description))) . $product['out_of_stock_message'] . $held_words);
                } else {
                    $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order because the availabilty of the item is currently limited.', 'vars' => h($product_description))) . $held_words);
                }
                continue;
            }
            // if the stock cannot cover the whole quantity, then reduce it to what the stock allows
            if ($stock['allowed'] < $order_item['quantity']) {
                $was_quantity = $order_item['quantity'];
                $order_item['quantity'] = $stock['allowed'];
                $query = "UPDATE order_items SET quantity = ? WHERE id = ?";
                $result = db_q($query, array((string) $order_item['quantity'], (string) $order_item['id'])) or output_error(lang('Query failed.'));
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
                pg_pfu_quantity_lowered($order_item['id'], $was_quantity, $order_item['quantity']);
                // if there is a ship to and it is complete, then update shipping cost for ship to
                if (($order_item['ship_to_id'] != '') && ($order_item['ship_to_complete'] == 1)) {
                    require_once(PG_FUNCTIONS_DIR . '/shipping.php');
                    update_shipping_cost_for_ship_to($order_item['ship_to_id']);
                }
                $liveform->add_notice($later ? pg_stock_pickup_later_notice($later, h($product_description), false)
                    : lang(array('string' => 'We\'re sorry, the quantity you entered for {var:1} has been reduced because the availabilty of the item is currently limited.', 'vars' => h($product_description))) . $held_words);
            }
            // decrement the inventory quantity for the product,
            // so as we loop through these order items we can dynamically know how much inventory quantity is left
            // based on order items that we have already looped through
            $product['inventory_quantity'] = $product['inventory_quantity'] - $order_item['quantity'];
        }
    }
}

// create function for checking if calendar event reservations are still valid and available for all order items in order
function check_reservations($liveform)
{
    if (pg_cart_checks_wait()) {
        return;
    }

    // if calendars is enabled in the site settings, then proceed with checking reservations
    if (CALENDARS == true) {
        // A line without a date whose product is sold only through one.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
        pg_event_ticket_only_cart_check($liveform, $_SESSION['ecommerce']['order_id'] ?? 0);
        // get all calendar event reservation order items in order to verify that they are still valid
        // (e.g. check if there are remaining reservation spots)
        $query = "SELECT

                order_items.id,

                order_items.quantity,

                order_items.calendar_event_id,

                order_items.recurrence_number,

                products.id as product_id,

                products.enabled AS product_enabled,

                products.name,

                products.short_description,

                ship_tos.id as ship_to_id,

                ship_tos.complete as ship_to_complete

            FROM order_items

            LEFT JOIN products ON order_items.product_id = products.id

            LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id

            WHERE

                (order_items.order_id = ?)" . pg_order_item_active_sql() . "

                AND (order_items.calendar_event_id != '0')

            ORDER BY order_items.id ASC";
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error(lang('Query failed.'));
        // Places and pieces the lines before took, by event and date, and
        // the lines left with what a piece of each takes.
        $taken = array();
        $pieces = array();
        $standing = array();
        $removed_lines = array();
        $reservation_order_items = array();
        // loop through reservation order items in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $reservation_order_items[] = $row;
        }
        if ($reservation_order_items) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
            pg_event_ticket_kinds_prime(array_column($reservation_order_items, 'calendar_event_id'));
        }
        // The product of a line as a notice names it, with its event and date;
        // read only for a line that has one to tell.
        $line_name = function ($product_description, $item) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_reserved_events.php');

            return pg_reserved_line_name($product_description, pg_calendar_event_reserved($item['calendar_event_id'], $item['recurrence_number']));
        };

        // loop through all reservation order items in order to perform maintenance on them
        foreach ($reservation_order_items as $reservation_order_item) {
            $calendar_event = get_calendar_event($reservation_order_item['calendar_event_id'], $reservation_order_item['recurrence_number']);
            // A date removed from the calendar, or cut off by a shorter
            // series, since the line was added is no longer available.
            $removed_dates = array();
            if ($calendar_event != false) {
                $result = db_q("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = ?", array((string) $reservation_order_item['calendar_event_id'])) or output_error(lang('Query failed.'));
                while ($row = mysqli_fetch_assoc($result)) {
                    $removed_dates[] = $row['recurrence_number'];
                }
            }
            $product_description = pg_cart_notice_product_name($reservation_order_item['short_description'], $reservation_order_item['name']);
            // if the calendar event no longer exists,
            // or if the product no longer exists,
            // or if the product is disabled,
            // or if its date was removed from the calendar,
            // or if the calendar event is no longer published,
            // or if reservations are no longer enabled for the calendar event,
            // or if this event is not a recurring event or it is a recurring event but it separates reservations and the event/instance is in the past,
            // or if this event is a recurring event and it does not separate reservations and the initial instance is in the past and it does not have any recurring instances in the future,
            // then remove order item and add notice because reservations should not be allowed for this product anymore
            if (($calendar_event == false) || pg_calendar_reserved_date_gone($calendar_event, $reservation_order_item['recurrence_number'], $removed_dates) || ($reservation_order_item['product_id'] == '') || ($reservation_order_item['product_enabled'] == 0) || ($calendar_event['published'] == 0) || ($calendar_event['reservations'] == 0) || ((($calendar_event['total_recurrence_number'] == 0) || ($calendar_event['separate_reservations'] == 1)) && (strtotime($calendar_event['end_date_and_time']) < time())) || (($calendar_event['total_recurrence_number'] > 0) && ($calendar_event['separate_reservations'] == 0) && (strtotime($calendar_event['end_date_and_time']) < time()) && (check_for_recurring_instance_in_the_future($calendar_event['id']) == false))) {
                remove_order_item($reservation_order_item['id']);
                $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order because it is no longer available.', 'vars' => array(h($line_name($product_description, $reservation_order_item))))));
                continue;
            }

            // The product is one of the event's kinds as the event is now, and
            // the sale of the date has not closed while the cart waited.
            $kinds = pg_event_ticket_kinds($reservation_order_item['calendar_event_id'], $reservation_order_item['product_id']);
            $kind = pg_event_ticket_kind($kinds, $reservation_order_item['product_id']);
            $closed = pg_event_sale_closed_for_line($calendar_event, $removed_dates, time());

            if (!$kind || $closed) {
                remove_order_item($reservation_order_item['id']);
                $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order because it is no longer available.', 'vars' => array(h($line_name($product_description, $reservation_order_item))))) . ($closed ? ' ' . h(pg_event_sale_closed_text()) : ''));
                continue;
            }

            $date = pg_stock_notify_event_date($calendar_event, $reservation_order_item['recurrence_number']);
            $date_key = (int) $reservation_order_item['calendar_event_id'] . ':' . $date;
            $spots = ($calendar_event['limit_reservations'] == 1) ? (int) $calendar_event['number_of_remaining_spots'] : null;
            $kind_left = pg_event_kind_left($kind, $reservation_order_item['calendar_event_id'], $date);

            // if the places or the kind's most per date are limited, then check if there are available spots
            if (($spots !== null) || ($kind_left !== null)) {
                $allowed_spots = pg_event_kind_take($taken, $pieces, $date_key, $kind, $reservation_order_item['quantity'], $spots, $kind_left);
                // if there are no remaining spots, then remove order item and add notice
                if (($kind_left === 0) || (($spots !== null) && ($spots < $kind['places']))) {
                    $removed_lines[$reservation_order_item['id']] = true;
                    remove_order_item($reservation_order_item['id']);
                    $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order because it is no longer available.', 'vars' => array(h($line_name($product_description, $reservation_order_item))))) . ' ' . $calendar_event['no_remaining_spots_message']);
                    // else the lines before this one took every remaining spot, so remove order item and add notice
                } else if (($allowed_spots == 0) && ($reservation_order_item['quantity'] > 0)) {
                    $removed_lines[$reservation_order_item['id']] = true;
                    remove_order_item($reservation_order_item['id']);
                    $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order because the availabilty of the item is currently limited.', 'vars' => h($line_name($product_description, $reservation_order_item)))));
                    // else there are remaining spots, so if the quantity is greater than the number of spots left for this line,
                    // then adjust quantity for order item and add notice
                } else if ($reservation_order_item['quantity'] > $allowed_spots) {
                    $query = "UPDATE order_items SET quantity = ? WHERE id = ?";
                    $result = db_q($query, array((string) $allowed_spots, (string) $reservation_order_item['id'])) or output_error(lang('Query failed.'));
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
                    pg_pfu_quantity_lowered($reservation_order_item['id'], $reservation_order_item['quantity'], $allowed_spots);
                    // if there is a ship to and it is complete, then update shipping cost for ship to
                    if (($reservation_order_item['ship_to_id'] != '') && ($reservation_order_item['ship_to_complete'] == 1)) {
                        require_once(PG_FUNCTIONS_DIR . '/shipping.php');
                        update_shipping_cost_for_ship_to($reservation_order_item['ship_to_id']);
                    }
                    $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} is limited, so we were not able to add your requested quantity.', 'vars' => array(h($line_name($product_description, $reservation_order_item))))));
                }
            }

            if (!isset($removed_lines[$reservation_order_item['id']])) {
                $standing[(int) $reservation_order_item['id']] = array($date_key, $kind['places'], (int) $reservation_order_item['quantity'], $product_description, $reservation_order_item);
            }
        }

        // A piece that takes no place is sold only beside one of the same
        // date that takes one.
        foreach ($standing ? pg_event_kind_lines_alone($standing) : array() as $order_item_id) {
            remove_order_item($order_item_id);
            $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order: it can only be reserved together with another ticket for the same date.', 'vars' => array(h($line_name($standing[$order_item_id][3], $standing[$order_item_id][4]))))));
        }
    }
}
/**
 * Whether a repeating event still has a repeat that has not ended. An event
 * whose dates share their places stays open to reserve after its first date
 * has passed, as long as a later one is left. The dates and their ends are
 * those of the event page (pg_calendar_event_repeat_left()).
 *
 * @param int|string $calendar_event_id
 * @return bool
 */
function check_for_recurring_instance_in_the_future($calendar_event_id)
{
    $result = db_q("SELECT recurrence, recurrence_number, recurrence_type, recurrence_day_sun, recurrence_day_mon,
            recurrence_day_tue, recurrence_day_wed, recurrence_day_thu, recurrence_day_fri, recurrence_day_sat,
            recurrence_month_type, start_time, end_time
        FROM calendar_events
        WHERE id = ?", array((string) $calendar_event_id)) or output_error(lang('Query failed.'));
    $calendar_event = mysqli_fetch_assoc($result);

    if (!$calendar_event) {
        return false;
    }

    // Dates removed from the calendar do not take place.
    $exceptions = array();
    $result = db_q("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = ?", array((string) $calendar_event_id)) or output_error(lang('Query failed.'));

    while ($row = mysqli_fetch_assoc($result)) {
        $exceptions[] = $row['recurrence_number'];
    }

    return pg_calendar_event_repeat_left($calendar_event, $exceptions, time());
}

/**
 * SQL condition, true for a recurring commission profile whose order line is
 * a store-run subscription (a subscriptions row of the same order and
 * order_item_id, whatever its status; the order id uses the index). Such a profile's commissions are written from the
 * subscription's paid renewal orders (pg_subscription_renewal_commission_write()),
 * never from the calendar; legacy gateway lines have no subscriptions row.
 * Pure.
 *
 * @param bool $subscriptions whether the subscriptions table exists
 * @return string
 */
function pg_recurring_commission_store_run_sql($subscriptions)
{
    if (!$subscriptions) {
        return '(1 = 0)';
    }

    return '((recurring_commission_profiles.order_item_id > 0) AND EXISTS (SELECT 1 FROM subscriptions'
        . ' WHERE (subscriptions.order_id = recurring_commission_profiles.order_id)'
        . ' AND (subscriptions.order_item_id = recurring_commission_profiles.order_item_id)))';
}

// create function that will be responsible for checking if commissions need to be created from recurring profiles
function update_recurring_commissions()
{
    // if it is currently at least 24 hours after the last check, then complete check
    if (time() >= (LAST_RECURRING_COMMISSION_CHECK_TIMESTAMP + 86400)) {
        // Claim the day before writing: of the requests that read the same last
        // check, only the one whose UPDATE changed the row goes on, or a period
        // would get a commission from each. A run that stops half way loses no
        // period: the next check looks at every period from the first again.
        db_q("UPDATE config SET last_recurring_commission_check_timestamp = UNIX_TIMESTAMP()
            WHERE last_recurring_commission_check_timestamp = ?", array((string) LAST_RECURRING_COMMISSION_CHECK_TIMESTAMP)) or output_error(lang('Query failed.'));

        if (mysqli_affected_rows(db::$con) < 1) {
            return;
        }

        // Enabled profiles started today or before; a store-run
        // subscription's profile follows its paid renewals instead.
        $query = "SELECT id, affiliate_code, order_id, amount, start_date, period, number_of_commissions
            FROM recurring_commission_profiles
            WHERE (enabled = '1')
                AND (start_date <= ?)
                AND NOT " . pg_recurring_commission_store_run_sql(pg_schema_has('subscriptions'));
        $result = db_q($query, array((string) date('Y-m-d'))) or output_error(lang('Query failed.'));
        $recurring_commission_profiles = array();
        // loop through profiles in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $recurring_commission_profiles[] = $row;
        }
        // loop through the profiles in order to create commissions
        foreach ($recurring_commission_profiles as $recurring_commission_profile) {
            // get existing commissions for this profile, so we can determine if a commission already exists
            $query = "SELECT created_timestamp FROM commissions WHERE recurring_commission_profile_id = ?";
            $result = db_q($query, array((string) $recurring_commission_profile['id'])) or output_error(lang('Query failed.'));
            $existing_commission_times = array();
            // loop through commissions in order to add their times to array
            while ($row = mysqli_fetch_assoc($result)) {
                $existing_commission_times[] = (int) $row['created_timestamp'];
            }
            // if the number of commissions is 0, then it is unlimited, so set it to a very high number
            if ($recurring_commission_profile['number_of_commissions'] == 0) {
                $recurring_commission_profile['number_of_commissions'] = 999999;
            }
            $start_date_parts = explode('-', $recurring_commission_profile['start_date']);
            $start_year = $start_date_parts[0];
            $start_month = $start_date_parts[1];
            $start_day = $start_date_parts[2];
            $commission_number = 1;
            // create a loop for the number of commissions in order to check if a commission needs to be created
            for ($commission_number = 1; $commission_number <= $recurring_commission_profile['number_of_commissions']; $commission_number++) {
                $instance_start_date = '';
                // if the commission number is 1, then set the instance start date to the start date for the profile
                if ($commission_number == 1) {
                    $instance_start_date = $recurring_commission_profile['start_date'];
                    // else the commission number is greater than 1, so calculate the start date based on the commission number
                } else {
                    $recurrence_number = $commission_number - 1;
                    // get the date for the commission differently based on the period
                    switch ($recurring_commission_profile['period']) {
                        case 'monthly':
                            $instance_time = mktime(0, 0, 0, $start_month + $recurrence_number, 1, $start_year);
                            $instance_start_year = date('Y', $instance_time);
                            $instance_start_month = date('m', $instance_time);
                            $instance_start_day = $start_day;
                            // if date is not valid, then get last date for month
                            if (checkdate($instance_start_month, $instance_start_day, $instance_start_year) == false) {
                                $instance_start_day = date('t', mktime(0, 0, 0, $instance_start_month, 1, $instance_start_year));
                            }
                            $instance_start_date = $instance_start_year . '-' . $instance_start_month . '-' . $instance_start_day;
                            break;
                        case 'yearly':
                            $instance_start_year = $start_year + $recurrence_number;
                            $instance_start_month = $start_month;
                            $instance_start_day = $start_day;
                            // if date is not valid, then get last date for month
                            if (checkdate($instance_start_month, $instance_start_day, $instance_start_year) == false) {
                                $instance_start_day = date('t', mktime(0, 0, 0, $instance_start_month, 1, $instance_start_year));
                            }
                            $instance_start_date = $instance_start_year . '-' . $instance_start_month . '-' . $instance_start_day;
                            break;
                    }
                    // if the instance start date is greater than today, then we are in the future, so we can continue to the next profile
                    if ($instance_start_date > date('Y-m-d')) {
                        continue 2;
                    }
                }
                // A commission holds the midnight its period began at in the
                // time zone the site had then, and two zones lie up to 26 hours
                // apart. One within two days is this period's: the shortest
                // period is a month, so it cannot be the next one's.
                $instance_start_time = strtotime($instance_start_date);
                $instance_written = false;

                foreach ($existing_commission_times as $existing_commission_time) {
                    if (abs($existing_commission_time - $instance_start_time) <= 172800) {
                        $instance_written = true;
                        break;
                    }
                }

                // if there is not already an existing commission for this instance, then create commission record
                if ($instance_written == false) {
                    $query = "INSERT INTO commissions (

                            reference_code,

                            affiliate_code,

                            order_id,

                            amount,

                            status,

                            recurring_commission_profile_id,

                            created_timestamp,

                            last_modified_timestamp)

                        VALUES (

                            ?,

                            ?,

                            ?,

                            ?,

                            'pending',

                            ?,

                            ?,

                            UNIX_TIMESTAMP())";
                    $result = db_q($query, array((string) generate_commission_reference_code(), (string) $recurring_commission_profile['affiliate_code'], (string) $recurring_commission_profile['order_id'], (string) $recurring_commission_profile['amount'], (string) $recurring_commission_profile['id'], (string) $instance_start_time)) or output_error(lang('Query failed.'));
                }
            }
        }
    }
}
/**
 * The carriers this software can recognise, name and link to.
 *
 * One entry per carrier, and everything about it in that entry. It used to be
 * three lists in three functions keyed by the same strings - the spellings a
 * shop may have typed, the name printed beside the number, the address the
 * customer follows - which is the shape that lets a carrier be added to two of
 * them and go missing from the third.
 *
 * The keys are also the accepted values of ECOMMERCE_DEFAULT_TRACKING_PROVIDER
 * (data/config.php), so a site naming a carrier for the whole shop can be told
 * when it names one that does not exist. pg_system_status() checks exactly
 * that.
 *
 * Order matters and is not alphabetical. The shapes are matched in this order
 * and some of them overlap: a FedEx SmartPost number also matches the USPS
 * patterns, and FedEx tracks it better, so FedEx is asked first.
 *
 * Per entry:
 *   name      what the customer is shown
 *   aliases   shipping_method_code spellings that mean this carrier. The key
 *             itself is always accepted and is not repeated here.
 *   url       tracking address, {code} replaced with the number
 *   patterns  number shapes that identify the carrier when the method code
 *             says nothing. Empty where a number has no recognisable shape -
 *             the Turkish carriers all use plain digits of similar lengths, so
 *             guessing between them would be guessing.
 *
 * @return array carrier key => entry
 */
function pg_shipping_carriers()
{
    return array(

        'yurtici' => array(
            'name'     => 'Yurtiçi Kargo',
            'aliases'  => array('yurtiçi', 'yurticikargo', 'yurtici kargo', 'yurtiçi kargo', 'tr-yurtici'),
            'url'      => 'https://www.yurticikargo.com/tr/online-servisler/gonderi-sorgula?code={code}',
            'patterns' => array()),

        'surat' => array(
            'name'     => 'Sürat Kargo',
            'aliases'  => array('sürat', 'suratkargo', 'surat kargo', 'sürat kargo', 'tr-surat'),
            'url'      => 'https://www.suratkargo.com.tr/KargoTakip/?kargotakipno={code}',
            'patterns' => array()),

        'aras' => array(
            'name'     => 'Aras Kargo',
            'aliases'  => array('araskargo', 'aras kargo', 'tr-aras'),
            'url'      => 'https://kargotakip.araskargo.com.tr/mainpage.aspx?code={code}',
            'patterns' => array()),

        'mng' => array(
            'name'     => 'MNG Kargo',
            'aliases'  => array('mngkargo', 'mng kargo', 'tr-mng'),
            'url'      => 'https://kargotakip.mngkargo.com.tr/?takipNo={code}',
            'patterns' => array()),

        'ptt' => array(
            'name'     => 'PTT Kargo',
            'aliases'  => array('pttkargo', 'ptt kargo', 'tr-ptt'),
            'url'      => 'https://gonderitakip.ptt.gov.tr/Track/summary?id={code}',
            'patterns' => array()),

        // The tracking page fills its search box from ?q=; the lookup itself
        // runs behind a captcha, so the customer presses the button once.
        'kolaygelsin' => array(
            'name'     => 'Kolay Gelsin',
            'aliases'  => array('kolay gelsin', 'kolaygelsin kargo', 'kolay gelsin kargo', 'tr-kolaygelsin'),
            'url'      => 'https://www.kolaygelsin.com/tracking?q={code}',
            'patterns' => array()),

        'ups' => array(
            'name'     => 'UPS',
            'aliases'  => array('ups kargo', 'upskargo'),
            'url'      => 'https://wwwapps.ups.com/WebTracking/processInputRequest?HTMLVersion=5.0&error_carried=true&tracknums_displayed=5&TypeOfInquiryNumber=T&loc=en_US&InquiryNumber1={code}',
            'patterns' => array(
                '/\b(1Z ?[0-9A-Z]{3} ?[0-9A-Z]{3} ?[0-9A-Z]{2} ?[0-9A-Z]{4} ?[0-9A-Z]{3} ?[0-9A-Z]|[\dT]\d\d\d ?\d\d\d\d ?\d\d\d)\b/')),

        'fedex' => array(
            'name'     => 'FedEx',
            'aliases'  => array('fedex kargo'),
            'url'      => 'https://www.fedex.com/Tracking?tracknumbers={code}&action=track',
            'patterns' => array(
                '/(\b96\d{20}\b)|(\b\d{15}\b)|(\b\d{12}\b)/',
                '/\b((98\d\d\d\d\d?\d\d\d\d|98\d\d) ?\d\d\d\d ?\d\d\d\d( ?\d\d\d)?)\b/',
                '/^[0-9]{15}$/',
                '/^927489\d{16}$/',
                '/^926129\d{16}$/')),

        'usps' => array(
            'name'     => 'USPS',
            'aliases'  => array(),
            'url'      => 'https://tools.usps.com/go/TrackConfirmAction?qtc_tLabels1={code}',
            'patterns' => array(
                '/(\b\d{30}\b)|(\b91\d+\b)|(\b\d{20}\b)/',
                '/^E\D{1}\d{9}\D{2}$|^9\d{15,21}$/',
                '/^91[0-9]+$/',
                '/^[A-Za-z]{2}[0-9]+US$/')),

        // The European carriers have no number patterns: DHL, DPD and Royal
        // Mail numbers overlap the plain digits and S10 shapes above, so a
        // parcel names them by its method code, the site default or the
        // label service that made it.
        'dhl' => array(
            'name'     => 'DHL',
            'aliases'  => array('dhl express', 'dhl paket', 'dhl germany', 'dhl_express', 'dhl_germany'),
            'url'      => 'https://www.dhl.de/en/privatkunden/pakete-empfangen/verfolgen.html?piececode={code}',
            'patterns' => array()),

        'deutschepost' => array(
            'name'     => 'Deutsche Post',
            'aliases'  => array('deutsche post', 'deutsche_post'),
            'url'      => 'https://www.deutschepost.de/de/s/sendungsverfolgung.html?piececode={code}',
            'patterns' => array()),

        'dpd' => array(
            'name'     => 'DPD',
            'aliases'  => array('dpd de', 'dpd uk', 'dpd_de', 'dpd_uk'),
            'url'      => 'https://tracking.dpd.de/parcelstatus?query={code}&locale=en_DE',
            'patterns' => array()),

        'royalmail' => array(
            'name'     => 'Royal Mail',
            'aliases'  => array('royal mail', 'royal_mail'),
            'url'      => 'https://www.royalmail.com/track-your-item#/tracking-results/{code}',
            'patterns' => array()),

    );
}

/**
 * Whether a string is one of the carrier keys above.
 *
 * @param  string $carrier
 * @return bool
 */
function pg_shipping_carrier_exists($carrier)
{
    $carriers = pg_shipping_carriers();

    return isset($carriers[trim((string) $carrier)]);
}

/**
 * Which carrier a tracking number belongs to.
 *
 * One answer, two uses: the link the customer clicks and the name printed
 * beside it. Both used to matter only on the panel's order screen, where the
 * link was built and the carrier never named; the customer-facing order view
 * then grew its own copy of this table with its own provider keys, which is
 * how a second, disagreeing list of carriers appeared. This is the single one.
 *
 * The method is ship_tos.shipping_method_code — what the customer chose at
 * checkout, in whatever spelling the shop set up, so it is read four ways in
 * turn: the whole code against the carrier names, then the code a word at a
 * time (a shop's method is usually named for the service, "UPS-5GUN", not for
 * the courier alone), then the site's default carrier when the code names
 * none, and finally the number's own shape — which is how orders imported
 * without a method code kept their links.
 *
 * The default comes before the shape on purpose: the Turkish carriers issue
 * plain digits that the UPS, FedEx and USPS patterns also match, so an 11-digit
 * Yurtiçi number read by its shape alone is "UPS". A shop that names its
 * courier for the whole site (ECOMMERCE_DEFAULT_TRACKING_PROVIDER) has said
 * what its unnamed parcels are; a parcel sent another way says so in its
 * method code.
 *
 * @param  string $number  tracking number
 * @param  string $method  ship_tos.shipping_method_code, or a bare carrier key
 * @param  string $default the site's default carrier key; one that is not a
 *                         key of pg_shipping_carriers() is ignored
 * @return string carrier key from pg_shipping_carriers(), or ''
 */
function pg_shipping_carrier($number, $method, $default = '')
{
    $number = trim((string) $number);

    if ($number === '') {
        return '';
    }

    $carriers = pg_shipping_carriers();

    // What the shop typed, first. A method code that names the carrier beats
    // any guess made from the number.
    $named = pg_shipping_method_carrier($method);

    if ($named !== '') {
        return $named;
    }

    // The code names no carrier: the one the site names for every such parcel.
    $default = pg_shipping_carrier_text($default);

    if (($default !== '') && isset($carriers[$default])) {
        return $default;
    }

    // No method code, or one this list does not know: the number's own shape.
    // The patterns are written for capitals and mostly without spaces, so a
    // number typed in lower case or in the groups the label prints is tried
    // again in capitals without spaces, as pg_shipment_number_warning() does;
    // only after the number as typed matched no carrier, so a number read
    // today keeps its carrier.
    $forms = array($number);
    $plain = strtoupper(str_replace(' ', '', $number));

    if ($plain !== $number) {
        $forms[] = $plain;
    }

    foreach ($forms as $form) {
        foreach ($carriers as $carrier => $entry) {
            foreach ($entry['patterns'] as $pattern) {
                if (preg_match($pattern, $form) == 1) {
                    return $carrier;
                }
            }
        }
    }

    return '';
}

/**
 * The carrier a shipping method's code, or a carrier's name, spells out.
 *
 * The first two of pg_shipping_carrier()'s four readings, on their own: the
 * whole text against every carrier's key and aliases, then the text a word at
 * a time. Neither the site's default nor a number's shape takes part, so the
 * answer is a carrier somebody named - which is what a shipment row keeps
 * (pg_shipment_record()); a guess stays a guess made at read time.
 *
 * @param  string $method ship_tos.shipping_method_code, a carrier key or a
 *                        carrier's name ("Yurtiçi Kargo")
 * @return string carrier key from pg_shipping_carriers(), or ''
 */
function pg_shipping_method_carrier($method)
{
    $carriers = pg_shipping_carriers();

    $needle = pg_shipping_carrier_text($method);

    if ($needle !== '') {
        foreach ($carriers as $carrier => $entry) {
            if (in_array($needle, pg_shipping_carrier_names($carrier, $entry), true)) {
                return $carrier;
            }
        }
    }

    // Still the shop's own code, read a word at a time.
    //
    // A shipping method is usually named for the service rather than the
    // courier - "UPS-5GUN", "MNG Ertesi Gün", "tr-aras-standart" - and the
    // list above cannot hold every shop's spelling of every service. Splitting
    // the code into words and matching a whole word against a carrier's name
    // catches those without catching anything else: "5gun" is not a carrier
    // and "Standart Teslimat" still names none.
    //
    // Whole words only, and only single-word names: a code that merely
    // contains the letters of a carrier is not that carrier, and this is the
    // difference between reading "UPS-5GUN" as UPS and reading a customer's
    // surname as one.
    if ($needle !== '') {

        $words = preg_split('/[^\p{L}\p{N}]+/u', $needle, -1, PREG_SPLIT_NO_EMPTY);

        if (is_array($words) && (count($words) > 1)) {

            foreach ($carriers as $carrier => $entry) {

                foreach (pg_shipping_carrier_names($carrier, $entry) as $name) {
                    if ((strpos($name, ' ') === false) && (in_array($name, $words, true))) {
                        return $carrier;
                    }
                }

            }

        }

    }

    return '';
}

/**
 * A carrier name or method code in the one form they are compared in.
 *
 * Turkish capitals first: since PHP 7.3 mb_strtolower() turns "İ" into "i"
 * plus a combining dot, so "YURTİÇİ KARGO" matched nothing, and the Turkish
 * lower case of "I" is "ı". The letters are then folded to ASCII, so
 * "yurtiçi", "yurtıcı" and "YURTICI" typed on an English keyboard all read
 * "yurtici" and every spelling of a carrier name compares the same.
 *
 * @param  string $text
 * @return string
 */
function pg_shipping_carrier_text($text)
{
    $text = str_replace(array('İ', 'I'), array('i', 'ı'), trim((string) $text));

    return pg_transliterate_to_ascii(mb_strtolower($text, 'UTF-8'));
}

/**
 * Every name a carrier answers to - its key and its aliases - in the form
 * pg_shipping_carrier_text() gives a method code.
 *
 * @param  string $carrier key
 * @param  array  $entry   its pg_shipping_carriers() entry
 * @return array
 */
function pg_shipping_carrier_names($carrier, $entry)
{
    $names = array();

    foreach (array_merge(array($carrier), $entry['aliases']) as $name) {
        $name = pg_shipping_carrier_text($name);

        if (($name !== '') && !in_array($name, $names, true)) {
            $names[] = $name;
        }
    }

    return $names;
}

/**
 * The carrier the site names for parcels whose method code names none
 * (ECOMMERCE_DEFAULT_TRACKING_PROVIDER, data/config.php).
 *
 * @return string a carrier key, or '' when none is set or the value is not a
 *                key (System Status reports such a value)
 */
function pg_shipping_default_carrier()
{
    if (!defined('ECOMMERCE_DEFAULT_TRACKING_PROVIDER')) {
        return '';
    }

    $carrier = pg_shipping_carrier_text(ECOMMERCE_DEFAULT_TRACKING_PROVIDER);

    return pg_shipping_carrier_exists($carrier) ? $carrier : '';
}

/**
 * Where the customer follows the parcel.
 *
 * @param  string      $number  tracking number (shipping_tracking_numbers.number)
 * @param  string      $method  ship_tos.shipping_method_code
 * @param  string|null $default the default carrier; null reads the site's
 *                              (pg_shipping_default_carrier())
 * @return string absolute URL, or '' when the carrier cannot be identified
 */
function get_shipping_tracking_url($number, $method, $default = null)
{
    $number = trim((string) $number);

    $carrier = pg_shipping_carrier($number, $method, ($default === null) ? pg_shipping_default_carrier() : $default);

    if ($carrier === '') {
        return '';
    }

    $carriers = pg_shipping_carriers();

    return str_replace('{code}', rawurlencode($number), $carriers[$carrier]['url']);
}

/**
 * The carrier's name, for printing beside the number.
 *
 * @param  string      $number  tracking number
 * @param  string      $method  ship_tos.shipping_method_code
 * @param  string|null $default the default carrier; null reads the site's
 *                              (pg_shipping_default_carrier())
 * @return string carrier name, or '' when it cannot be identified
 */
function get_shipping_carrier_name($number, $method, $default = null)
{
    $carrier = pg_shipping_carrier($number, $method, ($default === null) ? pg_shipping_default_carrier() : $default);

    if ($carrier === '') {
        return '';
    }

    $carriers = pg_shipping_carriers();

    return $carriers[$carrier]['name'];
}

/**
 * What a barcode of a given type has to look like.
 *
 * One description of the shape, used by the input that collects the code, by
 * the generator that makes one up, and by the check that runs before it is
 * stored. A box that accepts thirteen letters for an EAN13 produces a label
 * that will not scan, and the operator finds out at the till.
 *
 * EAN13 is twelve digits plus a check digit; UPC-A is eleven plus one. CODE128
 * encodes the whole printable ASCII range at any length, so it has no shape to
 * enforce beyond the column width.
 *
 * @return array type, digits_only, length (0 = free), pattern (HTML5), hint
 */
function pg_barcode_format($type = '')
{
    $type = ($type !== '') ? $type : (defined('BARCODE_DEFAULT_TYPE') ? BARCODE_DEFAULT_TYPE : 'CODE128');

    switch ($type) {

        case 'EAN13':
            return array(
                'type'        => 'EAN13',
                'digits_only' => TRUE,
                'length'      => 13,
                'pattern'     => '[0-9]{13}',
                'hint'        => lang(array('string' => '{var:1} digits', 'vars' => array(13))));

        case 'UPC':
            return array(
                'type'        => 'UPC',
                'digits_only' => TRUE,
                'length'      => 12,
                'pattern'     => '[0-9]{12}',
                'hint'        => lang(array('string' => '{var:1} digits', 'vars' => array(12))));

        default:
            return array(
                'type'        => $type,
                'digits_only' => FALSE,
                'length'      => 0,
                'pattern'     => '',
                'hint'        => '');
    }
}
/**
 * Does this code fit the type it is being stored as?
 *
 * A blank code is not invalid — it means "generate one" everywhere this is
 * called from, and that decision belongs to the caller.
 */
function pg_barcode_matches_format($barcode, $type = '')
{
    $barcode = trim((string) $barcode);

    if ($barcode === '') {
        return TRUE;
    }

    $format = pg_barcode_format($type);

    if ($format['digits_only'] && !preg_match('/^[0-9]+$/', $barcode)) {
        return FALSE;
    }

    if ($format['length'] && (mb_strlen($barcode) !== $format['length'])) {
        return FALSE;
    }

    return TRUE;
}
/**
 * Produce one barcode that is not already in use.
 *
 * The same generator was written out three times — the bulk action in
 * edit_products.php, the assign_barcodes endpoint in api.php, and now the
 * product screen. Three copies of a check-digit calculation is three chances
 * for one of them to drift, and a barcode that fails validation at the till is
 * not something the operator can debug.
 *
 * Returns '' when no free code turned up. The caller decides what that means;
 * for a bulk assign it is "skip this one", which is why this does not write
 * anything itself.
 *
 * @param string $type CODE128 (default), EAN13 or UPC
 * @param int    $product_id seeds the CODE128 form so two products made in the
 *               same second do not collide on the random half alone
 * @return string
 */
function pg_generate_unique_barcode($type = '', $product_id = 0)
{
    $type       = ($type !== '') ? $type : (defined('BARCODE_DEFAULT_TYPE') ? BARCODE_DEFAULT_TYPE : 'CODE128');
    $product_id = (int) $product_id;
    $attempts   = 0;

    do {
        if ($type === 'EAN13') {
            // 12 digits plus a modulo 10 check digit weighted 1,3,1,3...
            $digits = '';
            for ($i = 0; $i < 12; $i++) {
                $digits .= rand(0, 9);
            }
            $sum = 0;
            for ($i = 0; $i < 12; $i++) {
                $sum += (($i % 2 === 0) ? 1 : 3) * (int) $digits[$i];
            }
            $barcode = $digits . ((10 - ($sum % 10)) % 10);

        } elseif ($type === 'UPC') {
            // 11 digits, same idea, weights the other way round.
            $digits = '';
            for ($i = 0; $i < 11; $i++) {
                $digits .= rand(0, 9);
            }
            $sum = 0;
            for ($i = 0; $i < 11; $i++) {
                $sum += (($i % 2 === 0) ? 3 : 1) * (int) $digits[$i];
            }
            $barcode = $digits . ((10 - ($sum % 10)) % 10);

        } else {
            $barcode = str_pad($product_id, 5, '0', STR_PAD_LEFT) . str_pad(rand(0, 9999999), 7, '0', STR_PAD_LEFT);
        }

        $exists = pg_barcode_taken($barcode, $product_id);
        $attempts++;

    } while ($exists && ($attempts < 30));

    return $exists ? '' : $barcode;
}
/**
 * Whether a barcode may not be given to a product: another barcode row has
 * it, or it is another product's code. A scan resolves a barcode before a
 * product code, so such a barcode would move this product's stock when the
 * other product's label is scanned. The product's own code stays a valid
 * barcode for it.
 *
 * @param string $barcode
 * @param int    $product_id the product the barcode is for, 0 for none yet
 * @return bool
 */
function pg_barcode_taken($barcode, $product_id = 0)
{
    if (db_value("SELECT COUNT(*) FROM product_barcodes WHERE barcode = '" . e($barcode) . "'")) {
        return true;
    }

    return (bool) pg_product_name_holder($barcode, $product_id, false);
}
/**
 * Attach a barcode to a product.
 *
 * A blank $barcode means "generate one". A product that already has a barcode
 * is left alone — this is called from the create path, but the same rule is
 * what the bulk assign uses, and re-running it must not pile up codes.
 *
 * Returns the stored code, or '' if nothing was written.
 */
function pg_assign_product_barcode($product_id, $barcode = '', $type = '')
{
    $product_id = (int) $product_id;

    if (!$product_id or !defined('BARCODE_ENABLED') or !BARCODE_ENABLED) {
        return '';
    }

    if (db_value("SELECT COUNT(*) FROM product_barcodes WHERE product_id = '" . e($product_id) . "'")) {
        return '';
    }

    $type    = ($type !== '') ? $type : (defined('BARCODE_DEFAULT_TYPE') ? BARCODE_DEFAULT_TYPE : 'CODE128');
    $barcode = trim($barcode);

    if ($barcode !== '') {
        // Checked here and not only in the browser. The input carries the
        // pattern, but a pattern is a hint to whoever is typing, not a rule
        // about what may be stored.
        if (!pg_barcode_matches_format($barcode, $type)) {
            return '';
        }

        // A code the operator typed is refused rather than replaced if it is
        // taken: silently generating a different one would leave them holding a
        // label that scans as another product.
        if (pg_barcode_taken($barcode, $product_id)) {
            return '';
        }
    } else {
        $barcode = pg_generate_unique_barcode($type, $product_id);
    }

    if ($barcode === '') {
        return '';
    }

    $now = date('Y-m-d H:i:s');

    db("INSERT INTO product_barcodes (product_id, barcode, barcode_type, created_at, updated_at)
        VALUES ('" . e($product_id) . "', '" . e($barcode) . "', '" . e($type) . "', '" . e($now) . "', '" . e($now) . "')");

    return $barcode;
}
/**
 * The columns a product copy (duplicate_product()) writes beside its fixed
 * list for the columns later versions added, each only where the source row,
 * read with SELECT *, has it: the AI write marks the copy keeps
 * (pg_ai_fields_copy()), the VAT exemption code a zero-rated ERP line reads,
 * the VAT rate class, the "Gives tickets" mark,
 * and a bundle's switch, pricing, discount and back order choice, without
 * which a copied bundle would sell its cached stock as its own. The
 * out-of-stock flag follows the copied tracking and count, stamped at $now:
 * a copy left unflagged was missing from All Out of Stock Products.
 *
 * @param array $row the source product row
 * @param mixed $ai_fields pg_ai_fields_copy(): false names no ai_fields column
 * @param int|null $now the copy's time, time() when null
 * @return array columns and values, each list ending with a comma or empty
 */
function pg_product_copy_extra_sql($row, $ai_fields, $now = null)
{
    $columns = '';
    $values = '';

    if (!is_array($row)) {
        return array('columns' => '', 'values' => '');
    }

    if ($ai_fields !== false) {
        $columns .= 'ai_fields,';
        $values .= (($ai_fields === null) ? 'NULL' : "'" . e($ai_fields) . "'") . ',';
    }

    if (array_key_exists('vat_exemption_code', $row)) {
        $columns .= 'vat_exemption_code,';
        $values .= "'" . e(substr(trim((string) $row['vat_exemption_code']), 0, 10)) . "',";
    }

    // The VAT rate class (11.0.285): the copy is the same kind of goods.
    if (array_key_exists('tax_class', $row)) {
        $columns .= 'tax_class,';
        $values .= "'" . pg_product_tax_class_parse($row['tax_class']) . "',";
    }

    // What the maximum quantity counts: the copy is held to the same limit.
    if (array_key_exists('maximum_quantity_scope', $row) && array_key_exists('maximum_quantity_days', $row)) {
        $columns .= 'maximum_quantity_scope, maximum_quantity_days,';
        $values .= "'" . (((string) $row['maximum_quantity_scope'] === '1') ? 1 : 0) . "', '" . max(0, (int) $row['maximum_quantity_days']) . "',";
    }

    // Money the store passes on for its customer: a copy is the same charge.
    if (array_key_exists('on_behalf', $row)) {
        $columns .= 'on_behalf,';
        $values .= "'" . (((string) $row['on_behalf'] === '1') ? 1 : 0) . "',";
    }

    // The "Gives tickets" mark (11.0.247): a copy of a ticket product left
    // without it sold places that gave no ticket.
    if (array_key_exists('gives_tickets', $row)) {
        $columns .= 'gives_tickets,';
        $values .= "'" . (((string) $row['gives_tickets'] === '1') ? 1 : 0) . "',";
    }

    // When the access it sells opens: a copy keeps the product's choice.
    if (array_key_exists('access_when_paid', $row)) {
        $columns .= 'access_when_paid,';
        $values .= "'" . (((string) $row['access_when_paid'] === '1') ? 1 : 0) . "',";
    }

    // A copy is made to order as its product is.
    if (array_key_exists('proof_required', $row)) {
        $columns .= 'proof_required,';
        $values .= "'" . (((string) $row['proof_required'] === '1') ? 1 : 0) . "',";
    }

    // A copy has the right of withdrawal its product has, or none for the
    // same reason.
    if (array_key_exists('withdrawal_exempt', $row)) {
        $columns .= 'withdrawal_exempt,';
        $values .= "'" . e(substr((string) $row['withdrawal_exempt'], 0, 16)) . "',";
    }

    // A copy contains what its product does, the amount never without its unit.
    if (array_key_exists('content_amount', $row) && array_key_exists('content_unit', $row)) {
        $content = pg_product_content_parse($row['content_amount'], $row['content_unit']);

        $columns .= 'content_amount, content_unit,';
        $values .= $content ? "'" . $content['amount'] . "', '" . $content['unit'] . "'," : "NULL, '',";
    }

    if (array_key_exists('bundle', $row) && array_key_exists('bundle_pricing', $row) && array_key_exists('bundle_discount_bp', $row)) {
        $bp = (int) $row['bundle_discount_bp'];

        $columns .= 'bundle, bundle_pricing, bundle_discount_bp,';
        $values .= "'" . (empty($row['bundle']) ? 0 : 1) . "', "
            . "'" . (($row['bundle_pricing'] === 'sum') ? 'sum' : 'fixed') . "', "
            . "'" . ((($bp < 0) || ($bp > 10000)) ? 0 : $bp) . "',";

        // The bundle's own back order choice (11.0.176), apart from the cache.
        if (array_key_exists('bundle_backorder', $row)) {
            $columns .= 'bundle_backorder,';
            $values .= "'" . (((string) $row['bundle_backorder'] === '1') ? 1 : 0) . "',";
        }
    }

    // The rule pg_pb_apply_stock_flag() writes on every save: tracked with
    // nothing left is out of stock. A bundle's flag is set again by
    // pg_bundle_refresh() once its contents are copied.
    if (array_key_exists('out_of_stock', $row) && array_key_exists('inventory', $row) && array_key_exists('inventory_quantity', $row)) {
        $out = (((string) $row['inventory'] === '1') && ((int) $row['inventory_quantity'] <= 0));

        $columns .= 'out_of_stock, out_of_stock_timestamp,';
        $values .= "'" . ($out ? 1 : 0) . "', '" . ($out ? (int) (($now === null) ? time() : $now) : 0) . "',";
    }

    return array('columns' => $columns, 'values' => $values);
}

/**
 * The product code a bulk copy (duplicate_products.php) asks for: the
 * original's code with its last letter replaced by the typed letter or word.
 * The letter is cut by characters, so a Turkish last letter (Ş, Ç) is not
 * split into a broken byte. A code that would come out empty keeps the
 * original. The caller still makes the result unique (get_unique_name()).
 *
 * @param string $name     the original's product code
 * @param string $new_text the letter or word typed on the screen
 * @return string
 */
function pg_duplicate_products_base_name($name, $new_text)
{
    $name = (string) $name;
    $base = mb_substr($name, 0, max(0, mb_strlen($name, 'UTF-8') - 1), 'UTF-8') . (string) $new_text;

    return ($base === '') ? $name : $base;
}

/**
 * The short description a bulk copy (duplicate_products.php) writes: the
 * original's text minus its last $count letters, plus the typed letter or
 * word. Letters are counted as characters, so a Turkish text loses exactly
 * the letters asked for and is never left with half of a two-byte letter.
 *
 * @param string $text     the original's short description
 * @param int    $count    the letters to remove, at least 1
 * @param string $new_text the letter or word typed on the screen
 * @return string
 */
function pg_duplicate_products_description($text, $count, $new_text)
{
    $text = (string) $text;
    $keep = max(0, mb_strlen($text, 'UTF-8') - max(1, (int) $count));

    return mb_substr($text, 0, $keep, 'UTF-8') . (string) $new_text;
}

/**
 * The text a bulk copy's address name (duplicate_products.php) is made from:
 * the copy's own short description, else its product code, else the
 * original's id. Made from the original's description, the copy's address
 * read as the original's with "[1]" added.
 *
 * @param string     $short_description the copy's short description
 * @param string     $product_name      the copy's product code
 * @param int|string $id                the original's id
 * @return string
 */
function pg_duplicate_products_address_source($short_description, $product_name, $id)
{
    if ((string) $short_description !== '') {
        return (string) $short_description;
    }

    if ((string) $product_name !== '') {
        return (string) $product_name;
    }

    return (string) $id;
}

/**
 * Whether a bulk copy (duplicate_products.php) of a variant set member must
 * leave that set: its combination is empty, misses one of the set's
 * attributes, or equals another member's on the set's attributes (the
 * original's, when no option was chosen). The storefront picker could not
 * tell two members of one combination apart, nor reach one without a full
 * combination (pg_variant_set_member_fit()).
 *
 * @param array $copy           attribute id => option id of the copy
 * @param array $set_attributes the set's attribute ids (empty: any)
 * @param array $members        the set's other members: product id => array(attribute id => option id)
 * @return bool
 */
function pg_duplicate_products_leaves_set($copy, $set_attributes, $members)
{
    $pairs = array();

    foreach (pg_product_attribute_without_several($copy) as $attribute_id => $option_id) {
        $pairs[] = array('attribute_id' => (int) $attribute_id, 'option_id' => (int) $option_id);
    }

    if (!$pairs) {
        return true;
    }

    return (bool) pg_variant_set_member_fit($pairs, (array) $set_attributes, (array) $members);
}

/**
 * Announce product.created for products the panel made (Create Product,
 * Duplicate, Duplicate Products), with the {id, name} the API and the
 * Workspace send, so a webhook subscriber and a flow started by "A new
 * product was added" hear about them too.
 *
 * @param array $product_ids
 * @return void
 */
function pg_product_announce_created($product_ids)
{
    $ids = array();

    foreach ((array) $product_ids as $product_id) {
        if ((int) $product_id > 0) {
            $ids[(int) $product_id] = (int) $product_id;
        }
    }

    if (!$ids) {
        return;
    }

    foreach (db_items("SELECT id, name FROM products WHERE id IN (" . implode(', ', $ids) . ") ORDER BY id") as $product) {
        pg_announce('product.created', array('id' => (int) $product['id'], 'name' => (string) $product['name']));
    }
}

function duplicate_product($id)
{
    // get original product's info
    $result = db_q("SELECT * FROM products WHERE id = ?", array((string) $id)) or output_error(lang('Query failed'));
    $row = mysqli_fetch_assoc($result);
    $original_product_name = $row['name'];
    $product_name = get_unique_name(array(
        'name' => $row['name'],
        'type' => 'product'
    ));
    // if the address name is NOT blank then use that value for the address name
    if ($row['address_name'] != '') {
        $address_name = $row['address_name'];
        // else if the short description is NOT blank then use that value
    } elseif ($row['short_description'] != '') {
        $address_name = $row['short_description'];
        // else if the name is NOT blank then use that value
    } elseif ($row['name'] != '') {
        $address_name = $row['name'];
        // else use id
    } else {
        $address_name = $row['id'];
    }
    // prepare the address name for the database
    $address_name = prepare_catalog_item_address_name($address_name);
    // products.compare_at_price (2026.11.0) is copied where the table has it,
    // which the SELECT * above shows: the copy starts with the original's "was"
    // price as it starts with its price.
    $compare_at_column = array_key_exists('compare_at_price', $row) ? 'compare_at_price,' : '';
    $compare_at_value = array_key_exists('compare_at_price', $row) ? pg_compare_at_price_sql($row['compare_at_price']) . ',' : '';
    // products.hs_code and origin_country (2026.11.0) the same way.
    $customs = pg_product_customs_copy_sql($row);
    // products.ai_fields, vat_exemption_code and the bundle columns the same
    // way. The texts are copied unchanged, so every mark whose text still
    // matches is kept.
    $extra = pg_product_copy_extra_sql($row, pg_ai_fields_copy('product', $row, array(
        'short_description' => $row['short_description'],
        'full_description'  => $row['full_description'],
        'title'             => $row['title'],
        'meta_description'  => $row['meta_description'],
    )));
    // The copy's own day (products.created_timestamp), never the original's.
    $day_added = pg_product_day_added_insert_sql();
    $is_bundle = !empty($row['bundle']);
    // insert row into product table
    $query = "INSERT INTO products (

            name,

            enabled,

            short_description,

            full_description,

            details,

            code,

            keywords,

            image_name,

            price,

            taxable,

            tax_rate,

            contact_group_id,

            order_receipt_bcc_email_address,

            email_page,

            email_bcc,

            order_receipt_message,

            required_product,

            selection_type,

            default_quantity,

            minimum_quantity,

            maximum_quantity,

            address_name,

            title,

            meta_description,

            meta_keywords,

            inventory,

            inventory_quantity,

            backorder,

            out_of_stock_message,

            shippable,

            weight,

            primary_weight_points,

            secondary_weight_points,

            length,

            width,

            height,

            container_required,

            preparation_time,

            free_shipping,

            extra_shipping_cost,

            commissionable,

            commission_rate_limit,

            recurring,

            recurring_schedule_editable_by_customer,

            start,

            number_of_payments,

            payment_period,

            recurring_profile_disabled_perform_actions,

            recurring_profile_disabled_expire_membership,

            recurring_profile_disabled_revoke_private_access,

            recurring_profile_disabled_email,

            recurring_profile_disabled_email_subject,

            recurring_profile_disabled_email_page_id,

            sage_group_id,

            membership_renewal,

            grant_private_access,

            private_folder,

            private_days,

            send_to_page,

            reward_points,

            gift_card,

            gift_card_email_subject,

            gift_card_email_format,

            gift_card_email_body,

            gift_card_email_page_id,

            submit_form,

            submit_form_custom_form_page_id,

            submit_form_create,

            submit_form_update,

            submit_form_update_where_field,

            submit_form_update_where_value,

            submit_form_quantity_type,

            add_comment,

            add_comment_page_id,

            add_comment_message,

            add_comment_name,

            add_comment_only_for_submit_form_update,

            form,

            form_name,

            form_label_column_width,

            form_quantity_type,

            custom_field_1,

            custom_field_2,

            custom_field_3,

            custom_field_4,

            notes,

            google_product_category,

            gtin,

            brand,

            mpn,

            " . $day_added['columns'] . "

            " . $compare_at_column . "

            " . $customs['columns'] . "

            " . $extra['columns'] . "

            user,

            timestamp)

        VALUES (

            '" . escape($product_name) . "',

            '" . escape($row['enabled']) . "',

            '" . escape($row['short_description']) . "',

            '" . escape($row['full_description']) . "',

            '" . escape($row['details']) . "',

            '" . escape($row['code']) . "',

            '" . escape($row['keywords']) . "',

            '" . escape($row['image_name']) . "',

            '" . escape($row['price']) . "',

            '" . escape($row['taxable']) . "',

            " . (($row['tax_rate'] === null) ? 'NULL' : "'" . escape($row['tax_rate']) . "'") . ",

            '" . escape($row['contact_group_id']) . "',

            '" . escape($row['order_receipt_bcc_email_address']) . "',

            '" . escape($row['email_page']) . "',

            '" . escape($row['email_bcc']) . "',

            '" . escape($row['order_receipt_message']) . "',

            '" . escape($row['required_product']) . "',

            '" . escape($row['selection_type']) . "',

            '" . escape($row['default_quantity']) . "',

            '" . escape($row['minimum_quantity']) . "',

            '" . escape($row['maximum_quantity']) . "',

            '" . escape($address_name) . "',

            '" . escape($row['title']) . "',

            '" . escape($row['meta_description']) . "',

            '" . escape($row['meta_keywords']) . "',

            '" . escape($row['inventory']) . "',

            '" . escape($row['inventory_quantity']) . "',

            '" . escape($row['backorder']) . "',

            '" . escape($row['out_of_stock_message']) . "',

            '" . escape($row['shippable']) . "',

            '" . escape($row['weight']) . "',

            '" . escape($row['primary_weight_points']) . "',

            '" . escape($row['secondary_weight_points']) . "',

            '" . e($row['length']) . "',

            '" . e($row['width']) . "',

            '" . e($row['height']) . "',

            '" . e($row['container_required']) . "',

            '" . escape($row['preparation_time']) . "',

            '" . escape($row['free_shipping']) . "',

            '" . escape($row['extra_shipping_cost']) . "',

            '" . escape($row['commissionable']) . "',

            '" . escape($row['commission_rate_limit']) . "',

            '" . escape($row['recurring']) . "',

            '" . escape($row['recurring_schedule_editable_by_customer']) . "',

            '" . escape($row['start']) . "',

            '" . escape($row['number_of_payments']) . "',

            '" . escape($row['payment_period']) . "',

            '" . escape($row['recurring_profile_disabled_perform_actions']) . "',

            '" . escape($row['recurring_profile_disabled_expire_membership']) . "',

            '" . escape($row['recurring_profile_disabled_revoke_private_access']) . "',

            '" . escape($row['recurring_profile_disabled_email']) . "',

            '" . escape($row['recurring_profile_disabled_email_subject']) . "',

            '" . escape($row['recurring_profile_disabled_email_page_id']) . "',

            '" . escape($row['sage_group_id']) . "',

            '" . escape($row['membership_renewal']) . "',

            '" . escape($row['grant_private_access']) . "',

            '" . escape($row['private_folder']) . "',

            '" . escape($row['private_days']) . "',

            '" . escape($row['send_to_page']) . "',

            '" . escape($row['reward_points']) . "',

            '" . escape($row['gift_card']) . "',

            '" . escape($row['gift_card_email_subject']) . "',

            '" . escape($row['gift_card_email_format']) . "',

            '" . escape($row['gift_card_email_body']) . "',

            '" . escape($row['gift_card_email_page_id']) . "',

            '" . escape($row['submit_form']) . "',

            '" . escape($row['submit_form_custom_form_page_id']) . "',

            '" . escape($row['submit_form_create']) . "',

            '" . escape($row['submit_form_update']) . "',

            '" . e($row['submit_form_update_where_field']) . "',

            '" . e($row['submit_form_update_where_value']) . "',

            '" . e($row['submit_form_quantity_type']) . "',

            '" . escape($row['add_comment']) . "',

            '" . escape($row['add_comment_page_id']) . "',

            '" . escape($row['add_comment_message']) . "',

            '" . escape($row['add_comment_name']) . "',

            '" . escape($row['add_comment_only_for_submit_form_update']) . "',

            '" . escape($row['form']) . "',

            '" . escape($row['form_name']) . "',

            '" . escape($row['form_label_column_width']) . "',

            '" . escape($row['form_quantity_type']) . "',

            '" . escape($row['custom_field_1']) . "',

            '" . escape($row['custom_field_2']) . "',

            '" . escape($row['custom_field_3']) . "',

            '" . escape($row['custom_field_4']) . "',

            '" . escape($row['notes']) . "', 

            '" . escape($row['google_product_category']) . "',

            '" . escape($row['gtin']) . "',

            '" . escape($row['brand']) . "', 

            '" . escape($row['mpn']) . "',

            " . $day_added['values'] . "

            " . $compare_at_value . "

            " . $customs['values'] . "

            " . $extra['values'] . "

            '" . USER_ID . "',

            UNIX_TIMESTAMP())";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed'));
    $new_product_id = mysqli_insert_id(db::$con);
    // get allowed zones for product that we are duplicating
    $query = "SELECT zone_id FROM products_zones_xref WHERE product_id = ?";
    $result = db_q($query, array((string) $id)) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        // insert row for allowed zone for new product
        $query = "INSERT INTO products_zones_xref (product_id, zone_id) VALUES (?, ?)";
        $result_2 = db_q($query, array((int) $new_product_id, (int) $row['zone_id'])) or output_error(lang('Query failed.'));
    }
    // get form fields for this product and duplicate them
    //
    // form_type is pinned so template rows (product_id 0 since 2026.4) can
    // never be picked up, and the copy is written by the explicit column list
    // below, which deliberately omits template_field_id: a duplicate is a
    // standalone product, not a variant generated from somebody's template.
    $query = "SELECT * FROM form_fields WHERE (product_id = ?) AND (form_type = 'product')";
    $result = db_q($query, array((string) $id)) or output_error(lang('Query failed.'));
    $field_map = array();
    while ($row = mysqli_fetch_assoc($result)) {
        // insert row for field for new product
        $query = "INSERT INTO form_fields (

                form_type,

                product_id,

                name,

                label,

                type,

                sort_order,

                required,

                information,

                default_value,

                use_folder_name_for_default_value,

                size,

                maxlength,

                wysiwyg,

                `rows`, # Backticks for reserved word.

                cols,

                multiple,

                spacing_above,

                spacing_below,

                user,

                timestamp)

            VALUES (

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                ?,

                UNIX_TIMESTAMP())";
        $result_2 = db_q($query, array((string) $row['form_type'], (string) $new_product_id, (string) $row['name'], (string) $row['label'], (string) $row['type'], (string) $row['sort_order'], (string) $row['required'], (string) $row['information'], (string) $row['default_value'], (string) $row['use_folder_name_for_default_value'], (string) $row['size'], (string) $row['maxlength'], (string) $row['wysiwyg'], (string) $row['rows'], (string) $row['cols'], (string) $row['multiple'], (string) $row['spacing_above'], (string) $row['spacing_below'], (string) USER_ID)) or output_error(lang('Query failed.'));
        $field_map[(int) $row['id']] = (int) mysqli_insert_id(db::$con);
    }
    // Choices with their administrator addresses, upload folders and pick
    // list targets, and the triggers that show a field on a choice, moved to
    // the copy's field and option ids.
    pg_cf_copy_field_choices(array_keys($field_map), $field_map, array('product_id' => (int) $new_product_id));
    // Get submit form fields, in order to duplicate them.
    $submit_form_fields = db_items("SELECT

            action,

            form_field_id,

            value

        FROM product_submit_form_fields

        WHERE product_id = '" . escape($id) . "'");
    foreach ($submit_form_fields as $submit_form_field) {
        db("INSERT INTO product_submit_form_fields (

                product_id,

                action,

                form_field_id,

                value)

            VALUES (

                '$new_product_id',

                '" . $submit_form_field['action'] . "',

                '" . $submit_form_field['form_field_id'] . "',

                '" . escape($submit_form_field['value']) . "')");
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');
    // Get product attributes in order to duplicate them.
    $attributes = db_items("SELECT

            attribute_id,

            option_id,

            sort_order" . (pg_product_attribute_kinds_ready() ? ", image_name" : "") . "

        FROM products_attributes_xref

        WHERE product_id = '" . e($id) . "'");
    foreach ($attributes as $attribute) {
        db("INSERT INTO products_attributes_xref (

                product_id,

                attribute_id,

                option_id,

                sort_order)

            VALUES (

                '$new_product_id',

                '" . $attribute['attribute_id'] . "',

                '" . $attribute['option_id'] . "',

                '" . $attribute['sort_order'] . "')");

        pg_product_option_picture_copy($new_product_id, $attribute);
    }

    // Get product groups in order to duplicate them.
    $products_groups = db_items("SELECT product,product_group,sort_order,featured,featured_sort_order,new_date FROM products_groups_xref WHERE product = '" . e($id) . "'");

    foreach ($products_groups as $products_group) {

        $group_sort_order = '0';
        $group_featured = '0';
        $group_featured_sort_order = '0';
        $group_new_date = '0000-00-00';
        //if there is old sort_order we prepare add to products_groups_xref.
        if ($products_group['sort_order']) {
            $group_sort_order = $products_group['sort_order'];
        }
        //if there is old featured we prepare add to products_groups_xref.
        if ($products_group['featured']) {
            $group_featured = $products_group['featured'];
        }
        //if there is old featured_sort_order we prepare add to products_groups_xref.
        if ($products_group['featured_sort_order']) {
            $group_featured_sort_order = $products_group['featured_sort_order'];
        }
        //if there is old new_date we prepare add to products_groups_xref.
        if ($products_group['new_date']) {
            $group_new_date = $products_group['new_date'];
        }

        db("INSERT INTO products_groups_xref (
            product,
            sort_order,
            featured,
            featured_sort_order,
            new_date,
            product_group)

            VALUES (
                '$new_product_id',
                '" . $group_sort_order . "',
                '" . $group_featured . "',
                '" . $group_featured_sort_order . "',
                '" . $group_new_date . "',
                '" . $products_group['product_group'] . "')");
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');
    pg_product_images_copy($id, $new_product_id);

    // The copy starts a price history of its own at the original's price.
    pg_price_history_record($new_product_id, 'panel');

    // The fixed prices in other markets go with the copy; without them it
    // sold there at the base price converted.
    if (function_exists('pg_market_prices_save')) {
        pg_market_prices_save($new_product_id, pg_market_prices_for_product($id));
    }

    // A bundle copy takes the same contents, then its stock and price are
    // derived from them like any bundle's instead of kept from the copied row.
    if ($is_bundle && pg_bundles_ready()) {
        pg_bundle_items_save($new_product_id, pg_bundle_items($id), $id);
        pg_bundle_refresh($new_product_id);
    }

    pg_audit_record('create', 'products', (int) $new_product_id);
    pg_audit_copied('products', (int) $new_product_id, (int) $id);

    return $new_product_id;
}
function get_shipping_service_name($service)
{
    switch ($service) {
        case 'usps_express':
            return 'USPS Priority Mail Express';
            break;
        case 'usps_priority':
            return 'USPS Priority Mail';
            break;
        case 'usps_ground':
            return 'USPS Ground Advantage';
            break;
        case 'ups_next_day_air':
            return 'UPS Next Day Air';
            break;
        case 'ups_next_day_air_early':
            return 'UPS Next Day Air Early';
            break;
        case 'ups_next_day_air_saver':
            return 'UPS Next Day Air Saver';
            break;
        case 'ups_2nd_day_air':
            return 'UPS 2nd Day Air';
            break;
        case 'ups_2nd_day_air_am':
            return 'UPS 2nd Day Air A.M.';
            break;
        case 'ups_3_day_select':
            return 'UPS 3 Day Select';
            break;
        case 'ups_ground':
            return 'UPS Ground';
            break;
        case 'fedex_first_overnight':
            return 'FedEx First Overnight';
            break;
        case 'fedex_priority_overnight':
            return 'FedEx Priority Overnight';
            break;
        case 'fedex_standard_overnight':
            return 'FedEx Standard Overnight';
            break;
        case 'fedex_2_day_am':
            return 'FedEx 2Day A.M.';
            break;
        case 'fedex_2_day':
            return 'FedEx 2Day';
            break;
        case 'fedex_express_saver':
            return 'FedEx Express Saver';
            break;
        case 'fedex_ground':
            return 'FedEx Ground';
            break;
        default:
            return '';
            break;
    }
}

/**
 * Whether a key code works at checkout on the given day: enabled, not
 * expired, and the offer it names enabled and running. The list colours the
 * code by it.
 *
 * @param array  $key_code a key_codes row with enabled and expiration_date,
 *                         and offer_status, offer_start_date and
 *                         offer_end_date from the offer it names (null when
 *                         no offer has that code)
 * @param string $today    Y-m-d
 * @return bool
 */
function pg_key_code_active($key_code, $today)
{
    $expires = (string) $key_code['expiration_date'];

    return !empty($key_code['enabled'])
        && (($expires === '0000-00-00') || ($expires >= $today))
        && ((string) $key_code['offer_status'] === 'enabled')
        && ((string) $key_code['offer_start_date'] <= $today)
        && ((string) $key_code['offer_end_date'] >= $today);
}

/**
 * The key code list's cells a quick edit changes, drawn the one way the list
 * and the answer to an edit both use: the code coloured by whether it works
 * today with the reason under it when it does not, the enabled mark and the
 * last change.
 *
 * @param array  $key_code a row as pg_key_code_active() reads it, with code,
 *                         last_modified_timestamp and last_modified_username
 *                         (empty when nobody is recorded)
 * @param string $today    Y-m-d
 * @return array 'code', 'enabled' and 'last_modified' => array('html', 'class')
 */
function pg_key_code_list_cells($key_code, $today)
{
    $username = (string) ($key_code['last_modified_username'] ?? '');
    $active = pg_key_code_active($key_code, $today);
    $expires = (string) $key_code['expiration_date'];
    $reason = '';

    // The code's own state first: the offer matters only once the code works.
    if (!$active) {
        if (empty($key_code['enabled'])) {
            $reason = lang('Disabled');
        } elseif (($expires !== '0000-00-00') && ($expires < $today)) {
            $reason = lang('Expired');
        } elseif (($key_code['offer_status'] ?? null) === null) {
            // The list reads the offer through a LEFT JOIN: null means no
            // offer has this key code's offer code, so checkout refuses it.
            $reason = lang('No offer has this code');
        } else {
            $reason = lang('Offer not running');
        }
    }

    return array(
        'code'          => array(
            'html'  => h((string) ($key_code['code'] ?? '')) . (($reason !== '') ? pg_list_status_word($reason) : ''),
            'class' => 'chart_label align-middle ' . ($active ? 'status_enabled fg-success' : 'status_disabled fg-danger'),
        ),
        'enabled'       => array('html' => !empty($key_code['enabled']) ? '<span class="material-icons" aria-hidden="true">task_alt</span><span class="visually-hidden">' . h(lang('Yes')) . '</span>' : '', 'class' => 'align-middle text-center'),
        'last_modified' => array(
            'html'  => get_relative_time(array('timestamp' => $key_code['last_modified_timestamp']))
                . (($username !== '') ? ' ' . lang(array('string' => 'by {var:1}', 'vars' => array(h($username)))) : ''),
            'class' => 'align-middle',
        ),
    );
}

/**
 * The key_codes column a header cell of an imported key code file names
 * (import_key_codes.php), '' for one the import does not read. Case, white
 * space, underscores and dashes do not count ("Key Code", "key_code",
 * "keycode"), nor a byte order mark left on the first cell. The export's
 * headings (view_key_codes.php) all read.
 *
 * @param string $name
 * @return string
 */
function pg_key_code_import_column($name)
{
    $name = (string) $name;

    if (substr($name, 0, 3) === "\xEF\xBB\xBF") {
        $name = substr($name, 3);
    }

    $name = str_replace(array(' ', '_', '-', "\t", "\xC2\xA0"), '', mb_strtolower(trim($name)));

    $columns = array(
        'keycode'        => 'code',
        'offercode'      => 'offer_code',
        'enabled'        => 'enabled',
        'expirationdate' => 'expiration_date',
        'notes'          => 'notes',
        'singleuse'      => 'single_use',
        'report'         => 'report',
    );

    return isset($columns[$name]) ? $columns[$name] : '';
}

/**
 * The separator of an imported key code file, read from its header line: of
 * the comma, the semicolon and the tab, the one the line holds most; the
 * comma when it holds none of them (a file of codes alone). Excel saves a
 * CSV file with the list separator of the computer's region, a semicolon in
 * Turkish.
 *
 * @param string $header
 * @return string
 */
function pg_key_code_import_separator($header)
{
    $header = (string) $header;
    $best = ',';
    $most = substr_count($header, ',');

    foreach (array(';', "\t") as $separator) {
        $count = substr_count($header, $separator);

        if ($count > $most) {
            $best = $separator;
            $most = $count;
        }
    }

    return $best;
}

/**
 * A yes/no cell of an imported key code file (enabled, single_use): 1 or 0,
 * null for an empty cell, false for anything else. The export writes 1 and
 * 0; yes/no, true/false and Excel's TRUE/FALSE (DOĞRU/YANLIŞ in Turkish)
 * and evet/hayır read too.
 *
 * @param string $value
 * @return int|null|false
 */
function pg_key_code_import_flag($value)
{
    $value = mb_strtolower(trim((string) $value));

    if ($value === '') {
        return null;
    }

    if (in_array($value, array('1', 'yes', 'true', 'evet', 'doğru', 'dogru'), true)) {
        return 1;
    }

    if (in_array($value, array('0', 'no', 'false', 'hayır', 'hayir', 'yanlış', 'yanliş', 'yanlis'), true)) {
        return 0;
    }

    return false;
}

/**
 * An expiration date cell of an imported key code file as the column keeps
 * it: Y-m-d, '0000-00-00' for an empty cell (the code does not expire, as
 * the export writes it) or one of zeros only (pg_date_input_zero()), false
 * for a cell that is not a date. Besides the export's Y-m-d, a date Excel
 * wrote back in the computer's own format reads: day.month.year with dots,
 * and with slashes or dashes in the site's order (DATE_FORMAT), the other
 * order when the site's is not a date (12/31/2026 on a day-first site). A
 * two-digit year or a time after the date is not read: the row is reported
 * instead of a code that never expires.
 *
 * @param string $value
 * @param string $date_format month_day | day_month
 * @return string|false
 */
function pg_key_code_import_date($value, $date_format)
{
    $value = trim((string) $value);

    if (($value === '') || pg_date_input_zero($value)) {
        return '0000-00-00';
    }

    if (preg_match('/^(\d{4})([-\/.])(\d{1,2})\2(\d{1,2})$/', $value, $parts)) {
        return checkdate((int) $parts[3], (int) $parts[4], (int) $parts[1])
            ? sprintf('%04d-%02d-%02d', $parts[1], $parts[3], $parts[4])
            : false;
    }

    if (!preg_match('/^(\d{1,2})([-\/.])(\d{1,2})\2(\d{4})$/', $value, $parts)) {
        return false;
    }

    $first = (int) $parts[1];
    $second = (int) $parts[3];
    $year = (int) $parts[4];

    // month, day pairs in the order they are tried
    if ($parts[2] === '.') {
        $orders = array(array($second, $first));
    } else if ($date_format === 'month_day') {
        $orders = array(array($first, $second), array($second, $first));
    } else {
        $orders = array(array($second, $first), array($first, $second));
    }

    foreach ($orders as $order) {
        if (checkdate($order[0], $order[1], $year)) {
            return sprintf('%04d-%02d-%02d', $year, $order[0], $order[1]);
        }
    }

    return false;
}

/**
 * One row of an imported key code file read into the columns it writes.
 * 'values' holds the code (also one too long to store, so that row is
 * reported rather than taken for a blank line) and every other column of
 * the file whose cell can be stored: an empty expiration date is "does not expire" and empty notes
 * are none, as the export writes them; an empty offer code, flag or report
 * is left out, so a code already there keeps its own and a new one takes
 * the default. 'error' names the first cell that cannot be stored (the row
 * is then skipped whole), '' when there is none.
 *
 * @param array  $row         the cells as fgetcsv() read them
 * @param array  $columns     cell index => key_codes column
 * @param string $date_format month_day | day_month
 * @return array 'values' => column => value, 'error' => string
 */
function pg_key_code_import_row($row, $columns, $date_format)
{
    $values = array('code' => '');
    $error = '';

    foreach ($columns as $index => $column) {
        // The export guards a text cell starting with = + - @ with an
        // apostrophe; it is taken off so an unchanged export reads back as
        // stored.
        $cell = (is_array($row) && isset($row[$index])) ? pg_csv_formula_unguard(trim((string) $row[$index])) : '';

        switch ($column) {
            case 'code':
            case 'offer_code':
                if (mb_strlen($cell) > 50) {
                    $error = ($error !== '') ? $error : lang(array('string' => '"{var:1}" is longer than 50 characters.', 'vars' => array($cell)));

                    // A key code too long to store is still kept: the row is
                    // then reported with it, not passed over as a blank line.
                    if ($column === 'code') {
                        $values[$column] = $cell;
                    }
                } else if (($cell !== '') || ($column === 'code')) {
                    $values[$column] = $cell;
                }
                break;

            case 'enabled':
            case 'single_use':
                $flag = pg_key_code_import_flag($cell);

                if ($flag === false) {
                    $error = ($error !== '') ? $error : lang(array('string' => '"{var:1}" in the {var:2} column is neither yes nor no.', 'vars' => array($cell, ($column === 'enabled') ? lang('Enabled') : lang('Single-Use'))));
                } else if ($flag !== null) {
                    $values[$column] = $flag;
                }
                break;

            case 'expiration_date':
                $date = pg_key_code_import_date($cell, $date_format);

                if ($date === false) {
                    $error = ($error !== '') ? $error : lang(array('string' => '"{var:1}" is not an expiration date.', 'vars' => array($cell)));
                } else {
                    $values[$column] = $date;
                }
                break;

            case 'report':
                $report = str_replace(array(' ', '-'), '_', mb_strtolower($cell));

                if (in_array($report, array('key_code', 'offer_code'), true)) {
                    $values[$column] = $report;
                } else if ($cell !== '') {
                    $error = ($error !== '') ? $error : lang(array('string' => '"{var:1}" in the report column is neither key_code nor offer_code.', 'vars' => array($cell)));
                }
                break;

            case 'notes':
                $values[$column] = $cell;
                break;
        }
    }

    return array('values' => $values, 'error' => $error);
}

/**
 * The rows of a code already there that belong to the offer code a file
 * line names (import_key_codes.php): the code has one row per offer in the
 * affiliate flows, and each line of an export updates its own. Offer codes
 * compare as the database compares them (pg_offer_codes_same()), so "group2"
 * is the row of GROUP2; compared by PHP's case, the line found none and
 * stamped its offer code on every row of the code. Pure.
 *
 * @param array  $existing   key_codes rows of the code, with offer_code
 * @param string $offer_code the file's offer code
 * @return array the matching rows, empty for none
 */
function pg_key_code_import_offer_rows(array $existing, $offer_code)
{
    $rows = array();

    foreach ($existing as $current) {
        if (pg_offer_codes_same($current['offer_code'] ?? '', $offer_code)) {
            $rows[] = $current;
        }
    }

    return $rows;
}

/**
 * The columns an imported line changes on the rows of its code: each column
 * the line gives (but the code) whose value differs on one of the rows. The
 * offer code differs only when it names another offer (pg_offer_codes_same()):
 * a case change alone is the same code to checkout, and was counted and
 * stamped as a change. A note whose line ends alone differ is the same note.
 * Pure.
 *
 * @param array $values   pg_key_code_import_row()'s values
 * @param array $existing the rows the line updates
 * @return array column => value
 */
function pg_key_code_import_changes(array $values, array $existing)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');

    $changes = array();

    foreach ($values as $column => $value) {
        if ($column === 'code') {
            continue;
        }

        foreach ($existing as $current) {
            $stored = $current[$column] ?? '';
            $same = ($column === 'offer_code')
                ? pg_offer_codes_same($stored, $value)
                : ((string) $stored === pg_import_line_ends_kept($value, $stored));

            if (!$same) {
                $changes[$column] = $value;
                break;
            }
        }
    }

    return $changes;
}

/**
 * One line of the key code export: the columns import_key_codes.php reads
 * back, every cell quoted. The text cells (code, offer code, notes, user
 * name) carry the formula guard: a code or note starting with = + - @ ran as
 * a formula in Excel, and an affiliate code is typed by a visitor.
 * pg_key_code_import_row() takes the guard off again.
 *
 * @param array $key_code a key_codes row with last_modified_username
 * @return string
 */
function pg_key_code_export_line($key_code)
{
    $expiration_date = ((string) $key_code['expiration_date'] !== '0000-00-00') ? (string) $key_code['expiration_date'] : '';

    return
        '"' . csv_cell($key_code['code']) . '",' .
        '"' . csv_cell($key_code['offer_code']) . '",' .
        '"' . $key_code['enabled'] . '",' .
        '"' . $expiration_date . '",' .
        '"' . csv_cell($key_code['notes']) . '",' .
        '"' . $key_code['single_use'] . '",' .
        '"' . $key_code['report'] . '",' .
        '"' . pg_csv_export_time($key_code['last_modified_timestamp']) . '",' .
        '"' . csv_cell($key_code['last_modified_username']) . '"' . "\n";
}

// Gets flat array of product groups for menu on catalog and catalog detail pages:
// the group 'id' and what is below it, depth first, each with its level. The
// groups are read a level at a time, so a menu of many groups costs as many
// queries as it is deep. 'address' adds each group's address_name.
function get_product_groups($properties)
{
    $id = $properties['id'];
    $display_type = $properties['display_type'] ?? '';
    $status = $properties['status'] ?? '';
    $columns = 'id, name' . (!empty($properties['address']) ? ', address_name' : '');
    // Get info for this product group.
    $product_group = db_item("SELECT $columns FROM product_groups WHERE id = '" . e($id) . "'");
    $sql = '';
    if ($status != '') {
        $sql .= " AND (enabled = '" . (($status == 'enabled') ? 1 : 0) . "')";
    }
    if ($display_type) {
        $sql .= " AND (display_type = '" . e($display_type) . "')";
    }
    // 'live' leaves the groups in the Recycle Bin (and so everything under
    // them) out of the subtree.
    if (!empty($properties['live'])) {
        $sql .= pg_catalog_bin_live_sql('product_groups');
    }
    // A group already read is not read again: a parent_id ring, which a
    // hand-edited database or an old save could leave behind, would otherwise
    // keep the walk going until the request dies.
    $seen = array((int) $id => true);
    $children = array();
    $parents = array((int) $id);
    while ($parents) {
        $next = array();
        foreach (array_chunk($parents, 1000) as $ids) {
            foreach ((array) db_items("SELECT $columns, parent_id
                FROM product_groups
                WHERE (parent_id IN (" . implode(',', $ids) . "))$sql
                ORDER BY sort_order, name, id") as $child) {
                if (!isset($seen[(int) $child['id']])) {
                    $seen[(int) $child['id']] = true;
                    $next[] = (int) $child['id'];
                    $parent_id = (int) $child['parent_id'];
                    unset($child['parent_id']);
                    $children[$parent_id][] = $child;
                }
            }
        }
        $parents = $next;
    }
    $product_group['level'] = $properties['level'] ?? 0;
    $product_groups = array($product_group);
    // The groups still to be listed, the next one last.
    $waiting = array();
    $below = (int) $id;
    $level = $product_group['level'];
    while (true) {
        foreach (array_reverse($children[$below] ?? array()) as $child) {
            $child['level'] = $level + 1;
            $waiting[] = $child;
        }
        if (!$waiting) {
            return $product_groups;
        }
        $product_group = array_pop($waiting);
        $product_groups[] = $product_group;
        $below = (int) $product_group['id'];
        $level = $product_group['level'];
    }
}
// Returns an SQL filter to only get non-protected shipping methods for visitors that should not
// have access to protected shipping methods.
function get_protected_shipping_method_filter()
{
    // If this visitor is not a manager or above, then don't get protected methods.
    if (!USER_LOGGED_IN or ((USER_ROLE == 3) and empty($_SESSION['software']['logged_in_as_different_user']))) {
        return "AND (shipping_methods.protected = '0')";
        // Otherwise this is a manager or above, so don't return any filter, so that all shipping
        // methods, including protected ones, will be retrieved.
    } else {
        return "";
    }
}

/**
 * Shared core for order cancellation (customer self-service via cancel_order.php
 * + admin per-row / bulk cancel via edit_orders.php).
 *
 * Responsibilities:
 *   1. Status check (idempotency).
 *   2. What the customer may cancel — CUSTOMERS ONLY
 *      (pg_customer_order_cancel_answer()): an order nothing of which was
 *      handed over, used or begun. $is_admin === true skips it entirely.
 *   3. Persist cancellation columns (status / cancelled_at / cancelled_by /
 *      cancellation_reason).
 *   4. Cancel the review request e-mail that has not been sent yet, and
 *      expire gift cards that were issued by this order.
 *   5. Log activity + REFUND ACTION REQUIRED reminder for the operator.
 *   6. Optional: customer email notification (ECOMMERCE_CANCEL_EMAIL_NOTIFICATION);
 *      never for a marketplace order (pg_order_cancellation_mails_customer()).
 *   7. Optional: automatic refund through the payment method's driver
 *      (ECOMMERCE_ORDER_CANCEL_AUTO_REFUND) — writes
 *      orders.refund_status / refunded_at / refund_reference when the 2026.1.27
 *      migration has run; otherwise silently skips the columns.
 *
 * All of it runs under the order's cancel lock (pg_order_cancel_lock()), as a
 * Restore does: a restore between the status write and the later steps found
 * nothing to give back, and they were then taken from an order complete again.
 *
 * Returns associative array ('busy': the lock could not be had, nothing was
 * written; 'closed': the customer may not cancel it any more, message says
 * why; 'money_elsewhere': see $money_elsewhere, nothing was written):
 *   ['status' => 'success'|'already'|'shipped'|'closed'|'not_found'|'busy'|'money_elsewhere'|'error',
 *    'message' => 'human-readable string for the operator/log',
 *    'refund_status' => '' | 'pending' | 'refunded' | 'failed' | 'manual_required',
 *    'order_id' => (int)]
 *
 * Callers are responsible for CSRF + ownership/permission gates. This function
 * trusts $is_admin to mean "caller has already validated the user is an admin".
 * That flag is load-bearing: besides the activity-log note, it BYPASSES what
 * the customer may cancel. Never pass true from a visitor-reachable path without
 * having checked the role first.
 *
 * @param int      $order_id       Target order PK
 * @param string|\Closure $reason   Visitor / operator typed reason (≤ 500 chars),
 *                                 or, for a sentence of the software's own,
 *                                 a closure that builds it with lang(): the
 *                                 e-mail says it in the buyer's language
 *                                 (pg_order_cancel_reason_text())
 * @param bool     $is_admin       True when invoked from an admin context
 * @param int      $user_id        Canceller's user_id (0 for guest)
 * @param bool|null $attempt_refund NULL (default) follows the
 *                                 ECOMMERCE_ORDER_CANCEL_AUTO_REFUND config
 *                                 define. Pass TRUE to force the gateway void
 *                                 regardless of the define — used by the admin
 *                                 detail-screen modal, where the operator has
 *                                 explicitly confirmed "void the payment".
 *                                 Pass FALSE to suppress it.
 * @param bool|null $put_stock_back the units that have not left the shop:
 *                                 NULL (default) and TRUE put them back,
 *                                 FALSE does not
 *                                 (pg_order_cancel_stock_back()). Those that
 *                                 left: 'sent_stock_back' in $ask.
 * @param bool|null $cancel_subscriptions NULL (default) or TRUE cancels the
 *                                 running subscriptions the order started
 *                                 (subscriptions.order_id) with it; FALSE,
 *                                 the cancel window's switch turned off,
 *                                 leaves them running.
 * @param bool|int|null $money_elsewhere whether a void is confirmed although
 *                                 part of the payment already pays another
 *                                 invoice (pg_refund_elsewhere()): TRUE or
 *                                 the amount asked about confirms it, FALSE
 *                                 refuses with 'money_elsewhere' and writes
 *                                 nothing, so the caller can ask. NULL
 *                                 (default): nobody can be asked (a customer's
 *                                 own cancel), so the order is cancelled and
 *                                 its payment left to the operator.
 * @param bool|null $cancel_booking whether the booking whose deposit the
 *                                 order is goes with it
 *                                 (pg_booking_deposit_order_cancelled()):
 *                                 TRUE and FALSE are the person's answer.
 *                                 NULL (default): nobody was asked, so it
 *                                 stays and its staff member is told.
 * @param array|null $ask what else the caller says: 'mail' FALSE sends the
 *                                 customer no e-mail; 'unpaid_only' TRUE
 *                                 answers 'paid' and writes nothing once the
 *                                 order's payment is recorded;
 *                                 'fee_record_deleted' TRUE beside it: the
 *                                 order is the unpaid fee of a form record
 *                                 its sender just deleted, and goes with it;
 *                                 'booking_cancelled' TRUE beside it: the
 *                                 same for the unpaid deposit order of a
 *                                 booking that was just cancelled;
 *                                 'sent_stock_back' TRUE puts back the units
 *                                 that left the shop too, for goods that came
 *                                 back (a marketplace's own cancel does).
 *                                 NULL (default): none of them.
 * @return array also 'stock_put_back' => units put back (0 on every answer
 *               but 'success') and, on 'success', 'subscriptions' => the
 *               order's subscriptions as 'cancelled', 'left' (could not be
 *               cancelled) and 'kept', and 'booking' => what became of the
 *               booking, null for an order that is no booking's deposit
 */
function process_order_cancellation($order_id, $reason = '', $is_admin = false, $user_id = 0, $attempt_refund = null, $put_stock_back = null, $cancel_subscriptions = null, $money_elsewhere = null, $cancel_booking = null, $ask = null)
{
    $order_id = (int) $order_id;

    if (!pg_order_cancel_lock($order_id)) {
        return array('status' => 'busy', 'message' => pg_order_cancel_busy_message(), 'refund_status' => '', 'order_id' => $order_id);
    }

    // A customer may cancel only while nothing was handed over. Whoever marks
    // the order shipped at this moment ends first, and the answer is read after.
    $ship_locked = false;

    try {
        if (!$is_admin) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
            $ship_locked = pg_order_ship_mark_lock($order_id);

            if (!$ship_locked) {
                return array('status' => 'busy', 'message' => pg_order_cancel_busy_message(), 'refund_status' => '', 'order_id' => $order_id);
            }
        }

        return process_order_cancellation_locked($order_id, $reason, $is_admin, $user_id, $attempt_refund, $put_stock_back, $cancel_subscriptions, $money_elsewhere, $cancel_booking, $ask);
    } finally {
        if ($ship_locked) {
            pg_order_ship_mark_unlock($order_id);
        }

        pg_order_cancel_unlock($order_id);
    }
}

// The name of the lock a cancellation and a Restore of one order run under
// (process_order_cancellation(), pg_order_restore_cancelled()). GET_LOCK names
// belong to the whole database server, so the name carries the database
// ($database is database@host; null = the connection's). The other locks these
// two take (the payment refund lock, a referral's, an event date's places) are
// always taken inside this one: nothing that holds one of them may start a
// cancellation or a restore, or two requests could each wait for the other.
// Pure when $database is given.
function pg_order_cancel_lock_name($order_id, $database = null)
{
    if ($database === null) {
        $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");
    }

    return 'pg_cancel_' . md5((string) $database) . '_' . (int) $order_id;
}

// Takes the order's cancel lock, waiting up to 10 seconds for a cancellation
// or a restore under way. False when it could not be had. A request that ends
// lets it go as well.
function pg_order_cancel_lock($order_id)
{
    return (int) db_value("SELECT GET_LOCK('" . e(pg_order_cancel_lock_name($order_id)) . "', 10)") === 1;
}

// Lets the order's cancel lock go.
function pg_order_cancel_unlock($order_id)
{
    db_value("SELECT RELEASE_LOCK('" . e(pg_order_cancel_lock_name($order_id)) . "')");
}

// What a cancellation or a restore answers when the order's cancel lock could
// not be had: nothing was written.
function pg_order_cancel_busy_message()
{
    return lang('This order is being cancelled or restored at this moment, so nothing was changed. Wait a moment and try again.');
}

/**
 * The reason of a cancellation in the language held. A typed text stays as
 * typed; a sentence of the software's own comes as a closure that builds it.
 * Only a Closure is run: a typed word may be a function's name.
 *
 * @param mixed $reason string or \Closure
 * @return string at most 500 characters, as orders.cancellation_reason
 */
function pg_order_cancel_reason_text($reason)
{
    if ($reason instanceof \Closure) {
        $reason = $reason();
    }

    return trim(mb_substr((string) $reason, 0, 500));
}

// The cancellation itself, the order's cancel lock held. Only
// process_order_cancellation() calls it.
function process_order_cancellation_locked($order_id, $reason = '', $is_admin = false, $user_id = 0, $attempt_refund = null, $put_stock_back = null, $cancel_subscriptions = null, $money_elsewhere = null, $cancel_booking = null, $ask = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
    $order_id = (int) $order_id;
    if ($order_id <= 0) {
        return array('status' => 'error', 'message' => lang('Order id is missing.'), 'refund_status' => '', 'order_id' => 0);
    }

    // The order, the site log and the payment service keep the panel's words;
    // the buyer's e-mail words the reason again in the buyer's language.
    $mail_reason = $reason;
    $reason = pg_staff_lang(function () use ($mail_reason) {
        return pg_order_cancel_reason_text($mail_reason);
    });

    $order = pg_order_cancel_row($order_id);

    if (!$order) {
        return array('status' => 'not_found', 'message' => lang('Order not found.'), 'refund_status' => '', 'order_id' => $order_id);
    }

    // Already cancelled — idempotent no-op.
    if ($order['status'] === 'cancelled') {
        return array('status' => 'already', 'message' => lang('Order was already cancelled.'), 'refund_status' => '', 'order_id' => $order_id);
    }

    // A basket (incomplete) is not an order: it has no number, payment or
    // stock move, and only the checkout ends it. The customer's own
    // cancel_order.php post and the order screen's cancel handler have no
    // status check of their own; a cancelled basket was mailed to the
    // customer as a cancelled order, announced as order.cancelled and listed
    // among the cancelled orders.
    if (pg_order_status_move($order['status'], 'cancelled') === 'refuse') {
        return array('status' => 'error', 'message' => pg_order_status_move_refusal($order['status'], 'cancelled'), 'refund_status' => '', 'order_id' => $order_id);
    }

    // ── What the customer may cancel (CUSTOMERS ONLY) ────────────────────
    // Staff are never blocked: an operator cancelling from the panel has
    // context the code does not (a customer phoned, the courier returned the
    // parcel). A form record's own delete ends its unpaid fee, and a booking's
    // own cancel its unpaid deposit order, whoever does it. The refusal comes before the refund is tried or anything is written.
    $refund_unread = false;

    if (!$is_admin && !((!empty($ask['fee_record_deleted']) || !empty($ask['booking_cancelled'])) && !empty($ask['unpaid_only']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_order_cancel.php');
        $answer = pg_customer_order_cancel_answer($order_id);

        if (!$answer['can']) {
            return array('status' => ($answer['reason'] === 'shipped') ? 'shipped' : 'closed', 'message' => pg_customer_order_cancel_text($answer), 'refund_status' => '', 'order_id' => $order_id);
        }

        $refund_unread = $answer['unread'];
    }

    // Who gives the payment back; the customer's order page says the same
    // beforehand (pg_order_cancel_leaves_refund()).
    $payment_plan  = pg_order_cancel_settle($order, $refund_unread, $attempt_refund, $money_elsewhere);
    $cancel_driver = $payment_plan['driver'];
    $refund_unread = $payment_plan['unread'];
    $elsewhere     = $payment_plan['elsewhere'];

    // A person who can answer is asked before anything is written.
    if ($payment_plan['asks'] && ($money_elsewhere !== null)) {
        return array('status' => 'money_elsewhere', 'message' => pg_refund_elsewhere_text($elsewhere), 'refund_status' => '', 'order_id' => $order_id, 'elsewhere' => $elsewhere);
    }

    $reason_clean = trim(mb_substr((string) $reason, 0, 500));

    // ── Persist cancellation ────────────────────────────────────────────
    // Only the request that takes the order out of its status goes on. Two
    // cancellations at once (a double submit, the row's Cancel and the bulk
    // one) both passed the check above: both voided the payment, mailed the
    // customer and announced order.cancelled, and the second void's failure
    // overwrote the first one's refund status.
    // One clock read: restore finds the expired gift cards by the day before
    // cancelled_at, so both must come from the same instant (a read on each
    // side of midnight would set the cards one day off).
    $now = time();
    // A return's refund booked at this moment takes back what its lines gave
    // before the status moves, or leaves it to this cancellation.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_waiting.php');
    $unlock_rights = pg_order_rights_lock($order_id);
    db(
        "UPDATE orders SET
            status              = 'cancelled',
            cancelled_at        = '" . $now . "',
            cancelled_by        = '" . (int) $user_id . "',
            cancellation_reason = '" . escape($reason_clean) . "',
            " . pg_order_touch_sql() . "
         WHERE id = '" . e($order_id) . "'
           AND status NOT IN ('cancelled', 'incomplete')" . ((!empty($ask['unpaid_only']) && pg_schema_has('orders', 'paid_at')) ? " AND paid_at = 0" : '')
    );
    if (mysqli_affected_rows(db::$con) < 1) {
        $unlock_rights();

        if (!empty($ask['unpaid_only']) && ((string) db_value("SELECT status FROM orders WHERE id = '" . e($order_id) . "'") !== 'cancelled')) {
            return array('status' => 'paid', 'message' => lang('This order is not awaiting payment.'), 'refund_status' => '', 'order_id' => $order_id);
        }

        return array('status' => 'already', 'message' => lang('Order was already cancelled.'), 'refund_status' => '', 'order_id' => $order_id);
    }

    // A cancelled order gives back what it held on public pages: pieces, a
    // date's or a pre-order's place, an offer's use, and its reviews no
    // longer count. The customer's own cancellation empties the page cache
    // here alone, as the job's does.
    pg_page_cache_mark_dirty();

    // ── Cancel the pending review request ───────────────────────────────
    // Staff may cancel an order after it shipped, while its review request
    // e-mail is still waiting to go out; the review form it links to would
    // tell the customer the order was not bought. Only the request that
    // cancelled the order (the guarded write above) gets here.
    pg_review_request_cancel($order_id);

    // A delivery survey still waiting for the order is not sent either.
    pg_feedback_cancel_record('order', $order_id);

    // Its reviews no longer count: a cancelled order is no purchase
    // (pg_review_purchase_stands_sql()).
    pg_review_refresh_order($order_id);

    // ── Expire gift cards issued by this order ──────────────────────────
    pg_order_cancel_gift_cards($order_id, $order['order_number'], $now);

    // Lines name the order by its number, as the panel and the customer's
    // e-mails do (pg_order_log_number()).
    $order_log_number = pg_order_log_number($order);

    $cancel_line = $is_admin
        ? pg_log_lang(array('string' => 'Order #{var:1} cancelled by admin (user ID {var:2}).', 'vars' => array($order_log_number, (int) $user_id)))
        : pg_log_lang(array('string' => 'Order #{var:1} cancelled by customer (user ID {var:2}).', 'vars' => array($order_log_number, (int) $user_id)));

    if ($reason_clean !== '') {
        $cancel_line = pg_log_lang(array('string' => '{var:1} Reason: {var:2}', 'vars' => array($cancel_line, $reason_clean)));
    }

    log_activity($cancel_line);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    pg_order_freed_return_log($order_id, $order_log_number);

    // What its return paid of it is taken back in the accounting service.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_exchange.php');
    pg_accounting_sync_exchange_changed($order_id);

    // ── Cancel the subscriptions the order started ─────────────────────
    // Before the payment is voided, so a slow payment service there cannot
    // keep the card from being let go. One that could not be cancelled (a
    // renewal charging it at this moment) does not undo the order's cancel:
    // the answer and the log name it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');
    $subscriptions = pg_order_subscriptions_cancel_step($order_id, $order_log_number, $cancel_subscriptions, $is_admin, $user_id);

    // ── Withdraw the order's waiting automatic e-mails ─────────────────
    // A restore starts them again at the times they had.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_state_mails.php');
    pg_order_state_mails_withdraw($order_id, $now);

    // ── Void the affiliate commissions of this order ───────────────────
    // Only the request that cancelled the order (the guarded write above)
    // gets here, so two cancellations at once void them once.
    $cancelled_commissions = pg_order_cancel_commissions($order_id, $user_id);
    $commission_line = pg_order_commission_cancel_line($order_log_number, $cancelled_commissions['voided'], $cancelled_commissions['stopped']);
    if ($commission_line !== '') {
        log_activity($commission_line);
    }

    // ── Take back the order's reward points ────────────────────────────
    // Points already converted to store credit come off the newest points
    // cards, so an order cannot be placed, its points converted and the
    // order cancelled with the credit kept. Once, like the steps above.
    pg_credit_points_order_cancelled($order);

    // ── Take back a referral's reward ──────────────────────────────────
    // The whole reward, once: its row moves from paid to ineligible.
    pg_referral_order_cancelled($order_id);

    // ── Take back the folder access the order's lines granted ──────────
    // Once, like the steps above; a restore grants it again.
    pg_order_folder_access_cancelled($order);

    // ── Take back the membership days the order's lines sold ───────────
    // The same rule; a membership with no end is left alone.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');
    pg_order_membership_take_back($order_id);

    // ── Void the order's event tickets ─────────────────────────────────
    // One conditional UPDATE; a restore makes them valid again.
    pg_event_tickets_order_cancelled($order_id);

    // ── Give the order's event places back ─────────────────────────────
    // Only with tickets on; those waiting for a freed date are mailed.
    pg_order_event_places_cancelled($order_id);
    $unlock_rights();

    // ── Free the order's one-use key code ──────────────────────────────
    // A restore uses it again.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_key_code.php');
    $freed_key_code = pg_order_key_code_move($order_id, 'free', $user_id);
    if ($freed_key_code !== '') {
        log_activity(pg_log_lang(array(
            'string' => 'Order #{var:1}: the one-use key code {var:2} can be used again.',
            'vars'   => array($order_log_number, $freed_key_code))));
    }

    // ── The booking whose deposit the order holds ───────────────────────
    // Cancelled with it when the person said so; with nobody asked it stays
    // and its staff member is told. A restore does not book it again.
    $booking_result = pg_booking_deposit_order_cancelled($order_id, $order_log_number, $cancel_booking, $user_id);

    // ── Put the order's stock back ─────────────────────────────────────
    // Only what the sale took, once: the guarded status write above lets one
    // request through, and the put-back records the units on the line
    // (stock_returned), which a restore takes again. The units that left the
    // shop stay out unless the caller asked for them. A marketplace's own
    // cancel (no user) keeps its source, so the other marketplaces hear of
    // the stock first in their queue.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_stock.php');
    $stock_source = (((string) $order['type'] === 'marketplace') && ((int) $user_id === 0)) ? 'marketplace' : 'cancel';
    $stock_put_back = pg_order_cancel_stock_back($order_id, $put_stock_back, !empty($ask['sent_stock_back']), $stock_source);
    if ($stock_put_back > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'Order #{var:1}: stock put back: {var:2} units.',
            'vars'   => array($order_log_number, $stock_put_back))));
    }

    // ── Automatic refund (opt-in) ───────────────────────────────────────
    // Default OFF. When ECOMMERCE_ORDER_CANCEL_AUTO_REFUND === true and the
    // order's payment has a driver that can cancel (pg_payment_cancel_driver():
    // the gateway's for a card order, the method's own otherwise), the payment
    // is voided through it. Failures here MUST NOT roll back the cancellation —
    // refunds can be retried manually from the gateway dashboard. We just
    // record the outcome on the order row so the operator can audit.
    $refund_status_outcome = '';
    $refund_reference      = '';
    $refund_refusal        = '';
    $refund_columns_exist  = _orders_has_refund_columns();

    $void_lock = '';
    $void_attempt = null;

    if ($payment_plan['action'] === 'void') {
        // The service's refund message (Stripe charge.refunded) can arrive
        // before refund_status is written; payment_callback.php waits for
        // this lock, then reads the order again, so the void counts as known.
        // Every refund of the order takes it: one held elsewhere, or that
        // wrote its amount or its attempt since the order was read, leaves
        // the payment to staff.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
        $void_lock = pg_payment_refund_lock_name((int) $order_id);
        $void_free = false;

        if (!pg_payment_refund_locks_take(array($void_lock), 0)) {
            $void_lock = '';
        } else {
            $refunded_now = pg_schema_has('orders', 'refunded_amount') ? (int) db_value("SELECT COALESCE(refunded_amount, 0) FROM orders WHERE id = '" . $order_id . "'") : 0;
            $payment_plan['attempt'] = pg_refund_attempt_open($order_id);
            // A payment out of a till can be recorded meanwhile as well.
            $payment_plan = pg_order_cancel_paid_back($order, $payment_plan);
            $void_free = ($payment_plan['action'] === 'void') && ($payment_plan['attempt'] === null) && ($refunded_now === (int) $order['refunded_amount']);
        }

        // Written down before the service is asked.
        if ($void_free && pg_refund_attempts_ready()) {
            $void_attempt = pg_refund_attempt_start($order, $cancel_driver, (int) $payment_plan['remaining'], 'cancel', (int) $user_id);
            $void_free = ($void_attempt !== null);
        }

        if (!$void_free && ($payment_plan['action'] === 'void')) {
            $payment_plan['action'] = 'manual';
        }
    }

    if ($payment_plan['action'] === 'void') {
        // The driver is given the orders row as the cancellation left it, so
        // the reason just typed goes to the service as the description.
        $cancelled_order = db_item("SELECT * FROM orders WHERE id = '" . e($order_id) . "' LIMIT 1");
        if (!is_array($cancelled_order)) {
            $cancelled_order = $order;
        }
        $cancelled_order['cancellation_reason'] = $reason_clean;

        // pg_payment_call() never throws: an exception inside the driver comes
        // back as a failure, which the outcome logs as an EXCEPTION line.
        $cancel_answer = pg_payment_call($cancel_driver, 'cancel', array(pg_refund_attempt_order($cancelled_order, $void_attempt), (string) $order['transaction_id']));
        $cancel_outcome = pg_payment_cancel_outcome(
            $order_log_number,
            (string) $order['transaction_id'],
            $cancel_answer,
            pg_payment_log_name($cancel_driver)
        );

        foreach ($cancel_outcome['log'] as $cancel_log_line) {
            log_activity($cancel_log_line);
        }

        if ($cancel_outcome['refund_status'] === 'refunded') {
            pg_refund_elsewhere_log($order_log_number, $elsewhere);
        }

        $refund_status_outcome = $cancel_outcome['refund_status'];
        $refund_reference      = $cancel_outcome['refund_reference'];
        $refund_refusal        = $cancel_outcome['refusal'];

        if (($void_attempt !== null) && !$cancel_answer['success'] && $cancel_answer['unclear']) {
            pg_refund_attempt_unclear($void_attempt, $cancel_answer, $order);
        }
    } elseif ($payment_plan['action'] === 'manual') {
        // No auto-refund — but money did change hands, so flag for the operator.
        // The amounts are named in the currency the order was charged in
        // (pg_order_money()): a market order's figures are not base money.
        $refund_status_outcome = 'manual_required';
        // A bank transfer has no gateway to refund in: the money goes back
        // by another transfer. A booking's deposit was taken at the counter.
        log_activity(pg_log_lang(array(
            'string' => ((string) $order['payment_method'] === 'Offline Payment')
                ? (pg_order_paid_on_arrival($order)
                    ? 'REFUND ACTION REQUIRED — order #{var:1} was cancelled. Payment method: {var:2}. Amount: {var:3}. Give the amount back to the customer.'
                    : 'REFUND ACTION REQUIRED — order #{var:1} was cancelled. Payment method: {var:2}. Amount: {var:3}. Send the amount back to the customer by bank transfer.')
                : 'REFUND ACTION REQUIRED — order #{var:1} was cancelled. Payment method: {var:2}. Amount: {var:3}. Process refund in the gateway dashboard.',
            'vars'   => array($order_log_number, pg_payment_provider_log_method($order), pg_staff_lang(function () use ($order, $payment_plan) {
                return pg_order_money($order, $payment_plan['remaining']);
            })))));
        if ($payment_plan['refunded'] > 0) {
            log_activity(pg_log_lang(array(
                'string' => 'Order #{var:1}: {var:2} of the payment was refunded before the cancellation, so the payment was not voided; only the amount above is still to return.',
                'vars'   => array($order_log_number, pg_staff_lang(function () use ($order, $payment_plan) {
                    return pg_order_money($order, $payment_plan['refunded']);
                })))));
        }
        if (is_array($payment_plan['attempt'] ?? null)) {
            log_activity(pg_log_lang(array(
                'string' => 'Order #{var:1}: its payment was not refunded by itself, because refund attempt {var:2} of {var:3} has no clear answer yet. Settle it on the order\'s screen before the money is given back another way.',
                'vars'   => array($order_log_number, (int) $payment_plan['attempt']['id'], pg_staff_lang(function () use ($order, $payment_plan) {
                    return pg_order_money($order, (int) $payment_plan['attempt']['amount']);
                })))));
        }
        if ($elsewhere['amount'] > 0) {
            log_activity(pg_log_lang(array(
                'string' => 'Order #{var:1}: its payment was not refunded by itself. {var:2}',
                'vars'   => array($order_log_number, pg_staff_lang(function () use ($elsewhere) {
                    return pg_refund_elsewhere_text($elsewhere);
                })))));
        }
        if ($refund_unread) {
            log_activity(pg_log_lang(array(
                'string' => 'Order #{var:1}: its payment was not refunded by itself. The customer cancelled it, and an event, product, booking or form it rests on could not be read, so check whether anything of it was used or begun.',
                'vars'   => array($order_log_number))));
        }
    }

    // Whether the payment is staff's to give back, for the e-mail and the
    // staff notices. Kept before the card money below, which sets the same
    // refund status: afterwards the status cannot tell the two apart.
    $payment_by_hand = ($refund_status_outcome === 'manual_required');

    // What gift cards paid of the order does not go back to them by itself,
    // and orders.total has it taken off already: an order paid by gift card
    // alone raised no flag above. The operator is told what to return to
    // which card. The outcome stays what the payment step reported, for the
    // customer email and the webhook; only an order the payment step left
    // without one is flagged here. What a voided order itself reads:
    // pg_order_void_beside_cards() below.
    $gift_card_owed = pg_order_gift_card_owed($order_id);
    $gift_cards_applied = (array) db_items("SELECT code, gift_card_id, amount, givex FROM applied_gift_cards WHERE order_id = '" . e($order_id) . "' ORDER BY id");
    $gift_card_refund_line = pg_order_gift_card_refund_line($order_log_number, $gift_cards_applied,
        $gift_card_owed, pg_order_card_rate_for((int) $order_id));
    if ($gift_card_refund_line !== '') {
        log_activity($gift_card_refund_line);
    }
    // What the customer paid in the cards' place is no card's.
    $gift_card_rest = max(0, $gift_card_owed - array_sum(array_column($gift_cards_applied, 'amount')));
    if ($gift_card_rest > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'REFUND ACTION REQUIRED — order #{var:1} was cancelled. The customer paid {var:2} for the part the gift cards did not cover. Give it back by hand or as store credit.',
            'vars'   => array($order_log_number, pg_staff_lang(function () use ($order, $gift_card_rest) {
                return pg_order_money($order, $gift_card_rest);
            })))));
    }
    if (($gift_card_refund_line !== '') || ($gift_card_rest > 0)) {
        if ($refund_status_outcome === '') {
            $refund_status_outcome = 'manual_required';
        }
    }

    if ($refund_columns_exist && $refund_status_outcome !== '') {
        $refunded_at_sql = ($refund_status_outcome === 'refunded') ? "'" . time() . "'" : 'NULL';
        db(
            "UPDATE orders SET
                refund_status    = '" . escape($refund_status_outcome) . "',
                refunded_at      = " . $refunded_at_sql . ",
                refund_reference = '" . escape($refund_reference) . "',
                " . pg_order_touch_sql() . "
             WHERE id = '" . e($order_id) . "'"
        );
    }

    // The voided payment is back, what gift cards and store credit paid is
    // not: the order goes on waiting for that part.
    if (($refund_status_outcome === 'refunded') && ($gift_card_owed > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_settled.php');
        pg_order_void_beside_cards($order_id, $payment_plan['remaining'], $refund_reference, $void_attempt);
    }

    // The order says how the void ended before its attempt does: a process
    // that ends in between leaves the attempt open.
    if (($void_attempt !== null) && ($cancel_answer['success'] || !$cancel_answer['unclear'])) {
        pg_refund_attempt_close($void_attempt, $cancel_answer['success'] ? 'done' : 'refused',
            $cancel_answer['success'] ? array('reference' => (string) $refund_reference) : array('message' => pg_refund_attempt_words($cancel_answer)));
    }

    if ($void_lock !== '') {
        pg_payment_refund_locks_release(array($void_lock));
    }

    // A payment given back leaves the till its automatic receipt came into.
    pg_order_auto_receipt_back($order_id);

    // ── Customer email notification ─────────────────────────────────────
    // Defensive: a flaky SMTP server must not block the cancel itself.
    $email_enabled = (!defined('ECOMMERCE_CANCEL_EMAIL_NOTIFICATION')
        || ECOMMERCE_CANCEL_EMAIL_NOTIFICATION !== false) && (($ask['mail'] ?? null) !== false);
    if ($email_enabled && pg_order_cancellation_mails_customer($order)) {
        try {
            _send_order_cancellation_email($order, $mail_reason, $refund_status_outcome, $payment_by_hand);
        } catch (\Throwable $e) {
            log_activity(pg_log_lang(array('string' => 'Cancellation email failed for order #{var:1}: {var:2}', 'vars' => array($order_log_number, $e->getMessage()))));
        } catch (\Exception $e) {
            log_activity(pg_log_lang(array('string' => 'Cancellation email failed for order #{var:1}: {var:2}', 'vars' => array($order_log_number, $e->getMessage()))));
        }
    }

    // Nothing more is sent: an address that got a part of its goods was
    // delivered with its last arrival.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');
    pg_delivery_told_order($order_id);

    // The buyer's statements of withdrawal that waited have their answer.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_staff.php');
    pg_withdrawals_order_cancelled($order_id, $user_id);

    // One place, so every cancellation reports itself: the panel, the customer's
    // own self-service, and the API all arrive here.
    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

    pg_announce('order.cancelled', array(
        'id'            => $order_id,
        'order_number'  => $order['order_number'],
        'reason'        => $reason_clean,
        'refund_status' => $refund_status_outcome
    ), array('listeners' => false));

    return array(
        'status'        => 'success',
        'message'       => lang('Order cancelled.'),
        'refund_status' => $refund_status_outcome,
        // Whether staff have payment money to give back; refund_status also
        // stands for gift card money alone.
        'payment_by_hand' => $payment_by_hand,
        // That money, and what of the payment went back before the cancel.
        'payment_left'  => $payment_by_hand ? (int) $payment_plan['remaining'] : 0,
        'payment_back'  => (int) $payment_plan['refunded'],
        // The payment service's own words for a void it refused.
        'refund_refusal' => $refund_refusal,
        'order_id'      => $order_id,
        'stock_put_back' => $stock_put_back,
        'subscriptions'  => $subscriptions,
        'booking'        => $booking_result,
    );
}

// The money a cancelled order still owes its customer, in minor units:
// 'payment' what its payment took and has not given back (total less
// refunded_amount, never below 0), 'gift_card' the gift card part it still
// owes (pg_order_gift_card_owed(): what the cards gave, and the customer paid
// in their place, less what a return gave back; orders.total has that part taken off already, and it does not go
// back to the cards by itself), 'total' both. The gift card part is read from
// $order['gift_card_owed'] when the caller selected it
// (pg_order_gift_card_owed_sql()), otherwise from the database by the row's
// id; orders.gift_card_discount is what checkout asked of the cards, not what
// they gave, so it is never read here. An order cancelled before its payment
// arrived (Offline Payment, a method whose service left the payment pending or
// a card nobody charged, pg_order_card_uncharged(), paid_at still 0) owes no payment money: nothing was taken. A row without
// paid_at (a schema before the column) cannot tell, so its payment counts as
// arrived. Where the books name receipts (pg_order_cancel_received()) they say
// what came in, marked paid or not: a deposit is owed back in full, and no
// more than it, nothing once it pays another sale
// (pg_order_cancel_nothing_left()). The order screen, the orders list card, the dashboard lane and the
// cancel notices all read it, so they show one figure.
function pg_order_cancel_refund_owed(array $order)
{
    $method = (string) ($order['payment_method'] ?? '');
    $unpaid = array_key_exists('paid_at', $order)
        && ((int) $order['paid_at'] === 0)
        && (($method === 'Offline Payment') || pg_order_payment_may_pend($method, (string) ($order['transaction_id'] ?? '')) || pg_order_card_uncharged($order));

    $came = pg_order_cancel_received($order);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    // What a return paid, and what this order's returns paid others with, is
    // no money a cancellation gives back.
    $came = ($came !== null) ? $came : (($unpaid || pg_order_cancel_nothing_left($order)) ? 0 : pg_order_money_asked($order));
    $payment = max(0, $came - (int) round((float) ($order['refunded_amount'] ?? 0)));
    if (array_key_exists('gift_card_owed', $order)) {
        $gift_card = max(0, (int) round((float) $order['gift_card_owed']));
    } else {
        $gift_card = ((int) ($order['id'] ?? 0) > 0) ? pg_order_gift_card_owed((int) $order['id']) : 0;
    }

    list($payment, $gift_card) = pg_order_money_kept($payment, $gift_card, pg_order_exchanged_away($order));

    return array('payment' => $payment, 'gift_card' => $gift_card, 'total' => $payment + $gift_card);
}

// pg_order_cancel_refund_owed()'s 'total' as a SQL expression over the orders
// row, for a SUM. paid_at (2026.4.4) and refunded_amount are left out when the
// schema has not got them, as the PHP side reads them.
function pg_order_cancel_refund_owed_sql($has_paid_at, $has_refunded_amount)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $total = pg_order_money_asked_sql();
    $payment = $has_refunded_amount ? 'GREATEST(0, CAST(' . $total . ' AS SIGNED) - CAST(COALESCE(orders.refunded_amount, 0) AS SIGNED))' : $total;

    if ($has_paid_at) {
        $payment = "(CASE WHEN ((orders.payment_method = 'Offline Payment') OR " . pg_order_card_uncharged_sql() . ' OR ' . pg_order_payment_may_pend_sql('orders') . ") AND orders.paid_at = 0 THEN 0 ELSE " . $payment . " END)";
    }

    // LEAST() of NULL is NULL: with no receipt in the books the line above holds.
    if ($has_paid_at && $has_refunded_amount && pg_order_cancel_received_ready()) {
        $payment = 'COALESCE(GREATEST(0, ' . pg_order_cancel_came_sql() . ' - CAST(COALESCE(orders.refunded_amount, 0) AS SIGNED)), CASE WHEN ' . pg_order_cancel_nothing_left_sql() . ' = 1 THEN 0 ELSE ' . $payment . ' END)';
    }

    // order_refunds arrived with refunded_amount (2026.1.14).
    $owed = $payment . ' + ' . pg_order_gift_card_owed_sql('orders.id', $has_refunded_amount);

    return pg_order_return_paid_ready() ? 'GREATEST(0, ' . $owed . ' - ' . pg_order_exchanged_away_sql() . ')' : '(' . $owed . ')';
}

// What gift cards really gave an order, in minor units: the sum of its
// applied_gift_cards.amount. pg_order_complete_gift_cards() writes the amount
// on each card it redeemed and deletes the rows of cards that failed, so a
// card that could not be redeemed (spent by another order at the same moment,
// deleted, a Givex error) counts nothing, while orders.gift_card_discount
// keeps what was asked of the cards. $order_id_sql is the SQL expression of
// the order id (a column such as 'orders.id', or a quoted integer). The ERP
// invoice settles this figure alone (erp_invoice_from_order_locked()).
function pg_order_gift_card_redeemed_sql($order_id_sql = 'orders.id')
{
    return '(SELECT COALESCE(SUM(applied_gift_cards.amount), 0) FROM applied_gift_cards WHERE applied_gift_cards.order_id = ' . $order_id_sql . ')';
}

// The note of the record row that keeps what a customer paid afterwards for
// the part the gift cards left short: an order_refunds row of type
// 'gift_card_rest_paid' with no money of its own (amount_cents 0), for nothing
// went back. Minor units of the order's currency. Never translated: it is read
// back by pg_order_gift_card_rest_sql(). Pure.
function pg_order_gift_card_rest_note($amount)
{
    return 'Gift card rest paid: ' . max(0, (int) $amount);
}

// What a customer paid afterwards for the part the gift cards left short, in
// minor units: the sum of the order's record rows. No payment service took
// it, and orders.total does not hold it.
function pg_order_gift_card_rest_sql($order_id_sql = 'orders.id')
{
    return "(SELECT COALESCE(SUM(CAST(SUBSTR(order_refunds.notes, 22) AS SIGNED)), 0) FROM order_refunds WHERE order_refunds.order_id = " . $order_id_sql
        . " AND order_refunds.refund_type = 'gift_card_rest_paid' AND order_refunds.notes LIKE 'Gift card rest paid: %')";
}

// The same of one order; 0 when the query fails.
function pg_order_gift_card_rest($order_id)
{
    return (((int) $order_id > 0) && pg_schema_has('order_refunds', 'refund_type'))
        ? max(0, (int) db_value('SELECT ' . pg_order_gift_card_rest_sql("'" . (int) $order_id . "'"))) : 0;
}

// The gift card part that came in of an order: what the cards gave and what
// the customer paid in their place. pg_order_gift_card_owed_sql() is what of
// it has not gone back, so a reader of both takes this one; what the cards
// alone gave is pg_order_gift_card_redeemed_sql().
function pg_order_gift_card_came_sql($order_id_sql = 'orders.id', $has_order_refunds = true)
{
    $redeemed = pg_order_gift_card_redeemed_sql($order_id_sql);

    return $has_order_refunds ? '(' . $redeemed . ' + ' . pg_order_gift_card_rest_sql($order_id_sql) . ')' : $redeemed;
}

// The gift card part an order still owes back, as one SQL expression in minor
// units: what the cards gave and what the customer paid in their place
// (pg_order_gift_card_came_sql()) less the amount_cents of the order's order_refunds rows of refund_type
// 'return_gift_card' (what a return already gave back of that part), never
// below 0. $has_order_refunds false leaves the terms of order_refunds out (a
// schema before it). pg_order_gift_card_owed() reads it for one order,
// pg_order_gift_card_owed_amount() is the same sum in PHP.
function pg_order_gift_card_owed_sql($order_id_sql = 'orders.id', $has_order_refunds = true)
{
    $redeemed = pg_order_gift_card_redeemed_sql($order_id_sql);

    if (!$has_order_refunds) {
        return 'GREATEST(0, CAST(' . $redeemed . ' AS SIGNED))';
    }

    $returned = "(SELECT COALESCE(SUM(order_refunds.amount_cents), 0) FROM order_refunds WHERE order_refunds.order_id = " . $order_id_sql . " AND order_refunds.refund_type = 'return_gift_card')";

    return 'GREATEST(0, CAST(' . pg_order_gift_card_came_sql($order_id_sql) . ' AS SIGNED) - CAST(' . $returned . ' AS SIGNED))';
}

// pg_order_gift_card_owed_sql() in PHP: what came in of the part less what a
// return gave back of it, in minor units, never below 0.
function pg_order_gift_card_owed_amount($redeemed, $returned)
{
    return max(0, (int) round((float) $redeemed) - (int) round((float) $returned));
}

// The gift card part one order still owes back, in minor units
// (pg_order_gift_card_owed_sql()); 0 when the query fails.
function pg_order_gift_card_owed($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return 0;
    }

    $owed = db_value('SELECT ' . pg_order_gift_card_owed_sql("'" . $order_id . "'", pg_schema_has('order_refunds', 'refund_type')));

    return max(0, (int) $owed);
}

// How an order is named in a site log line: its order number, the one the
// panel and the customer's e-mails show; the row id only for a cart that has
// no number.
function pg_order_log_number(array $order)
{
    $number = trim((string) ($order['order_number'] ?? ''));

    return (($number !== '') && ($number !== '0')) ? $number : (string) (int) ($order['id'] ?? 0);
}

// What the panel tells the operator to do with payment money a cancellation
// did not return: a bank transfer goes back by another transfer, any other
// payment is refunded in its provider's dashboard. $payment_method is
// pg_order_refund_way()'s: '' for money taken at the counter. $provider is the provider's
// name (pg_payment_provider_name()), '' when it is not known; the sentence is
// HTML.
function pg_order_refund_instruction($payment_method, $provider = '')
{
    if ((string) $payment_method === 'Offline Payment') {
        return lang('The payment was NOT refunded automatically. Send the amount back to the customer by bank transfer.');
    }

    // A counter sale names no method, a deposit paid on arrival is given as none.
    if ((string) $payment_method === '') {
        return lang('The payment was NOT refunded automatically. Give the amount back to the customer.');
    }

    return ((string) $provider !== '')
        ? lang(array('string' => 'The payment was NOT refunded automatically. Refund it on the provider\'s own screen ({var:1}).', 'vars' => array(h($provider))))
        : lang('The payment was NOT refunded automatically. Process the refund in your payment provider dashboard.');
}

// Why the payment service gave no money back on a cancellation, in its own
// words ($refusal, process_order_cancellation()'s refund_refusal), HTML; ''
// when it gave no reason. A payment the buyer's bank has taken back is refused
// this way, and must not be refunded once more.
function pg_order_refund_refusal_text($provider, $refusal)
{
    $refusal = trim((string) $refusal);

    if ($refusal === '') {
        return '';
    }

    return lang(array('string' => 'The answer of {var:1}: {var:2}', 'vars' => array(
        h(((string) $provider !== '') ? $provider : lang('the payment service')), h($refusal))));
}

// What the panel says beside a refund still waiting on a cancelled order: a
// payment the buyer took back at their bank has gone back already. '' for a
// bank transfer, which no bank takes back that way. Plain text.
function pg_order_refund_taken_back_text($payment_method)
{
    if (in_array((string) $payment_method, array('', 'Offline Payment'), true)) {
        return '';
    }

    return lang('If the buyer\'s bank has already taken this payment back from you (a chargeback), do not refund it as well: only mark the refund as processed.');
}

// What a bulk cancel on the Orders list tells the operator about money, as
// the per-row Cancel button tells it for one order (cancel_order.php): each
// entry of $cancelled is array('order' => the re-read orders row,
// 'refund_status' and 'payment_by_hand' => process_order_cancellation()'s).
// Returns the order numbers (pg_order_log_number()) whose payment was refunded ('refunded'),
// whose payment must go back by bank transfer ('transfer') or in the payment
// provider's dashboard ('provider'), and that gift cards paid part of
// ('gift_card'), with that part's sum in base minor units ('gift_card_amount',
// pg_order_gift_card_owed_base(): orders charged in different currencies add
// up in the money the cards hold). A counter sale's payment goes back from
// the till, a booking's deposit paid on arrival too ('counter').
function pg_order_bulk_cancel_refunds(array $cancelled)
{
    $groups = array('refunded' => array(), 'transfer' => array(), 'counter' => array(), 'provider' => array(), 'gift_card' => array(), 'gift_card_amount' => 0);

    foreach ($cancelled as $entry) {
        $order  = (array) ($entry['order'] ?? array());
        $status = (string) ($entry['refund_status'] ?? '');
        $owed   = pg_order_cancel_refund_owed($order);
        $number = pg_order_log_number($order);

        if ($status === 'refunded') {
            $groups['refunded'][] = $number;
        } elseif (!empty($entry['payment_by_hand'])) {
            // A counter sale names no method: no payment service holds its money.
            $way = pg_order_refund_way($order);
            $groups[($way === '') ? 'counter' : (($way === 'Offline Payment') ? 'transfer' : 'provider')][] = $number;
        }

        if ($owed['gift_card'] > 0) {
            $groups['gift_card'][] = $number;
            $groups['gift_card_amount'] += pg_order_gift_card_owed_base($order, $owed['gift_card']);
        }
    }

    return $groups;
}

// The gift card part $cents (minor units of the order's currency) a cancelled
// order owes, in base minor units, the money the cards hold: converted at the
// order's rate (pg_order_card_rate(), charged_currency and charged_rate of
// $order), as the site log line names it (pg_order_gift_card_refund_line());
// as it is when the rate is not known. Pure.
function pg_order_gift_card_owed_base(array $order, $cents)
{
    $cents = max(0, (int) round((float) $cents));
    $base  = pg_order_card_to_base($cents, pg_order_card_rate($order), pg_shop_money_step());

    return ($base === null) ? $cents : $base;
}

// The base currency symbol as plain text: the currencies table keeps it as an
// HTML entity (&#8378;), which the Site Log escapes and shows as it is.
function pg_order_log_currency_symbol()
{
    return defined('BASE_CURRENCY_SYMBOL') ? html_entity_decode((string) BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
}

// An amount in minor units as plain money text for a site log line. Staff read
// it, so its figures are the panel's, whatever language the page at hand speaks.
function pg_order_log_money($cents)
{
    return pg_staff_lang(function () use ($cents) {
        return pg_order_base_money_text($cents);
    });
}

// The same in the language at hand, for a mail the customer reads.
function pg_order_base_money_text($cents)
{
    return pg_format_money(((int) round((float) $cents)) / 100, pg_order_log_currency_symbol());
}

// An order status as a log line names it, in the panel language.
function pg_order_log_status($status)
{
    switch ((string) $status) {
        case 'complete':
            return lang('Complete');
        case 'exported':
            return lang('Exported');
        case 'cancelled':
            return lang('Cancelled');
        case 'incomplete':
            return lang('Incomplete');
    }

    return (string) $status;
}

// What cancelling an order does to the money its payment took. The order
// screen's cancel window and process_order_cancellation() both decide by it,
// so the window says what the cancellation then does.
// 'remaining' is the money still on the order (total less what was refunded
// already, never below 0), 'refunded' what was refunded, and 'action' one of:
//  'void'   the payment driver cancels the payment: the auto refund is on, a
//           driver can cancel ($cancel_driver, pg_payment_cancel_driver()),
//           the order has a transaction and nothing was refunded yet;
//  'manual' money is left and the payment arrived, but it is not voided:
//           the operator returns it (REFUND ACTION REQUIRED, manual_required);
//  'none'   nothing is left (refunded in full, a free order), no method took
//           the money, or it never arrived: a bank transfer (Offline Payment)
//           or a payment that may pend (pg_order_payment_may_pend()) with
//           $paid_at 0, or a card nobody charged ($card_uncharged,
//           pg_order_card_uncharged() of the row).
// $transaction is orders.transaction_id; a bool still says only whether there
// is one, and then a card payment cannot be told pending.
// $paid_at is orders.paid_at, null when the schema has not got it; then the
// payment counts as arrived, as pg_order_cancel_refund_owed() reads it, so
// the flag and the owed amount follow one rule.
// A void takes no amount and reverses the whole payment, so a payment partly
// refunded already (the order screen's or a return's refund) is not voided:
// what is left goes to the operator. Amounts are minor units.
// $received is pg_order_cancel_received(): what the books say came in, null
// when they name nothing. It arrived whatever $paid_at says, and it is what is
// on the order; 'part' is there when it does not cover the total. A counter
// sale names no method, so its deposit alone is staff's to give back.
function pg_order_cancel_payment_plan($total_cents, $refunded_cents, $payment_method, $transaction, $cancel_driver, $auto_refund, $paid_at = null, $card_uncharged = false, $received = null)
{
    $part            = ($received !== null) && ((int) $received < (int) $total_cents);
    $total_cents     = (int) (($received !== null) ? $received : $total_cents);
    $refunded_cents  = max(0, (int) $refunded_cents);
    $remaining       = max(0, $total_cents - $refunded_cents);
    $payment_method  = (string) $payment_method;
    $transaction_id  = is_bool($transaction) ? '' : (string) $transaction;
    $has_transaction = is_bool($transaction) ? $transaction : ($transaction_id !== '');
    $unpaid          = ($received === null) && ($paid_at !== null) && ((int) $paid_at === 0)
        && (($payment_method === 'Offline Payment') || pg_order_payment_may_pend($payment_method, $transaction_id) || $card_uncharged);

    if ($remaining <= 0) {
        $action = 'none';
    } elseif ($auto_refund && $has_transaction && (string) $cancel_driver !== '' && $refunded_cents === 0) {
        $action = 'void';
    } elseif (($payment_method !== '' || $part) && !$unpaid) {
        $action = 'manual';
    } else {
        $action = 'none';
    }

    $plan = array('action' => $action, 'remaining' => $remaining, 'refunded' => $refunded_cents);

    if ($part) {
        $plan['part'] = true;
    }

    // The cancel window says why it refunds nothing (pg_order_cancel_effects()).
    if ($card_uncharged && ($received === null) && ($remaining > 0)) {
        $plan['card_uncharged'] = true;
    }

    return $plan;
}

// The orders row a cancellation decides on: its gates, the refund and the
// e-mail. refunded_amount: what the order screen or a return gave back
// already, which the cancellation must not return a second time. paid_at tells
// a bank transfer or pending payment that arrived from one that did not.
// Null when there is no such order.
function pg_order_cancel_row($order_id)
{
    $order = db_item(
        "SELECT id, status, user_id, payment_method, transaction_id, total,
                " . (pg_schema_has('orders', 'refunded_amount') ? 'refunded_amount' : '0 AS refunded_amount') . ",
                " . (pg_schema_has('orders', 'paid_at') ? 'paid_at' : 'NULL AS paid_at') . ",
                billing_first_name, billing_last_name, billing_email_address,
                order_number, order_date,
                " . (pg_schema_has('orders', 'type') ? 'type' : "'' AS type") . ",
                " . (pg_schema_has('orders', 'charged_currency') ? 'charged_currency' : "'' AS charged_currency") . pg_payment_provider_select('') . "
         FROM orders
         WHERE id = '" . (int) $order_id . "'
         LIMIT 1"
    );

    return (is_array($order) && $order) ? $order : null;
}

// Who gives the payment of $order (pg_order_cancel_row()) back once it is
// cancelled: pg_order_cancel_payment_plan() with the site's settings, less
// what a till paid back already (pg_order_cancel_paid_back()), and what turns
// its 'void' into 'manual'. It writes nothing and asks no payment
// service. $unread is pg_customer_order_cancel_answer()'s, false for staff.
// $attempt_refund overrides the site's auto refund when the caller is
// explicit (the order screen's window says that the payment is voided), null
// follows it. $money_elsewhere is process_order_cancellation()'s. Beside the
// plan's own keys the answer has:
//  'driver'    the driver that cancels the payment, '' for none;
//  'unread'    the refund is staff's only because of $unread;
//  'elsewhere' pg_refund_elsewhere(), amount 0 when nothing was looked for;
//  'asks'      the refund is staff's unless somebody confirms that amount;
//  'attempt'   the open refund attempt that keeps the void from being sent.
function pg_order_cancel_settle(array $order, $unread = false, $attempt_refund = null, $money_elsewhere = null)
{
    $auto_refund = ($attempt_refund === null)
        ? (defined('ECOMMERCE_ORDER_CANCEL_AUTO_REFUND') && ECOMMERCE_ORDER_CANCEL_AUTO_REFUND === true)
        : (bool) $attempt_refund;
    $driver = pg_payment_cancel_driver($order);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $plan = pg_order_cancel_plan_kept(pg_order_cancel_payment_plan(
        pg_order_money_asked($order),
        $order['refunded_amount'],
        $order['payment_method'],
        (string) ($order['transaction_id'] ?? ''),
        $driver,
        $auto_refund,
        ($order['paid_at'] === null) ? null : (int) $order['paid_at'],
        pg_order_card_uncharged($order),
        pg_order_cancel_received($order)
    ), pg_order_exchanged_away($order));

    // Money a till paid back already is no part of what goes back now.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');
    $plan = pg_order_cancel_paid_back($order, $plan) + array('driver' => $driver, 'unread' => false, 'elsewhere' => array('amount' => 0), 'asks' => false);

    // A refund nobody knows the end of may have sent this money already, so
    // no void is sent, and whoever gives it back by hand is told of it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    $plan['attempt'] = ($plan['action'] !== 'none') ? pg_refund_attempt_open((int) $order['id']) : null;

    if (($plan['action'] === 'void') && ($plan['attempt'] !== null)) {
        $plan['action'] = 'manual';
    }

    if ($plan['action'] !== 'void') {
        return $plan;
    }

    // A customer's cancel that rests on something deleted since never gives
    // the money back by itself, whoever asked for it: staff look first.
    if ($unread) {
        $plan['action'] = 'manual';
        $plan['unread'] = true;

        return $plan;
    }

    // A void gives the whole payment back. Part of that money can pay another
    // invoice by now (freed from this order's after a return): with nobody to
    // confirm it the payment is left to the operator, as one no service can
    // void.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
    $plan['elsewhere'] = pg_refund_elsewhere((int) $order['id'], $plan['remaining']);

    if (pg_refund_elsewhere_asks($plan['elsewhere'], $money_elsewhere)) {
        $plan['action'] = 'manual';
        $plan['asks'] = true;
    }

    return $plan;
}

// Whether the customer's own cancel of the order would leave payment money
// for staff to give back, for the sentence above the cancel button. $unread
// is pg_customer_order_cancel_answer()'s.
function pg_order_cancel_leaves_refund($order_id, $unread)
{
    $order = pg_order_cancel_row($order_id);

    return ($order !== null) && (pg_order_cancel_settle($order, $unread)['action'] === 'manual');
}

// The site log line that tells the operator what a cancelled order took off
// gift cards: each card with its masked code (the shop's own card also with
// its id, a Givex card marked) and the amount as money text, '' when no card
// paid anything. $order_number names the order (pg_order_log_number());
// $applied_gift_cards are the order's applied_gift_cards rows. A customer's
// own cancellation writes it, so it takes the software language. $owed
// (minor units, pg_order_gift_card_owed()) is what the order still owes the
// cards once a return gave part back: the cards are named for that much, the
// last ones trimmed first; null names what each card paid. The amounts are
// in the order's currency and each is named in base, the money the cards
// hold, at the order's rate ($rate, pg_order_card_rate()).
function pg_order_gift_card_refund_line($order_number, $applied_gift_cards, $owed = null, $rate = 1.0)
{
    $parts = array();
    $total = 0;
    $left = ($owed === null) ? null : max(0, (int) $owed);
    foreach ($applied_gift_cards as $card) {
        $amount = (int) round((float) $card['amount']);
        if ($left !== null) {
            $amount = min($amount, $left);
            $left -= max(0, $amount);
        }
        if ($amount <= 0) {
            continue;
        }
        $in_base = pg_order_card_to_base($amount, $rate, pg_shop_money_step());
        $amount = ($in_base === null) ? $amount : $in_base;
        $total += $amount;
        if (!empty($card['givex'])) {
            $name = protect_givex_gift_card_code((string) $card['code']) . ' (Givex)';
        } else {
            $name = protect_gift_card_code((string) $card['code']) . (!empty($card['gift_card_id']) ? ' (#' . (int) $card['gift_card_id'] . ')' : '');
        }
        $parts[] = $name . ' ' . pg_order_log_money($amount);
    }
    if (!$parts) {
        return '';
    }
    return pg_log_lang(array(
        'string' => 'REFUND ACTION REQUIRED — order #{var:1} was cancelled. Gift cards paid {var:2} of it: {var:3}. Return the amounts to the cards.',
        'vars'   => array((string) $order_number, pg_order_log_money($total), implode(', ', $parts))));
}

// Whether a cancelled order's money went back in full, so Restore refuses it
// (pg_order_restore_cancelled()). Refunded in full is either of:
//  - refund_status 'refunded': the cancellation voided the payment (a void
//    reverses the whole of it), or the operator recorded with "Mark refund as
//    processed" that what the order owed went back (the dialog names the
//    payment money and the gift card part), or it was given as store credit;
//  - nothing is owed any more (pg_order_cancel_refund_owed() 'total' is 0)
//    and something did go back: refunded_amount above 0 (a refund or a
//    return's refund before the cancellation), or a gift card part returned
//    (gift_card_redeemed above gift_card_owed: order_refunds rows of type
//    return_gift_card);
//  - a till paid back all it owed (pg_credit_refund_cancel_owed()).
// An order whose payment never arrived (bank transfer or pending payment
// with paid_at 0) and no gift card part, or a free order, owes nothing yet
// had nothing go back: it is restored, as is one still owing any money.
// $order is the orders row with gift_card_redeemed
// (pg_order_gift_card_came_sql()) and gift_card_owed
// (pg_order_gift_card_owed_sql()); a missing key counts as 0.
function pg_order_refunded_in_full(array $order)
{
    if ((string) ($order['refund_status'] ?? '') === 'refunded') {
        return true;
    }

    $order += array('gift_card_redeemed' => 0, 'gift_card_owed' => 0);
    $owed = pg_order_cancel_refund_owed($order);
    if ($owed['total'] > 0) {
        // What a till paid back raises no refunded_amount.
        $left = pg_credit_refund_cancel_owed($order, $owed);

        return ($left['total'] <= 0) && ($left['sent'] > 0);
    }

    $refunded = (int) round((float) ($order['refunded_amount'] ?? 0));
    $gift_card_returned = (int) round((float) $order['gift_card_redeemed']) - (int) round((float) $order['gift_card_owed']);

    return ($refunded > 0) || ($gift_card_returned > 0);
}

// pg_order_refunded_in_full() for cancelled order $order_id, read from the
// database; false when the order is not there or not cancelled.
function pg_order_restore_refused($order_id)
{
    $order_id = (int) $order_id;
    $columns  = array('id', 'total', 'payment_method', 'transaction_id', 'order_date');

    foreach (array('refund_status', 'refunded_amount', 'paid_at', 'type') as $column) {
        if (pg_schema_has('orders', $column)) {
            $columns[] = $column;
        }
    }

    $has_order_refunds = pg_schema_has('order_refunds', 'refund_type');
    $row = db_item(
        "SELECT " . implode(', ', $columns) . ",
            " . pg_order_gift_card_came_sql("'" . $order_id . "'", $has_order_refunds) . " AS gift_card_redeemed,
            " . pg_order_gift_card_owed_sql("'" . $order_id . "'", $has_order_refunds) . " AS gift_card_owed
         FROM orders
         WHERE id = '" . $order_id . "' AND status = 'cancelled'
         LIMIT 1");

    if (is_array($row) && pg_order_refunded_in_full($row)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if (pg_order_return_paid_spent($order_id)) {
        return true;
    }

    // Paid back from the ERP's card of the order, which writes nothing on it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_erp.php');

    return is_array($row) && pg_order_restore_erp_paid_back($order_id);
}

// Why pg_order_restore_refused() refuses order $order_id, plain text.
function pg_order_restore_refused_text($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    return pg_order_return_paid_spent($order_id)
        ? lang('The return that paid this order was refunded or exchanged again, so this order cannot be restored.')
        : pg_order_restore_refunded_message();
}

// Why an order whose refund attempt has no clear answer is not restored.
function pg_order_restore_unclear_message()
{
    return lang('A refund of this order got no clear answer yet, so the order cannot be restored. Settle that refund attempt first.');
}

// What Restore answers on a cancelled order refunded in full, on the order
// screen, in the API and in the Workspace.
function pg_order_restore_refunded_message()
{
    return lang('The payment of this order was refunded in full, so it cannot be restored. Open a new order to sell it again.');
}

// Taking a cancelled order back to $status ('complete' or 'exported'): the
// cancellation's bookkeeping (cancelled_at, cancelled_by, the reason) is
// cleared, a refund flag that did not end in a refund is dropped, and the gift
// cards the cancellation expired get their date back. The order screen's
// Restore and the external API's status change both come here; a plain status
// write kept the cancellation line and the refund banner on a completed order
// and left its gift cards expired. Only a cancelled order moves: the status
// UPDATE carries status = 'cancelled', so of two restores at once one does the
// work. Returns false when the order was not cancelled (or is not there), or
// when its money went back in full (pg_order_restore_refused()): then
// $refusal is 'refunded' and nothing is written, and the caller answers with
// pg_order_restore_refunded_message(). Runs under the order's cancel lock, so
// a cancellation under way ends first; when the lock cannot be had $refusal is
// 'busy', nothing is written, and the caller answers with
// pg_order_cancel_busy_message(). The caller records the audit row and
// announces the status change. $found is what the restore met, for
// pg_order_restore_sentences(): the event places and the pre-order limit as
// they stood before it, and what the stock gave.
function pg_order_restore_cancelled($order_id, $status = 'complete', &$refusal = null, &$found = null)
{
    $order_id = (int) $order_id;
    $refusal  = '';
    $found    = array();
    $locked   = pg_order_cancel_lock($order_id);
    $decision = pg_order_restore_decision($locked, $locked ? db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'") : null);

    if ($decision === 'busy') {
        $refusal = 'busy';
        return false;
    }

    try {
        return ($decision === 'restore') && pg_order_restore_cancelled_locked($order_id, $status, $refusal, $found);
    } finally {
        pg_order_cancel_unlock($order_id);
    }
}

// What a restore does, by the order's status as read under the cancel lock:
// 'busy' without the lock (no status is trusted then), 'restore' for a
// cancelled order, 'refuse' for any other. Pure.
function pg_order_restore_decision($locked, $status)
{
    if (!$locked) {
        return 'busy';
    }

    return ((string) $status === 'cancelled') ? 'restore' : 'refuse';
}

// The restore itself, the order's cancel lock held. Only
// pg_order_restore_cancelled() calls it.
function pg_order_restore_cancelled_locked($order_id, $status = 'complete', &$refusal = null, &$found = null)
{
    $order_id = (int) $order_id;
    $status   = ($status === 'exported') ? 'exported' : 'complete';
    $refusal  = '';

    // While nobody knows whether a refund of it went out, neither side can be
    // written.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    if (pg_refund_attempt_open($order_id) !== null) {
        $refusal = 'refund_unclear';
        return false;
    }

    // A cancelled order whose money went back in full is not completed
    // again: the stock, tickets, access and commissions would come back while
    // the payment stays refunded. A new order sells it again.
    if (pg_order_restore_refused($order_id)) {
        $refusal = 'refunded';
        return false;
    }

    // Read before the bookkeeping is cleared: the gift cards step needs the
    // order number and the time of the cancellation.
    $has_cancel_columns = pg_schema_has('orders', 'cancelled_at');
    $cancelled_order = db_item(
        "SELECT id, user_id, order_number" . ($has_cancel_columns ? ', cancelled_at' : '') . "
         FROM orders
         WHERE id = '" . $order_id . "' AND status = 'cancelled'
         LIMIT 1");
    if (!is_array($cancelled_order)) {
        return false;
    }

    // Read before the order's own units and places count as sold again.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_said.php');
    $found = pg_order_restore_preview($order_id);
    $preorder_over = $found['preorder_over'];

    // One statement, guarded by the status: a cancel landing between a status
    // write and a later clearing lost its date, reason and refund flag.
    db(pg_order_restore_sql($order_id, $status, $has_cancel_columns, _orders_has_refund_columns()));
    if (mysqli_affected_rows(db::$con) < 1) {
        return false;
    }

    // A contact deleted while the order was cancelled: the sale has a buyer
    // again, for its invoice and for what is given back below.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_contact_gone.php');
    pg_order_contact_there($order_id);

    pg_order_restore_gift_cards($order_id, (string) $cancelled_order['order_number'], $cancelled_order['cancelled_at'] ?? 0);

    // An invoice returned in full is no invoice of a sale that stands.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_erp.php');
    pg_order_restore_erp_free($order_id);

    // And sent there again.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_exchange.php');
    pg_accounting_sync_exchange_changed($order_id);

    $restored_commissions = pg_order_restore_commissions($order_id);
    $commission_line = pg_order_commission_restore_line(pg_order_log_number($cancelled_order), $restored_commissions['restored'], $restored_commissions['started']);
    if ($commission_line !== '') {
        log_activity($commission_line);
    }

    // The reward points the cancellation took, as it recorded them.
    pg_credit_points_order_restored($cancelled_order);

    // A referral's reward the cancellation took back.
    pg_referral_order_restored($order_id);

    // Its reviews count again.
    pg_review_refresh_order($order_id);

    // The folder access the cancellation took back, and the membership days.
    // One made before the update took neither: given again, a month bought
    // once lasted two.
    if (empty($found['before']['old'])) {
        pg_order_folder_access_restored($cancelled_order);

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');
        pg_order_membership_give_again($order_id);
    }

    // What still waits for the payment opens if the order is paid.
    pg_order_paid_access_open($order_id);

    // The event tickets the cancellation voided; the units whose ticket
    // comes back are the ones whose places are taken again.
    $void_before = pg_order_event_tickets_void_units($order_id);
    pg_event_tickets_order_restored($order_id);
    $tickets_back = pg_order_event_tickets_restored_units($void_before, pg_order_event_tickets_void_units($order_id));

    // The event places the cancellation gave back are taken again.
    pg_order_event_places_restored($order_id, $tickets_back);

    // The one-use key code the cancellation freed, unless another order used
    // it meanwhile (pg_order_key_code_elsewhere_text()).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_key_code.php');
    $taken_key_code = pg_order_key_code_move($order_id, 'take', defined('USER_ID') ? (int) USER_ID : 0);
    if ($taken_key_code !== '') {
        log_activity(pg_log_lang(array(
            'string' => 'Order #{var:1}: the one-use key code {var:2} is used up again.',
            'vars'   => array(pg_order_log_number($cancelled_order), $taken_key_code))));
    }

    // The stock the cancellation put back is taken again, as far as the
    // stock holds (pg_order_stock_take_again(): never more than went back).
    $stock_again = pg_order_stock_take_again($order_id, 'panel');
    $found['stock'] = $stock_again['products'];
    $stock_line = pg_order_restore_stock_line(pg_order_log_number($cancelled_order), $stock_again['taken'], $stock_again['short'], $stock_again['closed']);
    if ($stock_line !== '') {
        log_activity($stock_line);
    }

    // An address that waits for a part of its goods again is not delivered.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');
    pg_delivery_told_restored($order_id);

    // The buyer's statements of withdrawal the cancellation answered wait
    // for an answer again.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_staff.php');
    pg_withdrawals_order_restored($order_id, $cancelled_order['cancelled_at'] ?? 0);

    // The automatic e-mails the cancellation withdrew start again, and the
    // customer it wrote to hears that the order stands.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_state_mails.php');
    pg_order_state_mails_restored($order_id, $cancelled_order['cancelled_at'] ?? 0, $found);

    log_activity(pg_log_lang(array('string' => 'Restored cancelled order #{var:1} to {var:2}.', 'vars' => array(pg_order_log_number($cancelled_order), pg_order_log_status($status)))));

    if ($preorder_over !== '') {
        log_activity(pg_log_lang(array('string' => 'Order #{var:1}: restored over the pre-order limit: {var:2}.', 'vars' => array(pg_order_log_number($cancelled_order), $preorder_over))));
    }

    return true;
}

// The UPDATE that takes cancelled order $order_id back to $status ('complete'
// or 'exported', anything else is complete) and clears the cancellation's
// bookkeeping (cancelled_at, cancelled_by, the reason; the 2026.1.26 columns,
// $has_cancel_columns) and a refund flag that did not end in a refund (the
// 2026.1.27 columns, $has_refund_columns), in one statement that lands only
// while the order is cancelled, with its change stamp. Pure.
function pg_order_restore_sql($order_id, $status, $has_cancel_columns, $has_refund_columns)
{
    $status = ($status === 'exported') ? 'exported' : 'complete';
    $set = array("status = '" . $status . "'");

    if ($has_cancel_columns) {
        $set[] = 'cancelled_at = NULL';
        $set[] = 'cancelled_by = 0';
        $set[] = "cancellation_reason = ''";
    }

    // A refund that went through stays on the record. refunded_at and
    // refund_reference are set before refund_status, which they read.
    if ($has_refund_columns) {
        $set[] = "refunded_at = IF(refund_status = 'refunded', refunded_at, NULL)";
        $set[] = "refund_reference = IF(refund_status = 'refunded', refund_reference, '')";
        $set[] = "refund_status = IF(refund_status = 'refunded', refund_status, '')";
    }

    return "UPDATE orders SET " . implode(', ', $set) . ", " . pg_order_touch_sql() . " WHERE id = '" . (int) $order_id . "' AND status = 'cancelled'";
}

// Cancelling an order voids the affiliate commissions it earned: a pending or
// payable commission becomes ineligible, keeping the status it had in
// commissions.status_before_cancel, and each enabled recurring commission
// profile of the order is stopped with disabled_by_cancel = 1, so the
// periodic job writes no more commissions for it. A paid commission stays as
// it is (the Commissions screen marks it for clawback). The two columns come
// with the 2026.11.0 upgrade; before it runs, nothing is changed, since a
// void that could not be restored would lose the status. Returns how many
// commissions were voided and how many profiles were stopped.
function pg_order_cancel_commissions($order_id, $user_id = 0)
{
    $order_id = (int) $order_id;
    $result   = array('voided' => 0, 'stopped' => 0);

    if ($order_id <= 0) {
        return $result;
    }

    if (pg_schema_has('commissions', 'status_before_cancel')) {
        db("UPDATE commissions SET
                status_before_cancel    = status,
                status                  = 'ineligible',
                last_modified_user_id   = '" . (int) $user_id . "',
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE order_id = '" . $order_id . "'
              AND status IN ('pending', 'payable')");
        $result['voided'] = max(0, (int) mysqli_affected_rows(db::$con));
    }

    if (pg_schema_has('recurring_commission_profiles', 'disabled_by_cancel')) {
        db("UPDATE recurring_commission_profiles SET
                enabled                 = 0,
                disabled_by_cancel      = 1,
                last_modified_user_id   = '" . (int) $user_id . "',
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE order_id = '" . $order_id . "'
              AND enabled = 1");
        $result['stopped'] = max(0, (int) mysqli_affected_rows(db::$con));
    }

    return $result;
}

// Restoring a cancelled order gives back what pg_order_cancel_commissions()
// took: a commission still ineligible with its marker set gets the status it
// had, a profile still disabled with its marker set is enabled again. A hand
// edit clears the marker (edit_commission.php,
// edit_recurring_commission_profile.php), so a restore never undoes the
// operator's later choice, and a commission made ineligible by hand before
// the cancellation has no marker and stays. Returns how many commissions and
// profiles were put back.
function pg_order_restore_commissions($order_id)
{
    $order_id = (int) $order_id;
    $result   = array('restored' => 0, 'started' => 0);

    if ($order_id <= 0) {
        return $result;
    }

    if (pg_schema_has('commissions', 'status_before_cancel')) {
        db("UPDATE commissions SET
                status                  = status_before_cancel,
                status_before_cancel    = '',
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE order_id = '" . $order_id . "'
              AND status = 'ineligible'
              AND status_before_cancel IN ('pending', 'payable')");
        $result['restored'] = max(0, (int) mysqli_affected_rows(db::$con));
    }

    if (pg_schema_has('recurring_commission_profiles', 'disabled_by_cancel')) {
        db("UPDATE recurring_commission_profiles SET
                enabled                 = 1,
                disabled_by_cancel      = 0,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE order_id = '" . $order_id . "'
              AND enabled = 0
              AND disabled_by_cancel = 1");
        $result['started'] = max(0, (int) mysqli_affected_rows(db::$con));
    }

    return $result;
}

// The affiliate code an order is submitted with: the visitor's own code
// (session or cookie, get_affiliate_code()), else the one the cart stored on
// the order when an affiliate code was typed as an offer code. Without visitor
// tracking that code lives on the order only, and the off-site payment
// completion credits it from there; the on-site submit must not overwrite it
// with an empty value. Pure.
function pg_order_submit_affiliate_code($visitor_code, $order_code)
{
    $visitor_code = trim((string) $visitor_code);

    if ($visitor_code !== '') {
        return $visitor_code;
    }

    return trim((string) $order_code);
}

// The site log line of a cancellation's commissions, '' when it changed none.
function pg_order_commission_cancel_line($order_log_number, $voided, $stopped)
{
    $voided  = max(0, (int) $voided);
    $stopped = max(0, (int) $stopped);

    if ($voided === 0 && $stopped === 0) {
        return '';
    }

    return pg_log_lang(array(
        'string' => 'Order #{var:1} cancelled: {var:2} affiliate commission(s) set to Ineligible, {var:3} recurring commission profile(s) stopped.',
        'vars'   => array((string) $order_log_number, $voided, $stopped)));
}

// The site log line of a restore's commissions, '' when it changed none.
function pg_order_commission_restore_line($order_log_number, $restored, $started)
{
    $restored = max(0, (int) $restored);
    $started  = max(0, (int) $started);

    if ($restored === 0 && $started === 0) {
        return '';
    }

    return pg_log_lang(array(
        'string' => 'Order #{var:1} restored: {var:2} affiliate commission(s) got their status back, {var:3} recurring commission profile(s) enabled again.',
        'vars'   => array((string) $order_log_number, $restored, $started)));
}

// Restoring a cancelled order: the gift cards it issued that the cancellation
// expired get back the date each had, which the cancellation wrote into the
// card's note. Only a card whose expiration is still the day before the
// cancellation is touched: one that had expired on its own, or whose date was
// changed since, stays as it is. Setting every past date to "no expiration"
// used to make expired and dated cards spendable for good. Returns how many
// cards got their date back.
function pg_order_restore_gift_cards($order_id, $order_number, $cancelled_at)
{
    $cancelled_at = (int) $cancelled_at;
    if ($cancelled_at <= 0) {
        return 0;
    }

    $expired_on = date('Y-m-d', strtotime('-1 day', $cancelled_at));
    $restored   = 0;
    $gift_card_campaigns = pg_schema_has('gift_cards', 'email_campaign_id');

    $expired_gift_cards = db_items(
        "SELECT id, notes
         FROM gift_cards
         WHERE order_id = '" . e($order_id) . "'
           AND expiration_date = '" . e($expired_on) . "'"
    );

    // A card whose line was refunded stays stopped.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');
    $refunded_gift_cards = $expired_gift_cards ? pg_order_refund_cards_stopped_ids($order_id) : array();

    foreach ((array) $expired_gift_cards as $expired_gift_card) {
        if (in_array((int) $expired_gift_card['id'], $refunded_gift_cards, true)) {
            continue;
        }
        $expiration_before = pg_gift_card_expiration_before_cancel($expired_gift_card['notes'], $order_number);
        if ($expiration_before === null) {
            continue;
        }
        db(
            "UPDATE gift_cards
             SET expiration_date = '" . e($expiration_before) . "'
             WHERE id = '" . (int) $expired_gift_card['id'] . "'"
        );
        if ($gift_card_campaigns) {
            db(pg_gift_card_campaign_resume_sql($expired_gift_card['id']));
        }
        $restored++;
    }

    return $restored;
}

// Expires the gift cards an order sold, as its cancellation at $now does.
// Folded in from the removed legacy cancel_order(). A cancelled order
// must not leave spendable gift cards behind, so we push their
// expiration to yesterday (immediately invalid) and leave an audit note.
// The note names the order and the date the card had, which is what a
// restore of the order puts back (pg_gift_card_expiration_before_cancel()).
// It is written in the software language, as the site log is: a
// customer's own cancel on the site would otherwise write it in the
// visitor's language, which a restore from the panel does not read.
// Rows that already expired earlier are left untouched.
function pg_order_cancel_gift_cards($order_id, $order_number, $now)
{
    $yesterday = date('Y-m-d', strtotime('-1 day', $now));
    $gift_card_campaigns = pg_schema_has('gift_cards', 'email_campaign_id');
    $expiring_gift_cards = db_items(
        "SELECT id, expiration_date
         FROM gift_cards
         WHERE order_id = '" . e($order_id) . "'
           AND (expiration_date = '0000-00-00' OR expiration_date > '" . $yesterday . "')"
    );
    foreach ((array) $expiring_gift_cards as $expiring_gift_card) {
        if ($expiring_gift_card['expiration_date'] === '0000-00-00') {
            $cancel_note = pg_log_lang(array(
                'string' => 'This gift card was automatically expired because order #{var:1} was cancelled. It had no expiration date.',
                'vars'   => array($order_number)));
        } else {
            $cancel_note = pg_log_lang(array(
                'string' => 'This gift card was automatically expired because order #{var:1} was cancelled. Its expiration date was {var:2}.',
                'vars'   => array($order_number, $expiring_gift_card['expiration_date'])));
        }
        db(
            "UPDATE gift_cards
             SET
                expiration_date = '" . $yesterday . "',
                notes = CONCAT(IF(notes IS NULL OR notes = '', '', CONCAT(notes, '\n')), '" . e($cancel_note) . "')
             WHERE id = '" . (int) $expiring_gift_card['id'] . "'"
        );
        // Its e-mail must not go out on the delivery date either.
        if ($gift_card_campaigns) {
            db(pg_gift_card_campaign_stop_sql($expiring_gift_card['id']));
        }
    }
}

// The statement that stops the e-mail of a gift card whose order is cancelled
// (process_order_cancellation()): its 'gift_card_ordered' campaign, linked by
// gift_cards.email_campaign_id, goes from 'ready' to 'paused'. A campaign that
// went out ('complete'), or one already paused or cancelled, is not touched.
// A card issued before the link column has 0 and matches no campaign.
function pg_gift_card_campaign_stop_sql($gift_card_id)
{
    return pg_gift_card_campaign_status_sql($gift_card_id, 'ready', 'paused');
}

// The statement that starts a restored order's gift card e-mail again
// (pg_order_restore_gift_cards()): the paused campaign is 'ready' once more,
// with its start time kept, so a delivery date that passed while the order
// was cancelled sends it at the next job run.
function pg_gift_card_campaign_resume_sql($gift_card_id)
{
    return pg_gift_card_campaign_status_sql($gift_card_id, 'paused', 'ready');
}

function pg_gift_card_campaign_status_sql($gift_card_id, $from_status, $to_status)
{
    return
        "UPDATE email_campaigns
         INNER JOIN gift_cards ON gift_cards.email_campaign_id = email_campaigns.id
         SET
            email_campaigns.status = '" . e($to_status) . "',
            email_campaigns.last_modified_timestamp = UNIX_TIMESTAMP()
         WHERE
            gift_cards.id = '" . (int) $gift_card_id . "'
            AND gift_cards.email_campaign_id <> 0
            AND email_campaigns.action = 'gift_card_ordered'
            AND email_campaigns.status = '" . e($from_status) . "'";
}

// The statement that cancels the e-mail of a gift card being deleted (Edit
// Gift Card, the API): its 'gift_card_ordered' campaign, ready for its
// delivery date or paused by its order's cancel, becomes 'cancelled'. Run
// before the row goes, while the card still names the campaign; left alone,
// the e-mail sent a code checkout no longer finds. A sent campaign stays
// complete.
function pg_gift_card_campaign_cancel_sql($gift_card_id)
{
    return
        "UPDATE email_campaigns
         INNER JOIN gift_cards ON gift_cards.email_campaign_id = email_campaigns.id
         SET
            email_campaigns.status = 'cancelled',
            email_campaigns.last_modified_timestamp = UNIX_TIMESTAMP()
         WHERE
            gift_cards.id = '" . (int) $gift_card_id . "'
            AND gift_cards.email_campaign_id <> 0
            AND email_campaigns.action = 'gift_card_ordered'
            AND email_campaigns.status IN ('ready', 'paused')";
}

// The note templates a cancellation writes on the gift cards it expires
// (process_order_cancellation()), as pairs of 'dated' ({var:1} the order
// number, {var:2} the old date) and 'none' ({var:1} the order number): the
// English source and its wording in the current language, in Turkish and in
// the software language (pg_gift_card_cancel_note_languages()), so a note
// written under another panel language is still recognised.
function pg_gift_card_cancel_note_templates()
{
    $dated = 'This gift card was automatically expired because order #{var:1} was cancelled. Its expiration date was {var:2}.';
    $none  = 'This gift card was automatically expired because order #{var:1} was cancelled. It had no expiration date.';

    $templates = array(array('dated' => $dated, 'none' => $none));

    $software = (defined('ENFORCEMENT_SOFTWARE_LANGUAGE') && ENFORCEMENT_SOFTWARE_LANGUAGE)
        ? ENFORCEMENT_SOFTWARE_LANGUAGE
        : ((defined('SOFTWARE_LANGUAGE') && SOFTWARE_LANGUAGE) ? SOFTWARE_LANGUAGE : 'en');

    foreach (pg_gift_card_cancel_note_languages((string) lang(array('info' => true)), (string) $software) as $language) {
        $dated_translated = lang(array('string' => 'This gift card was automatically expired because order #{var:1} was cancelled. Its expiration date was {var:2}.', 'language' => $language, 'if_known' => true));
        $none_translated  = lang(array('string' => 'This gift card was automatically expired because order #{var:1} was cancelled. It had no expiration date.', 'language' => $language, 'if_known' => true));
        if (is_string($dated_translated) && is_string($none_translated)) {
            $templates[] = array('dated' => $dated_translated, 'none' => $none_translated);
        }
    }

    return $templates;
}

// The languages besides the English source a cancellation's gift card note
// may be written in: the current one ($current), Turkish, and the software
// language ($software) the note is written in now (pg_log_lang()); a note
// written before was in the canceller's language. Pure.
function pg_gift_card_cancel_note_languages($current, $software)
{
    $languages = array();

    foreach (array((string) $current, 'tr', (string) $software) as $language) {
        if (($language !== '') && ($language !== 'en') && !in_array($language, $languages, true)) {
            $languages[] = $language;
        }
    }

    return $languages;
}

// The expiration date a gift card had before the cancellation of order
// $order_number expired it, read from the note line that cancellation added:
// 'Y-m-d', '0000-00-00' when the card had none, null when there is no such
// line or its date is not a real one. A line counts only when it is, after
// trimming, one of the cancellation templates filled with the order number
// (and, for the dated one, the ISO date in the line); any other line, an
// operator's line naming the order included, is skipped. Notes are free
// text, so matching the order number alone let such a line set the date or
// make the card non-expiring. The last matching line wins: an order
// cancelled, restored and cancelled again. $templates defaults to
// pg_gift_card_cancel_note_templates().
function pg_gift_card_expiration_before_cancel($notes, $order_number, $templates = null)
{
    $order_number = trim((string) $order_number);
    if ($order_number === '') {
        return null;
    }

    if ($templates === null) {
        $templates = pg_gift_card_cancel_note_templates();
    }

    $lines = preg_split('/\r\n|\r|\n/', (string) $notes);

    for ($i = count($lines) - 1; $i >= 0; $i--) {
        $line = trim($lines[$i]);
        if ($line === '' || strpos($line, '#' . $order_number) === false) {
            continue;
        }

        preg_match_all('/(?<![0-9])([0-9]{4})-([0-9]{2})-([0-9]{2})(?![0-9])/', $line, $dates, PREG_SET_ORDER);

        foreach ((array) $templates as $template) {
            if (isset($template['none'])
                && $line === trim(str_replace('{var:1}', $order_number, (string) $template['none']))) {
                return '0000-00-00';
            }

            if (!isset($template['dated'])) {
                continue;
            }

            foreach ($dates as $date) {
                $filled = str_replace(array('{var:1}', '{var:2}'), array($order_number, $date[0]), (string) $template['dated']);
                if ($line === trim($filled)) {
                    return checkdate((int) $date[2], (int) $date[3], (int) $date[1]) ? $date[0] : null;
                }
            }
        }
    }

    return null;
}

/**
 * The query of the unpaid bank transfer sweep (job.php): complete Offline
 * Payment orders not paid, placed before the threshold, without an ERP
 * invoice and, with the column, not put on the customer's account; the
 * oldest first. A shipped order (a parcel with a number, a bought label's
 * too, or a line marked shipped without one) is
 * left out here, not after the batch is read: the sweep never cancels one,
 * so fifty of them at the front of the list kept every later order from
 * being cancelled. A cash-on-delivery order (pg_order_is_cod_sql()) is left
 * out here too: no transfer is coming for it, and one not yet shipped waits
 * on the shop, not on the customer.
 * An order the store restored counts its days from the restore (the audit
 * row every restore writes), or the next run would cancel it again at once.
 * The deposit of a booking that still stands is paid on arrival, so its
 * order is left out until the booking is cancelled or missed.
 * An order a ticket of which was used at the door is left out as a shipped
 * one is: what it sold was given.
 * An order with nothing to pay (total 0) expects no transfer either.
 * An order placed before the store's limit (pg_transfer_cancel_limit()) is
 * left out: its paid_at 0 means not known, not unpaid. Pure.
 *
 * @param int  $cancel_before unix time; orders placed before it
 * @param bool $on_account    orders.erp_on_account exists
 * @param int  $limit         orders a run reads, at least 1
 * @param bool $cod_event_on  pg_cod_event_on()
 * @param array $facts        'restores' => the audit trail can be read;
 *                            'bookings' => bookings point at their deposit
 *                            order (pg_booking_deposit_ready());
 *                            'tickets' => event_tickets exists;
 *                            'checkins' => event_ticket_checkins exists, the
 *                            entries of a series ticket;
 *                            'order_id' => ask about this order alone;
 *                            'outside' => orders.erp_invoiced_outside
 *                            exists: an order invoiced outside Pinegrap is
 *                            left out as one invoiced here is;
 *                            'limit' => orders placed before it are left
 *                            out, 0 (not known) leaves out every order
 * @return string
 */
function pg_offline_payment_cancel_sql($cancel_before, $on_account, $limit, $cod_event_on = false, $facts = array())
{
    return "SELECT orders.id, orders.order_number, orders.order_date
        FROM orders
        WHERE
            (orders.payment_method = 'Offline Payment')
            AND (orders.paid_at = 0)
            AND (orders.total > 0)
            AND (orders.status = 'complete')
            AND (orders.order_date < '" . (int) $cancel_before . "')
            AND (COALESCE(orders.erp_invoice_id, 0) = 0)
            " . (!empty($facts['outside']) ? 'AND (orders.erp_invoiced_outside = 0)' : '') . "
            " . ($on_account ? 'AND (orders.erp_on_account = 0)' : '') . "
            " . ($cod_event_on ? 'AND NOT ' . pg_order_is_cod_sql(true, $on_account) : '') . "
            AND NOT EXISTS (SELECT 1 FROM shipping_tracking_numbers WHERE (shipping_tracking_numbers.order_id = orders.id) AND (TRIM(shipping_tracking_numbers.number) != ''))
            AND NOT EXISTS (SELECT 1 FROM order_items WHERE (order_items.order_id = orders.id) AND (order_items.shipped_quantity > 0))
            " . (!empty($facts['restores']) ? "AND NOT EXISTS (SELECT 1 FROM audit_log WHERE (audit_log.entity_type = 'order') AND (audit_log.entity_id = orders.id) AND (audit_log.action = 'restore') AND (audit_log.created_at >= '" . (int) $cancel_before . "'))" : '') . "
            " . (!empty($facts['bookings']) ? "AND NOT EXISTS (SELECT 1 FROM bookings WHERE (bookings.order_id = orders.id) AND (bookings.status NOT IN ('cancelled', 'no_show')))" : '') . "
            " . (!empty($facts['tickets']) ? "AND NOT EXISTS (SELECT 1 FROM event_tickets WHERE (event_tickets.order_id = orders.id) AND ((event_tickets.state = 'used') OR (event_tickets.used_at > 0)"
                . (!empty($facts['checkins']) ? ' OR EXISTS (SELECT 1 FROM event_ticket_checkins WHERE event_ticket_checkins.ticket_id = event_tickets.id)' : '') . '))' : '') . "
            " . (!empty($facts['order_id']) ? "AND (orders.id = '" . (int) $facts['order_id'] . "')" : '') . "
            " . (isset($facts['limit']) ? (((int) $facts['limit'] > 0) ? "AND (orders.order_date >= '" . (int) $facts['limit'] . "')" : 'AND (1 = 0)') : '') . "
        ORDER BY orders.order_date ASC, orders.id ASC
        LIMIT " . max(1, (int) $limit);
}

/**
 * Probe orders.refund_status — true only after the 2026.1.27 upgrade has run.
 */
function _orders_has_refund_columns()
{
    return pg_schema_has('orders', 'refund_status');
}

/**
 * Whether a cancelled order's customer is mailed by this shop.
 *
 * Not for an order a marketplace sold (orders.type 'marketplace'): the
 * marketplace tells its own buyer, as it does for the receipt, and the address
 * on the order is the marketplace's relay for that buyer. A Trendyol package
 * that is split cancels the old order here although nothing was cancelled for
 * the buyer, who would be told the whole order was.
 *
 * @param array $order a row with at least `type`
 * @return bool
 */
function pg_order_cancellation_mails_customer($order)
{
    return !(isset($order['type']) && $order['type'] === 'marketplace');
}

/**
 * Whether the site sends cancellation e-mails at all: the setting is on and
 * the site has a sender address.
 *
 * @return bool
 */
function pg_order_cancellation_mail_on()
{
    return (!defined('ECOMMERCE_CANCEL_EMAIL_NOTIFICATION') || (ECOMMERCE_CANCEL_EMAIL_NOTIFICATION !== false))
        && defined('EMAIL_ADDRESS') && (EMAIL_ADDRESS !== '');
}

/**
 * Hand a cancellation email to the mail queue, for pg_order_mail_address().
 * Skips silently when there is no address or required globals
 * (EMAIL_ADDRESS / ORGANIZATION_NAME) aren't configured. $reason is
 * process_order_cancellation()'s, a text or a closure. $payment_by_hand is
 * what the cancellation found: staff have payment money to give back.
 */
function _send_order_cancellation_email($order, $reason, $refund_status, $payment_by_hand)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
    $to = pg_order_mail_address((int) ($order['id'] ?? 0));
    if ($to === '') {
        return false;
    }
    if (!defined('EMAIL_ADDRESS') || EMAIL_ADDRESS === '') {
        return false;
    }

    $from_name = defined('ORGANIZATION_NAME') && ORGANIZATION_NAME !== ''
        ? ORGANIZATION_NAME
        : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : 'Pinegrap');

    $order_id     = (int) $order['id'];
    $order_number = isset($order['order_number']) && $order['order_number'] !== ''
        ? (string) $order['order_number']
        : (string) $order_id;
    $total_amount = isset($order['total']) ? (int) $order['total'] : 0;
    $customer     = pg_person_name($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '', $order['billing_country'] ?? '');

    // What was given back before and what gift cards and store credit paid,
    // from the function the cancel box reads. The card money has a sentence
    // of its own among them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php');
    $parts = pg_order_cancel_parts_of($order);

    // The caller's row does not carry the language the customer ordered in.
    $language = array('legal_acceptance' => pg_schema_has('orders', 'legal_acceptance')
        ? db_value("SELECT legal_acceptance FROM orders WHERE id = '" . $order_id . "'")
        : null);

    // Staff cancel from the panel: the mail speaks the customer's language,
    // not theirs.
    $mail = pg_order_mail_lang($language, function () use ($order, $order_number, $total_amount, $customer, $from_name, $reason, $refund_status, $payment_by_hand, $parts) {
        // In the currency the order was charged in, as its receipt named it.
        $amount_str = $total_amount > 0 ? pg_order_money($order, $total_amount) : '';

        $subject = lang(array(
            'string' => 'Your order #{var:1} has been cancelled',
            'vars'   => array($order_number),
        ));

        $parts_rows = pg_order_cancel_parts_mail_html($parts, function ($cents) use ($order) {
            return pg_order_money($order, $cents);
        });

        $refund_paragraph = '';
        if ($refund_status === 'refunded') {
            $refund_paragraph = '<p style="margin:0 0 12px;">'
                . h(lang('Your payment has been refunded to the original payment method. Bank settlement may take a few business days.'))
                . '</p>';
        } elseif ($payment_by_hand) {
            $refund_paragraph = '<p style="margin:0 0 12px;">'
                . h(lang('Payment refunds are processed manually. Please contact us for refund status.'))
                . '</p>';
        }

        $reason_text = pg_order_cancel_reason_text($reason);
        $reason_paragraph = '';
        if ($reason_text !== '') {
            $reason_paragraph = '<p style="margin:0 0 12px;"><strong>' . h(lang('Cancellation reason')) . ':</strong> ' . h($reason_text) . '</p>';
        }

        $amount_paragraph = '';
        if ($amount_str !== '') {
            $amount_paragraph = '<p style="margin:0 0 12px;"><strong>' . h(lang('Order Total')) . ':</strong> ' . h($amount_str) . '</p>';
        }

        $body = '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
            . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
            . '<h2 style="margin:0 0 16px;font-size:18px;color:#b02a37;">' . h(lang('Order Cancelled')) . '</h2>'
            . '<p style="margin:0 0 12px;">' . h(lang('Hello')) . ($customer !== '' ? ' ' . h($customer) : '') . ',</p>'
            . '<p style="margin:0 0 12px;">'
            . h(lang(array(
                'string' => 'Your order #{var:1} has been cancelled.',
                'vars'   => array($order_number),
            ))) . '</p>'
            . $amount_paragraph
            . $reason_paragraph
            . $refund_paragraph
            . $parts_rows
            . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h($from_name) . '</p>'
            . '</div></body></html>';

        return array('subject' => $subject, 'body' => $body);
    });

    return email(array(
        'to'                 => $to,
        'to_name'            => $customer,
        'from_name'          => $from_name,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        // A bulk cancel would wait on the mail server once per order.
        'source'             => 'order:' . $order_id,
        'queue'              => true,
    ));
}

/**
 * Cancels (voids) an Iyzipay payment that must not complete an order, for example when the
 * amount confirmed by the gateway no longer matches the order. Returns true when the gateway
 * accepted the cancel. The outcome is always written to the activity log, so a cancel that the
 * gateway refused can be refunded by hand.
 *
 * @param \Iyzipay\Options $options         Configured gateway options.
 * @param string           $payment_id      Gateway payment id to cancel.
 * @param string           $conversation_id Conversation id of the payment.
 * @param string           $reason          Short English reason for the log and the gateway.
 * @return bool
 */
function iyzipay_cancel_payment($options, $payment_id, $conversation_id, $reason)
{
    $payment_id = (string) $payment_id;
    $reason = (string) $reason;

    if ($payment_id === '') {
        log_activity(pg_log_lang(array('string' => 'iyzico payment could not be cancelled because the payment id is empty ({var:1}).', 'vars' => array($reason))));
        return false;
    }

    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/iyzipay-php/IyzipayBootstrap.php');
        IyzipayBootstrap::init();

        $request = new \Iyzipay\Request\CreateCancelRequest();
        $request->setLocale(\Iyzipay\Model\Locale::TR);
        $request->setConversationId((string) $conversation_id);
        $request->setPaymentId($payment_id);
        $request->setIp((pg_auth_request_address() !== '') ? pg_auth_request_address() : '127.0.0.1');
        $request->setDescription(mb_substr($reason, 0, 240));

        $cancel = \Iyzipay\Model\Cancel::create($request, $options);

        if ($cancel->getStatus() == 'success') {
            log_activity(pg_log_lang(array('string' => 'iyzico payment {var:1} was cancelled: {var:2}.', 'vars' => array($payment_id, $reason))));
            return true;
        }

        $error_message = method_exists($cancel, 'getErrorMessage') ? (string) $cancel->getErrorMessage() : '';
        log_activity(pg_log_lang(array(
            'string' => 'iyzico payment {var:1} could not be cancelled ({var:2}). MANUAL REFUND REQUIRED. Gateway message: {var:3}',
            'vars' => array($payment_id, $reason, ($error_message !== '') ? $error_message : pg_log_lang(array('string' => '(no message)'))))));
    } catch (\Throwable $e) {
        log_activity(pg_log_lang(array('string' => 'iyzico payment {var:1} could not be cancelled ({var:2}). MANUAL REFUND REQUIRED. {var:3}', 'vars' => array($payment_id, $reason, $e->getMessage()))));
    }

    return false;
}

/**
 * How many sales invoices, and open lines of the accounts' opening balances,
 * are past due, for the badge on the ERP menu entry.
 *
 * The dashboard card's own number, so the badge and the card agree. Asked on
 * every panel page, so it is the cheapest possible question: status says
 * whether money is owed (the settlement code keeps it current) and the due
 * date says whether it is late; no sums. Counted once per request.
 *
 * @return int  0 when the ERP is off or the table is not there
 */
function pg_erp_overdue_badge_count()
{
    static $count = null;

    if ($count !== null) {
        return $count;
    }

    $count = 0;

    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return $count;
    }

    $count = (int) db_value(pg_erp_overdue_badge_sql(date('Y-m-d')));

    return $count;
}

/**
 * The query behind pg_erp_overdue_badge_count(): the rows the Overdue list
 * of Invoices shows (erp_aging_invoices() with overdue on), so the count and
 * the list it opens agree. An invoice returned in full stays issued
 * (erp_invoice_refresh_paid()), so what is still owed is its total less what
 * was paid by today and what live returns credited back. The stored
 * paid_total and status count every settlement whatever its date, and a
 * cheque receipt keeps the date written on it, so an invoice that reads paid
 * only because of a settlement dated after today is still a candidate and
 * only settlements dated up to today are subtracted. A return takes any date
 * from the invoice's on and counts in the status the same way, so one dated
 * after today keeps the invoice a candidate and only returns dated up to
 * today are subtracted. The open lines of opening balances are counted with
 * them (pg_erp_overdue_lines_from_sql()), as the aging report does.
 *
 * @param string $today Y-m-d
 * @return string
 */
function pg_erp_overdue_badge_sql($today)
{
    $lines = pg_erp_overdue_lines_from_sql($today);

    return "SELECT COUNT(*)" . (($lines !== '') ? " + (SELECT COUNT(*) " . $lines . ")" : '') . " FROM erp_invoices i
        " . pg_erp_returns_join_sql($today) . "
        WHERE " . pg_erp_overdue_where_sql($today);
}

/**
 * What is overdue on the rows pg_erp_overdue_badge_sql() counts, in the base
 * currency: of each invoice's booked base total the share that is still open
 * in its own currency, less what was paid by today and its live returns dated
 * by today, as the aging report's open_base reads it (erp_aging_open_base()).
 * An open line of an opening balance adds its share the same way.
 *
 * @param string $today Y-m-d
 * @return string
 */
function pg_erp_overdue_amount_sql($today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $today = pg_erp_overdue_day($today);
    $unit = defined('BASE_CURRENCY_CODE') ? pg_currency_minor_step((string) BASE_CURRENCY_CODE) : 1;
    // Whole units of a currency without decimals, unless the document was
    // booked with a fraction.
    $step = function ($base) use ($unit) {
        return ($unit > 1) ? 'IF(' . $base . ' % ' . $unit . ' = 0, ' . $unit . ', 1)' : '1';
    };
    $lines = pg_erp_overdue_lines_from_sql($today);

    if ($lines !== '') {
        $lines = " + (SELECT COALESCE(SUM(ROUND(t.amount_base * (t.amount
            - " . pg_erp_settled_sql('e.opening_txn_id = t.id', $today) . ") / t.amount / " . $step('t.amount_base') . ") * " . $step('t.amount_base') . "), 0) " . $lines . ")";
    }

    return "SELECT COALESCE(SUM(ROUND(i.grand_total_base * (i.grand_total
            - " . pg_erp_settled_sql('e.invoice_id = i.id', $today) . "
            - COALESCE(ret.returned, 0)) / i.grand_total / " . $step('i.grand_total_base') . ") * " . $step('i.grand_total_base') . "), 0)" . $lines . "
        FROM erp_invoices i
        " . pg_erp_returns_join_sql($today) . "
        WHERE " . pg_erp_overdue_where_sql($today);
}

/**
 * The open lines of opening balances a customer is late to pay, from FROM on
 * (alias t): the rows erp_opening_lines_joined() gives the aging report as
 * overdue sales. An opening entry names no document, and that is what
 * idx_document finds it by; its kind has no index, and the menu asks on every
 * panel page.
 *
 * @param string $today Y-m-d
 * @return string '' until the software update has run
 */
function pg_erp_overdue_lines_from_sql($today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

    if (!erp_opening_lines_ready()) {
        return '';
    }

    $today = pg_erp_overdue_day($today);

    return "FROM erp_account_transactions t
        WHERE t.doc_type = '' AND t.doc_id = 0 AND t.kind = 'opening' AND t.direction = 'debit'" . erp_opening_lines_sql('t', true, true) . "
          AND t.opening_due_date < '" . $today . "' AND t.doc_date <= '" . $today . "'
          AND t.amount - " . pg_erp_settled_sql('e.opening_txn_id = t.id', $today) . " > 0";
}

/**
 * The panel screen that shows every overdue sale: the Overdue list of
 * Invoices, or the aging report while a line of an opening balance is among
 * them, which that list does not show.
 *
 * @return string relative to the software's folder, not escaped
 */
function pg_erp_overdue_list_url()
{
    $lines = pg_erp_overdue_lines_from_sql(date('Y-m-d'));

    return (($lines !== '') && ((int) db_value("SELECT 1 " . $lines . " LIMIT 1") === 1))
        ? 'erp_aging.php?direction=sales'
        : 'erp_invoices.php?filter=overdue&direction=sales';
}

/**
 * The day an overdue question is asked for: a Y-m-d, or today.
 *
 * @param string $today
 * @return string
 */
function pg_erp_overdue_day($today)
{
    // Only a Y-m-d goes into the query.
    return (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $today) === 1) ? (string) $today : date('Y-m-d');
}

/**
 * The live returns of every invoice, summed once per query and joined to the
 * invoice (alias i) as ret: returned and returned_base are what was returned
 * by the day, last_return the date of the newest return whatever its day.
 * One grouped read of idx_parent_invoice answers every invoice, where a
 * subquery would run again for each of them. Pure.
 *
 * @param string $day  Y-m-d; anything else reads as today
 * @return string
 */
function pg_erp_returns_join_sql($day)
{
    $day = pg_erp_overdue_day($day);

    return "LEFT JOIN (SELECT r.parent_invoice_id,
                SUM(IF(r.issue_date <= '" . $day . "', r.grand_total, 0)) AS returned,
                SUM(IF(r.issue_date <= '" . $day . "', r.grand_total_base, 0)) AS returned_base,
                MAX(r.issue_date) AS last_return
            FROM erp_invoices r
            WHERE r.parent_invoice_id > 0 AND r.doc_type = 'return' AND r.status <> 'cancelled'
            GROUP BY r.parent_invoice_id) ret ON ret.parent_invoice_id = i.id";
}

/**
 * The WHERE of the overdue sales invoices (alias i, with the returns of
 * pg_erp_returns_join_sql() as ret), shared by the menu count and the
 * overdue amount; see pg_erp_overdue_badge_sql(). The invoice of an order
 * paid at the door that is still on its way is left out
 * (pg_order_cod_on_road_sql()).
 *
 * @param string $today Y-m-d
 * @return string
 */
function pg_erp_overdue_where_sql($today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $today = pg_erp_overdue_day($today);
    $on_road = pg_order_cod_on_road_sql('i', $today);

    return "i.doc_type = 'invoice' AND i.direction = 'sales' AND i.status NOT IN ('draft', 'cancelled')
          AND (i.status IN ('issued', 'partially_paid') OR " . pg_erp_settled_after_sql('i.id', "'" . $today . "'") . "
            OR ret.last_return > '" . $today . "')
          AND i.issue_date <= '" . $today . "'
          AND IF(i.due_date = '0000-00-00', i.issue_date, i.due_date) < '" . $today . "'
          AND i.grand_total - " . pg_erp_settled_sql('e.invoice_id = i.id', $today) . " - COALESCE(ret.returned, 0) > 0"
        . (($on_road !== '') ? ' AND NOT ' . $on_road : '');
}

/**
 * The store's country as the ERP reads it (countries.default_selected, the
 * same place the checkout takes it from), for screens that run without the
 * ERP loaded - the settings card. Inside the ERP it is
 * erp_default_country_code().
 *
 * @return string  Two letters, or '' when the store names none
 */
function pg_erp_store_country()
{
    static $code = null;

    if ($code === null) {
        $code = function_exists('erp_default_country_code')
            ? erp_default_country_code()
            : strtoupper(trim((string) db_value("SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1")));
    }

    return $code;
}

/**
 * The ERP account of the member signed in on the storefront: the account
 * linked to the member's contact (erp_accounts.contact_id, the side of the
 * link that is the truth). Read once per request and without loading the
 * ERP, since the storefront asks on pages the ERP has no other business on.
 *
 * @return array|null  id, kind, status; null when the ERP is off, nobody is
 *                     signed in, or the member's contact has no account
 */
function pg_erp_member_account()
{
    static $account = false;

    if ($account !== false) {
        return $account;
    }

    $account = null;
    $buyer = pg_buyer();
    $contact_id = $buyer['contact_id'];

    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !$buyer['signed_in'] || ($contact_id <= 0)) {
        return $account;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

    $row = db_item("SELECT id, kind, status FROM erp_accounts WHERE id = '" . pg_contact_account_id($contact_id) . "'");

    if (is_array($row)) {
        $account = array('id' => (int) $row['id'], 'kind' => (string) $row['kind'], 'status' => (string) $row['status']);
    }

    return $account;
}

/**
 * The prices the signed-in member's ERP account has agreed, as the store
 * charges them (config.erp_storefront_account_prices, off by default): a
 * product's own price on the account, or the account's discount on the list
 * price (erp_account_price_terms()). Only the products the terms make cheaper
 * than the list price are listed, never a gift card or a donation;
 * get_discounted_product_prices(), update_order_item_prices() and
 * apply_offers_to_cart() weigh them against the campaign with
 * erp_storefront_price(), the lower of the two winning.
 *
 * Empty with the setting off, for anyone not signed in, for a member whose
 * contact has no active customer account, and while staff place an order for
 * someone else (a ghost session: the order is not theirs). Read once per
 * request; the ERP is loaded only for a member who has terms to read.
 *
 * @return array  product_id => ['price' => int, 'list' => int, 'terms' => array]
 */
function pg_erp_member_prices()
{
    static $prices = null;

    if ($prices !== null) {
        return $prices;
    }

    $prices = array();

    if (!defined('ERP_STOREFRONT_ACCOUNT_PRICES') || !ERP_STOREFRONT_ACCOUNT_PRICES || !empty($_SESSION['software']['ghost'])) {
        return $prices;
    }

    $account = pg_erp_member_account();

    if (($account === null) || ($account['status'] !== 'active') || !in_array($account['kind'], array('customer', 'both'), true)) {
        return $prices;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    if (!erp_price_lists_ready()) {
        return $prices;
    }

    // An account-wide discount reaches every product; without one only the
    // products the account has a row for. An account that uses another
    // account's prices is weighed by that account's rows and discount.
    $scope = erp_account_storefront_scope((int) $account['id']);
    $listed = $scope['listed'];
    $account_wide = $scope['account_wide'];

    if (!$account_wide && !$listed) {
        return $prices;
    }

    // A gift card is money rather than goods: it sells at its face value to
    // everyone. A donation names its own amount.
    $products = (array) db_items("SELECT id, price FROM products
        WHERE enabled = 1 AND price > 0 AND selection_type != 'donation' AND gift_card = 0"
        . ($account_wide ? '' : " AND id IN ('" . implode("', '", $listed) . "')"));

    foreach ($products as $product) {
        $terms = erp_account_price_terms((int) $account['id'], (int) $product['id']);
        $pick = erp_storefront_price((int) $product['price'], $terms);

        if ($pick['source'] === 'account') {
            $prices[(int) $product['id']] = array('price' => (int) $pick['price'], 'list' => (int) $product['price'], 'terms' => $terms);
        }
    }

    // A page drawn with one member's prices is never kept for everybody.
    if ($prices && function_exists('pg_page_cache_personal')) {
        pg_page_cache_personal('member_price');
    }

    return $prices;
}

/**
 * The ERP account the signed-in member may put an order on at checkout
 * (config.erp_open_account_payment, off by default), and where it stands
 * against its credit limit: the member's account (pg_erp_member_account())
 * when it is active, a customer's and has a limit. pending is what the
 * account's orders on account that have no invoice yet come to; the ledger
 * holds an order only once it is invoiced, so the balance alone would let a
 * customer place one order after another, each inside the limit.
 *
 * Null with the setting off, for anyone not signed in, for a member without
 * such an account, and while staff place an order for someone else (a ghost
 * session: the order is not theirs). Read once per request; the ERP is loaded
 * only for a member who has such an account.
 *
 * Checkout posts the choice as payment_method 'On Account'; submit_order.php
 * stores it as an offline payment with orders.erp_on_account = 1.
 *
 * @return array|null  id, limit, balance, pending, available (kurus, base
 *                     currency; available as erp_storefront_on_account() has it)
 */
function pg_erp_open_account()
{
    static $open = false;

    if ($open !== false) {
        return $open;
    }

    $open = null;

    if (!defined('ERP_OPEN_ACCOUNT_PAYMENT') || !ERP_OPEN_ACCOUNT_PAYMENT || !empty($_SESSION['software']['ghost'])) {
        return $open;
    }

    $account = pg_erp_member_account();

    if (($account === null) || ($account['status'] !== 'active') || !in_array($account['kind'], array('customer', 'both'), true)) {
        return $open;
    }

    if (!function_exists('waf_table_has_column') || !waf_table_has_column('orders', 'erp_on_account') || !waf_table_has_column('erp_accounts', 'credit_limit')) {
        return $open;
    }

    $row = db_item("SELECT id, credit_limit, balance FROM erp_accounts WHERE id = '" . (int) $account['id'] . "' LIMIT 1");

    if (!is_array($row) || ((int) $row['credit_limit'] <= 0)) {
        return $open;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $pending = erp_storefront_on_account_pending((int) $account['id']);

    $owed = erp_credit_owed($row);
    $standing = erp_storefront_on_account((int) $row['credit_limit'], $owed['owed'], $pending, 0);

    $open = array(
        'id' => (int) $account['id'],
        'limit' => (int) $row['credit_limit'],
        'balance' => (int) $row['balance'],
        'pending' => $pending,
        'available' => $standing['available'],
        'deposit' => $owed['deposit'],
    );

    return $open;
}

/**
 * Why an order of this total cannot go on the member's account, or '' when
 * it can (pg_erp_open_account(), erp_storefront_on_account_hold()). The
 * figures are read again under the account's credit lock, which an allowed
 * order keeps until submit_order.php has written it, so a second checkout of
 * the same account at the same moment weighs its order with this one in.
 *
 * The limit is kept in the base currency, so an order charged in another one
 * is weighed at its own rate; one whose rate is not known is refused.
 *
 * @param int $total     The order's total (minor units of its currency)
 * @param int $order_id  The order, for its currency's rate; 0 for one in the
 *                       base currency
 * @return string
 */
function pg_erp_open_account_refusal($total, $order_id = 0)
{
    $open = pg_erp_open_account();
    $total = pg_order_card_to_base((int) $total, pg_order_card_rate_for((int) $order_id));

    if (($open === null) || ($total === null)) {
        return lang('The selected payment method is not available.');
    }

    $check = erp_storefront_on_account_hold($open['id'], (int) $total);

    if ($check['allowed']) {
        // A checkout sent back after this point leaves no lock behind, even
        // over a persistent connection that outlives the request.
        register_shutdown_function('erp_credit_unlock', (int) $open['id']);

        return '';
    }

    if ($check['busy']) {
        return lang('Another order is being put on your account. Please try again in a moment.');
    }

    return lang(array(
        'string' => 'This order would take your account past its credit limit; {var:1} of it is available. Please choose another payment method.',
        'vars' => erp_money_out($check['available']),
    )) . erp_credit_deposit_text((int) ($check['deposit'] ?? 0));
}

/**
 * The "Put it on my account" choice as checkout shows it, or null when the
 * member has no account to put an order on (pg_erp_open_account()).
 *
 * @return array|null  value (what the radio posts), label, note (the credit
 *                     left on the account)
 */
function pg_erp_open_account_option()
{
    $open = pg_erp_open_account();

    if ($open === null) {
        return null;
    }

    return array(
        'value' => 'On Account',
        'label' => lang('Put it on my account'),
        'note' => lang(array('string' => 'Available credit: {var:1}', 'vars' => erp_money_out($open['available']))) . (($open['deposit'] > 0) ? '.' . erp_credit_deposit_text($open['deposit']) : ''),
    );
}

/**
 * The name of the ERP's tax report as the menu shows it on every panel page,
 * the ERP loaded or not: "VAT report", or the report of the tax name set in
 * the ERP settings. Inside the ERP it is erp_tax_label('report').
 *
 * @return string
 */
function pg_erp_tax_report_label()
{
    if (function_exists('erp_tax_label')) {
        return erp_tax_label('report');
    }

    static $name = null;

    if ($name === null) {
        $name = (function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_tax_name'))
            ? trim((string) db_value("SELECT erp_tax_name FROM config LIMIT 1"))
            : '';
    }

    return ($name === '') ? lang('VAT report') : lang(array('string' => '{var:1} report', 'vars' => $name));
}

/**
 * How long a carrier's tax number the shipping method holds
 * (shipping_methods.carrier_vkn): 32 from 2026.4.4 (4.70), 11 before it.
 *
 * @return int
 */
function pg_carrier_number_width()
{
    static $width = null;

    if ($width === null) {
        $width = (int) db_value("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shipping_methods' AND COLUMN_NAME = 'carrier_vkn' LIMIT 1");
        $width = ($width > 0) ? $width : 11;
    }

    return $width;
}

/**
 * A carrier's tax number as the shipping method stores it. In Turkey it is a
 * VKN or TCKN - digits only, eleven at most - which is what the e-archive
 * invoice carries. Elsewhere it is whatever the carrier prints on its own
 * invoices (a VAT id with its country prefix, an EIN with its dash), so
 * letters, digits and the usual separators are kept, up to the column width.
 *
 * @param string $value
 * @return string
 */
function pg_carrier_number_clean($value)
{
    $value = trim((string) $value);

    if (pg_erp_store_country() === 'TR') {
        return substr(preg_replace('/\D/', '', $value), 0, 11);
    }

    $value = trim((string) preg_replace('/[^\p{L}\p{N} .\/-]/u', '', $value));

    return mb_substr($value, 0, pg_carrier_number_width());
}

/**
 * How long a carrier's tax number may be typed: the 11 digits of a TCKN in
 * Turkey, elsewhere what the column holds.
 *
 * @return int
 */
function pg_carrier_number_max()
{
    return (pg_erp_store_country() === 'TR') ? 11 : pg_carrier_number_width();
}

/**
 * Why a carrier's tax number cannot be kept as it was sent, for a caller
 * without the form's box, which types no further than its width. Outside
 * Turkey a character pg_carrier_number_clean() would drop is told too; in
 * Turkey it keeps the digits of whatever fits.
 *
 * @param string $value
 * @return string '' when it can be kept
 */
function pg_carrier_number_refusal($value)
{
    $value = trim((string) $value);

    if ($value === '') {
        return '';
    }

    if (mb_strlen($value) > pg_carrier_number_max()) {
        return lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array('carrier_tax_number', pg_carrier_number_max())));
    }

    if ((pg_erp_store_country() !== 'TR') && ($value !== (string) pg_carrier_number_clean($value))) {
        return lang('A tax number holds letters, digits, spaces, dots, dashes and slashes.');
    }

    return '';
}

/**
 * The carrier number field of the shipping method form: label, input and
 * help text for the store's country.
 *
 * @param string $value  Already escaped for HTML
 * @return string  HTML
 */
function pg_carrier_number_field($value)
{
    if (pg_erp_store_country() === 'TR') {
        return '<label for="carrier_vkn" class="form-label">' . lang('Carrier VKN') . '</label>
            <input value="' . $value . '" type="text" name="carrier_vkn" id="carrier_vkn" class="form-control" maxlength="11" inputmode="numeric" />
            <div class="form-text">' . lang('Tax number of the carrier (10 digits) or ID number (11 digits)') . '</div>';
    }

    return '<label for="carrier_vkn" class="form-label">' . lang('Carrier tax number') . '</label>
        <input value="' . $value . '" type="text" name="carrier_vkn" id="carrier_vkn" class="form-control" maxlength="' . pg_carrier_number_max() . '" />
        <div class="form-text">' . lang('The tax number of the carrier, as it prints it on its own invoices.') . '</div>';
}

/**
 * An e-document provider's connection on the E-Invoice card: Connected teal
 * or Not connected gray, a line, and the way to the provider's page of
 * Connections, where its credentials are typed. The card picks only a
 * connected provider (erp_edoc_pick_decide()).
 *
 * @param string $code       the driver code, its registry key
 * @param string $label      the provider's name
 * @param bool   $connected
 * @param string $id         the block's id; '' for the provider's own. The card
 *                           draws Paraşüt twice, in the ERP's list and under
 *                           its switch, and the second needs an id of its own
 * @return string HTML
 */
function pg_edoc_card_connection_html($code, $label, $connected, $id = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

    $url = (defined('PATH') ? PATH : '') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : '')
        . '/' . pg_connections_lead_url((string) $code, 'accounting', 'pgset-invoice');

    return '
                                                                <div class="d-flex flex-column align-items-start gap-2" id="' . h(($id !== '') ? $id : 'pgsub-edoc-' . $code . '-connection') . '">
                                                                    <div class="d-flex flex-wrap align-items-center gap-3"><span class="fw-semibold">' . h(lang(array('string' => '{var:1} connection', 'vars' => $label))) . '</span>' . ($connected
                                                                        ? '<span class="pg-pill pg-tone-teal">' . h(lang('Connected')) . '</span>'
                                                                        : '<span class="pg-pill pg-tone-gray">' . h(lang('Not connected')) . '</span>') . '</div>
                                                                    <div class="form-text mt-0">' . h($connected
                                                                        ? lang('The connection is kept on the provider\'s page of Connections.')
                                                                        : lang('This provider is not connected, so it cannot be used. Connect it on its page of Connections.')) . '</div>
                                                                    <a class="pg-button pg-button-quiet pg-button-sm" href="' . h($url) . '">' . h($connected ? lang('Manage in Connections') : lang('Connect in Connections')) . '</a>
                                                                </div>';
}

/**
 * Whether the settings show the e-invoice card. The providers behind it are
 * Turkish (GİB integrators and Paraşüt), so a store elsewhere sees it only
 * when one of them is already switched on or documents were sent through
 * one - never losing sight of a setting that is in effect.
 *
 * @return bool
 */
function pg_edoc_settings_shown()
{
    static $shown = null;

    if ($shown === null) {
        $shown = (pg_erp_store_country() === 'TR')
            || (defined('ENABLE_PARASUT') && ((int) ENABLE_PARASUT === 1))
            || (defined('ERP_PARASUT_ENABLED') && ((int) ERP_PARASUT_ENABLED === 1))
            || (function_exists('waf_table_has_column') && waf_table_has_column('erp_edoc_providers', 'is_active')
                && ((int) db_value("SELECT COUNT(*) FROM erp_edoc_providers WHERE is_active = 1") > 0))
            || (function_exists('waf_table_has_column') && waf_table_has_column('erp_invoices', 'edoc_status')
                && ((int) db_value("SELECT COUNT(*) FROM erp_invoices WHERE edoc_status <> 'none'") > 0));
    }

    return $shown;
}

/**
 * Whether the ERP menu offers a screen that only an e-document provider can
 * fill: incoming e-invoices ('inbox') or the provider's customer and
 * supplier cards ('accounts'). The ERP itself works without any provider -
 * most stores in the world will never have one - so a link that could only
 * lead to "your provider does not do this" is not drawn at all.
 *
 * The answer comes from the same functions the screens ask, so the menu and
 * the screen never disagree. That needs the e-document registry and the
 * active driver loaded, which is done only while the ERP is on and only
 * once per request.
 *
 * @param string $screen  'inbox' | 'accounts'
 * @return bool
 */
function pg_erp_provider_offers($screen)
{
    static $answers = array();

    $screen = (string) $screen;

    if (isset($answers[$screen])) {
        return $answers[$screen];
    }

    $answers[$screen] = false;

    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !in_array($screen, array('inbox', 'accounts'), true)) {
        return false;
    }

    // The gate every file under includes/erp/ checks; the ERP bootstrap
    // defines it the same way.
    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php');

    if ($screen === 'inbox') {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/inbox.php');
        $answers[$screen] = erp_edoc_inbox_installed() && (erp_edoc_inbox_provider() !== '');
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/account_sync.php');
        $answers[$screen] = erp_edoc_accounts_installed() && (erp_edoc_accounts_provider() !== '');
    }

    return $answers[$screen];
}


/* ------------------------------------------------------------------ *
 * Variant price rules
 * ------------------------------------------------------------------ */

/*
 * A variant set can be priced from its options instead of one row at a time:
 * an option sets the price (pack A = 160.00), multiplies it (pack A = x8 of a
 * per-pair price), or adds an amount or a percentage (white +20 %, leather
 * +50 %). The rules are applied when the set is created and the result goes
 * into every variant's own products.price, which stays the only price the
 * cart, the orders, the API and the marketplace feeds read.
 *
 * One order, whatever order the attributes are shown in:
 *
 *   base   = the amount of the option that sets the price, else the product's price
 *   price  = (base x every multiplier + every amount) x (1 + p1/100) x (1 + p2/100) ...
 *   result = max(0, price rounded to the cent)
 *
 * Percentages compound rather than add up. "Leather is 50 % more than patent"
 * then holds for every combination: white leather is 50 % more than white
 * patent, which a sum (+20 % +50 % = +70 %) would turn into 41.7 %. Amounts go
 * in before the percentages for the same reason, and after the multipliers,
 * so "+20.00 for white" is per pack rather than per pair.
 *
 * Canonical shape, posted by the product screen and kept on the set:
 *
 *   {
 *     "version": 1,
 *     "base": 2000,                       // cents; only in the stored copy
 *     "attributes": [
 *       {"attribute_id": 3, "mode": "set",      "options": [{"option_id": 12, "amount": 16000}]},
 *       {"attribute_id": 4, "mode": "multiply", "options": [{"option_id": 15, "factor": 8}]},
 *       {"attribute_id": 5, "mode": "adjust",   "options": [{"option_id": 20, "percent": 20},
 *                                                           {"option_id": 21, "amount": -500}]}
 *     ]
 *   }
 *
 * The browser does the locale parsing ("1.234,50", "-%10") and sends plain
 * numbers; this side only checks them. pgPriceRuleCompute() in
 * assets/js/product_builder.js is the preview twin of
 * pg_variant_price_compute() and has to stay the same arithmetic, in the same
 * order: the server recomputes every row that was not typed by hand and
 * writes its own result.
 */

/**
 * Is the column that keeps a set's rules there (2026.4.6, 6.1)?
 *
 * The rules still price the variants without it; only keeping them on the set
 * waits for the upgrade. Asked by exact name: in SHOW COLUMNS ... LIKE the
 * underscore is a wildcard.
 *
 * @return bool
 */
function pg_variant_price_rules_ready()
{
    static $ready = NULL;

    if ($ready !== NULL) {
        return $ready;
    }

    $ready = (bool) db_item("SHOW COLUMNS FROM product_groups WHERE Field = 'variant_price_rules'");

    return $ready;
}


/**
 * Check and normalise a rule set.
 *
 * Returns NULL when there is nothing to apply or when the set cannot be
 * applied as a whole: two attributes that both set the price, an attribute
 * listed twice, an unknown mode. The product screen prevents all three, so
 * reaching them means a tampered or stale form; the save then keeps the prices
 * the rows carry rather than guessing which half of the rules was meant.
 *
 * An option without a usable value is dropped (blank means "no effect"), and
 * so is an attribute left without options.
 *
 * @param mixed $rules decoded JSON
 * @return array|NULL canonical rules, without "base"
 */
function pg_variant_price_rules_normalize($rules)
{
    if (!is_array($rules) || empty($rules['attributes']) || !is_array($rules['attributes'])) {
        return NULL;
    }

    $attributes    = array();
    $seen          = array();
    $sets_the_base = 0;

    foreach ($rules['attributes'] as $attribute) {

        if (!is_array($attribute)) {
            return NULL;
        }

        $attribute_id = isset($attribute['attribute_id']) ? (int) $attribute['attribute_id'] : 0;
        $mode         = isset($attribute['mode']) ? (string) $attribute['mode'] : '';

        if (($attribute_id <= 0) || !in_array($mode, array('set', 'multiply', 'adjust'), TRUE)) {
            return NULL;
        }

        if (isset($seen[$attribute_id])) {
            return NULL;
        }

        $seen[$attribute_id] = TRUE;

        $options = array();

        if (!empty($attribute['options']) && is_array($attribute['options'])) {

            foreach ($attribute['options'] as $option) {

                $option_id = (is_array($option) && isset($option['option_id'])) ? (int) $option['option_id'] : 0;

                if ($option_id <= 0) {
                    continue;
                }

                $value = pg_variant_price_rule_value($mode, $option);

                if ($value === NULL) {
                    continue;
                }

                // One value per option; a second entry for the same option
                // replaces the first instead of stacking on it.
                $options[$option_id] = array('option_id' => $option_id) + $value;
            }
        }

        if (!$options) {
            continue;
        }

        if ($mode === 'set') {
            $sets_the_base++;
        }

        $attributes[] = array(
            'attribute_id' => $attribute_id,
            'mode'         => $mode,
            'options'      => array_values($options),
        );
    }

    // Two bases for one price contradict each other.
    if (!$attributes || ($sets_the_base > 1)) {
        return NULL;
    }

    return array(
        'version'    => 1,
        'attributes' => $attributes,
    );
}


/**
 * The one value an option carries for its attribute's mode, checked.
 *
 * @param string $mode   set | multiply | adjust
 * @param array  $option posted option entry
 * @return array|NULL array('amount' => int) | array('factor' => float) |
 *                    array('percent' => float); NULL when unusable
 */
function pg_variant_price_rule_value($mode, $option)
{
    // Prices are INT cents in a signed column; anything past that is not a
    // price, it is a typo.
    $limit = 2000000000;

    if ($mode === 'set') {
        if (!isset($option['amount']) || !is_numeric($option['amount'])) {
            return NULL;
        }
        $amount = (int) round((float) $option['amount']);
        return (($amount >= 0) && ($amount <= $limit)) ? array('amount' => $amount) : NULL;
    }

    if ($mode === 'multiply') {
        if (!isset($option['factor']) || !is_numeric($option['factor'])) {
            return NULL;
        }
        $factor = (float) $option['factor'];
        return (($factor > 0) && ($factor <= 100000)) ? array('factor' => $factor) : NULL;
    }

    // adjust: an amount or a percentage, never both.
    if (isset($option['percent']) && is_numeric($option['percent'])) {
        $percent = (float) $option['percent'];
        return (($percent >= -100) && ($percent <= 100000)) ? array('percent' => $percent) : NULL;
    }

    if (isset($option['amount']) && is_numeric($option['amount'])) {
        $amount = (int) round((float) $option['amount']);
        return (abs($amount) <= $limit) ? array('amount' => $amount) : NULL;
    }

    return NULL;
}


/**
 * Do the rules name only options of their own attributes?
 *
 * The rules are matched against a variant through its attribute/option pairs,
 * so an option filed under the wrong attribute would never match, and an id
 * that is not an option at all would match nothing. Either means the form is
 * not describing this store.
 *
 * @param array $rules canonical rules
 * @return bool
 */
function pg_variant_price_rules_owned($rules)
{
    $expected = array();

    foreach ($rules['attributes'] as $attribute) {
        foreach ($attribute['options'] as $option) {

            $option_id = (int) $option['option_id'];

            // An option belongs to one attribute; listed under two, one of the
            // entries is wrong whichever attribute owns it.
            if (isset($expected[$option_id])) {
                return FALSE;
            }

            $expected[$option_id] = (int) $attribute['attribute_id'];
        }
    }

    if (!$expected) {
        return FALSE;
    }

    $rows = db_items(
        "SELECT id, product_attribute_id
        FROM product_attribute_options
        WHERE id IN (" . implode(',', array_keys($expected)) . ")");

    if (!is_array($rows) || (count($rows) !== count($expected))) {
        return FALSE;
    }

    foreach ($rows as $row) {
        if ($expected[(int) $row['id']] !== (int) $row['product_attribute_id']) {
            return FALSE;
        }
    }

    return TRUE;
}


/**
 * Price one variant from the rules.
 *
 * @param int   $base_cents the product's price, used unless an option sets it
 * @param array $rules      canonical rules
 * @param array $selection  attribute_id => option_id of the variant
 * @param int   $step       the shop currency's smallest unit in hundredths (pg_shop_money_step()),
 *                          for a price a rule changed; the base alone stays as it was sent
 * @return array 'cents' => int, 'clamped' => bool (the rules went below zero),
 *               'too_large' => bool (they went past PG_PRODUCT_PRICE_MAX;
 *               'cents' is then that top, which must not be written)
 */
function pg_variant_price_compute($base_cents, $rules, $selection, $step = 1)
{
    $base     = (float) $base_cents;
    $multiply = 1.0;
    $add      = 0.0;
    $percents = array();
    $applied  = FALSE;

    foreach ($rules['attributes'] as $attribute) {

        $attribute_id = (int) $attribute['attribute_id'];

        if (!isset($selection[$attribute_id])) {
            continue;
        }

        $option_id = (int) $selection[$attribute_id];

        foreach ($attribute['options'] as $option) {

            if ((int) $option['option_id'] !== $option_id) {
                continue;
            }

            $applied = TRUE;

            if ($attribute['mode'] === 'set') {
                $base = (float) $option['amount'];
            } elseif ($attribute['mode'] === 'multiply') {
                $multiply *= (float) $option['factor'];
            } elseif (isset($option['percent'])) {
                $percents[] = (float) $option['percent'];
            } else {
                $add += (float) $option['amount'];
            }

            break;
        }
    }

    $price = ($base * $multiply) + $add;

    // One factor at a time, in rule order, exactly as the browser does it:
    // multiplying the factors together first gives the same number on paper
    // and a different last bit in floating point.
    foreach ($percents as $percent) {
        $price *= (1 + ($percent / 100));
    }

    // The inner round() strips floating-point noise before the cent is
    // decided (0.1 * 3 is 0.30000000000000004); the browser does the same
    // with toFixed(6).
    $step    = $applied ? max(1, (int) $step) : 1;
    $rounded = round(round($price, 6) / $step) * $step;

    // Compared as a float before the int cast, which wraps on a 32-bit build.
    if (pg_product_price_too_large($rounded)) {
        return array('cents' => PG_PRODUCT_PRICE_MAX, 'clamped' => FALSE, 'too_large' => TRUE);
    }

    $cents = (int) $rounded;

    if ($cents < 0) {
        return array('cents' => 0, 'clamped' => TRUE, 'too_large' => FALSE);
    }

    return array('cents' => $cents, 'clamped' => FALSE, 'too_large' => FALSE);
}


/**
 * Keep the rules a set was created with, together with the base they were
 * applied to.
 *
 * Nothing reads them back yet. They are kept because they cannot be worked
 * out from the prices afterwards: with the rules and the base, a variant whose
 * price no longer equals what the rules give is one somebody changed by hand.
 *
 * @param int   $group_id
 * @param array $rules      canonical rules
 * @param int   $base_cents
 * @return bool FALSE when the column is not there yet
 */
function pg_variant_price_rules_store($group_id, $rules, $base_cents)
{
    $group_id = (int) $group_id;

    if (!$group_id || !pg_variant_price_rules_ready()) {
        return FALSE;
    }

    $rules = array(
        'version'    => 1,
        'base'       => (int) $base_cents,
        'attributes' => $rules['attributes'],
    );

    // Not through db(): that ends the request on a failed query, and this runs
    // after the variants have been written. Losing the copy of the rules is
    // better than a half-finished save page.
    return (bool) db_q(
        "UPDATE product_groups
        SET variant_price_rules = ?
        WHERE id = ?",
        array((string) encode_json($rules), (string) $group_id));
}


/**
 * The image cell of a product row in a panel list.
 *
 * The thumbnail opens the product's pictures full size in the panel's image
 * viewer (assets/js/pg_lightbox.js, loaded by _pg_lightbox_assets_once()), so
 * an operator can tell similar products apart without opening each one. The
 * viewer builds a gallery from every element that shares a gallery id: the
 * thumbnail is the cover, and the further pictures sit in the same cell as
 * empty hidden elements, in the order the product screen lists them.
 *
 * The thumbnail is a button rather than a clickable picture so that it can be
 * reached with the keyboard. "no-submit" keeps the panel's button handler in
 * backend.js, which swaps a button's label for a loading text, away from it.
 *
 * @param string $key               unique on the screen, e.g. 'product-12'
 * @param string $image_name        the cover (products.image_name), as stored
 * @param string $name              with the short description below, the
 * @param string $short_description caption under the picture in the viewer
 * @param array  $more_images       further file names, see pg_product_more_images()
 * @return string a <td>
 */
function pg_product_image_cell($key, $image_name, $name, $short_description = '', $more_images = array())
{
    return '<td class="align-middle text-start">' . pg_product_image_cell_content($key, $image_name, $name, $short_description, $more_images) . '</td>';
}

/**
 * What pg_product_image_cell() puts in its cell, for a row built as cells
 * (pg_list_cell()) whose cell class is 'align-middle text-start'.
 *
 * @param string $key
 * @param string $image_name
 * @param string $name
 * @param string $short_description
 * @param array  $more_images
 * @return string
 */
function pg_product_image_cell_content($key, $image_name, $name, $short_description = '', $more_images = array())
{
    $image_name = trim((string) $image_name);

    $caption = trim((string) $name);
    $short_description = trim((string) $short_description);

    if ($short_description !== '') {
        $caption .= (($caption !== '') ? ' - ' : '') . $short_description;
    }

    if ($image_name === '') {
        return '<svg class="bd-placeholder-img img-thumbnail" width="50" height="50" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . h(lang('No Image')) . '"><rect width="100%" height="100%" fill="#868e96"></rect><text x="10%" y="50%" style="font-size: 8px;" fill="#dee2e6" dy=".3em">' . lang(array('string' => 'No Image')) . '</text></svg>';
    }

    $gallery = 'pg-thumb-' . $key;

    $output =
        '<button type="button" class="btn p-0 border-0 no-submit" style="cursor: zoom-in;"'
        . ' data-pg-lb-gallery="' . h($gallery) . '" data-pg-lb-index="0"'
        . ' data-pg-lb-src="' . h(pg_file_page_address($image_name)) . '"'
        . ' data-pg-lb-alt="' . h($caption) . '" data-pg-lb-caption="' . h($caption) . '"'
        . ' aria-label="' . h(lang('View images')) . '">'
        . '<img style="width: 50px;height:50px;" class="img-fluid img-thumbnail lazy" alt="" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/loading.gif" data-src="' . h(pg_image_panel_thumb_url(pg_file_page_address($image_name))) . '" />'
        . '</button>';

    $index = 1;

    foreach ((array) $more_images as $more_image) {
        $more_image = trim((string) $more_image);

        if (($more_image === '') || ($more_image === $image_name)) {
            continue;
        }

        $output .=
            '<span hidden data-pg-lb-gallery="' . h($gallery) . '" data-pg-lb-index="' . $index . '"'
            . ' data-pg-lb-src="' . h(pg_file_page_address($more_image)) . '"'
            . ' data-pg-lb-alt="' . h($caption) . '" data-pg-lb-caption="' . h($caption) . '"></span>';

        $index++;
    }

    return $output;
}


/**
 * The pictures of the given products beyond the cover, for
 * pg_product_image_cell().
 *
 * One query for a whole list, in the shop's order. A row from before the
 * order was stored has the place 0 and its id says it. Before the update that
 * adds the two, rows come back in the order they were written.
 *
 * @param array $product_ids
 * @return array product id => list of file names
 */
function pg_product_more_images($product_ids)
{
    $ids = array();

    foreach ((array) $product_ids as $product_id) {
        $product_id = (int) $product_id;

        if ($product_id > 0) {
            $ids[$product_id] = $product_id;
        }
    }

    if (!$ids) {
        return array();
    }

    $images = array();

    foreach (db_page_items(
        "SELECT product, file_name
        FROM products_images_xref
        WHERE product IN (" . implode(',', $ids) . ") AND file_name != ''"
        . (pg_schema_has('products_images_xref', 'sort_order') ? ' ORDER BY product, sort_order, id' : '')) as $row) {

        $images[(int) $row['product']][] = $row['file_name'];
    }

    return $images;
}

// Product import (import_products.php): the price cells and the row cells of
// an import file.

// A price cell of an import file (price, extra_shipping_cost,
// compare_at_price) in minor units, or null when it is not an amount.
//
// Two kinds of text reach the importer. A spreadsheet stores a number with a
// dot and as many decimals as it has (1499.99, 1799.988 for a formula's
// =B2*1,2, 1799.9879999999998 when Excel writes all seventeen digits, 1E+3),
// and a .xlsx or .ods cell comes through as exactly that: it is read as the
// number it is; the import leaves a third decimal out by name
// (pg_products_import_row_prices()), any other caller has it rounded to the
// minor unit. Anything else was typed: a
// currency symbol or code, a decimal comma, grouping (₺15,00, 12,50,
// 1.234,56, 1 234,56, 1.234 TL), read by the product screen's own rule,
// pg_pb_price_figure() (the figure behind pg_pb_price_to_cents()), so a
// figure means the same in a file as in the box.
//
// Words, other characters, a minus sign, more than fifteen digits (beyond
// that a float is no longer exact) or more than the price column holds give
// null: the caller reports the row rather than storing a figure nobody wrote.
// Needs product_builder.php for the typed reader.
function pg_products_import_price_cents($value)
{
    return pg_products_import_price_read($value)['cents'];
}

/**
 * A price cell of an import file read as pg_products_import_price_cents()
 * reads it, with the reason a refused cell is refused, so the import names
 * the real one. 'too_large' is an amount the price columns cannot hold:
 * above PG_PRODUCT_PRICE_MAX minor units (21.474.836,47), or more than
 * fifteen digits, as on the product screen (pg_pb_price_above_column_top()).
 * A cell that is not an amount at all is refused with 'too_large' false.
 *
 * With $comma, the file writes its decimals with a comma
 * (pg_products_import_comma_prices()), so a point groups thousands: 1.234 is
 * 1234, not 1.23, and 1,250 is one and a quarter
 * (pg_products_import_comma_cell()).
 *
 * @param mixed $value
 * @param bool  $comma
 * @return array  'cents' (int, or null when refused), 'too_large' (bool)
 */
function pg_products_import_price_read($value, $comma = false)
{
    $refused = array('cents' => null, 'too_large' => false);
    $too_large = array('cents' => null, 'too_large' => true);
    $value = trim((string) $value);

    // A price a spreadsheet took for a date: Ara.50 was 12.50, and its
    // letters would be left out below like a currency's.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sheet_import.php');

    if (pg_sheet_date_cell($value)) {
        return $refused;
    }

    if ($comma) {
        $value = pg_products_import_comma_cell($value);
    }

    if (preg_match('/^\d+(\.\d+)?([eE][+-]?\d+)?$/', $value)) {

        $amount = pg_amount_figure_minor($value);

        if (!is_finite($amount) || pg_product_price_too_large($amount)) {
            return $too_large;
        }

        return array('cents' => (int) $amount, 'too_large' => false);
    }

    // A symbol or a code before or after the figure, and spaces or
    // apostrophes that group its digits, are left out; whatever else is
    // there makes it not an amount.
    if (!preg_match('/^[\p{Sc}\p{L}\s\x{00A0}\x{202F}]*([0-9.,][0-9.,\s\x{00A0}\x{202F}\'\x{2019}]*)[\p{Sc}\p{L}\s\x{00A0}\x{202F}]*$/u', $value, $matches)) {
        return $refused;
    }

    $figure = (string) preg_replace('/[^0-9.,]/', '', $matches[1]);
    $digits = strlen((string) preg_replace('/[^0-9]/', '', $figure));

    if (($digits === 0) || pg_amount_typed_unreadable($figure)) {
        return $refused;
    }

    if ($digits > 15) {
        return $too_large;
    }

    require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

    // Bounded as a float, before the int cast: on a 32-bit build the cast
    // would wrap an amount above the top into a wrong or negative price.
    $amount = pg_amount_figure_minor(pg_pb_price_figure($figure));

    if (!is_finite($amount) || pg_product_price_too_large($amount)) {
        return $too_large;
    }

    return array('cents' => (int) $amount, 'too_large' => false);
}

/**
 * A price cell of a file written with a decimal comma as a plain figure where
 * its three digits would be read the other way: 1.234 is 1234 and 1,250 is
 * 1.250. Any other cell comes back as it is. Pure.
 *
 * @param string $value
 * @return string
 */
function pg_products_import_comma_cell($value)
{
    if (preg_match('/^[1-9]\d{0,2}(\.\d{3})+$/D', $value)) {
        return str_replace('.', '', $value);
    }

    if (preg_match('/^[\p{Sc}\p{L}\s\x{00A0}\x{202F}]*(\d+),(\d{3,})[\p{Sc}\p{L}\s\x{00A0}\x{202F}]*$/Du', $value, $parts)) {
        return $parts[1] . '.' . $parts[2];
    }

    return $value;
}

/**
 * Whether the prices of a CSV file are written with a decimal comma: one of
 * them is (59,90 or 1.299,00) and none has a decimal point (59.90, 1799.988).
 * Excel saves such a file where the comma is the country's decimal mark, and a
 * whole price beside them, 1.234, is one thousand two hundred and thirty-four.
 * A file whose prices show neither, or both, says nothing. Pure.
 *
 * @param iterable $cells the file's price cells
 * @return bool
 */
function pg_products_import_comma_prices($cells)
{
    $comma = false;

    foreach ($cells as $cell) {
        $figure = (string) preg_replace('/[^0-9.,]/', '', (string) $cell);

        if (preg_match('/\.\d{1,2}$/D', $figure) || preg_match('/^(?:\d*\.\d{4,}|\d{4,}\.\d+|0\.\d+|[\d,]*,\d{3}\.\d+)$/D', $figure)) {
            return false;
        }

        $comma = $comma || (preg_match('/,\d{1,2}$/D', $figure) === 1);
    }

    return $comma;
}

// The money cells of one import row, read before the database is touched.
// $money_positions maps each money column the header has (price,
// extra_shipping_cost, compare_at_price) to its position. Returns
// array('prices' => array(column => minor units), 'refused' => bool,
// 'too_large' => bool, 'rounded' => bool): 'rounded' tells that an amount had
// a fraction the shop's currency does not have and was rounded. A third
// decimal other than 0 refuses the row too, with a
// sentence for each such cell in 'fractions'. An empty cell
// (or spaces alone) is left out, as is a compare_at_price that starts with a minus sign, which leaves the stored one
// alone; a cell that is not an amount, or is one the price columns cannot
// hold ('too_large'), refuses the whole row.
//
// A function of its own because the importer keeps each header column's
// position in a script variable named <column>_key: a loop there with a
// variable such as $price_key overwrote the price column's position.
// $comma: the file's prices are written with a decimal comma
// (pg_products_import_comma_prices()).
function pg_products_import_row_prices($row, $money_positions, $comma = false)
{
    $prices = array();
    $rounded = false;
    $fractions = array();
    $step = pg_shop_money_step();
    $currency = pg_shop_currency_code();

    foreach ($money_positions as $money_column => $money_position) {
        $cell = trim(pg_products_import_row_value($row, $money_position));

        if (($cell === '') || (($money_column == 'compare_at_price') && (strpos($cell, '-') === 0))) {
            continue;
        }

        $read = pg_products_import_price_read($cell, $comma);

        if ($read['cents'] === null) {
            return array('prices' => array(), 'refused' => true, 'too_large' => $read['too_large'], 'rounded' => false);
        }

        $fraction = pg_money_cell_refusal((string) $money_column, $comma ? pg_products_import_comma_cell($cell) : $cell, $currency);

        if ($fraction !== '') {
            $fractions[] = $fraction;
        }

        $prices[$money_column] = pg_round_to_step($read['cents'], $step);
        $rounded = $rounded || ($prices[$money_column] !== $read['cents']);
    }

    if ($fractions) {
        return array('prices' => array(), 'refused' => true, 'too_large' => false, 'rounded' => false, 'fractions' => $fractions);
    }

    return array('prices' => $prices, 'refused' => false, 'too_large' => false, 'rounded' => $rounded);
}

// The column name an import file's heading stands for: trimmed, lower-cased
// (UTF-8) and with each run of spaces or dashes read as one underscore, so
// "Price", " PRICE " and "Short Description" match price and
// short_description. Used by the products and campaign profile importers.
function pg_import_heading($heading)
{
    $heading = mb_strtolower(trim((string) $heading), 'UTF-8');

    return (string) preg_replace('/[\s\-]+/u', '_', $heading);
}

// The products column a fixed heading of a products file stands for, read
// with pg_import_heading(), or false when the heading is no fixed one. The
// headings custom_field_1 to custom_field_4 always mean the custom fields,
// whatever the site labels them. compare_at_price, hs_code and
// origin_country are listed whether or not the table has them yet; the
// importer leaves them out until it does. A custom field's label is matched
// only when the heading is none of these (convert_column_name()), and the
// export writes a custom field whose label is one of them under
// custom_field_<n> (pg_products_export_custom_heading()), so an exported
// file comes back whole. The weight and the sizes may name their unit
// ("Weight (kg)", pg_measure_heading()); one that names an unknown unit is
// no fixed heading.
function pg_products_import_fixed_column($heading)
{
    static $map = array(
        'name' => 'name',
        'enabled' => 'enabled',
        'short_description' => 'short_description',
        'full_description' => 'full_description',
        'details' => 'details',
        'code' => 'code',
        'keywords' => 'keywords',
        'image_name' => 'image_name',
        'price' => 'price',
        'taxable' => 'taxable',
        'tax_rate' => 'tax_rate',
        'on_behalf' => 'on_behalf',
        'selection_type' => 'selection_type',
        'default_quantity' => 'default_quantity',
        'minimum_quantity' => 'minimum_quantity',
        'maximum_quantity' => 'maximum_quantity',
        'maximum_quantity_scope' => 'maximum_quantity_scope',
        'maximum_quantity_days' => 'maximum_quantity_days',
        'address_name' => 'address_name',
        'title' => 'title',
        'meta_description' => 'meta_description',
        'meta_keywords' => 'meta_keywords',
        'inventory' => 'inventory',
        'inventory_quantity' => 'inventory_quantity',
        'backorder' => 'backorder',
        'out_of_stock_message' => 'out_of_stock_message',
        'required_product_id' => 'required_product',
        'form' => 'form',
        'form_name' => 'form_name',
        'form_label_column_width' => 'form_label_column_width',
        'form_quantity_type' => 'form_quantity_type',
        'shippable' => 'shippable',
        'weight' => 'weight',
        'primary_weight_points' => 'primary_weight_points',
        'secondary_weight_points' => 'secondary_weight_points',
        'length' => 'length',
        'width' => 'width',
        'height' => 'height',
        'container_required' => 'container_required',
        'preparation_time' => 'preparation_time',
        'free_shipping' => 'free_shipping',
        'extra_shipping_cost' => 'extra_shipping_cost',
        'commissionable' => 'commissionable',
        'commission_rate_limit' => 'commission_rate_limit',
        'order_receipt_message' => 'order_receipt_message',
        'order_receipt_bcc_email_address' => 'order_receipt_bcc_email_address',
        'email_page_id' => 'email_page',
        'email_bcc_email_address' => 'email_bcc',
        'recurring' => 'recurring',
        'recurring_schedule_editable_by_customer' => 'recurring_schedule_editable_by_customer',
        'recurring_days_before_start' => 'start',
        'recurring_number_of_payments' => 'number_of_payments',
        'recurring_payment_period' => 'payment_period',
        'recurring_profile_disabled_perform_actions' => 'recurring_profile_disabled_perform_actions',
        'recurring_profile_disabled_expire_membership' => 'recurring_profile_disabled_expire_membership',
        'recurring_profile_disabled_revoke_private_access' => 'recurring_profile_disabled_revoke_private_access',
        'recurring_profile_disabled_email' => 'recurring_profile_disabled_email',
        'recurring_profile_disabled_email_subject' => 'recurring_profile_disabled_email_subject',
        'recurring_profile_disabled_email_page_id' => 'recurring_profile_disabled_email_page_id',
        'recurring_sage_group_id' => 'sage_group_id',
        'contact_group_id' => 'contact_group_id',
        'membership_renewal' => 'membership_renewal',
        'grant_private_access' => 'grant_private_access',
        'private_folder_id' => 'private_folder',
        'private_days' => 'private_days',
        'access_when_paid' => 'access_when_paid',
        'proof_required' => 'proof_required',
        'withdrawal_exempt' => 'withdrawal_exempt',
        'content_amount' => 'content_amount',
        'content_unit' => 'content_unit',
        'start_page_id' => 'send_to_page',
        'reward_points' => 'reward_points',
        'gift_card' => 'gift_card',
        'gift_card_email_subject' => 'gift_card_email_subject',
        'gift_card_email_format' => 'gift_card_email_format',
        'gift_card_email_body' => 'gift_card_email_body',
        'gift_card_email_page_id' => 'gift_card_email_page_id',
        'submit_form' => 'submit_form',
        'submit_form_custom_form_page_id' => 'submit_form_custom_form_page_id',
        'submit_form_create' => 'submit_form_create',
        'submit_form_update' => 'submit_form_update',
        'submit_form_update_where_field' => 'submit_form_update_where_field',
        'submit_form_update_where_value' => 'submit_form_update_where_value',
        'submit_form_quantity_type' => 'submit_form_quantity_type',
        'add_comment' => 'add_comment',
        'add_comment_page_id' => 'add_comment_page_id',
        'add_comment_message' => 'add_comment_message',
        'add_comment_name' => 'add_comment_name',
        'add_comment_only_for_submit_form_update' => 'add_comment_only_for_submit_form_update',
        'notes' => 'notes',
        'google_product_category' => 'google_product_category',
        'gtin' => 'gtin',
        'brand' => 'brand',
        'mpn' => 'mpn',
        'compare_at_price' => 'compare_at_price',
        'hs_code' => 'hs_code',
        'origin_country' => 'origin_country',
        'custom_field_1' => 'custom_field_1',
        'custom_field_2' => 'custom_field_2',
        'custom_field_3' => 'custom_field_3',
        'custom_field_4' => 'custom_field_4',
    );

    $name = pg_import_heading($heading);

    if (isset($map[$name])) {
        return $map[$name];
    }

    $measure = pg_measure_heading($heading);

    return (($measure !== null) && ($measure['unit'] !== null)) ? $measure['field'] : false;
}

// The mark a products workbook ends a cut cell with. Excel holds at most
// 32,767 characters in a cell, so the Catalog Manager's .xlsx cuts a longer
// value and ends it with this; Import Products never writes a value that
// carries it. Fixed and never translated: a file exported in one language
// is imported in another.
define('PG_PRODUCTS_FILE_CUT_MARK', '[Pinegrap: cut at 32767 characters]');

// The positions among $positions whose cell carries PG_PRODUCTS_FILE_CUT_MARK.
// Pure.
function pg_products_import_cut_positions($row, $positions)
{
    $cut = array();

    foreach ((array) $positions as $position) {
        if (isset($row[$position]) && (strpos((string) $row[$position], PG_PRODUCTS_FILE_CUT_MARK) !== false)) {
            $cut[] = $position;
        }
    }

    return $cut;
}

/**
 * The heading row of a product import, read into the three lists the import
 * loop uses. column_names is indexed by the file's column position, so
 * ${name}_key and every array_search() over it point at the row cell of that
 * column: a submit form column (sfc_/sfu_) and an unknown heading hold their
 * place as false. A submit form column left out of the list moved every
 * column after it one cell to the left, and a file with sfc_ columns first
 * stored a form value as the product name.
 *
 * @param array    $headings the file's first row
 * @param callable $convert  heading to products column, or false
 * @return array column_names, submit_form_fields, unknown_headings
 */
function pg_products_import_headings($headings, $convert)
{
    $column_names = array();
    $submit_form_fields = array();
    $unknown_headings = array();

    foreach (array_values((array) $headings) as $position => $heading) {
        $heading = (string) $heading;
        $prefix = substr($heading, 0, 4);

        if (($prefix == 'sfc_') || ($prefix == 'sfu_')) {
            $field_name = (string) substr($heading, 4);

            if ($field_name != '') {
                $submit_form_fields[] = array(
                    'name' => $field_name,
                    'action' => ($prefix == 'sfc_') ? 'create' : 'update',
                    'column' => $position);
            }

            $column_names[$position] = false;
            continue;
        }

        $column_name = call_user_func($convert, $heading);
        $column_names[$position] = $column_name;

        if ($column_name === false) {
            $unknown_headings[] = $heading;
        }
    }

    return array(
        'column_names' => $column_names,
        'submit_form_fields' => $submit_form_fields,
        'unknown_headings' => $unknown_headings);
}

// The text of one column of a CSV row: '' when the file has no such column
// (null, or false from array_search()) or the row ends before it.
function pg_products_import_row_value($row, $key)
{
    if (($key === null) || ($key === false) || !isset($row[$key])) {
        return '';
    }

    return (string) $row[$key];
}

/**
 * A weight, dimension or commission rate limit cell of a product import, as
 * the column stores it, read as the product screen reads the box (needs
 * product_builder.php): either separator, so "0,125" from a ';' CSV is
 * 0.1250 and an exported "0.1250" loads the same. weight, length, width and
 * height (decimal(12,4) unsigned) keep four places; commission_rate_limit
 * goes through pg_pb_commission_rate_from_input(). Written raw, the
 * non-strict session cut the cell at the comma (0,125 became 0.0000).
 * A weight or dimension whose heading names a unit is converted from it;
 * without one the figure is the pounds or inches the column keeps.
 * null for any other column.
 *
 * @param string $column_name products column
 * @param mixed  $value
 * @param string $unit        the unit the heading names, '' for none
 * @return string|null
 */
function pg_products_import_decimal_cell($column_name, $value, $unit = '')
{
    if (in_array($column_name, array('weight', 'length', 'width', 'height'), true)) {
        $cell = trim((string) $value);

        // A spreadsheet writes a very small or large number with an exponent
        // ("1E-3"); the screen's reader would drop the "E" and read 13.
        $number = preg_match('/^\d+(\.\d+)?[eE][+-]?\d+$/', $cell) ? (float) $cell : pg_pb_decimal_from_input($cell);

        if ($unit !== '') {
            $number = pg_measure_from_unit($number, $column_name, $unit);
        }

        return number_format(round($number, 4), 4, '.', '');
    }

    if ($column_name === 'commission_rate_limit') {
        return pg_pb_commission_rate_from_input($value);
    }

    return null;
}

/**
 * Why a product import row is left out for one of its weight, length,
 * width, height or commission_rate_limit cells, or '' when none refuses it.
 * $decimal_positions maps those columns to their position in the row. A
 * number is digits with "." or "," as decimal point or grouping (spaces
 * group too: "1 234,5"), or a spreadsheet's exponent form; an empty cell
 * leaves the column as it is. Words, a unit ("1,5 kg") or a minus sign
 * (the columns are unsigned) are 'not_number'; weight and dimensions above
 * decimal(12,4)'s top are 'too_large': the non-strict session would store 0
 * or the top without a word. A commission rate above 999.99 is held to it,
 * as on the product screen. The first refused cell gives the reason.
 *
 * @param array $row
 * @param array $decimal_positions column => position
 * @param array $units             column => the unit its heading names
 * @return string  '', 'not_number' or 'too_large'
 */
function pg_products_import_row_decimals_problem($row, $decimal_positions, $units = array())
{
    foreach ($decimal_positions as $decimal_column => $decimal_position) {
        $cell = str_replace(' ', '', trim(pg_products_import_row_value($row, $decimal_position)));

        if ($cell === '') {
            continue;
        }

        if (!preg_match('/^\d+(\.\d+)?[eE][+-]?\d+$/', $cell)
            && !preg_match('/^[0-9.,]*[0-9][0-9.,]*$/', $cell)) {
            return 'not_number';
        }

        if (($decimal_column !== 'commission_rate_limit')
            && ((float) pg_products_import_decimal_cell($decimal_column, $cell, $units[$decimal_column] ?? '') > 99999999.9999)) {
            return 'too_large';
        }
    }

    return '';
}

/**
 * Whether a product import row's name or short description is longer than
 * its varchar(100) column. The non-strict session would cut it without a
 * word, and the name is the key the next import finds the product by: a cut
 * name never matches the file's again, so every import added another
 * product. Counted in characters, as the column counts them.
 *
 * @param array $row
 * @param array $text_positions column => position
 * @return bool
 */
function pg_products_import_row_text_too_long($row, $text_positions)
{
    foreach ($text_positions as $text_position) {
        if (mb_strlen(pg_products_import_row_value($row, $text_position), 'UTF-8') > 100) {
            return true;
        }
    }

    return false;
}

/**
 * Why a product import's stock quantity cell that is not a whole count of
 * zero or more (pg_products_mass_quantity_value() gave null) is refused:
 * 'not_whole' for a number with a fraction or a minus sign ("1,5", "-3"),
 * read with the separators pg_normalize_amount() reads, 'not_number' for
 * anything else ("ten", "5 pcs").
 *
 * @param mixed $cell
 * @return string  'not_whole' or 'not_number'
 */
function pg_products_import_quantity_refusal($cell)
{
    return is_numeric(pg_normalize_amount(trim((string) $cell))) ? 'not_whole' : 'not_number';
}

/**
 * The quantity of a barcode stock scan (barcode_increase_inventory.php,
 * barcode_decrease_inventory.php): a whole count from 1 to 1000000, read the
 * panel's way (pg_normalize_amount()), or null. The screen's method gives the
 * direction, so a minus sign is refused, and so is a fraction: the stock
 * column is an integer.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_barcode_scan_quantity($value)
{
    if (!is_scalar($value) || is_bool($value)) {
        return null;
    }

    $value = trim((string) $value);

    if (($value === '') || (strpos($value, '-') === 0)) {
        return null;
    }

    $value = pg_normalize_amount($value);

    if (!is_numeric($value) || ((float) $value != floor((float) $value)) || ((float) $value < 1) || ((float) $value > 1000000)) {
        return null;
    }

    return (int) $value;
}

/**
 * Which product a scanned code moves, from the product carrying it as a
 * barcode and the product whose product code (products.name) it is: the
 * barcode's, else the code's, which older labels carry. A code that is a
 * barcode of one product and the code of another moves neither (null): taking
 * the barcode silently moved the stock of the wrong product.
 *
 * @param int $barcode_of the product carrying the code as a barcode, 0 for none
 * @param int $code_of    the product whose code it is, 0 for none
 * @return int|null the product id, 0 for none, null when they are two products
 */
function pg_barcode_scan_choice($barcode_of, $code_of)
{
    $barcode_of = (int) $barcode_of;
    $code_of = (int) $code_of;

    if ($barcode_of && $code_of && ($barcode_of !== $code_of)) {
        return null;
    }

    return $barcode_of ? $barcode_of : $code_of;
}

/**
 * The product a scan on the barcode stock screens moves
 * (barcode_increase_inventory.php, barcode_decrease_inventory.php), or why
 * none is moved (pg_barcode_scan_choice()). A code that is neither a barcode
 * nor a product code is looked for as the products' GTIN and MPN
 * (pg_whole_code_product()): the number printed on the goods is kept there.
 *
 * @param string $code  the scanned code
 * @param bool   $whole false leaves the GTIN and MPN to the caller
 * @return array 'id' => int (0 when no product has the code),
 *               'refusal' => string ('' unless the code is two products')
 */
function pg_barcode_scan_product($code, $whole = true)
{
    // A typed code with a blank around it is the same code, as the counter
    // sale screen reads it.
    $code = is_scalar($code) ? trim((string) $code) : '';

    $barcode_of = (int) db_value("SELECT product_id FROM product_barcodes WHERE barcode = '" . e($code) . "' LIMIT 1");

    // Another product than the barcode's, so a product whose own code is its
    // barcode is not taken for two.
    $code_of = (int) db_value(
        "SELECT id FROM products
        WHERE (name = '" . e($code) . "')" . ($barcode_of ? " AND (id != '" . e($barcode_of) . "')" : '') . "
        LIMIT 1");

    $id = pg_barcode_scan_choice($barcode_of, $code_of);

    if (($id === 0) && $whole) {
        return pg_whole_code_product($code);
    }

    if ($id !== null) {
        return array('id' => $id, 'refusal' => '');
    }

    $holder = db_item("SELECT id, short_description FROM products WHERE id = '" . e($barcode_of) . "'");

    return array('id' => 0, 'refusal' => lang(array(
        'string' => '{var:1} is a barcode of {var:2} and the product code of another product. Change one of them, then scan again.',
        'vars' => array($code, pg_product_holder_label($holder ? $holder : array('id' => $barcode_of))))));
}

/**
 * The product among those a whole code names: the one there is, 0 for none,
 * null for more than one, as nothing says which of them was meant. Pure.
 *
 * @param array $ids product ids
 * @return int|null
 */
function pg_whole_code_choice(array $ids)
{
    if (count($ids) > 1) {
        return null;
    }

    return $ids ? (int) reset($ids) : 0;
}

/**
 * The product whose ID / SKU, MPN, GTIN or barcode is the scanned code, its
 * signs aside (pg_product_search_whole_sql()), or why none is taken. Asked
 * once the exact barcode and product code found nothing. A product in the
 * Recycle Bin is not looked at.
 *
 * @param string $code the scanned code
 * @return array 'id' => int (0 when no product has the code),
 *               'refusal' => string ('' unless several products have it)
 */
function pg_whole_code_product($code)
{
    $code = is_scalar($code) ? trim((string) $code) : '';

    if ($code === '') {
        return array('id' => 0, 'refusal' => '');
    }

    $id = pg_whole_code_choice((array) db_values(
        "SELECT products.id FROM products
        WHERE " . pg_product_search_whole_sql($code) . pg_catalog_bin_live_sql('products') . "
        ORDER BY products.id
        LIMIT 2"));

    if ($id !== null) {
        return array('id' => $id, 'refusal' => '');
    }

    return array('id' => 0, 'refusal' => lang(array(
        'string' => 'More than one product has the code {var:1}. Correct the GTIN or MPN of one of them, then scan again.',
        'vars' => array($code))));
}

/**
 * Whether an import file carries a column the marketplaces receive (price,
 * extra shipping, stock, tracking, the enabled flag or the content a unit
 * price is told for, which Merchant Center is sent), so the products it
 * updates are queued for them.
 *
 * @param array $column_names the file's column names
 * @return bool
 */
function pg_products_import_marketplace_columns($column_names)
{
    return (bool) array_intersect(array('price', 'extra_shipping_cost', 'inventory', 'inventory_quantity', 'enabled', 'content_amount', 'content_unit'), (array) $column_names);
}

/**
 * Sets the out-of-stock mark of a product the import has just written, by
 * the product screens' rule (pg_pb_apply_stock_flag(), product_builder.php,
 * which the caller loads): tracked with 0 in stock is marked, stamped only
 * on the way in. Read from the stored row, since a file may carry only one
 * of the tracking and stock columns, or an empty cell that keeps the column.
 *
 * @param int $product_id
 * @return void
 */
function pg_products_import_stock_flag($product_id)
{
    $product_id = (int) $product_id;
    $stored = db_item("SELECT inventory, inventory_quantity, out_of_stock FROM products WHERE id = '" . e($product_id) . "'");

    if (!$stored) {
        return;
    }

    $stock = array('inventory' => $stored['inventory'], 'inventory_quantity' => $stored['inventory_quantity']);
    pg_pb_apply_stock_flag($stock, $product_id);

    if (($stock['out_of_stock'] === (string) $stored['out_of_stock']) && !isset($stock['out_of_stock_timestamp'])) {
        return;
    }

    db("UPDATE products SET out_of_stock = '" . e($stock['out_of_stock']) . "'"
        . (isset($stock['out_of_stock_timestamp']) ? ", out_of_stock_timestamp = '" . e((int) $stock['out_of_stock_timestamp']) . "'" : '')
        . " WHERE id = '" . e($product_id) . "'");
}

/**
 * The product that already holds a product code (products.name, the
 * "Product ID / SKU" of the product screen), other than $except_id; null
 * while the code is free. Compared by the column's collation, as the external
 * API compares it (api_products_name_or_fail()): a case difference is the
 * same code. A product in the Recycle Bin still holds its code, since
 * restoring it brings the code back.
 *
 * Another product's barcode holds the code too ('barcode' => '1'): a scan
 * resolves a barcode before a product code (pg_barcode_scan_product()), so
 * the two would be one label for two products.
 *
 * @param string $name
 * @param int    $except_id the product being edited
 * @param bool   $barcodes  false: product codes only (a barcode's own check)
 * @return array|null id, name, short_description, recycled ('0' or '1'),
 *                    barcode ('1' when the code is that product's barcode)
 */
function pg_product_name_holder($name, $except_id = 0, $barcodes = true)
{
    $name = trim((string) $name);

    if ($name === '') {
        return null;
    }

    $recycled = pg_catalog_bin_ready() ? "products.recycled" : "'0'";
    $except = ((int) $except_id > 0) ? " AND (products.id != '" . e((int) $except_id) . "')" : '';

    $holder = db_item(
        "SELECT products.id, products.name, products.short_description, " . $recycled . " AS recycled, '0' AS barcode
        FROM products
        WHERE (products.name = '" . e($name) . "')" . $except . "
        LIMIT 1");

    if (!$holder && $barcodes) {
        $holder = db_item(
            "SELECT products.id, products.name, products.short_description, " . $recycled . " AS recycled, '1' AS barcode
            FROM product_barcodes
            INNER JOIN products ON products.id = product_barcodes.product_id
            WHERE (product_barcodes.barcode = '" . e($name) . "')" . $except . "
            LIMIT 1");
    }

    return $holder ? $holder : null;
}

/**
 * The first code written twice among $names, compared case aside as the
 * catalogue compares them; '' when every code is different. Empty rows are
 * not codes.
 *
 * @param array $names
 * @return string
 */
function pg_product_names_repeated($names)
{
    $seen = array();

    foreach ($names as $name) {
        $name = trim((string) $name);

        if ($name === '') {
            continue;
        }

        $key = mb_strtolower($name, 'UTF-8');

        if (isset($seen[$key])) {
            return $name;
        }

        $seen[$key] = true;
    }

    return '';
}

/**
 * What the product screen says about a code another product holds: the code
 * and the product, by its title, else by its number, and whether the code is
 * that product's code or its barcode. With $html the values are escaped for a
 * page.
 *
 * @param string $name   the code as typed
 * @param array  $holder pg_product_name_holder()
 * @param bool   $html
 * @return string
 */
function pg_product_name_taken_text($name, $holder, $html = false)
{
    $vars = array((string) $name, pg_product_holder_label($holder));

    if ($html) {
        $vars = array_map('h', $vars);
    }

    if (!empty($holder['barcode'])) {
        return lang(array(
            'string' => !empty($holder['recycled'])
                ? 'The product code {var:1} is already a barcode of {var:2}, which is in the Recycle Bin. Restore it and change its barcode, or delete it for good.'
                : 'The product code {var:1} is already a barcode of {var:2}.',
            'vars' => $vars));
    }

    return lang(array(
        'string' => !empty($holder['recycled'])
            ? 'The product code {var:1} is already used by {var:2}, which is in the Recycle Bin. Restore it and change its code, or delete it for good.'
            : 'The product code {var:1} is already used by {var:2}.',
        'vars' => $vars));
}

/**
 * Why a barcode cannot be given to a product: it is the product code of
 * $holder (pg_product_name_holder() without barcodes), so a scan of it would
 * move the wrong product.
 *
 * @param string $barcode
 * @param array  $holder  id, short_description, recycled
 * @param bool   $html    escaped for a page
 * @return string
 */
function pg_barcode_code_taken_text($barcode, $holder, $html = false)
{
    $vars = array((string) $barcode, pg_product_holder_label($holder));

    if ($html) {
        $vars = array_map('h', $vars);
    }

    return lang(array(
        'string' => !empty($holder['recycled'])
            ? 'The barcode {var:1} is the product code of {var:2}, which is in the Recycle Bin.'
            : 'The barcode {var:1} is the product code of {var:2}.',
        'vars' => $vars));
}

/**
 * A product named in a refusal: its short description, else #id.
 *
 * @param array $holder id, short_description
 * @return string
 */
function pg_product_holder_label($holder)
{
    $label = isset($holder['short_description']) ? trim((string) $holder['short_description']) : '';

    return ($label !== '') ? $label : '#' . (int) $holder['id'];
}

/**
 * The operator's "unavailable" copy for a product row, as the catalog detail
 * widget shows it: only when stock is tracked and nothing is left (a
 * back-orderable product included), and as inline text so it fits inside
 * the paragraph it is bound to. Empty otherwise.
 *
 * @param array $product row with inventory, inventory_quantity and
 *                       out_of_stock_message
 * @return string
 */
function pg_product_oos_notice($product)
{
    $tracked = !empty($product['inventory']);
    $qty     = (int)($product['inventory_quantity'] ?? 0);
    $copy    = (string)($product['out_of_stock_message'] ?? '');
    if (!$tracked || $qty > 0 || $copy === '') return '';
    return _pg_rich_text_to_inline($copy);
}

/**
 * The event places an order's lines hold, per date: a reservation line of an
 * event that takes reservations and limits its places, its quantity summed
 * on the date the places are counted on (pg_stock_notify_event_date()).
 * Nothing with tickets off or the calendars off: places return only with
 * tickets on (a cancel never gave them back before). Pure.
 *
 * @param array $lines     calendar_event_id, recurrence_number, quantity,
 *                         reservations, limit_reservations, recurrence,
 *                         separate_reservations
 * @param bool  $on        pg_event_tickets_on()
 * @param bool  $calendars whether the calendars are on
 * @return array list of array(calendar_event_id, recurrence_number, quantity)
 */
function pg_order_event_places(array $lines, $on, $calendars = true)
{
    if (!$on || !$calendars) {
        return array();
    }

    $places = array();

    foreach ($lines as $line) {
        $event_id = (int) ($line['calendar_event_id'] ?? 0);
        $quantity = (int) ($line['quantity'] ?? 0);

        if (($event_id <= 0) || ($quantity <= 0) || ((int) ($line['reservations'] ?? 0) !== 1) || ((int) ($line['limit_reservations'] ?? 0) !== 1)) {
            continue;
        }

        $date = pg_stock_notify_event_date($line, (int) ($line['recurrence_number'] ?? 0));
        $key = $event_id . ':' . $date;

        if (!isset($places[$key])) {
            $places[$key] = array($event_id, $date, 0);
        }

        $places[$key][2] += $quantity;
    }

    return array_values($places);
}

/**
 * An order's event lines as pg_order_event_places() reads them, with what
 * each got (places_taken, sold_places) and the places a piece of its kind
 * takes.
 *
 * @param int $order_id
 * @return array
 */
function pg_order_event_places_lines($order_id)
{
    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.calendar_event_id,
            order_items.product_id,
            order_items.recurrence_number,
            order_items.quantity,
            " . pg_order_places_taken_column() . ",
            calendar_events.reservations,
            calendar_events.limit_reservations,
            calendar_events.recurrence,
            calendar_events.separate_reservations
        FROM order_items
        INNER JOIN calendar_events ON calendar_events.id = order_items.calendar_event_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (order_items.calendar_event_id > 0)" . pg_order_item_active_sql());

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    return pg_reservation_lines_with_places((array) $lines);
}

/**
 * Whether a cancel or a restore moves event places now: tickets and the
 * calendars are on.
 *
 * @return bool
 */
function pg_order_event_places_on()
{
    return function_exists('pg_event_tickets_on') && pg_event_tickets_on() && defined('CALENDARS') && CALENDARS;
}

/**
 * Moves the places of an order's reservation lines (pg_order_event_places()).
 *
 * @param int        $order_id
 * @param string     $direction    give or take
 * @param array|null $units        order item id => units a restore takes
 *                                 places for
 *                                 (pg_order_event_places_restore_units());
 *                                 null for a cancel
 * @return array the dates moved, as array(calendar_event_id, recurrence_number)
 */
function pg_order_event_places_move($order_id, $direction, $units = null)
{
    $order_id = (int) $order_id;
    $on = pg_order_event_places_on();

    if (($order_id <= 0) || !$on) {
        return array();
    }

    $moved = array();

    // A restore takes line by line, as the completion did: each line keeps
    // the places it got now, beside those its refunds gave back.
    if ($direction !== 'give') {
        foreach (pg_order_event_places_restore_takes($order_id, (array) $units) as $take) {
            if (pg_reservation_spots_write($take['event_id'], $take['date'], 'retake', $take['places'], 0, $had, $take['order_item_id'], $take['refunded'])) {
                $moved[$take['event_id'] . ':' . $take['date']] = array($take['event_id'], $take['date']);
            }
        }

        return array_values($moved);
    }

    // Places a refunded return took gave themselves back with the refund
    // (pg_event_tickets_return_places()): only the rest moves here, and a
    // cancel gives back no more than the lines got.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    $asked = pg_order_event_places_lines($order_id);
    $lines = pg_reservation_lines_to_open($asked, pg_event_tickets_refunded_units($order_id));

    // A kind with a most per date opens with its pieces.
    $moved = pg_event_kind_dates_freed($asked);

    foreach (pg_order_event_places($lines, $on) as $place) {
        if (pg_reservation_spots_write($place[0], $place[1], 'give', $place[2], 0, $had, pg_reservation_giving_line($lines, $place)) && !in_array(array($place[0], $place[1]), $moved, true)) {
            $moved[] = array($place[0], $place[1]);
        }
    }

    return $moved;
}

/**
 * A cancelled order gives its event places back, with tickets on, and those
 * waiting for a freed date are mailed (pg_stock_notify_event_freed()). The
 * cancel's guarded status write lets this run once per cancellation.
 *
 * @param int $order_id
 * @return int the dates given places
 */
function pg_order_event_places_cancelled($order_id)
{
    // Noted either way: the restore takes only what this cancel gave back.
    pg_order_event_places_back_note($order_id, pg_order_event_places_on());

    $freed = pg_order_event_places_move($order_id, 'give');

    if ($freed && function_exists('pg_stock_notify_event_freed')) {
        pg_stock_notify_event_freed($freed);
    }

    return count($freed);
}

/**
 * A restored order takes its event places again, with tickets on, never
 * below 0: a place taken meanwhile by someone on the waiting list stays
 * theirs. Only the units whose places the cancel gave back, which the cancel
 * noted (pg_order_event_places_back_note()): an order cancelled with tickets
 * off kept its places and takes none when tickets were switched on before
 * the restore, and one sold with tickets off has no ticket to tell it by.
 * Without a note the tickets brought back say it, else the date's own count
 * (pg_order_event_places_over_units()). With tickets off nothing is taken.
 *
 * @param int   $order_id
 * @param array $tickets_back order item id => units whose ticket came back
 *                            (pg_order_event_tickets_restored_units())
 * @return int the dates taken from
 */
function pg_order_event_places_restored($order_id, array $tickets_back = array())
{
    $noted = pg_order_event_places_back_read($order_id);

    if ($noted !== null) {
        pg_order_event_places_back_forget($order_id);
    }

    if (!pg_order_event_places_on()) {
        if ($noted) {
            pg_order_event_places_none_held($order_id, $noted);
        }

        return 0;
    }

    $units = pg_order_event_places_restore_units($order_id, $noted, $tickets_back);

    return $units ? count(pg_order_event_places_move($order_id, 'take', $units)) : 0;
}

/**
 * The void event tickets of an order, per order line: order item id =>
 * units; empty before the tickets table exists.
 *
 * @param int $order_id
 * @return array
 */
function pg_order_event_tickets_void_units($order_id)
{
    if (((int) $order_id <= 0) || !function_exists('pg_event_tickets_ready') || !pg_event_tickets_ready()) {
        return array();
    }

    $units = array();

    foreach ((array) db_items("SELECT order_item_id, COUNT(*) AS units FROM event_tickets
        WHERE (order_id = '" . (int) $order_id . "') AND (state = 'void')
        GROUP BY order_item_id") as $row) {
        $units[(int) $row['order_item_id']] = (int) $row['units'];
    }

    return $units;
}

/**
 * The units per line whose ticket a restore brought back: void before less
 * void after (a unit a refunded return took is voided again and does not
 * count). Lines with none are left out. Pure.
 *
 * @param array $before order item id => void units before the restore
 * @param array $after  the same after it
 * @return array order item id => units
 */
function pg_order_event_tickets_restored_units(array $before, array $after)
{
    $back = array();

    foreach ($before as $order_item_id => $units) {
        $units = (int) $units - (int) ($after[$order_item_id] ?? 0);

        if ($units > 0) {
            $back[(int) $order_item_id] = $units;
        }
    }

    return $back;
}

/**
 * An order's reservation lines limited to the units a restore takes places
 * for: each quantity is no more than those units, 0 for a line
 * with none. Pure.
 *
 * @param array $lines        rows with order_item_id and quantity
 * @param array $tickets_back order item id => units
 * @return array
 */
function pg_order_event_places_ticketed_lines(array $lines, array $tickets_back)
{
    foreach ($lines as $index => $line) {
        $units = (int) ($tickets_back[(int) ($line['order_item_id'] ?? 0)] ?? 0);
        $lines[$index]['quantity'] = max(0, min((int) ($line['quantity'] ?? 0), $units));
    }

    return $lines;
}
