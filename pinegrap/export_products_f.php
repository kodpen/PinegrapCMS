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
 *              2016–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Include-only: opened by its address, nothing has defined the constant.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Exporting products, in one place.
//
// The CSV this writes is the CSV view_products.php has always written -- same
// columns, same order, same formatting -- because it is now the only thing
// that writes it: that screen calls in here rather than carrying its own copy.
// The spreadsheet writer is the same table handed to a different writer, so a
// workbook and a CSV of the same products can never disagree about what a
// product is.
//
// Three things about the column list are worth knowing before changing it.
//
// The heading is not always the database column. Nine of them differ --
// required_product_id for required_product, recurring_days_before_start for
// start, and so on -- because the heading is the name the importer reads and
// the column is the name the row is stored under. Renaming a heading breaks
// every file anyone has ever exported.
//
// The four custom product fields appear only when the site has given them a
// label, and the heading they get is that label rather than a fixed name --
// unless the label reads as a fixed heading (Brand, Notes, ...): then it is
// custom_field_<n>, which the importer always reads as the custom field
// (pg_products_export_custom_heading()).
//
// The weight and the sizes are written in the site's Units choice, and their
// headings name the unit ("Weight (kg)", "Length (in)"), which the importer
// reads the figures by: a file goes out of a metric site and into any other
// without a figure moving.

require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_rows.php');

// One entry per column, in the order they are written.
function pg_products_export_columns()
{
    $columns = array(
        array('heading' => 'name', 'column' => 'name', 'kind' => 'text'),
        array('heading' => 'enabled', 'column' => 'enabled', 'kind' => 'raw'),
        array('heading' => 'short_description', 'column' => 'short_description', 'kind' => 'text'),
        array('heading' => 'full_description', 'column' => 'full_description', 'kind' => 'text'),
        array('heading' => 'details', 'column' => 'details', 'kind' => 'text'),
        array('heading' => 'code', 'column' => 'code', 'kind' => 'text'),
        array('heading' => 'keywords', 'column' => 'keywords', 'kind' => 'text'),
        array('heading' => 'image_name', 'column' => 'image_name', 'kind' => 'text'),
        array('heading' => 'price', 'column' => 'price', 'kind' => 'money'),
        array('heading' => 'taxable', 'column' => 'taxable', 'kind' => 'raw'),
        array('heading' => 'tax_rate', 'column' => 'tax_rate', 'kind' => 'raw'),
        array('heading' => 'selection_type', 'column' => 'selection_type', 'kind' => 'raw'),
        array('heading' => 'default_quantity', 'column' => 'default_quantity', 'kind' => 'raw'),
        array('heading' => 'address_name', 'column' => 'address_name', 'kind' => 'text'),
        array('heading' => 'title', 'column' => 'title', 'kind' => 'text'),
        array('heading' => 'meta_description', 'column' => 'meta_description', 'kind' => 'text'),
        array('heading' => 'meta_keywords', 'column' => 'meta_keywords', 'kind' => 'text'),
        array('heading' => 'inventory', 'column' => 'inventory', 'kind' => 'raw'),
        array('heading' => 'inventory_quantity', 'column' => 'inventory_quantity', 'kind' => 'raw'),
        array('heading' => 'backorder', 'column' => 'backorder', 'kind' => 'raw'),
        array('heading' => 'out_of_stock_message', 'column' => 'out_of_stock_message', 'kind' => 'text'),
        array('heading' => 'required_product_id', 'column' => 'required_product', 'kind' => 'raw'),
        array('heading' => 'form', 'column' => 'form', 'kind' => 'raw'),
        array('heading' => 'form_name', 'column' => 'form_name', 'kind' => 'text'),
        array('heading' => 'form_label_column_width', 'column' => 'form_label_column_width', 'kind' => 'text'),
        array('heading' => 'form_quantity_type', 'column' => 'form_quantity_type', 'kind' => 'raw'),
        array('heading' => 'shippable', 'column' => 'shippable', 'kind' => 'raw'),
        array('heading' => 'weight', 'column' => 'weight', 'kind' => 'measure'),
        array('heading' => 'primary_weight_points', 'column' => 'primary_weight_points', 'kind' => 'raw'),
        array('heading' => 'secondary_weight_points', 'column' => 'secondary_weight_points', 'kind' => 'raw'),
        array('heading' => 'length', 'column' => 'length', 'kind' => 'measure'),
        array('heading' => 'width', 'column' => 'width', 'kind' => 'measure'),
        array('heading' => 'height', 'column' => 'height', 'kind' => 'measure'),
        array('heading' => 'container_required', 'column' => 'container_required', 'kind' => 'raw'),
        array('heading' => 'preparation_time', 'column' => 'preparation_time', 'kind' => 'raw'),
        array('heading' => 'free_shipping', 'column' => 'free_shipping', 'kind' => 'raw'),
        array('heading' => 'extra_shipping_cost', 'column' => 'extra_shipping_cost', 'kind' => 'money'),
        array('heading' => 'commissionable', 'column' => 'commissionable', 'kind' => 'raw'),
        array('heading' => 'commission_rate_limit', 'column' => 'commission_rate_limit', 'kind' => 'raw'),
        array('heading' => 'order_receipt_message', 'column' => 'order_receipt_message', 'kind' => 'text'),
        array('heading' => 'order_receipt_bcc_email_address', 'column' => 'order_receipt_bcc_email_address', 'kind' => 'text'),
        array('heading' => 'email_page_id', 'column' => 'email_page', 'kind' => 'raw'),
        array('heading' => 'email_bcc_email_address', 'column' => 'email_bcc', 'kind' => 'text'),
        array('heading' => 'recurring', 'column' => 'recurring', 'kind' => 'raw'),
        array('heading' => 'recurring_schedule_editable_by_customer', 'column' => 'recurring_schedule_editable_by_customer', 'kind' => 'raw'),
        array('heading' => 'recurring_days_before_start', 'column' => 'start', 'kind' => 'raw'),
        array('heading' => 'recurring_number_of_payments', 'column' => 'number_of_payments', 'kind' => 'raw'),
        array('heading' => 'recurring_payment_period', 'column' => 'payment_period', 'kind' => 'raw'),
        array('heading' => 'recurring_profile_disabled_perform_actions', 'column' => 'recurring_profile_disabled_perform_actions', 'kind' => 'raw'),
        array('heading' => 'recurring_profile_disabled_expire_membership', 'column' => 'recurring_profile_disabled_expire_membership', 'kind' => 'raw'),
        array('heading' => 'recurring_profile_disabled_revoke_private_access', 'column' => 'recurring_profile_disabled_revoke_private_access', 'kind' => 'raw'),
        array('heading' => 'recurring_profile_disabled_email', 'column' => 'recurring_profile_disabled_email', 'kind' => 'raw'),
        array('heading' => 'recurring_profile_disabled_email_subject', 'column' => 'recurring_profile_disabled_email_subject', 'kind' => 'text'),
        array('heading' => 'recurring_profile_disabled_email_page_id', 'column' => 'recurring_profile_disabled_email_page_id', 'kind' => 'raw'),
        array('heading' => 'recurring_sage_group_id', 'column' => 'sage_group_id', 'kind' => 'raw'),
        array('heading' => 'contact_group_id', 'column' => 'contact_group_id', 'kind' => 'raw'),
        array('heading' => 'membership_renewal', 'column' => 'membership_renewal', 'kind' => 'raw'),
        array('heading' => 'grant_private_access', 'column' => 'grant_private_access', 'kind' => 'raw'),
        array('heading' => 'private_folder_id', 'column' => 'private_folder', 'kind' => 'raw'),
        array('heading' => 'private_days', 'column' => 'private_days', 'kind' => 'raw'),
        array('heading' => 'start_page_id', 'column' => 'send_to_page', 'kind' => 'raw'),
        array('heading' => 'reward_points', 'column' => 'reward_points', 'kind' => 'raw'),
        array('heading' => 'gift_card', 'column' => 'gift_card', 'kind' => 'raw'),
        array('heading' => 'gift_card_email_subject', 'column' => 'gift_card_email_subject', 'kind' => 'text'),
        array('heading' => 'gift_card_email_format', 'column' => 'gift_card_email_format', 'kind' => 'raw'),
        array('heading' => 'gift_card_email_body', 'column' => 'gift_card_email_body', 'kind' => 'text'),
        array('heading' => 'gift_card_email_page_id', 'column' => 'gift_card_email_page_id', 'kind' => 'raw'),
        array('heading' => 'submit_form', 'column' => 'submit_form', 'kind' => 'raw'),
        array('heading' => 'submit_form_custom_form_page_id', 'column' => 'submit_form_custom_form_page_id', 'kind' => 'raw'),
        array('heading' => 'submit_form_create', 'column' => 'submit_form_create', 'kind' => 'raw'),
        array('heading' => 'submit_form_update', 'column' => 'submit_form_update', 'kind' => 'raw'),
        array('heading' => 'submit_form_update_where_field', 'column' => 'submit_form_update_where_field', 'kind' => 'raw'),
        array('heading' => 'submit_form_update_where_value', 'column' => 'submit_form_update_where_value', 'kind' => 'raw'),
        array('heading' => 'submit_form_quantity_type', 'column' => 'submit_form_quantity_type', 'kind' => 'raw'),
        array('heading' => 'add_comment', 'column' => 'add_comment', 'kind' => 'raw'),
        array('heading' => 'add_comment_page_id', 'column' => 'add_comment_page_id', 'kind' => 'raw'),
        array('heading' => 'add_comment_message', 'column' => 'add_comment_message', 'kind' => 'text'),
        array('heading' => 'add_comment_name', 'column' => 'add_comment_name', 'kind' => 'text'),
        array('heading' => 'add_comment_only_for_submit_form_update', 'column' => 'add_comment_only_for_submit_form_update', 'kind' => 'raw'),
        array('heading' => '', 'column' => 'custom_field_1', 'kind' => 'custom', 'slot' => 1),
        array('heading' => '', 'column' => 'custom_field_2', 'kind' => 'custom', 'slot' => 2),
        array('heading' => '', 'column' => 'custom_field_3', 'kind' => 'custom', 'slot' => 3),
        array('heading' => '', 'column' => 'custom_field_4', 'kind' => 'custom', 'slot' => 4),
        array('heading' => 'notes', 'column' => 'notes', 'kind' => 'text'),
        array('heading' => 'google_product_category', 'column' => 'google_product_category', 'kind' => 'text'),
        array('heading' => 'gtin', 'column' => 'gtin', 'kind' => 'text'),
        array('heading' => 'brand', 'column' => 'brand', 'kind' => 'text'),
        array('heading' => 'mpn', 'column' => 'mpn', 'kind' => 'text'),
    );

    // The merchant's "was" price (2026.11.0), after the other fixed columns so
    // none of them moves in a file exported before it; the importer reads the
    // headings, not the positions. Only where the table has it: the export
    // reads every column of this list by name.
    if (pg_compare_at_price_ready()) {
        $columns[] = array('heading' => 'compare_at_price', 'column' => 'compare_at_price', 'kind' => 'money_optional');
    }

    // Customs data (2026.11.0), after it for the same reason.
    if (pg_product_customs_ready()) {
        $columns[] = array('heading' => 'hs_code', 'column' => 'hs_code', 'kind' => 'text');
        $columns[] = array('heading' => 'origin_country', 'column' => 'origin_country', 'kind' => 'text');
    }

    // The order quantity limits import_products.php reads, after the others
    // for the same reason. Without them a product imported as new got 0 and 0,
    // and the cart took any quantity.
    $columns[] = array('heading' => 'minimum_quantity', 'column' => 'minimum_quantity', 'kind' => 'raw');
    $columns[] = array('heading' => 'maximum_quantity', 'column' => 'maximum_quantity', 'kind' => 'raw');

    // What the maximum counts, only where the table has the columns.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');

    if (pg_customer_quantity_ready()) {
        $columns[] = array('heading' => 'maximum_quantity_scope', 'column' => 'maximum_quantity_scope', 'kind' => 'raw');
        $columns[] = array('heading' => 'maximum_quantity_days', 'column' => 'maximum_quantity_days', 'kind' => 'raw');
    }

    // Whether it is money passed on for the customer, only where the table
    // has the column.
    if (pg_schema_has('products', 'on_behalf')) {
        $columns[] = array('heading' => 'on_behalf', 'column' => 'on_behalf', 'kind' => 'raw');
    }

    // Whether the access a product sells opens when the order is paid, after
    // the others for the same reason; only where the table has the column.
    if (pg_schema_has('products', 'access_when_paid')) {
        $columns[] = array('heading' => 'access_when_paid', 'column' => 'access_when_paid', 'kind' => 'raw');
    }

    // Whether an order of it waits for an approved proof, on the same terms.
    if (pg_schema_has('products', 'proof_required')) {
        $columns[] = array('heading' => 'proof_required', 'column' => 'proof_required', 'kind' => 'raw');
    }

    // Why it has no right of withdrawal, empty for one that has it.
    if (pg_schema_has('products', 'withdrawal_exempt')) {
        $columns[] = array('heading' => 'withdrawal_exempt', 'column' => 'withdrawal_exempt', 'kind' => 'raw');
    }

    // What one of it contains, which its price per kilo or litre is told by.
    if (pg_product_content_ready()) {
        $columns[] = array('heading' => 'content_amount', 'column' => 'content_amount', 'kind' => 'raw');
        $columns[] = array('heading' => 'content_unit', 'column' => 'content_unit', 'kind' => 'raw');
    }

    $labels = array(
        1 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL,
        2 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL,
        3 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL,
        4 => ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL);

    $out = array();
    $metric = pg_site_metric_units();

    foreach ($columns as $column) {

        if ($column['kind'] == 'measure') {
            $column['heading'] = pg_products_export_measure_heading($column['column'], $metric);
            $column['metric'] = $metric;
        }

        // A custom field with no label is switched off for this site, and has
        // never been written into the file.
        if ($column['kind'] == 'custom') {

            if ($labels[$column['slot']] == '') {
                continue;
            }

            $column['heading'] = pg_products_export_custom_heading($labels[$column['slot']], $column['slot']);
            $column['kind'] = 'text';
        }

        $out[] = $column;
    }

    return $out;
}

// The heading of a weight or size column with the unit its figures are in,
// the same in every panel language. Pure.
function pg_products_export_measure_heading($field, $metric)
{
    return ucfirst($field) . ' (' . pg_measure_unit_code($field, $metric) . ')';
}

// The heading of custom product field $slot labelled $label. The importer
// asks the fixed headings first, so a label that reads as one (through
// pg_import_heading(): "Brand", " notes ", "custom_field_2") would bring the
// custom field back into that fixed column; such a field is written under
// custom_field_<n>. Every other label stays the heading, as in older files.
// Pure.
function pg_products_export_custom_heading($label, $slot)
{
    return (pg_products_import_fixed_column($label) !== false) ? 'custom_field_' . (int) $slot : (string) $label;
}

// A workbook cell's text: a value longer than the 32,767 characters Excel
// holds in a cell, counted as pg_list_excel_text() counts them (after bytes
// that are no UTF-8 are replaced), is cut so it ends with
// PG_PRODUCTS_FILE_CUT_MARK and is 32,767 characters long. Excel repaired
// the file otherwise; the mark keeps Import Products from storing the cut
// value. The CSV is never cut. Pure.
function pg_products_export_cell_cut($value)
{
    $value = (string) $value;

    // Cheap test first: a value of at most 32,767 bytes has no more letters.
    if (strlen($value) <= 32767) {
        return $value;
    }

    if (preg_match('//u', $value) !== 1) {
        $value = function_exists('mb_scrub') ? mb_scrub($value, 'UTF-8') : mb_convert_encoding($value, 'UTF-8', 'UTF-8'); // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.mb_scrubFound -- guarded by function_exists()
    }

    if (mb_strlen($value, 'UTF-8') <= 32767) {
        return $value;
    }

    return mb_substr($value, 0, 32767 - mb_strlen(PG_PRODUCTS_FILE_CUT_MARK, 'UTF-8'), 'UTF-8') . PG_PRODUCTS_FILE_CUT_MARK;
}

// The value of one column for one product, as it goes into the file.
function pg_products_export_value($product, $column)
{
    $value = isset($product[$column['column']]) ? $product[$column['column']] : '';

    // Prices are stored in the smallest unit and written as a decimal.
    if ($column['kind'] == 'money') {
        return sprintf('%01.2lf', $value / 100);
    }

    // Pounds and inches as stored, or the kilograms and centimetres that
    // come back as the same stored figure.
    if ($column['kind'] == 'measure') {
        return pg_measure_for_sheet($value, $column['column'], !empty($column['metric']));
    }

    // A price that may be absent: none is an empty cell, which the importer
    // leaves alone, rather than 0.00, which it would read as "take it off".
    if ($column['kind'] == 'money_optional') {
        return (($value === '') || ($value === null)) ? '' : sprintf('%01.2lf', $value / 100);
    }

    // A mark another kind of product does not take reads as empty, so the file
    // never holds a cell the importer refuses.
    if (($column['column'] == 'withdrawal_exempt') && ($value !== '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

        return pg_withdrawal_exempt_mark($value, $product['selection_type'] ?? '');
    }

    // Without the zeros that fill the column's four places.
    if ($column['column'] == 'content_amount') {
        return (string) pg_product_content_columns(pg_product_content_parse($value, $product['content_unit'] ?? ''))['content_amount'];
    }

    return (string) $value;
}

// The WHERE clause of the Catalog Manager's export: every product when
// nothing is picked, else the picked products and the products of the picked
// groups (the ids already include each group's subtree). $live_sql is
// pg_catalog_bin_live_sql('products') and keeps the Recycle Bin out of every
// scope, as the Products screen's export does; it is empty before the upgrade
// that adds the bin.
function pg_products_export_where($ids, $group_ids, $live_sql)
{
    $parts = array();

    if (count($ids) > 0) {
        $parts[] = 'id IN (' . implode(',', array_map('intval', $ids)) . ')';
    }

    if (count($group_ids) > 0) {
        $parts[] = 'id IN (
            SELECT product
            FROM products_groups_xref
            WHERE product_group IN (' . implode(',', array_map('intval', $group_ids)) . '))';
    }

    if (count($parts) == 0) {
        return ($live_sql === '') ? '' : 'WHERE (1 = 1)' . $live_sql;
    }

    return 'WHERE (' . implode(' OR ', $parts) . ')' . $live_sql;
}

// The submit form columns, read from the product_submit_form_fields rows
// joined to their form field names: the field names of each action in the
// order first met, and product id => action => name => value. A value whose
// form field was deleted has no name and no column: it made a nameless sfc_
// heading the import passes over. Names are compared as strings, so "1" and
// "01" stay two fields. Pure.
function pg_products_export_submit_form_fields($rows)
{
    $out = array('create' => array(), 'update' => array(), 'by_product' => array());

    foreach ((array) $rows as $field) {

        $name = isset($field['name']) ? (string) $field['name'] : '';

        if (($name === '') || !in_array($field['action'], array('create', 'update'), true)) {
            continue;
        }

        if (!in_array($name, $out[$field['action']], true)) {
            $out[$field['action']][] = $name;
        }

        $out['by_product'][(int) $field['product_id']][$field['action']][$name] = $field['value'];
    }

    return $out;
}

// The whole table: one heading row and one row per product.
//
// $where is a WHERE clause including the word WHERE, or an empty string, and
// $order is what follows ORDER BY. Both arrive already built by the caller,
// which is how the products screen keeps exporting exactly what its filters
// are showing.
function pg_products_export_table($where = '', $order = 'name ASC')
{
    $columns = pg_products_export_columns();

    // The submit form fields are columns too, and which ones exist depends on
    // what the site has defined -- so they are discovered rather than listed.
    // Their names are read here, their values with each portion of products.
    $read = pg_products_export_submit_form_fields(pg_products_export_submit_form_names());
    $create_fields = $read['create'];
    $update_fields = $read['update'];

    $headings = array();

    // Which cells of a row the CSV's formula guard covers: the text columns
    // and the submit form fields' values. Money, numbers, yes/no and stock
    // stay as they are, so a negative quantity is still a number.
    $guard = array();

    foreach ($columns as $column) {
        $headings[] = $column['heading'];
        $guard[] = ($column['kind'] == 'text');
    }

    foreach ($create_fields as $field) {
        $headings[] = 'sfc_' . $field;
        $guard[] = true;
    }

    foreach ($update_fields as $field) {
        $headings[] = 'sfu_' . $field;
        $guard[] = true;
    }

    // One stock:<location name> column per location on a site that keeps
    // stock per location, last, read back by import_products.php. Every
    // location, enabled or not, so a file brought back sets them all.
    $stock_locations = (function_exists('pg_stock_has_locations') && pg_stock_has_locations()) ? pg_stock_locations() : array();

    foreach (pg_stock_export_headings($stock_locations) as $heading) {
        $headings[] = $heading;
        $guard[] = false;
    }

    // One price:<market name> column per market, after the stock columns:
    // the product's fixed price there, empty for none. Read back by
    // import_products.php.
    $markets = (function_exists('pg_market_prices_ready') && pg_market_prices_ready()) ? pg_market_list() : array();

    foreach (pg_market_price_export_headings($markets) as $heading) {
        $headings[] = $heading;
        $guard[] = false;
    }

    $select = array('id');

    foreach ($columns as $column) {
        if (in_array($column['column'], $select) == false) {
            $select[] = $column['column'];
        }
    }

    // The ids are read once, in the file's order, and the rows a portion at a
    // time while the file is written: every product with its eighty-odd columns
    // at once took more memory than a request has on a catalog of 20,000.
    $ids = pg_export_ids(
        'SELECT id
        FROM products
        ' . $where . '
        ORDER BY ' . $order);

    // Bundles export no stock by location: their stock follows their
    // components (pg_stock_export_cells()).
    $stock_bundles = $stock_locations ? pg_bundle_ids_among($ids) : array();

    $parts = array(
        'columns' => $columns,
        'create' => $create_fields,
        'update' => $update_fields,
        'locations' => $stock_locations,
        'bundles' => $stock_bundles,
        'markets' => $markets);

    $read = function ($portion) use ($select, $parts) {

        $products = db_items('SELECT ' . implode(', ', $select) . ' FROM products WHERE id IN (' . implode(',', $portion) . ')', 'id');

        return pg_products_export_portion($products, $parts, array(
            'fields' => ($parts['create'] || $parts['update']) ? pg_products_export_submit_form_rows($portion) : array(),
            'stock' => $parts['locations'] ? pg_stock_rows_by_product($portion) : array(),
            'prices' => $parts['markets'] ? pg_market_prices_by_product($portion) : array()));
    };

    return array('headings' => $headings, 'rows' => pg_export_rows($ids, $read, 200), 'count' => count($ids), 'guard' => $guard);
}

// The names of the submit form fields in use, one row for each action and
// field, in the order pg_products_export_submit_form_rows() first meets them
// over the whole catalog: the order of their columns.
function pg_products_export_submit_form_names()
{
    return db_items(
        "SELECT
            product_submit_form_fields.product_id,
            product_submit_form_fields.action,
            '' AS value,
            form_fields.name
        FROM (
            SELECT action, form_field_id, MIN(product_id) AS product_id
            FROM product_submit_form_fields
            GROUP BY action, form_field_id
        ) AS first_met
        INNER JOIN product_submit_form_fields ON
            (product_submit_form_fields.product_id = first_met.product_id)
            AND (product_submit_form_fields.action = first_met.action)
            AND (product_submit_form_fields.form_field_id = first_met.form_field_id)
        LEFT JOIN form_fields ON product_submit_form_fields.form_field_id = form_fields.id
        ORDER BY
            product_submit_form_fields.product_id,
            product_submit_form_fields.action,
            product_submit_form_fields.id");
}

// The submit form fields' values of a portion of the products.
function pg_products_export_submit_form_rows($product_ids)
{
    return db_items(
        "SELECT
            product_submit_form_fields.product_id,
            product_submit_form_fields.action,
            product_submit_form_fields.value,
            form_fields.name
        FROM product_submit_form_fields
        LEFT JOIN form_fields ON product_submit_form_fields.form_field_id = form_fields.id
        WHERE product_submit_form_fields.product_id IN (" . implode(',', array_map('intval', $product_ids)) . ")
        ORDER BY
            product_submit_form_fields.product_id,
            product_submit_form_fields.action,
            product_submit_form_fields.id");
}

// The file's rows for a portion of the products, product id => cells.
// $parts is what the headings were made of, $side what was read for these
// products: their submit form fields, stock and market prices. Pure.
function pg_products_export_portion($products, $parts, $side)
{
    $rows = array();
    $by_product = pg_products_export_submit_form_fields($side['fields'])['by_product'];

    foreach ($products as $product) {

        $id = (int) $product['id'];
        $row = array();

        foreach ($parts['columns'] as $column) {
            $row[] = pg_products_export_value($product, $column);
        }

        foreach (array('create', 'update') as $action) {
            foreach ($parts[$action] as $field) {
                $row[] = isset($by_product[$id][$action][$field]) ? $by_product[$id][$action][$field] : '';
            }
        }

        if ($parts['locations']) {
            $stock_product = array('bundle' => isset($parts['bundles'][$id]) ? '1' : '0') + $product;

            foreach (pg_stock_export_cells($parts['locations'], isset($side['stock'][$id]) ? $side['stock'][$id] : array(), $stock_product) as $cell) {
                $row[] = $cell;
            }
        }

        if ($parts['markets']) {
            foreach (pg_market_price_export_cells($parts['markets'], isset($side['prices'][$id]) ? $side['prices'][$id] : array()) as $cell) {
                $row[] = $cell;
            }
        }

        $rows[$id] = $row;
    }

    return $rows;
}

// How many products a table holds, whether its rows are a list or read while
// they are written.
function pg_products_export_count($table)
{
    return isset($table['count']) ? (int) $table['count'] : count($table['rows']);
}

// The header that names the downloaded file.
//
// Given twice on purpose. A product group called "Ornek Koleksiyon" is fine in
// the plain form; one called "Ornek Koleksiyon" with the Turkish letters in it
// is not -- the plain form is bytes, and a browser reading those bytes as
// Latin-1 saves the file under a name nobody typed. The starred form carries
// the real UTF-8 name and every current browser prefers it; the plain one is
// kept, stripped down to what is safe, for anything that does not.
function pg_products_export_disposition($file_name)
{
    // Turkish letters are the ones that actually turn up here, and each has an
    // unaccented twin that reads correctly. Everything else outside the safe
    // set becomes an underscore, and runs of them collapse: a name of nothing
    // but accents would otherwise come out as a row of underscores.
    $plain = str_replace(
        array('ç', 'Ç', 'ğ', 'Ğ', 'ı', 'İ', 'ö', 'Ö', 'ş', 'Ş', 'ü', 'Ü'),
        array('c', 'C', 'g', 'G', 'i', 'I', 'o', 'O', 's', 'S', 'u', 'U'),
        (string) $file_name);

    $plain = preg_replace('/[^A-Za-z0-9._-]+/', '_', $plain);
    $plain = trim($plain, '_');

    if ($plain == '') {
        $plain = 'products';
    }

    return 'attachment; filename="' . $plain . '"; filename*=UTF-8\'\'' . rawurlencode((string) $file_name);
}

// Straight to the browser, quoted the way this file has always been quoted.
// Nothing is sent before the last product was read (export_hold.php).
function pg_products_export_csv($table, $file_name = 'products.csv')
{
    pg_export_hold_start();
    pg_products_export_csv_print($table);
    pg_export_hold_send(array(
        'Content-Type: text/csv; charset=utf-8',
        'Content-Disposition: ' . pg_products_export_disposition($file_name)));
}

// Prints the table as CSV.
function pg_products_export_csv_print($table)
{
    // The UTF-8 byte order mark, so Excel keeps Turkish letters; the importers
    // step over it (pg_csv_open()).
    echo "\xEF\xBB\xBF";

    $out = array();

    foreach ($table['headings'] as $heading) {
        $out[] = '"' . escape_csv($heading) . '"';
    }

    echo implode(',', $out) . "\n";

    $guard = isset($table['guard']) ? $table['guard'] : array();

    foreach ($table['rows'] as $row) {
        echo pg_products_export_csv_line($row, $guard);
    }
}

// One row of the CSV. A cell flagged in $guard gets the formula guard
// (csv_cell()): product text also comes from supplier feeds, marketplaces and
// the API, and a name like =HYPERLINK(...) ran when the file was opened in a
// spreadsheet. The import takes the guard off (pg_products_import_unguard_row()).
function pg_products_export_csv_line($row, $guard)
{
    $out = array();

    foreach (array_values($row) as $index => $value) {
        $out[] = '"' . (!empty($guard[$index]) ? csv_cell($value) : escape_csv($value)) . '"';
    }

    return implode(',', $out) . "\n";
}

// The same table as a workbook.
//
// Written straight into the file rather than through a spreadsheet library.
// A library builds an object per cell, and this catalog is thirty thousand products across
// eighty-seven columns -- two and a half million of them. It ran out of memory
// and returned nothing at all, which is the worst way for an export to fail:
// the browser has already been told a file is coming. A worksheet is XML in a
// zip, and XML written a row at a time costs one row of memory.
//
// The import reads a .xlsx the same way, and the older Excel format and
// OpenDocument through the sheet reader (includes/fn/sheet_read.php).

// A column number as a spreadsheet names it: 0 is A, 26 is AA.
function pg_products_export_column_letter($index)
{
    $letters = '';

    for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
        $letters = chr(65 + (($number - 1) % 26)) . $letters;
    }

    return $letters;
}

// One value as XML text.
//
// The control characters go first. A product description that has picked up a
// stray 0x0B somewhere in twenty years of edits is legal in a CSV and illegal
// in XML, and a single one of them makes the whole workbook refuse to open.
// So do bytes that are no UTF-8 (an old Latin-1 row) and the two
// noncharacters U+FFFE and U+FFFF: the first are replaced, the others dropped.
function pg_products_export_xml($value)
{
    $value = (string) $value;

    if (preg_match('//u', $value) !== 1) {
        $value = function_exists('mb_scrub') ? mb_scrub($value, 'UTF-8') : mb_convert_encoding($value, 'UTF-8', 'UTF-8'); // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.mb_scrubFound -- guarded by function_exists()
    }

    $value = str_replace(array("\xEF\xBF\xBE", "\xEF\xBF\xBF"), '', $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value);

    return str_replace(
        array('&', '<', '>'),
        array('&amp;', '&lt;', '&gt;'),
        $value);
}

// Every cell is written as text on purpose: a product code like 001-1002 is a
// date to a spreadsheet, and a price written as a number picks up whatever
// decimal separator the reader's machine uses -- either one comes back through
// the importer as something else.
//
// Text is carried inline rather than through the shared strings table. The
// table is the smaller file when values repeat, but it has to be held whole
// until the last row is known, which is the memory this writer exists to
// avoid; the zip squeezes the repetition back out anyway.
function pg_products_export_sheet($table, $path)
{
    $handle = fopen($path, 'w');

    if ($handle === false) {
        return false;
    }

    $letters = array();
    $width = count($table['headings']);

    for ($index = 0; $index < $width; $index++) {
        $letters[$index] = pg_products_export_column_letter($index);
    }

    // The HS code column carries the Text format (style 2): in a General
    // column Excel reads a code typed or edited there as a number, so 0901.21
    // came back through the import as 901.21 and 6109.10 as 6109.1, codes
    // nobody wrote. The column's own style covers the cells left empty.
    $text_columns = array_flip(array_keys($table['headings'], 'hs_code', true));
    $cols = '';

    foreach (array_keys($text_columns) as $index) {
        $cols .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="9.140625" style="2"/>';
    }

    // Excel works the used range out for itself, but a reader that trusts the
    // declared one reports an empty sheet without it.
    $last_cell = ($width > 0)
        ? ($letters[$width - 1] . (pg_products_export_count($table) + 1))
        : 'A1';

    $written = pg_stream_write_all($handle,
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" .
        '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
        '<dimension ref="A1:' . $last_cell . '"/>' .
        '<sheetViews><sheetView workbookViewId="0">' .
        '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' .
        '</sheetView></sheetViews>' . (($cols !== '') ? '<cols>' . $cols . '</cols>' : '') . '<sheetData>');

    // The heading row carries style 1, which is the bold font in styles.xml.
    $line = '<row r="1">';

    foreach ($table['headings'] as $index => $heading) {
        $line .= '<c r="' . $letters[$index] . '1" s="1" t="inlineStr"><is><t xml:space="preserve">' .
            pg_products_export_xml($heading) . '</t></is></c>';
    }

    $written = $written && pg_stream_write_all($handle, $line . '</row>');

    $row_number = 1;

    foreach ($table['rows'] as $row) {

        $row_number++;
        $line = '<row r="' . $row_number . '">';

        foreach ($row as $index => $value) {

            // An empty cell is left out rather than written empty: on a
            // catalog this size the omission is a fifth of the file.
            if (($value === '') || ($value === null)) {
                continue;
            }

            if (!isset($letters[$index])) {
                $letters[$index] = pg_products_export_column_letter($index);
            }

            $line .= '<c r="' . $letters[$index] . $row_number . '"' . (isset($text_columns[$index]) ? ' s="2"' : '') . ' t="inlineStr"><is><t xml:space="preserve">' .
                pg_products_export_xml(pg_products_export_cell_cut($value)) . '</t></is></c>';
        }

        // A full disk: a part of the catalog never passes for all of it.
        if (!$written || !pg_stream_write_all($handle, $line . '</row>')) {
            fclose($handle);

            return false;
        }
    }

    $written = $written && pg_stream_write_all($handle, '</sheetData></worksheet>');

    return fclose($handle) && $written;
}

// The five small parts of the package. Only the worksheet is big enough to be
// worth streaming; these are a few hundred bytes each.
function pg_products_export_parts($sheet_title)
{
    $ns = 'http://schemas.openxmlformats.org/';
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";

    return array(

        '[Content_Types].xml' => $head .
            '<Types xmlns="' . $ns . 'package/2006/content-types">' .
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
            '<Default Extension="xml" ContentType="application/xml"/>' .
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
            '</Types>',

        '_rels/.rels' => $head .
            '<Relationships xmlns="' . $ns . 'package/2006/relationships">' .
            '<Relationship Id="rId1" Type="' . $ns . 'officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
            '</Relationships>',

        'xl/workbook.xml' => $head .
            '<workbook xmlns="' . $ns . 'spreadsheetml/2006/main" xmlns:r="' . $ns . 'officeDocument/2006/relationships">' .
            '<sheets><sheet name="' . pg_products_export_xml($sheet_title) . '" sheetId="1" r:id="rId1"/></sheets>' .
            '</workbook>',

        'xl/_rels/workbook.xml.rels' => $head .
            '<Relationships xmlns="' . $ns . 'package/2006/relationships">' .
            '<Relationship Id="rId1" Type="' . $ns . 'officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
            '<Relationship Id="rId2" Type="' . $ns . 'officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
            '</Relationships>',

        // Three cell formats: 0 is the plain one every value uses, 1 is the
        // bold heading row, 2 the Text format (@) of the HS code column. The fills and borders are not optional decoration --
        // a styleSheet without them is rejected by Excel.
        'xl/styles.xml' => $head .
            '<styleSheet xmlns="' . $ns . 'spreadsheetml/2006/main">' .
            '<fonts count="2">' .
            '<font><sz val="11"/><name val="Calibri"/></font>' .
            '<font><b/><sz val="11"/><name val="Calibri"/></font>' .
            '</fonts>' .
            '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>' .
            '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' .
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
            '<cellXfs count="3">' .
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' .
            '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>' .
            '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' .
            '</cellXfs>' .
            '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' .
            '</styleSheet>');
}

// Stops the workbook download before anything is sent: the temporary files
// made so far are removed and the operator is told what failed.
function pg_products_export_xlsx_fail($message, $paths)
{
    foreach ($paths as $path) {
        if (($path !== false) && is_file($path)) {
            unlink($path);
        }
    }

    output_error($message . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

function pg_products_export_xlsx($table, $file_name = 'products.xlsx')
{
    // Zipping is the one part not written here. ZipArchive is what every
    // workbook this software writes or reads needs; an installation without it
    // is told which extension to ask for rather than handed a broken file.
    if (!class_exists('ZipArchive')) {
        pg_products_export_xlsx_fail(lang('This server cannot create zip archives (the zip extension is missing).'), array());
    }

    $failed = lang('The export file could not be created. Please try again.');
    $sheet_path = tempnam(sys_get_temp_dir(), 'pg_sheet_');
    $book_path = tempnam(sys_get_temp_dir(), 'pg_book_');

    if (($sheet_path === false) || ($book_path === false)) {
        pg_products_export_xlsx_fail($failed, array($sheet_path, $book_path));
    }

    if (pg_products_export_sheet($table, $sheet_path) == false) {
        pg_products_export_xlsx_fail($failed, array($sheet_path, $book_path));
    }

    $zip = new ZipArchive();

    if ($zip->open($book_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        pg_products_export_xlsx_fail($failed, array($sheet_path, $book_path));
    }

    foreach (pg_products_export_parts('Products') as $part_name => $part) {
        $zip->addFromString($part_name, $part);
    }

    // From disk rather than from a string: the worksheet is the whole point of
    // writing it to a file first, and addFile() reads it when close() runs.
    // close() is where the zip is written, so a full disk shows there.
    $zip->addFile($sheet_path, 'xl/worksheets/sheet1.xml');

    if ($zip->close() !== true) {
        pg_products_export_xlsx_fail($failed, array($sheet_path, $book_path));
    }

    unlink($sheet_path);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: ' . pg_products_export_disposition($file_name));
    header('Content-Length: ' . filesize($book_path));
    // The workbook holds the store's own figures (costs, stock): no shared
    // cache keeps a copy, the browser keeps none either.
    header('Cache-Control: private, no-store');

    readfile($book_path);
    unlink($book_path);
}
