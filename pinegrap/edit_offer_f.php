<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Include-only: opened by its address, nothing has defined the constant.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Offer editor support: one screen owns the offer together with its rule row
// (offer_rules) and its action rows (offer_actions). The screen never asks the
// operator to name or reuse those rows; they are written here as part of the
// offer. Loaded by edit_offer.php (screen), view_offers.php (summary helpers)
// and api.php (action "offer_editor", JSON requests from offer_editor.js).
//
// The storefront side (apply_offers_to_cart(), validate_offer(), the pending
// offer screens) keeps reading the same tables in the same shape, so nothing
// in this file is needed at checkout time.

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_choice_search.php');

// An offer with no explicit end runs until this date. The list and the editor
// show such an offer as open-ended instead of printing the year 2099.
if (!defined('PG_OFFER_OPEN_END_DATE')) {
    define('PG_OFFER_OPEN_END_DATE', '2099-12-31');
}

/**
 * Whole days from $today until an offer's end date, never below 0; null for
 * an open-ended offer, which has no last day to count down to.
 *
 * @param string $end_date Y-m-d.
 * @param string $today    Y-m-d.
 * @return int|null
 */
function _pg_offer_days_left($end_date, $today)
{
    if ((string) $end_date === PG_OFFER_OPEN_END_DATE) {
        return null;
    }

    // Both dates are read as UTC midnights: in the site's zone a range that
    // crosses a clock change is an hour longer or shorter than its days.
    return max(0, (int) round((strtotime($end_date . ' 00:00:00 UTC') - strtotime($today . ' 00:00:00 UTC')) / 86400));
}

// ── Type registries ──────────────────────────────────────────────────────
//
// The "add condition" and "add result" menus in the editor are built from
// these two lists. offer_editor.js carries the same keys; a type that is
// missing on either side cannot be added or saved, so the two lists are kept
// in the same order on purpose.

function _pg_offer_condition_types()
{
    $types = array(
        'subtotal' => array(
            'label' => lang('Cart subtotal is at least'),
            'icon'  => 'bi-funnel'),
        'products' => array(
            'label' => lang('Cart contains one of these products'),
            'icon'  => 'bi-box-seam'));
    // A condition about the customer needs the table the upgrade creates; a
    // site that has not run it yet is not offered a row it cannot save.
    if (_pg_offer_conditions_table()) {
        $types['product group'] = array(
            'label' => lang('Cart contains a product from these groups'),
            'icon'  => 'bi-collection');
        $types['cart quantity'] = array(
            'label' => lang('Cart holds at least this many items'),
            'icon'  => 'bi-123');
        $types['new customer'] = array(
            'label' => lang('The customer is new'),
            'icon'  => 'bi-person-plus');
        $types['usage limit'] = array(
            'label' => lang('Limit how often the offer is used'),
            'icon'  => 'bi-hourglass-split');
        $types['contact group'] = array(
            'label' => lang('The customer is in the contact group'),
            'icon'  => 'bi-people');
    }
    return $types;
}

// The contact groups an offer can be for, by name, read once per request.
// before_payment: a product on sale puts its buyer into the group with the
// order, also one that is not paid yet.
function _pg_offer_contact_groups()
{
    static $cache = null;
    if ($cache === null) {
        $cache = array();
        $early = pg_schema_has('products', 'access_when_paid')
            ? array_map('intval', (array) db_values("SELECT DISTINCT contact_group_id FROM products WHERE (contact_group_id > 0) AND (access_when_paid = 0) AND (enabled = 1)"))
            : array();
        foreach ((array) db_items("SELECT id, name FROM contact_groups ORDER BY name") as $row) {
            $cache[] = array(
                'id'             => (int) $row['id'],
                'name'           => (string) $row['name'],
                'before_payment' => in_array((int) $row['id'], $early, true) && !pg_audience_group_is_dynamic($row['id']));
        }
    }
    return $cache;
}

// A contact group's name, '' for one that no longer exists.
function _pg_offer_contact_group_label($group_id)
{
    foreach (_pg_offer_contact_groups() as $group) {
        if ($group['id'] == (int) $group_id) {
            return $group['name'];
        }
    }
    return '';
}

// The editor's shape of a stored "contact group" row: int_value is the group.
function _pg_offer_contact_group_condition($row)
{
    return array('type' => 'contact group', 'group_id' => max(0, (int) $row['int_value']));
}

// offer_actions.discount_product_group_id arrived with 2026.4.4 too. A site
// that is behind keeps every existing action working; only the group target is
// out of reach, and the editor hides it rather than losing it on save.
function _pg_offer_group_discount_column()
{
    static $exists = null;
    if ($exists === null) {
        $exists = pg_schema_has('offer_actions', 'discount_product_group_id');
    }
    return $exists;
}

// "<cents>:<percent>,<cents>:<percent>" - the shape pg_offer_tiers() reads at
// checkout. Kept sorted from the cheapest rung up, which is how the editor
// lists them.
function _pg_offer_tiers_parse($text)
{
    $tiers = array();
    foreach (explode(',', (string) $text) as $pair) {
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
    usort($tiers, function ($a, $b) {
        return ($a['min'] == $b['min']) ? 0 : (($a['min'] < $b['min']) ? -1 : 1);
    });
    return $tiers;
}

function _pg_offer_tiers_text($tiers)
{
    $parts = array();
    foreach ($tiers as $tier) {
        $parts[] = ((int) $tier['min']) . ':' . ((int) $tier['percent']);
    }
    return implode(',', $parts);
}

// The ladder of the offer's order discount, or an empty list.
function _pg_offer_action_tiers($actions)
{
    foreach ($actions as $action) {
        if (($action['type'] == 'discount order') && !empty($action['tiers'])) {
            return $action['tiers'];
        }
    }
    return array();
}

// The editor's actions with the offer's ladder handed to the order discount
// it belongs to: the first one in percent. Checkout reads the ladder for a
// percentage only (pg_offer_order_discount_value()), and the editor saves it
// only from one (_pg_offer_validate()); given to an amount discount listed
// first, it showed on that row, the percent row read as a flat rate, and the
// next save dropped the ladder.
function _pg_offer_actions_with_tiers($actions, $tiers)
{
    if (!$tiers) {
        return $actions;
    }
    foreach ($actions as $i => $action) {
        if (($action['type'] == 'discount order') && ($action['unit'] == 'percent')) {
            $actions[$i]['tiers'] = $tiers;
            break;
        }
    }
    return $actions;
}

// The third target for a product discount arrived with the same upgrade.
function _pg_offer_target_column()
{
    static $exists = null;
    if ($exists === null) {
        $exists = pg_schema_has('offer_actions', 'discount_product_target');
    }
    return $exists;
}

// offer_conditions arrived with 2026.4.4; everything that touches it asks here
// first so an installation that is behind keeps working.
function _pg_offer_conditions_table()
{
    static $exists = null;
    if ($exists === null) {
        $exists = pg_schema_has('offer_conditions');
    }
    return $exists;
}

// What "new" is allowed to mean. The keys are stored in
// offer_conditions.text_value.
function _pg_offer_new_customer_modes()
{
    return array(
        'no_orders'  => lang('has never ordered'),
        'registered' => lang('registered within the last {var:1} day(s)'),
        'both'       => lang('has never ordered and registered within the last {var:1} day(s)'));
}

// Keys are the offer_actions.type enum values, so the wire format and the
// database use the same word for a type.
function _pg_offer_action_types()
{
    return array(
        'discount order' => array(
            'label' => lang('Discount on the order'),
            'icon'  => 'bi-cart3',
            'units' => array('percent', 'amount')),
        'discount product' => array(
            'label' => lang('Discount on a product'),
            'icon'  => 'bi-percent',
            'units' => array('percent', 'amount')),
        'add product' => array(
            'label' => lang('Add a gift product'),
            'icon'  => 'bi-gift',
            'units' => array('percent', 'amount')),
        'discount shipping' => array(
            'label' => lang('Discount on shipping'),
            'icon'  => 'bi-truck',
            'units' => array('percent')));
}

function _pg_offer_action_icon($type)
{
    $types = _pg_offer_action_types();
    return isset($types[$type]) ? $types[$type]['icon'] : 'bi-question';
}

// ── Reference data for the pickers ───────────────────────────────────────

// products.name is the code the operator types (SKU); the storefront prints
// short_description. The picker shows both, the summaries use the printed one.
//
// Products in the Recycle Bin stay on the list, flagged: an offer that already
// names one still has to say which product it is, and its editor keeps the
// choice; the search of its product lists (_pg_offer_product_search()) does
// not offer them for a new choice.
//
// $ids: only these products; the editor's page carries no more than the
// offer names.
function _pg_offer_products($ids = null)
{
    if (is_array($ids)) {
        $ids = array_unique(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return array();
        }
    }
    $rows = db_items(
        "SELECT id, name, short_description, enabled, price, " . (pg_catalog_bin_ready() ? "recycled" : "'0' AS recycled") . "
        FROM products" . (is_array($ids) ? "
        WHERE id IN (" . implode(',', $ids) . ")" : "") . "
        ORDER BY short_description, name");
    $products = array();
    if ($rows) {
        foreach ($rows as $row) {
            $products[] = array(
                'id'       => (int) $row['id'],
                'code'     => (string) $row['name'],
                'label'    => (trim((string) $row['short_description']) != '') ? (string) $row['short_description'] : (string) $row['name'],
                'enabled'  => (int) $row['enabled'],
                'recycled' => (int) $row['recycled'],
                'price'    => (int) $row['price']);
        }
    }
    return $products;
}

// The products an offer's state names, in its conditions and its results.
function _pg_offer_named_product_ids($state)
{
    $ids = array();
    foreach ((array) $state['conditions'] as $condition) {
        if ($condition['type'] == 'products') {
            $ids = array_merge($ids, $condition['product_ids']);
        }
    }
    foreach ((array) $state['actions'] as $action) {
        $ids[] = $action['product_id'];
    }
    return array_values(array_unique(array_filter(array_map('intval', $ids))));
}

// The first product of the list by name, which the "Buy X, get Y free"
// template of a new offer starts with; 0 in an empty catalogue.
function _pg_offer_first_product_id()
{
    return (int) db_value(
        "SELECT id FROM products
        WHERE 1" . pg_catalog_bin_live_sql('products') . "
        ORDER BY short_description, name
        LIMIT 1");
}

// What a product list of the editor finds for the typed text
// (pg_product_choice_ids()). 'text' is the line the list shows; the rest is
// what the editor keeps of a product it names (_pg_offer_products()).
function _pg_offer_product_search($q)
{
    $ids = pg_product_choice_ids($q);
    // Read back by name, put in the order found.
    $found = array_fill_keys($ids, null);
    foreach (_pg_offer_products($ids) as $product) {
        $product['text'] = $product['label'] . (($product['code'] !== '') ? ' · ' . $product['code'] : '')
            . ($product['enabled'] ? '' : ' [' . lang('DISABLED') . ']');
        $found[$product['id']] = $product;
    }
    return array_values(array_filter($found));
}

// Product groups are the catalogue's own categories, and they nest. The label
// carries the path ("Mobilya › Sandalyeler") so two groups with the same name
// under different parents can be told apart in the picker.
function _pg_offer_product_groups()
{
    // The list screen asks for a label once per group per offer, so the tree is
    // built once per request rather than on every call.
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $rows = db_items("SELECT id, name, parent_id FROM product_groups ORDER BY sort_order, name");
    if (!$rows) {
        $cache = array();
        return $cache;
    }
    $names = array();
    $parents = array();
    foreach ($rows as $row) {
        $names[(int) $row['id']] = (string) $row['name'];
        $parents[(int) $row['id']] = (int) $row['parent_id'];
    }
    $groups = array();
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $path = array($names[$id]);
        $parent = $parents[$id];
        // A group that points at itself or at a missing parent would loop; the
        // guard counts the hops instead of trusting the data.
        $hops = 0;
        while (($parent > 0) && isset($names[$parent]) && ($hops < 10)) {
            array_unshift($path, $names[$parent]);
            $parent = $parents[$parent];
            $hops++;
        }
        $groups[] = array(
            'id'    => $id,
            'name'  => $names[$id],
            'label' => implode(' › ', $path));
    }
    // The panel language's order: strcasecmp() compares bytes, so Ç, Ş, Ü
    // and İ came after Z.
    usort($groups, function ($a, $b) {
        return pg_geo_label_compare($a['label'], $b['label']);
    });
    $cache = $groups;
    return $cache;
}

// The product groups as the editor lists them, each with how many products on
// sale an offer on it reaches ('reach'): those of the group and of every group
// under it, as the cart counts them (pg_offer_products_by_group()).
function _pg_offer_product_groups_with_reach()
{
    $groups = _pg_offer_product_groups();
    $by_group = pg_offer_products_by_group(array_column($groups, 'id'));
    $on_sale = array_flip(array_map('intval', (array) db_values("SELECT id FROM products WHERE enabled = '1'")));
    foreach ($groups as $index => $group) {
        $groups[$index]['reach'] = count(array_intersect_key(array_flip($by_group[$group['id']] ?? array()), $on_sale));
    }
    return $groups;
}

// $full picks the path ("Shop › Chairs"), which is what the picker
// shows; the chips and the summary sentence use the short name instead, or a
// condition naming five groups fills the row.
function _pg_offer_group_label($group_id, $full = false)
{
    foreach (_pg_offer_product_groups() as $group) {
        if ($group['id'] == $group_id) {
            return $full ? $group['label'] : $group['name'];
        }
    }
    return '';
}

function _pg_offer_shipping_methods()
{
    $rows = db_items("SELECT id, name, code, status FROM shipping_methods ORDER BY name");
    $methods = array();
    if ($rows) {
        foreach ($rows as $row) {
            $methods[] = array(
                'id'   => (int) $row['id'],
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
                // Checkout offers only enabled methods; the editor marks the rest.
                'enabled' => ((string) $row['status'] === 'enabled'));
        }
    }
    return $methods;
}

function _pg_offer_product_label($product_id, $products = null)
{
    if ($products === null) {
        $products = _pg_offer_products();
    }
    foreach ($products as $product) {
        if ($product['id'] == $product_id) {
            return $product['label'];
        }
    }
    return '';
}

// ── Load ─────────────────────────────────────────────────────────────────

// The conditions one offer_rules row holds, with the products it requires.
// Deleting a product takes it out of the rule's list, so a quantity with an
// empty list is a condition whose products are all gone: it comes back empty,
// for the operator to pick a product, and not as "no condition", which would
// give the offer to every cart on the next save. A rule without a products
// condition holds quantity 0. Pure.
function _pg_offer_rule_row_conditions($rule, $product_ids)
{
    $conditions = array();
    if ($rule['required_subtotal'] > 0) {
        $conditions[] = array(
            'type'   => 'subtotal',
            'amount' => (int) $rule['required_subtotal']);
    }
    if ($product_ids || pg_offer_rule_products_gone($rule['required_quantity'], $product_ids)) {
        $conditions[] = array(
            'type'        => 'products',
            'product_ids' => array_map('intval', (array) $product_ids),
            'quantity'    => (int) $rule['required_quantity']);
    }
    return $conditions;
}

// Returns the editor state for one offer, or false when it does not exist.
// The state is what offer_editor.js works on and what offer_save receives
// back; amounts are in cents, dates in Y-m-d.
function _pg_offer_load($offer_id)
{
    $offer = db_item("SELECT * FROM offers WHERE id = '" . e($offer_id) . "'");
    if (!$offer) {
        return false;
    }

    $rule = null;
    $product_ids = array();
    if ($offer['offer_rule_id'] > 0) {
        $rule = db_item("SELECT * FROM offer_rules WHERE id = '" . e($offer['offer_rule_id']) . "'");
        if ($rule) {
            $product_ids = db_values(
                "SELECT product_id FROM offer_rules_products_xref
                WHERE offer_rule_id = '" . e($rule['id']) . "'");
        }
    }

    $condition_rows = array();
    if (_pg_offer_conditions_table()) {
        $condition_rows = (array) db_items(
            "SELECT type, int_value, text_value
            FROM offer_conditions
            WHERE offer_id = '" . e($offer_id) . "'
            ORDER BY id");
    }

    $actions = array();
    foreach ((array) db_items(
        "SELECT offer_actions.*
        FROM offers_offer_actions_xref
        INNER JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id
        WHERE offers_offer_actions_xref.offer_id = '" . e($offer_id) . "'
        ORDER BY offer_actions.id") as $row) {
        $actions[] = _pg_offer_action_from_row($row);
    }

    return _pg_offer_state($offer, $rule, $product_ids, $condition_rows, $actions);
}

// The states of many offers, as array(offer id => what _pg_offer_load()
// returns for it): one query a table for all of them, so a list costs the
// same with one offer as with a hundred. $offers holds whole offers rows.
function _pg_offer_load_many($offers)
{
    $offer_ids = array();
    $rule_ids = array();
    foreach ($offers as $offer) {
        $offer_ids[(int) $offer['id']] = true;
        if ((int) $offer['offer_rule_id'] > 0) {
            $rule_ids[(int) $offer['offer_rule_id']] = true;
        }
    }
    if (!$offer_ids) {
        return array();
    }
    $in = '(' . implode(', ', array_keys($offer_ids)) . ')';

    $rules = array();
    $rule_products = array();
    if ($rule_ids) {
        $rule_in = '(' . implode(', ', array_keys($rule_ids)) . ')';
        foreach ((array) db_items("SELECT * FROM offer_rules WHERE id IN $rule_in") as $row) {
            $rules[(int) $row['id']] = $row;
        }
        if ($rules) {
            foreach ((array) db_items("SELECT offer_rule_id, product_id FROM offer_rules_products_xref WHERE offer_rule_id IN $rule_in") as $row) {
                $rule_products[(int) $row['offer_rule_id']][] = $row['product_id'];
            }
        }
    }

    $condition_rows = array();
    if (_pg_offer_conditions_table()) {
        foreach ((array) db_items("SELECT offer_id, type, int_value, text_value FROM offer_conditions WHERE offer_id IN $in ORDER BY id") as $row) {
            $condition_rows[(int) $row['offer_id']][] = $row;
        }
    }

    $action_rows = (array) db_items(
        "SELECT offers_offer_actions_xref.offer_id, offer_actions.*
        FROM offers_offer_actions_xref
        INNER JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id
        WHERE offers_offer_actions_xref.offer_id IN $in
        ORDER BY offer_actions.id");
    $shipping_ids = array();
    foreach ($action_rows as $row) {
        if ($row['type'] == 'discount shipping') {
            $shipping_ids[(int) $row['id']] = array();
        }
    }
    if ($shipping_ids) {
        foreach ((array) db_items(
            "SELECT offer_action_id, shipping_method_id FROM offer_actions_shipping_methods_xref
            WHERE offer_action_id IN (" . implode(', ', array_keys($shipping_ids)) . ")") as $row) {
            $shipping_ids[(int) $row['offer_action_id']][] = (int) $row['shipping_method_id'];
        }
    }
    $actions = array();
    foreach ($action_rows as $row) {
        $actions[(int) $row['offer_id']][] = _pg_offer_action_from_row($row, $shipping_ids[(int) $row['id']] ?? array());
    }

    $states = array();
    foreach ($offers as $offer) {
        $offer_id = (int) $offer['id'];
        $rule_id = (int) $offer['offer_rule_id'];
        $states[$offer_id] = _pg_offer_state(
            $offer,
            $rules[$rule_id] ?? null,
            $rule_products[$rule_id] ?? array(),
            $condition_rows[$offer_id] ?? array(),
            $actions[$offer_id] ?? array());
    }
    return $states;
}

// The editor state put together from the rows of one offer: its offers row,
// its offer_rules row (none: null) with the products that rule requires, its
// offer_conditions rows by id and its results (_pg_offer_action_from_row()).
function _pg_offer_state($offer, $rule, $product_ids, $condition_rows, $actions)
{
    $conditions = $rule ? _pg_offer_rule_row_conditions($rule, $product_ids) : array();
    foreach ($condition_rows as $row) {
        if ($row['type'] == 'product group') {
            $group_ids = array_values(array_filter(array_map('intval', explode(',', (string) $row['text_value']))));
            $conditions[] = array(
                'type'      => 'product group',
                'group_ids' => $group_ids,
                'quantity'  => ((int) $row['int_value'] > 0) ? (int) $row['int_value'] : 1);
        } elseif ($row['type'] == 'cart quantity') {
            $conditions[] = array(
                'type'     => 'cart quantity',
                'quantity' => ((int) $row['int_value'] > 0) ? (int) $row['int_value'] : 1);
        } elseif ($row['type'] == 'usage limit') {
            $conditions[] = array(
                'type'           => 'usage limit',
                'total_limit'    => max(0, (int) $row['int_value']),
                'customer_limit' => max(0, (int) $row['text_value']));
        } elseif ($row['type'] == 'new customer') {
            $conditions[] = array(
                'type' => 'new customer',
                'mode' => ($row['text_value'] != '') ? $row['text_value'] : 'no_orders',
                'days' => ((int) $row['int_value'] > 0) ? (int) $row['int_value'] : 30);
        } elseif ($row['type'] == 'contact group') {
            $conditions[] = _pg_offer_contact_group_condition($row);
        }
    }

    // The ladder belongs to the offer but is edited on the order-discount
    // row, so it is handed to the first one.
    $tiers = array();
    foreach ($condition_rows as $row) {
        if ($row['type'] == 'tiers') {
            $tiers = _pg_offer_tiers_parse($row['text_value']);
            break;
        }
    }
    $actions = _pg_offer_actions_with_tiers($actions, $tiers);

    $open_ended = ($offer['end_date'] == PG_OFFER_OPEN_END_DATE) && ($offer['start_date'] <= date('Y-m-d'));

    return array(
        'offer' => array(
            'id'                    => (int) $offer['id'],
            'code'                  => (string) $offer['code'],
            'description'           => (string) $offer['description'],
            'enabled'               => ($offer['status'] == 'enabled') ? 1 : 0,
            'require_code'          => (int) $offer['require_code'],
            'period'                => $open_ended ? 'open' : 'range',
            'start_date'            => (string) $offer['start_date'],
            'end_date'              => (string) $offer['end_date'],
            'only_apply_best_offer' => (int) $offer['only_apply_best_offer'],
            'scope'                 => ($offer['scope'] == 'recipient') ? 'recipient' : 'order',
            'multiple_recipients'   => (int) $offer['multiple_recipients'],
            'upsell' => array(
                'enabled'          => (int) $offer['upsell'],
                'message'          => (string) $offer['upsell_message'],
                'trigger_subtotal' => (int) $offer['upsell_trigger_subtotal'],
                'trigger_quantity' => (int) $offer['upsell_trigger_quantity'],
                'button_label'     => (string) $offer['upsell_action_button_label'],
                'page_id'          => (int) $offer['upsell_action_page_id'])),
        'conditions' => $conditions,
        'actions'    => $actions,
        'meta' => array(
            'user'      => (int) $offer['user'],
            'timestamp' => (int) $offer['timestamp']));
}

// An offer as the audit trail compares it: the editor's fields with its
// conditions and actions, without the last editor and modification time.
// An empty array when the offer is not there.
function _pg_offer_audit_state($offer_id)
{
    $state = _pg_offer_load($offer_id);
    if (!$state) {
        return array();
    }
    return array_merge($state['offer'], array(
        'conditions' => $state['conditions'],
        'actions'    => $state['actions']));
}

// One offer_actions row as the editor sees it: a value with a unit instead of
// a pair of amount/percentage columns. The storefront reads the amount column
// first (functions.php, apply_offers_to_cart), so a row with both filled shows
// its amount here and loses the percentage on the next save.
// $shipping_method_ids: the methods of a shipping discount when the caller has
// read them for many rows; null reads them here.
function _pg_offer_action_from_row($row, $shipping_method_ids = null)
{
    $action = array(
        'id'                  => (int) $row['id'],
        'type'                => (string) $row['type'],
        'value'               => 0,
        'unit'                => 'percent',
        'target'              => 'product',
        'product_id'          => 0,
        'group_id'            => 0,
        'repeat'              => false,
        'group'               => false,
        'quantity'            => 0,
        'tiers'               => array(),
        'shipping_method_ids' => array());
    switch ($row['type']) {
        case 'discount order':
            if ($row['discount_order_amount'] != 0) {
                $action['value'] = (int) $row['discount_order_amount'];
                $action['unit'] = 'amount';
            } else {
                $action['value'] = (int) $row['discount_order_percentage'];
            }
            break;
        case 'discount product':
            $action['product_id'] = (int) $row['discount_product_product_id'];
            // The column only exists after the 2026.4.4 upgrade; a row read
            // from an older schema has no group and stays on the product.
            $action['group_id'] = isset($row['discount_product_group_id']) ? (int) $row['discount_product_group_id'] : 0;
            $stored_target = isset($row['discount_product_target']) ? (string) $row['discount_product_target'] : '';
            if (pg_offer_action_target($row) == 'cheapest') {
                $action['target'] = 'cheapest';
                $action = array_merge($action, pg_offer_cheapest_options($row));
            } elseif (($stored_target == 'group') || ($action['group_id'] > 0)) {
                $action['target'] = 'group';
            }
            if ($row['discount_product_amount'] != 0) {
                $action['value'] = (int) $row['discount_product_amount'];
                $action['unit'] = 'amount';
            } else {
                $action['value'] = (int) $row['discount_product_percentage'];
            }
            break;
        case 'add product':
            $action['product_id'] = (int) $row['add_product_product_id'];
            $action['quantity'] = (int) $row['add_product_quantity'];
            if ($row['add_product_discount_amount'] != 0) {
                $action['value'] = (int) $row['add_product_discount_amount'];
                $action['unit'] = 'amount';
            } else {
                $action['value'] = (int) $row['add_product_discount_percentage'];
            }
            break;
        case 'discount shipping':
            $action['value'] = (int) $row['discount_shipping_percentage'];
            if ($shipping_method_ids === null) {
                $shipping_method_ids = db_values(
                    "SELECT shipping_method_id FROM offer_actions_shipping_methods_xref
                    WHERE offer_action_id = '" . e($row['id']) . "'");
            }
            $action['shipping_method_ids'] = $shipping_method_ids ? array_map('intval', $shipping_method_ids) : array();
            break;
    }
    return $action;
}

// A state for an offer that does not exist yet. With $template_of set the
// rows of that offer are copied in, ids dropped, so "duplicate" opens the
// editor unsaved: nothing is written until the operator presses Save.
function _pg_offer_new_state($template_of = 0)
{
    $state = array(
        'offer' => array(
            'id'                    => 0,
            'code'                  => '',
            'description'           => '',
            'enabled'               => 1,
            'require_code'          => 0,
            'period'                => 'open',
            'start_date'            => date('Y-m-d'),
            'end_date'              => PG_OFFER_OPEN_END_DATE,
            'only_apply_best_offer' => 1,
            'scope'                 => 'order',
            'multiple_recipients'   => 0,
            'upsell' => array(
                'enabled'          => 0,
                'message'          => '',
                'trigger_subtotal' => 0,
                'trigger_quantity' => 0,
                'button_label'     => '',
                'page_id'          => 0)),
        'conditions' => array(),
        'actions'    => array(),
        'meta'       => array('user' => 0, 'timestamp' => 0));
    if ($template_of > 0) {
        $source = _pg_offer_load($template_of);
        if ($source) {
            $state['offer'] = $source['offer'];
            $state['offer']['id'] = 0;
            $state['offer']['code'] = '';
            $state['conditions'] = $source['conditions'];
            $state['actions'] = $source['actions'];
            foreach ($state['actions'] as $key => $action) {
                $state['actions'][$key]['id'] = 0;
            }
            $state['meta']['duplicate_of'] = (int) $template_of;
        }
    }
    return $state;
}

// Everything the screen embeds for offer_editor.js: the state plus the
// reference lists and the few facts the editor shows in context (does another
// offer share this code, how many key codes hang off it, and so on).
function _pg_offer_editor_context($state)
{
    $offer = $state['offer'];
    $same_code_count = 0;
    $key_code_count = 0;
    $order_count = 0;
    if ($offer['code'] != '') {
        $same_code_count = (int) db_value(
            "SELECT COUNT(*) FROM offers
            WHERE (code = '" . e($offer['code']) . "') AND (id != '" . e($offer['id']) . "')");
        $key_code_count = (int) db_value(
            "SELECT COUNT(*) FROM key_codes WHERE offer_code = '" . e($offer['code']) . "'");
        $order_count = (int) db_value(
            "SELECT COUNT(*) FROM orders
            WHERE (special_offer_code = '" . e($offer['code']) . "') AND (status IN ('complete', 'exported'))");
    }
    $modified_by = '';
    if (!empty($state['meta']['user'])) {
        $modified_by = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . e($state['meta']['user']) . "'");
    }
    return array(
        'multi_recipient'  => ((defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING == true) && (defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE == 'multi-recipient')),
        'group_discount'   => _pg_offer_group_discount_column(),
        'offer_conditions' => _pg_offer_conditions_table(),
        'cheapest_target'  => _pg_offer_target_column(),
        'savedCode'        => (string) $offer['code'],
        'same_code_count'  => $same_code_count,
        'key_code_count'   => $key_code_count,
        'order_count'      => $order_count,
        'modified_by'      => $modified_by,
        'modified_ago'     => (!empty($state['meta']['timestamp'])) ? get_relative_time(array('timestamp' => $state['meta']['timestamp'], 'format' => 'plain_text')) : '',
        'currency'         => _pg_offer_currency(),
        'money_separators' => pg_number_separators(),
        'money_sign'       => pg_money_sign_pattern(),
        'money_decimals'   => pg_currency_written_decimals(BASE_CURRENCY_CODE),
        'date_format'      => (DATE_FORMAT == 'month_day') ? 'month_day' : 'day_month',
        'today'            => date('Y-m-d'),
        'open_end_date'    => PG_OFFER_OPEN_END_DATE,
        'key_codes_url'    => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_key_codes.php',
        'list_url'         => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_offers.php',
        'edit_url'         => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_offer.php',
        'api_url'          => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/api.php');
}

// ── Validation ───────────────────────────────────────────────────────────

// Reads a money value sent by the editor. The editor sends cents as integers;
// a decimal string is accepted too so a hand-made request behaves the same
// way, read like any typed amount (pg_parse_amount(): "1.250,00", "1,250.00"
// and "12,5" all mean what they say).
function _pg_offer_cents($value)
{
    if (is_int($value)) {
        return $value;
    }
    $value = str_replace(' ', '', (string) $value);
    if ($value === '') {
        return 0;
    }
    if (preg_match('/^-?\d+$/', $value)) {
        return (int) $value;
    }
    return (int) round(pg_parse_amount($value) * 100);
}

// The largest amount (minor units) or count an offer field takes. The amount
// columns are INT UNSIGNED and the condition counts INT; MySQL outside strict
// mode cuts a larger value to the column's limit without an error, so the
// value saved would differ from the value typed. One bound for both, the
// same as a product price's.
if (!defined('PG_OFFER_MAX_NUMBER')) {
    define('PG_OFFER_MAX_NUMBER', 2147483647);
}

function _pg_offer_amount_max_error()
{
    return lang(array('string' => 'An amount can be at most {var:1}.', 'vars' => _pg_offer_money(PG_OFFER_MAX_NUMBER)));
}

function _pg_offer_number_max_error()
{
    return lang(array('string' => 'A number can be at most {var:1}.', 'vars' => PG_OFFER_MAX_NUMBER));
}

// A typed percentage as a whole number, or null when it has a fraction
// ("12,5"): the percentage columns are whole, and rounding would give a
// larger discount than the one typed. Far-off values are held at +-1000,
// which the caller refuses as over 100.
function _pg_offer_percent($value)
{
    if (is_int($value)) {
        return $value;
    }
    $value = str_replace(array(' ', ','), array('', '.'), (string) $value);
    if ($value === '') {
        return 0;
    }
    if (!is_numeric($value)) {
        return null;
    }
    $number = (float) $value;
    if ($number != floor($number)) {
        return null;
    }
    return (int) max(-1000, min(1000, $number));
}

// The rungs of a tiered order discount, lowest amount first, and the message
// for the first rung that cannot be saved ('' when all can). A rung is never
// dropped: two rungs at the same amount would make the winner depend on the
// sort, so they are refused instead.
function _pg_offer_clean_tiers($tiers_in)
{
    $tiers = array();
    $error = '';
    foreach ((array) $tiers_in as $tier_in) {
        if (!is_array($tier_in)) {
            continue;
        }
        $min = isset($tier_in['min']) ? _pg_offer_cents($tier_in['min']) : 0;
        $percent = isset($tier_in['percent']) ? _pg_offer_percent($tier_in['percent']) : 0;
        if ($min < 0) {
            $min = 0;
        }
        if ($error === '') {
            if ($min > PG_OFFER_MAX_NUMBER) {
                $error = _pg_offer_amount_max_error();
            } elseif ($percent === null) {
                $error = lang('Please enter a whole-number percentage.');
            } elseif (($percent <= 0) || ($percent > 100)) {
                $error = lang('Please enter a percentage between 1 and 100 for every tier.');
            }
        }
        $tiers[] = array('min' => $min, 'percent' => (int) $percent);
    }
    usort($tiers, function ($a, $b) {
        return ($a['min'] == $b['min']) ? 0 : (($a['min'] < $b['min']) ? -1 : 1);
    });
    $seen_min = array();
    foreach ($tiers as $tier) {
        if (isset($seen_min[$tier['min']]) && ($error === '')) {
            $error = lang('Two tiers cannot start at the same amount.');
        }
        $seen_min[$tier['min']] = true;
    }
    return array($tiers, $error);
}

// The amounts of a checked offer that have a fraction in a shop whose
// currency has no decimals: error key => message, as _pg_offer_validate()
// gives them. An amount the stored offer (_pg_offer_load()) has already is
// left alone. Apart from the validation because the API, which shares it,
// stores what it is sent.
function _pg_offer_fraction_errors($clean, $stored)
{
    $errors = array();
    $check = function ($key, $label, $minor, $kept) use (&$errors) {
        $refusal = in_array((int) $minor, $kept, true) ? '' : pg_money_fraction_refusal($label, $minor, pg_shop_currency_code());
        if (($refusal !== '') && !isset($errors[$key])) {
            $errors[$key] = $refusal;
        }
    };
    $stored = is_array($stored) ? $stored : array();

    if (!empty($clean['offer']['upsell']['enabled'])) {
        $check('offer.upsell.trigger_subtotal', lang('Subtotal'), $clean['offer']['upsell']['trigger_subtotal'], array((int) ($stored['offer']['upsell']['trigger_subtotal'] ?? 0)));
    }

    $kept_subtotals = array();
    foreach ((array) ($stored['conditions'] ?? array()) as $condition) {
        if ($condition['type'] == 'subtotal') {
            $kept_subtotals[] = (int) $condition['amount'];
        }
    }
    foreach ($clean['conditions'] as $index => $condition) {
        if ($condition['type'] == 'subtotal') {
            $check('conditions.' . $index . '.amount', lang('Subtotal'), $condition['amount'], $kept_subtotals);
        }
    }

    $kept_values = array();
    $kept_tiers = array();
    foreach ((array) ($stored['actions'] ?? array()) as $action) {
        if ($action['unit'] == 'amount') {
            $kept_values[(int) $action['id']][] = (int) $action['value'];
        }
        foreach ((array) $action['tiers'] as $tier) {
            $kept_tiers[] = (int) $tier['min'];
        }
    }
    foreach ($clean['actions'] as $index => $action) {
        if ($action['unit'] == 'amount') {
            $check('actions.' . $index . '.value', lang('Amount'), $action['value'], $kept_values[(int) $action['id']] ?? array());
        }
        foreach ($action['tiers'] as $tier) {
            $check('actions.' . $index, lang('Subtotal'), $tier['min'], $kept_tiers);
        }
    }

    return $errors;
}

// The amounts of a posted offer with a third decimal in a shop whose currency
// is counted in thousandths but kept to two decimals: error key => message, as
// _pg_offer_validate() gives them. The editor sends such an amount as a part
// of a cent (125.5), which the validation cuts off.
function _pg_offer_thousandth_errors($payload)
{
    $errors = array();
    $check = function ($key, $label, $minor) use (&$errors) {
        if (!is_numeric($minor) || (abs((float) $minor) > PG_OFFER_MAX_NUMBER) || isset($errors[$key])) {
            return;
        }
        $refusal = pg_money_thousandth_refusal($label, pg_format_number((float) $minor / 100, 3), pg_shop_currency_code());
        if ($refusal !== '') {
            $errors[$key] = $refusal;
        }
    };

    if (!empty($payload['offer']['upsell']['enabled'])) {
        $check('offer.upsell.trigger_subtotal', lang('Subtotal'), $payload['offer']['upsell']['trigger_subtotal'] ?? 0);
    }
    foreach (array_values((array) ($payload['conditions'] ?? array())) as $index => $condition) {
        if (is_array($condition) && (($condition['type'] ?? '') === 'subtotal')) {
            $check('conditions.' . $index . '.amount', lang('Subtotal'), $condition['amount'] ?? 0);
        }
    }
    foreach (array_values((array) ($payload['actions'] ?? array())) as $index => $action) {
        if (!is_array($action)) {
            continue;
        }
        if (($action['unit'] ?? '') === 'amount') {
            $check('actions.' . $index . '.value', lang('Amount'), $action['value'] ?? 0);
        }
        foreach ((array) ($action['tiers'] ?? array()) as $tier) {
            $check('actions.' . $index, lang('Subtotal'), is_array($tier) ? ($tier['min'] ?? 0) : 0);
        }
    }

    return $errors;
}

// Validates a save request and normalises it. Returns array(errors, clean).
// Nothing is written while this runs; the caller writes only when errors is
// empty. Error keys name the row the message belongs to
// ("actions.1.value"), which is how the editor puts the message under the
// right row.
function _pg_offer_validate($payload)
{
    $errors = array();
    $offer_in = (isset($payload['offer']) && is_array($payload['offer'])) ? $payload['offer'] : array();
    $conditions_in = (isset($payload['conditions']) && is_array($payload['conditions'])) ? $payload['conditions'] : array();
    $actions_in = (isset($payload['actions']) && is_array($payload['actions'])) ? $payload['actions'] : array();

    $offer = array();
    $offer['id'] = isset($offer_in['id']) ? (int) $offer_in['id'] : 0;
    $offer['code'] = isset($offer_in['code']) ? trim((string) $offer_in['code']) : '';
    $offer['description'] = isset($offer_in['description']) ? trim((string) $offer_in['description']) : '';
    $offer['enabled'] = !empty($offer_in['enabled']) ? 1 : 0;
    $offer['require_code'] = !empty($offer_in['require_code']) ? 1 : 0;
    $offer['only_apply_best_offer'] = !empty($offer_in['only_apply_best_offer']) ? 1 : 0;
    $offer['scope'] = (isset($offer_in['scope']) && $offer_in['scope'] == 'recipient') ? 'recipient' : 'order';
    $offer['multiple_recipients'] = !empty($offer_in['multiple_recipients']) ? 1 : 0;

    if ($offer['code'] == '') {
        $errors['offer.code'] = lang('Please enter an offer code.');
    } elseif (mb_strlen($offer['code']) > 50) {
        $errors['offer.code'] = lang('The offer code can be at most 50 characters long.');
    }
    if (mb_strlen($offer['description']) > 255) {
        $errors['offer.description'] = lang('The message can be at most 255 characters long.');
    }

    // Dates come as Y-m-d. An open-ended offer keeps its start (or starts
    // today) and ends on the open end date; a ranged one needs both dates.
    $today = date('Y-m-d');
    $period = (isset($offer_in['period']) && $offer_in['period'] == 'range') ? 'range' : 'open';
    $start = isset($offer_in['start_date']) ? trim((string) $offer_in['start_date']) : '';
    $end = isset($offer_in['end_date']) ? trim((string) $offer_in['end_date']) : '';
    if ($period == 'open') {
        if (!_pg_offer_valid_date($start) || ($start > $today)) {
            $start = $today;
        }
        $end = PG_OFFER_OPEN_END_DATE;
    } else {
        if (!_pg_offer_valid_date($start) || !_pg_offer_valid_date($end)) {
            $errors['offer.dates'] = lang('Please enter a start date and an end date.');
        } elseif ($start > $end) {
            $errors['offer.dates'] = lang('The end date must not be before the start date.');
        }
    }
    $offer['start_date'] = $start;
    $offer['end_date'] = $end;

    $upsell_in = (isset($offer_in['upsell']) && is_array($offer_in['upsell'])) ? $offer_in['upsell'] : array();
    $offer['upsell'] = array(
        'enabled'          => !empty($upsell_in['enabled']) ? 1 : 0,
        'message'          => isset($upsell_in['message']) ? trim((string) $upsell_in['message']) : '',
        'trigger_subtotal' => isset($upsell_in['trigger_subtotal']) ? max(0, _pg_offer_cents($upsell_in['trigger_subtotal'])) : 0,
        'trigger_quantity' => isset($upsell_in['trigger_quantity']) ? max(0, (int) $upsell_in['trigger_quantity']) : 0,
        'button_label'     => isset($upsell_in['button_label']) ? trim((string) $upsell_in['button_label']) : '',
        'page_id'          => isset($upsell_in['page_id']) ? (int) $upsell_in['page_id'] : 0);
    if (mb_strlen($offer['upsell']['message']) > 255) {
        $errors['offer.upsell.message'] = lang('The up-sell message can be at most 255 characters long.');
    }
    if (mb_strlen($offer['upsell']['button_label']) > 50) {
        $errors['offer.upsell.button_label'] = lang('The button label can be at most 50 characters long.');
    }
    // Both columns are INT UNSIGNED: a larger value would be clamped by MySQL
    // without a word, so it is refused like every other amount and count.
    if ($offer['upsell']['trigger_subtotal'] > PG_OFFER_MAX_NUMBER) {
        $errors['offer.upsell.trigger_subtotal'] = _pg_offer_amount_max_error();
    }
    if ($offer['upsell']['trigger_quantity'] > PG_OFFER_MAX_NUMBER) {
        $errors['offer.upsell.trigger_quantity'] = _pg_offer_number_max_error();
    }

    // Conditions: the current schema folds every condition into one
    // offer_rules row, so each type may appear once.
    $condition_types = _pg_offer_condition_types();
    $conditions = array();
    $seen = array();
    foreach ($conditions_in as $index => $condition_in) {
        $key = 'conditions.' . (int) $index;
        $type = (is_array($condition_in) && isset($condition_in['type'])) ? (string) $condition_in['type'] : '';
        if (!isset($condition_types[$type])) {
            $errors[$key] = lang('This condition type is not available.');
            continue;
        }
        if (isset($seen[$type])) {
            $errors[$key] = lang('This condition is already in the offer.');
            continue;
        }
        $seen[$type] = true;
        $condition = array('type' => $type);
        if ($type == 'subtotal') {
            $condition['amount'] = isset($condition_in['amount']) ? _pg_offer_cents($condition_in['amount']) : 0;
            if ($condition['amount'] <= 0) {
                $errors[$key . '.amount'] = lang('Please enter a subtotal.');
            } elseif ($condition['amount'] > PG_OFFER_MAX_NUMBER) {
                $errors[$key . '.amount'] = _pg_offer_amount_max_error();
            }
        } elseif ($type == 'products') {
            $ids = (isset($condition_in['product_ids']) && is_array($condition_in['product_ids'])) ? array_values(array_unique(array_filter(array_map('intval', $condition_in['product_ids'])))) : array();
            $condition['product_ids'] = $ids;
            $condition['quantity'] = isset($condition_in['quantity']) ? (int) $condition_in['quantity'] : 0;
            if (!$ids) {
                $errors[$key . '.product_ids'] = lang('Please select at least one product.');
            } elseif ($condition['quantity'] < 1) {
                $errors[$key . '.quantity'] = lang('Please enter a quantity of at least 1.');
            } elseif ($condition['quantity'] > PG_OFFER_MAX_NUMBER) {
                $errors[$key . '.quantity'] = _pg_offer_number_max_error();
            }
        } elseif ($type == 'product group') {
            $ids = (isset($condition_in['group_ids']) && is_array($condition_in['group_ids'])) ? array_values(array_unique(array_filter(array_map('intval', $condition_in['group_ids'])))) : array();
            $condition['group_ids'] = $ids;
            $condition['quantity'] = isset($condition_in['quantity']) ? (int) $condition_in['quantity'] : 0;
            if (!$ids) {
                $errors[$key . '.group_ids'] = lang('Please select at least one product group.');
            } elseif ($condition['quantity'] < 1) {
                $errors[$key . '.quantity'] = lang('Please enter a quantity of at least 1.');
            } elseif ($condition['quantity'] > PG_OFFER_MAX_NUMBER) {
                $errors[$key . '.quantity'] = _pg_offer_number_max_error();
            }
        } elseif ($type == 'cart quantity') {
            $condition['quantity'] = isset($condition_in['quantity']) ? (int) $condition_in['quantity'] : 0;
            if ($condition['quantity'] < 1) {
                $errors[$key . '.quantity'] = lang('Please enter a quantity of at least 1.');
            } elseif ($condition['quantity'] > PG_OFFER_MAX_NUMBER) {
                $errors[$key . '.quantity'] = _pg_offer_number_max_error();
            }
        } elseif ($type == 'usage limit') {
            $condition['total_limit'] = isset($condition_in['total_limit']) ? max(0, (int) $condition_in['total_limit']) : 0;
            $condition['customer_limit'] = isset($condition_in['customer_limit']) ? max(0, (int) $condition_in['customer_limit']) : 0;
            // Both empty is a condition that limits nothing, which reads as a
            // mistake rather than as "no limit".
            if (($condition['total_limit'] < 1) && ($condition['customer_limit'] < 1)) {
                $errors[$key . '.total_limit'] = lang('Please enter at least one limit.');
            } elseif ($condition['total_limit'] > PG_OFFER_MAX_NUMBER) {
                $errors[$key . '.total_limit'] = _pg_offer_number_max_error();
            } elseif ($condition['customer_limit'] > PG_OFFER_MAX_NUMBER) {
                $errors[$key . '.customer_limit'] = _pg_offer_number_max_error();
            }
        } elseif ($type == 'new customer') {
            $modes = _pg_offer_new_customer_modes();
            $mode = isset($condition_in['mode']) ? (string) $condition_in['mode'] : 'no_orders';
            if (!isset($modes[$mode])) {
                $mode = 'no_orders';
            }
            $condition['mode'] = $mode;
            $condition['days'] = isset($condition_in['days']) ? (int) $condition_in['days'] : 0;
            if ($mode != 'no_orders') {
                if ($condition['days'] < 1) {
                    $errors[$key . '.days'] = lang('Please enter a number of days of at least 1.');
                } elseif ($condition['days'] > 3650) {
                    $errors[$key . '.days'] = lang('Please enter at most 3650 days.');
                }
            } else if ($condition['days'] < 1) {
                $condition['days'] = 30;
            }
        } elseif ($type == 'contact group') {
            $condition['group_id'] = isset($condition_in['group_id']) ? (int) $condition_in['group_id'] : 0;
            if (($condition['group_id'] <= 0) || (_pg_offer_contact_group_label($condition['group_id']) === '')) {
                $errors[$key . '.group_id'] = lang('Please select a contact group.');
            }
        }
        $conditions[] = $condition;
    }
    // Up-sell only means something next to a cart condition: it counts the
    // customer down to a subtotal or a quantity they can still reach. A
    // condition about the customer gives it nothing to count.
    if (!_pg_offer_cart_conditions($conditions)) {
        $offer['upsell']['enabled'] = 0;
    }

    $action_types = _pg_offer_action_types();
    $actions = array();
    foreach ($actions_in as $index => $action_in) {
        $key = 'actions.' . (int) $index;
        $type = (is_array($action_in) && isset($action_in['type'])) ? (string) $action_in['type'] : '';
        if (!isset($action_types[$type])) {
            $errors[$key] = lang('This result type is not available.');
            continue;
        }
        $unit = (isset($action_in['unit']) && $action_in['unit'] == 'amount') ? 'amount' : 'percent';
        if (!in_array($unit, $action_types[$type]['units'])) {
            $unit = $action_types[$type]['units'][0];
        }
        $action = array(
            'id'                  => isset($action_in['id']) ? (int) $action_in['id'] : 0,
            'type'                => $type,
            'unit'                => $unit,
            'value'               => 0,
            'target'              => (isset($action_in['target']) && in_array($action_in['target'], array('group', 'cheapest'))) ? (string) $action_in['target'] : 'product',
            'product_id'          => isset($action_in['product_id']) ? (int) $action_in['product_id'] : 0,
            'group_id'            => isset($action_in['group_id']) ? (int) $action_in['group_id'] : 0,
            'repeat'              => !empty($action_in['repeat']),
            'group'               => !empty($action_in['group']),
            'quantity'            => isset($action_in['quantity']) ? (int) $action_in['quantity'] : 0,
            'tiers'               => array(),
            'shipping_method_ids' => array());
        // A ladder only means something on an order discount, and only where
        // the schema can hold it.
        if (($type == 'discount order') && ($unit == 'percent') && _pg_offer_conditions_table()
            && isset($action_in['tiers']) && is_array($action_in['tiers'])) {
            list($action['tiers'], $tier_error) = _pg_offer_clean_tiers($action_in['tiers']);
            if ($tier_error !== '') {
                $errors[$key] = $tier_error;
            }
        }
        // A group target needs the table's new column; without the upgrade the
        // row cannot be stored, so the action falls back to a product.
        if (($action['target'] == 'group') && (!_pg_offer_group_discount_column())) {
            $action['target'] = 'product';
        }
        if (($action['target'] == 'cheapest') && (!_pg_offer_target_column())) {
            $action['target'] = 'product';
        }
        if ($action['target'] == 'product') {
            $action['group_id'] = 0;
        } elseif ($action['target'] == 'group') {
            $action['product_id'] = 0;
        } else {
            // The cheapest line is found in the cart, so neither column is
            // filled in.
            $action['product_id'] = 0;
            $action['group_id'] = 0;
        }
        if ($unit == 'amount') {
            $action['value'] = isset($action_in['value']) ? _pg_offer_cents($action_in['value']) : 0;
            if ($action['value'] > PG_OFFER_MAX_NUMBER) {
                $errors[$key . '.value'] = _pg_offer_amount_max_error();
            }
        } else {
            $percent = isset($action_in['value']) ? _pg_offer_percent($action_in['value']) : 0;
            $action['value'] = (int) $percent;
            if ($percent === null) {
                $errors[$key . '.value'] = lang('Please enter a whole-number percentage.');
            } elseif ($action['value'] > 100) {
                $errors[$key . '.value'] = lang('A percentage cannot be more than 100.');
            }
        }
        if ($action['value'] < 0) {
            $errors[$key . '.value'] = lang('Please enter a value.');
        }
        // A gift with no discount is allowed (the product is added at full
        // price); every other result needs a value to do anything.
        if (($type != 'add product') && ($action['value'] <= 0) && !isset($errors[$key . '.value'])) {
            $errors[$key . '.value'] = lang('Please enter a value.');
        }
        // The action row keeps the first rung's percentage so it reads as an
        // action that discounts something; checkout takes the rate from the
        // ladder and gives nothing below the first rung
        // (pg_offer_order_discount_percentage()).
        if ($action['tiers']) {
            $action['value'] = (int) $action['tiers'][0]['percent'];
            unset($errors[$key . '.value']);
        }
        if (($type == 'discount product') && ($action['target'] == 'group')) {
            if ($action['group_id'] <= 0) {
                $errors[$key . '.group_id'] = lang('Please select a product group.');
            } elseif (!db_value("SELECT COUNT(*) FROM product_groups WHERE id = '" . e($action['group_id']) . "'")) {
                $errors[$key . '.group_id'] = lang('Please select a product group.');
            }
        } elseif (($type == 'discount product') && ($action['target'] == 'cheapest')) {
            // Nothing to pick: the cart decides which line it is.
        } elseif (($type == 'discount product') || ($type == 'add product')) {
            if ($action['product_id'] <= 0) {
                $errors[$key . '.product_id'] = lang('Please select a product.');
            } elseif (!db_value("SELECT COUNT(*) FROM products WHERE id = '" . e($action['product_id']) . "'")) {
                $errors[$key . '.product_id'] = lang('Please select a product.');
            }
        }
        if ($type == 'add product') {
            if ($action['quantity'] < 1) {
                $action['quantity'] = 1;
            } elseif ($action['quantity'] > PG_OFFER_MAX_NUMBER) {
                $errors[$key . '.quantity'] = _pg_offer_number_max_error();
            }
        } else {
            $action['quantity'] = 0;
        }
        if ($type == 'discount shipping') {
            $ids = (isset($action_in['shipping_method_ids']) && is_array($action_in['shipping_method_ids'])) ? array_values(array_unique(array_filter(array_map('intval', $action_in['shipping_method_ids'])))) : array();
            $action['shipping_method_ids'] = $ids;
            if (!$ids) {
                $errors[$key . '.shipping_method_ids'] = lang('Please select at least one shipping method.');
            }
        }
        if (($type != 'discount product') && ($type != 'add product')) {
            $action['product_id'] = 0;
        }
        if ($type != 'discount product') {
            $action['target'] = 'product';
            $action['group_id'] = 0;
        }
        if ($action['target'] != 'cheapest') {
            $action['repeat'] = false;
            $action['group'] = false;
        }
        $switch_error = _pg_offer_cheapest_switch_error($action, $conditions);
        if (($switch_error !== '') && !isset($errors[$key])) {
            $errors[$key] = $switch_error;
        }
        $actions[] = $action;
    }

    return array(
        'errors' => $errors,
        'clean'  => array(
            'offer'      => $offer,
            'conditions' => $conditions,
            'actions'    => $actions));
}

// What a "cheapest item" result's switches lack in the offer's conditions, or
// '': "for every full quantity" needs a condition that asks for at least two
// pieces (one repeated for every piece would discount the whole cart), "only
// among the products of the condition" one that names products or groups.
function _pg_offer_cheapest_switch_error($action, $conditions)
{
    $quantity = 0;
    $named = false;
    foreach ($conditions as $condition) {
        if (in_array($condition['type'], array('products', 'product group', 'cart quantity'), true)) {
            $quantity = max($quantity, (int) $condition['quantity']);
            $named = $named || ($condition['type'] != 'cart quantity');
        }
    }
    if ($action['repeat'] && ($quantity < 2)) {
        return lang('Repeating needs a condition that asks for at least 2 pieces.');
    }
    if ($action['group'] && !$named) {
        return lang('This needs a condition that names products or a product group.');
    }
    return '';
}

// Checkout looks a typed code up in offers first and reads key_codes only
// when no offer has it, so an offer given a key code's code silently turns
// that key code off. Only a new or changed, non-empty code is looked up:
// offers saved before this check keep saving. Returns the message or ''.
function _pg_offer_code_key_code_error($code, $stored_code, $key_code_taken = '_pg_offer_key_code_taken')
{
    $code = (string) $code;
    if (($code === '') || (($stored_code !== null) && ($code === (string) $stored_code))) {
        return '';
    }
    return $key_code_taken($code)
        ? lang('A key code already uses this code. Checkout would apply the offer and the key code would stop working.')
        : '';
}

function _pg_offer_key_code_taken($code)
{
    $result = db_q("SELECT id FROM key_codes WHERE code = ? LIMIT 1", array((string) $code)) or output_error('Query failed.');
    return mysqli_num_rows($result) > 0;
}

// The stored code of an offer being edited; null for a new offer.
function _pg_offer_stored_code($offer_id)
{
    if ((int) $offer_id <= 0) {
        return null;
    }
    $result = db_q("SELECT code FROM offers WHERE id = ?", array((int) $offer_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    return $row ? (string) $row['code'] : null;
}

function _pg_offer_valid_date($date)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $parts)) {
        return false;
    }
    return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

// ── Save ─────────────────────────────────────────────────────────────────

// How many offers use a rule or action row. A row used by another offer is
// never edited in place from here: editing it would silently change every
// other offer that uses it, which is what the old rule and action screens
// did. Such a row is copied for this offer instead.
function _pg_offer_rule_users($rule_id, $except_offer_id)
{
    return (int) db_value(
        "SELECT COUNT(*) FROM offers
        WHERE (offer_rule_id = '" . e($rule_id) . "') AND (id != '" . e($except_offer_id) . "')");
}

function _pg_offer_action_users($action_id, $except_offer_id)
{
    return (int) db_value(
        "SELECT COUNT(*) FROM offers_offer_actions_xref
        WHERE (offer_action_id = '" . e($action_id) . "') AND (offer_id != '" . e($except_offer_id) . "')");
}

// Whether a save of the editor leaves the offer enabled: a switch nobody moved
// on the screen (it equals enabled_was, the value it opened with) keeps the
// stored state, so an offer somebody else switched off meanwhile is not given
// to customers again by a save of its message. An editor without enabled_was,
// and a new offer, write the switch. Pure.
function _pg_offer_enabled_kept($enabled, $enabled_was, $stored_status)
{
    if (!is_scalar($enabled_was) || ((string) $stored_status === '') || (!empty($enabled) !== !empty($enabled_was))) {
        return empty($enabled) ? 0 : 1;
    }

    return ($stored_status === 'enabled') ? 1 : 0;
}

// The parts of an offer a save writes, each as a short digest of what it
// holds: the editor keeps the digests of the offer it opened with and posts
// them back (state.opened). $clean is _pg_offer_validate()'s, so a stored
// offer and a posted one are compared as they would be written. The period
// goes with its dates, the scope with its switch; the conditions are one
// part and so are the results.
function _pg_offer_opened($clean)
{
    $offer = $clean['offer'];
    $parts = array(
        'code' => $offer['code'], 'description' => $offer['description'], 'enabled' => $offer['enabled'], 'require_code' => $offer['require_code'],
        'dates' => array($offer['start_date'], $offer['end_date']), 'only_apply_best_offer' => $offer['only_apply_best_offer'],
        'scope' => array($offer['scope'], $offer['multiple_recipients']), 'upsell' => $offer['upsell'],
        'conditions' => $clean['conditions'], 'actions' => $clean['actions']);

    return array_map(function ($part) {
        return substr(md5(encode_json($part)), 0, 12);
    }, $parts);
}

// The posted offer with the parts nobody changed in the editor as they are
// stored now, so a save of a screen opened before a change does not take the
// change back. A post without the digests is written as it came.
function _pg_offer_keep_unchanged($request, $stored)
{
    $opened = $request['opened'] ?? null;
    if (!is_array($opened) || !$stored) {
        return $request;
    }
    $posted = _pg_offer_opened(_pg_offer_validate($request)['clean']);
    $fields = array('dates' => array('period', 'start_date', 'end_date'), 'scope' => array('scope', 'multiple_recipients'));
    foreach ($posted as $part => $digest) {
        if (($opened[$part] ?? null) !== $digest) {
            continue;
        }
        if (($part == 'conditions') || ($part == 'actions')) {
            $request[$part] = $stored[$part];
            continue;
        }
        foreach ($fields[$part] ?? array($part) as $field) {
            $request['offer'][$field] = $stored['offer'][$field];
        }
    }
    return $request;
}

// Writes the whole offer. Child rows go first, the offer row last, so a
// request that dies half way leaves at most an unused rule or action row
// (the cleanup action removes those) and never an offer pointing at a rule
// that does not exist. Returns the offer id.
//
// $username and $activity work as for _pg_offer_delete(): the screen leaves
// them out and the session names the operator; the API passes the account
// that owns the application and its own activity line.
function _pg_offer_save($clean, $user, $username = null, $activity = null, &$warnings = null)
{
    $warnings = array();
    $who = ($username === null) ? ($_SESSION['sessionusername'] ?? '') : (string) $username;
    $offer = $clean['offer'];
    $offer_id = $offer['id'];
    $is_new = ($offer_id <= 0);
    $existing = $is_new ? false : db_item("SELECT * FROM offers WHERE id = '" . e($offer_id) . "'");
    if (!$is_new && !$existing) {
        return 0;
    }
    if ($is_new) {
        $offer_id = 0;
    }
    $old_code = $is_new ? '' : (string) $existing['code'];
    $audit_before = $is_new ? array() : _pg_offer_audit_state($offer_id);
    $products = _pg_offer_products();

    // Rule row.
    $old_rule_id = $existing ? (int) $existing['offer_rule_id'] : 0;
    $rule_id = 0;
    $rule_conditions = _pg_offer_rule_conditions($clean['conditions']);
    if ($rule_conditions) {
        $rule_id = _pg_offer_rule_write($offer_id, $old_rule_id, $rule_conditions, $offer['code'], $products, $user);
    }
    if (($old_rule_id > 0) && ($old_rule_id != $rule_id) && (_pg_offer_rule_users($old_rule_id, $offer_id) == 0)) {
        _pg_offer_rule_delete($old_rule_id);
    }

    // Action rows.
    $old_action_ids = $existing ? array_map('intval', (array) db_values(
        "SELECT offer_action_id FROM offers_offer_actions_xref WHERE offer_id = '" . e($offer_id) . "'")) : array();
    $action_ids = array();
    foreach ($clean['actions'] as $action) {
        // An id that does not belong to this offer is treated as a new row;
        // the editor cannot attach somebody else's action by guessing an id.
        if (($action['id'] > 0) && !in_array($action['id'], $old_action_ids)) {
            $action['id'] = 0;
        }
        $action_ids[] = _pg_offer_action_write($offer_id, $action, $offer['code'], $products, $user);
    }
    foreach ($old_action_ids as $old_action_id) {
        if (!in_array($old_action_id, $action_ids) && (_pg_offer_action_users($old_action_id, $offer_id) == 0)) {
            _pg_offer_action_delete($old_action_id);
        }
    }

    // Offer row.
    $columns = array(
        'code'                       => $offer['code'],
        'description'                => $offer['description'],
        'require_code'               => $offer['require_code'],
        'status'                     => $offer['enabled'] ? 'enabled' : 'disabled',
        'start_date'                 => $offer['start_date'],
        'end_date'                   => $offer['end_date'],
        'offer_rule_id'              => $rule_id,
        'upsell'                     => $offer['upsell']['enabled'],
        'upsell_message'             => $offer['upsell']['message'],
        'upsell_trigger_subtotal'    => $offer['upsell']['trigger_subtotal'],
        'upsell_trigger_quantity'    => $offer['upsell']['trigger_quantity'],
        'upsell_action_button_label' => $offer['upsell']['button_label'],
        'upsell_action_page_id'      => $offer['upsell']['page_id'],
        'scope'                      => $offer['scope'],
        'multiple_recipients'        => $offer['multiple_recipients'],
        'only_apply_best_offer'      => $offer['only_apply_best_offer'],
        'user'                       => (int) $user['id']);
    $assignments = array();
    foreach ($columns as $column => $value) {
        $assignments[] = $column . " = '" . e($value) . "'";
    }
    $assignments[] = "timestamp = UNIX_TIMESTAMP()";
    if ($is_new) {
        db("INSERT INTO offers SET " . implode(', ', $assignments));
        $offer_id = (int) mysqli_insert_id(db::$con);
    } else {
        db("UPDATE offers SET " . implode(', ', $assignments) . " WHERE id = '" . e($offer_id) . "'");
        db("DELETE FROM offers_offer_actions_xref WHERE offer_id = '" . e($offer_id) . "'");
    }

    // Key codes point at an offer by its code, so a changed code takes them
    // along; otherwise every code already handed out stops working at
    // checkout. Offers may share a code: while another offer still has the
    // old one, the key codes stay with it. Past orders keep the code they used.
    $moved_key_codes = 0;
    if (!$is_new && ($old_code !== '') && ($old_code !== $offer['code'])
        && ((int) db_value("SELECT COUNT(*) FROM offers WHERE code = '" . e($old_code) . "'") == 0)) {
        db("UPDATE key_codes SET offer_code = '" . e($offer['code']) . "' WHERE offer_code = '" . e($old_code) . "'");
        $moved_key_codes = max(0, (int) mysqli_affected_rows(db::$con));

        // WhatsApp templates name their offer by its code too. The rename
        // stands (the code serves the cart), but a template whose copy-code
        // button cannot copy the new code is named: its sends are refused.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_offer.php');
        $unfit = pg_whatsapp_offer_rename($old_code, $offer['code']);
        if ($unfit) {
            $warnings[] = _pg_offer_whatsapp_unfit_warning($unfit);
        }
    }
    foreach ($action_ids as $action_id) {
        db("INSERT INTO offers_offer_actions_xref (offer_id, offer_action_id)
            VALUES ('" . e($offer_id) . "', '" . e($action_id) . "')");
    }

    // Conditions that do not fit the offer_rules row live in their own table,
    // keyed by the offer, so they are never shared with another offer and are
    // rewritten wholesale here.
    _pg_offer_conditions_write($offer_id, $clean['conditions'], $clean['actions']);

    if ($activity !== null) {
        log_activity($activity, $who);
    } elseif ($is_new) {
        log_activity(lang(array('string' => 'offer ({var:1}) was created', 'vars' => $offer['code'])), $who);
    } else {
        log_activity(lang(array('string' => 'offer ({var:1}) was modified', 'vars' => $offer['code'])), $who);
    }
    $audit_after = _pg_offer_audit_state($offer_id);
    if ($moved_key_codes > 0) {
        log_activity(lang(array('string' => '{var:1} key code(s) moved from offer code {var:2} to {var:3}', 'vars' => array($moved_key_codes, $old_code, $offer['code']))), $who);
        $audit_after['key_codes_moved'] = $moved_key_codes;
    }
    pg_audit($is_new ? 'create' : 'update', 'offer', $offer_id, $audit_before, $audit_after, $offer['code']);
    pg_announce($is_new ? 'offer.created' : 'offer.updated', array('id' => (int) $offer_id, 'code' => (string) $offer['code'], 'enabled' => (bool) $offer['enabled']));

    // Translate on save: the offer's messages go to the engine (the offer
    // screen, its list's quick edit and the API all save here).
    if (function_exists('pg_tr_owner_auto_saved')) {
        pg_tr_owner_auto_saved('offer', (int) $offer_id, (int) ($user['id'] ?? 0));
    }

    return $offer_id;
}

// What the offer screen says when its new code no longer fits the copy-code
// button of WhatsApp templates that use it: those templates are named, as
// their messages are refused until another offer or a key is chosen.
function _pg_offer_whatsapp_unfit_warning($names)
{
    return lang(array('string' => 'These WhatsApp templates can no longer send the offer code, as their copy-code button copies at most {var:1} characters without spaces (letters, digits, - and _): {var:2}. Choose an offer with a shorter code, or a key for each person, on each template.', 'vars' => array(PG_WHATSAPP_OFFER_COPY_MAX, implode(', ', $names))));
}

// The conditions the offer_rules row can hold. The other types are stored per
// offer in offer_conditions; an offer that has only those needs no rule row at
// all, and writing one would attach an empty rule that matches every cart.
function _pg_offer_rule_conditions($conditions)
{
    $kept = array();
    foreach ($conditions as $condition) {
        if (($condition['type'] == 'subtotal') || ($condition['type'] == 'products')) {
            $kept[] = $condition;
        }
    }
    return $kept;
}

// Conditions the customer can still satisfy by putting something in the cart.
// The up-sell nudge counts them down ("₺40 more and shipping is free"), so a
// condition about the customer is not one of them.
function _pg_offer_cart_conditions($conditions)
{
    $kept = array();
    foreach ($conditions as $condition) {
        if (!in_array($condition['type'], array('new customer', 'usage limit', 'contact group'))) {
            $kept[] = $condition;
        }
    }
    return $kept;
}

// Rewrites the offer_conditions rows of one offer. Called on every save, so a
// condition the operator removed disappears with it. Silent on an installation
// that has not run the 2026.4.4 upgrade yet: there the type is not offered
// either, so there is nothing to write.
function _pg_offer_conditions_write($offer_id, $conditions, $actions = array())
{
    if (!_pg_offer_conditions_table()) {
        return;
    }
    db("DELETE FROM offer_conditions WHERE offer_id = '" . e($offer_id) . "'");
    $tiers = _pg_offer_action_tiers($actions);
    if ($tiers) {
        db("INSERT INTO offer_conditions (offer_id, type, int_value, text_value)
            VALUES (
                '" . e($offer_id) . "',
                'tiers',
                '0',
                '" . e(_pg_offer_tiers_text($tiers)) . "')");
    }
    foreach ($conditions as $condition) {
        if ($condition['type'] == 'product group') {
            db("INSERT INTO offer_conditions (offer_id, type, int_value, text_value)
                VALUES (
                    '" . e($offer_id) . "',
                    'product group',
                    '" . e((int) $condition['quantity']) . "',
                    '" . e(implode(',', array_map('intval', $condition['group_ids']))) . "')");
        } elseif ($condition['type'] == 'cart quantity') {
            db("INSERT INTO offer_conditions (offer_id, type, int_value, text_value)
                VALUES (
                    '" . e($offer_id) . "',
                    'cart quantity',
                    '" . e((int) $condition['quantity']) . "',
                    '')");
        } elseif ($condition['type'] == 'usage limit') {
            db("INSERT INTO offer_conditions (offer_id, type, int_value, text_value)
                VALUES (
                    '" . e($offer_id) . "',
                    'usage limit',
                    '" . e((int) $condition['total_limit']) . "',
                    '" . e((int) $condition['customer_limit']) . "')");
        } elseif ($condition['type'] == 'new customer') {
            db("INSERT INTO offer_conditions (offer_id, type, int_value, text_value)
                VALUES (
                    '" . e($offer_id) . "',
                    'new customer',
                    '" . e((int) $condition['days']) . "',
                    '" . e($condition['mode']) . "')");
        } elseif ($condition['type'] == 'contact group') {
            db("INSERT INTO offer_conditions (offer_id, type, int_value, text_value)
                VALUES (
                    '" . e($offer_id) . "',
                    'contact group',
                    '" . e((int) $condition['group_id']) . "',
                    '')");
        }
    }
}

// Writes the rule row for an offer and returns its id. Reuses the offer's
// current rule when only this offer uses it, copies it when another offer
// does, and leaves a shared row untouched when nothing changed.
function _pg_offer_rule_write($offer_id, $current_rule_id, $conditions, $offer_code, $products, $user)
{
    $subtotal = 0;
    $quantity = 0;
    $product_ids = array();
    foreach ($conditions as $condition) {
        if ($condition['type'] == 'subtotal') {
            $subtotal = (int) $condition['amount'];
        } elseif ($condition['type'] == 'products') {
            $product_ids = $condition['product_ids'];
            $quantity = (int) $condition['quantity'];
        }
    }
    $name = _pg_offer_auto_name(_pg_offer_conditions_text($conditions, $products) . ' — ' . $offer_code);

    $target_id = 0;
    if ($current_rule_id > 0) {
        $current = db_item("SELECT * FROM offer_rules WHERE id = '" . e($current_rule_id) . "'");
        if ($current) {
            $current_ids = array_map('intval', (array) db_values(
                "SELECT product_id FROM offer_rules_products_xref WHERE offer_rule_id = '" . e($current_rule_id) . "'"));
            sort($current_ids);
            $new_ids = $product_ids;
            sort($new_ids);
            $unchanged = ((int) $current['required_subtotal'] == $subtotal)
                && ((int) $current['required_quantity'] == $quantity)
                && ($current_ids == $new_ids);
            if ($unchanged) {
                return $current_rule_id;
            }
            if (_pg_offer_rule_users($current_rule_id, $offer_id) == 0) {
                $target_id = $current_rule_id;
            }
        }
    }

    if ($target_id > 0) {
        db("UPDATE offer_rules SET
                name = '" . e($name) . "',
                required_subtotal = '" . e($subtotal) . "',
                required_quantity = '" . e($quantity) . "',
                user = '" . e($user['id']) . "',
                timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . e($target_id) . "'");
        db("DELETE FROM offer_rules_products_xref WHERE offer_rule_id = '" . e($target_id) . "'");
    } else {
        db("INSERT INTO offer_rules (name, required_subtotal, required_quantity, user, timestamp)
            VALUES (
                '" . e($name) . "',
                '" . e($subtotal) . "',
                '" . e($quantity) . "',
                '" . e($user['id']) . "',
                UNIX_TIMESTAMP())");
        $target_id = (int) mysqli_insert_id(db::$con);
    }
    foreach ($product_ids as $product_id) {
        db("INSERT INTO offer_rules_products_xref (offer_rule_id, product_id)
            VALUES ('" . e($target_id) . "', '" . e($product_id) . "')");
    }
    return $target_id;
}

function _pg_offer_rule_delete($rule_id)
{
    db("DELETE FROM offer_rules WHERE id = '" . e($rule_id) . "'");
    db("DELETE FROM offer_rules_products_xref WHERE offer_rule_id = '" . e($rule_id) . "'");
}

// Writes one action row for an offer and returns its id, with the same
// reuse / copy / leave-alone rule as the rule row. Columns of the other
// types are reset so a row that changed type does not keep stale values.
function _pg_offer_action_write($offer_id, $action, $offer_code, $products, $user)
{
    $columns = array(
        'type'                           => $action['type'],
        'discount_order_amount'          => 0,
        'discount_order_percentage'      => 0,
        'discount_product_product_id'    => 0,
        'discount_product_amount'        => 0,
        'discount_product_percentage'    => 0,
        'add_product_product_id'         => 0,
        'add_product_quantity'           => 0,
        'add_product_discount_amount'    => 0,
        'add_product_discount_percentage'=> 0,
        'discount_shipping_percentage'   => 0);
    if (_pg_offer_group_discount_column()) {
        $columns['discount_product_group_id'] = 0;
    }
    if (_pg_offer_target_column()) {
        $columns['discount_product_target'] = '';
    }
    switch ($action['type']) {
        case 'discount order':
            if ($action['unit'] == 'amount') {
                $columns['discount_order_amount'] = $action['value'];
            } else {
                $columns['discount_order_percentage'] = $action['value'];
            }
            break;
        case 'discount product':
            $columns['discount_product_product_id'] = $action['product_id'];
            if (_pg_offer_group_discount_column()) {
                $columns['discount_product_group_id'] = (isset($action['group_id']) && ($action['target'] == 'group')) ? (int) $action['group_id'] : 0;
            }
            if (_pg_offer_target_column()) {
                $columns['discount_product_target'] = ($action['target'] == 'cheapest')
                    ? pg_offer_cheapest_target_value(!empty($action['repeat']), !empty($action['group']))
                    : (($action['target'] == 'product') ? '' : $action['target']);
            }
            if ($action['unit'] == 'amount') {
                $columns['discount_product_amount'] = $action['value'];
            } else {
                $columns['discount_product_percentage'] = $action['value'];
            }
            break;
        case 'add product':
            $columns['add_product_product_id'] = $action['product_id'];
            $columns['add_product_quantity'] = $action['quantity'];
            if ($action['unit'] == 'amount') {
                $columns['add_product_discount_amount'] = $action['value'];
            } else {
                $columns['add_product_discount_percentage'] = $action['value'];
            }
            break;
        case 'discount shipping':
            $columns['discount_shipping_percentage'] = $action['value'];
            break;
    }
    // The pending-offer screens print the action name to the customer when an
    // offer adds more than one product, so a gift row is named after its
    // product. Other rows are named after what they do; nobody sees those.
    if ($action['type'] == 'add product') {
        $name = _pg_offer_auto_name(_pg_offer_product_label($action['product_id'], $products));
    } else {
        $name = _pg_offer_auto_name(_pg_offer_action_text($action, $products, array()) . ' — ' . $offer_code);
    }

    $target_id = 0;
    if ($action['id'] > 0) {
        $current = db_item("SELECT * FROM offer_actions WHERE id = '" . e($action['id']) . "'");
        if ($current) {
            $unchanged = true;
            foreach ($columns as $column => $value) {
                if ((string) $current[$column] != (string) $value) {
                    $unchanged = false;
                    break;
                }
            }
            if ($unchanged) {
                $current_ids = array_map('intval', (array) db_values(
                    "SELECT shipping_method_id FROM offer_actions_shipping_methods_xref WHERE offer_action_id = '" . e($action['id']) . "'"));
                sort($current_ids);
                $new_ids = $action['shipping_method_ids'];
                sort($new_ids);
                if ($current_ids != $new_ids) {
                    $unchanged = false;
                }
            }
            if ($unchanged) {
                return (int) $action['id'];
            }
            if (_pg_offer_action_users($action['id'], $offer_id) == 0) {
                $target_id = (int) $action['id'];
            }
        }
    }

    $assignments = array("name = '" . e($name) . "'");
    foreach ($columns as $column => $value) {
        $assignments[] = $column . " = '" . e($value) . "'";
    }
    $assignments[] = "user = '" . e($user['id']) . "'";
    $assignments[] = "timestamp = UNIX_TIMESTAMP()";
    if ($target_id > 0) {
        db("UPDATE offer_actions SET " . implode(', ', $assignments) . " WHERE id = '" . e($target_id) . "'");
        db("DELETE FROM offer_actions_shipping_methods_xref WHERE offer_action_id = '" . e($target_id) . "'");
    } else {
        db("INSERT INTO offer_actions SET " . implode(', ', $assignments));
        $target_id = (int) mysqli_insert_id(db::$con);
    }
    foreach ($action['shipping_method_ids'] as $method_id) {
        db("INSERT INTO offer_actions_shipping_methods_xref (offer_action_id, shipping_method_id)
            VALUES ('" . e($target_id) . "', '" . e($method_id) . "')");
    }
    return $target_id;
}

function _pg_offer_action_delete($action_id)
{
    db("DELETE FROM offer_actions WHERE id = '" . e($action_id) . "'");
    db("DELETE FROM offer_actions_shipping_methods_xref WHERE offer_action_id = '" . e($action_id) . "'");
    db("DELETE FROM offers_offer_actions_xref WHERE offer_action_id = '" . e($action_id) . "'");
}

// Rule and action names are 50 characters wide and only ever generated here.
function _pg_offer_auto_name($text)
{
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
    if (mb_strlen($text) > 50) {
        $text = mb_substr($text, 0, 49) . '…';
    }
    return $text;
}

// Deletes the offer and the rule / action rows that no other offer uses.
//
// $username is who the activity line is recorded against. The screen leaves it
// out and the session answers, as it always has; the API passes the account
// that owns the application, because that entry point has no session for
// $_SESSION['sessionusername'] to have been filled from - and an activity line
// with nobody's name on it is the one line nobody can follow up.
//
// $activity replaces the line itself. One deletion is one entry in the log:
// the API records which application did it and with which key, which is more
// than this function can know, so it hands the sentence in rather than leaving
// two lines about the same offer for a reader to reconcile.
function _pg_offer_delete($offer_id, $username = null, $activity = null)
{
    $offer = db_item("SELECT * FROM offers WHERE id = '" . e($offer_id) . "'");
    if (!$offer) {
        return false;
    }
    $audit_before = _pg_offer_audit_state($offer_id);
    $action_ids = array_map('intval', (array) db_values(
        "SELECT offer_action_id FROM offers_offer_actions_xref WHERE offer_id = '" . e($offer_id) . "'"));
    db("DELETE FROM offers WHERE id = '" . e($offer_id) . "'");
    db("DELETE FROM offers_offer_actions_xref WHERE offer_id = '" . e($offer_id) . "'");
    if (_pg_offer_conditions_table()) {
        db("DELETE FROM offer_conditions WHERE offer_id = '" . e($offer_id) . "'");
    }
    foreach ($action_ids as $action_id) {
        if (_pg_offer_action_users($action_id, $offer_id) == 0) {
            _pg_offer_action_delete($action_id);
        }
    }
    if (($offer['offer_rule_id'] > 0) && (_pg_offer_rule_users($offer['offer_rule_id'], $offer_id) == 0)) {
        _pg_offer_rule_delete($offer['offer_rule_id']);
    }
    pg_audit('delete', 'offer', $offer_id, $audit_before, array(), $offer['code']);
    log_activity(
        ($activity === null)
            ? lang(array('string' => 'offer ({var:1}) was deleted', 'vars' => $offer['code']))
            : $activity,
        ($username === null) ? ($_SESSION['sessionusername'] ?? '') : $username);
    pg_announce('offer.deleted', array('id' => (int) $offer_id, 'code' => (string) $offer['code']));
    return true;
}

// Rule and action rows that no offer points at. The old screens let those
// pile up (a rule created and never attached, an action detached when an
// offer was edited); the list screen offers to remove them in one go.
function _pg_offer_orphans()
{
    $rules = (array) db_values(
        "SELECT offer_rules.id FROM offer_rules
        LEFT JOIN offers ON offers.offer_rule_id = offer_rules.id
        WHERE offers.id IS NULL");
    $actions = (array) db_values(
        "SELECT offer_actions.id FROM offer_actions
        LEFT JOIN offers_offer_actions_xref ON offers_offer_actions_xref.offer_action_id = offer_actions.id
        WHERE offers_offer_actions_xref.offer_id IS NULL");
    return array('rules' => array_map('intval', $rules), 'actions' => array_map('intval', $actions));
}

function _pg_offer_cleanup_orphans()
{
    $orphans = _pg_offer_orphans();
    foreach ($orphans['rules'] as $rule_id) {
        _pg_offer_rule_delete($rule_id);
    }
    foreach ($orphans['actions'] as $action_id) {
        _pg_offer_action_delete($action_id);
    }
    $count = count($orphans['rules']) + count($orphans['actions']);
    if ($count > 0) {
        log_activity(lang(array('string' => '{var:1} unused offer rule/action record(s) were deleted', 'vars' => $count)), $_SESSION['sessionusername']);
    }
    return $count;
}

// ── Summaries ────────────────────────────────────────────────────────────
//
// The same sentence is used by the editor strip (built again in JavaScript
// as the operator types), the list screen and the dashboard, so an offer
// reads the same everywhere.

// BASE_CURRENCY_SYMBOL is stored as an HTML entity ("&#8378;"). The
// summaries are plain text that the templates escape again, so the symbol is
// decoded here once.
function _pg_offer_currency()
{
    return html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8');
}

function _pg_offer_money($cents)
{
    return html_entity_decode(prepare_amount($cents / 100), ENT_QUOTES, 'UTF-8');
}

function _pg_offer_conditions_text($conditions, $products)
{
    $parts = array();
    foreach ($conditions as $condition) {
        if ($condition['type'] == 'subtotal') {
            $parts[] = lang(array('string' => 'cart is {var:1} or more', 'vars' => _pg_offer_money($condition['amount'])));
        } elseif ($condition['type'] == 'products') {
            $names = array();
            foreach ($condition['product_ids'] as $product_id) {
                $label = _pg_offer_product_label($product_id, $products);
                if ($label != '') {
                    $names[] = $label;
                }
            }
            $parts[] = lang(array('string' => 'cart has at least {var:1} of {var:2}', 'vars' => array((int) $condition['quantity'], $names ? implode(' / ', $names) : '?')));
        } elseif ($condition['type'] == 'product group') {
            $names = array();
            foreach ($condition['group_ids'] as $group_id) {
                $label = _pg_offer_group_label($group_id);
                if ($label != '') {
                    $names[] = $label;
                }
            }
            $parts[] = lang(array('string' => 'cart has at least {var:1} from {var:2}', 'vars' => array((int) $condition['quantity'], $names ? implode(' / ', $names) : '?')));
        } elseif ($condition['type'] == 'cart quantity') {
            $parts[] = lang(array('string' => 'cart holds at least {var:1} item(s)', 'vars' => (int) $condition['quantity']));
        } elseif ($condition['type'] == 'usage limit') {
            $parts[] = _pg_offer_usage_limit_text($condition);
        } elseif ($condition['type'] == 'new customer') {
            $parts[] = _pg_offer_new_customer_text($condition);
        } elseif ($condition['type'] == 'contact group') {
            $name = _pg_offer_contact_group_label($condition['group_id']);
            $parts[] = lang(array('string' => 'the customer is in {var:1}', 'vars' => ($name != '') ? $name : '?'));
        }
    }
    if (!$parts) {
        return lang('every order');
    }
    return implode(' ' . lang('and') . ' ', $parts);
}

// "the customer has never ordered" / "… registered in the last 30 days". The
// days number only belongs to the modes that use it.
function _pg_offer_new_customer_text($condition)
{
    $mode = isset($condition['mode']) ? $condition['mode'] : 'no_orders';
    $days = isset($condition['days']) ? (int) $condition['days'] : 30;
    if ($mode == 'registered') {
        return lang(array('string' => 'the customer registered in the last {var:1} day(s)', 'vars' => $days));
    }
    if ($mode == 'both') {
        return lang(array('string' => 'the customer registered in the last {var:1} day(s) and has never ordered', 'vars' => $days));
    }
    return lang('the customer has never ordered');
}

// An action state may come from an older save (or from a site that has not
// run the upgrade), so the group target is asked for rather than assumed.
function _pg_offer_action_targets_group($action)
{
    return (isset($action['target']) && ($action['target'] == 'group') && isset($action['group_id']) && ((int) $action['group_id'] > 0));
}

// "used at most 100 times" / "once per customer" / both.
function _pg_offer_usage_limit_text($condition)
{
    $total = isset($condition['total_limit']) ? (int) $condition['total_limit'] : 0;
    $customer = isset($condition['customer_limit']) ? (int) $condition['customer_limit'] : 0;
    $parts = array();
    if ($total > 0) {
        $parts[] = lang(array('string' => 'used at most {var:1} time(s) in total', 'vars' => $total));
    }
    if ($customer > 0) {
        $parts[] = lang(array('string' => 'at most {var:1} time(s) per customer', 'vars' => $customer));
    }
    if (!$parts) {
        return lang('no usage limit');
    }
    return implode(' ' . lang('and') . ' ', $parts);
}

function _pg_offer_value_text($action)
{
    if ($action['unit'] == 'amount') {
        return _pg_offer_money($action['value']);
    }
    return _pg_offer_percent_text($action['value']);
}

// A percentage as the panel language writes it: "10%" in English, "%10" in Turkish.
function _pg_offer_percent_text($value)
{
    return lang(array('string' => '{var:1}%', 'vars' => (int) $value));
}

function _pg_offer_action_text($action, $products, $shipping_methods)
{
    switch ($action['type']) {
        case 'discount order':
            if (!empty($action['tiers'])) {
                $rungs = array();
                foreach ($action['tiers'] as $tier) {
                    $rungs[] = lang(array('string' => '{var:1}+ → {var:2}', 'vars' => array(_pg_offer_money($tier['min']), _pg_offer_percent_text($tier['percent']))));
                }
                return lang(array('string' => 'off the order, by tier: {var:1}', 'vars' => implode(' · ', $rungs)));
            }
            return lang(array('string' => '{var:1} off the order', 'vars' => _pg_offer_value_text($action)));
        case 'discount product':
            if (isset($action['target']) && ($action['target'] == 'cheapest')) {
                $free = (($action['unit'] == 'percent') && ($action['value'] >= 100));
                if (!empty($action['group'])) {
                    $text = $free
                        ? lang('the cheapest of the products in the condition is free')
                        : lang(array('string' => '{var:1} off the cheapest of the products in the condition', 'vars' => _pg_offer_value_text($action)));
                } else {
                    $text = $free
                        ? lang('the cheapest item in the cart is free')
                        : lang(array('string' => '{var:1} off the cheapest item in the cart', 'vars' => _pg_offer_value_text($action)));
                }
                return empty($action['repeat']) ? $text : lang(array('string' => '{var:1}, once for every full quantity', 'vars' => $text));
            }
            if (_pg_offer_action_targets_group($action)) {
                return lang(array('string' => '{var:1} off everything in {var:2}', 'vars' => array(_pg_offer_value_text($action), _pg_offer_action_target_name($action, $products))));
            }
            return lang(array('string' => '{var:1} off {var:2}', 'vars' => array(_pg_offer_value_text($action), _pg_offer_action_target_name($action, $products))));
        case 'add product':
            $label = _pg_offer_action_target_name($action, $products);
            if (($action['unit'] == 'percent') && ($action['value'] >= 100)) {
                return lang(array('string' => '{var:1} × {var:2} added as a gift', 'vars' => array(max(1, (int) $action['quantity']), $label)));
            }
            if ($action['value'] <= 0) {
                return lang(array('string' => '{var:1} × {var:2} added to the cart', 'vars' => array(max(1, (int) $action['quantity']), $label)));
            }
            return lang(array('string' => '{var:1} × {var:2} added with {var:3} off', 'vars' => array(max(1, (int) $action['quantity']), $label, _pg_offer_value_text($action))));
        case 'discount shipping':
            $names = array();
            foreach ($shipping_methods as $method) {
                if (in_array($method['id'], $action['shipping_method_ids'])) {
                    $names[] = $method['name'];
                }
            }
            return lang(array('string' => '{var:1} off shipping ({var:2})', 'vars' => array(_pg_offer_percent_text($action['value']), $names ? implode(', ', $names) : '?')));
    }
    return '';
}

// Short forms for the chips on the list screen.
function _pg_offer_condition_chip($condition, $products)
{
    if ($condition['type'] == 'contact group') {
        $name = _pg_offer_contact_group_label($condition['group_id']);
        return ($name != '') ? $name : '?';
    }
    if ($condition['type'] == 'cart quantity') {
        return lang(array('string' => '{var:1} item(s) in cart', 'vars' => (int) $condition['quantity']));
    }
    if ($condition['type'] == 'usage limit') {
        $customer = isset($condition['customer_limit']) ? (int) $condition['customer_limit'] : 0;
        $total = isset($condition['total_limit']) ? (int) $condition['total_limit'] : 0;
        $parts = array();
        if ($total > 0) {
            $parts[] = lang(array('string' => 'max {var:1} use(s)', 'vars' => $total));
        }
        if ($customer > 0) {
            $parts[] = lang(array('string' => '{var:1}× per customer', 'vars' => $customer));
        }
        return implode(' · ', $parts);
    }
    if ($condition['type'] == 'product group') {
        $names = array();
        foreach ($condition['group_ids'] as $group_id) {
            $label = _pg_offer_group_label($group_id);
            if ($label != '') {
                $names[] = $label;
            }
        }
        return ($names ? implode(' / ', $names) : '?') . ' × ' . (int) $condition['quantity'];
    }
    if ($condition['type'] == 'new customer') {
        $mode = isset($condition['mode']) ? $condition['mode'] : 'no_orders';
        $days = isset($condition['days']) ? (int) $condition['days'] : 30;
        if ($mode == 'no_orders') {
            return lang('New customer');
        }
        return lang('New customer') . ' · ' . lang(array('string' => '{var:1} day(s)', 'vars' => $days));
    }
    if ($condition['type'] == 'subtotal') {
        return lang(array('string' => 'Cart ≥ {var:1}', 'vars' => _pg_offer_money($condition['amount'])));
    }
    $names = array();
    foreach ($condition['product_ids'] as $product_id) {
        $label = _pg_offer_product_label($product_id, $products);
        if ($label != '') {
            $names[] = $label;
        }
    }
    return ($names ? implode(' / ', $names) : '?') . ' × ' . (int) $condition['quantity'];
}

// The product or product group a result names, "?" for one deleted since.
function _pg_offer_action_target_name($action, $products)
{
    $name = _pg_offer_action_targets_group($action)
        ? _pg_offer_group_label($action['group_id'])
        : _pg_offer_product_label($action['product_id'], $products);
    return ($name != '') ? $name : '?';
}

function _pg_offer_action_chip($action, $products)
{
    switch ($action['type']) {
        case 'discount order':
            if (!empty($action['tiers'])) {
                return lang('Order') . ' ' . lang(array('string' => '{var:1} tiers', 'vars' => count($action['tiers'])));
            }
            return lang('Order') . ' ' . _pg_offer_value_text($action);
        case 'discount product':
            if (isset($action['target']) && ($action['target'] == 'cheapest')) {
                return (empty($action['group']) ? lang('Cheapest item') : lang('Cheapest of the condition')) . ' ' . (($action['unit'] == 'amount') ? '−' : '') . _pg_offer_value_text($action)
                    . (empty($action['repeat']) ? '' : ' · ' . lang('repeats'));
            }
            if (_pg_offer_action_targets_group($action)) {
                return _pg_offer_action_target_name($action, $products) . ' ' . (($action['unit'] == 'amount') ? '−' : '') . _pg_offer_value_text($action);
            }
            return _pg_offer_action_target_name($action, $products) . ' ' . (($action['unit'] == 'amount') ? '−' : '') . _pg_offer_value_text($action);
        case 'add product':
            // "gift" only when the product is free, as in _pg_offer_action_text().
            $chip = max(1, (int) $action['quantity']) . ' × ' . _pg_offer_action_target_name($action, $products) . ' ';
            if (($action['unit'] == 'percent') && ($action['value'] >= 100)) {
                return $chip . lang('gift');
            }
            if ($action['value'] <= 0) {
                return $chip . lang('full price');
            }
            return $chip . (($action['unit'] == 'amount') ? '−' : '') . _pg_offer_value_text($action);
        case 'discount shipping':
            // Its own key: the shared 'Shipping' reads "Nakliye", the editor says "Kargo".
            return lang(array('string' => 'Shipping {var:1}', 'vars' => _pg_offer_percent_text($action['value'])));
    }
    return '';
}

// The one-line sentence: "Automatic · cart is ₺100.00 or more → 100% off shipping (…)".
function _pg_offer_sentence($state, $products, $shipping_methods)
{
    $offer = $state['offer'];
    if ($offer['require_code']) {
        $trigger = lang(array('string' => 'When the customer enters {var:1}', 'vars' => $offer['code']));
    } else {
        $trigger = lang('Automatic');
    }
    $results = array();
    foreach ($state['actions'] as $action) {
        $results[] = _pg_offer_action_text($action, $products, $shipping_methods);
    }
    return $trigger . ' · ' . _pg_offer_conditions_text($state['conditions'], $products) . ' → '
        . ($results ? implode(' + ', $results) : lang('nothing happens'));
}

// The summary sentence for many offers at once, as array(offer_id => sentence).
//
// The offers are read together (_pg_offer_load_many()), so the cost of a
// dashboard tile does not grow with the number of offers it lists.
function _pg_offer_sentences($offer_ids)
{
    $ids = array();
    foreach ((array) $offer_ids as $offer_id) {
        $offer_id = (int) $offer_id;
        if ($offer_id > 0) {
            $ids[$offer_id] = true;
        }
    }
    if (!$ids) {
        return array();
    }
    $in = "('" . implode("', '", array_map('e', array_keys($ids))) . "')";

    $states = _pg_offer_load_many((array) db_items("SELECT * FROM offers WHERE id IN $in"));
    if (!$states) {
        return array();
    }

    $products = _pg_offer_products();
    $shipping_methods = _pg_offer_shipping_methods();

    $out = array();
    foreach ($states as $offer_id => $state) {
        $out[$offer_id] = _pg_offer_sentence($state, $products, $shipping_methods);
    }
    return $out;
}

// One status for the list: what the offer is doing today, rather than the
// status column and the date range read separately.
function _pg_offer_status($offer)
{
    $today = date('Y-m-d');
    if ($offer['status'] != 'enabled') {
        return 'disabled';
    }
    if ($offer['start_date'] > $today) {
        return 'scheduled';
    }
    if ($offer['end_date'] < $today) {
        return 'expired';
    }
    return 'active';
}

function _pg_offer_status_label($status)
{
    switch ($status) {
        case 'active':
            return lang('Active');
        case 'scheduled':
            return lang('Planned');
        case 'expired':
            return lang('Expired');
    }
    return lang('Disabled');
}

// An offer that is saved but cannot do anything at checkout: the list marks
// these so the operator does not go looking for the reason in the storefront.
// A product or product group deleted since counts as none chosen. $products
// (_pg_offer_products()) answers which products exist for a caller that holds
// the list; without it each product is looked up.
function _pg_offer_is_incomplete($state, $products = null)
{
    $exists = function ($product_id) use ($products) {
        if ($products === null) {
            return (bool) db_value("SELECT COUNT(*) FROM products WHERE id = '" . e($product_id) . "'");
        }
        foreach ($products as $product) {
            if ($product['id'] == $product_id) {
                return true;
            }
        }
        return false;
    };
    if (!$state['actions']) {
        return true;
    }
    if ($state['offer']['require_code'] && ($state['offer']['code'] == '')) {
        return true;
    }
    foreach ($state['conditions'] as $condition) {
        if (($condition['type'] == 'products') && ((!$condition['product_ids']) || ($condition['quantity'] < 1))) {
            return true;
        }
        if (($condition['type'] == 'product group')
            && (!array_filter(array_map('_pg_offer_group_label', $condition['group_ids']), 'strlen') || ($condition['quantity'] < 1))) {
            return true;
        }
        if (($condition['type'] == 'cart quantity') && ($condition['quantity'] < 1)) {
            return true;
        }
        if (($condition['type'] == 'usage limit') && ($condition['total_limit'] < 1) && ($condition['customer_limit'] < 1)) {
            return true;
        }
        if (($condition['type'] == 'contact group') && ($condition['group_id'] <= 0)) {
            return true;
        }
    }
    foreach ($state['actions'] as $action) {
        // A product discount names a product or a group; the value check below
        // still applies to both.
        $group_target = (($action['type'] == 'discount product')
            && (_pg_offer_action_targets_group($action) || (isset($action['target']) && ($action['target'] == 'cheapest'))));
        if ((!$group_target) && (($action['type'] == 'discount product') || ($action['type'] == 'add product'))
            && (($action['product_id'] <= 0) || !$exists($action['product_id']))) {
            return true;
        }
        if (($action['type'] == 'discount product') && _pg_offer_action_targets_group($action)
            && (_pg_offer_group_label($action['group_id']) === '')) {
            return true;
        }
        if (($action['type'] == 'discount shipping') && !$action['shipping_method_ids']) {
            return true;
        }
        if (($action['type'] != 'add product') && ($action['value'] <= 0)) {
            return true;
        }
    }
    return false;
}

// ── API handler ──────────────────────────────────────────────────────────

// Called from api.php for action "offer_editor". Every sub-action checks the
// token and the e-commerce permission itself, because the general gate in
// api.php asks for a designer role and offers belong to whoever manages the
// store. Responds and exits.
// A key code for this offer. Ten characters from an alphabet with no lower
// case, so a code read off a screen or a card cannot be mistyped as another
// one, and never a code that already exists.
function _pg_offer_key_code()
{
    $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= mb_substr($characters, random_int(0, 35), 1);
        }
        if (!db_value("SELECT id FROM key_codes WHERE code = '" . e($code) . "'")) {
            return $code;
        }
    }
    return '';
}

// Codes the customer types instead of the offer code itself: one per customer,
// per card, per mailing. They are single use by default because that is the
// reason to hand out separate codes at all; anything else about them (notes,
// an expiry of their own, reusable codes) belongs on the key code screen, and
// the offer screen only hands out a batch.
function _pg_offer_key_codes_generate($offer_code, $quantity, $user)
{
    $codes = array();
    for ($i = 0; $i < $quantity; $i++) {
        $code = _pg_offer_key_code();
        if ($code == '') {
            break;
        }
        db("INSERT INTO key_codes (
                code,
                offer_code,
                enabled,
                expiration_date,
                notes,
                single_use,
                report,
                user,
                timestamp)
            VALUES (
                '" . e($code) . "',
                '" . e($offer_code) . "',
                '1',
                '0000-00-00',
                '',
                '1',
                'key_code',
                '" . e($user['id']) . "',
                UNIX_TIMESTAMP())");
        $codes[] = $code;
    }
    return $codes;
}

function pg_offer_editor_handle($request)
{
    validate_token();
    $user = validate_user();
    if (($user['role'] >= 3) && !$user['manage_ecommerce']) {
        respond(array('status' => 'error', 'message' => lang('Permission denied.')));
    }
    $type = isset($request['type']) ? (string) $request['type'] : '';

    switch ($type) {
        case 'offer_load':
            $offer_id = isset($request['id']) ? (int) $request['id'] : 0;
            $state = ($offer_id > 0) ? _pg_offer_load($offer_id) : _pg_offer_new_state();
            if (!$state) {
                respond(array('status' => 'error', 'message' => lang('The offer could not be found.')));
            }
            respond(array(
                'status'  => 'success',
                'request' => $type,
                'state'   => $state,
                'context' => _pg_offer_editor_context($state)));
            break;

        case 'offer_save':
            $request = _pg_offer_keep_unchanged($request, _pg_offer_load((int) ($request['offer']['id'] ?? 0)));
            $checked = _pg_offer_validate($request);
            $checked['errors'] += _pg_offer_thousandth_errors($request);
            if (!$checked['errors']) {
                $checked['errors'] = _pg_offer_fraction_errors($checked['clean'], ($checked['clean']['offer']['id'] > 0) ? _pg_offer_load($checked['clean']['offer']['id']) : null);
            }
            if (!isset($checked['errors']['offer.code'])) {
                $code_error = _pg_offer_code_key_code_error($checked['clean']['offer']['code'], _pg_offer_stored_code($checked['clean']['offer']['id']));
                if ($code_error !== '') {
                    $checked['errors']['offer.code'] = $code_error;
                }
            }
            if ($checked['errors']) {
                respond(array(
                    'status'  => 'error',
                    'request' => $type,
                    'errors'  => $checked['errors'],
                    'message' => lang('Some entries cannot be saved; the reason is written under each one.')));
            }
            $checked['clean']['offer']['enabled'] = _pg_offer_enabled_kept(
                $checked['clean']['offer']['enabled'],
                $request['offer']['enabled_was'] ?? null,
                db_value("SELECT status FROM offers WHERE id = '" . (int) $checked['clean']['offer']['id'] . "'"));
            $was_new = (isset($checked['clean']['offer']['id']) && ((int) $checked['clean']['offer']['id'] > 0)) ? false : true;
            $offer_id = _pg_offer_save($checked['clean'], $user, null, null, $save_warnings);
            if ($offer_id <= 0) {
                respond(array('status' => 'error', 'message' => lang('The offer could not be found.')));
            }
            // The editor sends the operator back to the list once it has
            // saved, so the confirmation is left where the list will find it -
            // the same hand-off every other edit screen uses.
            include_once(dirname(__FILE__) . '/liveform.class.php');
            $liveform_view_offers = new liveform('view_offers');
            $liveform_view_offers->add_notice($was_new
                ? lang('The offer has been created.')
                : lang('The offer has been saved.'));
            foreach ($save_warnings as $save_warning) {
                $liveform_view_offers->add_warning(h($save_warning));
            }
            $state = _pg_offer_load($offer_id);
            respond(array(
                'status'  => 'success',
                'request' => $type,
                'id'      => $offer_id,
                'state'   => $state,
                'context' => _pg_offer_editor_context($state),
                'message' => lang('The offer has been saved.')));
            break;

        case 'offer_toggle_status':
            $offer_id = isset($request['id']) ? (int) $request['id'] : 0;
            $offer = db_item("SELECT id, code, status FROM offers WHERE id = '" . e($offer_id) . "'");
            if (!$offer) {
                respond(array('status' => 'error', 'message' => lang('The offer could not be found.')));
            }
            $status = ($offer['status'] == 'enabled') ? 'disabled' : 'enabled';
            $audit_before = _pg_offer_audit_state($offer_id);
            db("UPDATE offers SET
                    status = '" . e($status) . "',
                    user = '" . e($user['id']) . "',
                    timestamp = UNIX_TIMESTAMP()
                WHERE id = '" . e($offer_id) . "'");
            log_activity(lang(array('string' => 'offer ({var:1}) was modified', 'vars' => $offer['code'])), $_SESSION['sessionusername']);
            pg_audit('update', 'offer', $offer_id, $audit_before, _pg_offer_audit_state($offer_id), $offer['code']);
            pg_announce('offer.updated', array('id' => (int) $offer_id, 'code' => (string) $offer['code'], 'enabled' => ($status == 'enabled')));
            $offer = db_item("SELECT * FROM offers WHERE id = '" . e($offer_id) . "'");
            $offer_status = _pg_offer_status($offer);
            respond(array(
                'status'       => 'success',
                'request'      => $type,
                'id'           => $offer_id,
                'enabled'      => ($status == 'enabled') ? 1 : 0,
                'offer_status' => $offer_status,
                'label'        => _pg_offer_status_label($offer_status)));
            break;

        case 'offer_delete':
            $offer_id = isset($request['id']) ? (int) $request['id'] : 0;
            if (!_pg_offer_delete($offer_id)) {
                respond(array('status' => 'error', 'message' => lang('The offer could not be found.')));
            }
            include_once(dirname(__FILE__) . '/liveform.class.php');
            $liveform_view_offers = new liveform('view_offers');
            $liveform_view_offers->add_notice(lang('The offer has been deleted.'));
            respond(array(
                'status'  => 'success',
                'request' => $type,
                'message' => lang('The offer has been deleted.')));
            break;

        // Every key code that hangs off this offer's code. The key code screen
        // can only empty the whole table; this removes one offer's batch, which
        // is what an operator who generated a batch by mistake actually wants.
        case 'offer_key_codes_delete':
            $offer_id = isset($request['id']) ? (int) $request['id'] : 0;
            $offer = db_item("SELECT id, code FROM offers WHERE id = '" . e($offer_id) . "'");
            if (!$offer || ($offer['code'] == '')) {
                respond(array('status' => 'error', 'message' => lang('The offer could not be found.')));
            }
            $count = (int) db_value("SELECT COUNT(*) FROM key_codes WHERE offer_code = '" . e($offer['code']) . "'");
            if ($count > 0) {
                db("DELETE FROM key_codes WHERE offer_code = '" . e($offer['code']) . "'");
                log_activity(lang(array(
                    'string' => '{var:1} key code(s) of offer ({var:2}) were deleted',
                    'vars'   => array(pg_format_number($count, 0), $offer['code']))), $_SESSION['sessionusername']);
            }
            respond(array(
                'status'  => 'success',
                'request' => $type,
                'count'   => 0,
                'deleted' => $count,
                'message' => lang(array('string' => '{var:1} key code(s) were deleted.', 'vars' => pg_format_number($count, 0)))));
            break;

        case 'offer_key_codes':
            $offer_id = isset($request['id']) ? (int) $request['id'] : 0;
            $offer = db_item("SELECT id, code FROM offers WHERE id = '" . e($offer_id) . "'");
            if (!$offer || ($offer['code'] == '')) {
                respond(array('status' => 'error', 'message' => lang('The offer could not be found.')));
            }
            $quantity = isset($request['quantity']) ? (int) $request['quantity'] : 0;
            if ($quantity < 1) {
                $quantity = 1;
            }
            // The screen's stepper stops at 100; a hand-made request is held
            // to the same number.
            if ($quantity > 100) {
                $quantity = 100;
            }
            $codes = _pg_offer_key_codes_generate($offer['code'], $quantity, $user);
            log_activity(lang(array('string' => '{var:1} key codes were created.', 'vars' => pg_format_number(count($codes), 0))), $_SESSION['sessionusername']);
            respond(array(
                'status'  => 'success',
                'request' => $type,
                'codes'   => $codes,
                'count'   => (int) db_value("SELECT COUNT(*) FROM key_codes WHERE offer_code = '" . e($offer['code']) . "'"),
                'message' => lang(array('string' => '{var:1} key code(s) were created.', 'vars' => count($codes)))));
            break;

        case 'offer_cleanup_orphans':
            $count = _pg_offer_cleanup_orphans();
            respond(array(
                'status'  => 'success',
                'request' => $type,
                'count'   => $count,
                'message' => lang(array('string' => '{var:1} unused record(s) were deleted.', 'vars' => $count))));
            break;
    }

    respond(array('status' => 'error', 'message' => lang('Invalid request.')));
}
