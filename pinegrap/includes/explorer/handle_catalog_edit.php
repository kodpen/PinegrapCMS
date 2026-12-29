<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Catalog Manager's quick edit of one product field and the commerce
 * access sub-actions (read and write the basic users' commerce rights). Each
 * handler answers through respond(), which ends the request.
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

// A price typed in the currency, in integer minor units, or null when it is
// empty, not a number or below zero. It is read by pg_normalize_amount(),
// as on the product screen: 1.250,00 and 1,250.00 are both 1250, and a
// single separator with three digits after it is read by the panel language.
// round() rather than a cast: the cast truncates and the card and the feed
// then disagree by a kuruş. Zero is allowed and negative is not: a shop
// really does carry free articles -- donations, account payments -- but
// nothing costs less than nothing.
function pg_explorer_catalog_quick_price($value)
{
    $number = pg_normalize_amount((string) $value);

    if (($number === '') || (is_numeric($number) == false)) {
        return null;
    }

    // Kept a float until it is known to fit, so a 32-bit build cannot wrap
    // a large amount before the caller bounds it.
    $number = round(((float) $number) * 100);

    if ($number < 0) {
        return null;
    }

    return pg_product_price_too_large($number) ? $number : (int) $number;
}

// A typed stock count in whole units, or null when it is empty, not a number
// or not whole. It is read by pg_normalize_amount(), as the price is, so a
// grouped figure (1.200 on a Turkish panel) is twelve hundred, not 1. Stock
// does not go negative: a shelf holds none or some. A count past what the
// column holds comes back as a float, for the caller to refuse
// (pg_inventory_quantity_too_large()).
function pg_explorer_catalog_quick_quantity($value)
{
    $value = pg_normalize_amount((string) $value);

    if (($value === '') || (is_numeric($value) == false) || ((float) $value != floor((float) $value))) {
        return null;
    }

    if (pg_inventory_quantity_too_large($value)) {
        return (float) $value;
    }

    $number = (int) $value;

    if ($number < 0) {
        $number = 0;
    }

    return $number;
}

// The width a column type declares ('varchar(255)' is 255), or 0 when it
// declares none.
function pg_explorer_column_length($column_type)
{
    if (preg_match('/\((\d+)\)/', (string) $column_type, $matches)) {
        return (int) $matches[1];
    }

    return 0;
}

// Whether the stored value is no longer the one the edit started from: an order
// took stock, or another screen wrote the row, after the list was drawn, or
// since the edit that an Undo takes back. $was is that value in the box's own
// spelling, null when the caller names none. A row that already holds the new
// value has nothing left to write over. Pure.
function pg_explorer_catalog_quick_moved($field, $was, $stored, $new)
{
    if (($was === null) || (is_scalar($was) == false) || ((string) $stored === (string) $new)) {
        return false;
    }

    if ($field === 'price') {
        $was = pg_explorer_catalog_quick_price($was);
    } elseif ($field === 'quantity') {
        $was = pg_explorer_catalog_quick_quantity($was);
    } else {
        return trim((string) $was) !== trim((string) $stored);
    }

    return ($was === null) || ((string) $was !== (string) $stored);
}

// What the screen says when the stored value moved: it is named, and stays.
function pg_explorer_catalog_quick_moved_text($field, $stored)
{
    if ($field === 'price') {
        return lang(array('string' => 'The price of this product changed meanwhile: it is now {var:1}, and it was left as it is.', 'vars' => array(pg_money_figure(((int) $stored) / 100, pg_shop_currency_code()))));
    }

    if ($field === 'quantity') {
        return lang(array('string' => 'The stock of this product changed meanwhile: it is now {var:1}, and it was left as it is.', 'vars' => array(pg_format_number((int) $stored, 0))));
    }

    return lang(array('string' => 'The name of this product changed meanwhile: it is now "{var:1}", and it was left as it is.', 'vars' => array((string) $stored)));
}

// The three figures a shop changes all day -- price, stock and the name
// the storefront prints -- edited where they are already being read.
// The bulk panel exists for a selection and the product screen for
// everything else; neither is the right amount of ceremony for "this
// one is two lira more than it says".
//
// Deliberately three fields and no more. A general "set any column"
// endpoint would have to re-implement every rule the product screen
// carries (addresses, variant attributes, tax, zones) or quietly skip
// them, and quietly skipping them is how a catalog drifts.
function pg_explorer_handle_catalog_quick_edit($type, $request, $user)
{
    if (pg_catalog_access($user) == false) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $quick_id = (int) (isset($request['item_id']) ? $request['item_id'] : 0);
    $quick_field = isset($request['field']) ? (string) $request['field'] : '';
    $quick_value = isset($request['value']) ? trim((string) $request['value']) : '';

    if (($quick_id <= 0) || (in_array($quick_field, array('price', 'quantity', 'short_description'), true) == false)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    // Live rows only, the same rule the rest of this screen follows: a
    // product in the bin is restored before it is edited.
    $quick_row = db_item(
        "SELECT id, name, price, inventory, inventory_quantity, out_of_stock, short_description"
        . (pg_bundles_ready() ? ', bundle, bundle_pricing' : '') . "
        FROM products
        WHERE id = '" . e($quick_id) . "'" . pg_catalog_live_filter('products'));

    if (!$quick_row) {
        respond(array('status' => 'error', 'message' => lang('Sorry, we could not accept your request.')));
    }

    $quick_sql = '';
    $quick_note = '';

    // The column the field writes and the value it is given, compared
    // with the row as read above: the same value again announces
    // nothing.
    $quick_target = '';
    $quick_new = '';

    if ($quick_field === 'price') {

        // A bundle priced as the sum of its products follows them: a price
        // written here would be overwritten by the next refresh.
        if (pg_bundle_price_is_summed($quick_row)) {
            respond(array('status' => 'error', 'message' => lang('A bundle priced as the sum of its products takes no price of its own.')));
        }

        $quick_number = pg_explorer_catalog_quick_price($quick_value);

        if ($quick_number === null) {
            respond(array('status' => 'error', 'message' => lang('Enter an amount for the price change.')));
        }

        // Refused rather than left to MySQL, which would store the top of
        // the column and the price history with it.
        if (pg_product_price_too_large($quick_number)) {
            respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} is too large.', 'vars' => array(lang('Price'))))));
        }

        // A currency without decimals takes whole amounts, any other no third
        // decimal; a fraction stored before may be saved as it is.
        $quick_refusal = pg_money_fraction_refusal(lang('Price'), $quick_number, pg_shop_currency_code(), $quick_row['price'], $quick_value);

        if ($quick_refusal !== '') {
            respond(array('status' => 'error', 'message' => $quick_refusal));
        }

        $quick_sql = "price = '" . e($quick_number) . "'";
        $quick_note = lang('price changed');
        $quick_target = 'price';
        $quick_new = $quick_number;

    } elseif ($quick_field === 'quantity') {

        // A bundle's stock follows its components (includes/fn/bundles.php):
        // a typed number would only last until the next refresh.
        if (pg_bundle_ids_among(array($quick_id))) {
            respond(array('status' => 'error', 'message' => lang('This product is a bundle: its stock follows the products in it. Change their stock instead.')));
        }

        // A number written against a product that does not count its
        // stock is a number nobody will ever read. Saying so is better
        // than storing it and letting the operator believe the shelf
        // is now being watched.
        if ($quick_row['inventory'] != '1') {
            respond(array('status' => 'error', 'message' => lang('Stock is not tracked for this product.')));
        }

        // Kept per location: one figure here would not say where.
        if (pg_stock_screen_locations()) {
            respond(array('status' => 'error', 'message' => lang('Stock is kept per location: change it on the product screen.')));
        }

        $quick_number = pg_explorer_catalog_quick_quantity($quick_value);

        if ($quick_number === null) {
            respond(array('status' => 'error', 'message' => lang('Enter an inventory quantity.')));
        }

        // Refused rather than left to MySQL, which would store the top of
        // the column and say nothing.
        if (pg_inventory_quantity_too_large($quick_number)) {
            respond(array('status' => 'error', 'message' => lang(array('string' => '{var:1} is too large.', 'vars' => array(lang('Inventory Quantity'))))));
        }

        // Out of stock is a consequence rather than a field: putting
        // something back on the shelf takes the flag off it, and
        // emptying the shelf puts it on, stamped the day it ran out.
        $quick_sql = "inventory_quantity = '" . e($quick_number) . "', "
            . pg_product_out_of_stock_sql(true, $quick_number, $quick_row['out_of_stock']);
        $quick_note = lang('stock quantity changed');
        $quick_target = 'inventory_quantity';
        $quick_new = $quick_number;

    } else {

        // Cut to what the column holds rather than letting MySQL do it
        // without saying so. Asked of the schema instead of assumed:
        // the width has changed before now.
        $quick_column = db_item("SHOW COLUMNS FROM products WHERE Field = 'short_description'");
        $quick_limit = ($quick_column) ? pg_explorer_column_length($quick_column['Type']) : 0;

        if (($quick_limit > 0) && (mb_strlen($quick_value) > $quick_limit)) {
            respond(array(
                'status' => 'error',
                'message' => lang(array('string' => 'This can be at most {var:1} characters long.', 'vars' => $quick_limit))));
        }

        $quick_sql = "short_description = '" . e($quick_value) . "'";
        $quick_note = lang('product name changed');
        $quick_target = 'short_description';
        $quick_new = $quick_value;
    }

    $quick_moved = function ($stored) use ($quick_field) {
        respond(array('status' => 'error', 'moved' => true, 'message' => pg_explorer_catalog_quick_moved_text($quick_field, $stored)));
    };

    if (pg_explorer_catalog_quick_moved($quick_field, $request['was'] ?? null, $quick_row[$quick_target], $quick_new)) {
        $quick_moved($quick_row[$quick_target]);
    }

    $quick_changed = ((string) $quick_row[$quick_target] !== (string) $quick_new);

    // The SEO analysis reads the short description (pg_seo_recalculate()):
    // a changed one leaves the stored score stale until it is worked out
    // again.
    if (($quick_field === 'short_description') && $quick_changed) {
        $quick_sql .= ", seo_analysis_current = '0'";
    }

    // address_name is left alone on purpose. It is derived from the
    // short description when a product is created, but by the time it
    // is being edited here it is a published address -- rewriting it
    // from a typo correction would break every link to the page.
    $audit_before = pg_audit_fetch('products', $quick_id);

    // A changed price says how many subscriptions follow it.
    $price_renewed = array();

    if (($quick_field === 'price') && $quick_changed) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_price_subscriptions.php');
        $price_renewed = pg_product_price_renewed(array($quick_id));
    }

    db(
        "UPDATE products
        SET " . $quick_sql . ",
            timestamp = UNIX_TIMESTAMP(),
            user = '" . e($user['id']) . "'
        WHERE id = '" . e($quick_id) . "'
            AND COALESCE(" . $quick_target . ", '') = '" . e($quick_row[$quick_target]) . "'");

    // Written over the value read above only: an order placed since then has
    // taken its stock from the row.
    if ($quick_changed && (mysqli_affected_rows(db::$con) < 1)) {
        $quick_moved(db_value("SELECT " . $quick_target . " FROM products WHERE id = '" . e($quick_id) . "'"));
    }

    pg_audit_record('update', 'products', $quick_id, $audit_before);

    if ($quick_field === 'price') {
        pg_price_history_record($quick_id, 'panel');
    }

    // Price and stock are what the marketplaces are told about, and
    // this is now one of the places they change. Queue only -- the
    // scheduled job does the sending. A stock count goes through the
    // stock helper, which queues the marketplace itself.
    if (($quick_field === 'price') && function_exists('pg_marketplace_product_changed')) {
        pg_marketplace_product_changed($quick_id);
    }

    // A stock write like the product screen's: inventory.changed, and
    // stock.low on the crossing, when the count really moved.
    if (($quick_field === 'quantity') && $quick_changed) {
        pg_product_stock_changed($quick_id, (int) $quick_row['inventory_quantity'], $quick_number, 'panel');
    }

    if ($quick_changed) {
        pg_announce('product.updated', array('id' => $quick_id, 'name' => (string) $quick_row['name']));
    }

    $quick_message = lang(array(
        'string' => '{var:1} was updated ({var:2}).',
        'vars' => array($quick_row['name'], $quick_note)));

    log_activity($quick_message, $_SESSION['sessionusername']);

    // The text reads complete by itself; message_html is the same with the
    // links in it, '' when no subscription follows.
    $quick_message_html = '';
    $price_told = $price_renewed ? pg_product_price_told($price_renewed, $user, $quick_id) : array('text' => '', 'html' => '');

    if ($price_told['text'] !== '') {
        $quick_message_html = h($quick_message) . ' ' . $price_told['html'];
        $quick_message .= ' ' . $price_told['text'];
    }

    respond(array(
        'status' => 'success',
        'request' => $type,
        'message_html' => $quick_message_html,
        'message' => $quick_message));
}

/**
 * Whether offline payment is switched on: the Commerce access drawer draws
 * its Offline Payment switch, and its save writes that right, only then.
 *
 * @return bool
 */
function pg_explorer_catalog_offline_payment_on()
{
    return (defined('ECOMMERCE_OFFLINE_PAYMENT') && (ECOMMERCE_OFFLINE_PAYMENT == true));
}

/**
 * The user columns one Commerce access row writes. The Offline Payment
 * right is left out while offline payment is off: the drawer drew no switch
 * for it, the browser still sends false, and writing that would take the
 * stored right away from every listed user.
 *
 * @param array $item    One row of the request (manage, reports, offline_payment).
 * @param bool  $offline Whether offline payment is switched on.
 * @return array Column => value.
 */
function pg_explorer_catalog_access_columns($item, $offline)
{
    $columns = array(
        'user_manage_ecommerce' => ((isset($item['manage'])) && ($item['manage'])) ? 'yes' : 'no',
        'manage_ecommerce_reports' => ((isset($item['reports'])) && ($item['reports'])) ? '1' : '0');

    if ($offline) {
        $columns['user_set_offline_payment'] = ((isset($item['offline_payment'])) && ($item['offline_payment'])) ? '1' : '0';
    }

    return $columns;
}

// The store's counterpart to the folder access panel, with one real
// difference: a folder's rights belong to that folder, while commerce
// rights belong to the user and cover the whole store. There is no
// per-group permission to set here, and inventing one would promise a
// separation the storefront does not enforce.
//
// The three switches are the ones the user screen carries under
// "Commerce Management Rights", written to the same columns, so a
// change here and a change there are the same change. Basic users only:
// every other role manages commerce by virtue of its role, which is why
// the folder panel lists the same set.
function pg_explorer_handle_catalog_access_get($type, $request, $user)
{
    if (pg_catalog_access($user) == false) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $response = array(
        'status' => 'success',
        'request' => $type,
        'can_manage_users' => ($user['role'] <= 2),
        'offline_payment' => pg_explorer_catalog_offline_payment_on(),
        'users' => array());

    if ($user['role'] <= 2) {

        $rows = db_items(
            "SELECT
                user_id,
                user_username,
                user_manage_ecommerce,
                manage_ecommerce_reports,
                user_set_offline_payment
            FROM user
            WHERE (user_role = '3')
                AND ((user_manage_ecommerce = 'yes') OR (manage_ecommerce_reports = '1') OR (user_set_offline_payment = '1'))
            ORDER BY user_username");

        // Only the users who hold a commerce right: customers and members are
        // role 3 too, so the others are found through the Add a user box.
        foreach ((array) $rows as $row) {

            $response['users'][] = array(
                'id' => (int) $row['user_id'],
                'username' => (string) $row['user_username'],
                'manage' => ($row['user_manage_ecommerce'] == 'yes'),
                'reports' => ($row['manage_ecommerce_reports'] == '1'),
                'offline_payment' => ($row['user_set_offline_payment'] == '1'));
        }
    }

    respond($response);
}

function pg_explorer_handle_catalog_access_set($type, $request, $user)
{
    if ((pg_catalog_access($user) == false) || ($user['role'] > 2)) {
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $items = isset($request['users']) ? $request['users'] : array();

    if ((is_array($items) == false) || (count($items) == 0)) {
        respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }

    $saved = 0;

    foreach ($items as $item) {

        $row_user_id = (int) (isset($item['id']) ? $item['id'] : 0);

        if ($row_user_id <= 0) {
            continue;
        }

        // Basic users only, checked against the table rather than taken
        // from the request: the id arrives from a browser, and a manager
        // is not something this panel may hand rights to.
        $target = db_item("SELECT user_id FROM user WHERE (user_id = '" . e($row_user_id) . "') AND (user_role = '3')");

        if (is_array($target) == false) {
            continue;
        }

        $set = array();

        foreach (pg_explorer_catalog_access_columns($item, pg_explorer_catalog_offline_payment_on()) as $column => $value) {
            $set[] = $column . " = '" . e($value) . "'";
        }

        db("UPDATE user SET " . implode(', ', $set) . " WHERE user_id = '" . e($row_user_id) . "'");

        $saved++;
    }

    if ($saved > 0) {
        log_activity(lang('Commerce Management Rights'), $_SESSION['sessionusername']);
    }

    respond(array(
        'status' => ($saved > 0) ? 'success' : 'error',
        'request' => $type,
        'count' => $saved,
        'message' => ($saved > 0) ? lang('The changes were saved.') : lang('Sorry, we could not accept your request.')));
}
