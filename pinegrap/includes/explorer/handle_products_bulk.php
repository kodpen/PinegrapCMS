<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Catalog Manager's bulk product edit sub-actions: the choices the panel
 * can offer and the apply on a selection of products. Each handler answers
 * through respond(), which ends the request.
 * Called by pg_explorer_handle() and loaded by view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_group_changes.php');

// Every live group, in tree order with a depth, so the two group pickers read
// as the tree the operator is standing in rather than as a flat alphabetical
// list. A group whose parent is not in the map is left out; fifty levels is
// the floor of the walk.
function pg_explorer_bulk_product_group_options($group_map)
{
    $groups = array();

    $collect_groups = function ($parent_id, $depth) use (&$collect_groups, &$groups, $group_map) {

        if ($depth > 50) {
            return;
        }

        foreach ($group_map as $group_row) {

            if (((int) $group_row['parent_id']) !== $parent_id) {
                continue;
            }

            $groups[] = array(
                'id' => (int) $group_row['id'],
                'name' => (string) $group_row['name'],
                'depth' => $depth);

            $collect_groups((int) $group_row['id'], $depth + 1);
        }
    };

    $collect_groups(0, 0);

    return $groups;
}

// A product's price after a bulk change, in integer minor units. A money
// amount ('increase', 'decrease') arrives already in minor units; a
// percentage is the exact product, what is left rounded half away from zero
// by pg_percent_off() (an increase is a negative percentage off), so the
// result does not depend on the PHP version's round(). Either is rounded to
// $step, the shop currency's smallest unit (pg_shop_money_step()). A result at
// zero or below is the caller's to refuse.
function pg_explorer_bulk_product_new_price($old_price, $method, $value, $step = 1)
{
    $old_price = (int) $old_price;
    $new_price = $old_price;

    if ($method === 'increase') {
        $new_price = $old_price + $value;

    } elseif ($method === 'decrease') {
        $new_price = $old_price - $value;

    } elseif ($method === 'increase_percent') {
        $new_price = pg_percent_off($old_price, -(float) $value, $step);

    } elseif ($method === 'decrease_percent') {
        $new_price = pg_percent_off($old_price, (float) $value, $step);
    }

    // A float past what products.price holds stays a float for the caller to
    // refuse: the int cast wraps it on a 32-bit build.
    $new_price = pg_round_to_step(round($new_price), $step);

    return pg_product_price_too_large($new_price) ? $new_price : (int) $new_price;
}

// The value of a bulk price change, or null when it is empty, not a number,
// zero or below. An amount ('increase', 'decrease') is read by
// pg_normalize_amount(), as on the product screen, and returned in minor
// units; a percentage is a percentage and is not converted.
function pg_explorer_bulk_price_value($method, $value)
{
    $value = trim((string) $value);

    if (($method === 'increase') || ($method === 'decrease')) {
        $value = pg_normalize_amount($value);
    } else {
        $value = str_replace(',', '.', $value);
    }

    if (($value === '') || (is_numeric($value) == false) || ((float) $value <= 0)) {
        return null;
    }

    $value = (float) $value;

    if (($method === 'increase') || ($method === 'decrease')) {
        $value = $value * 100;
    }

    return $value;
}

// Why the figure typed for a bulk price change is refused, or '' when it is
// taken. $value is what the reader made of it (pg_explorer_bulk_price_value(),
// pg_products_mass_price_value()); $method is the word or the number of either
// screen, $typed the text of the box. An amount in a currency without decimals
// must be whole, one in any other has no third decimal; a percentage may have
// a fraction. Plain text.
function pg_products_mass_price_refusal($method, $value, $typed = null)
{
    if ($value === null) {
        return lang('Enter an amount for the price change.');
    }

    return in_array((string) $method, array('1', '2', 'increase', 'decrease'), true)
        ? pg_money_fraction_refusal(lang('Amount'), round((float) $value), pg_shop_currency_code(), null, $typed)
        : '';
}

// What a bulk price change did, for its result and the Site Log: the way it
// went and the amount typed, so a wrong one can be found and worked back.
// $method is the Catalog Manager's word or the products list's number
// (pg_bulk_price_change()): 1 and 3 lower, 2 and 4 raise; $value is minor
// units for an amount, else the percentage.
function pg_products_mass_price_note($method, $value)
{
    $method = (string) $method;
    $numbers = array('1' => 'decrease', '2' => 'increase', '3' => 'decrease_percent', '4' => 'increase_percent');
    $method = isset($numbers[$method]) ? $numbers[$method] : $method;

    if (($method === 'increase_percent') || ($method === 'decrease_percent')) {
        // As many places as were typed, none for a whole one.
        $places = 0;

        while (($places < 4) && (abs(round((float) $value, $places) - (float) $value) > 0.00001)) {
            $places++;
        }

        $amount = lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number((float) $value, $places))));
    } else {
        $amount = pg_money_placed(pg_money_figure(((float) $value) / 100, pg_shop_currency_code()), pg_order_log_currency_symbol());
    }

    return (strpos($method, 'increase') === 0)
        ? lang(array('string' => 'price raised by {var:1}', 'vars' => array($amount)))
        : lang(array('string' => 'price lowered by {var:1}', 'vars' => array($amount)));
}

// The sentence for the changed products that also have a price fixed in a
// market (pg_market_prices_count_products()), which no bulk change moves; ''
// for none.
function pg_products_mass_market_price_text($count)
{
    return ((int) $count > 0)
        ? lang(array('string' => 'Products that also have a fixed price in a market: {var:1}. That price did not change; change it on the product screen, under Prices by market.', 'vars' => array((int) $count)))
        : '';
}

// The value of the product list's Modify Selected price change, read as the
// Catalog Manager reads it (pg_explorer_bulk_price_value()): methods 1 and 2
// are an amount, returned in minor units, so 1.250 on a Turkish panel is
// twelve hundred and fifty, not 1,25; methods 3 and 4 are a percentage. Null
// for an unknown method or a value that is empty, not a number, zero or below.
function pg_products_mass_price_value($method, $value)
{
    $methods = array('1' => 'increase', '2' => 'decrease', '3' => 'increase_percent', '4' => 'decrease_percent');
    $method = (string) $method;

    if (!isset($methods[$method])) {
        return null;
    }

    $value = pg_explorer_bulk_price_value($methods[$method], $value);

    if ($value === null) {
        return null;
    }

    return (($method === '1') || ($method === '2')) ? (int) round($value) : (float) $value;
}

// The quantity of a bulk stock change in whole units, or null when it is
// empty, not a number or not whole. It is read by pg_normalize_amount(), as
// the price is, so a grouped figure (1.200 on a Turkish panel) is twelve
// hundred, not 1. A figure past what the stock column holds comes back as a
// float, for the caller to refuse (pg_inventory_quantity_too_large()).
function pg_explorer_bulk_quantity_value($value)
{
    $value = pg_normalize_amount(trim((string) $value));

    if (($value === '') || (is_numeric($value) == false) || ((float) $value != floor((float) $value))) {
        return null;
    }

    return pg_inventory_quantity_too_large($value) ? (float) $value : (int) $value;
}

// The quantity of the product list's Modify Selected stock change: read as
// the Catalog Manager reads it (pg_explorer_bulk_quantity_value()), and a
// whole count of zero or more, or null. That screen has no sign of its own
// for the figure: its method says which way it goes, so a decrease by -5
// would raise the stock.
function pg_products_mass_quantity_value($value)
{
    $value = trim((string) $value);

    if (strpos($value, '-') === 0) {
        return null;
    }

    return pg_explorer_bulk_quantity_value($value);
}

// A product's stock quantity after a bulk change: set to the value ('value'),
// raised by it ('increase') or lowered by it (anything else). Stock does not
// go negative: a shelf holds none or some. A result past what the column
// holds is returned as it is, for the caller to skip
// (pg_inventory_quantity_too_large()).
function pg_explorer_bulk_product_new_quantity($current_quantity, $mode, $value)
{
    if ($mode === 'value') {
        $new_quantity = $value;

    } elseif ($mode === 'increase') {
        $new_quantity = $current_quantity + $value;

    } else {
        $new_quantity = $current_quantity - $value;
    }

    if ($new_quantity < 0) {
        $new_quantity = 0;
    }

    return $new_quantity;
}

// The SET piece that writes a bulk stock change: a set value as itself, an
// increase or a decrease against the count the UPDATE finds, so a sale, a
// scan or another edit between the screen's read and its write is kept. A
// decrease stops at zero; an increase that would pass the column's top
// leaves the count as it is (the screen already counted one past the top
// from its own read). Pure.
function pg_explorer_bulk_quantity_sql($mode, $value)
{
    $value = max(0, (int) $value);

    if ($mode === 'value') {
        return "inventory_quantity = '" . $value . "'";
    }

    if ($mode === 'increase') {
        return 'inventory_quantity = IF(inventory_quantity <= ' . max(0, (int) PG_INVENTORY_QUANTITY_MAX - $value)
            . ', inventory_quantity + ' . $value . ', inventory_quantity)';
    }

    return 'inventory_quantity = IF(inventory_quantity > ' . $value . ', inventory_quantity - ' . $value . ', 0)';
}

// The locations the bulk panels offer for a quantity change, as id and
// name, default first; empty on a site without stock locations.
function pg_explorer_bulk_stock_location_options()
{
    $options = array();

    foreach (pg_stock_screen_locations() as $location) {
        $options[] = array('id' => (int) $location['id'], 'name' => pg_stock_location_label($location));
    }

    return $options;
}

// The out_of_stock assignment(s) of one product's bulk stock edit, by the
// rule every other stock writer follows (pg_product_out_of_stock_sql()):
// tracked with nothing left is marked, stamped only on the way in; anything
// else is not marked. $stored is the row before the write (inventory,
// inventory_quantity, out_of_stock), $inventory the tracking choice ('' for
// unchanged, '0' or '1') and $new_quantity the new count or null. An edit
// that moves neither tracking nor the count returns '' and leaves the mark.
function pg_products_bulk_out_of_stock_sql($stored, $inventory, $new_quantity)
{
    $inventory = (string) $inventory;

    if (($inventory === '') && ($new_quantity === null)) {
        return '';
    }

    $tracked = ($inventory !== '')
        ? ($inventory === '1')
        : ((string) ($stored['inventory'] ?? '') === '1');

    $quantity = ($new_quantity !== null) ? (int) $new_quantity : (int) ($stored['inventory_quantity'] ?? 0);

    return pg_product_out_of_stock_sql($tracked, $quantity, (string) ($stored['out_of_stock'] ?? ''));
}

// Whether the product list's Change Selected was asked for anything beside a
// price change. When it was not, a product whose price change is refused has
// nothing to write and is not counted as updated.
function pg_products_mass_change_besides_price($post, $quantity_value)
{
    return ((string) ($post['edit_enabled'] ?? '') !== '')
        || ((string) ($post['edit_inventory'] ?? '') !== '')
        || ($quantity_value !== null)
        || !empty($post['edit_allowed_zones'])
        || !empty($post['edit_disallowed_zones'])
        || ((string) ($post['edit_tax_rate_method'] ?? '') !== '')
        || (pg_products_mass_customs_values($post) !== array('hs_code' => null, 'origin_country' => null))
        || (pg_products_mass_shelf_value($post) !== null);
}

// What Change Selected leaves alone on one product because a bundle refresh
// would put it back: a bundle's stock always follows its contents, and a
// bundle priced as their sum takes no price of its own. $row holds bundle
// and bundle_pricing (null before the upgrade adds them). Pure.
function pg_products_mass_bundle_skips($row, $price_asked, $quantity_asked)
{
    $bundle = is_array($row) && !empty($row['bundle']);

    return array(
        'price' => $price_asked && $bundle && ((string) ($row['bundle_pricing'] ?? '') === 'sum'),
        'quantity' => $quantity_asked && $bundle,
    );
}

// The HS code and the country of origin Modify Selected asks for: null for
// no change, '' to clear (the shop default), the parsed value to set, or
// false when "Set to" holds a value the product screen would refuse or none.
function pg_products_mass_customs_values($post)
{
    $values = array();

    foreach (array('hs_code' => 'pg_product_hs_code_parse', 'origin_country' => 'pg_product_origin_country_parse') as $column => $parse) {
        $method = $post['edit_' . $column . '_method'] ?? '';
        $method = is_string($method) ? $method : '';

        if ($method === 'clear') {
            $values[$column] = '';
        } elseif ($method === 'set') {
            $value = $parse($post['edit_' . $column] ?? '');
            $values[$column] = ($value === '') ? false : $value;
        } else {
            $values[$column] = null;
        }
    }

    return $values;
}

// Why the product list's Modify Selected submit cannot be carried out, or ''
// when it can: a stock process with no figure ('quantity_missing'), a tax
// rate to set with none or no number ('tax_rate_missing'), one outside
// 0..100 ('tax_rate_range'), or a shipping zone both allowed and disallowed
// ('zones_overlap': the allow ran first and the disallow removed it again),
// or an HS code or a country of origin to set that is empty
// ('hs_code_missing', 'origin_country_missing') or not valid
// ('hs_code_invalid', 'origin_country_invalid'), or a shelf address to set
// that is empty ('shelf_missing') or too long ('shelf_too_long'). The screen
// refuses the whole submit, before any product is touched.
function pg_products_mass_edit_problem($post)
{
    $process = (string) ($post['edit_inventory_quantity_process'] ?? '');

    if (in_array($process, array('value', 'increase', 'decrease'), true)
        && (trim((string) ($post['edit_inventory_quantity'] ?? '')) === '')) {
        return 'quantity_missing';
    }

    if ((string) ($post['edit_tax_rate_method'] ?? '') === 'set') {
        $rate = (string) ($post['edit_tax_rate_value'] ?? '');
        $problem = pg_tax_rate_problem($rate);

        if ($problem === 'out_of_range') {
            return 'tax_rate_range';
        }

        if (($problem !== '') || (trim($rate) === '')) {
            return 'tax_rate_missing';
        }
    }

    $allowed = array_filter(array_map('trim', explode(',', (string) ($post['edit_allowed_zones'] ?? ''))), 'strlen');
    $disallowed = array_filter(array_map('trim', explode(',', (string) ($post['edit_disallowed_zones'] ?? ''))), 'strlen');

    if (array_intersect($allowed, $disallowed)) {
        return 'zones_overlap';
    }

    foreach (pg_products_mass_customs_values($post) as $column => $value) {
        if ($value === false) {
            $typed = $post['edit_' . $column] ?? '';
            return (is_scalar($typed) && (trim((string) $typed) === '')) ? $column . '_missing' : $column . '_invalid';
        }
    }

    if (pg_products_mass_shelf_value($post) === false) {
        return (pg_bin_clean($post['edit_shelf'] ?? '') === '') ? 'shelf_missing' : 'shelf_too_long';
    }

    return '';
}

// Whether a bulk change of the count leaves a product alone because it does
// not track stock: a location's count is kept for tracked products only
// (pg_stock_change()). $inventory is the tracking as stored, $choice what the
// same edit sets it to ('' = as it is). Pure.
function pg_products_bulk_count_untracked($by_location, $inventory, $choice)
{
    return $by_location && ((string) (((string) $choice !== '') ? $choice : $inventory) !== '1');
}

// What the location writer's answer means for one product of a bulk change:
// '' written, 'too_large' past what a count holds, 'failed' any other
// refusal. Pure.
function pg_products_bulk_location_left($result)
{
    if (!empty($result['ok'])) {
        return '';
    }

    return ((string) ($result['error'] ?? '') === 'too_many') ? 'too_large' : 'failed';
}

// The sentences, plain text, about the products a bulk edit left as they
// were: $left is array('bundle_price' => names, 'bundle_stock' => names,
// 'untracked' => names, 'failed' => names), each may be missing.
function pg_products_bulk_left_sentences(array $left)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');

    $sentences = array();

    foreach (array('bundle_price', 'bundle_stock', 'untracked', 'failed') as $reason) {
        if (empty($left[$reason])) {
            continue;
        }

        $vars = array(pg_bulk_result_names($left[$reason]));

        if ($reason === 'bundle_price') {
            $sentences[] = lang(array('string' => 'The price was left alone on these bundles, because it is the sum of their products: {var:1}.', 'vars' => $vars));
        } elseif ($reason === 'bundle_stock') {
            $sentences[] = lang(array('string' => 'The stock quantity was left alone on these bundles, because it follows their products: {var:1}.', 'vars' => $vars));
        } elseif ($reason === 'untracked') {
            $sentences[] = lang(array('string' => 'The stock quantity was left alone on these products, because they do not track stock: {var:1}.', 'vars' => $vars));
        } else {
            $sentences[] = lang(array('string' => 'The stock quantity could not be changed on these products: {var:1}.', 'vars' => $vars));
        }
    }

    return $sentences;
}

// The status of the Catalog Manager's bulk edit answer: 'error' when no
// product was written (every change was refused), so the panel stays open on
// the values; 'partial' when some product kept its price or its count
// ($left counts those left for another reason than the figure), or was not
// added to a variant set it does not fit; 'success' otherwise. Pure.
function pg_explorer_bulk_edit_status($updated, $price_skipped, $price_too_large, $quantity_too_large, $set_refused = 0, $left = 0)
{
    if ((int) $updated <= 0) {
        return 'error';
    }

    return (($price_skipped > 0) || ($price_too_large > 0) || ($quantity_too_large > 0) || ($set_refused > 0) || ($left > 0)) ? 'partial' : 'success';
}

// ── Bulk product edit: the choices the panel can offer ──────────
//
// Which fields the panel draws depends on what this installation
// actually has: shipping zones exist only with shipping switched on,
// barcodes only with the barcode feature enabled. Asking here rather
// than guessing in the browser keeps one answer to "is this on".
function pg_explorer_handle_bulk_product_options($type, $request, $user)
{
    if (pg_catalog_access($user) == false) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $bulk_zones = array();
    $bulk_shipping = (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING);

    if ($bulk_shipping) {
        foreach ((array) db_items("SELECT id, name FROM zones ORDER BY name") as $zone_row) {
            $bulk_zones[] = array('id' => (int) $zone_row['id'], 'name' => (string) $zone_row['name']);
        }
    }

    $bulk_groups = pg_explorer_bulk_product_group_options(pg_catalog_group_map());

    // How many subscriptions follow a price changed for the products the
    // panel was opened on.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_price_subscriptions.php');
    $bulk_items = (isset($request['items']) && is_array($request['items'])) ? array_filter($request['items'], 'is_scalar') : array();

    respond(array(
        'status' => 'success',
        'request' => $type,
        'shipping' => $bulk_shipping,
        'zones' => $bulk_zones,
        'barcode_ready' => (defined('BARCODE_ENABLED') && BARCODE_ENABLED),
        // Decoded on the way out: the setting is stored HTML-encoded
        // ("&#8378;"), and the panel escapes what it prints, so a
        // symbol sent as an entity would be shown as its own source.
        'currency_symbol' => html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'),
        // The locations a quantity change can go to, default first; empty
        // on a site without stock locations, which keeps the one total.
        'stock_locations' => pg_explorer_bulk_stock_location_options(),
        'price_subscriptions_html' => pg_product_price_ahead_html($bulk_items, $user),
        'groups' => $bulk_groups));
}

// ── Bulk product edit: apply ────────────────────────────────────
//
// What edit_products.php did to a checked list, on the selection.
// Every field is optional; an untouched one is not written.
//
// Two rules carried over from that screen because they are about
// money rather than about code:
//
//   A decrease that would take a price to zero or below is refused for
//   that product rather than clamped -- a zero-priced article in a shop
//   is a giveaway, and silently making one is worse than skipping it.
//   The response says how many were left alone.
//
//   Prices are integer kuruş, and a percentage produces fractions of
//   one. round() rather than a cast: the cast truncates, and the card
//   and the feed then disagree by a kuruş.
function pg_explorer_handle_products_bulk_edit($type, $request, $user)
{
    if (pg_catalog_access($user) == false) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $items = isset($request['items']) ? $request['items'] : array();
    $set = (isset($request['set']) && is_array($request['set'])) ? $request['set'] : array();

    if ((is_array($items) == false) || (count($items) == 0) || (count($set) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');

    $product_ids = array();
    $gone = 0;

    foreach ($items as $item) {

        $item_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($item_id <= 0) {
            continue;
        }

        // Only live products: a binned one is restored before it is
        // edited, the same way the rest of this screen treats the bin.
        $product_row = db_item(
            "SELECT id, name, price
            FROM products
            WHERE id = '" . e($item_id) . "'" . pg_catalog_live_filter('products'));

        if ($product_row) {
            $product_ids[$item_id] = $product_row;
        } else {
            $gone++;
        }
    }

    if (count($product_ids) == 0) {
        respond(array('status' => 'error', 'message' => ($gone > 0) ? pg_bulk_result_gone_sentence($gone) : lang('Sorry, we could not accept your request.')));
    }

    // What the panel asked for, read once.
    $bulk_enabled = (isset($set['enabled']) && in_array((string) $set['enabled'], array('0', '1'), true)) ? (string) $set['enabled'] : '';
    $bulk_price_method = isset($set['price_method']) ? (string) $set['price_method'] : '';
    $bulk_price_value = isset($set['price_value']) ? (string) $set['price_value'] : '';
    $bulk_inventory = (isset($set['inventory']) && in_array((string) $set['inventory'], array('0', '1'), true)) ? (string) $set['inventory'] : '';
    $bulk_quantity_mode = isset($set['quantity_mode']) ? (string) $set['quantity_mode'] : '';
    $bulk_quantity_value = isset($set['quantity_value']) ? trim((string) $set['quantity_value']) : '';
    // With stock locations a quantity change goes to one location (0 = the
    // default) through the writer, which keeps the total the sum.
    $bulk_by_location = (bool) pg_stock_screen_locations();
    $bulk_quantity_location = (int) (isset($set['quantity_location']) ? $set['quantity_location'] : 0);
    $bulk_tax_method = isset($set['tax_method']) ? (string) $set['tax_method'] : '';
    $bulk_allow_zones = (isset($set['allow_zones']) && is_array($set['allow_zones'])) ? $set['allow_zones'] : array();
    $bulk_disallow_zones = (isset($set['disallow_zones']) && is_array($set['disallow_zones'])) ? $set['disallow_zones'] : array();
    $bulk_add_group = (int) (isset($set['add_group']) ? $set['add_group'] : 0);
    $bulk_remove_group = (int) (isset($set['remove_group']) ? $set['remove_group'] : 0);
    $bulk_barcodes = (isset($set['assign_barcodes']) && ($set['assign_barcodes'] == '1'));

    if (in_array($bulk_price_method, array('increase', 'decrease', 'increase_percent', 'decrease_percent'), true) == false) {
        $bulk_price_method = '';
    }

    if ($bulk_price_method !== '') {

        $bulk_price_typed = $bulk_price_value;
        $bulk_price_value = pg_explorer_bulk_price_value($bulk_price_method, $bulk_price_value);

        $bulk_price_refusal = pg_products_mass_price_refusal($bulk_price_method, $bulk_price_value, $bulk_price_typed);

        if ($bulk_price_refusal !== '') {
            respond(array('status' => 'error', 'message' => $bulk_price_refusal));
        }
    }

    if (in_array($bulk_quantity_mode, array('value', 'increase', 'decrease'), true) == false) {
        $bulk_quantity_mode = '';
    }

    if ($bulk_quantity_mode !== '') {

        // A whole count of zero or more, as Modify Selected reads it: the
        // mode says which way it goes, and the SET piece would turn a
        // negative figure into 0 (a set) or into no change at all.
        $bulk_quantity_value = pg_products_mass_quantity_value($bulk_quantity_value);

        if ($bulk_quantity_value === null) {
            respond(array('status' => 'error', 'message' => lang('Enter an inventory quantity.')));
        }

        if (pg_inventory_quantity_too_large($bulk_quantity_value)) {
            respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} is too large.', 'vars' => array(lang('Inventory Quantity'))))));
        }
    }

    $bulk_tax_sql = '';

    if ($bulk_tax_method === 'zone') {

        // NULL rather than zero: "follow the zone" and "zero-rated"
        // are different statements about an article.
        $bulk_tax_sql = "tax_rate = NULL,";

    } elseif ($bulk_tax_method === 'set') {

        $bulk_tax_value = isset($set['tax_value']) ? $set['tax_value'] : '';

        // Outside 0..100 is a typo: parse_tax_rate() would hold it to the
        // bound and store a rate nobody typed.
        if (pg_tax_rate_problem($bulk_tax_value) === 'out_of_range') {
            respond(array('status' => 'error', 'message' => lang('Enter a tax rate between 0 and 100.')));
        }

        $bulk_tax_rate = parse_tax_rate($bulk_tax_value);

        if ($bulk_tax_rate === NULL) {
            // Asking to set a rate and giving none is a mistake, not an
            // instruction to clear: clearing has its own option.
            respond(array('status' => 'error', 'message' => lang('Enter a tax rate, or choose to follow the tax zone.')));
        }

        $bulk_tax_sql = "tax_rate = '" . e($bulk_tax_rate) . "',";
    }

    if ($bulk_remove_group > 0) {
        // Taking a product out of every group it is in would leave it
        // reachable only from All Products, which no operator means by
        // "remove from this group".
        $bulk_remove_group = isset(pg_catalog_group_map()[$bulk_remove_group]) ? $bulk_remove_group : 0;
    }

    if (($bulk_add_group > 0) && (isset(pg_catalog_group_map()[$bulk_add_group]) == false)) {
        $bulk_add_group = 0;
    }

    $anything =
        ($bulk_enabled !== '')
        || ($bulk_price_method !== '')
        || ($bulk_inventory !== '')
        || ($bulk_quantity_mode !== '')
        || ($bulk_tax_sql !== '')
        || (count($bulk_allow_zones) > 0)
        || (count($bulk_disallow_zones) > 0)
        || ($bulk_add_group > 0)
        || ($bulk_remove_group > 0)
        || $bulk_barcodes;

    if ($anything == false) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    // Every field but the price and the stock count is written to each
    // product; those two can be refused for one product, and a product
    // whose only change was refused is neither written nor counted.
    $bulk_asks_besides_figures =
        ($bulk_enabled !== '')
        || ($bulk_inventory !== '')
        || ($bulk_tax_sql !== '')
        || (count($bulk_allow_zones) > 0)
        || (count($bulk_disallow_zones) > 0)
        || ($bulk_add_group > 0)
        || ($bulk_remove_group > 0)
        || $bulk_barcodes;

    // A variant set takes only products that fit it (one option of each set
    // attribute, a combination no other member has): the others are left
    // out of the group, keep the rest of the edit and are named below.
    $set_refusals = array();

    if ($bulk_add_group > 0) {
        foreach (pg_variant_set_group_add_problems($bulk_add_group, array_keys($product_ids)) as $problem) {
            $set_refusals[$problem['product_id']] = $problem;
        }
    }

    $bulk_asks_besides_group =
        ($bulk_enabled !== '')
        || ($bulk_inventory !== '')
        || ($bulk_tax_sql !== '')
        || (count($bulk_allow_zones) > 0)
        || (count($bulk_disallow_zones) > 0)
        || ($bulk_remove_group > 0)
        || $bulk_barcodes;

    $updated = 0;
    $quantity_changed = 0;
    $price_changed = 0;
    $price_changed_ids = array();
    $price_skipped = 0;
    $price_too_large = 0;
    $quantity_too_large = 0;
    // The names of the products that kept a price or a count, by reason.
    $left = array();
    $barcodes_assigned = 0;
    $notes = array();

    // The groups whose products this edit changes, and the products the
    // search pages' tag clouds have to follow once all is written.
    $changed_groups = array();
    $cloud_product_ids = array();

    // The products this edit switches off are told about once it is done:
    // where they go on being sold.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');
    $on_sale_before = ($bulk_enabled === '0') ? pg_products_on_sale_among(array_keys($product_ids)) : array();

    // And those whose price it changes: how many subscriptions follow the
    // new one.
    $price_renewed = array();

    if ($bulk_price_method !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_price_subscriptions.php');
        $price_renewed = pg_product_price_renewed(array_keys($product_ids));
    }

    foreach ($product_ids as $product_id => $product_row) {

        $sql_parts = array();

        // The price and the count first, without a write: a product whose
        // only change is refused is skipped before anything is written.
        $price_written = false;

        // A bundle's stock follows its products and a summed price is
        // theirs: the refresh below would put either back.
        $bundle_skips = pg_products_mass_bundle_skips(
            pg_bundles_ready() ? db_item("SELECT bundle, bundle_pricing FROM products WHERE id = '" . e($product_id) . "'") : null,
            $bulk_price_method !== '',
            $bulk_quantity_mode !== '');

        if ($bundle_skips['price']) {
            $left['bundle_price'][] = $product_row['name'];
        } elseif ($bulk_price_method !== '') {

            $new_price = pg_explorer_bulk_product_new_price($product_row['price'], $bulk_price_method, $bulk_price_value, pg_shop_money_step());

            // A result the column cannot hold is skipped and counted, not
            // cut to the column's top.
            if (pg_product_price_too_large($new_price)) {
                $price_too_large++;
            } elseif ($new_price <= 0) {
                $price_skipped++;
            } else {
                $price_written = true;
            }
        }

        $new_quantity = null;
        $stock_stored = null;
        $quantity_written = false;

        if (($bulk_quantity_mode !== '') || ($bulk_inventory !== '')) {
            $stock_stored = db_item("SELECT inventory, inventory_quantity, out_of_stock FROM products WHERE id = '" . e($product_id) . "'");
        }

        if ($bundle_skips['quantity']) {
            $left['bundle_stock'][] = $product_row['name'];
        } elseif (($bulk_quantity_mode !== '') && pg_products_bulk_count_untracked($bulk_by_location, $stock_stored['inventory'] ?? '', $bulk_inventory)) {
            $left['untracked'][] = $product_row['name'];
        } elseif ($bulk_quantity_mode !== '') {

            $current_quantity = (int) ($stock_stored['inventory_quantity'] ?? 0);

            $new_quantity = pg_explorer_bulk_product_new_quantity($current_quantity, $bulk_quantity_mode, $bulk_quantity_value);

            // An increase past what the column holds keeps the stock as it
            // is and is counted, not cut to the column's top.
            if (pg_inventory_quantity_too_large($new_quantity)) {
                $quantity_too_large++;
                $new_quantity = null;
            } else {
                $quantity_written = true;
            }
        }

        if (!$bulk_asks_besides_figures && !$price_written && !$quantity_written) {
            continue;
        }

        $set_refused = isset($set_refusals[(int) $product_id]);

        if ($set_refused && !$bulk_asks_besides_group && !$price_written && !$quantity_written) {
            continue;
        }

        if ($bulk_enabled !== '') {

            $cloud_product_ids[] = (int) $product_id;
            $sql_parts[] = "enabled = '" . e($bulk_enabled) . "'";

            // The SEO keyword check applies only to an enabled product and
            // only stale rows are recalculated (seo.php).
            $sql_parts[] = "seo_analysis_current = '0'";
        }

        if ($price_written) {
            $sql_parts[] = "price = '" . e($new_price) . "'";
            $price_changed++;
            $price_changed_ids[] = (int) $product_id;
        }

        if ($quantity_written) {
            $quantity_changed++;

            if ($bulk_by_location) {
                // Written by location after the row, and the mark with it.
                $new_quantity = null;
            } else {
                $sql_parts[] = pg_explorer_bulk_quantity_sql($bulk_quantity_mode, $bulk_quantity_value);
            }
        }

        // An increase or a decrease ends where the UPDATE finds the count,
        // not where this read put it: its out-of-stock mark is set from the
        // stored row after the write.
        $relative_write = ($new_quantity !== null) && ($bulk_quantity_mode !== 'value');

        if ($bulk_inventory !== '') {
            $sql_parts[] = "inventory = '" . e($bulk_inventory) . "'";
        }

        // Out of stock is a consequence, not a field the panel offers: a
        // tracked product left with nothing is marked (it shows in the Out
        // of Stock view), tracking switched off or stock back on the shelf
        // takes the mark off.
        if ($stock_stored && !$relative_write) {
            $out_of_stock_sql = pg_products_bulk_out_of_stock_sql($stock_stored, $bulk_inventory, $new_quantity);

            if ($out_of_stock_sql !== '') {
                $sql_parts[] = $out_of_stock_sql;
            }
        }

        foreach ($bulk_allow_zones as $zone_id) {

            $zone_id = (int) $zone_id;

            if ($zone_id <= 0) {
                continue;
            }

            if (db_value("SELECT COUNT(*) FROM products_zones_xref WHERE (product_id = '" . e($product_id) . "') AND (zone_id = '" . e($zone_id) . "')") == 0) {
                db("INSERT INTO products_zones_xref (product_id, zone_id) VALUES ('" . e($product_id) . "', '" . e($zone_id) . "')");
            }
        }

        foreach ($bulk_disallow_zones as $zone_id) {

            $zone_id = (int) $zone_id;

            if ($zone_id <= 0) {
                continue;
            }

            db("DELETE FROM products_zones_xref WHERE (product_id = '" . e($product_id) . "') AND (zone_id = '" . e($zone_id) . "')");
        }

        // A product sits in as many groups as it likes, so adding is an
        // insert if it is not already there and removing takes it out
        // of that one group only -- it keeps selling and keeps the
        // others, which is what the row menu's "remove from group"
        // already means here.
        $group_changed = false;

        if (($bulk_add_group > 0) && !$set_refused) {

            if (db_value("SELECT COUNT(*) FROM products_groups_xref WHERE (product = '" . e($product_id) . "') AND (product_group = '" . e($bulk_add_group) . "')") == 0) {

                $next_order = (int) db_value("SELECT MAX(sort_order) FROM products_groups_xref WHERE product_group = '" . e($bulk_add_group) . "'") + 1;

                db(
                    "INSERT INTO products_groups_xref (product, product_group, sort_order)
                    VALUES ('" . e($product_id) . "', '" . e($bulk_add_group) . "', '" . e($next_order) . "')");

                // A variant added to a set gets the set's form.
                pg_variant_set_form_joined($bulk_add_group, array($product_id));

                $group_changed = true;
                $changed_groups[$bulk_add_group] = true;
            }
        }

        if ($bulk_remove_group > 0) {
            db(
                "DELETE FROM products_groups_xref
                WHERE (product = '" . e($product_id) . "') AND (product_group = '" . e($bulk_remove_group) . "')");

            if (mysqli_affected_rows(db::$con) > 0) {
                $group_changed = true;
                $changed_groups[$bulk_remove_group] = true;
            }
        }

        if ($group_changed) {
            $cloud_product_ids[] = (int) $product_id;
        }

        if ($bulk_barcodes) {
            // Skips a product that already carries one, and says so by
            // returning nothing: relabelling an article that is already
            // on a shelf is not what "assign barcodes" means.
            if (pg_assign_product_barcode($product_id) !== '') {
                $barcodes_assigned++;
            }
        }

        // The stock as stored, when this edit may move it: compared
        // with the row after the write, so only the products whose
        // stock really moved are announced. A selection is a few rows
        // an operator changed on purpose, not an import, so each one
        // is announced the way edit_products.php announces it.
        $stock_was = (($bulk_quantity_mode !== '') || ($bulk_inventory !== ''))
            ? db_item("SELECT inventory, inventory_quantity FROM products WHERE id = '" . e($product_id) . "'")
            : null;

        // Not for a count already found too large above: it is counted once.
        $location_write = $bulk_by_location && $quantity_written;
        $location_left_only = false;

        if ((count($sql_parts) > 0) || ($bulk_tax_sql !== '') || $location_write) {

            $audit_before = pg_audit_fetch('products', $product_id);
            db(
                "UPDATE products
                SET
                    " . $bulk_tax_sql . "
                    " . implode(",\n                            ", $sql_parts) . (count($sql_parts) > 0 ? "," : "") . "
                    timestamp = UNIX_TIMESTAMP(),
                    user = '" . e($user['id']) . "'
                WHERE id = '" . e($product_id) . "'");

            if ($bulk_tax_sql !== '') {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');
                pg_products_on_behalf_untax(array($product_id));
            }

            pg_audit_record('update', 'products', $product_id, $audit_before);

            // Stock locations: rows follow the tracking chosen.
            if ($bulk_inventory !== '') {
                pg_stock_tracking_sync(array((int) $product_id));
            }

            if ($relative_write) {
                pg_stock_refresh_out_of_stock($product_id);
            }

            // The quantity at the chosen location, once tracking is written.
            // One the writer refuses kept its count: it is told, and not
            // counted as updated when the count was all that was asked.
            if ($location_write) {
                $location_result = pg_stock_bulk_write($product_id, $bulk_quantity_location, $bulk_quantity_mode, $bulk_quantity_value, 'bulk_edit');

                $location_left = pg_products_bulk_location_left($location_result);

                if ($location_left !== '') {
                    $quantity_changed--;
                    $location_left_only = !$price_written && ($set_refused ? !$bulk_asks_besides_group : !$bulk_asks_besides_figures);

                    if ($location_left === 'too_large') {
                        $quantity_too_large++;
                    } else {
                        $left['failed'][] = $product_row['name'];
                    }
                }

                pg_stock_refresh_out_of_stock($product_id);
            }

            // A bundle's stock (and a summed price) is worked out from its
            // components: whatever this edit wrote there is put back
            // (includes/fn/bundles.php).
            pg_bundle_refresh((int) $product_id);

            if ($price_written) {
                pg_price_history_queue($product_id, 'panel');
            }

            if ($stock_was) {
                $stock_now = db_item("SELECT inventory, inventory_quantity FROM products WHERE id = '" . e($product_id) . "'");
                $stock_delta = $stock_now ? pg_product_stock_delta(
                    ((string) $stock_was['inventory'] === '1'),
                    $stock_was['inventory_quantity'],
                    ((string) $stock_now['inventory'] === '1'),
                    $stock_now['inventory_quantity']) : null;

                if ($stock_delta) {
                    pg_product_stock_changed((int) $product_id, $stock_delta[0], $stock_delta[1], 'bulk_edit');
                }
            }
        }

        // Whatever wrote a price, a stock figure or the enabled state
        // (a disabled product is listed with quantity 0) has to tell the
        // marketplaces, and this panel writes all three. edit_products.php
        // -- the screen this one replaced -- has always done it; the
        // line did not come across, so a bulk change was the one way
        // to move a price that never reached n11. A category's price rule
        // follows the product's groups, so a change of group counts too.
        if (
            (($bulk_price_method !== '') || ($bulk_quantity_mode !== '') || ($bulk_inventory !== '') || ($bulk_enabled !== '')
                || ($bulk_tax_sql !== '') || $group_changed)
            && function_exists('pg_marketplace_product_changed')
        ) {
            pg_marketplace_product_changed($product_id);
        }

        if (!$location_left_only) {
            $updated++;
        }
    }

    // A product skipped because its price would have gone to zero or
    // below kept its price and gets no history row.
    pg_price_history_flush();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
    pg_tag_cloud_follow_products($cloud_product_ids);

    if ($changed_groups) {
        pg_product_groups_changed(array_keys($changed_groups), $user['id']);
    }

    // What was actually done, in the operator's words rather than a
    // bare count: a run that changed the price and the stock of eleven
    // products should say so.
    if ($bulk_enabled !== '') {
        $notes[] = ($bulk_enabled === '1') ? lang('published') : lang('unpublished');
    }

    if ($price_changed > 0) {
        $notes[] = pg_products_mass_price_note($bulk_price_method, $bulk_price_value);
    }

    if ($bulk_inventory !== '') {
        $notes[] = ($bulk_inventory === '1') ? lang('stock tracking on') : lang('stock tracking off');
    }

    if ($quantity_changed > 0) {
        $notes[] = lang('stock quantity changed');
    }

    if ($bulk_tax_sql !== '') {
        $notes[] = ($bulk_tax_method === 'zone') ? lang('tax rate cleared') : lang('tax rate changed');
    }

    if ((count($bulk_allow_zones) > 0) || (count($bulk_disallow_zones) > 0)) {
        $notes[] = lang('shipping zones changed');
    }

    if (($bulk_add_group > 0) && (count($set_refusals) < count($product_ids))) {
        $notes[] = lang('added to a product group');
    }

    if ($bulk_remove_group > 0) {
        $notes[] = lang('removed from a product group');
    }

    if (count($notes) == 0) {
        $message = ($updated == 1)
            ? lang(array('string' => '{var:1} product was updated', 'vars' => $updated))
            : lang(array('string' => '{var:1} products were updated', 'vars' => $updated));
    } elseif ($updated == 1) {
        $message = lang(array(
            'string' => '{var:1} product was updated ({var:2}).',
            'vars' => array($updated, implode(', ', $notes))));
    } else {
        $message = lang(array(
            'string' => '{var:1} products were updated ({var:2}).',
            'vars' => array($updated, implode(', ', $notes))));
    }

    // Everything below is appended as its own sentence, so the count
    // has to end like one.
    if (mb_substr($message, -1) !== '.') {
        $message .= '.';
    }

    if ($bulk_barcodes) {
        $message .= ' ' . lang(array('string' => '{var:1} barcode(s) assigned.', 'vars' => array($barcodes_assigned)));
    }

    $market_price_text = pg_products_mass_market_price_text(pg_market_prices_count_products($price_changed_ids));

    if ($market_price_text !== '') {
        $message .= ' ' . $market_price_text;
    }

    if ($price_skipped > 0) {
        $message .= ' ' . lang(array(
            'string' => 'The price was left alone on {var:1} of them, because the change would have taken it to zero or below.',
            'vars' => $price_skipped));
    }

    if ($price_too_large > 0) {
        $message .= ' ' . lang(array(
            'string' => 'The price was left alone on {var:1} of them, because the new price would be too large.',
            'vars' => $price_too_large));
    }

    if ($quantity_too_large > 0) {
        $message .= ' ' . lang(array(
            'string' => 'The stock quantity was left alone on {var:1} of them, because the new quantity would be too large.',
            'vars' => $quantity_too_large));
    }

    foreach (pg_products_bulk_left_sentences($left) as $sentence) {
        $message .= ' ' . $sentence;
    }

    if ($gone > 0) {
        $message .= ' ' . pg_bulk_result_gone_sentence($gone);
    }

    $stock_forgotten = pg_stock_closed_forgotten_text();

    if ($stock_forgotten !== '') {
        $message .= ' ' . $stock_forgotten;
    }

    if ($set_refusals) {
        $message .= ' ' . pg_variant_set_switch_sentence(array_values($set_refusals), 'db_value', lang('These products were not added to the variant set, because they do not fit its other products:'));
    }

    log_activity($message, $_SESSION['sessionusername']);

    // The text reads complete by itself; message_html is the same with the
    // links in it, '' when nothing goes on anywhere.
    $off_sale_facts = pg_product_switched_off_facts($on_sale_before);
    $off_sale_text = pg_product_off_sale_sentence($off_sale_facts, false);
    $message_html = '';

    if ($off_sale_text !== '') {
        $message_html = h($message) . ' ' . pg_product_off_sale_sentence($off_sale_facts);
        $message .= ' ' . $off_sale_text;
    }

    $price_told = $price_renewed ? pg_product_price_told($price_renewed, $user) : array('text' => '', 'html' => '');

    if ($price_told['text'] !== '') {
        $message_html = (($message_html !== '') ? $message_html : h($message)) . ' ' . $price_told['html'];
        $message .= ' ' . $price_told['text'];
    }

    respond(array(
        'status' => pg_explorer_bulk_edit_status($updated, $price_skipped, $price_too_large, $quantity_too_large, count($set_refusals), count($left) + $gone),
        'request' => $type,
        'updated' => $updated,
        'price_skipped' => $price_skipped,
        'price_too_large' => $price_too_large,
        'quantity_too_large' => $quantity_too_large,
        'set_refused' => array_keys($set_refusals),
        'barcodes' => $barcodes_assigned,
        'message_html' => $message_html,
        'message' => $message));
}
