<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * Shared product building logic for the v2 product screens
 * (add_product.php, edit_product.php, and the variant set list).
 *
 * This file exists to keep ONE rule in ONE place:
 *
 *   The variant matrix decides the shape of what gets created.
 *
 *   more than one combination  ->  one product group (display_type = 'select')
 *                                  plus one product per combination, linked
 *                                  through products_groups_xref
 *   one combination or none    ->  a single product, no new group
 *
 * Restating that rule per screen is exactly how the two shapes drift apart, so
 * every caller goes through pg_pb_save_new_product().
 *
 * Status: v2 screens are development-only. The legacy add_product.php /
 * edit_product.php pair is untouched and remains the
 * reference for correct behaviour.
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Guard against double include: add_product.php and edit_product.php may both
// be pulled in by a future shared controller.
if (defined('PG_PRODUCT_BUILDER')) {
    return;
}
define('PG_PRODUCT_BUILDER', TRUE);

require_once(dirname(__FILE__) . '/seo.php');
require_once(dirname(__FILE__) . '/seo_structure.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_content_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_several_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_sample.php');


/* ------------------------------------------------------------------ *
 * Reading reference data
 * ------------------------------------------------------------------ */

/**
 * All product attributes with their options attached, keyed by attribute id.
 * Attributes with no options are still returned; callers decide whether an
 * option-less attribute is worth showing.
 *
 * @return array
 */
function pg_pb_attributes()
{
    static $cache = NULL;

    if ($cache !== NULL) {
        return $cache;
    }

    $attributes = db_items(
        "SELECT
            id,
            name,
            label
        FROM product_attributes
        ORDER BY name", 'id');

    if ($attributes) {
        $options = db_items(
            "SELECT
                id,
                product_attribute_id,
                label,
                sort_order" . (pg_product_attribute_kinds_ready() ? ", color, color2, image_name" : "") . "
            FROM product_attribute_options
            ORDER BY
                product_attribute_id,
                sort_order");

        foreach ($options as $option) {
            if (isset($attributes[$option['product_attribute_id']])) {
                $attributes[$option['product_attribute_id']]['options'][] = $option;
            }
        }
    }

    $cache = $attributes ? $attributes : array();

    return $cache;
}


/**
 * pg_pb_attributes() for a screen that draws the options: a swatch whose
 * picture was deleted has none, and is its label again. The File Manager is
 * asked once for all of them.
 *
 * @return array
 */
function pg_pb_attributes_drawn()
{
    static $cache = NULL;

    if ($cache !== NULL) {
        return $cache;
    }

    $cache = pg_pb_attributes();
    $swatches = array();

    foreach ($cache as $attribute_id => $attribute) {
        $kind = pg_product_attribute_setting($attribute_id)['kind'];

        foreach (isset($attribute['options']) ? $attribute['options'] : array() as $index => $option) {
            if (pg_product_attribute_option_drawn($kind, $option) === PG_ATTRIBUTE_KIND_SWATCH) {
                $swatches[] = array('attribute_id' => $attribute_id, 'index' => $index, 'image_name' => $option['image_name']);
            }
        }
    }

    foreach (pg_product_rows_pictures_shown($swatches) as $swatch) {
        $cache[$swatch['attribute_id']]['options'][$swatch['index']]['image_name'] = $swatch['image_name'];
    }

    return $cache;
}


/**
 * All shipping zones ordered by name.
 *
 * @return array
 */
function pg_pb_zones()
{
    static $cache = NULL;

    if ($cache !== NULL) {
        return $cache;
    }

    $zones = db_items("SELECT id, name FROM zones ORDER BY name");
    $cache = $zones ? $zones : array();

    return $cache;
}

/**
 * Replace the zones a product may be shipped to: the product screen's save
 * (new and edited products) and the product list's zone cells write them
 * here. An empty list means the product ships nowhere
 * (pg_pb_render_zone_options()).
 *
 * @param int   $product_id
 * @param array $zone_ids
 * @return bool false when a query failed
 */
function pg_pb_save_zones($product_id, $zone_ids)
{
    $product_id = (int) $product_id;

    return $product_id && pg_store_links_write('products_zones_xref', 'product_id', $product_id, 'zone_id', array_filter(array_map('intval', (array) $zone_ids)));
}

/**
 * The shipping zones a product being made gets. Nobody named any (null):
 * every zone, as the Add Product screen ticks them, whatever its Shippable
 * switch says, because a product in no zone ships nowhere and holds up the
 * whole recipient at checkout. A list is kept as it is, an empty one too.
 * pg_pb_create_product() asks this for a missing list; a maker of a variant
 * set passes the answer itself, as pg_catalog_variant_set_product() reads a
 * missing list as an empty one. Pure when $all is given.
 *
 * @param array|null       $zone_ids the zones named, null when none were
 * @param array|false|null $all      every zone's id, null to read them
 * @return int[]
 */
function pg_pb_new_product_zone_ids($zone_ids = null, $all = null)
{
    if ($zone_ids === null) {
        $zone_ids = ($all === null) ? db_values("SELECT id FROM zones ORDER BY id") : $all;
    }

    return is_array($zone_ids) ? array_values(array_map('intval', $zone_ids)) : array();
}

/**
 * The first of these zones that is not there, or null. Pure when $all is
 * given.
 *
 * @param array            $zone_ids
 * @param array|false|null $all every zone's id, null to read them
 * @return int|null
 */
function pg_pb_unknown_zone_id($zone_ids, $all = null)
{
    $known = pg_pb_new_product_zone_ids(null, $all);

    foreach ((array) $zone_ids as $zone_id) {
        if (!in_array((int) $zone_id, $known, true)) {
            return (int) $zone_id;
        }
    }

    return null;
}


/**
 * Does the catalog have any product group at all?
 * When it does not, the parent group field is meaningless and is replaced by a
 * hidden zero — a select with no options is a dead control.
 *
 * @return bool
 */
function pg_pb_has_product_groups()
{
    return (bool) db_value("SELECT COUNT(*) FROM product_groups");
}


/**
 * The product group ids a product belongs to.
 *
 * @param int $product_id
 * @return array list of ints
 */
function pg_pb_product_group_ids($product_id)
{
    $product_id = (int) $product_id;
    $rows = db_items("SELECT product_group FROM products_groups_xref WHERE product = '$product_id'");
    $ids = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['product_group'];
    }

    return $ids;
}


/**
 * The group links an Edit Product save changes: the groups posted that the
 * product is not in yet, and the groups it is in that were not posted.
 *
 * A link row (products_groups_xref) also holds the product's sort order in
 * the group, its featured mark and its new date, set on Edit Product Group
 * and Featured and New Items. Rewriting every row on each save reset all
 * three, so only the difference is written. Pure.
 *
 * @param array $stored group ids the product is in now
 * @param mixed $posted the posted catalog_group_ids
 * @return array 'add' => group ids, 'remove' => group ids
 */
function pg_pb_group_links_change($stored, $posted)
{
    $clean = function ($ids) {
        $out = array();

        foreach ((array) $ids as $id) {
            if (is_scalar($id) && preg_match('/^[0-9]+$/', trim((string) $id)) && ((int) $id > 0)) {
                $out[(int) $id] = (int) $id;
            }
        }

        return $out;
    };

    $stored = $clean($stored);
    $posted = $clean($posted);

    return array(
        'add'    => array_values(array_diff_key($posted, $stored)),
        'remove' => array_values(array_diff_key($stored, $posted)),
    );
}


/**
 * The posted Edit Product form with the groups and pictures nobody changed
 * on the screen as they are stored now. Only what was ticked or unticked
 * here is added to or taken off the groups the product is in now, and
 * pictures posted as they opened are the stored ones: another tab, the
 * Catalog Manager or Edit Product Group may have changed them since. A form
 * without the "_was" fields is left alone. Pure.
 *
 * @param array $post
 * @param array $stored_groups group ids the product is in now
 * @param array $stored_images file names, cover first
 * @param array $stored_zones  zone ids it ships to now
 * @return array
 */
function pg_pb_keep_unmoved_links($post, $stored_groups, $stored_images, $stored_zones = array())
{
    foreach (array('catalog_group_ids' => $stored_groups, 'allowed_zones' => $stored_zones) as $field => $stored) {
        if (is_string($post[$field . '_was'] ?? null)) {
            $change = pg_pb_group_links_change(
                explode(',', $post[$field . '_was']),
                is_array($post[$field] ?? null) ? $post[$field] : array());

            $post[$field] = array_map('strval', array_values(array_unique(array_merge(
                array_diff(array_map('intval', $stored), $change['remove']),
                $change['add']))));
        }
    }

    // A shelf address nobody changed is not written.
    if (is_array($post['product_bin'] ?? null) && is_array($post['product_bin_was'] ?? null)) {
        foreach ($post['product_bin_was'] as $location_id => $was) {
            if (isset($post['product_bin'][$location_id]) && ($post['product_bin'][$location_id] === $was)) {
                unset($post['product_bin'][$location_id]);
            }
        }
    }

    if (is_string($post['selected_images_was'] ?? null)
        && (pg_pb_images_digest($post['selected_images'] ?? array()) === $post['selected_images_was'])) {
        $post['selected_images'] = $stored_images;
    }

    return $post;
}


/**
 * A fingerprint of a picture list, cover first, for selected_images_was.
 *
 * @param mixed $images file names
 * @return string
 */
function pg_pb_images_digest($images)
{
    return md5(implode("\n", pg_pb_selected_images(is_array($images) ? $images : array())));
}


/**
 * The select-type ("variant set") group a product belongs to, or 0.
 *
 * A product can sit in several groups, but only one of them can be the variant
 * set that owns it — display_type 'select' is what makes a group a variant set
 * rather than a browsable category. If a product somehow sits in two, the
 * lowest id wins so the answer is at least deterministic.
 *
 * @param int $product_id
 * @return int
 */
function pg_pb_variant_group_id($product_id)
{
    $product_id = (int) $product_id;

    $group_id = db_value(
        "SELECT product_groups.id
        FROM products_groups_xref
        INNER JOIN product_groups ON products_groups_xref.product_group = product_groups.id
        WHERE products_groups_xref.product = '$product_id'
            AND product_groups.display_type = 'select'
        ORDER BY product_groups.id
        LIMIT 1");

    return (int) $group_id;
}


/**
 * Whether a variant set member's posted attribute choice still fits its set:
 * the module's answer (pg_variant_set_member_fit()), kept under this name
 * for the screen's tests.
 *
 * @param array $attributes      Posted pairs: array(array('attribute_id' => , 'option_id' => ), ...)
 * @param array $set_attributes  The set's attribute ids
 * @param array $siblings        Other members: product id => array(attribute id => option id)
 * @return array  array() when it fits; array('missing' => attribute id) or array('clash' => product id)
 */
function pg_pb_variant_set_clash($attributes, $set_attributes, $siblings)
{
    return pg_variant_set_member_fit($attributes, $set_attributes, $siblings);
}


/**
 * Whether an edit screen post unticked every attribute option. No option
 * ticked posts an empty variants_json list, which is also what a post sent
 * without the screen's script would carry, so the script marks a post whose
 * ticks it read with pg_pb_attributes_posted; only then does the empty list
 * mean "no attribute". Without the mark the stored attributes stay.
 *
 * @param array $post
 * @return bool
 */
function pg_pb_attributes_cleared($post)
{
    return !empty($post['pg_pb_attributes_posted'])
        && isset($post['variants_json']) && is_string($post['variants_json'])
        && (trim($post['variants_json']) === '[]');
}


/**
 * The options a product screen save leaves on the product, as
 * pg_pb_update_product() writes them: the posted row's choice, none when
 * every option was unticked, else the stored ones. Pure.
 *
 * @param array $stored    attribute id => option id
 * @param array $variants  Decoded variants_json of the screen
 * @param bool  $cleared   pg_pb_attributes_cleared() of the post
 * @return array  attribute id => option id
 */
function pg_pb_variant_set_options_after($stored, $variants, $cleared)
{
    if ($variants) {
        $options = array();

        foreach ($variants[0]['attributes'] as $attribute) {
            $options[(int) $attribute['attribute_id']] = (int) $attribute['option_id'];
        }

        return $options;
    }

    return $cleared ? array() : $stored;
}


/**
 * The sentence refusing a product screen save that leaves a variant set
 * member without a combination of its own, or '' when it fits. Every set the
 * product is in after the save is held (pg_variant_set_sets_to_hold()): a
 * set joined through the group box, and each set it stays in when its choice
 * changed. A member whose every option was unticked is refused too: it would
 * stay in the set with no combination to be picked by.
 *
 * @param int        $product_id  0 for Create Product
 * @param array      $variants    Decoded variants_json of the screen
 * @param bool       $cleared     pg_pb_attributes_cleared() of the post
 * @param array|null $group_ids   The groups posted in the group box; NULL keeps the stored ones
 * @return string
 */
function pg_pb_variant_set_problem($product_id, $variants, $cleared = FALSE, $group_ids = NULL)
{
    $product_id = (int) $product_id;
    $groups_before = $product_id ? pg_pb_product_group_ids($product_id) : array();
    $sets = pg_variant_set_group_ids(($group_ids !== NULL) ? $group_ids : $groups_before);

    if (!$sets) {
        return '';
    }

    $stored = $product_id ? pg_variant_set_product_options(array($product_id)) : array();
    $stored = isset($stored[$product_id]) ? $stored[$product_id] : array();
    $options = pg_pb_variant_set_options_after($stored, $variants, $cleared);

    foreach (pg_variant_set_sets_to_hold($sets, $groups_before, $stored, $options) as $group_id) {
        $fit = pg_variant_set_member_check($product_id, $options, pg_variant_set_shape($group_id));

        if ($fit) {
            return pg_variant_set_fit_sentence($fit);
        }
    }

    return '';
}


/**
 * Products belonging to a variant set, in a stable order.
 *
 * @param int $group_id
 * @return array
 */
function pg_pb_group_products($group_id)
{
    $group_id = (int) $group_id;

    return db_items(
        "SELECT
            products.id,
            products.name,
            products.enabled,
            products.short_description,
            products.price,
            products.image_name,
            products.inventory,
            products.inventory_quantity,
            products.address_name
        FROM products_groups_xref
        INNER JOIN products ON products_groups_xref.product = products.id
        WHERE products_groups_xref.product_group = '$group_id'
        ORDER BY products.name, products.id");
}


/**
 * Attribute/option pairs recorded for a product, in sort order.
 *
 * @param int $product_id
 * @return array
 */
function pg_pb_product_attribute_rows($product_id)
{
    $product_id = (int) $product_id;

    return db_items(
        "SELECT
            products_attributes_xref.attribute_id,
            products_attributes_xref.option_id,
            products_attributes_xref.sort_order,
            " . (pg_product_attribute_kinds_ready() ? "products_attributes_xref.image_name," : "") . "
            product_attributes.name AS attribute_name,
            product_attribute_options.label AS option_label
        FROM products_attributes_xref
        LEFT JOIN product_attributes
            ON products_attributes_xref.attribute_id = product_attributes.id
        LEFT JOIN product_attribute_options
            ON products_attributes_xref.option_id = product_attribute_options.id
        WHERE products_attributes_xref.product_id = '$product_id'
        ORDER BY products_attributes_xref.sort_order");
}


/* ------------------------------------------------------------------ *
 * Value helpers
 * ------------------------------------------------------------------ */

/**
 * Convert a price typed by an operator into integer cents.
 *
 * Prices are stored as integer cents throughout the codebase. The input mask
 * on these fields writes the panel language's separators
 * (pg_money_mask_attributes(): 1.234,56 on a Turkish panel, 1,234.56 on an
 * English one); pg_pb_price_figure() reads either.
 *
 * A third decimal is rounded here, the same on every PHP version. A box
 * refuses it first, with the text as it was typed (pg_money_fraction_refusal()).
 *
 * @param string $value
 * @return int cents
 */
function pg_pb_price_to_cents($value)
{
    return (int) pg_amount_figure_minor(pg_pb_price_figure($value));
}

/**
 * Whether a typed amount is above what the price columns hold (2147483647
 * minor units, 21.474.836,47). Checked on the float before the int cast,
 * which wraps on a 32-bit build; the session is not strict, so MySQL would
 * store the top of the column instead without a word. More than 15 digits is
 * too large whatever the float makes of it.
 *
 * @param string $value
 * @return bool
 */
function pg_pb_price_above_column_top($value)
{
    $value = is_scalar($value) ? (string) $value : '';

    if (strlen((string) preg_replace('/[^0-9]/', '', $value)) > 15) {
        return true;
    }

    return pg_amount_figure_minor(pg_pb_price_figure($value)) > 2147483647;
}

/**
 * A typed price as a dot-decimal figure without its sign ('1234.56'), '' when
 * it holds no digit: pg_amount_typed_figure(), as every amount typed on the
 * panel is read. The old screen's input mask is a convenience, not a
 * guarantee: paste, autofill and a browser without scripts send any text.
 *
 * Kept apart so a caller that must bound the amount (the product import) can
 * check the float before the int cast: on a 32-bit build the cast wraps an
 * amount above 2147483647 into a wrong or negative figure.
 *
 * @param string $value
 * @return string
 */
function pg_pb_price_figure($value)
{
    return ltrim(pg_amount_typed_figure($value), '-');
}

/**
 * A whole number typed into one of the product screen's count boxes
 * (payments, days, points, quantities), read strictly: digits, optionally
 * grouped by threes with the panel's thousands separator ("1.200" in
 * Turkish) or a space. A sign, a decimal part or a letter makes it
 * unreadable, so "-2", "12,5" and "abc" are refused rather than stored as
 * whatever a non-strict MySQL session turns them into.
 *
 * @param mixed  $value
 * @param string $thousands  The panel's thousands separator
 * @return int|string|false  The number, '' for an empty box, false when unreadable
 */
function pg_pb_whole_number_from_input($value, $thousands = ',')
{
    if (!is_scalar($value)) {
        return false;
    }

    $value = trim(str_replace(array("\u{00A0}", "\u{202F}"), ' ', (string) $value));

    if ($value === '') {
        return '';
    }

    if (preg_match('/^[0-9]+$/', $value)) {
        return (int) ltrim($value, '0');
    }

    $separators = array(' ');

    if (($thousands !== '') && ($thousands !== ' ')) {
        $separators[] = $thousands;
    }

    foreach ($separators as $separator) {
        if (preg_match('/^[0-9]{1,3}(' . preg_quote($separator, '/') . '[0-9]{3})+$/', $value)) {
            return (int) str_replace($separator, '', $value);
        }
    }

    return false;
}

/**
 * The day counts of one product import row (a membership renewal's, a
 * private access's), read as the product screen reads the boxes. Written
 * raw, the non-strict session stored a word or a minus sign as 0, an access
 * that never ends, and "1.200" as 1. An empty cell is left out, which leaves
 * the column as it is; any other cell that is not a whole number the column
 * holds refuses the row. Pure.
 *
 * @param array  $row
 * @param array  $positions column => position in the row
 * @param string $thousands the panel's thousands separator
 * @return array days (column => int), refused
 */
function pg_pb_import_row_days($row, $positions, $thousands = ',')
{
    $days = array();

    foreach ($positions as $column => $position) {
        $number = pg_pb_whole_number_from_input($row[$position] ?? '', $thousands);

        if ($number === '') {
            continue;
        }

        if (($number === false) || ((float) $number > 4294967295)) {
            return array('days' => array(), 'refused' => true);
        }

        $days[$column] = $number;
    }

    return array('days' => $days, 'refused' => false);
}

/**
 * The posted inventory_quantity as a whole number in a string ("1.200" is
 * "1200" in Turkish), '' when empty or absent. pg_pb_number_fields_problem()
 * refused an unreadable one before the save.
 *
 * @return string
 */
function pg_pb_posted_stock_quantity()
{
    if (!isset($_POST['inventory_quantity'])) {
        return '';
    }

    $number = pg_pb_whole_number_from_input($_POST['inventory_quantity'], pg_pb_thousands_separator());

    return ($number === false) ? '' : (string) $number;
}

/**
 * The thousands separator the panel writes figures with ('.' in Turkish).
 *
 * @return string
 */
function pg_pb_thousands_separator()
{
    if (!function_exists('pg_number_separators')) {
        return ',';
    }

    $separators = pg_number_separators();

    return isset($separators['thousands']) ? (string) $separators['thousands'] : ',';
}

/**
 * The first number on the product form that cannot be stored as typed, as
 * a sentence naming its field, or '' when every one is fine. Only fields
 * present in the post are checked: a block whose gate is closed is not
 * drawn and posts nothing.
 *
 * Count boxes must be whole numbers of zero or more; Label Column Width a
 * percentage up to 100 (empty or 0 for none); price, extra shipping cost, weight
 * and dimensions must not be negative (their readers drop the sign). With a
 * maximum quantity above zero the minimum cannot exceed it, and a default
 * quantity must lie between the two: otherwise the cart raises the line to
 * the minimum and lowers it to the maximum in turn.
 *
 * @param array  $post
 * @param string $thousands  The panel's thousands separator
 * @param bool|null $metric  Weight and dimensions in kilograms and
 *                           centimetres; null reads the site's Units choice
 * @return string
 */
function pg_pb_number_fields_problem($post, $thousands = ',', $metric = null)
{
    $whole_fields = array(
        'number_of_payments' => 'Number of Payments',
        'start'              => 'Start (days)',
        'membership_renewal' => 'Add Days to Customer\'s Membership',
        'private_days'       => 'Access duration',
        'reward_points'      => 'Reward Points',
        'default_quantity'   => 'Default Quantity',
        'minimum_quantity'   => 'Min. Quantity',
        'maximum_quantity'   => 'Max. Quantity',
        'maximum_quantity_days' => 'Days counted',
        'inventory_quantity' => 'Inventory Quantity',
        'primary_weight_points'   => 'Primary Weight Points',
        'secondary_weight_points' => 'Secondary Weight Points',
        'preparation_time'   => 'Preparation Time',
    );

    $numbers = array();

    foreach ($whole_fields as $field => $label) {
        if (!array_key_exists($field, $post)) {
            continue;
        }

        $number = pg_pb_whole_number_from_input($post[$field], $thousands);

        if ($number === false) {
            return lang(array('string' => '{var:1} must be a whole number of 0 or more.', 'vars' => array(lang($label))));
        }

        // Every one of these is an int(10) unsigned column, the days of the
        // maximum quantity a smallint one; a larger figure was cut to the
        // column's top without a word.
        if (($number !== '') && ((float) $number > (($field === 'maximum_quantity_days') ? 65535 : 4294967295))) {
            return lang(array('string' => '{var:1} is too large.', 'vars' => array(lang($label))));
        }

        $numbers[$field] = $number;
    }

    if (array_key_exists('form_label_column_width', $post)) {
        $width = pg_pb_whole_number_from_input($post['form_label_column_width'], $thousands);

        // 0 is what an earlier save stored for an unreadable value; it reads
        // as empty, so a product holding it still saves.
        if (($width === false) || (($width !== '') && ($width > 100))) {
            return lang(array('string' => '{var:1} must be between {var:2} and {var:3}.', 'vars' => array(lang('Label Column Width'), 1, 100)));
        }
    }

    // parse_tax_rate() stores an unreadable rate as none and 150 as 100.
    if (array_key_exists('tax_rate', $post)
        && (!is_scalar($post['tax_rate']) || (pg_tax_rate_problem($post['tax_rate']) !== ''))) {
        return lang('Enter a tax rate between 0 and 100.');
    }

    $signed_fields = array(
        'price'               => 'Unit Price',
        'extra_shipping_cost' => 'Extra Shipping Cost',
        'weight'              => 'Weight',
        'length'              => 'Length',
        'width'               => 'Width',
        'height'              => 'Height',
    );

    foreach ($signed_fields as $field => $label) {
        if (isset($post[$field]) && is_scalar($post[$field]) && preg_match('/^\s*-/u', (string) $post[$field])
            && preg_match('/[1-9]/', (string) $post[$field])) {
            return lang(array('string' => '{var:1} cannot be negative.', 'vars' => array(lang($label))));
        }
    }

    // Weight and dimensions: digits and separators only (their reader drops
    // anything else, so "1e5" was stored as 15 and "abc" as 0), and no more
    // than their decimal(12,4) columns hold once stored as pounds and inches
    // (a larger figure was cut to the column's top). The figures are in the
    // site's units (pg_site_metric_units()).
    if ($metric === null) {
        $metric = pg_site_metric_units();
    }

    foreach (array('weight' => 'Weight', 'length' => 'Length', 'width' => 'Width', 'height' => 'Height') as $field => $label) {
        if (!array_key_exists($field, $post)) {
            continue;
        }

        $value = is_scalar($post[$field]) ? trim(str_replace(array("\u{00A0}", "\u{202F}"), ' ', (string) $post[$field])) : false;

        if ($value === '') {
            continue;
        }

        if (($value === false) || !preg_match('/^-?\s*[0-9.,\s]*[0-9][0-9.,\s]*$/', $value)) {
            return lang(array('string' => '{var:1} must be a number.', 'vars' => array(lang($label))));
        }

        if (pg_pb_measure_from_input($value, $field, $metric) > 99999999.9999) {
            return lang(array('string' => '{var:1} is too large.', 'vars' => array(lang($label))));
        }
    }

    $minimum = isset($numbers['minimum_quantity']) && ($numbers['minimum_quantity'] !== '') ? $numbers['minimum_quantity'] : 0;
    $maximum = isset($numbers['maximum_quantity']) && ($numbers['maximum_quantity'] !== '') ? $numbers['maximum_quantity'] : 0;

    if (($maximum > 0) && ($minimum > $maximum)) {
        return lang(array('string' => '{var:1} cannot be larger than {var:2}.', 'vars' => array(lang('Min. Quantity'), lang('Max. Quantity'))));
    }

    if (isset($numbers['default_quantity']) && ($numbers['default_quantity'] !== '')) {
        $default = $numbers['default_quantity'];

        if (($minimum > 0) && ($default < $minimum)) {
            return lang(array('string' => '{var:1} cannot be smaller than {var:2}.', 'vars' => array(lang('Default Quantity'), lang('Min. Quantity'))));
        }

        if (($maximum > 0) && ($default > $maximum)) {
            return lang(array('string' => '{var:1} cannot be larger than {var:2}.', 'vars' => array(lang('Default Quantity'), lang('Max. Quantity'))));
        }
    }

    return '';
}

/**
 * A commission rate limit typed on the product screen, as
 * products.commission_rate_limit (decimal(5,2) unsigned) stores it: read
 * through pg_pb_decimal_from_input(), so "7,5" and "7.5" are both 7.50,
 * rounded to two places and held to the column's top. Blank is 0.00, which
 * the checkout reads as no limit. Written raw, "7,5" reached the non-strict
 * session as 7.00.
 *
 * @param mixed $value
 * @return string
 */
function pg_pb_commission_rate_from_input($value)
{
    $rate = round(pg_pb_decimal_from_input($value), 2);

    if ($rate > 999.99) {
        $rate = 999.99;
    }

    return number_format($rate, 2, '.', '');
}

/**
 * A compare-at price an operator typed (the product screen, the product
 * list's cell, a product import file), as products.compare_at_price stores
 * it: read by pg_pb_price_to_cents(), the price box's own reader, so the two
 * boxes cannot read the same typing two ways, then judged by
 * pg_compare_at_price_value(). null is none (empty, zero), false an amount
 * the column cannot hold.
 *
 * The figure is refused by its length before it is read: beyond fifteen
 * digits a float is no longer exact, and turning it into an integer gives a
 * number nobody typed.
 *
 * @param mixed $value
 * @return int|null|false
 */
function pg_pb_compare_at_price_from_input($value)
{
    $value = is_scalar($value) ? (string) $value : '';

    if (strlen((string) preg_replace('/[^0-9]/', '', $value)) > 15) {
        return false;
    }

    return pg_compare_at_price_value(pg_pb_price_to_cents($value));
}

/**
 * The compare-at price the product screen posted, as it is stored: null when
 * its switch is off or the amount is empty or zero. Only asked once the
 * column exists (pg_compare_at_price_ready()); pg_pb_validate_product_post()
 * has already refused an amount the column cannot hold.
 *
 * @return int|null
 */
function pg_pb_compare_at_price_posted()
{
    if (empty($_POST['compare_at_price_enabled'])) {
        return null;
    }

    $value = pg_pb_compare_at_price_from_input(isset($_POST['compare_at_price']) ? $_POST['compare_at_price'] : '');

    return is_int($value) ? $value : null;
}


/**
 * The images picked in the image picker, cover first.
 * The picker writes hidden selected_images[] inputs; the first one is the cover
 * image (products.image_name) and the rest go to products_images_xref.
 *
 * @param array|null $posted
 * @return array list of file names
 */
function pg_pb_selected_images($posted = NULL)
{
    if ($posted === NULL) {
        $posted = isset($_POST['selected_images']) ? $_POST['selected_images'] : array();
    }

    if (!is_array($posted)) {
        return array();
    }

    $images = array();

    foreach ($posted as $image) {
        $image = trim((string) $image);
        if ($image !== '') {
            $images[] = $image;
        }
    }

    return $images;
}


/**
 * The alt texts changed on the Pictures card: each tile whose text was
 * changed posts its picture's name with the text (pgPicsMenu.pure.altPosted()),
 * so a save leaves the others as they are stored now.
 *
 * @param array $post
 * @return array file name => text, '' for none
 */
function pg_pb_picture_alts_posted($post)
{
    $alts = array();

    foreach (is_array($post['picture_alts'] ?? null) ? $post['picture_alts'] : array() as $row) {
        $row = is_string($row) ? json_decode($row, true) : null;

        if (is_string($row['name'] ?? null) && ($row['name'] !== '') && is_string($row['alt'] ?? null)) {
            $alts[$row['name']] = $row['alt'];
        }
    }

    return $alts;
}


/**
 * Insert a row from a column => value map.
 *
 * Column names never come from user input: callers pass literals from the
 * whitelists below. The pattern check is a tripwire for a future caller that
 * forgets that, not a substitute for it.
 *
 * @param string $table
 * @param array  $data column => value
 * @return int insert id
 */
function pg_pb_insert_row($table, $data)
{
    $columns = array();
    $values  = array();

    foreach ($data as $column => $value) {
        if (!preg_match('/^[a-z_][a-z_0-9]*$/', $column)) {
            output_error(lang('Query failed.') . ' (' . h($column) . ')');
        }
        $columns[] = '`' . $column . '`';
        // A PHP null writes SQL NULL rather than an empty string. Nullable
        // columns here mean "no value", which a decimal column would otherwise
        // silently store as zero.
        $values[]  = ($value === null) ? 'NULL' : "'" . e($value) . "'";
    }

    db("INSERT INTO `" . $table . "` (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $values) . ")");

    return (int) mysqli_insert_id(db::$con);
}


/**
 * Update a row from a column => value map.
 *
 * @param string $table
 * @param array  $data column => value
 * @param string $id_column
 * @param int    $id
 * @return void
 */
function pg_pb_update_row($table, $data, $id_column, $id, $guard = array())
{
    if (!$data) {
        return;
    }

    $assignments = array();

    foreach ($data as $column => $value) {
        if (!preg_match('/^[a-z_][a-z_0-9]*$/', $column)) {
            output_error(lang('Query failed.') . ' (' . h($column) . ')');
        }
        $assignments[] = ($value === null)
            ? '`' . $column . '` = NULL'
            : '`' . $column . '` = \'' . e($value) . '\'';
    }

    // A guard writes the row only while each named column still holds the
    // given value; the caller reads mysqli_affected_rows() to know.
    $where = '';

    foreach ((array) $guard as $column => $value) {
        if (!preg_match('/^[a-z_][a-z_0-9]*$/', $column)) {
            output_error(lang('Query failed.') . ' (' . h($column) . ')');
        }

        $where .= " AND `" . $column . "` = '" . e($value) . "'";
    }

    db(
        "UPDATE `" . $table . "`
        SET " . implode(', ', $assignments) . "
        WHERE `" . $id_column . "` = '" . (int) $id . "'" . $where);

    // Only a write that names a tax or the mark asks, and none of those has
    // a guard: mysqli_affected_rows() stays the caller's to read.
    if (($table === 'products') && !$guard && array_intersect_key($data, array('on_behalf' => 1, 'taxable' => 1, 'tax_rate' => 1, 'tax_class' => 1))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');
        pg_products_on_behalf_untax(array($id));
    }
}


/* ------------------------------------------------------------------ *
 * Reading the form
 * ------------------------------------------------------------------ */

/**
 * Columns the v2 screens manage on the products table.
 *
 * Everything outside this list (gift cards, memberships, recurring profiles,
 * product forms, order-complete actions...) keeps its database default on
 * insert and is left untouched on update. Those fields are reachable from the
 * legacy edit_product.php screen; rendering dead controls for them here would
 * be worse than not offering them.
 *
 * @return array
 */
function pg_pb_managed_product_columns()
{
    return array(
        'name', 'enabled', 'short_description', 'full_description', 'details',
        'code', 'keywords', 'image_name', 'price', 'compare_at_price', 'content_amount', 'content_unit',
        'taxable', 'tax_rate', 'selection_type',
        'default_quantity', 'minimum_quantity', 'maximum_quantity',
        'title', 'meta_description', 'address_name',
        'inventory', 'inventory_quantity', 'backorder', 'out_of_stock_message',
        'shippable', 'weight', 'length', 'width', 'height',
        'primary_weight_points', 'secondary_weight_points',
        'container_required', 'preparation_time', 'free_shipping',
        'extra_shipping_cost',
        'gtin', 'brand', 'mpn', 'google_product_category', 'notes',
    );
}


/**
 * The fields the product form draws as a list, with how deep, for
 * pg_request_unexpected_lists(): the ticked catalog groups and shipping
 * zones, the picked images, the bundle's items and quantities, each stock
 * location's count, the count it was drawn with and its shelf, the ticks
 * of an attribute a product can have several of, the pictures of the ways to
 * look at the product with those the screen was opened with, and the pictures'
 * changed alt texts. Any
 * other field posted as a list makes the create and the edit screen refuse
 * the save, so a new list field is named here too.
 *
 * @return array  name => levels
 */
function pg_pb_list_fields()
{
    return array(
        'allowed_zones' => 1,
        'catalog_group_ids' => 1,
        'selected_images' => 1,
        'picture_alts' => 1,
        'bundle_item_product_id' => 1,
        'bundle_item_quantity' => 1,
        'stock_location' => 1,
        'stock_location_was' => 1,
        'product_bin' => 1,
        'product_bin_was' => 1,
        'several_options' => 1,
        'view_pictures' => 1,
        'view_were' => 1,
    );
}


/**
 * Whether the "Gives tickets" switch is drawn: products.gives_tickets is
 * there and Tickets is on in Site Settings. Not drawn, it posts nothing and
 * the stored mark is kept.
 *
 * @return bool
 */
function pg_pb_tickets_mark_drawn()
{
    return function_exists('pg_event_tickets_product_mark_ready')
        && pg_event_tickets_product_mark_ready()
        && pg_event_tickets_switch_on();
}


/**
 * Read the settings shared by every product this submission creates.
 *
 * In group mode these values are written to every generated variant: they are
 * the properties of the thing being sold, not of one colour of it. Anything a
 * variant can differ on (name, price, images, stock) is read per row from the
 * matrix instead — see pg_pb_decode_variants().
 *
 * @param bool|null $metric  Weight and dimensions in kilograms and
 *                           centimetres; null reads the site's Units choice
 * @return array column => value
 */
function pg_pb_common_from_post($metric = null)
{
    // Weight and dimensions are stored in pounds and inches and typed in the
    // site's units (pg_site_metric_units()), never by a posted flag.
    if ($metric === null) {
        $metric = pg_site_metric_units();
    }

    $weight = pg_pb_measure_from_input(isset($_POST['weight']) ? $_POST['weight'] : 0, 'weight', $metric);
    $length = pg_pb_measure_from_input(isset($_POST['length']) ? $_POST['length'] : 0, 'length', $metric);
    $width  = pg_pb_measure_from_input(isset($_POST['width'])  ? $_POST['width']  : 0, 'width', $metric);
    $height = pg_pb_measure_from_input(isset($_POST['height']) ? $_POST['height'] : 0, 'height', $metric);

    $post = function ($key, $default = '') {
        return isset($_POST[$key]) ? $_POST[$key] : $default;
    };

    $switch = function ($key) {
        return empty($_POST[$key]) ? '' : '1';
    };

    // A count box as the number it reads as ("1.200" is 1200); the check
    // before the save refuses an unreadable one, which is passed on as typed.
    $whole = function ($key, $default = '') {
        if (!isset($_POST[$key])) {
            return $default;
        }

        $number = pg_pb_whole_number_from_input($_POST[$key], pg_pb_thousands_separator());

        return ($number === false) ? $_POST[$key] : $number;
    };

    // A NOT NULL count column: an empty box is 0, not '' (which the
    // non-strict session stores as 0 with a warning).
    $count = function ($key) use ($whole) {
        $number = $whole($key, 0);

        return ($number === '') ? 0 : $number;
    };

    // Every column the screen draws a control for. A field on screen that is not
    // in this list is filled in by the operator and thrown away on save, and
    // nothing says so — the value simply is not there the next time they look.
    // Twenty-two of these were missing when the edit screen was built and the
    // gap only showed up because the two halves were finally compared.
    $common = array(
        'enabled'                 => $switch('enabled'),

        // Recurring payments.
        'recurring'                               => $switch('recurring'),
        'recurring_schedule_editable_by_customer' => $switch('recurring_schedule_editable_by_customer'),
        'number_of_payments'                      => $whole('number_of_payments'),
        'payment_period'                          => $post('payment_period'),
        'start'                                   => $whole('start'),

        // Membership and private access.
        'membership_renewal'   => $whole('membership_renewal'),
        'grant_private_access' => $switch('grant_private_access'),
        'private_days'         => $whole('private_days'),
        'private_folder'       => $post('private_folder'),

        // Gift card.
        'gift_card'               => $switch('gift_card'),
        'gift_card_email_subject' => $post('gift_card_email_subject'),
        'gift_card_email_format'  => $post('gift_card_email_format'),
        'gift_card_email_body'    => $post('gift_card_email_body'),
        'gift_card_email_page_id' => $post('gift_card_email_page_id'),

        // What happens after the order.
        'order_receipt_message'          => prepare_rich_text_editor_content_for_input($post('order_receipt_message')),
        'order_receipt_bcc_email_address' => $post('order_receipt_bcc_email_address'),
        'email_page'                     => $post('email_page'),
        'email_bcc'                      => $post('email_bcc'),
        'contact_group_id'               => $post('contact_group_id'),
        'send_to_page'                   => $post('send_to_page'),
        'required_product'               => $post('required_product'),
        'reward_points'                  => $whole('reward_points'),

        // Submit form: buying the product writes a record on a custom form.
        'submit_form'                     => $switch('submit_form'),
        'submit_form_custom_form_page_id' => $post('submit_form_custom_form_page_id'),
        'submit_form_create'              => $switch('submit_form_create'),
        'submit_form_update'              => $switch('submit_form_update'),
        'submit_form_update_where_field'  => $post('submit_form_update_where_field'),
        'submit_form_update_where_value'  => $post('submit_form_update_where_value'),
        'submit_form_quantity_type'       => $post('submit_form_quantity_type'),

        // Comment posted on a page when the product is bought.
        'add_comment'                            => $switch('add_comment'),
        'add_comment_page_id'                    => $post('add_comment_page_id'),
        'add_comment_name'                       => $post('add_comment_name'),
        'add_comment_message'                    => $post('add_comment_message'),
        'add_comment_only_for_submit_form_update' => $switch('add_comment_only_for_submit_form_update'),

        'taxable'                 => $switch('taxable'),
        'tax_rate'                => parse_tax_rate($post('tax_rate')),
        'selection_type'          => $post('selection_type'),
        'code'                    => $post('code'),
        'keywords'                => $post('keywords'),
        'default_quantity'        => $whole('default_quantity'),
        'minimum_quantity'        => $whole('minimum_quantity'),
        'maximum_quantity'        => $whole('maximum_quantity'),
        'backorder'               => $switch('backorder'),
        'out_of_stock_message'    => prepare_rich_text_editor_content_for_input($post('out_of_stock_message')),
        'shippable'               => $switch('shippable'),
        'weight'                  => $weight,
        'length'                  => $length,
        'width'                   => $width,
        'height'                  => $height,
        'primary_weight_points'   => $count('primary_weight_points'),
        'secondary_weight_points' => $count('secondary_weight_points'),
        'container_required'      => $switch('container_required'),
        'preparation_time'        => $count('preparation_time'),
        'free_shipping'           => $switch('free_shipping'),
        'extra_shipping_cost'     => pg_pb_price_to_cents($post('extra_shipping_cost', 0)),
        'gtin'                    => $post('gtin'),
        'brand'                   => $post('brand'),
        'mpn'                     => $post('mpn'),
        'google_product_category' => $post('google_product_category'),
        'notes'                   => $post('notes'),

        // The product form's own settings. The fields themselves are drawn on
        // a separate screen, but these four have to be written now: a product
        // with fields and form = 0 renders nothing, which reads as "the form
        // did not save".
        //
        // POST name is product_form, column is form — the legacy screen's
        // naming, kept so the two forms stay interchangeable.
        'form'                    => $switch('product_form'),
        'form_name'               => $post('form_name'),
        'form_label_column_width' => $whole('form_label_column_width'),
        'form_quantity_type'      => $post('form_quantity_type'),
    );

    // Customs data (products.hs_code, products.origin_country), a property
    // of the goods like the weight, so every variant of a set takes it. Only
    // where the upgrade has added the columns; pg_pb_validate_product_post()
    // refused a value that cannot be stored before this runs.
    if (pg_product_customs_ready()) {
        $common = array_merge($common, pg_product_customs_from_post($_POST));
    }

    // The rate class only where its field was drawn: undrawn, it posts
    // nothing and the stored class stays.
    if (pg_product_tax_class_drawn() && isset($_POST['tax_class'])) {
        $common['tax_class'] = pg_product_tax_class_parse($_POST['tax_class']);
    }

    // Paid on the customer's behalf (products.on_behalf): the write of a
    // marked product sets its tax to none (pg_products_on_behalf_untax).
    if (pg_schema_has('products', 'on_behalf')) {
        $common['on_behalf'] = $switch('on_behalf');
    }

    // What the maximum quantity counts, only where its switch was drawn.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');
    if (pg_customer_quantity_ready()) {
        $common['maximum_quantity_scope'] = ($switch('maximum_quantity_scope') === '1') ? 1 : 0;
        $common['maximum_quantity_days'] = (int) $whole('maximum_quantity_days', 0);
    }

    // Pre-order (products.preorder, preorder_date): turning it on turns the
    // back order on with it, the path that sells before the stock arrives.
    // pg_pb_validate_product_post() refused a pre-order with no usable date.
    if (pg_product_preorder_ready()) {
        $common = array_merge($common, pg_preorder_from_post($_POST));
    }

    // "Gives tickets": each unit ordered gives an event ticket
    // (includes/fn/event_tickets.php). Read only where it is drawn.
    if (pg_pb_tickets_mark_drawn()) {
        $common['gives_tickets'] = $switch('gives_tickets');
    }

    // "Open when the order is paid" (includes/fn/order_access_paid.php).
    if (pg_schema_has('products', 'access_when_paid')) {
        $common['access_when_paid'] = $switch('access_when_paid');
    }

    // "Needs a proof before it is made" (includes/fn/order_proofs.php).
    if (pg_schema_has('products', 'proof_required')) {
        $common['proof_required'] = $switch('proof_required');
    }

    // "Right of withdrawal" (includes/fn/withdrawals.php).
    if (pg_schema_has('products', 'withdrawal_exempt')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');
        $common['withdrawal_exempt'] = (string) pg_withdrawal_exempt_code($post('withdrawal_exempt'), $post('selection_type'));
    }

    /* ---------------------------------------------------- checkout */

    $common['required_product'] = $post('required_product');
    $common['custom_field_1']   = $post('custom_field_1');
    $common['custom_field_2']   = $post('custom_field_2');
    $common['custom_field_3']   = $post('custom_field_3');
    $common['custom_field_4']   = $post('custom_field_4');

    /* -------------------------------------------- order complete */

    $common['order_receipt_message']            = prepare_rich_text_editor_content_for_input($post('order_receipt_message'));
    $common['order_receipt_bcc_email_address']  = trim($post('order_receipt_bcc_email_address'));
    $common['email_page']                       = $post('email_page');
    $common['email_bcc']                        = trim($post('email_bcc'));
    $common['contact_group_id']                 = $post('contact_group_id');
    $common['membership_renewal']               = $whole('membership_renewal');
    $common['reward_points']                    = $whole('reward_points');

    $common['grant_private_access'] = $switch('grant_private_access');
    $common['private_folder']       = $post('private_folder');
    $common['private_days']         = $whole('private_days');
    $common['send_to_page']         = $post('send_to_page');

    $common['gift_card']               = $switch('gift_card');
    $common['gift_card_email_subject'] = $post('gift_card_email_subject');
    $common['gift_card_email_format']  = $post('gift_card_email_format');
    $common['gift_card_email_body']    = $post('gift_card_email_body');
    $common['gift_card_email_page_id'] = $post('gift_card_email_page_id');

    /* ------------------------------------------------- recurring */

    $common['recurring']                               = $switch('recurring');
    $common['recurring_schedule_editable_by_customer'] = $switch('recurring_schedule_editable_by_customer');
    $common['number_of_payments']                      = $whole('number_of_payments');
    $common['payment_period']                          = $post('payment_period');

    // Columns behind a configuration gate are left out entirely when the gate
    // is closed, so the row keeps its database default. Writing '' instead
    // would be a decision the operator never made — and these three blocks are
    // invisible on the screen when their gate is closed, so there is nothing to
    // have decided.
    if (defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce') {
        $common['start'] = $whole('start', 0);
    }

    if (defined('AFFILIATE_PROGRAM') && AFFILIATE_PROGRAM == TRUE) {
        $common['commissionable']        = $switch('commissionable');
        $common['commission_rate_limit'] = pg_pb_commission_rate_from_input($post('commission_rate_limit'));
    }

    if (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == TRUE
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY == 'PayPal Payments Pro') {
        $common['recurring_profile_disabled_perform_actions']     = $switch('recurring_profile_disabled_perform_actions');
        $common['recurring_profile_disabled_expire_membership']   = $switch('recurring_profile_disabled_expire_membership');
        $common['recurring_profile_disabled_revoke_private_access'] = $switch('recurring_profile_disabled_revoke_private_access');
        $common['recurring_profile_disabled_email']               = $switch('recurring_profile_disabled_email');
        $common['recurring_profile_disabled_email_subject']       = $post('recurring_profile_disabled_email_subject');
        $common['recurring_profile_disabled_email_page_id']       = $post('recurring_profile_disabled_email_page_id');
    }

    if (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == TRUE
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY == 'Sage') {
        $common['sage_group_id'] = $post('sage_group_id');
    }

    return $common;
}


/**
 * The labels of the four custom product fields, keyed 1..4, as the product
 * screen reads them from Site Settings. An empty label means the screen does
 * not draw that field.
 *
 * @return array number => label
 */
function pg_pb_custom_product_field_labels()
{
    $labels = array();

    for ($number = 1; $number <= 4; $number++) {
        $constant = 'ECOMMERCE_CUSTOM_PRODUCT_FIELD_' . $number . '_LABEL';
        $labels[$number] = defined($constant) ? (string) constant($constant) : '';
    }

    return $labels;
}


/**
 * Leave out of a product update the columns whose controls the product
 * screen did not draw, so the stored values stay.
 *
 * pg_pb_common_from_post() reads every column from the post, and a control
 * that is not on the screen posts nothing: an off switch reads as 0 and an
 * absent box as ''. On update that would turn a product unshippable with no
 * weight while the store's Shipping is off, drop its gift card set-up while
 * gift cards are off, and empty a custom field whose label was cleared. On
 * create the defaults are what the row starts with anyway, so only the
 * update path calls this.
 *
 * @param array $product       column => value
 * @param bool  $shipping_on   the shipping panel is drawn (ECOMMERCE_SHIPPING)
 * @param bool  $gift_cards_on the Email Gift Card section is drawn (ECOMMERCE_GIFT_CARD)
 * @param array $custom_labels number => label (pg_pb_custom_product_field_labels())
 * @return array column => value
 */
function pg_pb_drop_undrawn_columns($product, $shipping_on, $gift_cards_on, $custom_labels)
{
    $drop = array();

    if (!$shipping_on) {
        $drop = array_merge($drop, array(
            'shippable', 'weight', 'length', 'width', 'height',
            'primary_weight_points', 'secondary_weight_points', 'container_required',
            'preparation_time', 'free_shipping', 'extra_shipping_cost',
            'hs_code', 'origin_country',
        ));
    }

    if (!$gift_cards_on) {
        $drop = array_merge($drop, array(
            'gift_card', 'gift_card_email_subject', 'gift_card_email_format',
            'gift_card_email_body', 'gift_card_email_page_id',
        ));
    }

    for ($number = 1; $number <= 4; $number++) {
        if (!isset($custom_labels[$number]) || ((string) $custom_labels[$number] === '')) {
            $drop[] = 'custom_field_' . $number;
        }
    }

    foreach ($drop as $column) {
        unset($product[$column]);
    }

    return $product;
}


/**
 * Leave out of a product update the money columns, the weight and sizes and
 * the Enabled switch that were not changed on the screen, so what another writer (a second
 * session, a supplier feed, a bulk edit, the product list) stored while the
 * screen was open stays.
 *
 * The screen posts what each one opened with as <column>_was. Both sides
 * are read by the same reader, so the money mask rewriting a box ("1234,5"
 * as "1.234,50") is no change. A post without the was value writes the
 * column, and so does a changed one, whatever is stored by now. A weight or
 * size is compared as its box showed it (pg_measure_posted_unchanged()): in
 * kilograms the stored pounds would move by their last place.
 *
 * @param array $product column => value, as the save read it from the post
 * @param array $post
 * @return array column => value
 */
function pg_pb_drop_unchanged_columns($product, $post)
{
    foreach (array('price', 'extra_shipping_cost', 'compare_at_price', 'enabled') as $column) {
        if (!array_key_exists($column, $product)
            || !isset($post[$column . '_was'])
            || !is_scalar($post[$column . '_was'])) {
            continue;
        }

        $was = (string) $post[$column . '_was'];

        if ($column === 'enabled') {
            $unchanged = (empty($product['enabled']) === empty($was));
        } elseif ($column === 'compare_at_price') {
            $unchanged = ($product[$column] === pg_pb_compare_at_price_from_input($was));
        } else {
            $unchanged = ((int) $product[$column] === pg_pb_price_to_cents($was));
        }

        if ($unchanged) {
            unset($product[$column]);
        }
    }

    foreach (array('weight', 'length', 'width', 'height') as $column) {
        if (array_key_exists($column, $product) && pg_measure_posted_unchanged($post, $column)) {
            unset($product[$column]);
        }
    }

    return $product;
}


/**
 * The block the Image Code box shows: the product's own, else the site's.
 *
 * @param string $code products.code
 * @return string
 */
function pg_pb_image_code_shown($code)
{
    return ((string) $code !== '') ? (string) $code : (string) db_value("SELECT product_image_code_template FROM config");
}

/**
 * The product columns compared with what Edit Product was drawn with. Left
 * out: the columns with a guard of their own (the stock, the money boxes, the
 * measures, the cover picture, the address) and the ones the save works out
 * itself.
 *
 * @return array column => kind (includes/fn/form_opened_values.php)
 */
function pg_pb_opened_kinds()
{
    $kinds = pg_form_opened_kinds('products');

    foreach (array_keys($kinds) as $column) {
        if (preg_match('/^(id|user|timestamp|price|compare_at_price|extra_shipping_cost|enabled|weight|length|width|height|image_name|address_name|ai_fields|inventory.*|out_of_stock|out_of_stock_timestamp|bundle.*|seo_.*|rating_.*|recycled.*)$/', $column)) {
            unset($kinds[$column]);
        } elseif (($kinds[$column] === 'number_null') && !in_array($column, array('tax_rate', 'preorder_limit'), true)) {
            // A switch that is off or a choice left empty posts '' where the
            // row holds 0 or nothing: the same to every column but the two
            // whose nothing has a meaning of its own.
            $kinds[$column] = 'number';
        }
    }

    return $kinds;
}

/**
 * The columns of a product update that nobody changed on the screen: a tax
 * rate set by Modify Selected, or a text a colleague wrote, while the screen
 * was open stays.
 *
 * @param array $product column => value, as the save read it from the post
 * @param array $post
 * @param array $kinds   pg_pb_opened_kinds()
 * @return array column names
 */
function pg_pb_untouched_columns($product, $post, $kinds)
{
    // A bundle's Backorder box shows bundle_backorder, not this column.
    if (!empty($post['bundle'])) {
        unset($kinds['backorder']);
    }

    // A pre-order is its switch, its date and its limit, and it switches the
    // back order on with it. A content's amount says nothing without its unit.
    return pg_form_opened_untouched($post['opened_values'] ?? null, $product, $kinds, array(
        array('preorder', 'preorder_date', 'preorder_limit', 'backorder'),
        array('content_amount', 'content_unit'),
    ));
}

/**
 * The posted variant rows without the options that no longer exist: an
 * option or an attribute deleted while the screen was open is not written
 * back as a row that names nothing. Pure.
 *
 * @param array $variants   pg_pb_decode_variants()
 * @param array $attributes pg_pb_attributes()
 * @return array
 */
function pg_pb_variants_existing_options($variants, $attributes)
{
    foreach ($variants as $index => $variant) {
        $kept = array();

        foreach ($variant['attributes'] as $pair) {
            $options = isset($attributes[$pair['attribute_id']]['options'])
                ? $attributes[$pair['attribute_id']]['options']
                : array();

            foreach ($options as $option) {
                if ((int) $option['id'] === (int) $pair['option_id']) {
                    $kept[] = $pair;
                    break;
                }
            }
        }

        $variants[$index]['attributes'] = $kept;
    }

    return $variants;
}


/**
 * Why a Unit Price typed in the variant table cannot be stored, '' when all
 * can. pg_pb_price_to_cents() drops everything but digits and separators, so
 * "-5" would be 5, "1e5" 15 and "abc" 0; a currency beside the figure is
 * taken. A fraction in a currency without decimals is refused unless it is
 * the price of the product being edited.
 *
 * @param array    $rows   pg_pb_decode_variants()
 * @param int|null $stored the price of the product being edited, in cents
 * @return string the translated sentence, starting with the row's code
 */
function pg_pb_variant_prices_problem($rows, $stored = null)
{
    foreach ($rows as $row) {
        $price  = trim((string) $row['price']);
        $string = '';

        if ($price === '') {
            continue;
        }

        if (preg_match('/^\s*-/u', $price) && preg_match('/[1-9]/', $price)) {
            $string = '{var:1} cannot be negative.';
        } elseif (!preg_match('/[0-9]/', $price) || preg_match('/[0-9][^0-9.,\s]+[0-9]/u', $price)) {
            $string = '{var:1} must be a number.';
        } elseif (pg_pb_price_above_column_top($price)) {
            $string = '{var:1} is too large.';
        }

        if ($string !== '') {
            return $row['name'] . ': ' . lang(array('string' => $string, 'vars' => array(lang('Unit Price'))));
        }

        $refusal = pg_money_fraction_refusal(lang('Unit Price'), pg_pb_price_to_cents($price), pg_shop_currency_code(), $stored, $price);

        if ($refusal !== '') {
            return $row['name'] . ': ' . $refusal;
        }
    }

    return '';
}

/**
 * Decode and normalise the variant matrix the browser posted.
 *
 * Shape of one row (same contract assets/js/product_builder.js writes):
 *
 *   {
 *     "name":              "TSHIRT-RED-S",     // products.name (SKU)
 *     "short_description": "T-Shirt Red / S",
 *     "price":             "129.90",
 *     "inventory":         "1",                // "" when not tracked
 *     "inventory_quantity":"12",
 *     "images":            ["a.jpg", "b.jpg"], // first is the cover
 *     "attributes":        [{"attribute_id": 3, "option_id": 12}, ...]
 *   }
 *
 * Rows with a blank name are dropped rather than rejected: a matrix the
 * operator half-cleared should still save the rows that are complete.
 *
 * @param string $json
 * @return array list of normalised rows
 */
function pg_pb_decode_variants($json)
{
    $json = trim((string) $json);

    if ($json === '') {
        return array();
    }

    $rows = decode_json($json);

    if (!$rows || !is_array($rows)) {
        return array();
    }

    $variants = array();

    // A row field as trimmed text; '' for a list or an object, which a
    // matrix row never posts and which trim() refuses with a TypeError on
    // PHP 8. A number (a SKU or a GTIN of digits) reads as its digits.
    $text = function ($row, $key) {
        return (isset($row[$key]) && is_scalar($row[$key])) ? trim((string) $row[$key]) : '';
    };

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $name = $text($row, 'name');

        if ($name === '') {
            continue;
        }

        $images = array();

        if (!empty($row['images']) && is_array($row['images'])) {
            foreach ($row['images'] as $image) {
                $image = is_scalar($image) ? trim((string) $image) : '';
                if ($image !== '') {
                    $images[] = $image;
                }
            }
        }

        $attributes = array();

        if (!empty($row['attributes']) && is_array($row['attributes'])) {
            foreach ($row['attributes'] as $attribute) {
                if (!is_array($attribute)) {
                    continue;
                }
                $attribute_id = isset($attribute['attribute_id']) ? (int) $attribute['attribute_id'] : 0;
                $option_id    = isset($attribute['option_id'])    ? (int) $attribute['option_id']    : 0;
                if ($attribute_id && $option_id) {
                    $attributes[] = array(
                        'attribute_id' => $attribute_id,
                        'option_id'    => $option_id,
                    );
                }
            }
        }

        // Recurring schedule, per variant. Absent means "use the product-wide
        // value"; present means this row was edited in its advanced panel. The
        // keys are column names and are checked against the common set before
        // being written, so a value posted for a column the store's gateway
        // does not have cannot slip in.
        $recurring = array();

        if (!empty($row['recurring']) && is_array($row['recurring'])) {

            $recurring_columns = array(
                'recurring_schedule_editable_by_customer',
                'start',
                'number_of_payments',
                'payment_period',
            );

            foreach ($recurring_columns as $recurring_column) {
                if (array_key_exists($recurring_column, $row['recurring']) && is_scalar($row['recurring'][$recurring_column])) {
                    $recurring[$recurring_column] = $row['recurring'][$recurring_column];
                }
            }
        }

        $variants[] = array(
            'name'               => $name,
            'short_description'  => $text($row, 'short_description'),
            'price'              => (isset($row['price']) && is_scalar($row['price'])) ? (string) $row['price'] : '0',
            'inventory'          => empty($row['inventory']) ? '' : '1',
            'inventory_quantity' => $text($row, 'inventory_quantity'),
            'images'             => $images,
            'attributes'         => $attributes,
            'recurring'          => $recurring,

            // Identifiers name one article, so they never come from the shared
            // fields — see the note on the hidden GTIN field in add_product.php.
            'gtin'               => $text($row, 'gtin'),
            'barcode'            => $text($row, 'barcode'),

            // The operator typed this row's price over what the price rules
            // gave it. Such a row keeps the posted price; every other row is
            // priced again on the server — see pg_pb_price_rules_from_post().
            'price_manual'       => !empty($row['price_manual']),
        );
    }

    return $variants;
}


/**
 * The variant price rules posted with a new variant set, checked.
 *
 * NULL when there are none or when they cannot be applied as a whole (see
 * pg_variant_price_rules_normalize()); the rows then keep the prices the
 * browser posted, which is what the screen showed.
 *
 * @return array|NULL canonical rules
 */
function pg_pb_price_rules_from_post()
{
    $json = isset($_POST['variant_price_rules']) ? trim((string) $_POST['variant_price_rules']) : '';

    if ($json === '') {
        return NULL;
    }

    $rules = pg_variant_price_rules_normalize(decode_json($json));

    if (!$rules || !pg_variant_price_rules_owned($rules)) {
        return NULL;
    }

    return $rules;
}


/* ------------------------------------------------------------------ *
 * The rule
 * ------------------------------------------------------------------ */

/**
 * Which shape does this submission produce?
 *
 * More than one combination means the operator is describing one sellable
 * thing that comes in several forms — that needs a group to hold them together
 * and to be what the catalog links to. One combination, or none, is just a
 * product; wrapping it in a group of one adds a catalog entry nobody asked for.
 *
 * @param array $variants output of pg_pb_decode_variants()
 * @return string 'group' or 'single'
 */
function pg_pb_mode($variants)
{
    return (count($variants) > 1) ? 'group' : 'single';
}


/* ------------------------------------------------------------------ *
 * Writing
 * ------------------------------------------------------------------ */

/**
 * Create the product group that holds a variant set.
 *
 * display_type is always 'select': that is what makes the catalog render the
 * group as one item with a variant picker instead of a browsable folder.
 *
 * @param array $group keys: name, parent_id, enabled, short_description,
 *                     full_description, details, code, keywords, images,
 *                     address_name, title, meta_description,
 *                     attribute_meta, user (absent: USER_ID, the operator)
 * @return int group id
 */
function pg_pb_create_group($group)
{
    $images = isset($group['images']) ? $group['images'] : array();
    $cover  = $images ? $images[0] : '';

    $name = get_unique_name(array('name' => trim($group['name']), 'type' => 'product_group'));

    // Address name falls back the same way the product one does: explicit,
    // then short description, then name.
    $address_source = trim(isset($group['address_name']) ? $group['address_name'] : '');

    if ($address_source === '') {
        $address_source = trim(isset($group['short_description']) ? $group['short_description'] : '');
    }

    if ($address_source === '') {
        $address_source = $name;
    }

    // The set's form settings live on the group, and the template fields hang
    // off it. Guarded because an install that took the code without running
    // 2026.4 has no such columns.
    $form_columns = array();

    if (pg_pb_form_template_ready() && !empty($group['form'])) {
        $form_columns = array(
            'form'                    => 1,
            'form_name'               => isset($group['form_name']) ? $group['form_name'] : '',
            'form_label_column_width' => isset($group['form_label_column_width']) ? $group['form_label_column_width'] : '',
            'form_quantity_type'      => isset($group['form_quantity_type']) ? $group['form_quantity_type'] : '',
        );
    }

    $group_id = pg_pb_insert_row('product_groups', array_merge($form_columns, array(
        'name'              => $name,
        'enabled'           => empty($group['enabled']) ? '' : '1',
        'parent_id'         => (int) (isset($group['parent_id']) ? $group['parent_id'] : 0),
        'short_description' => trim(isset($group['short_description']) ? $group['short_description'] : ''),
        'full_description'  => prepare_rich_text_editor_content_for_input(isset($group['full_description']) ? $group['full_description'] : ''),
        'details'           => prepare_rich_text_editor_content_for_input(isset($group['details']) ? $group['details'] : ''),
        'code'              => isset($group['code']) ? $group['code'] : '',
        'keywords'          => isset($group['keywords']) ? $group['keywords'] : '',
        'image_name'        => $cover,
        'display_type'      => 'select',
        'address_name'      => prepare_catalog_item_address_name($address_source),
        'title'             => trim(isset($group['title']) ? $group['title'] : ''),
        'meta_description'  => trim(isset($group['meta_description']) ? $group['meta_description'] : ''),
        'attributes'        => '1',
        'user'              => isset($group['user']) ? (int) $group['user'] : (defined('USER_ID') ? USER_ID : 0),
        'timestamp'         => time(),
    )));

    // Extra images beyond the cover.
    foreach (array_slice($images, 1) as $image) {
        pg_pb_insert_row('product_groups_images_xref', array(
            'product_group' => $group_id,
            'file_name'     => $image,
        ));
    }

    // Which attributes this set varies on, their order, and the option that is
    // preselected on the product page.
    if (!empty($group['attribute_meta']) && is_array($group['attribute_meta'])) {
        $sort_order = 0;

        foreach ($group['attribute_meta'] as $meta) {
            $attribute_id = isset($meta['id']) ? (int) $meta['id'] : 0;

            if (!$attribute_id || in_array($attribute_id, pg_product_attribute_several_ids(), true)) {
                continue;
            }

            $sort_order++;

            pg_pb_insert_row('product_groups_attributes_xref', array(
                'product_group_id'  => $group_id,
                'attribute_id'      => $attribute_id,
                'default_option_id' => isset($meta['default_option_id']) ? (int) $meta['default_option_id'] : 0,
                'sort_order'        => $sort_order,
            ));
        }
    }

    return $group_id;
}


/**
 * Create one product row plus its cross-reference rows.
 *
 * @param array $product   column => value, already prepared
 * @param array $relations keys: images, image_alts (file name => alt text), group_ids, zone_ids (every zone when
 *                         the key is absent or null, none for an empty list;
 *                         pg_pb_new_product_zone_ids()), attributes,
 *                         submit_form (the array the form fields are read from,
 *                         $_POST when the key is absent), price_source (the
 *                         label of the first price history row, 'panel' when
 *                         the key is absent; pg_price_history_sources())
 * @return int product id
 */
function pg_pb_create_product($product, $relations = array())
{
    $images       = isset($relations['images'])       ? $relations['images']       : array();
    $group_ids    = isset($relations['group_ids'])    ? $relations['group_ids']    : array();
    $zone_ids     = pg_pb_new_product_zone_ids(isset($relations['zone_ids']) ? $relations['zone_ids'] : null);
    $attributes   = isset($relations['attributes'])   ? $relations['attributes']   : array();
    $submit_form  = isset($relations['submit_form'])  ? $relations['submit_form']  : NULL;
    $price_source = isset($relations['price_source']) ? $relations['price_source'] : 'panel';

    // products.name is the SKU and has to be unique — the matrix can easily
    // produce a collision with an existing product.
    $product['name'] = get_unique_name(array('name' => trim($product['name']), 'type' => 'product'));

    $product['image_name'] = $images ? $images[0] : '';
    $product['timestamp']  = time();

    // The screens run inside a session, so USER_ID is the operator. A caller
    // without one (the API) sets the owner itself and keeps it.
    if (!isset($product['user'])) {
        $product['user'] = defined('USER_ID') ? USER_ID : 0;
    }

    pg_pb_apply_stock_flag($product);

    // A product made without a default quantity (a template catalog, a caller
    // that leaves the key out, an empty box) stores 1, the value the edit
    // screen shows, instead of the column's NULL.
    if (!isset($product['default_quantity']) || !is_numeric($product['default_quantity']) || (int) $product['default_quantity'] < 1) {
        $product['default_quantity'] = 1;
    }

    // The access a new product sells opens when the order is paid, unless its
    // maker says otherwise. The column's 0 is for the products there were
    // before the setting.
    if (!isset($product['access_when_paid']) && pg_schema_has('products', 'access_when_paid')) {
        $product['access_when_paid'] = 1;
    }

    // address_name needs the row's own id to disambiguate, so it is written in
    // a second pass below.
    $address_source = isset($product['address_name']) ? trim($product['address_name']) : '';
    unset($product['address_name']);

    $product = pg_product_day_added_row($product, $product['timestamp']);
    $product_id = pg_pb_insert_row('products', $product);

    if (!empty($product['on_behalf'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');
        pg_products_on_behalf_untax(array($product_id));
    }

    // The first price of the product starts its history, right after the row
    // exists so that a failure further down cannot leave it out. A variant
    // priced by the set's rules is recorded at the price the rules gave it.
    pg_price_history_record($product_id, $price_source);

    if ($address_source === '') {
        $address_source = isset($product['short_description']) ? trim($product['short_description']) : '';
    }

    if ($address_source === '') {
        $address_source = $product['name'];
    }

    pg_pb_update_row(
        'products',
        array('address_name' => prepare_catalog_item_address_name($address_source, $product_id, 'product')),
        'id',
        $product_id);

    pg_pb_save_submit_form_fields($product_id, $submit_form);

    if ($images) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');
        pg_product_images_write($product_id, $images, 'db', array(), $relations['image_alts'] ?? array());
    }

    foreach ($group_ids as $group_id) {
        $group_id = (int) $group_id;
        if ($group_id) {
            pg_pb_insert_row('products_groups_xref', array(
                'product'       => $product_id,
                'product_group' => $group_id,
            ));
        }
    }

    // The search pages' tag clouds, once the groups are written.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
    pg_tag_cloud_follow_products($product_id);

    pg_pb_save_zones($product_id, $zone_ids);

    $sort_order = 0;

    foreach ($attributes as $attribute) {
        $sort_order++;
        pg_pb_insert_row('products_attributes_xref', array(
            'product_id'   => $product_id,
            'attribute_id' => (int) $attribute['attribute_id'],
            'option_id'    => (int) $attribute['option_id'],
            'sort_order'   => $sort_order,
        ));
    }

    return $product_id;
}


/**
 * Save a whole submission: decide the shape, then write it.
 *
 * This is the only entry point the screens use. Returns a summary the caller
 * turns into a notice and a redirect:
 *
 *   array(
 *     'mode'         => 'single' | 'group',
 *     'group_id'     => int (0 in single mode),
 *     'product_ids'  => array of int,
 *     'name'         => string, the thing that was created
 *   )
 *
 * A set opened under the top of the catalogue because its parent is gone or
 * in the Recycle Bin is told by a notice, queued here for the screen the save
 * lands on.
 *
 * @return array
 */
/**
 * Remember the image code block as the site default.
 *
 * The block saved last is what the next new product starts from: the code
 * field on the create screen is filled from config.product_image_code_template,
 * and every save whose block differs from it writes the block back there.
 * The product itself keeps its own copy in products.code, so opening a product
 * later shows that product's block, not whatever the default has become since.
 *
 * Every submitted value counts, whether or not it loops over images: the
 * operator's latest block is the template by definition. Only a request that
 * carries no code field at all leaves the default alone, so a client that never
 * rendered the field cannot blank it.
 *
 * @param string|null $code submitted block, NULL when the field was not posted
 */
function pg_pb_store_image_code_template($code)
{
    if ($code === NULL) {
        return;
    }

    $code = (string) $code;

    // db_value() returns NULL on a site that never stored a block; cast so an
    // empty submission compares equal to it and no needless UPDATE is issued.
    if ((string) db_value("SELECT product_image_code_template FROM config") === $code) {
        return;
    }

    db("UPDATE config SET product_image_code_template = '" . e($code) . "'");
}
/**
 * Give a freshly created product its barcode, if the screen asked for one.
 *
 * Two ways in, and they are not the same request. A code typed into the row is
 * a code the operator already has printed somewhere, so it is written whether
 * or not the automatic switch is on. An empty one is only filled in when that
 * switch says so — a shop that prints its own labels later does not want a
 * generated code sitting in the way.
 *
 * The feature gate is checked here as well as in the screen. The switch is not
 * rendered when barcodes are off, and a control that is not rendered is not a
 * permission check.
 */
function pg_pb_apply_barcode($product_id, $barcode, $auto = NULL)
{
    if (!defined('BARCODE_ENABLED') or !BARCODE_ENABLED) {
        return;
    }

    // The automatic switch is the screen's unless the caller says otherwise.
    if ($auto === NULL) {
        $auto = !empty($_POST['pg_pb_barcode_auto']);
    }

    $barcode = trim((string) $barcode);

    if (($barcode === '') && !$auto) {
        return;
    }

    pg_assign_product_barcode($product_id, $barcode);
}
function pg_pb_save_new_product()
{
    $variants = pg_pb_decode_variants(isset($_POST['variants_json']) ? $_POST['variants_json'] : '');
    $mode     = pg_pb_mode($variants);

    $common = pg_pb_common_from_post();
    $images = pg_pb_selected_images();

    // Once, before either branch — the block is the same for a single product
    // and for a whole variant set.
    pg_pb_store_image_code_template(isset($_POST['code']) ? $_POST['code'] : NULL);

    $catalog_group_ids = array();

    if (!empty($_POST['catalog_group_ids']) && is_array($_POST['catalog_group_ids'])) {
        foreach ($_POST['catalog_group_ids'] as $catalog_group_id) {
            $catalog_group_id = (int) $catalog_group_id;
            if ($catalog_group_id) {
                $catalog_group_ids[] = $catalog_group_id;
            }
        }
    }

    $zone_ids = (!empty($_POST['allowed_zones']) && is_array($_POST['allowed_zones']))
        ? $_POST['allowed_zones']
        : array();

    // The shipping panel is not drawn while Shipping is off, so nobody was
    // asked: the product takes what a new one starts with, and every zone.
    if (!defined('ECOMMERCE_SHIPPING') || !ECOMMERCE_SHIPPING) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');
        $common['shippable'] = pg_new_product_unasked_shippable($common) ? '1' : '';
        $zone_ids = pg_pb_new_product_zone_ids();
    }

    $product_name       = isset($_POST['name']) ? trim($_POST['name']) : '';
    $short_description  = isset($_POST['short_description']) ? trim($_POST['short_description']) : '';
    $full_description   = isset($_POST['full_description']) ? $_POST['full_description'] : '';
    $details            = isset($_POST['details']) ? $_POST['details'] : '';

    // The texts that came from an accepted "Write with AI" draft and were not
    // edited by hand since, as the screen posted them; NULL while the column
    // is missing or when the form sent no list. Each product written below is
    // marked on the texts it got: all of them, except the short description
    // of a matrix row, which keeps its mark only while it holds the typed one
    // (pg_ai_fields_for_variant()).
    $ai_posted = pg_ai_fields_ready('product')
        ? pg_ai_fields_posted(isset($_POST['ai_fields']) ? $_POST['ai_fields'] : NULL)
        : NULL;

    /* ---------------------------------------------------------- group mode */

    if ($mode === 'group') {

        $attribute_meta = array();

        if (!empty($_POST['attributes_meta_json'])) {
            $decoded = decode_json($_POST['attributes_meta_json']);
            if (is_array($decoded)) {
                $attribute_meta = $decoded;
            }
        }

        // The rows' typed prices in minor units; the set's rules price every
        // row not typed over on the server: the browser's figures are a
        // preview of that computation.
        foreach ($variants as $index => $variant) {
            $variants[$index]['price'] = pg_pb_price_to_cents($variant['price']);
        }

        $created = pg_catalog_variant_set_create(array(
            'name'              => $product_name,
            'short_description' => $short_description,
            'full_description'  => $full_description,
            'details'           => $details,
            'parent_id'         => isset($_POST['parent_group_id']) ? (int) $_POST['parent_group_id'] : 0,
            'enabled'           => !empty($_POST['enabled']),
            'code'              => isset($_POST['code']) ? $_POST['code'] : '',
            'keywords'          => isset($_POST['keywords']) ? $_POST['keywords'] : '',
            'images'            => $images,
            'image_alts'        => pg_pb_picture_alts_posted($_POST),
            'address_name'      => isset($_POST['address_name']) ? $_POST['address_name'] : '',
            'title'             => isset($_POST['title']) ? $_POST['title'] : '',
            'meta_description'  => isset($_POST['meta_description']) ? $_POST['meta_description'] : '',
            'attribute_meta'    => $attribute_meta,

            // The form belongs to the set, not to any one variant: the fields
            // are drawn once against this group and copied down.
            'form'                    => !empty($_POST['product_form']),
            'form_name'               => isset($_POST['form_name']) ? $_POST['form_name'] : '',
            'form_label_column_width' => isset($_POST['form_label_column_width']) ? $_POST['form_label_column_width'] : '',
            'form_quantity_type'      => isset($_POST['form_quantity_type']) ? $_POST['form_quantity_type'] : '',

            'common'      => $common,
            'zone_ids'    => $zone_ids,
            'price_base'  => pg_pb_price_to_cents(isset($_POST['price']) ? $_POST['price'] : 0),
            'price_rules' => pg_pb_price_rules_from_post(),
            'variants'    => $variants,
        ), NULL, array('ai_fields' => $ai_posted));

        if ($created['errors']) {
            output_error(h($created['errors'][0]['message']) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        pg_audit_record('create', 'product_groups', (int) $created['group_id']);

        // What the products are, not what they are chosen by: every variant
        // gets the same ticks.
        $several_note = '';

        foreach ($created['product_ids'] as $created_id) {
            $several_note = pg_product_options_screen_write($created_id, NULL, $_POST);
        }

        if ($created['parent_note'] !== '') {
            $landing = new liveform(!empty($_POST['product_form']) ? 'view_fields' : 'edit_product_group');
            $landing->add_notice(h($created['parent_note']));
        }

        return array(
            'mode'        => 'group',
            'group_id'    => $created['group_id'],
            'product_ids' => $created['product_ids'],
            'name'        => $created['name'],
            'form'        => !empty($_POST['product_form']),
            'several_note' => $several_note,
        );
    }

    /* --------------------------------------------------------- single mode */

    // A single-combination matrix still carries its attribute pair and may
    // carry an overridden SKU or price; an empty matrix means the operator
    // never opened the variant step.
    $single = $variants ? $variants[0] : NULL;

    $product = $common;

    $product['name']               = ($single && $single['name'] !== '') ? $single['name'] : $product_name;
    $product['short_description']  = ($single && $single['short_description'] !== '') ? $single['short_description'] : $short_description;
    $product['price']              = pg_pb_price_to_cents($single ? $single['price'] : (isset($_POST['price']) ? $_POST['price'] : 0));
    $product['full_description']   = prepare_rich_text_editor_content_for_input($full_description);
    $product['details']            = prepare_rich_text_editor_content_for_input($details);
    $product['title']              = isset($_POST['title']) ? trim($_POST['title']) : '';
    $product['meta_description']   = isset($_POST['meta_description']) ? trim($_POST['meta_description']) : '';
    $product['inventory']          = empty($_POST['inventory']) ? '' : '1';
    $product['inventory_quantity'] = pg_pb_posted_stock_quantity();
    $product['address_name']       = isset($_POST['address_name']) ? $_POST['address_name'] : '';

    // The "was" price names one article, like the GTIN, so only a single
    // product takes it from the screen; the field is hidden while a set is
    // being built, and each variant gets its own on its edit screen.
    if (pg_compare_at_price_ready()) {
        $product['compare_at_price'] = pg_pb_compare_at_price_posted();
    }

    // The content is one article's as well.
    if (pg_product_content_ready()) {
        $product = (pg_content_columns($_POST) ?: array()) + $product;
    }

    if ($ai_posted !== NULL) {
        $product['ai_fields'] = pg_ai_fields_after_save(
            'product',
            pg_ai_fields_for_variant($ai_posted, $short_description, $product['short_description']),
            NULL,
            pg_ai_fields_values('product', $product));
    }

    $single_images = ($single && $single['images']) ? $single['images'] : $images;

    $product_id = pg_pb_create_product($product, array(
        'images'     => $single_images,
        'image_alts' => pg_pb_picture_alts_posted($_POST),
        'group_ids'  => $catalog_group_ids,
        'zone_ids'   => $zone_ids,
        'attributes' => $single ? $single['attributes'] : array(),
    ));

    $several_note = pg_product_options_screen_write($product_id, NULL, $_POST);

    pg_pb_apply_barcode($product_id, isset($_POST['pg_pb_barcode']) ? $_POST['pg_pb_barcode'] : '');

    return array(
        'mode'        => 'single',
        'group_id'    => 0,
        'product_ids' => array($product_id),
        'name'        => $product['name'],
        'form'        => !empty($_POST['product_form']),
        'several_note' => $several_note,
    );
}


/* ------------------------------------------------------------------ *
 * Product form template  (schema: upgrade_to_2026_4)
 * ------------------------------------------------------------------ */

/**
 * Is the 2026.4 schema present?
 *
 * The v2 screens ship ahead of the database on installs that take the code but
 * postpone the upgrade. Everything to do with form templates is gated on this
 * so those installs keep working with the feature simply absent, rather than
 * erroring on a missing column.
 *
 * @return bool
 */
function pg_pb_form_template_ready()
{
    static $ready = NULL;

    if ($ready !== NULL) {
        return $ready;
    }

    $ready = pg_schema_has('form_fields', 'product_group_id');

    return $ready;
}


/**
 * The template fields of a variant set, in display order.
 *
 * @param int $group_id
 * @return array
 */
function pg_pb_template_fields($group_id)
{
    if (!pg_pb_form_template_ready()) {
        return array();
    }

    $group_id = (int) $group_id;

    return db_items(
        "SELECT *
        FROM form_fields
        WHERE
            (form_type = 'product_group')
            AND (product_group_id = '$group_id')
        ORDER BY sort_order, id");
}


/**
 * Copy one row, minus the columns that identify it.
 *
 * SELECT * plus an unset list rather than a written-out column list: form_fields
 * has picked up columns over the years (rss_field, quiz_question, contact_field,
 * upload_folder_id …) and a hand-maintained list here would quietly stop copying
 * whichever one gets added next.
 *
 * @param array $row
 * @param array $overrides column => value applied after the identity columns are dropped
 * @param array $drop      extra columns to leave out
 * @return array
 */
function pg_pb_copy_row($row, $overrides = array(), $drop = array())
{
    unset($row['id']);

    foreach ($drop as $column) {
        unset($row[$column]);
    }

    foreach ($overrides as $column => $value) {
        $row[$column] = $value;
    }

    return $row;
}


/**
 * Write the group's form template onto every product in the set.
 *
 * Rules, and they are stated in the UI in these words:
 *
 *   Fields that came from the template are rewritten.
 *   Fields added to a variant by hand are kept.
 *
 * The second half is what template_field_id buys: a copy carries the id of the
 * template row it came from, so "delete what I generated last time" is a
 * WHERE clause rather than a guess. Detecting *edits* to a copy was considered
 * and dropped — it needs a hook in edit_field.php and a field-by-field compare
 * to answer a question the sentence above already answers.
 *
 * Runs after every field change rather than behind an "apply" button: a
 * template the operator drew but never applied leaves a set whose products have
 * no form, and nothing on screen says so.
 *
 * @param int $group_id
 * @return array counts: products, fields
 */
function pg_pb_apply_form_template($group_id)
{
    $result = array('products' => 0, 'fields' => 0);

    if (!pg_pb_form_template_ready()) {
        return $result;
    }

    $group_id = (int) $group_id;

    $group = db_items(
        "SELECT id, form, form_name, form_label_column_width, form_quantity_type
        FROM product_groups
        WHERE id = '$group_id'
        LIMIT 1");

    $group = $group ? $group[0] : NULL;

    if (!$group) {
        return $result;
    }

    $template_fields = pg_pb_template_fields($group_id);
    $products        = pg_pb_group_products($group_id);

    foreach ($products as $product) {

        $product_id = (int) $product['id'];

        // Clear the previous generation. Children go first: once the field row
        // is gone there is nothing left to find its options by, and they would
        // sit in the table forever.
        $previous = db_items(
            "SELECT id
            FROM form_fields
            WHERE
                (form_type = 'product')
                AND (product_id = '$product_id')
                AND (template_field_id != '0')");

        foreach ($previous as $previous_field) {
            db("DELETE FROM target_options WHERE trigger_form_field_id = '" . (int) $previous_field['id'] . "'");
            db("DELETE FROM form_field_options WHERE form_field_id = '" . (int) $previous_field['id'] . "'");
            db("DELETE FROM form_fields WHERE id = '" . (int) $previous_field['id'] . "'");
        }

        // Three passes, because the rows point at each other by id and every id
        // changes in the copy. Doing it in one pass leaves the copy's triggers
        // pointing at the template's field and option rows — a variant's form
        // reacting to a field that is not on it.
        $field_map = array();

        /* pass 1 — fields */
        foreach ($template_fields as $template_field) {

            $copy = pg_pb_copy_row(
                $template_field,
                array(
                    'form_type'         => 'product',
                    'product_id'        => $product_id,
                    'product_group_id'  => $group_id,
                    'template_field_id' => (int) $template_field['id'],
                    'user'              => defined('USER_ID') ? USER_ID : 0,
                    'timestamp'         => time(),
                ));

            $field_map[(int) $template_field['id']] = pg_pb_insert_row('form_fields', $copy);

            $result['fields']++;
        }

        /* passes 2 and 3 — options, then the triggers through the option map */
        pg_cf_copy_field_choices(array_keys($field_map), $field_map, array(
            'product_id'       => $product_id,
            'product_group_id' => 0,
        ));

        // The four settings that live next to the fields. A product with rows
        // but form = 0 renders nothing, which reads as "the template did not
        // apply".
        pg_pb_update_row('products', array(
            'form'                    => $group['form'] ? '1' : '',
            'form_name'               => $group['form_name'],
            'form_label_column_width' => $group['form_label_column_width'],
            'form_quantity_type'      => $group['form_quantity_type'],
        ), 'id', $product_id);

        $result['products']++;
    }

    return $result;
}


/**
 * Remove a set's template and everything generated from it.
 *
 * Used when the operator turns the form off for a set. Fields they added to a
 * single variant by hand survive, same rule as applying.
 *
 * @param int $group_id
 * @return void
 */
function pg_pb_clear_form_template($group_id)
{
    if (!pg_pb_form_template_ready()) {
        return;
    }

    $group_id = (int) $group_id;

    $rows = db_items(
        "SELECT id
        FROM form_fields
        WHERE
            (product_group_id = '$group_id')
            AND ((form_type = 'product_group') OR (template_field_id != '0'))");

    foreach ($rows as $row) {
        db("DELETE FROM target_options WHERE trigger_form_field_id = '" . (int) $row['id'] . "'");
        db("DELETE FROM form_field_options WHERE form_field_id = '" . (int) $row['id'] . "'");
        db("DELETE FROM form_fields WHERE id = '" . (int) $row['id'] . "'");
    }

    foreach (pg_pb_group_products($group_id) as $product) {
        pg_pb_update_row('products', array('form' => ''), 'id', (int) $product['id']);
    }

    pg_pb_update_row('product_groups', array('form' => 0), 'id', $group_id);
}


/* ------------------------------------------------------------------ *
 * Google product taxonomy
 *
 * The feed writes products.google_product_category into
 * <g:google_product_category> verbatim (functions.php). Google accepts either
 * the numeric id or the full path there, and the id is what gets stored: it is
 * language-independent, so a Turkish feed is not broken by an English path, and
 * it survives Google renaming a category.
 *
 * The taxonomy is ~5,595 categories. Rendering it as <option> elements is about
 * 785 KB of markup and 5,595 DOM nodes for a field that shows a handful of
 * matches. So the list never reaches the browser: the field is a combobox that
 * searches the server (data-pg-source) and the search happens here.
 *
 * The files are shipped with the software and edited by hand — Google last
 * revised the taxonomy in 2021, so there is nothing to keep in sync and no
 * reason to depend on an outbound connection that half of the hosts this runs
 * on cannot make.
 *
 *   assets/google_taxonomy/google_taxonomy_tr.json
 *   assets/google_taxonomy/google_taxonomy_en.json
 *
 * Shape: a flat object of id => full path.
 *
 *   { "371": "Home & Garden > Kitchen & Dining > ...", ... }
 * ------------------------------------------------------------------ */

/**
 * Which taxonomy file to use.
 *
 * Google publishes one list per language and the feed has to carry the category
 * in the feed's own language. Defaults to the software language, so a Turkish
 * install picks up the Turkish list without configuring anything.
 *
 * @return string 'tr', 'en', ...
 */
function pg_pb_google_taxonomy_locale()
{
    if (defined('ECOMMERCE_GOOGLE_TAXONOMY_LOCALE') && ECOMMERCE_GOOGLE_TAXONOMY_LOCALE != '') {
        return ECOMMERCE_GOOGLE_TAXONOMY_LOCALE;
    }

    $language = lang(array('info' => TRUE));

    return ($language === 'tr') ? 'tr' : 'en';
}


/**
 * Full path of the taxonomy file for the active language, or '' when it is not
 * installed.
 *
 * The language is used as part of a file name, so it is constrained to letters.
 * Without that, a config value of "../../data/config" would read whatever the
 * web server can read.
 *
 * @return string
 */
function pg_pb_google_taxonomy_file()
{
    $locale = pg_pb_google_taxonomy_locale();

    if (!preg_match('/^[A-Za-z]{2,8}$/', $locale)) {
        return '';
    }

    $path = dirname(__FILE__) . '/assets/google_taxonomy/google_taxonomy_' . $locale . '.json';

    return is_readable($path) ? $path : '';
}


/**
 * The whole map, id => path.
 *
 * Decoded once per request. A single search decodes it anyway, and the edit
 * screen looks up a stored id right after rendering the field, so caching turns
 * two decodes into one.
 *
 * @return array
 */
function pg_pb_google_taxonomy_map()
{
    static $cache = NULL;

    if ($cache !== NULL) {
        return $cache;
    }

    $cache = array();

    $path = pg_pb_google_taxonomy_file();

    if ($path === '') {
        return $cache;
    }

    $decoded = decode_json((string) @file_get_contents($path));

    // A malformed file is treated as no file at all: the field falls back to
    // free text rather than the screen erroring on something the operator can
    // only fix by editing JSON.
    if (is_array($decoded)) {
        $cache = $decoded;
    }

    return $cache;
}


/**
 * Search the taxonomy.
 *
 * Leaf matches come first: somebody typing "coffee" wants
 * "... > Coffee Makers & Espresso Machines", not every category whose ancestor
 * mentions coffee.
 *
 * Text is matched against the path only: including the id would make a query
 * like "12" match a hundred unrelated categories by their number. A query that
 * is a whole id, or a line of Google's own list ("371 - Home & Garden > ..."),
 * answers that one category, so a number copied from Google can be checked.
 *
 * @param string     $query
 * @param int        $limit
 * @param array|null $map   id => path to search instead of the installed list
 * @return array list of array('id' => string, 'path' => string)
 */
function pg_pb_google_taxonomy_search($query, $limit = 30, $map = NULL)
{
    // Google writes every step as " > "; a path typed or pasted with other
    // spacing reads the same.
    $query = preg_replace('/\s*>\s*/u', ' > ', trim((string) $query));
    $query = trim(preg_replace('/\s+/u', ' ', (string) $query));

    // Folded on both sides so 'interkom' finds 'İnterkomlar', 'ışık' finds
    // 'Işık' and 'bahce' finds 'Bahçe', as a utf8mb4_unicode_ci LIKE would.
    // The installed list's folded paths are kept for the rest of the request.
    static $installed_folded = NULL;

    if ($map === NULL) {
        $map = pg_pb_google_taxonomy_map();

        if ($installed_folded === NULL) {
            $installed_folded = array();

            foreach ($map as $id => $path) {
                $installed_folded[$id] = fold_keyword_for_matching($path);
            }
        }

        $folded_paths = $installed_folded;
    } else {
        $folded_paths = array();

        foreach ($map as $id => $path) {
            $folded_paths[$id] = fold_keyword_for_matching($path);
        }
    }

    if (preg_match('/^([0-9]+)(?:\s*-\s+.*)?$/u', $query, $id_match)) {
        $id = ltrim($id_match[1], '0');

        return isset($map[$id]) ? array(array('id' => (string) $id, 'path' => (string) $map[$id])) : array();
    }

    if (mb_strlen($query) < 2) {
        return array();
    }

    $query = fold_keyword_for_matching($query);

    $leaf_matches = array();
    $path_matches = array();

    foreach ($map as $id => $path) {

        $folded = $folded_paths[$id];

        if (mb_strpos($folded, $query) === FALSE) {
            continue;
        }

        $segments = explode('>', $folded);
        $leaf     = trim(end($segments));

        $entry = array('id' => (string) $id, 'path' => (string) $path);

        if (mb_strpos($leaf, $query) !== FALSE) {
            $leaf_matches[] = $entry;

            // A full list of leaf matches cannot be improved on. Stopping on
            // any count of matches instead let the children of one top
            // category fill the scan before a leaf further down was reached.
            if (count($leaf_matches) >= $limit) {
                break;
            }
        } elseif (count($path_matches) < $limit) {
            $path_matches[] = $entry;
        }
    }

    return array_slice(array_merge($leaf_matches, $path_matches), 0, $limit);
}


/**
 * The readable path for a stored category value.
 *
 * The column holds an id for anything picked from the list, and free text for
 * anything typed by hand or entered before this screen existed. The feed
 * accepts both, so neither is corrected — this only decides what to show.
 *
 * @param string $value
 * @return string
 */
function pg_pb_google_taxonomy_lookup($value)
{
    $value = trim($value);

    // Anything that is not a bare number is already a path, or something the
    // operator typed on purpose. Nothing to look up.
    if ($value === '' || !preg_match('/^[0-9]+$/', $value)) {
        return $value;
    }

    $map = pg_pb_google_taxonomy_map();

    return isset($map[$value]) ? (string) $map[$value] : $value;
}


/**
 * What is installed for the active language.
 *
 * @return array installed (bool), count (int), locale
 */
function pg_pb_google_taxonomy_status()
{
    $map = pg_pb_google_taxonomy_map();

    return array(
        'installed' => (count($map) > 0),
        'count'     => count($map),
        'locale'    => pg_pb_google_taxonomy_locale(),
    );
}


/* ------------------------------------------------------------------ *
 * Deleting
 * ------------------------------------------------------------------ */

/**
 * Delete one product and everything that references it.
 *
 * The statement list mirrors the delete branch of edit_products.php. That
 * screen is production and stays the reference: if a table is added to its
 * cleanup, it has to be added here too. Duplicating it is the lesser evil —
 * the alternative is posting to a bulk screen from a JSON action and hoping the
 * redirect lands somewhere useful.
 *
 * Order history is unaffected: order_items keeps its own product_name and price
 * snapshot, so a deleted product does not blank out past orders.
 *
 * A product in a bundle is refused: the bundle would be left selling
 * something that is gone. Take it out of the bundle first.
 *
 * @param int $product_id
 * @return bool false when nothing was deleted
 */
function pg_pb_delete_product($product_id)
{
    $product_id = (int) $product_id;

    if (!$product_id || pg_bundle_is_component($product_id)) {
        return false;
    }

    // The name, before the row that carries it is gone: an integration that
    // keeps its own copy of the catalogue is told what disappeared, and an id
    // alone is not enough to find it in somebody else's system.
    $pg_deleted_name = (string) db_value("SELECT name FROM products WHERE id = '$product_id'");

    $audit_before = pg_audit_fetch('products', $product_id);

    db("DELETE FROM products WHERE id = '$product_id'");

    pg_audit_record('delete', 'products', $product_id, $audit_before);

    // Its "out of stock" bell rows and their read marks.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('product_id', $product_id);

    // Queued here rather than at the screens that call this, because every one
    // of them - the product list, the builder, the bulk action - ends up on
    // this line.
    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

    pg_announce('product.deleted', array(
        'id'   => $product_id,
        'name' => $pg_deleted_name
    ), array('listeners' => false));

    // Stored SEO structure findings. Guarded on the table existing, because
    // a product can be deleted on an installation that has not run the
    // upgrade that creates it.
    if (pg_schema_has('seo_issue')) {
        db("DELETE FROM seo_issue WHERE (entity_type = 'product') AND (entity_id = '$product_id')");
    }

    if (pg_schema_has('seo_link')) {
        db("DELETE FROM seo_link WHERE (from_type = 'product') AND (from_id = '$product_id')");
        db("DELETE FROM seo_link WHERE (to_type = 'product') AND (to_id = '$product_id')");
    }

    db("DELETE FROM products_groups_xref WHERE product = '$product_id'");
    db("DELETE FROM products_zones_xref WHERE product_id = '$product_id'");
    db("DELETE FROM products_images_xref WHERE product = '$product_id'");
    db("DELETE FROM products_attributes_xref WHERE product_id = '$product_id'");
    db("DELETE FROM product_submit_form_fields WHERE product_id = '$product_id'");
    db("DELETE FROM offer_rules_products_xref WHERE product_id = '$product_id'");
    pg_market_prices_delete_product($product_id);

    // Barcodes are unique across the table, so a row left behind would keep a
    // deleted product's barcode from ever being assigned again.
    db("DELETE FROM product_barcodes WHERE product_id = '$product_id'");

    // The product's shelf addresses (pick and pack), at every stock location.
    // Guarded: a product can be deleted before the upgrade that adds the table.
    if (pg_schema_has('product_bins')) {
        db("DELETE FROM product_bins WHERE product_id = '$product_id'");
    }

    // Its units by stock location: a product given this id again would find
    // the rows there, skip its seed from its own total and hold these units.
    if (pg_schema_has('product_stock')) {
        db("DELETE FROM product_stock WHERE product_id = '$product_id'");
    }

    // MySQL 5.7 may give the id to a new product after a restart, which must
    // not inherit this one's prices, its place in visitors' favourites, nor
    // the requests to be told when it is back in stock.
    pg_price_history_forget($product_id);
    pg_wishlist_forget_product($product_id);
    pg_stock_notify_forget_product($product_id);
    pg_stock_hold_forget_product($product_id);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    pg_event_ticket_kinds_forget_product($product_id);

    // The "!= 0" guard is inherited from edit_products.php: product_id 0 means
    // "belongs to a page", and dropping that guard deletes every page form.
    db("DELETE FROM form_fields WHERE (product_id = '$product_id') AND (product_id != '0')");
    db("DELETE FROM form_field_options WHERE (product_id = '$product_id') AND (product_id != '0')");
    db("DELETE FROM target_options WHERE (product_id = '$product_id') AND (product_id != '0')");

    db("DELETE FROM tag_cloud_keywords WHERE (item_id = '$product_id') AND (item_type = 'product')");
    db("DELETE FROM tag_cloud_keywords_xref WHERE (item_id = '$product_id') AND (item_type = 'product')");

    db("DELETE FROM short_links WHERE (destination_type = 'product') AND (product_id = '$product_id')");

    if (pg_bundles_ready()) {
        db("DELETE FROM product_bundle_items WHERE bundle_id = '$product_id'");
    }

    return true;
}


/**
 * Delete a variant set: the group and, by default, the products in it.
 *
 * Products are deleted along with the set because a variant only exists as one
 * form of that set. Keeping them would leave rows that show up in the product
 * list, belong to no catalog group, and cannot be reached from the storefront —
 * rubbish the operator has to find and clear by hand later.
 *
 * The group half mirrors the delete branch of edit_product_group.php, including
 * the search-results tag cloud rebuild: the keywords for a search page are
 * derived from the groups under it, so they have to be dropped before the group
 * disappears and rebuilt afterwards.
 *
 * @param int  $group_id
 * @param bool $delete_products
 * @return array counts: group (0/1), products and kept (bundle components
 *               left in the shop, and product_ids, the products deleted
 */
function pg_pb_delete_variant_set($group_id, $delete_products = TRUE)
{
    $group_id = (int) $group_id;

    $result = array('group' => 0, 'products' => 0, 'kept' => 0, 'product_ids' => array());

    if (!$group_id) {
        return $result;
    }

    $group = db_items("SELECT id, name, parent_id FROM product_groups WHERE id = '$group_id' LIMIT 1");
    $group = $group ? $group[0] : NULL;

    if (!$group) {
        return $result;
    }

    // Same refusal edit_product_group.php makes: the root group is the catalog
    // itself, and deleting it takes every group with it.
    if ((int) $group['parent_id'] === 0) {
        return $result;
    }

    if ($delete_products) {
        foreach (pg_pb_group_products($group_id) as $product) {
            // A bundle component stays in the shop (pg_pb_delete_product()
            // refuses it); it is counted so the screen says why.
            if (pg_bundle_is_component($product['id'])) {
                $result['kept']++;
                continue;
            }

            if (pg_pb_delete_product($product['id'])) {
                $result['products']++;
                $result['product_ids'][] = (int) $product['id'];
            }
        }
    }

    // Search results pages whose tag cloud covers this group.
    $affected_pages = array();

    $search_results_pages = db_items(
        "SELECT page_id, product_group_id
        FROM search_results_pages
        WHERE search_catalog_items = '1'");

    foreach ($search_results_pages as $search_results_page) {

        $tree = get_product_groups_in_product_group_tree($search_results_page['product_group_id']);

        foreach ($tree as $tree_group) {
            if ((int) $tree_group['id'] === $group_id) {
                $affected_pages[] = $search_results_page;
                break;
            }
        }
    }

    foreach ($affected_pages as $affected_page) {
        delete_tag_cloud_keywords_for_search_results_page($affected_page['page_id']);
    }

    $audit_before = pg_audit_fetch('product_groups', $group_id);
    db("DELETE FROM product_groups WHERE id = '$group_id'");
    pg_audit_record('delete', 'product_groups', $group_id, $audit_before);

    // Stored SEO structure findings, guarded the same way as the product
    // path above.
    if (pg_schema_has('seo_issue')) {
        db("DELETE FROM seo_issue WHERE (entity_type = 'product_group') AND (entity_id = '$group_id')");
    }

    if (pg_schema_has('seo_link')) {
        db("DELETE FROM seo_link WHERE (from_type = 'product_group') AND (from_id = '$group_id')");
        db("DELETE FROM seo_link WHERE (to_type = 'product_group') AND (to_id = '$group_id')");
    }

    db("DELETE FROM products_groups_xref WHERE product_group = '$group_id'");
    db("DELETE FROM product_groups_images_xref WHERE product_group = '$group_id'");
    db("DELETE FROM product_groups_attributes_xref WHERE product_group_id = '$group_id'");
    db("DELETE FROM short_links WHERE (destination_type = 'product_group') AND (product_group_id = '$group_id')");

    foreach ($affected_pages as $affected_page) {
        update_tag_cloud_keywords_for_search_results_page_product_group(
            $affected_page['page_id'],
            $affected_page['product_group_id']);
    }

    $result['group'] = 1;
    $result['name']  = $group['name'];

    return $result;
}


/**
 * Move a variant set to the Recycle Bin: the group and the products in it.
 *
 * The bin's version of pg_pb_delete_variant_set(), and it takes the products
 * for the same reason that one deletes them: a variant only exists as one form
 * of its set. Each product is binned with the set's id as the place it came
 * from, which is how restoring the set in the Catalog Manager knows to bring
 * them back with it. Each one can still be restored on its own.
 *
 * @param int $group_id
 * @param int $user_id
 * @return array counts: group (0/1), products and kept (bundle components
 *               left in the shop), product_ids (the products binned) and
 *               the set's name
 */
function pg_pb_bin_variant_set($group_id, $user_id)
{
    $group_id = (int) $group_id;

    $result = array('group' => 0, 'products' => 0, 'kept' => 0, 'product_ids' => array());

    // Read before the group is flagged: the products are found through it,
    // and the root refusal is the group helper's.
    $products = pg_pb_group_products($group_id);

    $group_before = pg_audit_fetch('product_groups', $group_id);
    $name = pg_catalog_bin_group($group_id, $user_id);

    if ($name === false) {
        return $result;
    }

    pg_audit_record('recycle', 'product_groups', $group_id, $group_before);

    foreach ($products as $product) {
        // A bundle component stays in the shop (pg_catalog_bin_product()
        // refuses it); it is counted so the screen says why.
        if (pg_bundle_is_component($product['id'])) {
            $result['kept']++;
            continue;
        }

        $audit_before = pg_audit_fetch('products', $product['id']);

        if (pg_catalog_bin_product($product['id'], $user_id, $group_id) !== false) {
            pg_audit_record('recycle', 'products', (int) $product['id'], $audit_before);

            $result['products']++;
            $result['product_ids'][] = (int) $product['id'];
        }
    }

    $result['group'] = 1;
    $result['name']  = $name;

    return $result;
}


/* ------------------------------------------------------------------ *
 * Shared markup
 * ------------------------------------------------------------------ */

/**
 * Empty state for "there is nothing to pick yet".
 *
 * An empty area with no explanation reads as a bug. Say what is missing and
 * link to where it is created.
 *
 * @param string $icon    Bootstrap Icons class
 * @param string $title
 * @param string $message
 * @param string $action_url
 * @param string $action_label
 * @return string
 */
/**
 * Whether a rich text field's HTML holds anything a visitor would see: text
 * other than spaces, or a picture, table, video or embed. A field holding
 * only "<p>&nbsp;</p>" is empty. Pure.
 *
 * @param string $html the field's HTML
 * @return bool
 */
function pg_pb_rich_text_filled($html)
{
    $html = (string) $html;

    if (preg_match('/<(img|table|iframe|video|audio|object|embed|hr)\b/i', $html)) {
        return true;
    }

    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[\s\x{00A0}]+/u', '', $text);

    return $text !== '' && $text !== null;
}

function pg_pb_render_empty_state($icon, $title, $message, $action_url = '', $action_label = '')
{
    $output_action = '';

    if ($action_url !== '' && $action_label !== '') {
        $output_action =
            '<a href="' . h($action_url) . '" class="btn btn-sm btn-outline theme-primary mt-3">
                <i class="bi bi-plus-circle me-3"></i>' . h($action_label) . '</a>';
    }

    return
        '<div class="text-center fg-secondary border border-2 border-dashed rounded-4 py-7 px-5">
            <i class="bi ' . h($icon) . ' d-block mb-3" style="font-size:1.75rem;opacity:.5;"></i>
            <div class="fw-semibold fg-body">' . h($title) . '</div>
            <div class="small">' . h($message) . '</div>
            ' . $output_action . '
        </div>';
}



/**
 * Two wireframes of the product being typed, plus what is still missing.
 *
 * Deliberately not a rendering of the real catalog template. The store's own
 * card is a designer artefact that varies per site, and a preview that claims
 * to be exact is worse than one that admits it is a sketch: the operator starts
 * treating small differences as bugs. Grey bars say "this is where the short
 * description goes" without promising a font.
 *
 * What it is for is the part that is exact — whether a cover image was picked,
 * whether the short description is empty, what price a visitor will see. Those
 * come from the fields as they are typed.
 *
 * The detail wireframe stays symbolic on purpose; the layout of that page is
 * not decided yet, so anything more specific would have to be redrawn.
 */
function pg_pb_render_preview($show_summary = TRUE)
{
    $bar = '<div class="pg-pb-wf-bar"></div>';

    return
        '<div class="card mb-5" id="pg_pb_preview">
            <div class="card-body p-3">

                <div class="d-flex align-items-center gap-3 mb-1">
                    <i class="bi bi-eye fg-primary"></i>
                    <span class="small fw-semibold">' . lang('Preview') . '</span>
                </div>

                <!--
                    What the save button is about to do. Only while creating: on
                    the edit screen the product already exists and whether a
                    group is created is not a question any more, so the line
                    would be describing a decision nobody is making.
                -->
                <!--
                    (create only) What the save button is about to do. It used to be an alert
                    box wrapped around the button itself, which made the loudest
                    thing on the screen a sentence the operator had already read.
                    Here it introduces the sketches below it, which is what it
                    actually describes.
                -->
' . ($show_summary
                    ? '<div id="pg_pb_summary" class="d-flex align-items-start gap-3 small fg-secondary border-bottom pb-3 mb-5">
                        <i id="pg_pb_summary_icon" class="bi bi-box mt-1"></i>
                        <span id="pg_pb_summary_text">' . lang('A single product will be created. No catalog group is added.') . '</span>
                    </div>'
                    : '') . '

                <!-- catalog card -->
                <div class="pg-pb-wf mb-3">
                    <div class="pg-pb-wf-caption">' . lang('In the catalog') . '</div>
                    <div class="pg-pb-wf-box pg-pb-wf-card">
                        <div class="pg-pb-wf-image" id="pg_pb_wf_image">
                            <i class="bi bi-image"></i>
                        </div>
                        <div class="pg-pb-wf-line fw-semibold" id="pg_pb_wf_short">' . $bar . '</div>
                        <div class="pg-pb-wf-line fg-secondary" id="pg_pb_wf_name">' . $bar . '</div>
                        <div class="pg-pb-wf-line" id="pg_pb_wf_price">' . $bar . '</div>
                    </div>
                </div>

                <!-- detail page, symbolic -->
                <div class="pg-pb-wf mb-3">
                    <div class="pg-pb-wf-caption">' . lang('On the product page') . '</div>
                    <div class="pg-pb-wf-box">
                        <div class="d-flex gap-3">
                            <div class="pg-pb-wf-image pg-pb-wf-image-sm flex-shrink-0" id="pg_pb_wf_image2">
                                <i class="bi bi-image"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="pg-pb-wf-line fw-semibold" id="pg_pb_wf_short2">' . $bar . '</div>
                                <div class="pg-pb-wf-line fg-secondary" id="pg_pb_wf_name2">' . $bar . '</div>
                                <div class="pg-pb-wf-line" id="pg_pb_wf_price2">' . $bar . '</div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-1 mt-3" id="pg_pb_wf_options"></div>
                        <div class="pg-pb-wf-block mt-3">
                            <div class="pg-pb-wf-blocklabel">' . lang('Details') . '</div>
                            <div id="pg_pb_wf_details">' . $bar . $bar . $bar . '</div>
                        </div>
                    </div>
                </div>

                <!--
                    Search result. The browser title and the browser description
                    are the two fields on this screen whose whole purpose is to
                    be read somewhere the operator never looks, so showing them
                    in the shape they will appear in is most of the point.

                    Clamped to two lines like a real result: a description that
                    runs to four lines here is one that will be cut off there,
                    and seeing where the cut falls is worth more than a
                    character count on its own.
                -->
                <div class="pg-pb-wf mb-3">
                    <div class="pg-pb-wf-caption">' . lang('In search results') . '</div>
                    <div class="pg-pb-wf-box">
                        <div class="pg-pb-serp-url" id="pg_pb_wf_url"></div>
                        <div class="pg-pb-serp-title" id="pg_pb_wf_title">' . $bar . '</div>
                        <div class="pg-pb-serp-desc" id="pg_pb_wf_desc">' . $bar . $bar . '</div>
                    </div>
                </div>

                <!-- what is not filled in yet -->
                <div id="pg_pb_todo" class="small"></div>

            </div>
        </div>';
}


/**
 * The attribute / option picker that drives the matrix.
 *
 * Options are toggle chips (Bootstrap btn-check), not a wall of checkboxes: a
 * store with six attributes and forty options is unreadable as checkboxes, and
 * the operator's actual question here is "which of these does this product come
 * in", which reads better as a set of pills that light up.
 *
 * The JS reads data-attr-id / data-attr-name / data-attr-title off the rows and
 * the value / data-label off each input; the markup around them is free to change.
 *
 * @param array $selected_option_ids option ids to tick
 * @param array $default_option_ids  attribute_id => option_id
 * @return string
 */
function pg_pb_render_dimensions($selected_option_ids = array(), $default_option_ids = array(), $single_choice = FALSE)
{
    // Create Product makes variants of what is ticked, so only shoppers'
    // choices are drawn. Edit Product describes one product: a quality with
    // one option is drawn too, but an attribute it may hold several of has a
    // list of its own (pg_product_several_fields_html()).
    $attributes = $single_choice ? array_diff_key(pg_pb_attributes_drawn(), array_flip(pg_product_attribute_hold_ids())) : pg_product_attribute_without_several(pg_pb_attributes_drawn());

    $output   = '';
    $rendered = 0;

    foreach ($attributes as $attribute) {

        if (empty($attribute['options'])) {
            continue;
        }

        $rendered++;

        $default_option_id = isset($default_option_ids[$attribute['id']]) ? (int) $default_option_ids[$attribute['id']] : 0;

        $output .= pg_pb_render_attribute_card($attribute, $selected_option_ids, $default_option_id, $single_choice);
    }

    // The empty state is a sibling, not a replacement: an attribute created
    // through the modal has to land somewhere, and the list container has to
    // exist for that even when it starts out empty.
    $empty_class = ($rendered || (count($attributes) < count(pg_pb_attributes()))) ? ' d-none' : '';

    return
        '<div id="pg_pb_attributes">' . $output . '</div>
        <div id="pg_pb_attributes_empty" class="' . trim($empty_class) . '">' .
            pg_pb_render_empty_state(
                'bi-tags',
                lang('No product attributes found.'),
                lang('Attributes such as colour or size are what a variant set is built from.')) . '
        </div>';
}


/**
 * One option chip.
 *
 * btn-check keeps this a real checkbox for the browser and for the JS, while
 * rendering as a pill. The radius comes from backend.src.css
 * (.pg-pb-option + .btn), not from .rounded-pill: a long label wraps, and that
 * utility would draw the wrapped chip as an oval.
 *
 * Also called by product_attribute_action.php so a freshly created option is
 * built by the same code as the ones drawn on page load — the alternative is a
 * PHP markup twin in JavaScript that silently drifts.
 *
 * A color or a swatch stands before the label, and a number has its unit.
 *
 * @param array      $option  id, label, and color, color2, image_name where the site has them
 * @param bool       $checked
 * @param array|null $setting its attribute's pg_product_attribute_setting()
 * @return string
 */
function pg_pb_render_option_chip($option, $checked = FALSE, $setting = NULL)
{
    $checked_attribute = $checked ? ' checked="checked"' : '';
    $setting = ($setting === NULL) ? pg_product_attribute_settings_of(array()) : $setting;
    $words = pg_product_attribute_sample_drawn(pg_product_attribute_option_drawn($setting['kind'], $option))
        ? h($option['label'])
        : pg_product_attribute_sample($setting['kind'], $option, $setting['unit']);

    return
        '<input type="checkbox" class="btn-check pg-pb-option" autocomplete="off"
            id="pg_pb_opt_' . h($option['id']) . '"
            value="' . h($option['id']) . '"
            data-label="' . h($option['label']) . '"' . $checked_attribute . ' />
        <label class="btn btn-sm btn-outline theme-primary" for="pg_pb_opt_' . h($option['id']) . '">' . pg_product_attribute_dot($setting['kind'], $option) . $words . '</label>';
}


/**
 * One attribute card: the option chips plus the controls that act on them.
 *
 * Shared with product_attribute_action.php, which returns the rendered card for
 * a newly created attribute rather than asking the browser to rebuild this
 * markup from JSON.
 *
 * @param array $attribute          id, name (the panel's), label (the shoppers'), options[]
 * @param array $selected_option_ids
 * @param int   $default_option_id
 * @return string
 */
function pg_pb_render_attribute_card($attribute, $selected_option_ids = array(), $default_option_id = 0, $single_choice = FALSE)
{
    $output_default_options = '<option value="">-' . lang('None') . '-</option>';
    $output_options         = '';
    $setting                = pg_product_attribute_setting($attribute['id']);

    foreach ($attribute['options'] as $option) {

        $option_selected = (((int) $default_option_id) === (int) $option['id']) ? ' selected="selected"' : '';

        $output_default_options .=
            '<option value="' . h($option['id']) . '"' . $option_selected . '>' . h(pg_product_attribute_value_text($setting, $option['label'])) . '</option>';

        $output_options .= pg_pb_render_option_chip($option, in_array((int) $option['id'], $selected_option_ids), $setting);
    }

    return
        '<div class="pg-pb-attribute card mb-3" data-attr-id="' . h($attribute['id']) . '" data-attr-name="' . h($attribute['name']) . '" data-attr-title="' . h(pg_product_attribute_title($attribute['label'] ?? '', $attribute['name'])) . '"' . (($setting['role'] !== PG_ATTRIBUTE_ROLE_CHOICE) ? ' data-pg-no-choice' : '') . '>
            <div class="card-body py-3 px-5">

                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="fw-semibold text-break min-w-0">' . h($attribute['name']) . '</span>
                    <span class="badge theme-primary pg-pb-attr-count d-none">0</span>
                    <div class="ms-auto d-flex align-items-center gap-1 flex-shrink-0">
                        ' . ($single_choice
                            /* A product carries one option per attribute, so
                               "select all" would be a one-click way to describe
                               something that has to be several products. */
                            ? ''
                            : '<button type="button" class="btn btn-sm btn-link text-decoration-none pg-pb-attr-toggle-all">' . lang('Select All') . '</button>') . '
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline theme-secondary pg-pb-attr-up" title="' . lang('Move Up') . '"><i class="bi bi-arrow-up"></i></button>
                            <button type="button" class="btn btn-outline theme-secondary pg-pb-attr-down" title="' . lang('Move Down') . '"><i class="bi bi-arrow-down"></i></button>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-1 align-items-center mb-3 pg-pb-chiprow">' . $output_options . (($setting['kind'] === PG_ATTRIBUTE_KIND_NUMBER) ? '
                </div>

                ' . pg_pb_render_number_box($attribute, $setting) : '
                    <span class="pg-pb-option-add d-inline-flex align-items-center gap-1 max-w-100">
                        <button type="button" class="btn btn-sm btn-outline theme-secondary rounded-pill pg-pb-option-add-open" title="' . lang('Add Option') . '"><i class="bi bi-plus-lg"></i></button>
                        <span class="pg-pb-option-add-form d-none input-group input-group-sm min-w-0" style="width:16rem;">
                            <input type="text" class="form-control pg-pb-option-add-input" maxlength="255" placeholder="' . lang('Label') . '" aria-label="' . h(lang(array('string' => 'New option for {var:1}', 'vars' => array($attribute['name'])))) . '" />
                            <button type="button" class="btn btn-solid theme-primary pg-pb-option-add-save" title="' . lang('Save') . '"><i class="bi bi-check-lg"></i></button>
                            <button type="button" class="btn btn-outline theme-secondary pg-pb-option-add-cancel" title="' . lang('Cancel') . '"><i class="bi bi-x-lg"></i></button>
                        </span>
                    </span>
                </div>') . '

                ' . ($single_choice
                    /* The default option belongs to a variant set: it says which
                       one a visitor lands on. A single product has no choice to
                       default to — it is the choice. */
                    ? ''
                    : '<div class="d-none align-items-center gap-3 pg-pb-attr-default-wrap">
                    <label class="fg-secondary small mb-0" for="pg_pb_attr_default_' . h($attribute['id']) . '">' . lang('Default Option') . ':</label>
                    <select class="form-control form-control-sm pg-pb-attr-default" id="pg_pb_attr_default_' . h($attribute['id']) . '" style="max-width:220px;">' . $output_default_options . '</select>
                </div>') . '

            </div>
        </div>';
}


/**
 * The number box of an attribute of the kind number, in place of the "+": a
 * number typed there ticks the option it names, and one no option has yet is
 * added (product_attribute_action.php).
 *
 * @param array $attribute id, name
 * @param array $setting   pg_product_attribute_setting()
 * @return string
 */
function pg_pb_render_number_box($attribute, $setting)
{
    $id = 'pg_pb_number_' . (int) $attribute['id'];

    return
        '<div class="pg-pb-option-add mb-3" data-pg-number>
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <label class="form-control form-adorn form-adorn-end" style="width:12rem;">' . (($setting['unit'] !== '') ? '<span class="form-adorn-text" aria-hidden="true">' . h($setting['unit']) . '</span>' : '') . '<input type="text" class="form-ghost pg-pb-option-add-input" id="' . $id . '" inputmode="decimal" maxlength="255" autocomplete="off" placeholder="' . h(lang('Type a number')) . '" aria-label="' . h(lang(array('string' => 'A number for {var:1}', 'vars' => array($attribute['name'])))) . '" aria-describedby="' . $id . '_help" /></label>
                        <button type="button" class="pg-button pg-button-quiet pg-button-sm pg-pb-option-add-save">' . h(lang('Use this number')) . '</button>
                        <div class="invalid-feedback w-100 mt-0"></div>
                    </div>
                    <div class="form-text" id="' . $id . '_help">' . h(lang('A number that is not above yet is added to the list, for other products too.')) . '</div>
                </div>';
}


/**
 * The "new attribute" modal.
 *
 * MUST be rendered as a sibling of the product form, never inside it. Inside,
 * pressing Enter in one of these inputs submits the product form, and if this
 * markup ever grows its own <form> the HTML parser drops the inner one
 * outright — which is exactly why the per-row cancel button in view_orders.php
 * did nothing for months.
 *
 * Every button here is type="button"; the save goes through fetch().
 *
 * The name box is required: the save refuses a blank. Out here, outside the
 * form, the attribute runs no browser validation; it only gives the label
 * the panel script's required marker.
 *
 * @return string
 */
function pg_pb_render_attribute_modal()
{
    return
        '<dialog class="dialog dialog-lg" id="pg_pb_attribute_modal" aria-labelledby="pg_pb_attribute_modal_title">

                    <div class="dialog-header">
                        <h5 class="dialog-title" id="pg_pb_attribute_modal_title"><i class="bi bi-tags me-3" aria-hidden="true"></i>' . lang('New Attribute') . '</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . lang('Close') . '"></button>
                    </div>

                    <div class="dialog-body">

                        <div id="pg_pb_attribute_modal_error" class="alert theme-danger d-none"></div>

                        <div class="row">
                            <div class="col-12 sm:col-5 mb-5">
                                <label class="form-label" for="pg_pb_attr_name">' . lang('Name') . '</label>
                                <input type="text" id="pg_pb_attr_name" class="form-control" maxlength="100" required placeholder="' . lang('Attribute Name') . '" />
                                <div class="form-text">' . h(lang('Shown in the panel only.')) . '</div>
                            </div>
                            <div class="col-12 sm:col-7 mb-5">
                                <label class="form-label" for="pg_pb_attr_label">' . lang('Label') . '</label>
                                <input type="text" id="pg_pb_attr_label" class="form-control" maxlength="255" placeholder="' . lang('Attribute Label') . '" />
                                <div class="form-text">' . h(lang('Shown to the customer on the product page. Left empty, the name is shown.')) . '</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" id="pg_pb_attr_options_label">' . lang('Attribute Options') . '</label>
                                <div id="pg_pb_attr_options" role="group" aria-labelledby="pg_pb_attr_options_label"></div>
                                <div class="form-text">' . h(lang('Turn on \'No Thanks\' Option for the choice that means none of the others, such as "No gift wrap". The shop offers it when a product of the group has no option of this attribute.')) . '</div>
                                <button type="button" class="btn btn-sm btn-outline theme-primary mt-3" id="pg_pb_attr_add_option"><i class="bi bi-plus-circle me-3"></i>' . lang('Add Option') . '</button>
                            </div>
                        </div>

                    </div>

                    <div class="dialog-footer">
                        <button type="button" class="btn btn-solid theme-secondary" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
                        <button type="button" class="btn btn-solid theme-success" id="pg_pb_attr_save"><i class="bi bi-check-circle me-3"></i>' . lang('Create') . '</button>
                    </div>

        </dialog>';
}


/**
 * The upload ceilings, shaped for the browser.
 *
 * pg_upload_limits() answers in the software's own vocabulary; this is the
 * three numbers product_builder.js needs and nothing else. Zero means "no
 * limit", which is what the script falls back to when the block is absent.
 *
 * @return array
 */
function pg_pb_upload_limits()
{
    $limits = pg_upload_limits();
    $image  = pg_image_settings();

    // shrinkTo and shrinkQuality ride along because they are the same target
    // the server would have used. A photo too big to reach the server is
    // scaled in the browser instead, and it has to land on the same number —
    // two ceilings for the same picture, differing by which side of the wire
    // it was on, is a difference nobody could explain afterwards.
    //
    // Zero when the feature is off, which stops the browser touching pixels
    // the operator asked to be left alone.
    return array(
        'requestMax'    => (int) $limits['request_max'],
        'fileMax'       => (int) $limits['file_max'],
        'maxFiles'      => (int) $limits['max_files'],
        'shrinkTo'      => $image['product_optimize'] ? (int) $image['product_max_dimension'] : 0,
        'shrinkQuality' => (int) $image['resize_quality']);
}


/**
 * Just the picker's own styles.
 *
 * Split out of pg_pb_render_styles() so the variant set screens can draw the
 * picker without also pulling in the product screen's wireframe preview, its
 * sticky section nav and its variant matrix. The card itself is the "picture
 * tiles" recipe of backend.src.css; what is left here only places it.
 *
 * @return string CSS, without the surrounding style element
 */
function pg_pb_render_image_picker_css()
{
    return
        '            /* The cover takes the picture itself, the other tiles the
               panel thumb; both stay whole inside the square. */
            #software_image_picker_container { user-select: none; }';
}


/**
 * The words product_builder.js says on the Pictures card while files upload
 * and tiles are taken out: a refused or failed tile, the line under the tiles
 * and its Undo. Both screens that draw the card hand them over.
 *
 * @return array
 */
function pg_pb_picture_upload_labels()
{
    return array(
        'pic_not_uploaded'   => lang('Not uploaded'),
        'pic_not_picture'    => lang('{file} is not a picture.'),
        'pic_too_big'        => lang('{file} is larger than {limit}, the biggest file this server accepts.'),
        'too_large_server'   => lang('The upload is larger than this server accepts in one request.'),
        'pic_uploading'      => lang('Uploading {file}'),
        'Close'              => lang('Close'),
        'Try again'          => lang('Try again'),
        'Undo'               => lang('Undo'),
        'Show'               => lang('Show'),
        'pics_uploaded_one'  => lang('One photo uploaded.'),
        'pics_uploaded'      => lang('{count} photos uploaded.'),
        'pics_uploaded_of'   => lang('{count} of {total} photos uploaded.'),
        'pics_none_uploaded' => lang('Nothing was uploaded.'),
        'pics_reason_tile'   => lang('The reason is on the tile.'),
        'pics_compressed'    => lang('Compressed: {before} → {after}'),
        'pics_as_sent'       => lang('Stored as sent, without compression.'),
        'pics_small_one'     => lang('One photo is under {min} px.'),
        'pics_small'         => lang('{count} photos are under {min} px.'),
        'pics_small_why'     => lang('Google Merchant Center will not accept such photos from 2027.'),
        'pics_removed'       => lang('{file} removed from this product.'),
        'pics_removed_kept'  => lang('The file stays in the File Manager.'),
        'pics_put_back'      => lang('{file} put back.'),
        // A picture's menu (pg_pics_menu.js), 'pic_menu_' and its own key.
        'pic_menu_menu'      => lang('Picture menu'),
        'pic_menu_px'        => lang('{w} × {h} px'),
        'pic_menu_gone'      => lang('File is gone'),
        'pic_menu_address'   => lang('Address'),
        'pic_menu_cover'     => lang('Make cover'),
        'pic_menu_earlier'   => lang('Move earlier'),
        'pic_menu_later'     => lang('Move later'),
        'pic_menu_view'      => lang('View'),
        'pic_menu_alt'       => lang('Alt text'),
        'pic_menu_alt_help'  => lang('Says what the picture shows to people who cannot see it and to search engines.'),
        'pic_menu_alt_done'  => lang('Done'),
        'pic_menu_replace'   => lang('Replace…'),
        'pic_menu_files'     => lang('Show in File Manager'),
        'pic_menu_remove'    => lang('Remove from product'),
        'pic_menu_edit'      => lang('Edit in Artifact Canvas'),
        'pic_menu_optimize'  => lang('Optimize'),
        'pic_menu_not_yet'   => lang('not yet'),
        'pic_menu_optimized' => lang('Optimized'),
        'pic_menu_scale'     => lang('Scale down to {px} px'),
        'pic_menu_rotate_left'  => lang('Rotate left'),
        'pic_menu_rotate_right' => lang('Rotate right'),
        // What the line under the tiles says after a file action.
        'pics_optimizing'    => lang('Working on {file}…'),
        'pics_optimized'     => lang('{file} optimized.'),
        'pics_scaled'        => lang('{file} scaled down to {w} × {h} px.'),
        'pics_as_small'      => lang('{file} is already as small as we can make it.'),
        'pics_turned_left'   => lang('{file} turned left.'),
        'pics_turned_right'  => lang('{file} turned right.'),
        'pics_bytes'         => lang('{before} → {after}'),
        'pics_failed'        => lang('Sorry, we could not accept your request.'),
        'pics_scale_title'   => lang('Scale down {file}?'),
        'pics_scale_text'    => lang('Its longest side becomes {px} px. The file gets smaller on every page that shows it, not only on this product.'),
        'pics_scale_button'  => lang('Scale down'),
        'pics_replaced'      => lang('{file} replaced.'),
        'pics_now_cover'     => lang('{file} is the cover.'),
        // A variant row's strip and its plus's sheet (product screen).
        'Choose from Files'  => lang('Choose from Files'),
        'Upload'             => lang('Upload'),
        'pics_variant_title' => lang('Pictures of {variant}'),
        'pics_variant_from'  => lang('From this product\'s pictures'),
        'pics_variant_none'  => lang('This product has no pictures yet.'));
}


/**
 * Everything the picker needs on a screen that is not the product screen.
 *
 * The product screen already emits all of this as part of its own frame; the
 * variant set screens draw the picker on its own, so they call this once,
 * after the form.
 *
 * The label list is short on purpose. product_builder.js cannot call lang(),
 * so a string it uses has to be handed over here — but only the picker half of
 * that file runs on these screens, and listing labels the matrix would want
 * would suggest the matrix is there.
 *
 * @return string
 */
function pg_pb_render_image_picker_assets()
{
    $labels = array(
        'Cover'            => lang('Cover'),
        'Small'            => lang('Small'),
        'move_photo'       => lang('Move photo {position} of {total}'),
        'reorder_position' => lang('Position {position} of {total}'),
        'reorder_hint'     => lang('Use the arrow keys to change the order.'),
        'Remove'           => lang('Remove'),
        'request_failed'   => lang('Sorry, we could not accept your request.'),
        'images_shrunk_in_browser' => lang('{count} photo(s) were too large for this server, so they were scaled down in your browser before uploading.'))
        + pg_pb_picture_upload_labels();

    return
        '<style>@layer custom {' . pg_pb_render_image_picker_css() . '}</style>
        <script>
            /* "<\/" is escaped: a translation containing a literal closing
               script tag would end this block early and leave the object
               undefined, which on this screen means every upload going out
               with an empty CSRF token. */
            window.PinegrapProductBuilder = {
                token: ' . str_replace('</', '<\/', encode_json($_SESSION['software']['token'])) . ',
                uploadLimits: ' . str_replace('</', '<\/', encode_json(pg_pb_upload_limits())) . ',
                moneySeparators: ' . str_replace('</', '<\/', encode_json(pg_number_separators())) . ',
                moneyDecimals: ' . pg_currency_written_decimals(BASE_CURRENCY_CODE) . ',
                labels: ' . str_replace('</', '<\/', encode_json($labels)) . '
            };
        </script>
        <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/sortablejs/Sortable.min.js"></script>
        <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_typed_amount.js?v=' . @filemtime(dirname(__FILE__) . '/assets/js/pg_typed_amount.js') . '"></script>
        <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/product_builder.js?v=' . @filemtime(dirname(__FILE__) . '/assets/js/product_builder.js') . '"></script>';
}


/**
 * What a tile knows of its picture, printed with it so its menu asks
 * nothing: the files row's id, folder, size in pixels, weight, kind and
 * whether it was optimised. A picture kept as its address (a stock photo)
 * has no row; a stored name whose row is gone was deleted in the File
 * Manager (the name stays on the product, ui/deleted-picture-fallback.md).
 * Pure: the caller reads the row (pg_pb_picture_rows()).
 *
 * @param string     $image    a stored file name, or a whole address
 * @param array|null $row      its files row (id, folder, type, size,
 *                             image_width, image_height, optimized), null
 *                             when there is none
 * @param bool       $may_edit the person may change the file (the File
 *                             Manager's rule, pg_pb_picture_editable()), so
 *                             its menu offers the file actions
 * @return array state ('file', 'address' or 'gone'), id, folder, width,
 *               height, bytes, type, optimized, edit
 */
function pg_pb_picture_facts($image, $row, $may_edit = false)
{
    $image = (string) $image;
    $remote = (pg_product_picture_outside($image) !== '');
    $row = is_array($row) ? $row : array();
    $type = isset($row['type']) ? (string) $row['type'] : '';

    if (($type === '') && !$remote) {
        $type = strtolower((string) pathinfo($image, PATHINFO_EXTENSION));
    }

    return array(
        'state'     => $remote ? 'address' : ($row ? 'file' : 'gone'),
        'id'        => (int) ($row['id'] ?? 0),
        'folder'    => (int) ($row['folder'] ?? 0),
        'width'     => (int) ($row['image_width'] ?? 0),
        'height'    => (int) ($row['image_height'] ?? 0),
        'bytes'     => (int) ($row['size'] ?? 0),
        'type'      => $remote ? '' : $type,
        'optimized' => !empty($row['optimized']),
        'edit'      => ($row && !$remote && $may_edit));
}


/**
 * Whether the person may change a picture's file from its menu: the File
 * Manager's rule, edit rights on the file's folder and the Designer role
 * for a design file. The picture_file endpoint checks it again.
 *
 * @param array $row        the files row: folder, design
 * @param int   $role       the person's role
 * @param array $folder_may folder id => check_edit_access(), filled as asked
 * @return bool
 */
function pg_pb_picture_editable($row, $role, &$folder_may)
{
    $folder = (int) ($row['folder'] ?? 0);

    if (!isset($folder_may[$folder])) {
        $folder_may[$folder] = (bool) check_edit_access($folder);
    }

    return $folder_may[$folder] && (empty($row['design']) || ((int) $role <= 1));
}


/**
 * The files rows of a product's pictures in one query, keyed by name. A
 * size not measured yet is measured once here (pg_file_image_dimensions()
 * fills the files row, the cache it is), so the menu's head can say it.
 * A file in a folder of the Recycle Bin has no row here: it is deleted, as
 * the head and the warnings say.
 *
 * @param string[] $images stored names and addresses
 * @return array name => row
 */
function pg_pb_picture_rows($images)
{
    $names = array();

    foreach ((array) $images as $image) {
        $image = (string) $image;

        if (($image !== '') && !preg_match('#^https?://#i', $image)) {
            $names[] = "'" . escape($image) . "'";
        }
    }

    if (!$names) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');
    $rows = array();

    foreach ((array) db_items("SELECT id, name, folder, type, size, design, image_width, image_height, optimized FROM files WHERE (name IN (" . implode(', ', array_unique($names)) . ")) AND " . pg_product_picture_here_sql()) as $row) {
        if (!(int) $row['image_width'] && function_exists('pg_file_image_dimensions') && in_array(strtolower((string) $row['type']), array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'), true)) {
            list($row['image_width'], $row['image_height']) = pg_file_image_dimensions(array('id' => $row['id'], 'name' => $row['name'], 'type' => $row['type'], 'image_width' => null, 'image_height' => null));
        }

        $rows[$row['name']] = $row;
    }

    return $rows;
}


/**
 * One picture tile of the Pictures card ("picture tiles" in backend.src.css).
 *
 * The picker appends the same markup from backend.src.js (pgPicsTile()), so
 * a stored picture and one just picked or uploaded behave alike. The cover
 * draws the picture itself, every other tile its 320 px panel thumb;
 * product_builder.js swaps the two when the order changes. The facts are
 * printed as data-pg-* attributes for the tile's menu (pg_pics_menu.js); a
 * picture at an address is marked "Address", a deleted file "File is gone"
 * with an icon in place of a broken picture, one not every visitor can open
 * "Not public" (the fact 'closed'). The fact 'alt' is its alt text, on a
 * product's pictures alone.
 *
 * @param string      $image    a stored file name, or a whole address
 * @param bool        $is_cover the first tile
 * @param string|null $base     the site's root address, OUTPUT_PATH when null
 * @param array|null  $facts    pg_pb_picture_facts(); null reads none
 * @return string
 */
function pg_pb_render_picture_tile($image, $is_cover = false, $base = null, $facts = null)
{
    $image = (string) $image;
    $base = ($base === null) ? OUTPUT_PATH : (string) $base;

    // Absolute URLs (stock photo services) are stored whole and drawn by
    // their own address; local files are relative to the site root.
    $remote = (pg_product_picture_outside($image) !== '');
    $full = pg_product_picture_url($image, $base);
    $thumb = $remote ? $full : pg_image_panel_thumb_url($full);
    $name = $remote ? $image : basename($image);
    $facts = is_array($facts) ? $facts : array('state' => $remote ? 'address' : 'file');
    $state = (string) ($facts['state'] ?? 'file');

    $attributes = ' data-pg-state="' . h($state) . '"';

    foreach (array('id' => 'id', 'folder' => 'folder', 'width' => 'w', 'height' => 'h', 'bytes' => 'bytes') as $key => $attribute) {
        if (!empty($facts[$key])) {
            $attributes .= ' data-pg-' . $attribute . '="' . (int) $facts[$key] . '"';
        }
    }

    if (!empty($facts['type'])) {
        $attributes .= ' data-pg-type="' . h($facts['type']) . '"';
    }

    if (!empty($facts['optimized'])) {
        $attributes .= ' data-pg-opt="1"';
    }

    if (!empty($facts['edit'])) {
        $attributes .= ' data-pg-edit="1"';
    }

    if (!empty($facts['closed'])) {
        $attributes .= ' data-pg-closed="1"';
    }

    if (isset($facts['alt'])) {
        $attributes .= ' data-pg-alt="' . h($facts['alt']) . '"';
    }

    $marks = $is_cover ? '<span class="pg-pic-mark pg-pic-mark-cover"><i class="bi bi-star-fill" aria-hidden="true"></i>' . h(lang('Cover')) . '</span>' : '';

    if ($state === 'address') {
        $marks .= '<span class="pg-pic-mark pg-pic-mark-address"><i class="bi bi-link-45deg" aria-hidden="true"></i>' . h(lang('Address')) . '</span>';
    } elseif ($state === 'gone') {
        $marks .= '<span class="pg-pic-mark pg-pic-mark-bad"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>' . h(lang('File is gone')) . '</span>';
    } elseif (!empty($facts['closed'])) {
        $marks .= '<span class="pg-pic-mark"><i class="bi bi-lock-fill" aria-hidden="true"></i>' . h(lang('Not public')) . '</span>';
    }

    return
        '<div class="item pg-pic' . (($state === 'gone') ? ' is-gone' : '') . '" data-pg-name="' . h($name) . '"' . $attributes . '>'
        . '<input type="hidden" name="selected_images[]" value="' . h($image) . '" />'
        . (($state === 'gone')
            ? '<span class="pg-pic-gone" aria-hidden="true"><i class="bi bi-image-alt"></i></span>'
            : '<img class="pg-pic-img" src="' . h($is_cover ? $full : $thumb) . '" data-pg-full="' . h($full) . '" data-pg-thumb="' . h($thumb) . '" alt="" draggable="false" loading="lazy" />')
        . '<span class="pg-pic-tools pg-pic-tools-start"><button type="button" class="pg-pic-tool pg-pic-grip pg-pb-move" aria-label="' . h(lang('Move photo')) . '"><i class="bi bi-grip-vertical" aria-hidden="true"></i></button></span>'
        . '<span class="pg-pic-tools pg-pic-tools-end">'
        . '<button type="button" class="pg-pic-tool pg-pic-menu" aria-haspopup="menu" aria-expanded="false" aria-label="' . h(lang('Picture menu')) . '" title="' . h(lang('Picture menu')) . '"><i class="bi bi-three-dots" aria-hidden="true"></i></button>'
        . '<button type="button" class="pg-pic-tool pg-pic-remove" aria-label="' . h(lang('Remove')) . '" title="' . h(lang('Remove')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button></span>'
        . '<span class="pg-pic-marks">' . $marks . '</span>'
        . '</div>';
}


/**
 * The Pictures card's line about its pictures that are not public. A shop for
 * members keeps them so on purpose, so it is a plain line and no warning.
 * product_builder.js hides it with the last tile it is about.
 *
 * @param bool $shown a picture of the card is not public
 * @param bool $feeds the pictures go to the product feeds: a product's do, a
 *                    product group's do not
 * @return string
 */
function pg_pb_render_pictures_closed_hint($shown, $feeds)
{
    return '<p class="pg-pics-foot" id="pg_pb_pics_closed"' . ($shown ? '' : ' hidden') . '><i class="bi bi-lock" aria-hidden="true"></i><span>'
        . h($feeds
            ? lang('Visitors who are not signed in and the product feeds do not get the pictures marked "Not public".')
            : lang('Visitors who are not signed in do not get the pictures marked "Not public".'))
        . '</span></p>';
}


/**
 * The Pictures card, reused by Add and Edit Product and Add and Edit
 * Product Group (the "picture tiles" pattern of the Design examples screen).
 *
 * The head holds the title, the count, the quiet Upload and Choose from
 * Files buttons and the options sheet; the grid the tiles, the cover first
 * and twice the size, the dashed Add tile last; one line under the tiles.
 * Empty, the grid gives way to one dashed area holding the two buttons.
 * Files dropped anywhere on the card upload (product_builder.js).
 *
 * The first of the hidden selected_images[] stays the cover
 * (products.image_name), the rest products_images_xref in their order.
 *
 * @param array $images  existing file names, cover first
 * @param array $options 'tags_dialog': the id of the template tags dialog
 *                       the options sheet opens, '' for none;
 *                       'user': the validate_user() row, for the Image
 *                       settings row;
 *                       'feeds': true where the product feeds send them;
 *                       'alts': pg_product_picture_key() => alt text where
 *                       the pictures have them, a product's
 * @return string
 */
function pg_pb_render_image_picker($images = array(), $options = array())
{
    $images = array_values(array_filter((array) $images, function ($image) {
        return (string) $image !== '';
    }));
    $tags_dialog = isset($options['tags_dialog']) ? (string) $options['tags_dialog'] : '';
    $user = isset($options['user']) && is_array($options['user']) ? $options['user'] : null;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');

    $output_tiles = '';
    $rows = pg_pb_picture_rows($images);
    $role = ($user !== null) ? (int) $user['role'] : (defined('USER_ROLE') ? (int) USER_ROLE : 3);
    $folder_may = array();
    $closed = pg_product_pictures_closed($images);

    foreach ($images as $index => $image) {
        $row = $rows[$image] ?? null;
        $facts = pg_pb_picture_facts($image, $row, $row ? pg_pb_picture_editable($row, $role, $folder_may) : false);
        $facts['alt'] = is_array($options['alts'] ?? null) ? (string) ($options['alts'][mb_strtolower(trim($image), 'UTF-8')] ?? '') : null;
        $facts['closed'] = isset($closed[mb_strtolower(trim((string) $image), 'UTF-8')]);
        $output_tiles .= pg_pb_render_picture_tile($image, $index === 0, null, $facts);
    }

    // Scale down is offered above the shop's long-edge ceiling for product
    // photos (Image Optimization), the size the menu scales down to.
    $ceiling = function_exists('pg_image_settings') ? (int) (pg_image_settings()['product_max_dimension'] ?? 0) : 0;

    $output_compress_row = pg_pb_render_compress_switch(function_exists('pg_image_settings') ? pg_image_settings() : array());

    // Image settings opens Site Settings at Image Optimization (the settings
    // dialog reads the address off the link), for who may open it.
    $output_settings_row = '';

    if ($user !== null) {
        $settings_url = pg_settings_link('features', 'pgset-images');

        if (pg_settings_may_open('features', $user)) {
            $output_settings_row =
                '<li><a class="menu-item" href="' . h($settings_url) . '"><i class="bi bi-gear me-3" aria-hidden="true"></i>' . h(lang('Image settings')) . '<i class="bi bi-arrow-up-right ms-auto ps-3 fg-3" aria-hidden="true"></i></a></li>';
        }
    }

    $output_tags_row = ($tags_dialog !== '')
        ? '<li><button type="button" class="menu-item" data-bs-toggle="dialog" data-bs-target="#' . h($tags_dialog) . '"><i class="bi bi-code-slash me-3" aria-hidden="true"></i>' . h(lang('Template tags')) . '</button></li>'
        : '';

    $add_buttons = function ($size) {
        $class = 'pg-button pg-button-quiet' . $size;

        return
            '<button type="button" class="' . $class . '" data-pg-pics-upload><i class="bi bi-upload" aria-hidden="true"></i>' . h(lang('Upload')) . '</button>'
            . '<button type="button" class="' . $class . '" data-pg-pics-choose><i class="bi bi-images" aria-hidden="true"></i>' . h(lang('Choose from Files')) . '</button>';
    };

    // The card is the drop area (#pg_pb_image_drop): files dragged over it
    // light the whole card. The select is named pg_pb_upload_folder rather
    // than "folder" because the sheet sits inside the product form and would
    // otherwise be posted along with the product.
    return
        '<section id="pg_pb_image_drop" class="card pg-pics' . (count($images) ? '' : ' is-empty') . '" aria-labelledby="pg_pb_pics_title" data-pg-ceiling="' . $ceiling . '"' . (is_array($options['alts'] ?? null) ? ' data-pg-alts' : '') . '>
            <div class="card-body">
                <div class="pg-pics-head">
                    <h2 class="pg-title-section" id="pg_pb_pics_title">' . h(lang('Pictures')) . '</h2>
                    <span class="pg-pics-count" id="pg_pb_pics_count">' . count($images) . '</span>
                    <span class="pg-pics-head-add">' . $add_buttons(' pg-button-sm') . '</span>
                    <span class="pg-menu-wrap">
                        <button type="button" class="pg-icon-button pg-icon-button-sm" data-bs-toggle="menu" data-bs-placement="bottom-end" data-bs-auto-close="outside" aria-expanded="false" aria-label="' . h(lang('Upload options')) . '" title="' . h(lang('Upload options')) . '"><i class="bi bi-sliders" aria-hidden="true"></i></button>
                        <div class="menu pg-menu-end pg-pics-options">
                            <h3 class="pg-title-status pg-pics-options-title">' . h(lang('Upload options')) . '</h3>
                            ' . $output_compress_row . '
                            <label for="pg_pb_upload_folder" class="pg-field-label">' . h(lang('Upload to')) . '</label>
                            <select class="pg-input" id="pg_pb_upload_folder" name="pg_pb_upload_folder">' . select_folder(pg_default_upload_folder('product_upload_folder_id'), 0) . '</select>
                            ' . (($output_settings_row . $output_tags_row !== '') ? '<ul class="pg-pics-options-links">' . $output_settings_row . $output_tags_row . '</ul>' : '') . '
                        </div>
                    </span>
                </div>

                <div id="software_image_picker_container" class="pg-pics-grid sortable-list">' . $output_tiles
                    . '<button type="button" class="pg-pic pg-pic-add" data-pg-pics-upload><span class="pg-pic-add-icon" aria-hidden="true"><i class="bi bi-plus-lg"></i></span>' . h(lang('Add')) . '</button>'
                . '</div>

                <div class="pg-pics-empty" id="pg_pb_image_empty">
                    <span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-images"></i></span>
                    <div class="pg-pics-empty-title">' . h(lang('No pictures yet')) . '</div>
                    <div class="pg-pics-empty-text">' . h(lang('Drop photos here. The first one becomes the cover.')) . '</div>
                    <div class="pg-pics-empty-actions">' . $add_buttons('') . '</div>
                </div>

                <p class="pg-pics-foot" id="pg_pb_pics_foot" aria-live="polite"><i class="bi bi-arrows-move" aria-hidden="true"></i><span>' . h(lang('Drag to change the order. The first picture is the cover.')) . '</span></p>
                ' . pg_pb_render_pictures_closed_hint((bool) $closed, !empty($options['feeds'])) . '

                <input type="file" id="pg_pb_image_file" class="d-none" accept="image/jpeg,image/png,image/gif,image/webp,image/bmp,image/tiff" multiple />
                <span class="pg-pics-drop" aria-hidden="true"><i class="bi bi-cloud-arrow-up"></i>' . h(lang('Drop to upload')) . '</span>
            </div>
        </section>'
        // A picture's menu and View's picture viewer come with the card, on
        // every screen that draws it.
        . (function_exists('_pg_lightbox_assets_once') ? _pg_lightbox_assets_once() : '')
        . '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_pics_menu.js?v=' . @filemtime(dirname(__FILE__) . '/assets/js/pg_pics_menu.js') . '" defer></script>';
}


/**
 * The state of the options sheet's "Compress and scale down" switch.
 *
 * On whenever the screen opens; it is saved nowhere. When the shop's
 * product upload pipeline (image_product_optimize) is off the switch is off
 * and cannot be turned on: the upload would ignore image_profile anyway.
 *
 * @param array $settings pg_image_settings()
 * @return array 'on' (bool), 'locked' (bool), 'ceiling' (int, the long edge
 *               photos are scaled down to)
 */
function pg_pb_picture_compress_state($settings)
{
    $settings = is_array($settings) ? $settings : array();
    $optimize = !array_key_exists('product_optimize', $settings) || (int) $settings['product_optimize'] === 1;

    return array(
        'on'      => $optimize,
        'locked'  => !$optimize,
        'ceiling' => (int) ($settings['product_max_dimension'] ?? 0));
}


/**
 * The "Compress and scale down" switch row of the Pictures card's options
 * sheet (the switch rows recipe without its icon tile). The checkbox has no
 * name: the sheet sits inside the product form and the switch is posted
 * nowhere; product_builder.js reads it when an upload starts.
 *
 * @param array $settings pg_image_settings()
 * @return string
 */
function pg_pb_render_compress_switch($settings)
{
    $state = pg_pb_picture_compress_state($settings);

    $line = $state['locked']
        ? lang('Turned off in Image settings')
        : (($state['ceiling'] > 0)
            ? lang(array(
                'string' => 'Photos over {var:1} px are scaled down, all are compressed. Off: the file is kept as it was sent.',
                'vars'   => array($state['ceiling'])))
            : lang('Photos are compressed. Off: the file is kept as it was sent.'));

    return '<div class="pg-set-switch-row pg-pics-compress' . ($state['locked'] ? ' is-locked' : '') . '">'
        . '<span class="pg-set-fold-text">'
        . '<label class="pg-set-fold-name" for="pg_pb_compress">' . h(lang('Compress and scale down')) . '</label>'
        . '<span class="pg-set-fold-line" id="pg_pb_compress_line">' . h($line) . '</span>'
        . '</span>'
        . '<input type="checkbox" class="pg-switch" id="pg_pb_compress" aria-describedby="pg_pb_compress_line"'
        . ($state['on'] ? ' checked' : '') . ($state['locked'] ? ' disabled' : '') . '>'
        . '</div>';
}


/**
 * The options of a select with the stored choice kept: when the list left
 * the stored id out (a private-access folder whose access changed, or one
 * moved to the Recycle Bin), it is added selected with its name and a mark,
 * so a plain Save posts it again instead of the first option.
 *
 * @param string     $options_html the <option> tags the list gave
 * @param int|string $value        the stored id, 0 or '' for none
 * @param string     $label        the stored item's name
 * @param string     $mark         translated words after the name
 * @return string
 */
function pg_pb_kept_option($options_html, $value, $label, $mark)
{
    $id = (int) $value;

    if (($id <= 0) || (strpos($options_html, '<option value="' . $id . '"') !== FALSE)) {
        return $options_html;
    }

    return $options_html . '<option value="' . $id . '" selected>' . h(trim($label . ' ' . $mark)) . '</option>';
}

/**
 * A full-width row holding one or more switches.
 *
 * Two rules, both learned the hard way:
 *
 *   A switch never shares a grid row with input fields, and never sits in a
 *   col-4 / col-6. Next to a labelled input a switch reads as one more field,
 *   and when the row wraps on a narrow screen it lands under an unrelated
 *   label. It is always col-12.
 *
 *   A switch row gets real space above and below (my-3). A switch that reveals
 *   a panel needs the eye to see where its own block starts and ends; packed
 *   tight against neighbours, the revealed content looks like it belongs to
 *   whatever is above it.
 *
 * @param string $content switch markup, from pg_pb_render_switch()
 * @param string $extra_class
 * @return string
 */
function pg_pb_render_switch_row($content, $extra_class = '')
{
    $extra_class = ($extra_class !== '') ? ' ' . $extra_class : '';

    return '<div class="col-12 my-5' . $extra_class . '">' . $content . '</div>';
}


/**
 * The values the product screen is currently drawing.
 *
 * A switch is rendered by pg_pb_render_switch(), which is called from inside a
 * markup string and cannot see the caller's variables. Passing the value down
 * through every call was tried and does not survive: the calls are long, some
 * are nested inside a 'panel' of another switch, and a call that forgets the
 * argument silently renders itself off — a stored setting quietly lost the
 * first time the operator opens the product.
 *
 * So the screen publishes its values once and the switch reads them. An
 * explicit 'checked' in the call still wins, for the few switches that are a
 * view preference rather than a stored column.
 */
function pg_pb_form_values($set = NULL)
{
    static $values = array();

    if (is_array($set)) {
        $values = $set;
    }

    return $values;
}

/**
 * The quantity box of the inventory switch. On a site with stock locations
 * the edit screen shows one box per enabled location and the total read
 * only: the total is the sum of the rows (includes/fn/stock_locations.php)
 * and is never posted. Each box carries the quantity it opened with, so the
 * save applies the difference and units sold meanwhile stay sold. A new
 * product, a variant row and a bundle keep the one box: a new product's
 * count lands at the default location on its first stock change.
 *
 * The edit screen of a product that is not a bundle carries its shelf
 * address (includes/fn/product_bins.php): a "Shelf" box beside each
 * location's count, or one under the count without locations.
 *
 * @param string     $mode       'create' or 'edit'
 * @param int        $product_id
 * @param string|int $total      products.inventory_quantity
 * @return string
 */
function pg_pb_render_stock_quantity($mode, $product_id, $total)
{
    $locations = pg_stock_screen_locations();
    $is_bundle = $product_id && pg_bundle_ids_among(array((int) $product_id));
    $with_bins = ($mode === 'edit') && !$is_bundle && pg_bins_ready();
    $bins = $with_bins ? pg_bins_of_product($product_id) : array();
    $bin_help = $with_bins ? '<div class="form-text">' . lang('Shelf: where it sits in the store room, such as A-03-2.') . '</div>' : '';
    // A bundle holds its components, never itself, so it has no line.
    $held_line = (($mode === 'edit') && !$is_bundle) ? pg_pb_stock_held_line($product_id, $total) : '';

    if (!$locations || ($mode !== 'edit') || $is_bundle) {
        return '<div class="col-12 pg-field-span-3">
                <label for="inventory_quantity" class="form-label">' . lang('Inventory Quantity') . '</label>
                <input type="number" min="0" name="inventory_quantity" id="inventory_quantity" class="form-control" value="' . h($total) . '" />
                ' . (($mode === 'edit') ? '<input type="hidden" name="inventory_quantity_was" value="' . h($total) . '" />' : '') . '
                ' . $held_line . '
                <div class="form-text pg-pb-group-only d-none">' . lang('Starting stock for every variant; each row can differ.') . '</div>
                ' . ($locations ? '<div class="form-text">' . lang('The starting stock goes to the default location.') . '</div>' : '') . '
            </div>'
            . (($with_bins && !$locations)
                ? pg_bin_field_html(0, isset($bins[0]) ? $bins[0] : '', 'col-12 pg-field-span-3', $bin_help)
                : '');
    }

    $rows = pg_stock_rows($product_id);
    $quantities = pg_stock_screen_quantities(pg_stock_locations(), $rows, (int) $total);
    $unsold = pg_stock_web_unsold_note($rows);

    return '<div class="col-12"><div class="form-label mb-0">' . lang('Stock by location') . '</div>' . $bin_help . '</div>'
        . pg_bin_location_rows_html($locations, $quantities, $with_bins ? pg_bins_screen_values($locations, $bins) : null) . '
        <div class="col-12 md:col-3">
            <label for="inventory_quantity_total" class="form-label">' . lang('Total') . '</label>
            <input type="number" id="inventory_quantity_total" class="form-control" value="' . h((int) $total) . '" readonly />
            ' . $held_line . '
            ' . (pg_stock_closed_ids($locations) ? '<div class="form-text">' . lang('What is for sale: units at a location closed to sale are not counted.') . '</div>' : '') . '
        </div>'
        . (($unsold !== '') ? '<div class="col-12 mt-3">' . $unsold . '</div>' : '');
}

/**
 * The "Held in checkouts: n" line under a product's stock: units orders hold
 * while their payment runs (includes/fn/stock_holds.php). They are still in
 * stock; only the checkout counts them as taken. '' while nothing is held.
 *
 * @param int        $product_id
 * @param string|int $total      products.inventory_quantity
 * @return string
 */
function pg_pb_stock_held_line($product_id, $total)
{
    $held = pg_stock_hold_units_held((int) $product_id);
    $line = pg_stock_hold_screen_line($held, $total);

    if (!$line['show']) {
        return '';
    }

    return '<div class="form-text" id="pg_pb_stock_held">'
        . h(lang(array('string' => 'Held in checkouts: {var:1}', 'vars' => (string) $held)))
        . ' ' . lang('Still in stock until the order completes or the hold runs out in a few minutes.')
        . ($line['none_free'] ? ' <strong>' . lang('None free for new checkouts.') . '</strong>' : '')
        . '</div>';
}


/**
 * The locations the stock card draws a "Shelf" box for: the enabled ones,
 * or 0 alone without locations.
 *
 * @return int[]
 */
function pg_pb_bin_location_ids()
{
    $locations = pg_stock_screen_locations();

    return $locations ? array_map('intval', array_column($locations, 'id')) : array(0);
}

/**
 * The pre-order switch beside the back order one, with the date the stock
 * is expected and how many may be pre-ordered (includes/fn/preorder.php),
 * with how many already are and how many of those are in bundles; '' before
 * the upgrade adds the columns. An ended pre-order is drawn off: saving it
 * again would be refused for its past date.
 *
 * @param  callable $v The screen's value reader.
 * @return string
 */
function pg_pb_render_preorder_row($v)
{
    if (!pg_product_preorder_ready()) {
        return '';
    }

    $today = pg_preorder_today();
    $date = pg_preorder_date_parse((string) $v('preorder_date', ''));
    $running = !empty($v('preorder', 0)) && is_string($date) && ($date > $today);
    $limit = '';

    if (pg_preorder_limit_ready()) {
        $so_far = '';

        if ($running) {
            $sold = pg_preorder_sold_counts((int) $v('id', 0));
            $so_far = ' ' . lang(array('string' => 'Pre-ordered so far: {var:1}.', 'vars' => array(number_format(array_sum($sold), 0, '', pg_pb_thousands_separator()))));

            if ($sold['bundles'] > 0) {
                $so_far .= ' ' . lang(array('string' => 'In bundles: {var:1}; each holds its place even when its goods are already here.', 'vars' => array(number_format($sold['bundles'], 0, '', pg_pb_thousands_separator()))));
            }
        }

        $limit = '
                <div class="col-12 pg-field-span-3 mt-3">
                    <label for="preorder_limit" class="form-label">' . lang('How many may be pre-ordered') . '</label>
                    <input type="number" min="1" max="999999999" step="1" inputmode="numeric" name="preorder_limit" id="preorder_limit" class="form-control" value="' . h($running ? (string) $v('preorder_limit', '') : '') . '" aria-describedby="preorder_limit_help" />
                    <div class="form-text" id="preorder_limit_help">' . lang('Empty: no limit.') . $so_far . '</div>
                </div>';
    }

    return pg_pb_render_switch_row(
        pg_pb_render_switch(array(
            'id'      => 'preorder',
            'name'    => 'preorder',
            'label'   => lang('Pre-order'),
            'checked' => $running,
            'help'    => lang('Sell this before its stock arrives; the back order is turned on with it and the pre-order ends on the date or when stock is in.'),
            'panel'   =>
                '<div class="col-12 pg-field-span-3">
                    <label for="preorder_date" class="form-label">' . lang('Ships From') . '</label>
                    <input type="date" data-pg-date name="preorder_date" id="preorder_date" class="form-control" min="' . h(date('Y-m-d', strtotime($today . ' +1 day'))) . '" value="' . h($running ? $date : '') . '" aria-describedby="preorder_date_help" />' . get_date_picker_format() . pg_fields_script() . '
                    <div class="form-text" id="preorder_date_help">' . lang('Customers see this date, and cannot choose an earlier arrival at checkout.') . '</div>
                </div>' . $limit,
        )));
}

/**
 * What Max. Quantity counts: the switch that adds the customer's earlier
 * orders, and over how many days. '' until the upgrade has added the columns.
 *
 * @param callable $v the screen's value reader
 * @return string
 */
function pg_pb_render_customer_quantity($v)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');
    if (!pg_customer_quantity_ready()) {
        return '';
    }

    return pg_pb_render_switch_row(pg_pb_render_switch(array(
        'id'      => 'maximum_quantity_scope',
        'name'    => 'maximum_quantity_scope',
        'label'   => lang('Count the customer\'s earlier orders too'),
        'help'    => lang('Max. Quantity is then the most one customer can buy over all of their orders, not in one order.'),
        'checked' => ((string) $v('maximum_quantity_scope', '0') === '1'),
        'panel'   =>
            '<div class="col-12 md:col-6 lg:col-4">
                <label for="maximum_quantity_days" class="form-label">' . lang('Days counted') . '</label>
                <label class="form-control form-adorn form-adorn-end">
                    <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                    <input type="text" name="maximum_quantity_days" id="maximum_quantity_days" class="form-ghost" maxlength="6" inputmode="numeric" style="text-align:right;" value="' . h($v('maximum_quantity_days', '')) . '" aria-describedby="maximum_quantity_days_help" />
                </label>
                <div class="form-text" id="maximum_quantity_days_help">' . lang('Leave empty to count every earlier order.') . '</div>
            </div>',
    )));
}

/**
 * The part "Right of withdrawal" of "After the sale": the buyer has it, or
 * the reason the product has none (includes/fn/withdrawals.php). A reason
 * that rests on the buyer's consent says so under the box, and a changed mark
 * says that it reaches the orders already placed, where there are any.
 *
 * @param string $exempt     products.withdrawal_exempt, or what was typed
 * @param int    $product_id 0 for a new product
 * @param string $selection_type its kind, or the one chosen: for a product
 *                           whose amount the buyer types the choices differ,
 *                           and they follow the select "Selection Type"
 * @return string HTML, '' before the update that adds the column
 */
function pg_pb_render_withdrawal_part($exempt, $product_id, $selection_type = '')
{
    if (!pg_schema_has('products', 'withdrawal_exempt')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

    $exempt = (string) pg_withdrawal_exempt_code($exempt, $selection_type);
    $ordered = pg_withdrawal_product_ordered($product_id);
    // A form that comes back with an error shows what was typed: whether the
    // mark changed is asked of what is stored.
    $stored = $exempt;

    if ($ordered) {
        $product = (array) db_item("SELECT withdrawal_exempt, selection_type FROM products WHERE id = '" . (int) $product_id . "'");
        $stored = pg_withdrawal_exempt_mark($product['withdrawal_exempt'] ?? '', $product['selection_type'] ?? '');
    }

    $hints = '';

    foreach (pg_withdrawal_exempt_conditions() as $code => $sentence) {
        $hints .= '<div class="mt-2" data-pg-withdrawal-reason="' . h($code) . '"' . (($code === $exempt) ? '' : ' hidden') . '>' . h($sentence) . '</div>';
    }

    if ($ordered) {
        $hints .= '<div class="mt-2 fg-warning" data-pg-withdrawal-stored="' . h($stored) . '"' . (($stored === $exempt) ? ' hidden' : '') . '>' . h(lang('This also holds for the orders already placed with this product.')) . '</div>';
    }

    return '<details class="accordion-item"' . ($exempt ? ' open' : '') . '>
                                        <summary class="accordion-header"><i class="bi bi-arrow-counterclockwise me-3"></i>' . lang('Right of withdrawal') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">
                                                    <div class="col-12 my-3">
                                                        <label class="form-label" for="withdrawal_exempt">' . lang('Right of withdrawal') . '</label>
                                                        <select id="withdrawal_exempt" name="withdrawal_exempt" class="form-control" aria-describedby="withdrawal_exempt_help">' . pg_withdrawal_exempt_options($exempt, $selection_type) . '</select>
                                                        <div class="form-text" id="withdrawal_exempt_help">' . lang('A buyer may withdraw from what was bought at a distance within the legal period, without giving a reason. Choose a reason here only where the law of the countries you sell to leaves this product out.') . '</div>
                                                        <div id="withdrawal_exempt_hints" class="small" role="status">' . $hints . '</div>
                                                        <script>
                                                            document.getElementById("withdrawal_exempt").addEventListener("change", function () {
                                                                var value = this.value;
                                                                document.querySelectorAll("#withdrawal_exempt_hints > div").forEach(function (hint) {
                                                                    hint.hidden = hint.hasAttribute("data-pg-withdrawal-stored")
                                                                        ? (hint.getAttribute("data-pg-withdrawal-stored") === value)
                                                                        : (hint.getAttribute("data-pg-withdrawal-reason") !== value);
                                                                });
                                                            });
                                                            // The choices follow the kind of the product: only one whose amount
                                                            // the buyer types can be said to be a purchase.
                                                            (function () {
                                                                var kind = document.getElementById("selection_type");
                                                                var mark = document.getElementById("withdrawal_exempt");
                                                                if (!kind) {
                                                                    return;
                                                                }
                                                                kind.addEventListener("change", function () {
                                                                    var typed = (kind.value === "donation");
                                                                    var none = mark.querySelector("option[value=\'\']");
                                                                    var purchase = mark.querySelector("option[value=purchase]");
                                                                    if (!typed && (mark.value === "purchase")) {
                                                                        mark.value = "";
                                                                        mark.dispatchEvent(new Event("change", { bubbles: true }));
                                                                    }
                                                                    none.textContent = none.getAttribute(typed ? "data-pg-words-donation" : "data-pg-words");
                                                                    purchase.hidden = purchase.disabled = !typed;
                                                                });
                                                            })();
                                                        </script>
                                                    </div>
                                                </div>
                                            </div>
                                    </details>';
}

/**
 * One switch, optionally revealing a panel when it is on.
 *
 * The revealed panel uses the legacy "collapse popover" shell, arrow included.
 * A plain tinted card is a different surface but says nothing about *why* it
 * appeared — with several switches on one screen, an open panel reads as
 * content that was always there. The arrow points back at the switch that
 * opened it, and that is the whole job.
 *
 * The "popover" class is also load-bearing: the collapse-switcher handler in
 * backend.src.js toggles the "show" class only for targets that carry it.
 *
 * Properties:
 *   id       required, also seeds the panel id
 *   name     posted field name; omit for a UI-only switch
 *   label    required
 *   checked  bool
 *   help     small text under the label
 *   panel    HTML for the revealed panel; expected to be grid columns
 *
 * @param array $props
 * @return string
 */
function pg_pb_render_switch($props)
{
    $id      = $props['id'];
    $label   = $props['label'];
    if (array_key_exists('checked', $props)) {
        $checked = !empty($props['checked']) ? ' checked="checked"' : '';
    } else {
        $form_values = pg_pb_form_values();
        $checked     = !empty($form_values[$id]) ? ' checked="checked"' : '';
    }
    $help    = isset($props['help']) ? $props['help'] : '';
    $panel   = isset($props['panel']) ? $props['panel'] : '';

    // A switch with no name is not posted. Used for controls that only reveal
    // UI — sending a field the server ignores invites someone to later "wire it
    // up" to something that is already decided elsewhere.
    $output_name = isset($props['name']) ? ' name="' . h($props['name']) . '"' : '';

    $classes = '';
    $target  = '';

    if ($panel !== '') {
        $panel_id = $id . '_row';
        $classes .= ' collapse-switcher';
        $target   = ' data-bs-target="#' . h($panel_id) . '"';
    }

    // A switch may drive something other than a collapse panel and name its
    // own target, which wins over the panel's.
    if (isset($props['target']) && $props['target'] !== '') {
        $target = ' data-bs-target="' . h($props['target']) . '"';
    }

    $output_help = ($help !== '')
        ? '<div class="form-text mt-0" style="padding-left:2.5em;">' . $help . '</div>'
        : '';

    $output_panel = '';

    if ($panel !== '') {
        $output_panel =
            // Open when the switch is on. The collapse-switcher handler in
            // backend.src.js only reacts to a change event, so a panel that is
            // already meant to be open renders shut on an edit screen and the
            // operator sees an enabled feature with no settings under it.
            '<div class="collapse popover fade bs-popover-bottom p-0 w-100 mb-3' . (($checked !== '') ? ' show' : '') . '" id="' . h($panel_id) . '">
                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                <div class="popover-body">
                    <div class="row">' . $panel . '</div>
                </div>
            </div>';
    }

    return
        '<div class="form-field">
            <div class="switch"><input class="' . $classes . '" type="checkbox" role="switch" id="' . h($id) . '"' . $output_name . ' value="1"' . $checked . $target . ' /></div>
            <label class="fw-semibold" for="' . h($id) . '">' . $label . '</label>
        </div>
        ' . $output_help . '
        ' . $output_panel;
}


/**
 * The switch of a product paid on the customer's behalf, beside its tax
 * fields. While it is on "Taxable" is off and its rate and class are not
 * posted; turned off again before the save, the screen shows what they held.
 * The save of a marked product stores no tax
 * (pg_products_on_behalf_untax), so a later unmark brings nothing back,
 * which is what the sentence under the switch says.
 *
 * @return string
 */
function pg_pb_render_on_behalf_row()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');

    $form_values = pg_pb_form_values();
    $marked = !empty($form_values['on_behalf']);

    return pg_pb_render_switch_row(
        pg_pb_render_switch(array(
            'id'    => 'on_behalf',
            'name'  => 'on_behalf',
            'label' => lang('Paid on the customer\'s behalf'),
            'help'  => lang('Money you pay for the customer and pass on without earning on it, such as a court fee or a customs duty.')
                . '<span id="on_behalf_note"' . ($marked ? '' : ' hidden') . '> ' . h(pg_product_on_behalf_note(array('on_behalf' => 1), false)) . '</span>',
        )) . '
        <script>
        (function () {
            var mark = document.getElementById("on_behalf");
            var taxable = document.getElementById("taxable");
            var note = document.getElementById("on_behalf_note");
            var wasOn = false;
            var apply = function () {
                note.hidden = !mark.checked;
                if (mark.checked === taxable.disabled) {
                    return;
                }
                if (mark.checked) {
                    wasOn = taxable.checked;
                }
                taxable.disabled = mark.checked;
                taxable.checked = mark.checked ? false : wasOn;
                document.querySelectorAll("#tax_rate, #tax_class").forEach(function (box) {
                    box.disabled = mark.checked;
                });
                // Opens or shuts the panel of the rate.
                taxable.dispatchEvent(new Event("change", { bubbles: true }));
            };
            mark.addEventListener("change", apply);
            apply();
        })();
        </script>');
}


/**
 * Edit Product's head under the breadcrumb (Design examples, "Record head"):
 * the cover picture, the Product Name, the Enabled and stock pills, the
 * grey line (SKU with a copy button, the price, the first parent group, the
 * last change) and the toolbar at the right. Drawn from the stored row, not
 * from a form that failed to save, so it says what the product is now.
 *
 * "View on site" opens the product on the site's catalog detail page, the
 * page the lists, the cart and the feeds link a product to
 * (pg_sw_catalog_detail_page_name()); a product another catalog page also
 * shows is opened on that one page only. No link without an address, a
 * detail page or while the product is disabled.
 *
 * @param int  $product_id
 * @param bool $recycled   in the Recycle Bin: no Duplicate
 * @param bool $has_form   the product has a product form
 * @return string
 */
function pg_pb_render_head($product_id, $recycled, $has_form)
{
    $product_id = (int) $product_id;
    $row = db_item("SELECT name, short_description, enabled, price, inventory, inventory_quantity, backorder, image_name, address_name, timestamp" . pg_preorder_select_sql('products', pg_product_preorder_ready()) . "
        FROM products WHERE id = '" . $product_id . "'");

    if (!is_array($row)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_insights.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $group = db_value("SELECT product_groups.name FROM products_groups_xref
        INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
        WHERE products_groups_xref.product = '" . $product_id . "'
        ORDER BY product_groups.id ASC LIMIT 1");

    $page = (!empty($row['enabled']) && (trim((string) $row['address_name']) !== '') && function_exists('pg_sw_catalog_detail_page_name'))
        ? pg_sw_catalog_detail_page_name()
        : '';

    $sku = (string) $row['name'];
    // '' for a deleted file: the box stands there, not a broken picture.
    $image = pg_product_picture_shown($row['image_name']);

    $toolbar = pg_screen_toolbar(array(
        'secondary' => array(
            // duplicate_product.php refuses a product in the Recycle Bin: the
            // copy would be a live product made from one thrown away.
            ($recycled
                ? ''
                : '<a class="pg-button pg-button-ghost" href="duplicate_product.php?id=' . $product_id . get_token_query_string_field() . '"><i class="bi bi-copy" aria-hidden="true"></i>' . lang('Duplicate') . '</a>'),
            ($has_form
                ? '<a class="pg-button pg-button-ghost" href="view_fields.php?product_id=' . $product_id . '"><i class="bi bi-ui-checks" aria-hidden="true"></i>' . lang('Product Form') . '</a>'
                : ''),
            (($page !== '')
                ? '<a class="pg-button pg-button-ghost" href="' . h(PATH . encode_url_path($page) . '/' . encode_url_path(trim((string) $row['address_name']))) . '" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' . lang('View on site') . '</a>'
                : ''),
        ),
    ));

    return pg_record_head(array(
        'part' => true,
        'id' => 'pg_pb_head_title',
        'title' => (trim((string) $row['short_description']) !== '') ? (string) $row['short_description'] : $sku,
        'pills' => pg_product_insights_head_pills($row),
        'media' => ($image !== '')
            ? '<img class="pg-pb-head-cover" src="' . h(pg_product_picture_url($image, PATH)) . '" alt="" />'
            : '<span class="pg-icon-tile pg-pb-head-cover" aria-hidden="true"><i class="bi bi-box-seam"></i></span>',
        'meta' => array(
            '<span id="pg_pb_head_sku" class="pg-tabular">' . h($sku) . '</span><span class="pg-copy">' . pg_copy_button($sku, lang('Copy the Product ID / SKU'), 'pg_pb_head_sku') . '</span>',
            '<span class="pg-tabular">' . pg_format_money(((int) $row['price']) / 100, BASE_CURRENCY_SYMBOL) . '</span>',
            h((string) $group),
            ((int) $row['timestamp'] > 0)
                ? '<span data-pg-records-time>' . h(lang(array('string' => 'last changed {var:1}', 'vars' => array(get_relative_time(array('timestamp' => (int) $row['timestamp'], 'format' => 'plain_text', 'mid_sentence' => true)))))) . '</span>'
                : '',
        ),
        'actions' => $toolbar,
    ));
}

/**
 * Edit Product's Performance card, the first section: its title, the
 * period's segmented control and skeleton rows. product_insights.js asks
 * the product_insights action for the figures once the page has opened and
 * puts the body it answers in place; the card writes nothing and is no part
 * of Save.
 *
 * @param int $product_id
 * @return string
 */
function pg_pb_render_insights_card($product_id)
{
    $periods = array('30d' => lang('30 days'), '12m' => lang('12 months'), 'all' => lang('All'));
    $seg = '';

    foreach ($periods as $period => $label) {
        $seg .= '<button type="button" class="pg-seg-item" data-pg-pi-period="' . $period . '" aria-pressed="' . (($period === '30d') ? 'true' : 'false') . '">' . h($label) . '</button>';
    }

    $cell = '<div class="pg-figure-grid-cell"><span class="placeholder col-6"></span><span class="placeholder placeholder-lg col-8 mt-2"></span></div>';

    return '
                    <div class="col-12 mb-7" id="pg_pb_sec_insights">
                        <section class="card pg-pi-card" id="pg_pi_card" data-product="' . (int) $product_id . '" data-failed="' . h(lang('The figures could not be read. Try again.')) . '" data-retry="' . h(lang('Try again')) . '" aria-labelledby="pg_pi_title">
                            <div class="card-header bg-reset border-0 d-flex flex-wrap align-items-center gap-3">
                                <i class="bi bi-graph-up-arrow fg-primary" aria-hidden="true"></i>
                                <span class="h5 mb-0 fg-primary fw-bold" id="pg_pi_title">' . lang('Performance') . '</span>
                                <div class="pg-seg ms-auto" role="group" aria-label="' . h(lang('Period')) . '">' . $seg . '</div>
                            </div>
                            <div class="pg-pi-body" aria-live="polite" aria-busy="true"><div class="pg-figure-grid placeholder-glow">' . str_repeat($cell, 4) . '</div></div>
                        </section>
                    </div>';
}

/**
 * Styles the v2 screens need that Bootstrap 5.3 has no utility for.
 *
 * Kept to the minimum and kept in one function so both screens stay identical:
 * a dashed border, the sticky nav's active state, and the image cover badge.
 * Everything else on these screens is stock Bootstrap.
 *
 * @return string
 */
function pg_pb_render_styles()
{
    // The rows of "Variants to Create" as table rows, where the six columns
    // have room.
    $table_row =
        '.pg-pb-vtable { display: table; }
        .pg-pb-vtable > thead { display: table-header-group; }
        .pg-pb-vtable > tbody { display: table-row-group; }
        .pg-pb-vtable .pg-pb-variant,
        .pg-pb-vtable .pg-pb-adv-row:not(.d-none) { display: table-row; }
        .pg-pb-vtable .pg-pb-variant > td,
        .pg-pb-vtable .pg-pb-adv-row > td { display: table-cell; }
        .pg-pb-vtable > tbody > tr { border-bottom-width: 0; }
        .pg-pb-cell-label { display: none; }
        /* Without a floor the strip stood one tile a line and the
           price box shrank to its first digit. */
        .pg-pb-vtable .pg-pb-strip { min-width: 5.125rem; }
        .pg-pb-vtable .pg-pb-variant > td:first-child { min-width: 8rem; }
        .pg-pb-vtable .input-group:has(> .pg-pb-v-price) { min-width: 6.5rem; }';

    return
        '<style>@layer custom {
            .border-dashed { border-style: dashed !important; }

            /* The rule that keeps a heading clear of the header now lives in
               backend.src.css beside the one the settings screen uses: both
               screens need the same offset for the same reason, and two copies
               drifted -- this one was 3.3rem against a 50px header, which left
               three pixels of air. */

            /* Active section in the sticky nav. list-group-item-action has no
               "current" state of its own that survives without an href match. */
            /* Wireframe previews. Grey bars, not a copy of the storefront —
               see pg_pb_render_preview(). Sized to the side column: the point is
               "what will a visitor see roughly", not a rendering. */
            /* Attribute name tokens under the SKU and description
               templates. A .btn does not wrap, so a long attribute name made
               one pill wider than its column and the page scrolled sideways. */
            .pg-pb-token {
                white-space: normal;
                border-radius: 1rem;
                max-width: 100%;
                overflow-wrap: anywhere;
                text-align: start;
            }
            .pg-pb-wf-caption {
                font-size: .7rem;
                text-transform: uppercase;
                letter-spacing: .04em;
                color: var(--pg-fg-2);
                margin-bottom: .25rem;
            }
            .pg-pb-wf-box {
                border: 1px solid var(--pg-border-color);
                border-radius: var(--pg-radius);
                padding: .4rem;
                background: var(--pg-bg-1);
            }
            /* The catalog card is capped rather than filling the column. Its
               image is 4:3, so every pixel of width costs three quarters of a
               pixel of height, and in a wider column the sketch grew into the
               largest thing on the screen — which is backwards for a thumbnail
               of a thumbnail. The other two wireframes are mostly text and use
               the full width. */
            .pg-pb-wf-card {
                max-width: 11rem;
            }
            .pg-pb-wf-image {
                aspect-ratio: 4 / 3;
                border-radius: calc(var(--pg-radius) - .125rem);
                background: var(--pg-bg-2) center / cover no-repeat;
                display: flex;
                align-items: center;
                justify-content: center;
                color: var(--pg-fg-2);
                font-size: 1.5rem;
                margin-bottom: .4rem;
                overflow: hidden;
            }
            .pg-pb-wf-image-sm {
                width: 3.6rem;
                aspect-ratio: 1;
                margin-bottom: 0;
                font-size: 1rem;
            }
            /* An image was chosen, so the placeholder glyph goes away. */
            .pg-pb-wf-image.has-image i { display: none; }
            .pg-pb-wf-line {
                font-size: .78rem;
                line-height: 1.3;
                margin-bottom: .25rem;
                word-break: break-word;
            }
            .pg-pb-wf-line:last-child { margin-bottom: 0; }
            /* The bar is what a line looks like before anything is typed. */
            .pg-pb-wf-bar {
                height: .5rem;
                border-radius: 1rem;
                background: var(--pg-bg-2);
                margin: .25rem 0;
            }
            .pg-pb-wf-line .pg-pb-wf-bar:nth-child(2) { width: 70%; }
            .pg-pb-wf-block .pg-pb-wf-bar:nth-child(2) { width: 85%; }
            .pg-pb-wf-block .pg-pb-wf-bar:nth-child(3) { width: 60%; }
            /* Stands for the attribute dropdowns on the product page. Shaped
               like a select — border, caret, fixed-ish width — rather than
               drawn as a list of every combination, which is not what that page
               shows and would not fit here either. */
            .pg-pb-wf-select {
                display: inline-flex;
                align-items: center;
                justify-content: space-between;
                gap: .25rem;
                min-width: 0;
                max-width: 7rem;
                font-size: .62rem;
                padding: .1rem .35rem;
                border: 1px solid var(--pg-border-color);
                border-radius: calc(var(--pg-radius) - .15rem);
                background: var(--pg-bg-body);
                color: var(--pg-fg-2);
            }
            .pg-pb-wf-select i {
                font-size: .55rem;
                flex-shrink: 0;
            }
            /* Search result. Sketched, not pixel-copied: the colours come from
               the theme so it reads in dark mode, and the point is the shape —
               URL line, one blue title, two lines of description. */
            .pg-pb-serp-url {
                font-size: .68rem;
                color: var(--pg-fg-2);
                margin-bottom: .15rem;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .pg-pb-serp-title {
                font-size: .82rem;
                line-height: 1.25;
                color: var(--pg-link-color);
                margin-bottom: .2rem;
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
                word-break: break-word;
            }
            .pg-pb-serp-desc {
                font-size: .72rem;
                line-height: 1.35;
                color: var(--pg-fg-2);
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
                word-break: break-word;
            }
            /* Placeholder bars keep their own height inside a clamped box. */
            .pg-pb-serp-title .pg-pb-wf-bar { width: 80%; margin: .2rem 0; }
            .pg-pb-serp-desc .pg-pb-wf-bar:nth-child(2) { width: 65%; }
            /* The block stands for the details tab on the product page. It is
               labelled even while empty, so the operator can see what that part
               of the page is before deciding whether to fill it in. */
            .pg-pb-wf-blocklabel {
                font-size: .65rem;
                text-transform: uppercase;
                letter-spacing: .04em;
                color: var(--pg-fg-2);
                border-bottom: 1px solid var(--pg-border-color);
                padding-bottom: .15rem;
                margin-bottom: .3rem;
            }
            #pg_pb_wf_details {
                font-size: .7rem;
                line-height: 1.35;
                color: var(--pg-fg-2);
                display: -webkit-box;
                -webkit-line-clamp: 3;
                -webkit-box-orient: vertical;
                overflow: hidden;
                word-break: break-word;
            }

' . pg_pb_render_image_picker_css() . '

            /* The support chat bubble is a third-party component pinned to the
               bottom-right of the viewport by output_footer(), and it draws over
               anything the page pins there. The save button is pinned there, so
               the bar keeps a lane clear rather than fighting it with z-index —
               winning that fight would just bury the chat button instead.

               The reservation applies at every width: the content column is
               centred, so even on a 1400px screen its right edge is closer to
               the viewport edge than the bubble is wide. */
            #pg_pb_summary { padding-right: 5rem; }

            /* The picture strip of a variant row; its tiles are look A recipes
               (backend.src.css "variant strip"). */
            .pg-pb-strip { display: flex; flex-wrap: wrap; gap: .375rem; align-items: center; padding-top: .375rem; }

            /* Variant table. Its wrapper is asked for the width, not the
               window: the preview and the Assistant column take their share
               of the same window. A row is a small card of labelled fields;
               it becomes a table row where the six columns have room. */
            #pg_pb_matrix_wrapper { container: pgpbvariants / inline-size; }
            .pg-pb-vtable,
            .pg-pb-vtable > tbody,
            .pg-pb-vtable .pg-pb-adv-row:not(.d-none),
            .pg-pb-vtable .pg-pb-adv-row > td { display: block; }
            .pg-pb-vtable > thead { display: none; }
            .pg-pb-vtable .pg-pb-variant { display: grid; grid-template-columns: minmax(0, 1fr); }
            .pg-pb-vtable .pg-pb-variant > td { display: block; min-width: 0; }
            .pg-pb-vtable > tbody > tr { border-bottom: 2px solid var(--pg-border-color); }
            .pg-pb-vtable .pg-pb-variant:has(+ .pg-pb-adv-row:not(.d-none)) { border-bottom-width: 0; }
            .pg-pb-cell-label { display: block; }
            @container pgpbvariants (min-width: 26rem) {
                .pg-pb-vtable .pg-pb-variant { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                .pg-pb-vtable .pg-pb-variant > td:first-child,
                .pg-pb-vtable .pg-pb-variant > td:last-child { grid-column: 1 / -1; }
            }
            @container pgpbvariants (min-width: 56rem) {
                ' . $table_row . '
            }
            /* A browser without container queries asks the window. */
            @supports not (container-type: inline-size) {
                @media (min-width: 1024px) {
                    ' . $table_row . '
                }
            }
            /* The fields of a row\'s Advanced Settings: as many a line as
               fit, their boxes on one line when a label wraps. */
            .pg-pb-adv-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(min(11rem, 100%), 1fr));
                gap: 1rem;
                align-items: end;
            }
            .pg-pb-adv-wide { grid-column: 1 / -1; }

            /* How many fields share a row from 768px up is the shared rule of
               the add and edit screens (pg-measure-edit, backend.src.css).
               It leaves phones out: two halves (col-6 lg:col-3) in a row
               under 19.5rem stand one under the other here. */
            @media (max-width: 767.98px) {
                .order-1 .card-body .row > .col-6[class*=":col-3"] { min-width: min(100%, (19.5rem - 100%) * 999); }
            }

            /* The box a switch opens stands in the page\'s flow, and its
               arrow reaches .5rem above it: that much room, or the arrow
               covers the switch\'s label. */
            .collapse.popover.bs-popover-bottom { margin-top: .5rem; }

            /* Price rules: one small input group per option, wrapping. The
               value box is sized for a price ("12,345.00"), the unit select
               for a symbol. */
            .pg-pb-pr-option { width: auto; max-width: 100%; flex-wrap: nowrap; }
            /* A long option label wraps in its box instead of pushing the
               value past the card. */
            .pg-pb-pr-option > .input-group-text:first-child {
                flex: 0 1 auto;
                min-width: 0;
                white-space: normal;
                overflow-wrap: anywhere;
                text-align: start;
            }
            /* On a phone a label with no room beside the value takes the line
               above it; a short one stays beside it. */
            @media (max-width: 575.98px) {
                .pg-pb-pr-option { flex-wrap: wrap; }
            }
            /* The combinations a long option label is part of. */
            #pg_pb_combo_preview .badge {
                max-width: 100%;
                white-space: normal;
                overflow-wrap: anywhere;
                text-align: start;
            }
            .pg-pb-pr-option .pg-pb-pr-value { width: 6.5rem; flex: 0 0 auto; text-align: right; }
            .pg-pb-pr-option .pg-pb-pr-unit { width: 4.25rem; flex: 0 0 auto; }
            .pg-pb-pr-mode { width: auto; }
            .pg-pb-v-formula { font-variant-numeric: tabular-nums; }
        }</style>';
}


/**
 * Mark options as selected in an already-rendered <option> list.
 *
 * The option builders in functions.php take a single selected id, which is all
 * a dropdown needs. A product sits in several groups and ships to several
 * zones, so those are multi-selects and the answer is a list. Marking the
 * markup afterwards keeps this out of the shared builders, which every other
 * screen relies on.
 */
function pg_pb_mark_selected($options_html, $selected)
{
    if (!is_array($selected) or !$selected) {
        return $options_html;
    }

    foreach ($selected as $value) {
        $value = (string) $value;

        // Only untouched options — an option the builder already marked must
        // not gain a second attribute.
        $options_html = preg_replace(
            '/<option value="' . preg_quote($value, '/') . '"(?![^>]*selected)/',
            '<option value="' . h($value) . '" selected="selected"',
            $options_html,
            1);
    }

    return $options_html;
}
/**
 * Zone multi-select options.
 *
 * $default_all belongs on a creation screen only.
 *
 * An empty zone list does not mean "no restriction" — it means the product
 * ships nowhere. get_valid_zones_for_order_items() (functions.php) intersects
 * the zone lists of everything in the cart, and intersecting with an empty set
 * empties the result, so one product with no zones blocks shipping for the
 * whole order. Starting a new product with none ticked hands the operator a
 * product that cannot be delivered, with nothing on screen saying so.
 *
 * On an edit screen the flag must stay off: there, empty means the operator
 * emptied it.
 *
 * @param array $selected_ids
 * @param bool  $default_all  tick everything when nothing is selected
 * @return string
 */
function pg_pb_render_zone_options($selected_ids = array(), $default_all = FALSE)
{
    $output = '';
    $all    = ($default_all && !$selected_ids);

    foreach (pg_pb_zones() as $zone) {
        $selected = ($all || in_array((int) $zone['id'], $selected_ids)) ? ' selected="selected"' : '';
        $output .= '<option value="' . h($zone['id']) . '"' . $selected . '>' . h($zone['name']) . '</option>';
    }

    return $output;
}


/* ------------------------------------------------------------------ *
 * Variant set listing
 * ------------------------------------------------------------------ */

/**
 * The "Variant Sets" half of view_products.php.
 *
 * It was its own screen (view_products2.php) and is now a mode of the product
 * list, because they answer the same question — "what is in my catalog" — and
 * two addresses for that meant the operator had to know which one they were on
 * before they could read the page. The choice is remembered per session, so
 * coming back from an edit lands where they were.
 *
 * Kept as a function rather than an include so there is no second entry point:
 * a file that renders a full page is reachable by typing its name, whatever the
 * menu says.
 */
function pg_pb_variant_sets_screen()
{
    global $user;

    $liveform = new liveform('view_products');



    /* ------------------------------------------------------------------ *
     * Filters
     * ------------------------------------------------------------------ */

    // Remembered per user, the same way the other list screens do it, so coming
    // back from an edit does not drop the filter the operator was working with.
    foreach (array('status', 'parent') as $filter_key) {
        // One value only: trim() of ?status[]=x is a TypeError on PHP 8.
        if (isset($_GET[$filter_key]) && is_scalar($_GET[$filter_key])) {
            $_SESSION['software']['ecommerce']['view_products2'][$filter_key] = trim((string) $_GET[$filter_key]);
        }
    }

    $filter_status = isset($_SESSION['software']['ecommerce']['view_products2']['status'])
        ? ($_SESSION['software']['ecommerce']['view_products2']['status'] ?? '')
        : '';

    $filter_parent = isset($_SESSION['software']['ecommerce']['view_products2']['parent'])
        ? (int) ($_SESSION['software']['ecommerce']['view_products2']['parent'] ?? '')
        : 0;

    $where = "product_groups.display_type = 'select'";

    // A set in the Recycle Bin is not listed, and a variant in the bin is not
    // counted in its set: deleting here sends them there, and the Catalog
    // Manager's bin is where they are restored or deleted for good.
    $live_sets_sql = '';
    $live_variants_sql = '';

    if (pg_catalog_bin_ready()) {
        $live_sets_sql = " AND (product_groups.recycled = '0')";
        $live_variants_sql = " AND (products.recycled = '0')";
    }

    $where .= $live_sets_sql;

    if ($filter_status === 'enabled') {
        $where .= " AND product_groups.enabled = '1'";
    } elseif ($filter_status === 'disabled') {
        $where .= " AND (product_groups.enabled = '' OR product_groups.enabled = '0')";
    }

    if ($filter_parent) {
        $where .= " AND product_groups.parent_id = '" . $filter_parent . "'";
    }

    $filters_active = ($filter_status !== '' || $filter_parent !== 0);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_list.php');

    // The sort is kept in the session under the list's own name, so the
    // products list beside it keeps its own.
    $list_columns = pg_variant_set_list_columns();
    $sort_columns = pg_list_table_printed_sort_columns($list_columns);
    $sort_default = array('sort' => 'last_modified', 'order' => 'desc');
    $list_state = pg_list_state(PG_VARIANT_SET_LIST, $sort_columns, $sort_default);


    /* ------------------------------------------------------------------ *
     * Data
     * ------------------------------------------------------------------ */

    // Variant sets with their product counts and price span in one pass. Counting
    // per row in PHP would run two queries per set.
    $sets = db_items(
        "SELECT
            product_groups.id,
            product_groups.name,
            product_groups.enabled,
            product_groups.short_description,
            product_groups.image_name,
            product_groups.address_name,
            product_groups.parent_id,
            product_groups.timestamp,
            parent_group.name AS parent_name,
            user.user_username AS username,
            COUNT(products.id) AS variant_count,
            MIN(products.price) AS min_price,
            MAX(products.price) AS max_price
        FROM product_groups
        LEFT JOIN product_groups AS parent_group ON product_groups.parent_id = parent_group.id
        LEFT JOIN user ON product_groups.user = user.user_id
        LEFT JOIN products_groups_xref ON products_groups_xref.product_group = product_groups.id
        LEFT JOIN products ON (products_groups_xref.product = products.id)" . $live_variants_sql . "
        WHERE $where
        GROUP BY
            product_groups.id,
            product_groups.name,
            product_groups.enabled,
            product_groups.short_description,
            product_groups.image_name,
            product_groups.address_name,
            product_groups.parent_id,
            product_groups.timestamp,
            parent_group.name,
            user.user_username
        ORDER BY product_groups.timestamp DESC");

    // Which attributes each set varies on. One query for all of them; attaching it
    // per row would be a query per set.
    $attribute_labels = array();

    $attribute_rows = db_items(
        "SELECT
            product_groups_attributes_xref.product_group_id,
            product_attributes.name
        FROM product_groups_attributes_xref
        INNER JOIN product_groups ON product_groups_attributes_xref.product_group_id = product_groups.id
        LEFT JOIN product_attributes ON product_groups_attributes_xref.attribute_id = product_attributes.id
        WHERE product_groups.display_type = 'select'
        ORDER BY product_groups_attributes_xref.sort_order");

    foreach ($attribute_rows as $attribute_row) {
        if ($attribute_row['name'] != '') {
            $attribute_labels[$attribute_row['product_group_id']][] = $attribute_row['name'];
        }
    }

    // Parent groups that actually hold a variant set, so the filter never offers a
    // choice that returns nothing.
    $parent_options = db_items(
        "SELECT DISTINCT
            parent_group.id,
            parent_group.name
        FROM product_groups
        INNER JOIN product_groups AS parent_group ON product_groups.parent_id = parent_group.id
        WHERE (product_groups.display_type = 'select')" . $live_sets_sql . "
        ORDER BY parent_group.name");


    /* ------------------------------------------------------------------ *
     * Rows
     * ------------------------------------------------------------------ */

    // Every set is printed: the list table driver sorts and searches them in
    // the browser (browser mode) and keeps a heading's sort in the session.
    // The bulk buttons post the selected ids as group_ids[] through the one
    // POST form (variant_set_action.php); no row holds a form of its own.
    $list_rows = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    foreach (pg_product_rows_pictures_shown($sets) as $set) {
        $list_rows[] = array(
            'id' => (int) $set['id'],
            'cells' => pg_variant_set_list_cells($set, $attribute_labels[$set['id']] ?? array()),
        );
    }

    $list = pg_list_table_printed(array(
        'list' => PG_VARIANT_SET_LIST,
        'records' => 'product_group',
        'columns' => $list_columns,
        'levels' => $list_state['sorts'],
        'rows' => $list_rows,
        'ids_field' => 'group_ids[]',
    ));

    // The list is printed only when it has rows: the empty states below say
    // why there is none, and a second "nothing here" in the list reads as a
    // fault.
    $output_table = '';

    if ($sets) {
        $output_table =
            '<form name="form" action="variant_set_action.php" method="post" class="disable_shortcut">
                ' . get_token_field() . '
                <input type="hidden" name="action" />
                <input type="hidden" name="status" />
                ' . pg_list_table_html($list['source'], $list['page'], lang('Variant Sets'),
                    '<button type="button" class="btn btn-sm btn-solid theme-secondary pg-vs-status" data-pg-vs-status="enabled"><i class="bi bi-toggle-on me-1" aria-hidden="true"></i>' . lang('Enable Selected') . '</button>
                    <button type="button" class="btn btn-sm btn-solid theme-secondary pg-vs-status" data-pg-vs-status="disabled"><i class="bi bi-toggle-off me-1" aria-hidden="true"></i>' . lang('Disable Selected') . '</button>
                    <button type="button" value="Delete Selected" class="btn btn-sm btn-solid theme-danger" data-confirm-content="' . h(pg_catalog_bin_ready() ? lang('Move the selected variant sets and all of their products to the Recycle Bin? They can be restored from the Recycle Bin in the Catalog Manager.') : lang('Delete the selected variant sets and all of their products? This cannot be undone.')) . '"><i class="bi bi-trash me-1" aria-hidden="true"></i>' . lang('Delete') . '</button>') . '
            </form>';
    }

    // Two different empty states. "You have not made one yet" and "your filter
    // matched nothing" need different answers, and offering "create one" to
    // somebody who just filtered is unhelpful.
    $output_empty = '';

    if (!$sets) {

        if ($filters_active) {
            $output_empty =
                '<div class="p-7">' .
                pg_pb_render_empty_state(
                    'bi-funnel',
                    lang('No results'),
                    lang('No variant set matches the current filters.')) . '
                </div>';
        } else {
            $output_empty =
                '<div class="p-7">' .
                pg_pb_render_empty_state(
                    'bi-diagram-3',
                    lang('Variant Sets'),
                    lang('No variant sets yet. Create a product and tick two or more attribute options to make one.'),
                    'add_product.php',
                    lang('Create')) . '
                </div>';
        }
    }


    /* ------------------------------------------------------------------ *
     * Filter controls
     * ------------------------------------------------------------------ */

    $status_options = array(
        ''         => lang('All'),
        'enabled'  => lang('Enabled'),
        'disabled' => lang('Disabled'),
    );

    $output_status_options = '';

    foreach ($status_options as $value => $status_label) {
        $selected = ($filter_status === (string) $value) ? ' selected="selected"' : '';
        $output_status_options .= '<option value="' . h($value) . '"' . $selected . '>' . h($status_label) . '</option>';
    }

    $output_parent_options = '<option value="0">' . lang('All') . '</option>';

    foreach ($parent_options as $parent_option) {
        $selected = ($filter_parent === (int) $parent_option['id']) ? ' selected="selected"' : '';
        $output_parent_options .= '<option value="' . h($parent_option['id']) . '"' . $selected . '>' . h($parent_option['name']) . '</option>';
    }


    /* ------------------------------------------------------------------ *
     * Output
     * ------------------------------------------------------------------ */

    echo
    pg_page_shell(array(
        'title'         => lang('Variant Sets'),
        'extra classes' => 'products',
        'icon'          => 'store',
        'heading'       => lang('Variant Sets'),
        'heading_description' => lang('Product groups that present several forms of the same product as one catalog item.'),
        'cancel'        => array('enable' => 'true', 'url' => 'view_products.php?mode=products', 'title' => lang('All Products')),
        'breadcrumb'    => array(
            // ?mode=products is required, not tidy: without it the session sends
            // the operator straight back here and the breadcrumb becomes a loop.
            array('label' => lang('All Products'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php?mode=products'),
            array('label' => lang('Variant Sets'))),
    )) . '<main id="content" class="container-fluid">' .
    pg_pb_render_styles() . '
        <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '

                <!-- The filters sit at the right end of the toolbar. A GET form so the
                     URL is shareable and the back button behaves; the choice is
                     also kept in the session. -->
                ' . pg_screen_toolbar(array(
                    'primary' => array('label' => lang('Create'), 'url' => 'add_product.php', 'icon' => 'bi-plus-circle'),
                    'search'  => array(
                        pg_list_table_search_box(PG_VARIANT_SET_LIST),
                        pg_list_sort_menu('view_products.php', $sort_columns, $list_state['sorts'], $sort_default, array('mode' => 'variant_sets'), PG_VARIANT_SET_LIST),
                        '<form id="search_form" action="view_products.php?mode=variant_sets" method="get" class="pg-toolbar-filter disable_shortcut">
                        <div class="input-group input-group-sm w-auto flex-nowrap">
                            <label class="input-group-text" for="status" title="' . h(lang('Enabled')) . '"><i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Enabled')) . '</span></label>
                            <select id="status" aria-label="' . h(lang('Enabled')) . '" name="status" class="form-control form-control-sm w-auto" onchange="this.form.submit()">' . $output_status_options . '</select>
                            <select id="parent" aria-label="' . h(lang('Parent Product Group')) . '" name="parent" class="form-control form-control-sm w-auto" onchange="this.form.submit()">' . $output_parent_options . '</select>
                            ' . ($filters_active
                                ? '<a class="btn btn-outline theme-secondary no-submit" href="view_products.php?mode=variant_sets&amp;status=&amp;parent=0" title="' . h(lang('Clear Filters')) . '" aria-label="' . h(lang('Clear Filters')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></a>'
                                : '') . '
                        </div>
                        <noscript><button type="submit" class="btn btn-sm btn-outline theme-secondary">' . h(lang('Apply')) . '</button></noscript>
                    </form>'),
                )) . '

                <div class="card my-7">
                    <div class="card-body p-0 position-relative">
                        ' . $output_empty . '
                        ' . $output_table . '
                    </div>
                </div>
            </div>
        </div>
    <script>
    (function ($) {
        "use strict";

        /* "Delete Selected" is handled by the shared button router in
           backend.src.js: it sets document.form.action to "delete", confirms with
           data-confirm-content and submits. Enable and disable are not in that
           router\'s list, so they are wired here — same form, same single endpoint,
           just one extra hidden field. */
        $(document).on("click", ".pg-vs-status", function () {

            document.form.action.value  = "status";
            document.form.status.value  = $(this).attr("data-pg-vs-status");
            document.form.submit();
        });

    }(jQuery));
    </script>
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . '
' .
    output_footer();

    $liveform->remove_form();
}


/* ------------------------------------------------------------------ *
 * The product screen
 * ------------------------------------------------------------------ */

/**
 * Whether this save carries the bundle card: only the edit screen draws it,
 * and only once the bundle schema is in place.
 *
 * @param int $product_id
 * @return bool
 */
function pg_pb_bundle_posted($product_id)
{
    return ((int) $product_id > 0) && isset($_POST['bundle_card']) && pg_bundles_ready();
}


/**
 * The bundle contents posted by the card, as rows for
 * pg_bundle_items_normalize().
 *
 * @return array
 */
function pg_pb_bundle_items_posted()
{
    $ids        = (isset($_POST['bundle_item_product_id']) && is_array($_POST['bundle_item_product_id'])) ? $_POST['bundle_item_product_id'] : array();
    $quantities = (isset($_POST['bundle_item_quantity']) && is_array($_POST['bundle_item_quantity'])) ? $_POST['bundle_item_quantity'] : array();
    $items      = array();

    foreach (array_values($ids) as $index => $product_id) {
        $quantities_list = array_values($quantities);

        $items[] = array(
            'product_id' => is_scalar($product_id) ? (int) $product_id : 0,
            'quantity'   => (isset($quantities_list[$index]) && is_scalar($quantities_list[$index])) ? (int) $quantities_list[$index] : 1,
        );
    }

    return $items;
}


/**
 * Why a typed bundle discount cannot be stored, '' when it can (empty is no
 * discount). It reads what pg_bundle_discount_bp_from_input() reads; that
 * one answers 0 for the rest, which would sell the bundle at the full sum.
 *
 * @param mixed $value
 * @return string the translated sentence
 */
function pg_pb_bundle_discount_problem($value)
{
    $text = is_scalar($value) ? trim((string) $value) : false;

    if ($text === '') {
        return '';
    }

    $figure = ($text === false) ? '' : str_replace(',', '.', trim((string) preg_replace('/^\s*%|%\s*$/', '', $text, 1)));

    if (is_numeric($figure) && ((float) $figure >= 0) && ((float) $figure <= 100)) {
        return '';
    }

    return lang(array('string' => '{var:1} must be between {var:2} and {var:3}.', 'vars' => array(lang('Discount on the Sum (%)'), 0, 100)));
}


/**
 * Why the bundle card posted with this save is refused, '' when it is not
 * (or the card was not posted, or the switch is off): a product inside
 * another bundle switched on, even with no contents yet, would make a
 * bundle in a bundle; otherwise the contents are checked, and a refused
 * component is named, so a bundle of several products says which one to
 * take out. Before that, whether or not the card was posted: a product a
 * bundle holds is not switched to what a bundle cannot sell.
 *
 * @param int $product_id
 * @return string the translated message, HTML
 */
function pg_pb_bundle_post_problem($product_id)
{
    $refusal = pg_bundle_part_refusal($product_id, array(
        'gift_card'            => empty($_POST['gift_card']) ? '0' : '1',
        'recurring'            => empty($_POST['recurring']) ? '0' : '1',
        'grant_private_access' => empty($_POST['grant_private_access']) ? '0' : '1',
        'selection_type'       => $_POST['selection_type'] ?? ''));

    if ($refusal !== '') {
        return h($refusal);
    }

    if (!pg_pb_bundle_posted($product_id) || empty($_POST['bundle'])) {
        return '';
    }

    // The discount box is on the screen only while the price is the sum.
    if (isset($_POST['bundle_pricing']) && ($_POST['bundle_pricing'] === 'sum')) {
        $problem = pg_pb_bundle_discount_problem(isset($_POST['bundle_discount']) ? $_POST['bundle_discount'] : '');

        if ($problem !== '') {
            return h($problem);
        }
    }

    $problem = pg_bundle_switch_on_problem(
        (string) db_value("SELECT bundle FROM products WHERE id = '" . (int) $product_id . "'") === '1',
        pg_bundle_is_component($product_id));

    if ($problem !== '') {
        return lang($problem);
    }

    $refusal = pg_bundle_items_refusal($product_id, pg_bundle_items_normalize(pg_pb_bundle_items_posted(), $product_id));

    if ($refusal['problem'] === '') {
        return '';
    }

    if (!$refusal['product']) {
        return lang($refusal['problem']);
    }

    return h(pg_bundle_item_label($refusal['product'])) . ': ' . lang($refusal['problem']) . ' ' . lang('Take it out of the bundle before saving.');
}


/**
 * One row of the bundle contents table.
 *
 * @param int    $product_id
 * @param string $label    the product's name and code
 * @param int    $quantity
 * @return string
 */
function pg_pb_render_bundle_row($product_id, $label, $quantity)
{
    return
        '<tr>
            <td>' . h($label) . '<input type="hidden" name="bundle_item_product_id[]" value="' . (int) $product_id . '" /></td>
            <td style="width:8rem"><input type="number" min="1" max="' . PG_BUNDLE_MAX_QUANTITY . '" name="bundle_item_quantity[]" class="form-control form-control-sm" value="' . (int) $quantity . '" aria-label="' . h(lang('Quantity')) . '" /></td>
            <td class="text-end" style="width:3rem"><button type="button" class="btn btn-sm btn-outline theme-danger pg-pb-bundle-remove" title="' . h(lang('Remove')) . '" aria-label="' . h(lang('Remove')) . '"><i class="bi bi-x-lg"></i></button></td>
        </tr>';
}


/**
 * The bundle card of the edit screen: the switch, the pricing and the
 * contents. Empty on the create screen and before the bundle schema exists.
 *
 * @param string $mode       'create' or 'edit'
 * @param int    $product_id
 * @param array  $values     the stored product row
 * @return string
 */
function pg_pb_render_bundle_card($mode, $product_id, $values)
{
    if (($mode !== 'edit') || ((int) $product_id <= 0) || !pg_bundles_ready()) {
        return '';
    }

    $rows = '';
    $refused = '';
    $waits = '';
    $today = pg_preorder_today();
    $bundle_row = pg_preorder_product_row($product_id);
    $ships_from = pg_preorder_active_date($bundle_row, $today);
    $file_waits = false;

    $items = pg_bundle_items($product_id);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
    pg_event_ticket_only(array_column($items, 'product_id'));

    // Sets the stock locations hold and the shop does not sell.
    $apart = pg_bundle_parts_apart_note($items);
    $apart = ($apart !== '') ? '<div class="alert theme-info" role="status">' . $apart . '</div>' : '';

    foreach ($items as $item) {
        $label = pg_bundle_item_label($item);
        $rows .= pg_pb_render_bundle_row($item['product_id'], $label, $item['quantity']);

        // A component the rules refuse now (a product that grants private
        // access, accepted before) still sells until the next save, which is
        // refused until it is taken out: the card says which one.
        $problem = pg_bundle_component_problem($item, true);

        if ($problem !== '') {
            $refused .= '<div class="alert theme-warning" role="alert">' . h($label) . ': ' . lang($problem) . ' ' . lang('Take it out of the bundle before saving.') . '</div>';
        } elseif (($gift_note = pg_bundle_part_gift_note($item)) !== '') {
            $refused .= '<div class="alert theme-warning" role="alert">' . $gift_note . '</div>';
        }

        // A ticket of an event keeps the set out of every cart.
        if (($ticket_note = pg_event_ticket_part_note($item['product_id'])) !== '') {
            $refused .= '<div class="alert theme-warning" role="alert">' . h($label) . ': ' . h($ticket_note) . '</div>';
        }

        $part_day = pg_preorder_active_date(pg_preorder_product_row($item['product_id']), $today);
        $file_waits = $file_waits || ($part_day !== '');

        // The product the bundle waits for.
        if (($ships_from !== '') && ($waits === '') && ($part_day === $ships_from)) {
            $vars = array(h(pg_preorder_date_text($ships_from)), h($label));
            $waits = '<div class="alert theme-info" role="status">' . (pg_preorder_ships($bundle_row)
                ? lang(array('string' => 'The bundle ships from {var:1}: {var:2} is on pre-order until then.', 'vars' => $vars))
                : lang(array('string' => 'The bundle is available from {var:1}: {var:2} is on pre-order until then.', 'vars' => $vars))) . '</div>';
        }
    }

    // The file it gives has no day of its own.
    $file_note = pg_bundle_file_note($values, $file_waits);
    $waits .= ($file_note !== '') ? '<div class="alert theme-info" role="status">' . $file_note . '</div>' : '';

    // This product as a part of other bundles.
    $part_note = pg_bundle_part_note($product_id);
    $part_note = ($part_note !== '') ? '<div class="alert theme-warning" role="alert">' . $part_note . '</div>' : '';

    $price_gaps = pg_bundle_price_gaps_note($product_id);

    $pricing     = (isset($values['bundle_pricing']) && ($values['bundle_pricing'] === 'sum')) ? 'sum' : 'fixed';
    $discount_bp = isset($values['bundle_discount_bp']) ? (int) $values['bundle_discount_bp'] : 0;
    $discount    = ($discount_bp > 0) ? str_replace('.', pg_number_separators()['decimal'], rtrim(rtrim(number_format($discount_bp / 100, 2, '.', ''), '0'), '.')) : '';

    // The empty row the script copies for each product picked.
    $template = pg_pb_render_bundle_row(0, '', 1);

    return '
                    <div class="col-12" id="pg_pb_sec_bundle">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-boxes fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('Bundle') . '</span>
                            </div>
                            <div class="card-body">
                                <input type="hidden" name="bundle_card" value="1" />
                                ' . $part_note . '
                                <div class="row">
                                    ' . pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                'id'    => 'bundle',
                                                'name'  => 'bundle',
                                                'label' => lang('This product is a bundle'),
                                                'help'  => lang('Sold as one item made of other products. Its stock follows the products in it.'),
                                                'panel' =>
                                                    '<div class="col-12 md:col-6 my-1">
                                                        <label for="bundle_pricing" class="form-label">' . lang('Bundle Price') . '</label>
                                                        <select name="bundle_pricing" id="bundle_pricing" aria-describedby="bundle_pricing_help" class="form-control">
                                                            <option value="fixed"' . (($pricing === 'fixed') ? ' selected="selected"' : '') . '>' . lang('The price of this product') . '</option>
                                                            <option value="sum"' . (($pricing === 'sum') ? ' selected="selected"' : '') . '>' . lang('The sum of the products in it') . '</option>
                                                        </select>
                                                        <div class="form-text" id="bundle_pricing_help">' . lang('What the customer pays for the whole bundle.') . '</div>
                                                    </div>
                                                    <div class="col-12 md:col-3 my-1" id="pg_pb_bundle_discount_col"' . (($pricing === 'sum') ? '' : ' hidden') . '>
                                                        <label for="bundle_discount" class="form-label">' . lang('Discount on the Sum (%)') . '</label>
                                                        <input type="text" inputmode="decimal" name="bundle_discount" id="bundle_discount" class="form-control" value="' . h($discount) . '" />
                                                        <div class="invalid-feedback">' . h(pg_pb_bundle_discount_problem('-')) . '</div>
                                                    </div>
                                                    <div class="col-12 my-3">
                                                        ' . $refused . $waits . $apart . '
                                                        <div class="alert theme-info" role="status" id="pg_pb_bundle_price_gaps"' . ((($pricing === 'sum') && ($price_gaps !== '')) ? '' : ' hidden') . '>' . $price_gaps . '</div>
                                                        <div class="alert theme-warning" role="status" id="pg_pb_bundle_empty"' . (($rows === '') ? '' : ' hidden') . '>' . lang('This bundle cannot be sold until a product is added to it.') . '</div>
                                                        <table class="table table-sm align-middle mb-3" id="pg_pb_bundle_table"' . (($rows === '') ? ' hidden' : '') . '>
                                                            <thead><tr><th>' . lang('Product') . '</th><th>' . lang('Quantity') . '</th><th></th></tr></thead>
                                                            <tbody id="pg_pb_bundle_rows">' . $rows . '</tbody>
                                                        </table>
                                                        <template id="pg_pb_bundle_row_template">' . $template . '</template>
                                                        <label for="pg_pb_bundle_search" class="form-label">' . lang('Add a product') . '</label>
                                                        <input type="search" id="pg_pb_bundle_search" class="form-control" autocomplete="off" placeholder="' . h(lang('Search by name or code')) . '" data-url="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_order.php?request=search_products&q=') . '" data-self="' . (int) $product_id . '" />
                                                        <div id="pg_pb_bundle_results" class="list-group mt-1"></div>
                                                        <div class="form-text">' . lang('The stock and inventory settings above are worked out from these products when you save.') . '</div>
                                                    </div>',
                                            ))) . '
                                </div>
                            </div>
                        </div>
                    </div>
                    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/product_bundle.js?v=' . @filemtime(dirname(__FILE__) . '/assets/js/product_bundle.js') . '"></script>
';
}


/**
 * The variables the gift card e-mail replaces when the card is sent
 * (complete_order(), includes/fn/order_completion.php), in the order the
 * product screen lists them.
 *
 * @return string[]
 */
function pg_pb_gift_card_variable_names()
{
    return array('code', 'amount', 'from_name', 'recipient_email_address', 'message', 'delivery_date');
}

/**
 * The buttons under the gift card e-mail's subject and body: each shows its
 * ^^token^^ and carries the variable name in data-pg-pb-giftvar.
 *
 * @return string
 */
function pg_pb_gift_card_variable_buttons()
{
    $output = '';

    foreach (pg_pb_gift_card_variable_names() as $name) {
        $output .= '<button type="button" class="pg-pb-giftvar btn btn-sm btn-outline theme-secondary" data-pg-pb-giftvar="' . h($name) . '">^^' . h($name) . '^^</button>';
    }

    return $output;
}

/**
 * Every field of a product, drawn once.
 *
 * Creating a product and editing one are the same screen with different values
 * in the boxes, so they are the same code. Written twice they would drift, and
 * the way that failure shows up is the worst kind: a field added to one screen
 * and not the other, so a value the operator set while creating quietly
 * disappears the first time they edit.
 *
 * @param array $values current field values; empty for a new product
 * @param array $context mode ('create' or 'edit'), product_id, and the
 *                       edit-only extras the create screen has no use for
 */
function pg_pb_render_product_screen($values = array(), $context = array())
{
    global $user, $liveform;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    // One button per ^^variable^^ the gift card e-mail replaces; product_builder.js
    // inserts the token at the caret of the box the buttons sit under.
    $output_gift_card_variables = pg_pb_gift_card_variable_buttons();

    $pg_mode       = isset($context['mode']) ? $context['mode'] : 'create';
    $pg_product_id = isset($context['product_id']) ? (int) $context['product_id'] : 0;

    // A product in the Recycle Bin is shown but cannot be saved or deleted
    // here (edit_product.php refuses the write too); the way back is
    // restoring it in the Catalog Manager, so that is what the screen offers.
    $pg_recycled = ($pg_mode === 'edit') && !empty($context['recycled']);
    $pg_bin_link = '<a class="btn my-1 btn-solid theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php?view=bin"><span class="bi bi-trash3 me-3"></span><span class="pg-btn-label">' . lang('Open the Recycle Bin') . '</span></a>';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');

    // What a new product starts as. Written as values rather than as markup
    // defaults so that the create screen and the edit screen read from the same
    // place: a switch is on because a value says so, never because of which
    // file drew it.
    if ($pg_mode !== 'edit') {
        $new_defaults = pg_new_product_defaults(!empty($values['gift_card']));

        if (!$new_defaults['shippable']) {
            $values += array('shippable' => FALSE);
        }

        $values = array_merge(array(
            'commissionable' => $new_defaults['commissionable'],
            'enabled'   => TRUE,
            'taxable'   => $new_defaults['taxable'],
            'shippable' => (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING == TRUE),
            'access_when_paid' => TRUE,
        ), $values);
    }

    // Published for pg_pb_render_switch(), which is called from inside markup
    // strings and cannot see this scope.
    pg_pb_form_values($values);

    // Reads a stored value, falling back to what a new product starts with.
    // Every field goes through this so that neither screen can be given a value
    // the other one ignores.
    $v = function ($key, $default = '') use ($values) {
        return isset($values[$key]) ? $values[$key] : $default;
    };

    // Saved-score panel for the SEO card. Edit mode only: a record that is
    // still being created has nothing computed to show.
    $output_seo_badge = '';
    $output_seo_checklist = '';

    if ($pg_mode === 'edit') {
        // The caller passes the id explicitly; the loaded row carries it too,
        // and either is enough to look the structure findings up.
        $seo_record_id = (int) (isset($context['product_id']) ? $context['product_id'] : $v('id', 0));

        // seo_checked_at as well: pg_seo_row_scored() asks it first, and this
        // screen marks the record stale on every save, so without it the panel
        // would claim the score had never been calculated each time.
        $seo_row = array(
            'seo_score' => $v('seo_score', 0),
            'seo_flags' => $v('seo_flags', 0),
            'seo_checked_at' => $v('seo_checked_at', 0),
            'seo_analysis' => $v('seo_analysis'),
            'seo_analysis_current' => $v('seo_analysis_current', 0),
        );

        $output_seo_badge = '<span class="ms-auto" data-pg-seo-badge="product:' . (int) $seo_record_id . '">' . pg_seo_render_badge($seo_row) . '</span>';
        $output_seo_checklist = '
                                    <div class="col-12">
                                        ' . pg_seo_render_checklist($seo_row, 'product', $seo_record_id) . '
                                        ' . pg_seo_render_run_script() . '
                                    </div>';
    }

    // "Write with AI" beside the texts a product is described by
    // (includes/fn/ai_write.php): the model reads these fields as they are
    // in the form now, a stored product adds its groups and attributes. A
    // product in the Recycle Bin is not written, so it gets none.
    $ai_context = array(
        'short_description' => 'short_description',
        'name'              => 'name',
        'brand'             => 'brand',
        'price'             => 'price',
        'keywords'          => 'keywords',
        'full_description'  => 'full_description',
        'details'           => 'details',
        'title'             => 'title',
        'meta_description'  => 'meta_description',
    );

    $ai_button = function ($target, $field) use ($user, $pg_product_id, $pg_recycled, $ai_context) {
        if ($pg_recycled) {
            return '';
        }

        return pg_ai_write_button($user, array(
            'target'    => $target,
            'record'    => 'product',
            'record_id' => $pg_product_id,
            'field'     => $field,
            'context'   => $ai_context,
        ));
    };

    // A text that came from an accepted draft carries a marker beside its
    // label while it is as the draft left it: editing it by hand, the
    // marker's button or saving the field empty takes the mark off
    // (pg_ai_fields_marker(), assets/js/pg_ai_fields.js); the hidden
    // ai_fields input carries the list to the save. A mark whose text was
    // changed elsewhere (the API, an import) is not shown and goes with the
    // next save (pg_ai_fields_marked()). Shown whether or not this person may
    // ask for drafts: it says where the text came from. Nothing of it is
    // drawn while the column is missing.
    $ai_marks_ready = pg_ai_fields_ready('product');
    $ai_marks = $ai_marks_ready ? pg_ai_fields_marked('product', $v('ai_fields', NULL), pg_ai_fields_values('product', $values)) : array();

    $ai_marker = function ($column, $field) use ($ai_marks_ready, $ai_marks, $pg_recycled) {
        if (!$ai_marks_ready) {
            return '';
        }

        return pg_ai_fields_marker($column, $field, in_array($column, $ai_marks, TRUE), !$pg_recycled);
    };

    // The submit-form block, moved from edit_product.php (:1368-1453). It keeps
    // the ids the JavaScript in backend.src.js hooks — the field pickers, the
    // "where" selector and the add-field buttons are all driven from there, and
    // renaming anything here would quietly disconnect them.
    $output_submit_form_create_javascript = $v('pg_pb_submit_form_create_js');
    $output_submit_form_update_javascript = $v('pg_pb_submit_form_update_js');

    $output_submit_form_block = '' . '
                                                        <div class="col-12 my-1">
                                                            <label class="form-label" for="submit_form_custom_form_page_id">' . lang('Custom Form') . '</label>
                                                            ' . pg_picker_field('page_custom_form', 'submit_form_custom_form_page_id', $v('submit_form_custom_form_page_id'), array('value_attributes' => array('class' => 'collapse-if-selected', 'data-bs-target' => '#submit_form_custom_form_page_row', 'onchange' => 'product_submit_form_update_custom_form_fields()'), 'describedby' => 'submit_form_custom_form_page_id_help')) . '
                                                            <div class="form-text" id="submit_form_custom_form_page_id_help">' . lang('The form the record belongs to.') . '</div>
                                                            <script>
                                                                var pg_submit_form_fields_missing_text = "' . escape_javascript(lang('The fields of the custom form could not be loaded. The ones stored here are kept; reload the page to change them.')) . '";
                                                                product_submit_form_update_custom_form_fields();
                                                            </script>
                                                            <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="submit_form_custom_form_page_row">
                                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                                <div class="popover-body">
                                                                    <div class="row">
                                                                        <div class="col-12 my-1">
                                                                            <div class="form-field">
                                                                                <div class="switch"><input value="1" ' . ($v('submit_form_create') ? ' checked="checked"' : '') . ' id="submit_form_create" aria-describedby="submit_form_create_help" name="submit_form_create" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#submit_form_create_row" /></div>
                                                                                <label class="" for="submit_form_create">' . lang('Create Submitted Form') . '</label>
                                                                            </div>
                                                                            <div class="form-text mt-0" id="submit_form_create_help" style="padding-left:2.5em;">' . lang('The order adds a new record. With Update Submitted Form on too, only when no record fits.') . '</div>
                                                                            <div class="collapse popover  fade bs-popover-bottom p-0 mb-3" id="submit_form_create_row">
                                                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                                                <div class="popover-body">
                                                                                    <div class="row">
                                                                                        <div class="col-12 my-1">
                                                                                            <div class="alert theme-primary">' . lang(array('string'=>'Please configure the fields below that should be set when a Submitted Form is {var:1}.','vars'=>array( lang('created') ) )) . '</div>
                                                                                            <div id="submit_form_create_field"></div>
                                                                                            <button type="button" onclick="product_submit_form_add_field({action: \'create\'})" class="btn btn-sm btn-solid theme-primary my-5"><span class="bi bi-plus-circle me-3"></span>' . lang('Add Field') . '</button>
                                                                                            <input type="hidden" id="last_submit_form_create_field_number" name="last_submit_form_create_field_number" value="0" />
                                                                                            <script>
                                                                                                var last_submit_form_field_number = [];                            
                                                                                                last_submit_form_field_number["create"] = 0;
                                                                                                ' . $output_submit_form_create_javascript . '
                                                                                            </script>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                        <div class="col-12 my-1">
                                                                            <div class="form-field">
                                                                                <div class="switch"><input value="1" ' . ($v('submit_form_update') ? ' checked="checked"' : '') . ' id="submit_form_update" aria-describedby="submit_form_update_help" name="submit_form_update" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#submit_form_update_row" /></div>
                                                                                <label class="" for="submit_form_update">' . lang('Update Submitted Form') . '</label>
                                                                            </div>
                                                                            <div class="form-text mt-0" id="submit_form_update_help" style="padding-left:2.5em;">' . lang('The order changes the record that fits the condition below.') . '</div>
                                                                            <div class="collapse popover  fade bs-popover-bottom p-0 mb-3" id="submit_form_update_row">
                                                                                <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                                                <div class="popover-body">
                                                                                    <div class="row">
                                                                                        <div class="col-12 my-1">
                                                                                            <div class="alert theme-primary">' . lang(array('string'=>'Please configure the fields below that should be set when a Submitted Form is {var:1}.','vars'=>array( lang('updated') ) )) . '</div>
                                                                                            <div id="submit_form_update_field"></div>
                                                                                            <button type="button" onclick="product_submit_form_add_field({action: \'update\'})" class="btn btn-sm btn-solid theme-primary my-5"><span class="bi bi-plus-circle me-3"></span>' . lang('Add Field') . '</button>
                                                                                            <input type="hidden" id="last_submit_form_update_field_number" name="last_submit_form_update_field_number" value="0" />
                                                                                            <script>
                                                                                                last_submit_form_field_number["update"] = 0;
                                                                                                ' . $output_submit_form_update_javascript . '
                                                                                            </script>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                        <div class="col-12 my-1">
                                                                            <div class="alert theme-primary">' . lang('Please specify which Submitted Form should be updated.') . '</div>
                                                                            <div class="row g-5">
                                                                                <div class="col-12 md:col-6">
                                                                                    <label class="form-label" for="submit_form_update_where_field">' . lang('Where:') . '</label>
                                                                                    <select class="form-control" id="submit_form_update_where_field" name="submit_form_update_where_field"></select>
                                                                                </div>
                                                                                <div class="col-12 md:col-6">
                                                                                    <label class="form-label" for="submit_form_update_where_value">' . lang('is equal to:') . '</label>
                                                                                    <input class="form-control" type="text" id="submit_form_update_where_value" aria-describedby="submit_form_update_where_value_help" name="submit_form_update_where_value" value="' . h($v('submit_form_update_where_value')) . '" maxlength="255">
                                                                                    <div class="form-text" id="submit_form_update_where_value_help">' . lang('A variable of the order, such as ^^order_number^^, may stand here.') . '</div>
                                                                                </div>
                                                                                <script>init_product_submit_form_update_where("' . escape_javascript($v('submit_form_update_where_field')) . '")</script>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
';

    // The editable barcode card from edit_product.php, moved rather than
    // rewritten: it already carries the JsBarcode preview, the list of codes on
    // this product, the label template editor and printing.
    //
    // Edit only. Before the product exists there is nothing to preview, list or
    // print, so the create screen keeps the plain field instead.
    // Where the product was talked about in the workspace, and the tasks
    // about it. Edit only, like the barcode card below.
    $output_workspace_card = '';

    if (($pg_mode === 'edit') && defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $workspace_button = ws_record_button($user, 'product', $pg_product_id, (string) ($values['name'] ?? ''), 'btn btn-sm btn-outline theme-secondary w-100');

        if ($workspace_button !== '') {
            $output_workspace_card = '<div class="mb-5">' . $workspace_button . '</div>';
        }
    }

    // Stock per location: the product's quantity at each location and its
    // last moves (includes/fn/stock_moves.php); '' on a site without
    // locations or for a product that tracks no inventory.
    $output_stock_moves_card = '';

    if (($pg_mode === 'edit') && function_exists('pg_schema_has') && pg_schema_has('stock_moves')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');
        $output_stock_moves_card = pg_stock_product_moves_card($pg_product_id);
    }

    // The supplier feeds carrying the product and its "Price from the feed".
    $output_supplier_feed_card = '';

    if (($pg_mode === 'edit') && function_exists('pg_schema_has') && pg_schema_has('supplier_feed_items')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_screen.php');
        $output_supplier_feed_card = pg_supplier_feed_product_card($pg_product_id);
    }

    $output_barcode_card = '';

    if (($pg_mode === 'edit') && defined('BARCODE_ENABLED') && BARCODE_ENABLED) {
        $bc_row = db_item(
            "SELECT barcode, barcode_type FROM product_barcodes WHERE product_id = '" . e($pg_product_id) . "' LIMIT 1");
        $bc_value = $bc_row['barcode']      ?? '';
        $bc_type  = $bc_row['barcode_type'] ?? BARCODE_DEFAULT_TYPE;

        // The product as it is stored, not as a refused save left the form.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_label.php');
        $bc_label = pg_product_label_data(array($pg_product_id));
        $bc_label = $bc_label[(int) $pg_product_id] ?? array();

        $output_barcode_card =
            '<div class="mb-5" id="pg-barcode-card">' .
                '<div class="card" role="region" aria-labelledby="pg-barcode-card-title">' .
                    // Header: the panel's name (left, as the Preview card
                    // below names itself) + Type select (right).
                    '<div class="card-header bg-transparent border-bottom py-1 px-3 d-flex align-items-center justify-content-between gap-1">' .
                        '<div class="d-flex align-items-center gap-3">' .
                            '<i class="bi bi-upc-scan fg-primary" aria-hidden="true"></i>' .
                            '<span class="small fw-semibold" id="pg-barcode-card-title">' . lang('Barcode') . '</span>' .
                        '</div>' .
                        '<select id="pg-barcode-type" aria-label="' . h(lang('Barcode Type')) . '" class="form-control form-control-sm" style="max-width:105px;">' .
                            '<option value="CODE128"' . ($bc_type === 'CODE128' ? ' selected' : '') . '>Code 128</option>' .
                            '<option value="EAN13"'   . ($bc_type === 'EAN13'   ? ' selected' : '') . '>EAN-13</option>' .
                            '<option value="CODE39"'  . ($bc_type === 'CODE39'  ? ' selected' : '') . '>Code 39</option>' .
                            '<option value="UPC"'     . ($bc_type === 'UPC'     ? ' selected' : '') . '>UPC-A</option>' .
                        '</select>' .
                    '</div>' .
                    '<div class="card-body p-3 pt-1">' .
                        // Barcode SVG preview
                        '<div class="text-center mb-1" style="min-height:42px;">' .
                            '<svg id="pg-barcode-svg" style="max-width:100%;height:42px;"></svg>' .
                        '</div>' .
                        // Input group: pencil icon (left) + barcode input + save icon (right)
                        '<div class="input-group input-group-sm">' .
                            '<span class="input-group-text"><i class="bi bi-pencil"></i></span>' .
                            '<input type="text" id="pg-barcode-input" class="form-control font-monospace" ' .
                                'value="' . h($bc_value) . '" placeholder="' . lang('Barcode value') . '" maxlength="100" />' .
                            '<button type="button" id="pg-btn-save-barcode" class="btn btn-outline theme-primary" title="' . lang('Save') . '">' .
                                '<i class="bi bi-floppy"></i></button>' .
                        '</div>' .
                        '<div id="pg-barcode-status" class="form-text" style="min-height:1.2em;"></div>' .
                        // Bottom row: Generate | List | Print
                        '<div class="d-flex gap-1 mt-1">' .
                            '<button type="button" id="pg-btn-generate" class="btn btn-outline theme-secondary btn-sm flex-fill" title="' . lang('Generate') . '">' .
                                '<i class="bi bi-magic me-1"></i>' . lang('Generate') . '</button>' .
                            '<button type="button" id="pg-btn-barcode-list" class="btn btn-outline theme-secondary btn-sm position-relative" title="' . lang('Barcodes') . '">' .
                                '<i class="bi bi-list-ul"></i>' .
                                '<span id="pg-barcode-count" class="position-absolute top-0 start-100 translate-middle badge rounded-pill theme-primary" style="font-size:9px;display:none;"></span>' .
                            '</button>' .
                            '<button type="button" id="pg-btn-print-barcode" class="btn btn-outline theme-success btn-sm" title="' . lang('Print') . '">' .
                                '<i class="bi bi-printer"></i></button>' .
                        '</div>' .
                        // The label template is changed rarely: a link under
                        // the buttons, where the head used to hold it.
                        '<button type="button" class="btn btn-link btn-sm p-0 mt-3 fg-secondary text-nowrap" onclick="editBarcodeTemplate(window._pgBarcodeOpts)">' .
                            '<i class="bi bi-pencil-square me-1" aria-hidden="true"></i><small>' . lang('Edit Template') . '</small></button>' .
                    '</div>' .
                '</div>' .
                // Inline JS init data for this product. JSON_HEX_TAG: a name
                // holding <!--<script> would keep the browser from seeing the
                // end of this script.
                '<script>
                window._pgBarcodeOpts = {
                    productId:        ' . (int) $pg_product_id . ',
                    barcodeValue:     ' . json_encode($bc_value, JSON_HEX_TAG) . ',
                    barcodeType:      ' . json_encode($bc_type, JSON_HEX_TAG)  . ',
                    shortDescription: ' . json_encode($bc_label['short_description'] ?? '', JSON_HEX_TAG) . ',
                    sku:              ' . json_encode($bc_label['sku'] ?? '', JSON_HEX_TAG) . ',
                    price:            ' . json_encode($bc_label['price'] ?? '', JSON_HEX_TAG) . ',
                    attributes:       ' . json_encode($bc_label['attributes'] ?? '', JSON_HEX_TAG) . ',
                    unitPrice:        ' . json_encode($bc_label['unit_price'] ?? '', JSON_HEX_TAG) . ',
                    content:          ' . json_encode($bc_label['content'] ?? '', JSON_HEX_TAG) . ',
                    labelTemplate:    ' . json_encode(BARCODE_LABEL_TEMPLATE, JSON_HEX_TAG) . ',
                    productImageSrc:  ' . json_encode($bc_label['productImageSrc'] ?? '', JSON_HEX_TAG) . ',
                    apiToken:         ' . json_encode($_SESSION['software']['token'] ?? '', JSON_HEX_TAG) . '
                };
                </script>' .
            '</div>';
    }

    /* ------------------------------------------------------------------ *
     * Form
     * ------------------------------------------------------------------ */

    // The code field shows the product's own block when it has one; the site
    // default from config only fills a new product, or a stored product that
    // was saved without a block. Saving writes the block to both places (see
    // pg_pb_store_image_code_template()), so the default follows the last save.
    $image_code = pg_pb_image_code_shown($v('code'));

    // Barcodes. Nothing is rendered when the feature is off in settings, which is
    // also what the save path checks — an operator who cannot see the switch must
    // not be able to post one.
    //
    // Two controls, because the two cases are different questions. The text box is
    // the code the operator already has, printed on the box in their hand. The
    // switch is "make one up for me", which is the only sensible answer once there
    // are nine variants and nobody is going to type nine codes.
    // What ticking "Email Gift Card" actually does. The box was rendered with an
    // $output_gift_card_effects that was never assigned anywhere, so an empty <ul>
    // sat inside a grey alert and the operator was shown a blank box that appeared
    // to mean something.
    //
    // None of this is guessable from a switch: the behaviour is spread across
    // shopping_cart.php (:402), submit_order.php (:6146) and the settings.
    $output_gift_card_effects =
        '<li>' . lang('The customer is asked who the card is for and when to send it.') . '</li>'
        . '<li>' . lang('One card code is generated per item ordered, up to 100 per order line.') . '</li>'
        . '<li>' . lang('The card is worth the price paid for it.') . '</li>'
        . (defined('ECOMMERCE_GIFT_CARD_VALIDITY_DAYS') && ECOMMERCE_GIFT_CARD_VALIDITY_DAYS
            ? '<li>' . lang(array(
                'string' => 'Cards expire {var:1} days after they are sent.',
                'vars'   => array((int) ECOMMERCE_GIFT_CARD_VALIDITY_DAYS))) . '</li>'
            : '<li>' . lang('Cards do not expire. Settings can set a validity period.') . '</li>')
        . '<li>' . lang('An order made up only of gift cards cannot be paid for with a gift card.') . '</li>';

    $output_barcode_fields = '';
    $barcode_format = pg_barcode_format();

    // Create screen only. While editing, the barcode is handled by the card at
    // the top of the screen — it previews the code, lists the ones already on
    // the product and prints labels, none of which mean anything before the
    // product exists.
    //
    // The automatic switch goes with it: on an existing product the operator
    // presses Generate and sees what they got, rather than being promised a
    // code that appears somewhere after saving.
    if (($pg_mode !== 'edit') && defined('BARCODE_ENABLED') && BARCODE_ENABLED) {

        // The box is shaped by the type the store is set to: thirteen digits and a
        // numeric keypad for EAN13, twelve for UPC, anything for CODE128. Typing a
        // code that cannot be encoded produces a label that will not scan, and that
        // is discovered at the till rather than here.
        $barcode_attributes =
            ' maxlength="' . ($barcode_format['length'] ? $barcode_format['length'] : 100) . '"'
            . ($barcode_format['digits_only'] ? ' inputmode="numeric"' : '')
            . ($barcode_format['pattern'] !== '' ? ' pattern="' . h($barcode_format['pattern']) . '"' : '');

        // In the label, not under the box — the same reason as the variant panel:
        // one field taller than its neighbours drags the row out of line.
        $barcode_label = lang('Barcode')
            . (($barcode_format['hint'] !== '')
                ? ' &middot; ' . h($barcode_format['type']) . ' ' . h($barcode_format['hint'])
                : '');

        $output_barcode_fields =
            '<div class="col-12 md:col-4 my-3" id="pg_pb_barcode_field">
                <label for="pg_pb_barcode" class="form-label">' . $barcode_label . '</label>
                <input type="text" name="pg_pb_barcode" id="pg_pb_barcode" class="form-control font-monospace"' . $barcode_attributes . ' placeholder="' . lang('Leave blank to generate') . '" value="' . h($v('pg_pb_barcode')) . '" />
            </div>
            <!-- A product with variants has a barcode for each of them, under
                 its row; the box above hides and this says where it went. -->
            <div class="col-12 md:col-4 my-3 d-none" id="pg_pb_barcode_moved">
                <div class="form-label">' . lang('Barcode') . '</div>
                <div class="form-control-plaintext small">
                    <a href="#pg_pb_sec_variants"><i class="bi bi-arrow-up-circle me-1" aria-hidden="true"></i>' . lang('Set for each variant, under its row in Variants') . '</a>
                </div>
            </div>

            <div class="col-12 my-3">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" role="switch" name="pg_pb_barcode_auto" id="pg_pb_barcode_auto" value="1" checked="checked" /></div>
                    <label class="" for="pg_pb_barcode_auto">' . lang('Assign a barcode automatically') . '</label>
                    <div class="form-text" id="pg_pb_barcode_auto_help">' . lang('A code is generated for any product left blank.') . '</div>
                </div>
            </div>';
    }

    $has_groups = pg_pb_has_product_groups();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_shown_in.php');

    // Parent group (group mode) and catalog groups (single mode) are two different
    // questions, so they are two different controls — see the note in
    // pg_pb_save_new_product() about why a variant does not join browse categories.
    //
    // Neither offers a group in the Recycle Bin. A group this product is
    // already in stays on its list, marked, even from the bin: the save
    // rewrites the product's groups from what is posted, and an option missing
    // from the list would take the product out of that group for good.
    //
    // A new group is always filed under a group (pg_catalog_group_parent_id()),
    // so the parent list has no empty choice and opens on the top group.
    $output_parent_group_field = '';
    $output_catalog_group_field = '';

    if ($has_groups) {

        $output_parent_group_field =
            '<div class="col-12 md:col-6 my-3 pg-pb-group-only d-none">
                <label for="parent_group_id" class="form-label">' . lang('Parent Product Group') . '</label>
                <select style="width:100%" data-pg-combobox class="form-control" id="parent_group_id" name="parent_group_id" data-placeholder="' . lang('Select Parent Group') . '">
                    ' . get_product_group_options(pg_catalog_group_top_id(), 0, 0, 0, array(), FALSE, 'text', false, true, false) . '
                </select>
                <div class="form-text">' . lang('The new variant group is placed under this group in the catalog.') . '</div>
            </div>';

        $output_catalog_group_field =
            '<div class="col-12 md:col-6 my-3 pg-pb-single-only">
                <label for="catalog_group_ids" class="form-label">' . lang('Include product in to selected groups') . '</label>
                <select style="width:100%" data-pg-combobox class="form-control" id="catalog_group_ids" name="catalog_group_ids[]" multiple="multiple" data-placeholder="' . lang('Include product in to selected groups') . '">
                    ' . pg_pb_mark_selected(get_product_group_options(0, 0, 0, 0, array(), TRUE, 'text', false, true, false, $v('catalog_group_ids', array())), $v('catalog_group_ids', array())) . '
                </select>
                <div class="form-text">' . lang('A single product can sit in several groups.') . '</div>
            </div>';
    } else {
        $output_parent_group_field = '<div class="col-12">' .
            pg_pb_render_empty_state(
                'bi-folder',
                lang('No product groups'),
                lang('The catalog has no groups yet, so this product is not placed under one.')) . '</div>';
    }

    // Everything ticked by default — see pg_pb_render_zone_options(): an empty list
    // means the product ships nowhere, not everywhere.
    // On create every zone is ticked (an empty list means the product ships
    // nowhere); on edit the stored list wins, empty included.
    $output_zone_options = ($pg_mode === 'edit')
        ? pg_pb_render_zone_options($v('allowed_zones', array()), FALSE)
        : pg_pb_render_zone_options(array(), TRUE);

    $output_zones_field = '';

    if ($output_zone_options !== '') {
        $output_zones_field =
            '<div class="col-12 pg-field-span-6 my-3">
                <label for="allowed_zones" class="form-label d-block">' . lang('Allowed Zones') . '</label>
                <select style="width:100%" data-pg-combobox class="form-control" data-placeholder="' . lang('Click to select shipping zone(s)') . '" id="allowed_zones" aria-describedby="allowed_zones_help" name="allowed_zones[]" multiple="multiple">' . $output_zone_options . '</select>
                <div class="form-text" id="allowed_zones_help">' . lang('Where this product can be shipped. With no zone chosen it cannot be shipped anywhere.') . '</div>
            </div>';
    }

    /* ------------------------------------------------------------------ *
     * Blocks behind a configuration gate
     *
     * Each of these is absent, not disabled, when its gate is closed. A greyed-out
     * control for a payment gateway the store does not use is a question the
     * operator cannot answer.
     * ------------------------------------------------------------------ */

    $output_commissionable = '';

    if (defined('AFFILIATE_PROGRAM') && AFFILIATE_PROGRAM == TRUE) {
        // Rendered as a bare switch, not a row of its own: it joins the other
        // product-wide switches in the main card.
        $output_commissionable = pg_pb_render_switch(array(
                'id'    => 'commissionable',
                'name'  => 'commissionable',
                'label' => lang('Commissionable'),
                'help'  => lang('An affiliate who brings an order earns commission on this product.'),
                'panel' =>
                    '<div class="col-12 pg-field-span-3">
                        <label for="commission_rate_limit" class="form-label">' . lang('Commission Rate Limit') . '</label>
                        <label class="form-control form-adorn form-adorn-end">
                            <span class="form-adorn-text" aria-hidden="true">%</span>
                            <input type="text" name="commission_rate_limit" id="commission_rate_limit" aria-describedby="commission_rate_limit_help" class="form-ghost" size="6" maxlength="6" inputmode="decimal" style="text-align:right;" value="' . h($v('commission_rate_limit')) . '" />
                        </label>
                        <div class="form-text" id="commission_rate_limit_help">(' . lang('leave blank for no limit') . ')</div>
                    </div>',
            ));
    }

    // What a product with no rate of its own is charged at. Shown as the
    // placeholder so the operator can see what leaving the field empty costs
    // before deciding to override it. False when the shop has no rate of its own
    // (pg_shop_own_rate()), in which case there is no figure to show.
    $pg_default_tax_rate = pg_shop_own_rate((string) $v('tax_class', 'standard'));

    // The box, its placeholder and the sentence write a rate with the panel
    // language's decimal mark; the save reads a comma or a point.
    $tax_rate_text = function ($rate) {
        return str_replace('.', pg_number_separators()['decimal'], format_tax_rate($rate));
    };

    $output_tax_rate_placeholder = ($pg_default_tax_rate !== false)
        ? $tax_rate_text($pg_default_tax_rate)
        : '';

    $output_tax_rate_value = $tax_rate_text($v('tax_rate', ''));

    $output_tax_rate_help = ($pg_default_tax_rate !== false)
        ? lang(array(
            'string' => 'Leave empty and the tax zone of the delivery address decides, which is {var:1}% for this site.',
            'vars'   => $output_tax_rate_placeholder
        ))
        : lang('Leave empty and the tax zone of the delivery address decides.');

    // The product's rate class (products.tax_class) beside its rate: only
    // while Rates by the buyer's country charges EU buyers the list's rates,
    // the one place it is used (pg_tax_class_line_rate()); a shop selling in
    // one country sees nothing new.
    $output_tax_class_field = '';

    if (pg_product_tax_class_drawn()) {
        $output_tax_class_field =
            '<div class="col-12 pg-field-span-3">
                <label for="tax_class" class="form-label">' . lang('Rate Class') . '</label>
                <select name="tax_class" id="tax_class" class="form-control" aria-describedby="tax_class_help">' . pg_product_tax_class_options($v('tax_class', 'standard')) . '</select>
                <div class="form-text" id="tax_class_help">' . lang('For an EU buyer in no tax zone: Reduced charges the member state\'s lowest reduced rate, Zero no tax. A rate typed here and a tax zone come first.') . '</div>
            </div>';
    }

    // The mark of money paid on the customer's behalf (products.on_behalf).
    $output_on_behalf_row = pg_schema_has('products', 'on_behalf') ? pg_pb_render_on_behalf_row() : '';

    // pg_record_form_attributes(), for the form's tag.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

    // What the money boxes, the Enabled switch, the groups and the pictures
    // opened with, so the save leaves alone what nobody changed here
    // (pg_pb_drop_unchanged_columns(), pg_pb_keep_unmoved_links()).
    // A new product has nothing stored, only the units its boxes are in
    // (pg_measure_units_changed()).
    $output_opened_values = '<input type="hidden" name="measures_metric_was" value="' . (pg_site_metric_units() ? '1' : '0') . '" />';

    // The subscriptions a changed price reaches, said beside the price.
    $output_subscription_price = '';

    if ($pg_mode === 'edit') {
        $output_subscription_price = pg_subscription_price_hint($pg_product_id, (string) $v('selection_type'), $user);
        $output_subscription_price = ($output_subscription_price !== '') ? '<div class="col-12 mb-3">' . $output_subscription_price . '</div>' : '';
        $output_opened_values .=
            pg_form_opened_field($v('pg_pb_opened', '')) .
            '<input type="hidden" name="price_was" value="' . h($v('price', '0')) . '" />' .
            '<input type="hidden" name="compare_at_price_was" value="' . h($v('compare_at_price', '')) . '" />' .
            '<input type="hidden" name="extra_shipping_cost_was" value="' . h($v('extra_shipping_cost', '0')) . '" />' .
            '<input type="hidden" name="weight_was" value="' . h($v('weight', '0')) . '" />' .
            '<input type="hidden" name="length_was" value="' . h($v('length', '0')) . '" />' .
            '<input type="hidden" name="width_was" value="' . h($v('width', '0')) . '" />' .
            '<input type="hidden" name="height_was" value="' . h($v('height', '0')) . '" />' .
            '<input type="hidden" name="enabled_was" value="' . ($v('enabled', '') ? '1' : '0') . '" />' .
            '<input type="hidden" name="catalog_group_ids_was" value="' . h(implode(',', array_map('intval', $v('catalog_group_ids', array())))) . '" />' .
            '<input type="hidden" name="allowed_zones_was" value="' . h(implode(',', array_map('intval', $v('allowed_zones', array())))) . '" />' .
            '<input type="hidden" name="options_was" value="' . h(pg_pb_plain_option_ids($pg_product_id)) . '" />' .
            '<input type="hidden" name="selected_images_was" value="' . h(pg_pb_images_digest($v('selected_images', array()))) . '" />';
    }

    // The merchant's own "was" price (products.compare_at_price). A switch with
    // the amount under it, as the tax rate sits under Taxable: most articles
    // never have one, and switching it off is the plain way to take it away.
    // It names one article, so it is hidden while a variant set is being
    // built (pg-pb-single-only); each variant gets its own on its edit screen.
    // Absent on a site without the column.
    $output_compare_at_price = '';

    if (pg_compare_at_price_ready()) {
        $output_compare_at_price =
            '<div class="pg-pb-single-only">' .
                pg_pb_render_switch(array(
                    'id'    => 'compare_at_price_enabled',
                    'name'  => 'compare_at_price_enabled',
                    'label' => lang('Compare-at Price'),
                    'help'  => lang('An earlier or list price of this article, higher than the price it sells at.'),
                    'panel' =>
                        '<div class="col-12 pg-field-span-3">
                            <label for="compare_at_price" class="form-label">' . lang('Amount') . '</label>
                            <label class="form-control form-adorn form-adorn-end">
                                <span class="form-adorn-text" aria-hidden="true">' . BASE_CURRENCY_SYMBOL . '</span>
                                <input value="' . h($v('compare_at_price', '')) . '" type="text" name="compare_at_price" id="compare_at_price" aria-describedby="compare_at_price_help" class="form-ghost" maxlength="13" inputmode="decimal" inputmask=""' . pg_money_box_mask_html(pg_shop_currency_code()) . ' style="text-align:right;" />
                            </label>
                            <div class="form-text" id="compare_at_price_help">' . lang('Empty or zero is none.') . '</div>
                        </div>',
                )) .
            '</div>';
    }

    // What one of the product contains, for the price per kilo or litre.
    $output_content_row = pg_content_row(array(
        'price'          => $v('price', '0'),
        'content_amount' => $v('content_amount', ''),
        'content_unit'   => $v('content_unit', ''),
        'selection_type' => $v('selection_type', 'quantity'),
        'gift_card'      => $v('gift_card', ''),
        'bundle'         => $v('bundle', ''),
        'bundle_pricing' => $v('bundle_pricing', 'fixed'),
    ), ($pg_mode === 'edit') ? $pg_product_id : 0);

    // Customs data for parcels sent abroad, on a site that has the columns.
    // Empty is the shop default of the label driver's settings, which the
    // hint says, so an empty field is not read as "no customs data".
    $output_customs_fields = '';

    if (pg_product_customs_ready()) {
        $output_customs_fields =
            '<div class="col-6 lg:col-3 my-1">
                <label for="hs_code" class="form-label">' . lang('HS Code') . '</label>
                <input value="' . h($v('hs_code', '')) . '" type="text" name="hs_code" id="hs_code" class="form-control" maxlength="' . PG_PRODUCT_HS_CODE_MAX . '" inputmode="decimal" pattern="[0-9]+(\\.[0-9]+)*" aria-describedby="pg_pb_customs_help" />
            </div>
            <div class="col-6 lg:col-3 my-1">
                <label for="origin_country" class="form-label">' . lang('Country of Origin') . '</label>
                <select name="origin_country" id="origin_country" class="form-control" aria-describedby="pg_pb_customs_help">' . pg_product_origin_country_options($v('origin_country', '')) . '</select>
            </div>
            <div class="col-12 form-text mt-0" id="pg_pb_customs_help">' . lang('Declared on labels of parcels sent abroad. Empty uses the shop default of the label service.') . '</div>';
    }

    // Shipping is a store-wide feature: with it off, the switch and every dimension
    // behind it are noise.
    $output_shippable = '';

    // Weight and dimensions are shown and typed in the site's units (Site
    // Settings › Ecommerce › Shipping › Units of measure); the columns keep pounds and
    // inches and pg_pb_common_from_post() converts on save.
    $metric_units = pg_site_metric_units();
    $unit_weight = pg_measure_unit_label('weight', $metric_units);
    $unit_size = pg_measure_unit_label('length', $metric_units);

    if (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING == TRUE) {
        $output_shippable = pg_pb_render_switch(array(
                                                'id'      => 'shippable',
                                                'name'    => 'shippable',
                                                'label'   => lang('Shippable'),
                                                'help'    => lang('The customer gives an address and picks a shipping method. Off for what is not sent, such as a download or a service.'),
                                                
                                                'panel'   =>

                                                    '<div class="col-6 lg:col-3 my-1">
                                                        <label for="weight" class="form-label">' . lang('Weight') . '</label>
                                                        <div class="input-group">
                                                            <input value="' . h(pg_pb_measure_for_screen($v('weight', '0'), 'weight', $metric_units)) . '" type="text" name="weight" id="weight" aria-describedby="pg_pb_measures_help" class="form-control" inputmode="decimal" maxlength="20" style="text-align:right;" />
                                                            <label class="input-group-text unit" for="weight">' . $unit_weight . '</label>
                                                        </div>
                                                    </div>
                                                    <div class="col-6 lg:col-3 my-1">
                                                        <label for="length" class="form-label">' . lang('Length') . '</label>
                                                        <div class="input-group">
                                                            <input value="' . h(pg_pb_measure_for_screen($v('length', '0'), 'length', $metric_units)) . '" type="text" name="length" id="length" aria-describedby="pg_pb_measures_help" class="form-control" inputmode="decimal" maxlength="20" style="text-align:right;" />
                                                            <label class="input-group-text unit" for="length">' . $unit_size . '</label>
                                                        </div>
                                                    </div>
                                                    <div class="col-6 lg:col-3 my-1">
                                                        <label for="width" class="form-label">' . lang('Width') . '</label>
                                                        <div class="input-group">
                                                            <input value="' . h(pg_pb_measure_for_screen($v('width', '0'), 'width', $metric_units)) . '" type="text" name="width" id="width" aria-describedby="pg_pb_measures_help" class="form-control" inputmode="decimal" maxlength="20" style="text-align:right;" />
                                                            <label class="input-group-text unit" for="width">' . $unit_size . '</label>
                                                        </div>
                                                    </div>
                                                    <div class="col-6 lg:col-3 my-1">
                                                        <label for="height" class="form-label">' . lang('Height') . '</label>
                                                        <div class="input-group">
                                                            <input value="' . h(pg_pb_measure_for_screen($v('height', '0'), 'height', $metric_units)) . '" type="text" name="height" id="height" aria-describedby="pg_pb_measures_help" class="form-control" inputmode="decimal" maxlength="20" style="text-align:right;" />
                                                            <label class="input-group-text unit" for="height">' . $unit_size . '</label>
                                                        </div>
                                                    </div>
                                                    <div class="col-12 form-text mt-0" id="pg_pb_measures_help">' . lang('Of one unit. Used for the rates of carriers, for packing into containers and on shipping labels.') . '</div>

                                                    <div class="col-6 lg:col-3 my-1">
                                                        <label for="primary_weight_points" class="form-label">' . lang('Primary Weight Points') . '</label>
                                                        <input value="' . h($v('primary_weight_points', '0')) . '" type="number" step="1" min="0" inputmode="numeric" name="primary_weight_points" id="primary_weight_points" class="form-control" aria-describedby="primary_weight_points_help" />
                                                        <div class="form-text" id="primary_weight_points_help">' . lang('Multiplied by the Primary Weight Rate set in Shipping Methods and Zones, and by the quantity.') . '</div>
                                                    </div>
                                                    <div class="col-6 lg:col-3 my-1">
                                                        <label for="secondary_weight_points" class="form-label">' . lang('Secondary Weight Points') . '</label>
                                                        <input value="' . h($v('secondary_weight_points', '0')) . '" type="number" step="1" min="0" inputmode="numeric" name="secondary_weight_points" id="secondary_weight_points" class="form-control" aria-describedby="secondary_weight_points_help" />
                                                        <div class="form-text" id="secondary_weight_points_help">' . lang('Multiplied by the Secondary Weight Rate set in Shipping Methods and Zones, and by the quantity.') . '</div>
                                                    </div>
                                                    <div class="col-6 lg:col-3 my-1">
                                                        <label for="preparation_time" class="form-label">' . lang('Preparation Time') . '</label>
                                                        <input type="number" min="0" name="preparation_time" id="preparation_time" aria-describedby="preparation_time_help" class="form-control" value="' . h($v('preparation_time', '')) . '" />
                                                        <div class="form-text" id="preparation_time_help">' . lang('Days needed before it can be sent, counted before the ship date. The longest in the order counts.') . '</div>
                                                    </div>
                                                    <div class="col-6 lg:col-3 my-1">
                                                        <label for="extra_shipping_cost" class="form-label">' . lang('Extra Shipping Cost') . '</label>
                                                        <label class="form-control form-adorn form-adorn-end">
                                                            <span class="form-adorn-text" aria-hidden="true">' . BASE_CURRENCY_SYMBOL . '</span>
                                                            <input value="' . h($v('extra_shipping_cost', '0')) . '" type="text" name="extra_shipping_cost" id="extra_shipping_cost" aria-describedby="extra_shipping_cost_help" class="form-ghost" maxlength="13" inputmode="decimal" inputmask=""' . pg_money_box_mask_html(pg_shop_currency_code()) . ' style="text-align:right;" />
                                                        </label>
                                                        <div class="form-text" id="extra_shipping_cost_help">' . lang('Added to the shipping cost for each unit, unless Free Shipping is on.') . '</div>
                                                    </div>

                                                    ' . $output_customs_fields . $output_zones_field .

                                                    pg_pb_render_switch_row(
                                                        pg_pb_render_switch(array(
                                                            'id'    => 'free_shipping',
                                                            'name'  => 'free_shipping',
                                                            'label' => lang('Free Shipping'),
                                                            'help'  => lang('This product adds nothing to the shipping cost of an order.'),
                                                        ))) .
                                                    pg_pb_render_switch_row(
                                                        pg_pb_render_switch(array(
                                                            'id'    => 'container_required',
                                                            'name'  => 'container_required',
                                                            'label' => lang('Container Required'),
                                                            'help'  => lang('For the rates of carriers it is always packed into one of the Containers of the shop. Off: packed alone, its own size counts.'),
                                                        ))),
                                            ));
    }

    $output_sage_group_id = '';

    if (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == TRUE
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY == 'Sage') {
        $output_sage_group_id =
            '<div class="col-12 md:col-4 my-3">
                <label class="form-label" for="sage_group_id">' . lang('Sage Group ID') . '</label>
                <input type="text" name="sage_group_id" id="sage_group_id" aria-describedby="sage_group_id_help" class="form-control" maxlength="50" value="' . h($v('sage_group_id')) . '" />
                <div class="form-text" id="sage_group_id_help">' . lang('The Sage group its recurring payments join. Blank: a new group is made with the order.') . '</div>
            </div>';
    }

    // Recurring start day: ClearCommerce starts a profile immediately and has no
    // concept of a delay, so the field would be a lie there.
    $output_recurring_start = '';

    if (defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce') {
        $output_recurring_start =
            '<div class="col-12 md:col-3 my-1">
                <label for="start" class="form-label">' . lang('Start (days)') . '</label>
                <div class="input-group">
                    <input type="text" name="start" id="start" class="form-control" value="' . h($v('start', '0')) . '" size="7" maxlength="7" inputmode="numeric" style="text-align:right;" />
                    <span class="input-group-text" title="' . lang('day(s) from order date') . '">' . lang('day(s)') . '</span>
                </div>
                <div class="form-text text-end">' . lang('0 to start immediately') . '</div>
            </div>';
    }

    $output_recurring_profile_disabled = '';

    if (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == TRUE
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY == 'PayPal Payments Pro') {
        $output_recurring_profile_disabled = pg_pb_render_switch_row(
            pg_pb_render_switch(array(
                'id'    => 'recurring_profile_disabled_perform_actions',
                'name'  => 'recurring_profile_disabled_perform_actions',
                'label' => lang('Perform action(s) if profile is disabled'),
                'help'  => lang('Runs when PayPal reports that the payments of a customer were cancelled, suspended or have expired.'),
                'panel' =>
                    '<div class="col-12">
                        <div class="alert theme-warning">' . lang('requires recurring payment job') . '</div>
                    </div>' .
                    pg_pb_render_switch_row(
                        pg_pb_render_switch(array(
                            'id'    => 'recurring_profile_disabled_expire_membership',
                            'name'  => 'recurring_profile_disabled_expire_membership',
                            'label' => lang('Expire Membership'),
                            'help'  => lang('Ends the membership of that customer.'),
                        )), 'mt-0') .
                    pg_pb_render_switch_row(
                        pg_pb_render_switch(array(
                            'id'    => 'recurring_profile_disabled_revoke_private_access',
                            'name'  => 'recurring_profile_disabled_revoke_private_access',
                            'label' => lang('Revoke Private Access'),
                            'help'  => lang('Closes the private folder to that customer, unless another order still opens it.'),
                        ))) .
                    pg_pb_render_switch_row(
                        pg_pb_render_switch(array(
                            'id'    => 'recurring_profile_disabled_email',
                            'name'  => 'recurring_profile_disabled_email',
                            'label' => lang('Send E-mail to Customer'),
                            'help'  => lang('Sends that customer the page chosen here as an e-mail.'),
                            'panel' =>
                                '<div class="col-12">
                                    <label class="form-label" for="recurring_profile_disabled_email_subject">' . lang('Subject') . '</label>
                                    <input type="text" id="recurring_profile_disabled_email_subject" name="recurring_profile_disabled_email_subject" class="form-control" maxlength="255" value="' . h($v('recurring_profile_disabled_email_subject')) . '" />
                                </div>
                                <div class="col-12 md:col-6">
                                    <label class="form-label" for="recurring_profile_disabled_email_page_id">' . lang('Page') . '</label>
                                    ' . pg_picker_field('page', 'recurring_profile_disabled_email_page_id', $v('recurring_profile_disabled_email_page_id')) . '
                                </div>',
                        ))),
            )));
    }

    // What actually happens when a membership product is bought is spread across
    // submit_order.php and membership_job.php. The operator types a number of days
    // into a box and has no way of knowing the rest, so the screen states it.
    $output_membership_effects = '';

    $membership_contact_group_name = '';

    if (defined('MEMBERSHIP_CONTACT_GROUP_ID') && (int) MEMBERSHIP_CONTACT_GROUP_ID !== 0) {
        $membership_contact_group_name = db_value(
            "SELECT name FROM contact_groups WHERE id = '" . (int) MEMBERSHIP_CONTACT_GROUP_ID . "' LIMIT 1");
    }

    $membership_effects = array(
        // submit_order.php extends from the later of today and the current expiry,
        // so buying early does not cost the customer the days they already paid for.
        lang('An existing membership is extended rather than restarted.'),
        // The days are multiplied by the ordered quantity.
        // The screen's script puts the sum for two in its place.
        '<span id="pg_pb_membership_quantity">' . lang('The number of days is multiplied by the ordered quantity.') . '</span>',
        // contacts.member_id is set from the order reference code the first time,
        // and every contact sharing that member id is extended together.
        lang('Customers who share a membership number are extended together.'),
    );

    if ($membership_contact_group_name != '') {
        $membership_effects[] = lang(array(
            'string' => 'The customer is added to the "{var:1}" contact group.',
            'vars'   => array(h($membership_contact_group_name))));
    }

    if (defined('MEMBERSHIP_EXPIRATION_WARNING_EMAIL') && MEMBERSHIP_EXPIRATION_WARNING_EMAIL == TRUE) {
        $membership_effects[] = lang('A warning e-mail is sent before the membership expires.');
    } else {
        $membership_effects[] = lang('No expiry warning e-mail is configured in settings.');
    }

    foreach ($membership_effects as $membership_effect) {
        $output_membership_effects .= '<li>' . $membership_effect . '</li>';
    }

    // The private-access folder opens on the stored one. select_folder()
    // leaves it out once its access is no longer Private or it is in the
    // Recycle Bin, so it is added back marked: otherwise every Save wrote
    // folder 0 and the buyers got access to nothing.
    $private_folder_id = (int) $v('private_folder');
    $private_folder_options = select_folder($private_folder_id, 0, 0, 0, array(), array(), 'private');

    if ($private_folder_id > 0) {
        $private_folder_name = (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . $private_folder_id . "'");

        if ($private_folder_name === '') {
            $private_folder_name = lang('Folder') . ' #' . $private_folder_id;
        }

        $private_folder_options = pg_pb_kept_option($private_folder_options, $private_folder_id, $private_folder_name, lang('(no longer offered)'));
    }

    // The category list is a file shipped with the software. Saying how many
    // entries were loaded is the difference between "the picker is broken" and
    // "the file for this language is missing".
    $taxonomy_status = pg_pb_google_taxonomy_status();

    // The stored category as the search answers it (path and id), so the
    // field reads the same before and after a pick.
    $output_google_product_category_option = '';
    $google_product_category = $v('google_product_category');

    if ($google_product_category !== '') {
        $google_product_category_path = pg_pb_google_taxonomy_lookup($google_product_category);
        $output_google_product_category_option = '<option value="' . h($google_product_category) . '" selected>'
            . h(($google_product_category_path === $google_product_category) ? $google_product_category : $google_product_category_path . '  (' . $google_product_category . ')')
            . '</option>';
    }

    if ($taxonomy_status['installed']) {
        $output_taxonomy_status = h(lang(array(
            'string' => '{var:1} categories loaded ({var:2}). Pick one, or type a category yourself.',
            'vars'   => array($taxonomy_status['count'], $taxonomy_status['locale']))));
    } else {
        $output_taxonomy_status = h(lang(array(
            'string' => 'assets/google_taxonomy/google_taxonomy_{var:1}.json is missing, so there is nothing to pick from. Type the category or its number yourself.',
            'vars'   => array($taxonomy_status['locale']))));
    }

    // Custom product fields are named by the operator in settings; an unnamed one
    // is an unused one and does not appear.
    // The line under each says whether the buyer's papers print it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_fields_printed.php');
    $output_custom_product_fields = '';

    foreach (pg_pb_custom_product_field_labels() as $custom_field_number => $custom_field_label) {

        if ($custom_field_label === '') {
            continue;
        }

        $output_custom_product_fields .=
            '<div class="col-12 my-3">
                <label for="custom_field_' . $custom_field_number . '" class="form-label">' . h($custom_field_label) . '</label>
                <input class="form-control" type="text" id="custom_field_' . $custom_field_number . '" name="custom_field_' . $custom_field_number . '" value="' . h($v('custom_field_' . $custom_field_number)) . '" maxlength="255" aria-describedby="custom_field_' . $custom_field_number . '_printed" />
                <div class="form-text" id="custom_field_' . $custom_field_number . '_printed">' . h(pg_product_field_printed_sentence(pg_product_field_printed($custom_field_number))) . '</div>
            </div>';
    }

    // Every string the builder script renders comes from here, so nothing escapes
    // lang(). {count} is substituted client-side.
    $labels = array(
        'Product ID / SKU'   => lang('Product ID / SKU'),
        'Product Name'       => lang('Product Name'),
        'Unit Price'         => pg_typed_price_label(lang('Unit Price'), lang('Unit Price (with tax)')),
        'Inventory Quantity' => lang('Inventory Quantity'),

        // The per-variant advanced panel. These were reaching label() without ever
        // being declared here, and label() falls back to its own key — so the panel
        // printed English on a Turkish screen even though tr.json had every one of
        // them. A string used in the JS has to be listed here as well; the file
        // cannot call lang().
        'Advanced Settings'              => lang('Advanced Settings'),
        'Allow customer to set schedule' => lang('Allow customer to set schedule'),
        'Number of Payments'             => lang('Number of Payments'),
        'Payment Period'                 => lang('Payment Period'),
        'Start (days)'                   => lang('Start (days)'),

        'Cover image'        => lang('Cover image'),
        'Save & Continue'    => lang('Save & Continue'),
        'Web Browser Title'       => lang('Web Browser Title'),
        'Web Browser Description' => lang('Web Browser Description'),
        'Still empty'        => lang('Still empty'),
        'Ready to create'    => lang('Ready to create'),
        'GTIN'               => lang('GTIN'),
        'Barcode'            => lang('Barcode'),
        'Leave blank to generate' => lang('Leave blank to generate'),
        'A code is generated for any product left blank.'  => lang('A code is generated for any product left blank.'),
        'A code is generated for every variant left blank.' => lang('A code is generated for every variant left blank.'),
        'Images'             => lang('Images'),
        'Add Image'          => lang('Add Image'),
        'Remove'             => lang('Remove'),
        'Remove image'       => lang('Remove image'),
        'Cover'              => lang('Cover'),
        'Small'              => lang('Small'),
        'move_photo'         => lang('Move photo {position} of {total}'),
        'reorder_position'   => lang('Position {position} of {total}'),
        'reorder_hint'       => lang('Use the arrow keys to change the order.'),
        'Select All'         => lang('Select All'),
        'Clear'              => lang('Clear'),
        'Combinations'       => lang('Combinations'),
        'Option'             => lang('Option'),
        'option_n'           => lang(array('string' => 'Option {var:1}', 'vars' => array('{n}'))),
        "'No Thanks' Option" => lang('\'No Thanks\' Option'),
        'required_sku'       => lang(array('string' => '{var:1} is required', 'vars' => array(lang('Product ID / SKU')))),
        'number_not_used'    => lang('This number is not on the product yet: press "Use this number", or empty the box.'),
        'price_negative'     => lang(array('string' => '{var:1} cannot be negative.', 'vars' => array(lang('Unit Price')))),
        'price_not_number'   => lang(array('string' => '{var:1} must be a number.', 'vars' => array(lang('Unit Price')))),
        'price_too_fine'     => lang(array('string' => '{var:1}: {var:2} has more than two decimals.', 'vars' => array(lang('Unit Price'), '{price}'))),
        'price_too_large'    => pg_product_price_too_large_text(lang('Unit Price')),
        'request_failed'     => lang('Sorry, we could not accept your request.'),
        'no_images_to_apply' => lang('There are no images to apply.'),
        'images_shrunk_in_browser' => lang('{count} photo(s) were too large for this server, so they were scaled down in your browser before uploading.'),
        'images_applied'     => lang('Images applied to {count} variants.'),
        'Create'             => lang('Create'),
        'Create & Continue'  => lang('Create & Continue'),
        'days_for_two'       => lang('A quantity adds the days up: two give 2 × {days} = {sum} days.'),
        'access_no_days'     => lang('leave blank for no expiration'),
        // With PayPal Payments Pro the product's own switch decides it.
        'access_no_days_recurring' => ($output_recurring_profile_disabled === '')
            ? lang('Left blank, the access ends with the subscription, and a period whose delivery is skipped has no access. Enter days only for an access that ends earlier or later.')
            : lang('leave blank for no expiration'),
        'membership_summary' => lang('Buying this extends the customer\'s membership by {days} days.'),
        'single_summary'     => lang('A single product will be created. No catalog group is added.'),
        'group_summary'      => lang('{count} products and one product group covering them will be created.'),

        // Variant price rules
        'No effect on price'     => lang('No effect on price'),
        'Sets the price'         => lang('Sets the price'),
        'Multiplier'             => lang('Multiplier'),
        'Adds a difference'      => lang('Adds a difference'),
        'price_rule_set_hint'    => lang('An option left blank uses the Unit Price.'),
        'price_rule_multiply_hint' => lang('The price is multiplied by this number.'),
        'price_rule_adjust_hint' => lang('Adds an amount or a percentage; a minus sign lowers the price.'),
        'price_rule_invalid'     => lang('Not a usable value; it is ignored.'),
        'Typed by hand'          => lang('Typed by hand'),
        'Back to the rule'       => lang('Back to the rule'),
        'Recalculate with Rules' => lang('Recalculate with Rules'),
        'Apply Price to All'     => lang('Apply Price to All'),
        'price_rules_reset'      => lang('{count} price(s) typed by hand will be recalculated from the rules.'),
        'price_rule_clamped'     => lang('The rules take this price below zero, so it is 0.'),
        'Continue'               => lang('Continue'),
        'Cancel'                 => lang('Cancel'),
    ) + pg_pb_picture_upload_labels();

    // The nav lists only sections that are actually rendered — a link to a section
    // that is not on the page is a dead control.
    // Inventory sits above Variants on purpose: the matrix seeds every row's stock
    // from the quantity typed here, so entering it afterwards means generating the
    // rows, scrolling down, typing, scrolling back and pressing "apply to all".
    // Parent groups sit below Variants for the same reason in reverse — whether
    // this is one product in several groups or several products under one group is
    // only settled once the attribute selection is made.
    // The section list and its side navigation were removed: the panel
    // duplicated a scroll and, on a short viewport, was tall enough to push the
    // preview it shared a column with off the screen. The section ids stay in
    // the markup — they are anchors, and other screens link to them.
    //
    // These two gates lived in the middle of that list and are not about
    // navigation at all: they decide whether the gift card and product form
    // sections are drawn. Removing the list took them with it and both sections
    // silently disappeared.

    // Side rail.
    //
    // A list like this stood here once and was taken out because it shared the
    // right-hand column with the preview and, on a short viewport, pushed it off
    // the screen. It comes back outside the form row entirely -- the shell puts
    // it beside <main> -- so neither the form nor the preview gives up a column
    // for it. From xl up it is a rail on the left; below that a panel under the
    // header, the same one every other long screen has.
    //
    // Written in the order the sections are drawn, and the rail does not ask to
    // reorder them: that order is deliberate here.
    $pg_pb_sections = (($pg_mode === 'edit') ? array('pg_pb_sec_insights' => array(lang('Performance'), 'bi-graph-up-arrow')) : array()) + array(
        'pg_pb_sec_basic'       => array(lang('Name and price'), 'bi-tag'),
        'pg_pb_sec_images'      => array(lang('Images'), 'bi-images'),
        'pg_pb_sec_description' => array(lang('Description'), 'bi-card-text'),
        'pg_pb_sec_stock'       => array(lang('Stock and order quantity'), 'bi-box-seam'),
        'pg_pb_sec_variants'    => array((($pg_mode === 'edit') ? lang('Product Attributes') : lang('Variants')), 'bi-diagram-3'),
    ) + (($output_shippable !== '') ? array('pg_pb_sec_shipping' => array(lang('Shipping'), 'bi-truck')) : array()) + array(
        'pg_pb_sec_checkout'    => array(lang('Checkout Options'), 'bi-credit-card'),
        'pg_pb_sec_groups'      => array(lang('Parent Product Groups'), 'bi-folder'),
        'pg_pb_sec_seo'         => array(lang('Site Search & SEO'), 'bi-search'),
        'pg_pb_sec_identifiers' => array(lang('Feeds and barcode'), 'bi-upc-scan'),
        'pg_pb_sec_after_sale'  => array(lang('After the sale'), 'bi-bag-check'),
        'pg_pb_sec_advanced'    => array(lang('Advanced'), 'bi-sliders'),
    );

    // This screen names its own sections, so it loads the builder. The shell
    // loads the same file for the slot; include_once means one parse either way.
    include_once(dirname(__FILE__) . '/includes/sections.php');

    // The rail is the shell's, not a column of this screen's own: it sits
    // beside <main> rather than inside the form row, which is why the preview
    // column keeps every pixel it had.
    $pg_pb_nav = pg_section_nav($pg_pb_sections, array(
        'panes' => '#pg_pb_sections',
        'label' => lang('Product'),
        'icon'  => 'bi-box-seam',
    ));

    // A variant set's form template needs the 2026.4 columns. Without them the
    // switch would create a set whose form has nowhere to live, so the section
    // stays off the screen entirely rather than offering something that cannot
    // work. A single product's form is older than that and always available.
    $form_feature_ready = pg_pb_form_template_ready();

    // Gift cards are a store-wide feature. With it switched off in settings the
    // whole section goes, rather than offering a switch that produces a product
    // nothing in the checkout knows how to sell.
    $gift_cards_enabled = (defined('ECOMMERCE_GIFT_CARD') && ECOMMERCE_GIFT_CARD == TRUE);

    // Beside the Taxable box while the Email Gift Card switch is on
    // (product_builder.js); the switch is far below the box, so the change is
    // told to a screen reader too. Drawn while Tax is off as well: the box
    // starts ticked then too, and the script reads this to untick it.
    $output_gift_card_tax_note = $gift_cards_enabled
        ? '<span role="status"><span id="pg_pb_giftcard_tax" class="d-none" data-pg-new="' . (($pg_mode === 'edit') ? '0' : '1') . '">'
            . h(lang('Tax is taken when the card is spent. Tick this only if the card buys goods of one known rate')) . '</span></span>'
        : '';

    // Whether an event's ticket is also sold without a date, under "Enabled".
    $output_event_note = '';

    if ($pg_mode === 'edit') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
        $output_event_note = pg_event_ticket_product_note($pg_product_id);
        $output_event_note = ($output_event_note === '') ? '' : '<div class="col-12 my-3 form-text" id="pg_pb_event_note"><i class="bi bi-calendar-event me-2" aria-hidden="true"></i>' . h($output_event_note) . '</div>';
    }

    // The "Gives tickets" switch, only while Tickets is on in Site Settings.
    $tickets_mark_drawn = pg_pb_tickets_mark_drawn();

    // Google Merchant Center's push state and its send button: the button
    // posts a form drawn after the product form, never nested in it.
    $pg_merchant = (($pg_mode === 'edit') && !$pg_recycled && function_exists('pg_merchant_product_card'))
        ? pg_merchant_product_card($pg_product_id)
        : array('card' => '', 'form' => '');

    // Shipping has a card of its own, after Variants: with the store's
    // Shipping switch off there is nothing to put in it, so no card.
    $output_shipping_card = '';

    // The pictures' alt texts, once the update that stores them has run.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');
    $picture_alts = pg_product_pictures_ready() ? (array) $v('pg_pb_picture_alts', array()) : null;

    // The ways to look at the product, each option bound to one of the
    // pictures below; a new product has none yet.
    $output_view_fields = '';

    if ($pg_mode === 'edit') {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_view_form.php');
        $output_view_fields = pg_product_view_fields_html(pg_pb_attributes(), $v('pg_pb_option_pictures', array()), $v('selected_images', array()));
    }

    if ($output_shippable !== '') {
        $output_shipping_card =
            '<div class="col-12" id="pg_pb_sec_shipping">
                <div class="card mb-7">
                    <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                        <i class="bi bi-truck fg-primary"></i>
                        <span class="h5 mb-0 fg-primary fw-bold">' . lang('Shipping') . '</span>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            ' . pg_pb_render_switch_row($output_shippable) . '
                        </div>
                    </div>
                </div>
            </div>';
    }

    // Details folds; it opens by itself when it holds anything a visitor
    // would see (text, or a picture or table with no text).
    $pg_pb_details_filled = pg_pb_rich_text_filled($v('details'));

    // While editing, the barcode is set, generated and printed in the panel
    // of the side column; the card named after it says where that is.
    $output_barcode_pointer = '';

    if ($output_barcode_card !== '') {
        $output_barcode_pointer =
            '<div class="col-12 my-3">
                <div class="form-label">' . lang('Barcode') . '</div>
                <a href="#pg-barcode-card" class="small"><i class="bi bi-upc-scan me-1" aria-hidden="true"></i>' . lang('Set or print the barcode in the barcode panel') . '</a>
            </div>';
    }

    print
    pg_page_shell(array(
        'title'         => ($pg_mode === 'edit') ? lang('Edit Product') : lang('Create Product'),
        'section_nav'   => $pg_pb_nav,
        'extra classes' => 'products pg-measure-edit',
        'head'          => (($pg_mode === 'edit') && defined('BARCODE_ENABLED') && BARCODE_ENABLED
            ? '<script src="assets/lib/JsBarcode/JsBarcode.all.min.js"></script>'
            : ''),
        'icon'          => 'store',
        // The heading names the product being edited. "Edit Product" on every
        // one of them tells the operator nothing they did not already know, and
        // with several tabs open it is the only thing that tells them apart.
        'heading'       => ($pg_mode === 'edit')
            ? h(($v('short_description') !== '') ? $v('short_description') : $v('name'))
            : lang('Create Product'),
        // Cancel and the breadcrumb go back where the operator came from -- the
        // product group they were standing in, say -- when the screen that
        // opened this one said where that was.
        'cancel'        => array('enable' => 'true', 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php')),
        'breadcrumb'    => array(
            array('label' => lang('All Products'), 'url' => pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php')),
            array('label' => ($pg_mode === 'edit') ? lang('Edit Product') : lang('Create Product'))),
    )) . '<main id="content" class="container-fluid">' .
    get_wysiwyg_editor_code(array('full_description', 'details', 'out_of_stock_message', 'order_receipt_message')) .
    pg_pb_render_styles() . '

    ' . (($pg_mode === 'edit') ? pg_pb_render_head($pg_product_id, $pg_recycled, ($v('product_form') or $v('pg_pb_has_form_fields'))) : '') . '

    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . pg_product_no_group_after($liveform->output_notices(), (($pg_mode === 'edit') && !$pg_recycled) ? $pg_product_id : 0) . '
            ' . ($pg_recycled
                ? '<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3" role="alert"><span class="bi bi-trash3"></span><span class="me-auto">' . lang('This product is in the Recycle Bin. Restore it from the Recycle Bin in the Catalog Manager before changing it.') . '</span><a class="btn btn-sm btn-outline theme-secondary" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php?view=bin">' . lang('Open the Recycle Bin') . '</a></div>'
                : '') . '
        </div>
    </div>

    <form name="form" id="pg_pb_form" action="' . (($pg_mode === 'edit') ? 'edit_product.php' : 'add_product.php') . '" method="post"' . (($pg_mode === 'edit') ? pg_record_form_attributes('product', $pg_product_id) : '') . '>
    ' . (($pg_mode === 'edit') ? '<input type="hidden" name="id" value="' . h($pg_product_id) . '" />' : '') . '
        ' . get_token_field() . '
        <!-- A save is a fresh request with no query string on it, so where the
             operator came from travels with the form. -->
        <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '" />
        <input type="hidden" id="variants_json" name="variants_json" value="" />
        <input type="hidden" id="pg_pb_attributes_posted" name="pg_pb_attributes_posted" value="" />
        <input type="hidden" id="attributes_meta_json" name="attributes_meta_json" value="" />
        <input type="hidden" id="variant_price_rules" name="variant_price_rules" value="" />
        <!-- What only the script draws (ticks, variant rows, price rules), written
             on submit and read when the page opens again through Back. A
             textarea, since browsers do not give a hidden input its value back;
             no name, so the save never sees it. -->
        <textarea id="pg_pb_kept" hidden></textarea>
        ' . ($ai_marks_ready ? pg_ai_fields_input('product', $ai_marks) : '') . '

        <div class="row pg-edit-columns">
            <!--
                The side column sits on the right, after the form in source order, so
                keyboard and screen-reader users reach the fields before the
                navigation and the previews. order-lg-2 puts it on the right
                visually; the form takes order-lg-1.

                Below lg it drops under the form, which is where a summary belongs on
                a narrow screen — above it, it would push the first field off screen.
            -->
            <div class="col-12 lg:col-8 2xl:col-9 order-1">

                <div class="row" id="pg_pb_sections">
                    ' . (($pg_mode === 'edit') ? pg_pb_render_insights_card($pg_product_id) : '') . '

                    <!-- ---------------------------------------------- product -->
                    <div class="col-12" id="pg_pb_sec_basic">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-tag fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('Name and price') . '</span>
                            </div>
                            <div class="card-body">
                                <div class="row">

                                    <!-- The name customers see comes first: it is what a new
                                         merchant looks for. The SKU below it stays the required one. -->
                                    <div class="col-12 my-3">
                                        ' . pg_ai_write_label_row('<label for="short_description" class="form-label">' . lang('Product Name') . '</label>', $ai_button('product_short', 'short_description'), $ai_marker('short_description', 'short_description')) . '
                                        <input type="text" name="short_description" id="short_description" class="form-control" maxlength="100" value="' . h($v('short_description')) . '" />
                                        <div class="form-text pg-pb-group-only d-none">' . lang('Becomes the product group name shown in the catalog.') . '</div>
                                    </div>

                                    <div class="col-12 pg-field-span-4 my-3">
                                        <label for="name" class="form-label">' . lang('Product ID / SKU') . '</label>
                                        <input type="text" name="name" id="name" class="form-control" maxlength="100" required value="' . h($v('name')) . '" data-pg-name-except="' . (($pg_mode === 'edit') ? $pg_product_id : 0) . '" />
                                        <div class="invalid-feedback">' . lang('Required Area') . '</div>
                                        <div class="form-text pg-pb-group-only d-none">' . lang('Used as the prefix of every variant SKU.') . '</div>
                                    </div>

                                    <div class="col-12 md:col-3 my-3">
                                        <label for="price" class="form-label">' . pg_typed_price_label(lang('Unit Price'), lang('Unit Price (with tax)')) . '</label>
                                        <label class="form-control form-adorn form-adorn-end">
                                            <span class="form-adorn-text" aria-hidden="true">' . BASE_CURRENCY_SYMBOL . '</span>
                                            <input value="' . h($v('price', '0')) . '" type="text" name="price" id="price" aria-describedby="price_help" class="form-ghost" maxlength="13" inputmode="decimal" inputmask=""' . pg_money_box_mask_html(pg_shop_currency_code()) . ' style="text-align:right;" />
                                        </label>
                                        <div class="invalid-feedback"></div>
                                        ' . $output_opened_values . '
                                        <div class="form-text pg-pb-group-only d-none" id="price_help">' . lang('Starting price for every variant; each row can differ.') . '</div>
                                    </div>
                                    ' . $output_subscription_price . '

                                    <!-- Beside the name and the price, since the groups section is
                                         far down: a product in no group is found by no visitor. -->
                                    ' . ((($pg_mode === 'create') && $has_groups) ? pg_product_shown_in_field() : '') . '

                                    ' . pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                'id'      => 'enabled',
                                                'name'    => 'enabled',
                                                'label'   => lang('Enabled'),
                                                'help'    => lang('Off: the shop does not show this product and customers cannot order it.'),
                                                
                                            ))) . $output_event_note .
                                        pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                'id'      => 'taxable',
                                                'name'    => 'taxable',
                                                'label'   => lang('Taxable'),
                                                'help'    => lang('Tax is worked out on this product. Off: it is sold without tax.') . (($output_gift_card_tax_note !== '') ? ' ' . $output_gift_card_tax_note : ''),
                                                'panel'   =>
                                                    '<div class="col-12 pg-field-span-3">
                                                        <label for="tax_rate" class="form-label">' . lang('Tax Rate (%)') . '</label>
                                                        <input ' . pg_tax_rate_box_attributes() . ' name="tax_rate" id="tax_rate" aria-describedby="tax_rate_help" class="form-control" placeholder="' . h($output_tax_rate_placeholder) . '" value="' . h($output_tax_rate_value) . '" />
                                                        <div class="form-text" id="tax_rate_help">' . $output_tax_rate_help . '</div>
                                                    </div>' . $output_tax_class_field,
                                            )) .
                                            $output_on_behalf_row .
                                            $output_compare_at_price .
                                            $output_content_row .
                                            // Recurring lives here rather than in a card of its own:
                                            // it changes what the variant rows offer, so it has to be
                                            // decided before the operator gets to them.
                                            pg_pb_render_switch_row(
                                                pg_pb_render_switch(array(
                                                    'id'    => 'recurring',
                                                    'name'  => 'recurring',
                                                    'label' => lang('Recurring Payment'),
                                                    'help'  => lang('Charge the customer on a schedule instead of once.'),
                                                    'panel' =>
                                                        pg_pb_render_switch_row(
                                                            pg_pb_render_switch(array(
                                                                'id'    => 'recurring_schedule_editable_by_customer',
                                                                'name'  => 'recurring_schedule_editable_by_customer',
                                                                'label' => lang('Allow customer to set schedule'),
                                                                'help'  => lang('You may select default values for the schedule below'),
                                                            )), 'mt-0') .
    
                                                        $output_recurring_start .
    
                                                        '<div class="col-12 md:col-3 my-1">
                                                            <label for="number_of_payments" class="form-label">' . lang('Number of Payments') . '</label>
                                                            <input type="text" name="number_of_payments" id="number_of_payments" class="form-control" size="7" maxlength="7" inputmode="numeric" value="' . h($v('number_of_payments')) . '" />
                                                            <div class="form-text">' . get_number_of_payments_message() . '</div>
                                                        </div>
                                                        <div class="col-12 md:col-6 my-1">
                                                            <label for="payment_period" class="form-label">' . lang('Payment Period') . '</label>
                                                            <select name="payment_period" id="payment_period" aria-describedby="payment_period_help" class="form-control">' . select_payment_period($v('payment_period', 'Monthly')) . '</select>
                                                            <div class="form-text" id="payment_period_help">' . lang('How often the customer is charged.') . '</div>
                                                        </div>' .
    
                                                        $output_recurring_profile_disabled,
                                                ))) .
                                            '') . '

                                </div>
                            </div>
                        </div>
                    </div>

                    ' . (($pg_mode === 'edit') ? pg_market_prices_card($pg_product_id) : '') . '

                    <!-- ----------------------------------------------- images -->
                    <div class="col-12 mb-7" id="pg_pb_sec_images">
                        ' . pg_pb_render_image_picker(
                                // Stored images, cover first. On create this is
                                // empty and the card draws its empty state.
                                $v('selected_images', array()),
                                array('tags_dialog' => 'image_code', 'user' => $user, 'feeds' => true, 'alts' => $picture_alts)) . '

                        <dialog class="dialog dialog-lg" id="image_code" aria-labelledby="image_code_title">
                                    <div class="dialog-header">
                                        <h5 class="dialog-title" id="image_code_title">' . lang('Code') . '</h5>
                                        <button type="button" title="' . lang('Close') . '" class="btn-close" data-bs-dismiss="dialog" aria-label="' . lang('Close') . '"></button>
                                    </div>
                                    <div class="dialog-body">
                                        <div class="row">
                                            <div class="col-12 my-3">
                                                <div class="alert theme-primary">' . lang('Tags') . ': <span>^^image_loop_start^^</span>, <span>^^image_alt^^</span>, <span>^^image_url^^</span>, <span>^^image_loop_end^^</span></div>
                                            </div>
                                            <div class="col-12 my-3">
                                                <textarea id="code" name="code">' . h($image_code) . '</textarea>
                                                ' . pg_code_editor_attach(array('id' => 'code', 'code_type' => 'mixed')) . '
                                            </div>
                                        </div>
                                    </div>
                        </dialog>
                    </div>

                    <!-- ------------------------------------------ description -->
                    <!-- What the customer reads on the product page, after the
                         name, the price and the pictures that sell it. -->
                    <div class="col-12" id="pg_pb_sec_description">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-card-text fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('Description') . '</span>
                            </div>
                            <div class="card-body">
                                <div class="row">

                                    <div class="col-12 my-3">
                                        ' . pg_ai_write_label_row('<label for="full_description" class="form-label">' . lang('Full Description') . '</label>', $ai_button('product_description', 'full_description'), $ai_marker('full_description', 'full_description')) . '
                                        <textarea id="full_description" aria-describedby="full_description_help" name="full_description">' . h($v('full_description')) . '</textarea>
                                        <div class="form-text" id="full_description_help">' . lang('The main text of the product page.') . '</div>
                                    </div>

                                    <!-- Details is filled on few products: folded under its
                                         name, opened by itself when it holds text, so a stored
                                         value is never hidden. The textarea stays in the form
                                         either way and is posted. -->
                                    <div class="col-12 my-3">
                                        ' . pg_sub_fold(
                                            lang('Details'),
                                            $pg_pb_details_filled ? lang('Filled') : lang('Empty'),
                                            '<label for="details" class="form-label visually-hidden">' . lang('Details') . '</label>
                                            <textarea id="details" aria-describedby="details_help" name="details">' . h($v('details')) . '</textarea>
                                            <div class="form-text" id="details_help">' . lang('A second text for the product page, such as sizes or care, kept apart from the Full Description.') . '</div>',
                                            'pg_pb_details_fold',
                                            $pg_pb_details_filled
                                        ) . '
                                    </div>

                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ------------------------------------------------ stock -->
                    <!-- Above Variants: stock tracking decides what the variant
                         rows are seeded with. -->
                    <div class="col-12" id="pg_pb_sec_stock">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-box-seam fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('Stock and order quantity') . '</span>
                            </div>
                            <div class="card-body">
                                <div class="row">

                                    ' . pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                'id'    => 'inventory',
                                                'name'  => 'inventory',
                                                'label' => lang('Inventory Tracking'),
                                                'help'  => lang('Each order lowers the stock, and at zero the product cannot be ordered unless Backorder is on. Off: it can always be ordered.'),
                                                'panel' =>
                                                    pg_pb_render_stock_quantity($pg_mode, $pg_product_id, $v('inventory_quantity', '')) . '
                                                    <div class="col-12 mt-5">
                                                        <label for="out_of_stock_message" class="form-label">' . lang('Out of Stock Message') . '</label>
                                                        <textarea id="out_of_stock_message" aria-describedby="out_of_stock_message_help" name="out_of_stock_message">' . h($v('out_of_stock_message')) . '</textarea>
                                                        <div class="form-text" id="out_of_stock_message_help">' . lang('Shown after the Full Description while the stock is zero.') . '</div>
                                                    </div>
                                                    ' . pg_pb_render_switch_row(
                                                            pg_pb_render_switch(array(
                                                                'id'    => 'backorder',
                                                                'name'  => 'backorder',
                                                                'label' => lang('Backorder'),
                                                                'help'  => lang('Let customers order this even when stock reaches zero.'),
                                                            ))) .
                                                    pg_pb_render_preorder_row($v),
                                            ))) . '

                                    <!-- How the product is ordered: rarely changed, so below
                                         the stock it is ordered from. -->
                                    <div class="col-6 lg:col-3 my-3">
                                        <label for="selection_type" class="form-label">' . lang('Selection Type') . '</label>
                                        <select name="selection_type" id="selection_type" aria-describedby="selection_type_help" class="form-control">' . select_selection_type($v('selection_type', 'quantity')) . '</select>
                                        <div class="form-text" id="selection_type_help">' . lang('How it is ordered on an order form page: by a tick, a quantity, an amount, or added by itself.') . '</div>
                                    </div>
                                    <div class="col-6 lg:col-3 my-3">
                                        <label for="default_quantity" class="form-label">' . lang('Default Quantity') . '</label>
                                        <input class="form-control" value="' . h($v('default_quantity', '1')) . '" type="number" min="0" name="default_quantity" id="default_quantity" aria-describedby="default_quantity_help" />
                                        <div class="form-text" id="default_quantity_help">' . lang('The number the quantity box starts with.') . '</div>
                                    </div>
                                    <div class="col-6 lg:col-3 my-3">
                                        <label for="minimum_quantity" class="form-label">' . lang('Min. Quantity') . '</label>
                                        <input class="form-control" value="' . h($v('minimum_quantity', '')) . '" type="number" min="0" name="minimum_quantity" id="minimum_quantity" aria-describedby="minimum_quantity_help" />
                                        <div class="form-text" id="minimum_quantity_help">' . lang('A smaller quantity in the cart is raised to this. Blank: no minimum.') . '</div>
                                    </div>
                                    <div class="col-6 lg:col-3 my-3">
                                        <label for="maximum_quantity" class="form-label">' . lang('Max. Quantity') . '</label>
                                        <input class="form-control" value="' . h($v('maximum_quantity', '')) . '" type="number" min="0" name="maximum_quantity" id="maximum_quantity" aria-describedby="maximum_quantity_help" />
                                        <div class="form-text" id="maximum_quantity_help">' . h((ECOMMERCE_SHIPPING && (ECOMMERCE_RECIPIENT_MODE === 'multi-recipient'))
                                            ? lang('Counted for each recipient of one order, unless the switch below is on.')
                                            : lang('Counted for one order, unless the switch below is on.')) . '</div>
                                    </div>
                                    ' . pg_pb_render_customer_quantity($v) . '

                                </div>
                            </div>
                        </div>
                    </div>

                    ' . pg_pb_render_bundle_card($pg_mode, $pg_product_id, $values) . '
                    <!-- --------------------------------------------- variants -->
                    <div class="col-12" id="pg_pb_sec_variants">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-diagram-3 fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . (($pg_mode === 'edit') ? lang('Product Attributes') : lang('Variants')) . '</span>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    ' . pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                // No name: this only reveals UI. What the server
                                                // acts on is the combination count, and that is
                                                // read from the matrix, not from this switch.
                                                'id'    => 'pg_pb_has_variants',

                                                // Ticked and its panel open while editing. The
                                                // switch decides whether a create turns into a
                                                // variant set, which is a question that only exists
                                                // before the product does; here the options are just
                                                // what this product is, so hiding them behind a
                                                // toggle asks the operator to reveal a fact about
                                                // their own product.
                                                'checked' => ($pg_mode === 'edit') ? TRUE : FALSE,
                                                'label' => ($pg_mode === 'edit')
                                                    ? lang('Product Attributes')
                                                    : lang('This product has variants'),
                                                'help'  => ($pg_mode === 'edit')
                                                    ? lang('Which options this product is sold in. One per attribute — a product is a single variant.')
                                                    : lang('Tick the options this product comes in. Two or more combinations create a variant group; one or none creates a single product.'),
                                                'panel' =>
                                                    '<div class="col-12 d-flex justify-content-end mb-3">
                                                        <button type="button" class="btn btn-sm btn-outline theme-primary" data-bs-toggle="dialog" data-bs-target="#pg_pb_attribute_modal">
                                                            <i class="bi bi-plus-circle me-3"></i>' . lang('New Attribute') . '</button>
                                                    </div>
                                                    <div class="col-12">
                                                        ' . pg_pb_render_dimensions($v('pg_pb_selected_option_ids', array()), array(), ($pg_mode === 'edit')) . '
                                                    </div>
                                                    <div class="col-12 mt-5 d-none" id="pg_pb_combo_preview"></div>

                                                    <div class="col-12 pg-field-span-4 mt-5 pg-pb-group-only d-none">
                                                        <label for="sku_template" class="form-label">' . lang('SKU Template') . '</label>
                                                        <input type="text" id="sku_template" name="sku_template" class="form-control" placeholder="' . lang('e.g. {Color}-{Size}') . '" value="' . h($v('sku_template')) . '" />
                                                        <div class="pg-pb-tokens d-flex flex-wrap gap-1 mt-1" data-pg-pb-target="sku_template"></div>
                                                        <div class="form-text">' . lang('Added after the SKU above. Use attribute names in curly braces.') . '</div>
                                                    </div>
                                                    <div class="col-12 mt-5 pg-pb-group-only d-none">
                                                        <label for="short_description_template" class="form-label">' . lang('Product Name Template') . '</label>
                                                        <input type="text" id="short_description_template" name="short_description_template" class="form-control" placeholder="' . lang('e.g. T-Shirt {Color}-{Size}') . '" value="' . h($v('short_description_template')) . '" />
                                                        <div class="pg-pb-tokens d-flex flex-wrap gap-1 mt-1" data-pg-pb-target="short_description_template"></div>
                                                        <div class="form-text">' . lang('The whole name. Leave blank to use the one above plus the combination.') . '</div>
                                                    </div>

                                                    ' . (($pg_mode === 'edit') ? '' : '
                                                    <!-- Price rules: one block for the whole set rather than a
                                                         row inside every attribute card. The cards are shared
                                                         with the single product screen and with the "new
                                                         attribute" modal, and the rules only mean something
                                                         for a set; the rows are drawn by product_builder.js
                                                         from the options that are ticked. -->
                                                    <div class="col-12 mt-7 pg-pb-group-only d-none" id="pg_pb_price_rules">
                                                        <hr class="mt-0" />
                                                        <div class="d-flex align-items-center flex-wrap gap-3 mb-1">
                                                            <i class="bi bi-calculator fg-primary" aria-hidden="true"></i>
                                                            <span class="h6 mb-0 fw-bold">' . lang('Price Rules') . '</span>
                                                        </div>
                                                        <div class="form-text mt-0 mb-3">' . lang('Give options an effect on the price and every variant below is priced from the Unit Price. Order: the base, times the multipliers, plus the amounts, then the percentages one after another. Only one attribute can set the price. A price typed into a row is kept.') . '</div>
                                                        <div id="pg_pb_price_rules_body"></div>
                                                    </div>') . '

                                                    <!-- The matrix belongs to this switch, so it lives
                                                         inside its panel rather than in a card of its
                                                         own further down the page. -->
                                                    <div class="col-12 mt-7 d-none" id="pg_pb_matrix_wrapper">
                                                        <hr class="mt-0" />
                                                        <div class="d-flex align-items-center flex-wrap gap-3 mb-3">
                                                            <i class="bi bi-grid-3x3-gap fg-primary"></i>
                                                            <span class="h6 mb-0 fw-bold">' . lang('Variants to Create') . '</span>
                                                            <span id="pg_pb_variant_count" class="badge theme-primary">0</span>
                                                            <div class="d-flex flex-wrap gap-1 ms-auto">
                                                                <button type="button" id="pg_pb_apply_price" class="btn btn-sm btn-outline theme-secondary"><i class="bi bi-currency-exchange me-1"></i>' . lang('Apply Price to All') . '</button>
                                                                <button type="button" id="pg_pb_apply_stock" class="btn btn-sm btn-outline theme-secondary"><i class="bi bi-boxes me-1"></i>' . lang('Apply Stock to All') . '</button>
                                                                <button type="button" id="pg_pb_apply_images" class="btn btn-sm btn-outline theme-secondary"><i class="bi bi-images me-1"></i>' . lang('Apply Images to All') . '</button>
                                                            </div>
                                                        </div>

                                                        <!-- Where the card has no room for the six columns the header
                                                             row is hidden and a row reads as a small card, each cell with
                                                             its own label. The wrapper\'s width decides, in
                                                             pg_pb_render_styles(), not the window\'s: no window class here
                                                             or in variantRow(). -->
                                                        <table class="table table-hover align-middle mb-0 pg-pb-vtable">
                                                            <thead>
                                                                <tr>
                                                                    <th>' . lang('Combinations') . '</th>
                                                                    <th style="width:16%">' . lang('Product ID / SKU') . '</th>
                                                                    <th style="width:22%">' . lang('Product Name') . '</th>
                                                                    <th style="width:10rem">' . pg_typed_price_label(lang('Unit Price'), lang('Unit Price (with tax)')) . '</th>
                                                                    <th style="width:7rem">' . lang('Inventory Quantity') . '</th>
                                                                    <th style="width:9rem">' . lang('Images') . '</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody id="pg_pb_matrix"></tbody>
                                                        </table>
                                                    </div>',
                                            ))) . '
                                </div>
                                ' . pg_product_several_fields_html(pg_pb_attributes_drawn(), $v('pg_pb_selected_option_ids', array()), ($pg_mode !== 'edit')) . '
                                ' . $output_view_fields . '
                            </div>
                        </div>
                    </div>

                    ' . $output_shipping_card . '

                    <!-- ------------------------------------- checkout options -->
                    <div class="col-12" id="pg_pb_sec_checkout">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-credit-card fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('Checkout Options') . '</span>
                            </div>
                            <div class="card-body">
                                <div class="row">

                                    <div class="col-12 pg-field-span-6 my-3">
                                        <label class="form-label" for="required_product">' . lang('Requires Product') . '</label>
                                        ' . pg_picker_field('product', 'required_product', $v('required_product'), array('title' => lang('Choose a product'), 'browse' => false)) . '
                                        <div class="form-text">' . lang('The customer must also have this product in the cart.') . '</div>
                                    </div>

                                    ' . $output_sage_group_id . '
                                    ' . (($output_commissionable !== '') ? pg_pb_render_switch_row($output_commissionable) : '') . '

                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- --------------------------------------- parent groups -->
                    <!-- Below Variants, not above: which question this control is
                         even asking depends on the attribute selection. One product
                         joins several groups; a set of products gets one group of
                         its own placed under a parent. -->
                    <div class="col-12" id="pg_pb_sec_groups">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-folder fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('Parent Product Groups') . '</span>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    ' . $output_parent_group_field . '
                                    ' . $output_catalog_group_field . '
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- -------------------------------------------------- seo -->
                    <div class="col-12" id="pg_pb_sec_seo">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-search fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('Site Search & SEO') . '</span>
                                ' . $output_seo_badge . '
                            </div>
                            <div class="card-body">
                                <div class="row">

                                    <!-- Site search, not a search engine: these words feed the
                                         on-site search and the tag cloud. Full width and a tag
                                         input because it is a list, not a sentence. -->
                                    <div class="col-12 my-3">
                                        <label for="keywords" class="form-label">' . lang('Search Keywords') . '</label>
                                        <input type="text" name="keywords" id="keywords" class="form-control tagin min-height-tagin" data-pg-chips data-placeholder="' . lang('Add tags') . '" maxlength="255" value="' . h($v('keywords')) . '" />' . pg_fields_script() . '
                                        <div class="form-text">' . lang('Used by the search on your own site, not by search engines.') . '</div>
                                    </div>

                                    <div class="col-12 my-3">
                                        <label for="address_name" class="form-label">' . lang('Catalog Name') . '</label>
                                        <input type="text" name="address_name" id="address_name" aria-describedby="address_name_hint' . (($pg_mode === 'edit') ? ' address_name_change' : '') . '" class="form-control" maxlength="255" value="' . h($v('address_name')) . '" />
                                        <div class="form-text" id="address_name_hint">' . lang('This option determines the url address of the product. Automatically assigned if left blank.') . '</div>
                                        ' . (($pg_mode === 'edit') ? '
                                        <div class="form-text" id="address_name_change">' . lang('A new name breaks the old address of this product: links to it in search engines, advertisements and sent e-mails give a 404. To keep an old address working, create a short link with that address as its name and a 301 redirect to this product.') . '</div>' : '') . '
                                    </div>
                                    <div class="col-12 my-3">
                                        ' . pg_ai_write_label_row('<label for="title" class="form-label">' . lang('Web Browser Title') . '</label>', $ai_button('seo_title', 'title'), $ai_marker('title', 'title')) . '
                                        <input type="text" name="title" id="title" aria-describedby="title_help" class="form-control" maxlength="255" value="' . h($v('title')) . '" />
                                        <div class="form-text" id="title_help">' . lang('Name of the product page in the browser tab and for search engines. Blank: the title of the page that shows the product.') . '</div>
                                        <div id="seo_c_title"></div>
                                    </div>
                                    <div class="col-12 my-3">
                                        ' . pg_ai_write_label_row('<label for="meta_description" class="form-label">' . lang('Web Browser Description') . '</label>', $ai_button('seo_description', 'meta_description'), $ai_marker('meta_description', 'meta_description')) . '
                                        <textarea name="meta_description" id="meta_description" aria-describedby="meta_description_help" class="form-control" maxlength="255">' . h($v('meta_description')) . '</textarea>
                                        <div class="form-text" id="meta_description_help">' . lang('Told to search engines as the summary of the product page. Blank: the description of the page that shows the product.') . '</div>
                                        <div id="seo_c_meta_description"></div>
                                    </div>
                                    ' . $output_seo_checklist . '

                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ------------------------------------------ identifiers -->
                    <div class="col-12" id="pg_pb_sec_identifiers">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-upc-scan fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('Feeds and barcode') . '</span>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-12 my-3">
                                        <label for="brand" class="form-label">' . lang('Brand') . '</label>
                                        <input type="text" name="brand" id="brand" aria-describedby="brand_help" class="form-control" maxlength="100" value="' . h($v('brand')) . '" />
                                        <div class="form-text" id="brand_help">' . lang('Sent in product feeds and told to search engines on the product page.') . '</div>
                                    </div>
                                    <!--
                                        Hidden as soon as a variant set is being built. A GTIN names
                                        one article: the medium blue shirt has its own, and a feed
                                        that repeats one code across nine variants is rejected. In
                                        that case the field lives per variant, under the row.
                                    -->
                                    <div class="col-12 md:col-4 my-3" id="pg_pb_gtin_field">
                                        <label for="gtin" class="form-label">' . lang('GTIN') . '</label>
                                        <input type="text" name="gtin" id="gtin" aria-describedby="gtin_help" class="form-control" maxlength="50" placeholder="' . lang('e.g. UPC') . '" value="' . h($v('gtin')) . '" />
                                        <div class="form-text" id="gtin_help">' . lang('The number of the barcode on the article. Sent in product feeds and told to search engines.') . '</div>
                                    </div>
                                    <div class="col-12 md:col-4 my-3 d-none" id="pg_pb_gtin_moved">
                                        <div class="form-label">' . lang('GTIN') . '</div>
                                        <div class="form-control-plaintext small">
                                            <a href="#pg_pb_sec_variants"><i class="bi bi-arrow-up-circle me-1" aria-hidden="true"></i>' . lang('Set for each variant, under its row in Variants') . '</a>
                                        </div>
                                    </div>
                                    <div class="col-12 md:col-4 my-3">
                                        <label for="mpn" class="form-label">' . lang('MPN') . '</label>
                                        <input type="text" name="mpn" id="mpn" aria-describedby="mpn_help" class="form-control" maxlength="50" placeholder="' . lang('i.e. manufacturer product number') . '" value="' . h($v('mpn')) . '" />
                                        <div class="form-text" id="mpn_help">' . lang('The number the maker gives it. Sent in product feeds and told to search engines.') . '</div>
                                    </div>
                                    <div class="col-12 pg-field-span-6 my-3">
                                        <label for="google_product_category" class="form-label d-block">' . lang('Google Product Category') . '</label>
                                        <select name="google_product_category" id="google_product_category" class="form-control" data-pg-combobox data-pg-source="google_taxonomy_action.php?action=search" data-pg-min-length="2" data-pg-free-text data-placeholder="' . h(lang('Google Product Category')) . '"><option value=""></option>' . $output_google_product_category_option . '</select>' . pg_fields_script() . '
                                        <div class="form-text" id="pg_pb_taxonomy_status">' . $output_taxonomy_status . '</div>
                                    </div>
                                    ' . $output_barcode_fields . '
                                    ' . $output_barcode_pointer . '
                                </div>
                            </div>
                        </div>
                    </div>

                    ' . $pg_merchant['card'] . '


                    <!-- ------------------------------------- after the sale -->
                    <!-- What buying the product does once the order is placed:
                         membership days, private access, the gift card e-mail,
                         tickets, the receipt and its e-mails, a form record, a
                         comment. Each fold opens by itself when its switch is on.

                         No data-bs-parent, so more than one can be open at once.
                         Collapsing a half-filled section because the operator opened
                         another one is worse than a longer page.

                         Apostrophes are avoided in this comment on purpose: the
                         whole block sits inside a PHP single-quoted string, and one
                         stray quote ends it. -->
                    <div class="col-12" id="pg_pb_sec_after_sale">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-bag-check fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('After the sale') . '</span>
                            </div>
                            <div class="card-body">
                                <div class="accordion" id="pg_pb_advanced">

                                    <details class="accordion-item"' . (($v('membership_renewal') or $v('grant_private_access') or $v('contact_group_id')) ? ' open' : '') . '>
                                        <summary class="accordion-header"><i class="bi bi-person-badge me-3"></i>' . lang('Membership and access') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">

                                    <div class="col-12 md:col-3 my-3">
                                        <label for="membership_renewal" class="form-label">' . lang('Add Days to Customer\'s Membership') . '</label>
                                        <label class="form-control form-adorn form-adorn-end">
                                            <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                            <input type="text" name="membership_renewal" id="membership_renewal" aria-describedby="membership_renewal_help" class="form-ghost" size="7" maxlength="7" inputmode="numeric" style="text-align:right;" value="' . h($v('membership_renewal')) . '" />
                                        </label>
                                        <div class="form-text text-end" id="membership_renewal_help">' . lang('0 for none') . '</div>
                                    </div>

                                    <!-- What buying this actually does lives in submit_order.php and
                                         membership_job.php. The operator types a number into a box
                                         and cannot see the rest, so it is written out here. Hidden
                                         until the box has a value: with none of this happening, the
                                         list would be describing a thing that does not occur. -->
                                    <div class="col-12 lg:col-8 my-3 d-none" id="pg_pb_membership_effects">
                                        <div class="alert theme-secondary mb-0">
                                            <div class="fw-semibold mb-1" id="pg_pb_membership_summary"></div>
                                            <ul class="mb-0 ps-5 small">' . $output_membership_effects . '</ul>
                                        </div>
                                    </div>

                                    ' . pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                'id'    => 'grant_private_access',
                                                'name'  => 'grant_private_access',
                                                'label' => lang('Grant Private Access to Customer'),
                                                'help'  => lang('Buying this opens a private folder to the customer.'),
                                                'panel' =>
                                                    '<div class="col-12 md:col-6">
                                                        <label class="form-label" for="private_folder">' . lang('Set "View" Access to Folder') . '</label>
                                                        <select class="form-control" id="private_folder" name="private_folder">
                                                            <option value="">-' . lang(array('string' => 'Select {var:1}', 'vars' => array(lang('Folder')))) . '-</option>' . $private_folder_options . '
                                                        </select>
                                                    </div>
                                                    <div class="col-12 md:col-6">
                                                        <label for="private_days" class="form-label">' . lang('Access duration') . '</label>
                                                        <label class="form-control form-adorn form-adorn-end">
                                                            <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                                            <input type="text" name="private_days" id="private_days" aria-describedby="private_days_help pg_pb_access_quantity" class="form-ghost" size="7" maxlength="7" inputmode="numeric" style="text-align:right;" value="' . h($v('private_days')) . '" />
                                                        </label>
                                                        <div class="form-text text-end" id="private_days_help">' . lang('leave blank for no expiration') . '</div>
                                                        <div class="form-text text-end d-none" id="pg_pb_access_quantity"></div>
                                                    </div>
                                                    <div class="col-12 pg-field-span-6">
                                                        <label class="form-label" for="send_to_page">' . lang('Set Customer\'s Start Page to') . '</label>
                                                        ' . pg_picker_field('page', 'send_to_page', $v('send_to_page'), array('describedby' => 'send_to_page_help')) . '
                                                            <div class="form-text" id="send_to_page_help">' . lang('The page the customer lands on after signing in.') . '</div>
                                                    </div>',
                                            ))) . '
                                    ' . (pg_schema_has('products', 'access_when_paid') ? pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                'id'    => 'access_when_paid',
                                                'name'  => 'access_when_paid',
                                                'label' => lang('Open when the order is paid'),
                                                'help'  => lang('While an order waits for its payment, the membership days, the private access and the contact group wait too; the days count from the payment. Off, they open with the order.'),
                                            )), (((int) $v('membership_renewal') > 0) || $v('grant_private_access') || ((int) $v('contact_group_id') > 0)) ? '' : 'd-none') : '') . '
                                                </div>
                                            </div>
                                    </details>
    ' . ($gift_cards_enabled ? '
                                    <details class="accordion-item"' . ($v('gift_card') ? ' open' : '') . '>
                                        <summary class="accordion-header"><i class="bi bi-gift me-3"></i>' . lang('Email Gift Card') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">

                                    <!-- What ordering this does lives in submit_order.php and the
                                         e-mail queue; none of it is guessable from a switch. -->
                                    <div class="col-12 d-none" id="pg_pb_giftcard_effects">
                                        <div class="alert theme-secondary mb-0">
                                            <ul class="mb-0 ps-5 small">' . $output_gift_card_effects . '</ul>
                                        </div>
                                    </div>

                                    ' . pg_pb_render_switch_row(
                                                pg_pb_render_switch(array(
                                                    'id'    => 'gift_card',
                                                    'name'  => 'gift_card',
                                                    'label' => lang('Email Gift Card'),
                                                    'help'  => lang('Each unit bought is a gift card, sent by e-mail to the person the customer names.'),
                                                    'panel' =>
                                                        '<div class="col-12">
                                                            <label class="form-label" for="gift_card_email_subject">' . lang('Subject') . '</label>
                                                            <input type="text" id="gift_card_email_subject" name="gift_card_email_subject" class="form-control" maxlength="255" value="' . h($v('gift_card_email_subject')) . '" />
                                                            <div class="d-flex flex-wrap gap-1 mt-1" data-pg-pb-giftvar-target="gift_card_email_subject">' . $output_gift_card_variables . '</div>
                                                        </div>
    
                                                        <fieldset class="col-12 mt-5">
                                                            <legend class="form-label fs-md">' . lang('Format') . '</legend>
                                                            <div class="form-field d-inline-grid me-5">
                                                                <input class="radio collapse-switcher" type="radio" id="gift_card_email_format_plain_text" name="gift_card_email_format" checked="checked" value="plain_text" data-bs-target="#gift_card_email_format_plain_text_row" />
                                                                <label class="" for="gift_card_email_format_plain_text">' . lang('Plain Text') . '</label>
                                                            </div>
                                                            <div class="form-field d-inline-grid me-5">
                                                                <input class="radio collapse-switcher" type="radio" id="gift_card_email_format_html" name="gift_card_email_format" value="html"' . (($v('gift_card_email_format') === 'html') ? ' checked="checked"' : '') . ' data-bs-target="#gift_card_email_format_html_row" />
                                                                <label class="" for="gift_card_email_format_html">' . lang('HTML') . '</label>
                                                            </div>
                                                        </fieldset>
    
                                                        <div class="col-12 collapse popover fade bs-popover-bottom p-0 w-100 mb-3 mt-3" id="gift_card_email_format_plain_text_row">
                                                            <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(18px, 0px);"></div>
                                                            <div class="popover-body">
                                                                <label for="gift_card_email_body" class="form-label">' . lang('Body') . '</label>
                                                                <textarea class="form-control" id="gift_card_email_body" aria-describedby="gift_card_email_body_help" name="gift_card_email_body" rows="4">' . h($v('gift_card_email_body')) . '</textarea>
                                                            <div class="form-text" id="gift_card_email_body_help">' . lang('The text of the e-mail; a variable is filled in for each card.') . '</div>
                                                                <div class="form-label small fg-secondary mt-3 mb-1">' . lang('Insert a variable') . '</div>
                                                                <div class="d-flex flex-wrap gap-1" data-pg-pb-giftvar-target="gift_card_email_body">' . $output_gift_card_variables . '</div>
                                                            </div>
                                                        </div>
    
                                                        <div class="col-12 collapse popover fade bs-popover-bottom p-0 w-100 mb-3 mt-3" id="gift_card_email_format_html_row">
                                                            <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(111px, 0px);"></div>
                                                            <div class="popover-body">
                                                                <div class="row">
                                                                    <div class="col-12 pg-field-span-6">
                                                                        <label class="form-label" for="gift_card_email_page_id">' . lang('Page') . '</label>
                                                                        ' . pg_picker_field('page', 'gift_card_email_page_id', $v('gift_card_email_page_id'), array('describedby' => 'gift_card_email_page_id_help')) . '
                                                                    <div class="form-text" id="gift_card_email_page_id_help">' . lang('The page sent as the e-mail.') . '</div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>',
                                                ))) . '
                                                </div>
                                            </div>
                                    </details>
    ' : '') . '
    ' . ($tickets_mark_drawn ? '
                                    <details class="accordion-item"' . ($v('gives_tickets') ? ' open' : '') . '>
                                        <summary class="accordion-header"><i class="bi bi-ticket-perforated me-3"></i>' . lang('Event Tickets') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">
                                    ' . pg_pb_render_switch_row(
                                                pg_pb_render_switch(array(
                                                    'id'    => 'gives_tickets',
                                                    'name'  => 'gives_tickets',
                                                    'label' => lang('Gives tickets'),
                                                    'help'  => lang('Each unit ordered gives a ticket with a QR code, made when the order is completed and checked in at the door.'),
                                                ))) . '
                                                </div>
                                            </div>
                                    </details>
    ' : '') . '
    ' . (pg_schema_has('products', 'proof_required') ? '
                                    <details class="accordion-item"' . ($v('proof_required') ? ' open' : '') . '>
                                        <summary class="accordion-header"><i class="bi bi-patch-check me-3"></i>' . lang('Proof') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">
                                    ' . pg_pb_render_switch_row(
                                                pg_pb_render_switch(array(
                                                    'id'    => 'proof_required',
                                                    'name'  => 'proof_required',
                                                    'label' => lang('Needs a proof before it is made'),
                                                    'help'  => lang('For goods made to order, such as print, engraving or a cake: an order of it waits until the buyer has approved the proof you send.'),
                                                ))) . '
                                                </div>
                                            </div>
                                    </details>
    ' : '') . '
    ' . pg_pb_render_withdrawal_part($v('withdrawal_exempt'), ($pg_mode === 'edit') ? (int) (isset($context['product_id']) ? $context['product_id'] : $v('id', 0)) : 0, (string) $v('selection_type', 'quantity')) . '
                                    <details class="accordion-item">
                                        <summary class="accordion-header"><i class="bi bi-bag-check me-3"></i>' . lang('Order Complete Options') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">

                                    <div class="col-12 my-3">
                                        <label class="form-label" for="order_receipt_message">' . lang('Order Receipt Page Message') . '</label>
                                        <textarea id="order_receipt_message" aria-describedby="order_receipt_message_help" name="order_receipt_message">' . h($v('order_receipt_message')) . '</textarea>
                                        <div class="form-text" id="order_receipt_message_help">' . lang('Added to the order receipt of customers who buy this.') . '</div>
                                    </div>

                                    <div class="col-12 md:col-6 my-3">
                                        <label class="form-label" for="order_receipt_bcc_email_address">' . lang('Order Receipt BCC E-mail Address') . '</label>
                                        <input type="text" class="form-control" id="order_receipt_bcc_email_address" aria-describedby="order_receipt_bcc_email_address_help" name="order_receipt_bcc_email_address" maxlength="100" inputmode="email" value="' . h($v('order_receipt_bcc_email_address')) . '" />
                                        <div class="form-text" id="order_receipt_bcc_email_address_help">' . lang('Gets a hidden copy of the order receipt e-mail when this is bought.') . '</div>
                                    </div>
                                    <div class="col-12 md:col-6 my-3">
                                        <label class="form-label" for="email_page">' . lang('E-mail Additional Page to Customer') . '</label>
                                        ' . pg_picker_field('page', 'email_page', $v('email_page'), array('describedby' => 'email_page_help')) . '
                                        <div class="form-text" id="email_page_help">' . lang('Sent to the customer as a second e-mail when the order completes.') . '</div>
                                    </div>
                                    <div class="col-12 md:col-6 my-3">
                                        <label class="form-label" for="email_bcc">' . lang('BCC E-mail Address') . '</label>
                                        <input type="text" class="form-control" id="email_bcc" aria-describedby="email_bcc_help" name="email_bcc" maxlength="100" inputmode="email" value="' . h($v('email_bcc')) . '" />
                                        <div class="form-text" id="email_bcc_help">' . lang('Gets a hidden copy of that additional page. Blank: the e-mail address of the shop.') . '</div>
                                    </div>

                                    <div class="col-12 md:col-6 my-3">
                                        <label class="form-label" for="contact_group_id">' . lang('Add to Contact Group') . '</label>
                                        <select class="form-control" id="contact_group_id" aria-describedby="contact_group_id_help pg_pb_group_before_payment" name="contact_group_id">
                                            <option value="">-' . lang(array('string' => 'Select {var:1}', 'vars' => array(lang('Contact Group')))) . '-</option>' . select_contact_group($v('contact_group_id'), $user) . '
                                        </select>
                                        <div class="form-text" id="contact_group_id_help">' . lang('The contact of the customer joins this group.') . '</div>' . (pg_schema_has('products', 'access_when_paid') ? '
                                        <div class="form-text' . ((((int) $v('contact_group_id') > 0) && !$v('access_when_paid')) ? '' : ' d-none') . '" id="pg_pb_group_before_payment">' . lang('This group is joined before the payment') . '</div>' : '') . '
                                    </div>
                                    <div class="col-12 pg-field-span-3 my-3">
                                        <label for="reward_points" class="form-label">' . lang('Reward Points') . '</label>
                                        <input type="text" name="reward_points" id="reward_points" aria-describedby="reward_points_help" class="form-control" size="5" maxlength="9" inputmode="numeric" style="text-align:right;" value="' . h($v('reward_points')) . '" />
                                        <div class="form-text" id="reward_points_help">' . lang('Given for each unit to customers who are signed in, while the Reward Program is on.') . '</div>
                                    </div>
                                                </div>
                                            </div>
                                    </details>
                                    <details class="accordion-item"' . ($v('submit_form') ? ' open' : '') . '>
                                        <summary class="accordion-header"><i class="bi bi-file-earmark-text me-3"></i>' . lang('Submit Form') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">
                                    ' . pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                'id'    => 'submit_form',
                                                'name'  => 'submit_form',
                                                'label' => lang('Submit Form'),
                                                'help'  => lang('Buying this creates or updates a record on one of your custom forms.'),
                                                'panel' => '<div class="col-12">' . $output_submit_form_block . '</div>',
                                            ))) . '
                                                </div>
                                            </div>
                                    </details>

                                    <details class="accordion-item"' . ($v('add_comment') ? ' open' : '') . '>
                                        <summary class="accordion-header"><i class="bi bi-chat-left-text me-3"></i>' . lang('Add Comment') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">
                                    ' . pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                'id'    => 'add_comment',
                                                'name'  => 'add_comment',
                                                'label' => lang('Add Comment'),
                                                'help'  => lang('Buying this posts a comment on a page, as the customer.'),
                                                'panel' =>
                                                    '<div class="col-12 pg-field-span-6">
                                                        <label class="form-label" for="add_comment_page_id">' . lang('Page') . '</label>
                                                        ' . pg_picker_field('page', 'add_comment_page_id', $v('add_comment_page_id'), array('describedby' => 'add_comment_page_id_help')) . '
                                                            <div class="form-text" id="add_comment_page_id_help">' . lang('The page the comment is posted on.') . '</div>
                                                    </div>
                                                    <div class="col-12">
                                                        <label class="form-label" for="add_comment_name">' . lang('Name') . '</label>
                                                        <input type="text" class="form-control" id="add_comment_name" name="add_comment_name" maxlength="100" value="' . h($v('add_comment_name')) . '" />
                                                        <div class="form-text">' . lang('Leave blank to post as Anonymous. ^^billing_first_name^^ ^^billing_last_name^^ puts the name on the order here.') . '</div>
                                                    </div>
                                                    <div class="col-12 my-3">
                                                        <label class="form-label" for="add_comment_message">' . lang('Message') . '</label>
                                                        <textarea class="form-control" id="add_comment_message" aria-describedby="add_comment_message_help" name="add_comment_message" rows="3">' . h($v('add_comment_message')) . '</textarea>
                                                            <div class="form-text" id="add_comment_message_help">' . lang('The text of the comment. A variable of the order, such as ^^order_number^^, may stand in it.') . '</div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="form-field">
                                                            <div class="switch"><input class="" type="checkbox" role="switch" value="1" id="add_comment_only_for_submit_form_update" aria-describedby="add_comment_only_for_submit_form_update_help" name="add_comment_only_for_submit_form_update"' . ($v('add_comment_only_for_submit_form_update') ? ' checked="checked"' : '') . ' /></div>
                                                            <label class="" for="add_comment_only_for_submit_form_update">' . lang('Only when a submitted form is updated') . '</label>
                                                        </div>
                                                            <div class="form-text mt-0" id="add_comment_only_for_submit_form_update_help" style="padding-left:2.5em;">' . lang('No comment when the order changed no record of the form.') . '</div>
                                                    </div>',
                                            ))) . '
                                                </div>
                                            </div>
                                    </details>

                                    <!-- One setting read by both features above: a quantity of
                                         three writes three records or one, and the comment follows
                                         what the form does. Its own group, so it is found whichever
                                         of the two is on; the column is submit_form_quantity_type. -->
                                    <details class="accordion-item" id="pg_pb_submit_quantity"' . (($v('submit_form') || $v('add_comment')) ? ' open' : '') . '>
                                        <summary class="accordion-header"><i class="bi bi-stack me-3"></i>' . lang('Quantity for Submit Form and Add Comment') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">
                                                    <div class="col-12">
                                                        <fieldset aria-describedby="submit_form_quantity_type_help">
                                                            <legend class="form-label pg-field-label">' . lang('When a customer buys more than one') . '</legend>
                                                            <div class="form-field">
                                                                <input class="radio" type="radio" name="submit_form_quantity_type" id="submit_form_quantity_type_quantity" value="One Form per Quantity"' . (($v('submit_form_quantity_type') === 'One Form per Quantity') ? ' checked="checked"' : '') . ' />
                                                                <label class="" for="submit_form_quantity_type_quantity">' . lang('One form/comment per quantity') . '</label>
                                                            </div>
                                                            <div class="form-field">
                                                                <input class="radio" type="radio" name="submit_form_quantity_type" id="submit_form_quantity_type_product" value="One Form per Product"' . (($v('submit_form_quantity_type') !== 'One Form per Quantity') ? ' checked="checked"' : '') . ' />
                                                                <label class="" for="submit_form_quantity_type_product">' . lang('One form/comment per product') . '</label>
                                                            </div>
                                                        </fieldset>
                                                        <div class="form-text" id="submit_form_quantity_type_help">' . lang('Submit Form and Add Comment both follow this. The Product Form under Advanced has its own choice.') . '</div>
                                                    </div>
                                                </div>
                                            </div>
                                    </details>

                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ------------------------------------------- advanced -->
                    <!-- What few products use: a form the customer fills in while
                         ordering, the custom product fields and the internal note. -->
                    <div class="col-12" id="pg_pb_sec_advanced">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-sliders fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . lang('Advanced') . '</span>
                            </div>
                            <div class="card-body">
                                <div class="accordion" id="pg_pb_advanced_more">
    ' . ($form_feature_ready ? '
                                    <details class="accordion-item"' . ($v('product_form') ? ' open' : '') . '>
                                        <summary class="accordion-header"><i class="bi bi-ui-checks me-3"></i>' . lang('Product Form') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">
                                    ' . pg_pb_render_switch_row(
                                            pg_pb_render_switch(array(
                                                'id'    => 'product_form',
                                                'name'  => 'product_form',
                                                'label' => lang('Enable Product Form'),
                                                'help'  => lang('Questions the customer answers in the cart, under this product, before paying. The answers are kept with the order: on its screen here, on the receipt and on the packing slip. You add the questions on the next screen.'),
                                                'panel' =>
                                                    '<div class="col-12 mb-5">
                                                        <div class="alert theme-primary mb-0 pg-pb-group-only d-none">
                                                            <i class="bi bi-info-circle me-3"></i>' . lang('One form is drawn for the whole set and written to every variant.') . '
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <label class="form-label" for="form_name">' . lang('Form Title for Display') . '</label>
                                                        <input type="text" id="form_name" aria-describedby="form_name_help" name="form_name" class="form-control" maxlength="100" value="' . h($v('form_name')) . '" />
                                                            <div class="form-text" id="form_name_help">' . lang('Shown above the questions in the cart. Blank: no title.') . '</div>
                                                    </div>
                                                    <div class="col-12 md:col-3">
                                                        <label class="form-label" for="form_label_column_width">' . lang('Label Column Width') . '</label>
                                                        <label class="form-control form-adorn form-adorn-end">
                                                            <span class="form-adorn-text" aria-hidden="true">%</span>
                                                            <input type="text" id="form_label_column_width" name="form_label_column_width" aria-describedby="form_label_column_width_help" class="form-ghost" size="3" maxlength="3" inputmode="numeric" value="' . h($v('form_label_column_width')) . '" />
                                                        </label>
                                                        <div class="form-text" id="form_label_column_width_help">' . lang('leave blank for auto') . '</div>
                                                    </div>
                                                    <!-- The Product Form\'s own quantity choice
                                                         (form_quantity_type), read apart from the one of
                                                         Submit Form and Add Comment. -->
                                                    <div class="col-12 mt-3">
                                                        <fieldset aria-describedby="form_quantity_type_help">
                                                            <legend class="form-label pg-field-label">' . lang('When a customer buys more than one') . '</legend>
                                                            <div class="form-field">
                                                                <input value="One Form per Quantity" class="radio" type="radio" id="form_quantity_type_one_form_per_quantity" name="form_quantity_type"' . (($v('form_quantity_type', 'One Form per Quantity') !== 'One Form per Product') ? ' checked="checked"' : '') . ' />
                                                                <label class="" for="form_quantity_type_one_form_per_quantity">' . lang('One form per quantity') . '</label>
                                                            </div>
                                                            <div class="form-field">
                                                                <input value="One Form per Product" class="radio" type="radio" id="form_quantity_type_one_form_per_product" name="form_quantity_type"' . (($v('form_quantity_type', 'One Form per Quantity') === 'One Form per Product') ? ' checked="checked"' : '') . ' />
                                                                <label class="" for="form_quantity_type_one_form_per_product">' . lang('One form per product') . '</label>
                                                            </div>
                                                        </fieldset>
                                                        <div class="form-text" id="form_quantity_type_help">' . lang('One form per quantity asks the questions again for each unit, up to 100. One form per product asks them once.') . '</div>
                                                    </div>',
                                            ))) . '
                                                </div>
                                            </div>
                                    </details>
    ' : '') . '
                                    <details class="accordion-item">
                                        <summary class="accordion-header"><i class="bi bi-journal-text me-3"></i>' . lang('Helpful Contents') . ' <svg class="accordion-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="m2 5 6 6 6-6"/></svg></summary>
                                            <div class="accordion-body">
                                                <div class="row">
                                    ' . $output_custom_product_fields . '
                                    <div class="col-12 my-3">
                                        <label for="notes" class="form-label">' . lang('Notes') . '</label>
                                        <textarea name="notes" id="notes" class="form-control" rows="3">' . h($v('notes')) . '</textarea>
                                        <div class="form-text">' . lang('Internal note. Customers never see it.') . '</div>
                                    </div>
                                                </div>
                                            </div>
                                    </details>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

            </div>

            <!-- ------------------------------------------------- side column -->
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <!-- 3.3rem, not 1: the control panel header is fixed and the
                     column slides under it. -->
                <div class="position-sticky" style="top:3.3rem;">
                    <!--
                        Barcode above the preview. It is the one panel here the
                        operator acts on rather than reads, so it goes where the
                        eye lands first; the sketches below it are for glancing
                        at while typing.

                        The section navigation used to sit under these and is
                        gone: it duplicated a scroll, and on a short viewport it
                        was tall enough to push the preview off the screen — the
                        panel it was sharing the column with.
                    -->
                    ' . $output_workspace_card . '
                    ' . $output_barcode_card . '
                    ' . $output_stock_moves_card . '
                    ' . $output_supplier_feed_card . '
                    ' . pg_pb_render_preview($pg_mode !== 'edit') . '
                </div>
            </div>

            <!--
                Its own column, and last in the row.

                On a narrow screen the columns stack in source order, so while this
                lived inside the form column the save bar came before the preview:
                the operator was asked to commit and only afterwards shown what they
                had built. order-3 puts it after both, which is the order the work
                actually happens in — fill in, look, save.

                Width matches the form column so it stays under the fields on a wide
                screen rather than running beneath the preview; 8 + 4 already fills
                the row, so this wraps onto its own line.
            -->
            <!--
                Same save bar as every other edit screen: a
                centred button in a sticky nav, nothing else. The alert box that used
                to sit here said what the button would do, but it said it in a shape
                no other screen uses and at a size that competed with the form.

                The sentence itself was worth keeping, so it moved to the top of the
                preview panel — which is where the operator is already looking to
                check their work, and where it reads as a description of the product
                rather than as a warning attached to a button.

                The stickiness sits on the column, not on a div inside it: a sticky
                box is confined to its own parent, and a wrapper only as tall as the
                bar gives it nothing to travel within. The parent of this column is
                the row, which is as tall as the whole form.
            -->
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation pg-bar-rows text-center mb-7" aria-label="' . lang('data edit buttons') . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            ' . ($pg_recycled ? $pg_bin_link : '
                            <button type="submit" id="pg_pb_create" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success">
                                <span class="bi ' . (($pg_mode === 'edit') ? 'bi-check-circle' : 'bi-plus-circle') . ' me-3"></span><span class="pg-btn-label">' . (($pg_mode === 'edit') ? lang(array('string' => 'Save')) : lang(array('string' => 'Create'))) . '</span>
                            </button>
                            ' . (($pg_mode === 'edit')
                                // Saves and comes back to this product
                                // (edit_product.php), where Save goes on to the list.
                                ? '<button type="submit" name="submit_save_and_stay" value="1" class="btn my-1 btn-outline theme-success"><span class="bi bi-arrow-repeat me-3" aria-hidden="true"></span><span class="pg-btn-label">' . lang('Save and Keep Editing') . '</span></button>'
                                . '<button type="submit" name="submit_delete" value="Delete" class="btn my-1 btn-solid theme-danger" formnovalidate data-confirm-content="' . h(pg_catalog_bin_ready() ? lang(array('string' => 'This {var:1} will be moved to the Recycle Bin. It can be restored from the Recycle Bin in the Catalog Manager.', 'vars' => array(lang('product')))) : lang(array('string' => 'WARNING: This {var:1} will be permanently deleted.', 'vars' => array(lang('product'))))) . '"><span class="bi bi-trash me-3"></span><span class="pg-btn-label">' . lang(array('string' => 'Delete')) . '</span></button>'
                                : '')) . '
                        </div>
                    </div>
                </nav>
            </div>
        </div>
    </form>
    ' . $pg_merchant['form'] . '

    <!-- Outside the form on purpose — see pg_pb_render_attribute_modal(). -->
    ' . pg_pb_render_attribute_modal() . '
    <script>
        /* "<\/" is escaped below because this JSON sits inside a script element: a
           translation containing a literal closing script tag would end the block
           early and dump the rest of the page as markup.
           The same applies to this comment, which is why the tag is written with a
           backslash here — spelling it out plainly terminated the block and left
           window.PinegrapProductBuilder undefined, so every request went out with
           an empty CSRF token. */
        window.PinegrapProductBuilder = {
            currencySymbol: ' . str_replace('</', '<\/', encode_json(BASE_CURRENCY_SYMBOL)) . ',
            // The separators the catalog, the cart and the receipt write with.
            moneySeparators: ' . str_replace('</', '<\/', encode_json(pg_number_separators())) . ',
            moneySign: ' . encode_json(pg_money_sign_pattern()) . ',
            moneyDecimals: ' . pg_currency_written_decimals(BASE_CURRENCY_CODE) . ',
            token: ' . str_replace('</', '<\/', encode_json($_SESSION['software']['token'])) . ',
            // Host only, the way a search result prints it — no scheme.
            siteUrl: ' . str_replace('</', '<\/', encode_json(HOSTNAME . PATH)) . ',
            // The letters the save spells an address with, so the
            // search result preview shows the address the save will write.
            asciiTable: ' . str_replace('</', '<\/', encode_json(pg_address_ascii_table())) . ',
            // On Edit, a blank Catalog Name box keeps the stored address
            // (the save rebuilds it only when the box changed), so the preview
            // shows that address instead of one made from the description.
            storedAddress: ' . (($pg_mode === 'edit')
                ? str_replace('</', '<\/', encode_json((string) db_value("SELECT address_name FROM products WHERE id = '" . e((int) (isset($context['product_id']) ? $context['product_id'] : $v('id', 0))) . "'")))
                : 'null') . ',
            // One option per attribute while editing: a product is one variant, and
        // a screen that lets it hold two options of the same attribute is a
        // screen that quietly turns it into a set.
        mode: ' . str_replace('</', '<\/', encode_json($pg_mode)) . ',
        singleOptionPerAttribute: ' . (($pg_mode === 'edit') ? 'true' : 'false') . ',
        seoCounters: true,
            barcodeFormat: ' . str_replace('</', '<\/', encode_json($barcode_format)) . ',
            // What this server takes in one upload. Without it the picker sends
            // the whole selection as one request and finds out from a discarded
            // POST that it was too big — see pg_pb_upload_limits().
            uploadLimits: ' . str_replace('</', '<\/', encode_json(pg_pb_upload_limits())) . ',
            labels: ' . str_replace('</', '<\/', encode_json($labels)) . '
        };
    </script>
    <script>
    ' . (($pg_mode === 'edit') ? '
    /* The card ships its options in window._pgBarcodeOpts; this is the line
       that starts it, ported from edit_product.php:1614. */
    $(function () {
        if (window.PgBarcode && window._pgBarcodeOpts) {
            PgBarcode.initProductBarcode(window._pgBarcodeOpts);
        }
    });
    ' : '') . '
        /* Same thresholds as settings.php — the counter is telling the operator what
           a search result will fit, and that does not change per screen. */
        initSeoCounters([
            { sel: "#title",            counterId: "seo_c_title",            min: 50,  max: 60  },
            { sel: "#meta_description", counterId: "seo_c_meta_description", min: 150, max: 160 }
        ]);
    </script>
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/sortablejs/Sortable.min.js"></script>
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_typed_amount.js?v=' . @filemtime(dirname(__FILE__) . '/assets/js/pg_typed_amount.js') . '"></script>
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/product_builder.js?v=' . @filemtime(dirname(__FILE__) . '/assets/js/product_builder.js') . '"></script>
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/product_name_check.js?v=' . @filemtime(dirname(__FILE__) . '/assets/js/product_name_check.js') . '"></script>
    ' . (($pg_mode === 'edit') ? '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/product_insights.js?v=' . @filemtime(dirname(__FILE__) . '/assets/js/product_insights.js') . '"></script>' : '') . '
    ' . pg_ai_write_assets() . '
    ' . ($ai_marks_ready ? pg_ai_fields_assets() : '') . '
    ' . pg_editor_bridge_script() . '
</main>' . output_footer();

    $liveform->remove_form();
}


/* ------------------------------------------------------------------ *
 * Loading a product back into the screen
 * ------------------------------------------------------------------ */

/**
 * The product row with the stored 0 of each "leave blank for no limit" box
 * (payments, access days, quantity limits, commission rate limit) turned
 * into '', as a new product shows them. The save stores a blank as 0 and the
 * readers take 0 as unlimited; printed back as 0 or 0.00 under a hint that
 * says blank means no limit, the box read as "none allowed". A column the
 * row lacks is not added.
 *
 * @param array $row
 * @return array
 */
function pg_pb_blank_unlimited_zeros($row)
{
    $columns = array('number_of_payments', 'private_days', 'minimum_quantity', 'maximum_quantity', 'maximum_quantity_days', 'commission_rate_limit');

    foreach ($columns as $column) {
        if (array_key_exists($column, $row) and ((float) $row[$column] == 0)) {
            $row[$column] = '';
        }
    }

    return $row;
}

/**
 * Everything the product screen needs to draw an existing product.
 *
 * Returns the same shape the screen writes, so a field that round-trips
 * correctly does so because the two halves agree on one name, not because
 * somebody remembered to map it. Columns are taken as they are; only the
 * things the form represents differently are converted.
 *
 * @return array|NULL NULL when there is no such product
 */
function pg_pb_load_product($product_id)
{
    $product_id = (int) $product_id;

    if (!$product_id) {
        return NULL;
    }

    $row = db_item("SELECT * FROM products WHERE id = '" . e($product_id) . "' LIMIT 1");

    if (!$row or ($row['id'] == '')) {
        return NULL;
    }

    // What the row holds as the form is drawn, before it is turned into what
    // the boxes show (pg_pb_untouched_columns()).
    $row['pg_pb_opened'] = pg_form_opened_text(array('code' => pg_pb_image_code_shown($row['code'])) + $row, array('address_name' => 'text') + pg_pb_opened_kinds());

    // Prices are stored in cents; the box shows currency, written with the
    // panel language's decimal separator the money mask reads
    // (pg_money_mask_attributes()).
    $row['price'] = pg_money_box((int) $row['price'], pg_shop_currency_code());

    // The same for the extra shipping cost, which was put in the box as
    // stored (500 for 5.00) and so read back a hundred times larger.
    $row['extra_shipping_cost'] = pg_money_box((int) $row['extra_shipping_cost'], pg_shop_currency_code());

    // The "was" price, NULL for none, and the switch that shows it. SELECT *
    // carries the column only on a site that has it.
    $compare_at = pg_compare_at_price_value(isset($row['compare_at_price']) ? $row['compare_at_price'] : null);

    // A bundle's Backorder switch shows its own choice, not the cache its
    // components may have lowered (pg_bundle_backorder()).
    if (!empty($row['bundle']) && array_key_exists('bundle_backorder', $row)) {
        $row['backorder'] = $row['bundle_backorder'];
    }

    $row['compare_at_price_enabled'] = is_int($compare_at);
    $row['compare_at_price']         = is_int($compare_at) ? pg_money_box($compare_at, pg_shop_currency_code()) : '';

    if (isset($row['content_amount'])) {
        $row['content_amount'] = pg_content_box($row['content_amount']);
    }

    $row = pg_pb_blank_unlimited_zeros($row);

    // The cover is products.image_name and the rest live in the xref, in the
    // order they were added. The screen treats them as one list whose first
    // entry is the cover, which is what the sortable list on screen means.
    $images = array();

    if ($row['image_name'] != '') {
        $images[] = $row['image_name'];
    }

    foreach (pg_product_more_images(array($product_id)) as $more) {
        $images = array_merge($images, $more);
    }

    $row['selected_images'] = $images;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');
    $row['pg_pb_picture_alts'] = pg_product_image_alts(array($product_id))[$product_id] ?? array();

    $row['catalog_group_ids'] = array();

    foreach (db_items("SELECT product_group FROM products_groups_xref WHERE product = '" . e($product_id) . "'") as $group) {
        $row['catalog_group_ids'][] = (int) $group['product_group'];
    }

    $row['allowed_zones'] = array();

    foreach (db_items("SELECT zone_id FROM products_zones_xref WHERE product_id = '" . e($product_id) . "'") as $zone) {
        $row['allowed_zones'][] = (int) $zone['zone_id'];
    }

    // The barcode is its own table and a product can hold several; the field on
    // screen edits the first, which is the one the label was printed from.
    $row['pg_pb_barcode'] = '';

    if (defined('BARCODE_ENABLED') && BARCODE_ENABLED) {
        $barcode = db_item("SELECT barcode FROM product_barcodes WHERE product_id = '" . e($product_id) . "' ORDER BY id LIMIT 1");
        if ($barcode and ($barcode['barcode'] != '')) {
            $row['pg_pb_barcode'] = $barcode['barcode'];
        }
    }

    // Field mappings for the submit-form feature, as the JavaScript calls that
    // recreate the rows on screen. product_submit_form_add_field() lives in
    // backend.src.js and is what the "Add Field" button uses, so a saved row and
    // a new one are built by the same code.
    $row['pg_pb_submit_form_create_js'] = '';
    $row['pg_pb_submit_form_update_js'] = '';

    foreach (db_items(
        "SELECT action, form_field_id, value
        FROM product_submit_form_fields
        WHERE product_id = '" . e($product_id) . "'
        ORDER BY id") as $field) {

        $call = 'product_submit_form_add_field(' . encode_json($field) . ');' . "\n";

        if ($field['action'] == 'create') {
            $row['pg_pb_submit_form_create_js'] .= $call;
        } else {
            $row['pg_pb_submit_form_update_js'] .= $call;
        }
    }

    // Which options this product carries. On the edit screen these are the
    // product's attributes, one per attribute — not a matrix.
    $row['pg_pb_selected_option_ids'] = array();

    $row['pg_pb_option_pictures'] = array();

    foreach (pg_pb_product_attribute_rows($product_id) as $attribute_row) {
        $row['pg_pb_selected_option_ids'][] = (int) $attribute_row['option_id'];

        if ((string) ($attribute_row['image_name'] ?? '') !== '') {
            $row['pg_pb_option_pictures'][(int) $attribute_row['option_id']] = $attribute_row['image_name'];
        }
    }

    // The switch is called product_form and the column is called form. The
    // switch reads its state by its own id, so without this line a product that
    // has a form opens with the switch off — and saving that screen turns the
    // form off. A rename would have been cleaner, but "form" is the column name
    // in every query in the codebase and "product_form" is what the JS hooks.
    $row['product_form'] = !empty($row['form']);

    // Does it actually have fields? A form switched on with nothing drawn is
    // still a form; a product with neither has no form screen worth offering.
    $row['pg_pb_has_form_fields'] = (int) db_value(
        "SELECT COUNT(*) FROM form_fields
        WHERE product_id = '" . e($product_id) . "' AND form_type = 'product'");

    // Which variant this product is, if it is one. Read-only on this screen:
    // editing a product and editing a variant set are separate screens.
    $row['pg_pb_variant_of'] = pg_pb_variant_group_id($product_id);

    return $row;
}


/**
 * The options of the attributes a product has one of, as the screen's cards
 * open: option ids, lowest first, joined by commas. Those it can have
 * several of travel with fields of their own (pg_product_several_posted()).
 *
 * @param int $product_id
 * @return string
 */
function pg_pb_plain_option_ids($product_id)
{
    $ids = array_map('intval', array_column(array_filter(
        (array) db_items("SELECT attribute_id, option_id FROM products_attributes_xref WHERE product_id = '" . (int) $product_id . "'"),
        function ($row) {
            static $several = null;
            $several = ($several === null) ? array_map('intval', (array) pg_product_attribute_hold_ids(true)) : $several;

            return !in_array((int) $row['attribute_id'], $several, true);
        }), 'option_id'));
    sort($ids);

    return implode(',', $ids);
}

/**
 * Whether the cards still say the options the screen opened with: the ones
 * stored now then stay. Pure.
 *
 * @param array $attributes the row's array('attribute_id', 'option_id') pairs
 * @param array $post
 * @return bool false for a form without the opened options
 */
function pg_pb_options_unmoved($attributes, $post)
{
    $ids = array_map('intval', array_column($attributes, 'option_id'));
    sort($ids);

    return is_string($post['options_was'] ?? null) && (implode(',', $ids) === $post['options_was']);
}

/**
 * Write the product screen back to an existing product.
 *
 * Mirrors pg_pb_save_new_product() for the single-product case, with three
 * differences that only exist when editing:
 *
 *   The SKU is not passed through get_unique_name(). On create that guards
 *   against a matrix producing a name that is taken; on edit it would rename
 *   the product to "shirt[1]" every time the operator pressed save without
 *   touching the field.
 *
 *   The xref tables are rewritten rather than added to, so unticking a
 *   category actually removes it.
 *
 *   The attribute link is left alone. Which variant this product is belongs to
 *   the set, and this screen does not draw that control.
 */
function pg_pb_update_product($product_id)
{
    $product_id = (int) $product_id;

    if (!$product_id) {
        return array('name' => '');
    }

    // The shipping panel, the Email Gift Card section and an unlabelled
    // custom field are not drawn when their switch is off, so they post
    // nothing; their columns and the zone rows keep what is stored.
    $shipping_on = (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING == TRUE);

    $product = pg_pb_drop_undrawn_columns(
        pg_pb_common_from_post(),
        $shipping_on,
        (defined('ECOMMERCE_GIFT_CARD') && ECOMMERCE_GIFT_CARD == TRUE),
        pg_pb_custom_product_field_labels());
    $images  = pg_pb_selected_images();

    pg_pb_store_image_code_template(isset($_POST['code']) ? $_POST['code'] : NULL);

    $product['name']               = isset($_POST['name']) ? trim($_POST['name']) : '';
    $product['short_description']  = isset($_POST['short_description']) ? trim($_POST['short_description']) : '';
    $product['price']              = pg_pb_price_to_cents(isset($_POST['price']) ? $_POST['price'] : 0);
    $product['full_description']   = prepare_rich_text_editor_content_for_input(isset($_POST['full_description']) ? $_POST['full_description'] : '');
    $product['details']            = prepare_rich_text_editor_content_for_input(isset($_POST['details']) ? $_POST['details'] : '');
    $product['title']              = isset($_POST['title']) ? trim($_POST['title']) : '';
    $product['meta_description']   = isset($_POST['meta_description']) ? trim($_POST['meta_description']) : '';
    $product['inventory']          = empty($_POST['inventory']) ? '' : '1';
    $product['inventory_quantity'] = pg_pb_posted_stock_quantity();
    $product['image_name']         = $images ? $images[0] : '';

    // Its switch off, or the amount emptied, takes the "was" price off.
    if (pg_compare_at_price_ready()) {
        $product['compare_at_price'] = pg_pb_compare_at_price_posted();
    }

    // So does the content's switch.
    if (pg_product_content_ready()) {
        $product = (pg_content_columns($_POST) ?: array()) + $product;
    }

    // A price or the Enabled switch nobody changed on the screen keeps what
    // is stored now, which may not be what the screen opened with.
    $product = pg_pb_drop_unchanged_columns($product, $_POST);

    // Any other column nobody changed stands for what is stored now, in the
    // steps below too, and is not written.
    $untouched = pg_pb_untouched_columns($product, $_POST, pg_pb_opened_kinds());

    if ($untouched) {
        $stored = (array) db_item("SELECT * FROM products WHERE id = '" . e($product_id) . "'");

        // A product without a block of its own is saved with the one shown.
        if ((string) ($stored['code'] ?? '') === '') {
            $untouched = array_values(array_diff($untouched, array('code')));
        }

        $product = array_intersect_key($stored, array_flip($untouched)) + $product;
    }

    // The address is only recalculated when the operator changed it or when the
    // product never had one. Rebuilding it on every save would silently move a
    // published product to a new URL because its short description was edited.
    //
    // The fallback order is the one edit_product.php uses (:1794-1806):
    // typed address, then short description, then name, then the id — an
    // address of some kind is required, and the id is the last thing that is
    // guaranteed to exist.
    $address_source = isset($_POST['address_name']) ? trim($_POST['address_name']) : '';
    $current        = db_value("SELECT address_name FROM products WHERE id = '" . e($product_id) . "'");

    // One that still says what the screen opened with was changed elsewhere.
    $address_kept   = pg_form_opened_untouched($_POST['opened_values'] ?? null, array('address_name' => $address_source), array('address_name' => 'text'));

    if (($address_source !== '') && ($address_source !== $current) && !($address_kept && ($current != ''))) {
        $product['address_name'] = prepare_catalog_item_address_name($address_source, $product_id, 'product');
    } elseif ($current == '') {
        if ($product['short_description'] !== '') {
            $source = $product['short_description'];
        } elseif ($product['name'] !== '') {
            $source = $product['name'];
        } else {
            $source = (string) $product_id;
        }
        $product['address_name'] = prepare_catalog_item_address_name($source, $product_id, 'product');
    }

    // Last modified. Reports and the "recently changed" ordering read it, so a
    // save that leaves it alone makes the product look untouched.
    $product['timestamp'] = time();

    // A bundle's stock is what its contents allow, never typed: the stored
    // cache is kept and pg_bundle_refresh() below brings it up to date.
    $bundle_posted = pg_pb_bundle_posted($product_id);

    if ($bundle_posted) {
        $product['bundle']             = empty($_POST['bundle']) ? 0 : 1;
        $product['bundle_pricing']     = (isset($_POST['bundle_pricing']) && ($_POST['bundle_pricing'] === 'sum')) ? 'sum' : 'fixed';
        $product['bundle_discount_bp'] = pg_bundle_discount_bp_from_input(isset($_POST['bundle_discount']) ? $_POST['bundle_discount'] : '');

        if ($product['bundle']) {
            // The Backorder tick of a bundle is its own choice; the backorder
            // column is the cache pg_bundle_refresh() below works out from it
            // and the components, so it can go up again when they allow it.
            if (pg_bundle_backorder_ready()) {
                $product['bundle_backorder'] = ($product['backorder'] === '1') ? 1 : 0;
            }

            $stored_stock = db_item("SELECT inventory, inventory_quantity FROM products WHERE id = '" . e($product_id) . "'");

            if ($stored_stock) {
                $product['inventory']          = ((string) $stored_stock['inventory'] === '1') ? '1' : '';
                $product['inventory_quantity'] = (string) $stored_stock['inventory_quantity'];
            }
        }
    }

    // The stock as stored, read before the row is written: a save that moved
    // it is announced below the way a stock write through the API is.
    $stock_was = db_item("SELECT inventory, inventory_quantity FROM products WHERE id = '" . e($product_id) . "'");
    $ships_from_was = pg_preorder_active_date(pg_preorder_product_row($product_id), pg_preorder_today());

    // The count is written only when it was changed on the screen, and then
    // only over the count the screen opened with (inventory_quantity_was):
    // checkout lowers it relatively, so writing back the count read when the
    // screen opened would put units sold meanwhile back. A count that moved
    // meanwhile is kept and the operator is told; the rest of the save goes
    // through, since this screen does not refill typed fields after a
    // refusal. A bundle's count is the stored cache (above) either way.
    $stock_was_posted = isset($_POST['inventory_quantity_was']) ? $_POST['inventory_quantity_was'] : NULL;
    $stock_action     = 'write';
    $stock_guarded    = FALSE;
    $stock_kept       = NULL;
    $bundle_refused   = '';

    // On a site with stock locations the screen posts one quantity per
    // location and no total (pg_pb_render_stock_quantity()): the stored total
    // stays in the row and the differences go through the writer below.
    $stock_by_location = isset($_POST['stock_location']) && is_array($_POST['stock_location'])
        && pg_stock_screen_locations() && !($bundle_posted && $product['bundle']);

    if ($stock_by_location) {
        $stock_action = 'keep';
    } elseif ($stock_was && !($bundle_posted && $product['bundle'])) {
        $stock_action = pg_pb_stock_save_action(
            $product['inventory_quantity'],
            $stock_was_posted,
            $stock_was['inventory_quantity']);

        $stock_guarded = ($stock_action === 'write') && is_numeric(trim((string) $stock_was_posted));
    }

    if ($stock_action !== 'write') {
        if ($stock_action === 'conflict') {
            $stock_kept = (int) $stock_was['inventory_quantity'];
        }

        $product['inventory_quantity'] = (string) $stock_was['inventory_quantity'];
    }

    pg_pb_apply_stock_flag($product, $product_id);

    // Everything this screen manages feeds the SEO score, so the stored
    // analysis is stale after any save from here.
    $product['seo_analysis_current'] = 0;

    // Which texts are an accepted "Write with AI" draft as it was used: the
    // columns the screen posts, each marked on the text saved now; without a
    // list, the stored marks whose text this save leaves as it was. An edited
    // or emptied text loses its mark (pg_ai_fields_after_save()).
    if (pg_ai_fields_ready('product')) {
        $product['ai_fields'] = pg_ai_fields_after_save(
            'product',
            isset($_POST['ai_fields']) ? $_POST['ai_fields'] : NULL,
            db_value("SELECT ai_fields FROM products WHERE id = '" . e($product_id) . "'"),
            pg_ai_fields_values('product', $product));
    }

    // A kept count is left out of the row; a changed one, with the flag it
    // decides, is written after the row and only over the opened count.
    $row           = array_diff_key($product, array_flip($untouched));
    $stock_columns = array();

    if ($stock_action !== 'write') {
        unset($row['inventory_quantity']);
    } elseif ($stock_guarded) {
        foreach (array('inventory_quantity', 'out_of_stock', 'out_of_stock_timestamp') as $column) {
            if (array_key_exists($column, $row)) {
                $stock_columns[$column] = $row[$column];
                unset($row[$column]);
            }
        }
    }

    // Rewritten, not appended: unticking has to mean something. Before the
    // row, so the pictures it has are still read with their own cover.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');
    pg_product_images_write($product_id, $images, 'db', array(), pg_pb_picture_alts_posted($_POST));

    // A pre-order's new day goes to the lines that wait for it, or neither is
    // written.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_day_move.php');

    if (pg_preorder_day_save($product_id, $row, function () use ($row, $product_id) {
        pg_pb_update_row('products', $row, 'id', $product_id);
    }) === false) {
        output_error(h(pg_preorder_day_refused_text()));
    }

    if ($stock_columns) {
        $assignments = array();

        foreach ($stock_columns as $column => $value) {
            $assignments[] = '`' . $column . "` = '" . e($value) . "'";
        }

        db(
            "UPDATE products
            SET " . implode(', ', $assignments) . "
            WHERE id = '" . (int) $product_id . "'
            AND inventory_quantity = '" . (int) trim((string) $stock_was_posted) . "'");

        // Checkout moved the count between the read above and this write:
        // the stored count stays and the flag follows it.
        if (mysqli_affected_rows(db::$con) < 1) {
            $stock_kept = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");

            $product['inventory_quantity'] = (string) $stock_kept;
            unset($product['out_of_stock_timestamp']);
            pg_pb_apply_stock_flag($product, $product_id);

            $flag = array('out_of_stock' => $product['out_of_stock']);

            if (isset($product['out_of_stock_timestamp'])) {
                $flag['out_of_stock_timestamp'] = $product['out_of_stock_timestamp'];
            }

            pg_pb_update_row('products', $flag, 'id', $product_id);
        }
    }

    // Stock locations: a product that stopped tracking has no rows, one that
    // started gets its default row from the total, before any change below.
    pg_stock_tracking_sync(array($product_id));

    // The quantities by location, once tracking is written: each change is
    // the difference to the figure the screen opened with, so the total moves
    // by what the operator changed and a sale meanwhile stays sold. A refused
    // change (a sale took the units) keeps the stored count, as above.
    if ($stock_by_location && ($product['inventory'] === '1')) {
        $stock_posted = pg_stock_posted_changes(
            pg_stock_locations(),
            $_POST['stock_location'],
            isset($_POST['stock_location_was']) ? $_POST['stock_location_was'] : array());
        $stock_applied = pg_stock_apply_changes($product_id, $stock_posted['changes'], 'panel');

        if ($stock_applied['total'] !== null) {
            $product['inventory_quantity'] = (string) $stock_applied['total'];
            pg_stock_refresh_out_of_stock($product_id);
        }

        if (!$stock_applied['ok']) {
            $stock_kept = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");
            $product['inventory_quantity'] = (string) $stock_kept;
        }

        // One box up and another down by as much or more: a transfer typed
        // as two figures, which the total below does not show.
        if ($stock_applied['raised'] && ((int) $stock_applied['total'] <= (int) $stock_applied['total_before']) && $stock_was && ((string) $stock_was['inventory'] === '1')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
            $product['inventory_quantity'] = (string) pg_stock_moved_between($product_id, $stock_applied['total_before']);
        }
    }

    // The shelf addresses the stock card drew (a bundle has none): a box
    // emptied removes its address. Checked by pg_pb_validate_product_post().
    if (isset($_POST['product_bin']) && pg_bins_ready() && !pg_bundle_ids_among(array((int) $product_id))) {
        pg_bins_write($product_id, pg_bins_posted(pg_pb_bin_location_ids(), $_POST['product_bin'])['bins']);
    }

    // The price history writes a row only when the stored price differs from
    // its newest one, so a save that left the price alone adds nothing.
    pg_price_history_record($product_id, 'panel');

    // The "Prices by market" card: only the markets it drew are written,
    // an empty field takes the market's fixed price off.
    // pg_pb_validate_product_post() refused a price that is not an amount.
    pg_market_prices_save_posted($product_id, $_POST);

    // "Price from the feed" on the Supplier feed card, drawn only for a
    // product a feed carries; written when the switch moved.
    if (isset($_POST['supplier_feed_follow_was']) && ((int) $_POST['supplier_feed_follow_was'] !== (empty($_POST['supplier_feed_follow_price']) ? 0 : 1))
        && pg_schema_has('supplier_feed_items')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_screen.php');
        pg_supplier_feed_follow_save($product_id, !empty($_POST['supplier_feed_follow_price']));
    }

    // The contents were checked by pg_pb_validate_product_post(). Switching
    // the bundle off empties them, so nothing refreshes the row any more.
    if ($bundle_posted) {
        $bundle_refused = pg_bundle_items_save($product_id, $product['bundle'] ? pg_pb_bundle_items_posted() : array());
        pg_bundle_refresh($product_id);
    }

    // The stock: inventory.changed, stock.low on the crossing, and the
    // stamp, which this save moved already. Only when the count moved or
    // tracking was switched on with one; the same count again says nothing.
    $stock_delta = pg_product_stock_delta(
        $stock_was && ((string) $stock_was['inventory'] === '1'),
        $stock_was ? $stock_was['inventory_quantity'] : 0,
        ($product['inventory'] === '1'),
        $product['inventory_quantity']);

    if ($stock_delta) {
        pg_product_stock_changed($product_id, $stock_delta[0], $stock_delta[1], 'panel');
    }

    // Pre-order switched off or stock put in: the files sold on it open now.
    pg_preorder_files_open($product_id);

    // The operator may have changed the price or the stock on this screen, and
    // there is no cheap way to know which - so it is queued either way. A
    // marketplace that is told the same numbers twice does nothing with the
    // second telling; one that is never told is wrong until somebody notices.
    if (function_exists('pg_marketplace_product_changed')) {
        pg_marketplace_product_changed($product_id);
    }

    pg_bundle_preorder_moved($product_id, $ships_from_was);

    // Only the groups added or taken off: a row the product stays in keeps
    // its sort order, featured mark and new date (pg_pb_group_links_change()).
    $group_links = pg_pb_group_links_change(
        pg_pb_product_group_ids($product_id),
        (isset($_POST['catalog_group_ids']) && is_array($_POST['catalog_group_ids'])) ? $_POST['catalog_group_ids'] : array());

    if ($group_links['remove']) {
        db(
            "DELETE FROM products_groups_xref
            WHERE product = '" . e($product_id) . "'
            AND product_group IN (" . implode(', ', array_map('intval', $group_links['remove'])) . ")");
    }

    foreach ($group_links['add'] as $group_id) {
        pg_pb_insert_row('products_groups_xref', array(
            'product'       => $product_id,
            'product_group' => (int) $group_id,
        ));
    }

    // The search pages' tag clouds follow the row and its groups.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
    pg_tag_cloud_follow_products($product_id);

    if ($shipping_on) {
        pg_pb_save_zones($product_id, (!empty($_POST['allowed_zones']) && is_array($_POST['allowed_zones'])) ? $_POST['allowed_zones'] : array());
    }

    pg_pb_save_submit_form_fields($product_id);

    // Attributes. The cards allow one option per attribute (see the note on
    // singleOptionPerAttribute), so what comes back is this product's own
    // description, not a matrix: unticking an attribute removes it, the last
    // one too (pg_pb_attributes_cleared()). An option deleted while the screen
    // was open is not written again. The ticks of an attribute a product can
    // have several of come with the post beside them.
    $variants = pg_pb_variants_existing_options(
        pg_pb_decode_variants(isset($_POST['variants_json']) ? $_POST['variants_json'] : ''),
        pg_pb_attributes());

    $several_note = pg_product_options_screen_write(
        $product_id,
        pg_pb_options_unmoved($variants ? $variants[0]['attributes'] : array(), $_POST) ? NULL
            : ($variants ? $variants[0]['attributes'] : (pg_pb_attributes_cleared($_POST) ? array() : NULL)),
        $_POST);

    // Only ever adds. pg_assign_product_barcode() leaves a product that already
    // has one alone, which is what stops a save from printing a second label
    // for the same box.
    pg_pb_apply_barcode($product_id, isset($_POST['pg_pb_barcode']) ? $_POST['pg_pb_barcode'] : '');

    // Announced once everything above is written, with the payload the API's
    // update and the Workspace send, so a webhook subscriber or a Workspace
    // event rule hears about a save on this screen too.
    pg_announce('product.updated', array('id' => (int) $product_id, 'name' => $product['name']));

    // stock_kept: the stored count a changed count was not written over;
    // several_note: what became of ticks that could not all be saved.
    // bundle_refused: why the contents stay as they were, in English for lang().
    return array('name' => $product['name'], 'stock_kept' => $stock_kept, 'several_note' => $several_note, 'bundle_refused' => $bundle_refused);
}


/* ------------------------------------------------------------------ *
 * Side effects of saving a product
 * ------------------------------------------------------------------ */

/**
 * The product codes (products.name) a post of the product screen writes,
 * read the way pg_pb_save_new_product() and edit_product.php read them: on
 * edit the one product's code; on create the typed code, or a single matrix
 * row's own code, or for a variant set one code per row (the typed code is
 * then only their prefix and is not written as a product's code). Empty
 * codes are left to the required checks.
 *
 * @param array $post
 * @param int   $product_id the product being edited, 0 on create
 * @return array
 */
function pg_pb_posted_product_names($post, $product_id = 0)
{
    $name = isset($post['name']) ? trim((string) $post['name']) : '';

    if (!$product_id) {

        $variants = pg_pb_decode_variants(isset($post['variants_json']) ? $post['variants_json'] : '');

        if (pg_pb_mode($variants) === 'group') {
            $names = array();

            foreach ($variants as $variant) {
                $names[] = $variant['name'];
            }

            return $names;
        }

        if ($variants && ($variants[0]['name'] !== '')) {
            $name = $variants[0]['name'];
        }
    }

    return ($name === '') ? array() : array($name);
}


/**
 * The barcodes a Create Product post types, read the way the save applies
 * them: the Barcode field for a single product, each row's own code for a
 * variant set. Blank codes are left out (they mean "generate one", or none).
 * The edit screen has its own barcode card, so an edit post types none here.
 *
 * @param array $post
 * @param int   $product_id the product being edited, 0 on create
 * @return array
 */
function pg_pb_posted_barcodes($post, $product_id = 0)
{
    if ($product_id) {
        return array();
    }

    $variants = pg_pb_decode_variants(isset($post['variants_json']) ? $post['variants_json'] : '');

    $barcodes = array();

    if (pg_pb_mode($variants) === 'group') {
        foreach ($variants as $variant) {
            $barcodes[] = isset($variant['barcode']) ? trim((string) $variant['barcode']) : '';
        }
    } else {
        $barcodes[] = isset($post['pg_pb_barcode']) ? trim((string) $post['pg_pb_barcode']) : '';
    }

    return array_values(array_filter($barcodes, function ($barcode) {
        return $barcode !== '';
    }));
}


/**
 * Why typed barcodes cannot be stored, as page HTML; '' when they can.
 *
 * pg_assign_product_barcode() refuses such a code by writing nothing, after
 * the product row exists, so the screen checks first and says why.
 *
 * A code that is another product's product code is refused too: a scan
 * resolves a barcode before a product code, so it would move the new product
 * instead of that one.
 *
 * @param array         $barcodes    from pg_pb_posted_barcodes()
 * @param string        $type        the barcode type they are stored as
 * @param callable|null $is_taken    barcode => bool; absent: product_barcodes
 * @param callable|null $code_holder barcode => the product whose code it is,
 *                                   or null; absent: pg_product_name_holder()
 * @return string
 */
function pg_pb_barcodes_problem($barcodes, $type, $is_taken = NULL, $code_holder = NULL)
{
    if ($code_holder === NULL) {
        $code_holder = function ($barcode) {
            return pg_product_name_holder($barcode, 0, false);
        };
    }

    if ($is_taken === NULL) {
        $is_taken = function ($barcode) {
            $result = db_q("SELECT id FROM product_barcodes WHERE barcode = ? LIMIT 1", array($barcode));

            return $result && (mysqli_num_rows($result) > 0);
        };
    }

    foreach ($barcodes as $barcode) {
        if (!pg_barcode_matches_format($barcode, $type)) {
            return h($barcode) . ': ' . lang(array('string' => 'The barcode does not match the site\'s barcode format ({var:1}).', 'vars' => array(h($type))));
        }
    }

    // Compared case aside, as the column compares them.
    $repeated = pg_product_names_repeated($barcodes);

    if ($repeated !== '') {
        return lang(array('string' => 'Two variants have the barcode {var:1}.', 'vars' => array(h($repeated))));
    }

    foreach ($barcodes as $barcode) {
        if ($is_taken($barcode)) {
            return h($barcode) . ': ' . lang('Another product already carries this barcode.');
        }

        $holder = $code_holder($barcode);

        if ($holder) {
            return pg_barcode_code_taken_text($barcode, $holder, true);
        }
    }

    return '';
}

/**
 * A variant set row's typed barcode that is another row's product code, case
 * aside, or '' when there is none: the rows are written as separate products,
 * so a scan of it would move the other variant. A single product may carry
 * its own code as its barcode.
 *
 * @param array $post
 * @param int   $product_id the product being edited, 0 on create
 * @return string
 */
function pg_pb_posted_barcode_on_other_row($post, $product_id = 0)
{
    if ($product_id) {
        return '';
    }

    $variants = pg_pb_decode_variants(isset($post['variants_json']) ? $post['variants_json'] : '');

    if (pg_pb_mode($variants) !== 'group') {
        return '';
    }

    $rows_of = array();

    foreach ($variants as $index => $variant) {
        $rows_of[mb_strtolower(trim((string) $variant['name']), 'UTF-8')][] = $index;
    }

    foreach ($variants as $index => $variant) {
        $barcode = isset($variant['barcode']) ? trim((string) $variant['barcode']) : '';
        $key = mb_strtolower($barcode, 'UTF-8');

        if (($barcode !== '') && isset($rows_of[$key]) && array_diff($rows_of[$key], array($index))) {
            return $barcode;
        }
    }

    return '';
}


/**
 * The checks add_product.php and edit_product.php run before they write
 * anything.
 *
 * Kept together so that neither screen can save while skipping one. Each stops
 * the request the way the legacy screen does, because there is nothing sensible
 * to write once one of them fails.
 */
function pg_pb_validate_product_post($user, $product_id = 0)
{
    // A contributor may only file a product under a contact group they can
    // reach. Without this they can hand their product to any group on the site
    // by editing the select, and the group owner starts receiving it.
    if ($user['role'] == 3) {

        $new_group = isset($_POST['contact_group_id']) ? $_POST['contact_group_id'] : '';
        $current   = $product_id
            ? db_value("SELECT contact_group_id FROM products WHERE id = '" . e((int) $product_id) . "'")
            : '';

        if (($new_group != $current) && $new_group && (validate_contact_group_access($user, $new_group) == FALSE)) {
            output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }
    }

    // Each address named by its own field, the same on both screens.
    $email_fields = array(
        'order_receipt_bcc_email_address' => 'The order receipt bcc e-mail address is invalid.',
        'email_bcc'                       => 'The BCC e-mail address is invalid.',
    );

    foreach ($email_fields as $field => $message) {
        $address = (isset($_POST[$field]) && is_scalar($_POST[$field])) ? trim((string) $_POST[$field]) : '';

        if (pg_email_one_spelling($address) !== $address) {
            $address = $_POST[$field] = pg_email_one_spelling($address);
        }

        if (($address !== '') && (validate_email_address($address) == FALSE)) {
            output_error(lang($message) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }

    // A unit price or an extra shipping cost the column cannot hold is
    // refused before anything is written, as the "was" price below.
    if (pg_pb_price_above_column_top(isset($_POST['price']) ? $_POST['price'] : '')) {
        output_error(pg_product_price_too_large_text(lang('Unit Price')) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    if (pg_pb_price_above_column_top(isset($_POST['extra_shipping_cost']) ? $_POST['extra_shipping_cost'] : '')) {
        output_error(pg_product_price_too_large_text(lang('Extra Shipping Cost')) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    // A "was" price the column cannot hold is refused before anything is
    // written: the session is not strict, and MySQL would store the top of
    // the column instead without a word.
    if (pg_compare_at_price_ready()
        && !empty($_POST['compare_at_price_enabled'])
        && (pg_pb_compare_at_price_from_input(isset($_POST['compare_at_price']) ? $_POST['compare_at_price'] : '') === false)) {
        output_error(pg_product_price_too_large_text(lang('Compare-at Price')) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    // So is a fraction in a currency without decimals, unless the product
    // has that very amount already.
    $stored_amounts = ($product_id && (pg_currency_decimals(pg_shop_currency_code()) === 0))
        ? (array) db_item("SELECT * FROM products WHERE id = '" . (int) $product_id . "'")
        : array();
    $typed_amounts = array('price' => lang('Unit Price'), 'extra_shipping_cost' => lang('Extra Shipping Cost'));

    if (pg_compare_at_price_ready() && !empty($_POST['compare_at_price_enabled'])) {
        $typed_amounts['compare_at_price'] = lang('Compare-at Price');
    }

    foreach ($typed_amounts as $field => $label) {
        $refusal = pg_money_fraction_refusal($label, pg_pb_price_to_cents(isset($_POST[$field]) ? $_POST[$field] : ''), pg_shop_currency_code(), $stored_amounts[$field] ?? null, $_POST[$field] ?? '');

        if ($refusal !== '') {
            output_error(h($refusal) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }

    // An HS code or a country of origin that cannot be stored is refused
    // before anything is written, rather than saved empty, which would fall
    // back to the shop default the operator did not choose.
    if (pg_product_customs_ready()) {

        $customs_problem = pg_product_customs_problem(
            isset($_POST['hs_code']) ? $_POST['hs_code'] : '',
            isset($_POST['origin_country']) ? $_POST['origin_country'] : '');

        if ($customs_problem !== '') {
            output_error(lang($customs_problem) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }

    // A product code is one product's, as the external API holds it: two
    // products of one code cannot be told apart by an import, a marketplace
    // or a barcode scan. Refused rather than renamed to "CODE[1]", which the
    // operator would only notice later. On edit only a changed code is
    // looked up, so a catalogue that already holds a duplicate still saves.
    $names = pg_pb_posted_product_names($_POST, $product_id);

    // products.name is varchar(100): a longer code would be cut on write, and
    // two codes sharing their first 100 characters would both pass the
    // uniqueness check below and be stored as the same code.
    foreach ($names as $name) {
        if (mb_strlen($name, 'UTF-8') > 100) {
            output_error(lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Product ID / SKU'), 100))) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }

    // A bundle's contents are checked before anything is written: a refused
    // component would otherwise leave the bundle switched on and empty. The
    // message names the refused component; "Go back" keeps what was typed.
    $problem = pg_pb_bundle_post_problem($product_id);

    if ($problem !== '') {
        output_error($problem . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    // A typed barcode the save would drop (wrong format, another product's,
    // or two rows of one code) is refused here: the product would otherwise
    // be created without it, and the automatic switch does not replace a
    // typed code.
    if (defined('BARCODE_ENABLED') && BARCODE_ENABLED) {

        $barcode_problem = pg_pb_barcodes_problem(
            pg_pb_posted_barcodes($_POST, $product_id),
            defined('BARCODE_DEFAULT_TYPE') ? BARCODE_DEFAULT_TYPE : 'CODE128');

        if ($barcode_problem !== '') {
            output_error($barcode_problem . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }

        $crossed = pg_pb_posted_barcode_on_other_row($_POST, $product_id);

        if ($crossed !== '') {
            output_error(lang(array('string' => 'The barcode {var:1} is the product code of another variant.', 'vars' => array(h($crossed)))) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }

    $repeated = pg_product_names_repeated($names);

    if ($repeated !== '') {
        output_error(lang(array('string' => 'Two variants have the product code {var:1}.', 'vars' => array(h($repeated)))) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    $stored = $product_id
        ? trim((string) db_value("SELECT name FROM products WHERE id = '" . e((int) $product_id) . "'"))
        : NULL;

    foreach ($names as $name) {

        if ($name === $stored) {
            continue;
        }

        $holder = pg_product_name_holder($name, $product_id);

        if ($holder) {
            output_error(pg_product_name_taken_text($name, $holder, true) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }

    // A pre-order needs a real date after today; refused rather than saved
    // off, so the operator is not left thinking the product is on pre-order.
    if (pg_product_preorder_ready()) {

        $preorder_problem = pg_preorder_problem(
            !empty($_POST['preorder']),
            isset($_POST['preorder_date']) ? $_POST['preorder_date'] : '',
            pg_preorder_today(),
            isset($_POST['preorder_limit']) ? $_POST['preorder_limit'] : '');

        if ($preorder_problem !== '') {
            output_error(lang($preorder_problem) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }

    // Count boxes, the label width, signs and the quantity range, before
    // anything is written.
    // A weight or size typed while the site's Units choice was being changed
    // is in no unit the save could tell.
    if (pg_measure_units_changed($_POST, pg_site_metric_units())) {
        output_error(lang('The site\'s units of measure were changed while this screen was open, so nothing was saved. Open the screen again and type the weight and sizes in the new units.')
            . ' <a href="' . ($product_id ? 'edit_product.php?id=' . (int) $product_id : 'add_product.php') . '">' . lang('Open again') . '</a> · <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    $number_problem = pg_pb_number_fields_problem($_POST, pg_pb_thousands_separator());

    if ($number_problem !== '') {
        output_error(h($number_problem) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    // A variant set member keeps a combination of its own, whether edited on
    // its own or filed into a set through the group box. A matrix on Create
    // Product makes a set of its own and is checked there.
    $variant_rows = pg_pb_decode_variants(isset($_POST['variants_json']) ? $_POST['variants_json'] : '');

    // The save of an existing product writes only options that still exist.
    if ($product_id) {
        $variant_rows = pg_pb_variants_existing_options($variant_rows, pg_pb_attributes());
    }

    $price_problem = pg_pb_variant_prices_problem($variant_rows, $stored_amounts['price'] ?? null);

    if ($price_problem !== '') {
        output_error(h($price_problem) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    if ($product_id || (pg_pb_mode($variant_rows) === 'single')) {
        // A content that is no amount, or an amount without its unit. A new
        // variant set hides the row, so nothing in it is looked at.
        $content_problem = pg_product_content_ready() ? pg_content_refusal($_POST) : '';

        if ($content_problem !== '') {
            output_error(h(lang('Content') . ': ' . $content_problem) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }

        $variant_problem = pg_pb_variant_set_problem(
            $product_id,
            $variant_rows,
            pg_pb_attributes_cleared($_POST),
            (isset($_POST['catalog_group_ids']) && is_array($_POST['catalog_group_ids'])) ? $_POST['catalog_group_ids'] : array());

        if ($variant_problem !== '') {
            output_error(h($variant_problem) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }

    // A shelf address past what the column holds is refused before anything
    // is written; the box's maxlength stops it in the browser already.
    if (isset($_POST['product_bin']) && !pg_bins_posted(pg_pb_bin_location_ids(), $_POST['product_bin'])['ok']) {
        output_error(h(lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array(lang('Shelf'), PG_BIN_MAX)))) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    // A quantity by location that is not a whole count of zero or more is
    // refused before anything is written, as the prices above.
    if (isset($_POST['stock_location']) && is_array($_POST['stock_location'])) {
        $stock_check = pg_stock_posted_changes(pg_stock_screen_locations(), $_POST['stock_location'], array());

        if (!$stock_check['ok']) {
            output_error(lang('Enter an inventory quantity.') . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }

    // A fixed price by market that is not an amount is refused before
    // anything is written, naming the market.
    if (pg_market_prices_ready()) {
        $market_prices_read = pg_market_prices_posted($_POST, pg_market_list());

        if ($market_prices_read['refused']) {
            output_error(lang(array('string' => 'The price for {var:1} is not an amount.', 'vars' => array(h(implode(', ', $market_prices_read['refused']))))) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }

        if ($market_prices_read['fractions']) {
            output_error(h(implode(' ', $market_prices_read['fractions'])) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
        }
    }
}


/**
 * Rewrite a product's submit-form field mappings from the posted rows.
 *
 * Ported from edit_product.php (:2165-2247) with its two guards intact:
 *
 *   A field is only stored if it really belongs to the selected custom form.
 *   The row ids come from the browser, and without the check an operator could
 *   point a product at one form and then set fields on another.
 *
 *   The same field is only stored once. The screen can produce two rows for it,
 *   and two values for one field is not a thing the order code can act on.
 *
 * $posted defaults to $_POST so the screens keep calling this with one
 * argument. Callers with no form behind them (the API) pass their own array.
 */
function pg_pb_save_submit_form_fields($product_id, $posted = NULL)
{
    if ($posted === NULL) {
        $posted = $_POST;
    }

    $product_id = (int) $product_id;
    $page_id    = isset($posted['submit_form_custom_form_page_id']) ? $posted['submit_form_custom_form_page_id'] : '';

    if (!$product_id) {
        return;
    }

    db("DELETE FROM product_submit_form_fields WHERE product_id = '" . e($product_id) . "'");

    if (!$page_id) {
        return;
    }

    foreach (array('create', 'update') as $action) {

        $added = array();
        $last  = isset($posted['last_submit_form_' . $action . '_field_number'])
            ? (int) $posted['last_submit_form_' . $action . '_field_number']
            : 0;

        for ($number = 1; $number <= $last; $number++) {

            $prefix   = 'submit_form_' . $action . '_field_' . $number . '_';
            $field_id = isset($posted[$prefix . 'form_field_id']) ? $posted[$prefix . 'form_field_id'] : '';

            if (!$field_id or in_array($field_id, $added)) {
                continue;
            }

            $belongs = db_value(
                "SELECT id FROM form_fields
                WHERE (id = '" . e($field_id) . "') AND (page_id = '" . e($page_id) . "')");

            if (!$belongs) {
                continue;
            }

            pg_pb_insert_row('product_submit_form_fields', array(
                'product_id'    => $product_id,
                'action'        => $action,
                'form_field_id' => $field_id,
                'value'         => isset($posted[$prefix . 'value']) ? trim($posted[$prefix . 'value']) : '',
            ));

            $added[] = $field_id;
        }
    }
}


/**
 * What an Edit Product save does with the stock count.
 *
 * Checkout lowers the count relatively (inventory_quantity - n), so writing
 * back the count the screen opened with puts units sold meanwhile back on
 * the shelf. The screen posts the count it opened with as
 * inventory_quantity_was:
 *
 *   'keep'     the count was not changed on the screen, or the typed count
 *              is the one stored: the stored count stays
 *   'write'    the count was changed and the stored count is still the one
 *              the screen opened with: write it (over that count only); a
 *              form posted without a numeric was value writes as before
 *   'conflict' the count was changed but the stored count moved meanwhile:
 *              the stored count stays and the operator is told
 *
 * An empty box counts as 0, the way the row stores it.
 *
 * @param  string     $posted the posted inventory_quantity
 * @param  mixed      $was    the posted inventory_quantity_was, NULL if absent
 * @param  string|int $stored the count stored now
 * @return string 'keep', 'write' or 'conflict'
 */
function pg_pb_stock_save_action($posted, $was, $stored)
{
    $was = ($was === NULL) ? '' : trim((string) $was);

    if (($was === '') || !is_numeric($was)) {
        return 'write';
    }

    $posted = (int) trim((string) $posted);
    $stored = (int) $stored;

    if (($posted === (int) $was) || ($posted === $stored)) {
        return 'keep';
    }

    return ($stored === (int) $was) ? 'write' : 'conflict';
}


/**
 * Recalculate the out-of-stock flag from the values about to be written.
 *
 * products.out_of_stock is derived, not typed in: orders set it
 * (submit_order.php:5920, add_order.php:299), the barcode screens and the
 * inventory API move it both ways. The product screen was the one place that
 * changed the numbers it is derived from and left the flag alone, so restocking
 * a product there did not take it out of the "out of stock" list, the dashboard
 * widget or the front-end message — it stayed flagged until somebody used bulk
 * edit or scanned it back in.
 *
 * Same rule the other writers use (edit_products.php:238,
 * includes/api/resources/inventory.php:204): not tracking stock means never out
 * of stock; tracking with nothing left means out of stock.
 *
 * The timestamp is only stamped on the way in. It is the "out of stock since"
 * column on the product list, so re-stamping it on every save of an already
 * flagged product would keep resetting the age of the problem.
 */
function pg_pb_apply_stock_flag(&$product, $product_id = 0)
{
    if (!array_key_exists('inventory', $product) and !array_key_exists('inventory_quantity', $product)) {
        return;
    }

    $tracking = !empty($product['inventory']);
    $quantity = isset($product['inventory_quantity']) ? trim((string) $product['inventory_quantity']) : '';
    // An empty quantity is stored as 0, so it is counted as 0 here too: a
    // product created tracked with the box left empty is out of stock from
    // its first row, not only after its first edit save.
    $empty    = ((int) $quantity <= 0);

    $product['out_of_stock'] = ($tracking && $empty) ? '1' : '0';

    if ($product['out_of_stock'] !== '1') {
        return;
    }

    $was_flagged = $product_id
        ? db_value("SELECT out_of_stock FROM products WHERE id = '" . e((int) $product_id) . "'")
        : '';

    if ($was_flagged != '1') {
        $product['out_of_stock_timestamp'] = time();
    }
}



/* ------------------------------------------------------------------ *
 * Quick edit on the product list
 * ------------------------------------------------------------------ */

/**
 * The product list's columns that change in place (pg_list_edit_table()):
 * the ones an operator changes most often without needing the rest of the
 * product screen. The short description is the column's own length.
 *
 * @return array field => definition
 */
function pg_pb_quick_edit_columns($choices = null)
{
    $columns = array(
        'short_description'  => array('type' => 'text', 'label' => lang('Product Name'), 'max' => 100),
        'enabled'            => array('type' => 'select', 'label' => lang('Enabled'), 'options' => array('1' => lang('Enabled'), '0' => lang('Disabled'))),
        'price'              => array('type' => 'money', 'label' => pg_typed_price_label(lang('Price'), lang('Price (with tax)'))),
    );

    // The "was" price may be emptied, which takes it off. Offered where the
    // column exists; whether the list draws its column is the list's call
    // (pg_pb_list_shows_compare_at_price()).
    if (pg_compare_at_price_ready()) {
        $columns['compare_at_price'] = array('type' => 'money', 'label' => lang('Compare-at Price'), 'empty' => true);
    }

    $columns['inventory_quantity'] = array('type' => 'integer', 'label' => lang('Inventory Quantity'), 'min' => 0, 'max' => 9999999);

    // Every other value of the list the product screen changes; the pages,
    // folders and contact groups only with the choices of the user.
    foreach (pg_pb_quick_edit_fields($choices) as $field => $more) {
        $columns[$field] = $more['edit'];
    }

    return $columns;
}

/**
 * The product list's columns whose quick edit is a choice from the site
 * (pg_pb_quick_edit_choice_fields()).
 *
 * @return array
 */
function pg_pb_quick_edit_choice_codes()
{
    return array('set_start_page', 'grant_private_access', 'email_page', 'contact_group', 'allowed_zones', 'disallowed_zones');
}

/**
 * What the product screen's pickers offer the user, read once per request:
 * the pages (select_page()), the folders with private access
 * (select_folder()) and the contact groups (select_contact_group(), a
 * role-3 user's own only), and the shipping zones while the store ships
 * (the screen's Allowed Zones picker, pg_pb_zones()). The pickers read the
 * global $user, which a quick edit request has not set yet.
 *
 * @param array $user the signed-in user
 * @return array 'pages', 'folders', 'groups', 'zones': id => label
 */
function pg_pb_quick_edit_choices($user)
{
    static $read = array();

    $key = (int) ($user['id'] ?? 0) . ':' . (int) ($user['role'] ?? 99);

    if (isset($read[$key])) {
        return $read[$key];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');

    $had_user = array_key_exists('user', $GLOBALS);
    $global_user = $had_user ? $GLOBALS['user'] : null;
    $GLOBALS['user'] = $user;

    $pages = array();

    foreach (pg_select_page_options('') as $option) {
        $pages[(string) (int) $option['id']] = (string) $option['label'];
    }

    $read[$key] = array(
        'pages' => $pages,
        'folders' => pg_page_quick_option_pairs(select_folder(0, 0, 0, 0, array(), array(), 'private')),
        'groups' => pg_page_quick_option_pairs(select_contact_group('', $user)),
        'zones' => array(),
    );

    if (!defined('ECOMMERCE_SHIPPING') || ECOMMERCE_SHIPPING) {
        foreach (pg_pb_zones() as $zone) {
            $read[$key]['zones'][(string) (int) $zone['id']] = (string) $zone['name'];
        }
    }

    if ($had_user) {
        $GLOBALS['user'] = $global_user;
    } else {
        unset($GLOBALS['user']);
    }

    return $read[$key];
}

/**
 * The product list's cells chosen from the site, as the product screen's
 * pickers offer them (pg_pb_quick_edit_choices()), each with a first choice
 * for none: the customer's start page and the private folder (only on a
 * product that grants private access, where the screen shows them), the
 * e-mail page and the contact group; and, where there are zones, the
 * allowed and the disallowed zones as several choices, two sides of the
 * one list the screen's Allowed Zones picker writes (pg_pb_save_zones()).
 * Pure.
 *
 * @param array $choices pg_pb_quick_edit_choices()
 * @return array field => array('column', 'kind', 'edit'[, 'row', 'private', 'allowed'])
 */
function pg_pb_quick_edit_choice_fields($choices)
{
    $none = array('0' => '[' . lang('None') . ']');

    $choice = function ($column, $label, $options, $extra = array()) use ($none) {
        $pairs = $none;

        foreach ((array) $options as $value => $text) {
            if ((int) $value > 0) {
                $pairs[(string) (int) $value] = (string) $text;
            }
        }

        return $extra + array('column' => $column, 'kind' => 'choice', 'edit' => array('type' => 'select', 'label' => $label, 'options' => $pairs));
    };

    $fields = array(
        'set_start_page' => $choice('send_to_page', lang('Set Start Page'), $choices['pages'] ?? array(), array('private' => true)),
        'grant_private_access' => $choice('private_folder', lang('Grant Private Access'), $choices['folders'] ?? array(), array('private' => true, 'row' => 'private_folder_id')),
        'email_page' => $choice('email_page', lang('E-mail Page'), $choices['pages'] ?? array(), array('row' => 'email_page_id')),
        'contact_group' => $choice('contact_group_id', lang('Contact Group'), $choices['groups'] ?? array()),
    );

    // The zones are not a products column: the row carries the allowed ones
    // as allowed_zone_ids (pg_product_list_row(), pg_pb_quick_update()).
    $zones = array();

    foreach ((array) ($choices['zones'] ?? array()) as $value => $text) {
        if ((int) $value > 0) {
            $zones[(string) (int) $value] = (string) $text;
        }
    }

    if ($zones) {
        foreach (array('allowed_zones' => lang('Allowed Zones'), 'disallowed_zones' => lang('Disallowed Zones')) as $field => $label) {
            $fields[$field] = array('column' => 'allowed_zone_ids', 'columns' => array(), 'kind' => 'zones', 'allowed' => ($field === 'allowed_zones'),
                'edit' => array('type' => 'multiselect', 'label' => $label, 'options' => $zones));
        }
    }

    return $fields;
}

/**
 * One side of a product's zones as a zone field's value: the allowed ones,
 * or the rest, among the choices and in their order, comma-separated. Pure.
 *
 * @param string|array $allowed the allowed zone ids (a list, or comma-separated)
 * @param array        $options zone id => name
 * @param bool         $side    true for the allowed side
 * @return string
 */
function pg_pb_quick_zone_value($allowed, $options, $side = true)
{
    $allowed = array_flip(array_map('strval', array_map('intval', is_array($allowed) ? $allowed : explode(',', (string) $allowed))));
    $value = array();

    foreach (array_keys((array) $options) as $id) {
        if (isset($allowed[(string) $id]) === $side) {
            $value[] = (string) $id;
        }
    }

    return implode(',', $value);
}

/**
 * Every quick edit field beside the five of pg_pb_quick_edit_columns():
 * pg_pb_quick_edit_more_fields(), and with the user's choices the ones
 * picked from the site.
 *
 * @param array|null $choices pg_pb_quick_edit_choices()
 * @return array field => definition
 */
function pg_pb_quick_edit_fields($choices = null)
{
    return pg_pb_quick_edit_more_fields() + (is_array($choices) ? pg_pb_quick_edit_choice_fields($choices) : array());
}

/**
 * Whether a product's cell opens as a field: a picked value only while the
 * stored one is among the choices (or none), so the select can show it, and
 * the private access pair only on a product that grants it, as the product
 * screen shows them only under that switch. Pure.
 *
 * @param string $field
 * @param array  $product
 * @param array  $fields pg_pb_quick_edit_fields()
 * @return bool
 */
function pg_pb_quick_cell_editable($field, $product, $fields)
{
    if (!isset($fields[$field])) {
        return false;
    }

    $more = $fields[$field];

    // The zones only on a row read with them.
    if ($more['kind'] === 'zones') {
        return array_key_exists('allowed_zone_ids', $product);
    }

    if ($more['kind'] !== 'choice') {
        return true;
    }

    if (!empty($more['private']) && ((string) ($product['grant_private_access'] ?? '') !== '1')) {
        return false;
    }

    return isset($more['edit']['options'][pg_pb_quick_edit_value($field, $product, $fields)]);
}

/**
 * Length, width and height typed into the one Dim cell, "12 x 3 x 4.5"
 * (x, × or *, either decimal separator), checked the way the product screen
 * checks its three boxes (pg_pb_number_fields_problem()), in the site's
 * units (centimetres on a metric site), stored in inches. An empty cell
 * takes the three off. A size that still says what the cell opened with
 * keeps the stored figure (pg_measure_unchanged()), so changing one of the
 * three does not move the other two.
 *
 * @param string      $value
 * @param bool|null   $metric   Typed in centimetres; null reads the site's
 *                              Units choice
 * @param array       $current  The stored row
 * @param string|null $was      The value the cell opened with
 * @return array array('ok' => bool, 'change' => length, width, height, 'message')
 */
function pg_pb_quick_dimensions_change($value, $metric = null, $current = array(), $was = null)
{
    if ($metric === null) {
        $metric = pg_site_metric_units();
    }

    $value = trim((string) $value);
    $parts = ($value === '') ? array('0', '0', '0') : preg_split('/\s*[x×*]\s*/iu', $value);

    if (count($parts) !== 3) {
        return array('ok' => false, 'change' => array(), 'message' => lang(array('string' => '{var:1} takes length, width and height, such as {var:2}.', 'vars' => array(lang('Dim'), '12 x 3 x 4'))));
    }

    $sizes = array_combine(array('length', 'width', 'height'), $parts);
    $problem = pg_pb_number_fields_problem($sizes, ',', (bool) $metric);

    if ($problem !== '') {
        return array('ok' => false, 'change' => array(), 'message' => $problem);
    }

    // What each of the three opened with; none for an emptied cell, which
    // takes even a size too small to show off.
    $opened = array();

    if (($value !== '') && is_string($was)) {
        $opened = preg_split('/\s*[x×*]\s*/iu', trim($was));
        $opened = (is_array($opened) && (count($opened) === 3)) ? array_combine(array('length', 'width', 'height'), $opened) : array();
    }

    $change = array();

    foreach ($sizes as $column => $size) {
        if (isset($opened[$column], $current[$column]) && pg_measure_unchanged($size, $opened[$column])) {
            $change[$column] = number_format((float) $current[$column], 4, '.', '');
            continue;
        }

        $change[$column] = number_format(round(pg_pb_measure_from_input($size, $column, (bool) $metric), 4), 4, '.', '');
    }

    return array('ok' => true, 'change' => $change, 'message' => '');
}

/**
 * The product list's other cells that change in place: every column the
 * product screen sets with one box, switch or choice, field => 'column'
 * (the products column), 'kind' (how it is read and written: name, text,
 * email, whole, money, decimal, select, switch), 'edit' (the definition
 * pg_list_edit_parse() reads it with) and, where they differ from the
 * field, 'code' (the list's column) and 'row' (the list read's key). A
 * block the product screen does not draw is not offered either: the
 * shipping figures while the store does not ship, Start where the gateway
 * takes no start day. The pages, folder and contact group chosen from the
 * site, and the zones, need the user's choices
 * (pg_pb_quick_edit_choice_fields()). Left on the product screen: the order
 * receipt message (rich text).
 *
 * @return array field => array('column', 'kind', 'edit'[, 'code', 'row', 'columns'])
 */
function pg_pb_quick_edit_more_fields()
{
    static $fields = null;

    if ($fields !== null) {
        return $fields;
    }

    $yes_no = array('1' => lang('Yes'), '0' => lang('No'));

    $field = function ($column, $kind, $edit) {
        return array('column' => $column, 'kind' => $kind, 'edit' => $edit);
    };

    $switch = function ($column, $label) use ($field, $yes_no) {
        return $field($column, 'switch', array('type' => 'select', 'label' => $label, 'options' => $yes_no));
    };

    // The product screen's count boxes take seven digits.
    $whole = function ($column, $label) use ($field) {
        return $field($column, 'whole', array('type' => 'integer', 'label' => $label, 'min' => 0, 'max' => 9999999));
    };

    $text = function ($column, $label, $max, $kind = 'text') use ($field) {
        return $field($column, $kind, array('type' => 'text', 'label' => $label, 'max' => $max));
    };

    $periods = array();

    foreach (get_payment_period_options() as $label => $value) {
        $periods[$value] = $label;
    }

    $fields = array(
        'name' => array('code' => 'id') + $field('name', 'name', array('type' => 'text', 'label' => lang('Product ID / SKU'), 'max' => 100, 'required' => true)),
        'taxable' => $switch('taxable', lang('Taxable')),
        'product_form' => $text('form_name', lang('Product Form'), 100),
        'selection_type' => $field('selection_type', 'select', array('type' => 'select', 'label' => lang('Selection Type'), 'options' => array(
            'checkbox' => lang('Checkbox'),
            'quantity' => lang('Quantity'),
            'donation' => lang('Donation'),
            'autoselect' => lang('Auto-Select'),
        ))),
        'default_quantity' => $whole('default_quantity', lang('Default Quantity')),
    );

    foreach (pg_pb_custom_product_field_labels() as $number => $label) {
        if ($label !== '') {
            $fields['custom_field_' . $number] = $text('custom_field_' . $number, $label, 255);
        }
    }

    if (!defined('ECOMMERCE_SHIPPING') || ECOMMERCE_SHIPPING) {
        $fields += array(
            'shippable' => $switch('shippable', lang('Shippable')),
            'weight' => $field('weight', 'decimal', array('type' => 'decimal', 'label' => lang('Weight'))),
            'pwp' => $whole('primary_weight_points', lang('PWP')),
            'swp' => $whole('secondary_weight_points', lang('SWP')),
            // Length, width and height in one cell (pg_pb_quick_dimensions_change()).
            'dim' => array('columns' => array('length', 'width', 'height')) + $field('length', 'dimensions', array('type' => 'text', 'label' => lang('Dim'), 'max' => 80)),
            'cont_req' => $switch('container_required', lang('Cont Req')),
            'prep' => $whole('preparation_time', lang('Prep')),
            'free_ship' => $switch('free_shipping', lang('Free Ship')),
            'extra_ship' => $field('extra_shipping_cost', 'money', array('type' => 'money', 'label' => lang('Extra Ship'))),
        );
    }

    $fields['recurring_payment'] = $switch('recurring', lang('Recurring Payment'));

    if (!defined('ECOMMERCE_PAYMENT_GATEWAY') || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')) {
        $fields['start'] = array('row' => 'recurring_start') + $whole('start', lang('Start'));
    }

    $fields += array(
        'number_of_payments' => $whole('number_of_payments', lang('Number of Payments')),
        'payment_period' => $field('payment_period', 'select', array('type' => 'select', 'label' => lang('Payment Period'), 'options' => $periods)),
        'allow_to_schedule' => $switch('recurring_schedule_editable_by_customer', lang('Allow to Schedule')),
        'membership_renewal' => $whole('membership_renewal', lang('Membership Renewal')),
        'order_receipt_bcc' => array('invalid' => 'The order receipt bcc e-mail address is invalid.') + $text('order_receipt_bcc_email_address', lang('Order Receipt BCC'), 100, 'email'),
        'email_page_bcc' => array('invalid' => 'The BCC e-mail address is invalid.') + $text('email_bcc', lang('E-mail Page BCC'), 100, 'email'),
    );

    return $fields;
}

/**
 * The quick edit field of a product list column: its own code, or the
 * field whose 'code' names it (the ID column changes the product code).
 *
 * @param string $code
 * @return string
 */
function pg_pb_quick_edit_field_of($code)
{
    foreach (pg_pb_quick_edit_more_fields() as $field => $more) {
        if (isset($more['code']) && ($more['code'] === $code)) {
            return $field;
        }
    }

    return (string) $code;
}

/**
 * The change one of pg_pb_quick_edit_more_fields() asks for, checked the way
 * the product screen checks the same box, or why it cannot be made: an
 * e-mail address that is not one, a default quantity outside the product's
 * minimum and maximum, an amount or a weight the column cannot hold. Whether
 * a product code is another product's is the caller's (it reads the
 * catalogue).
 *
 * @param string $field
 * @param mixed  $value   as pg_list_edit_parse() read it
 * @param array  $current the stored row (minimum_quantity and
 *                        maximum_quantity for the default quantity)
 * @param array|null $fields pg_pb_quick_edit_fields(), the ones without
 *                        choices when null
 * @param bool|null  $metric the weight and sizes typed in kilograms and
 *                        centimetres; null reads the site's Units choice
 * @param string|null $was the value the cell opened with: a weight or size
 *                        that still says it keeps the stored figure
 * @return array array('ok' => bool, 'change' => column => value, 'message' => the refusal)
 */
function pg_pb_quick_more_change($field, $value, $current, $fields = null, $metric = null, $was = null)
{
    if ($metric === null) {
        $metric = pg_site_metric_units();
    }

    $fields = is_array($fields) ? $fields : pg_pb_quick_edit_more_fields();

    $fail = function ($message) {
        return array('ok' => false, 'change' => array(), 'message' => $message);
    };

    if (!isset($fields[$field])) {
        return $fail(lang('This column cannot be changed here.'));
    }

    $more = $fields[$field];
    $label = $more['edit']['label'];

    // Several zones picked on one side; the allowed list is what is stored.
    if ($more['kind'] === 'zones') {
        $options = $more['edit']['options'];
        $chosen = pg_pb_quick_zone_value(is_array($value) ? $value : (string) $value, $options, true);

        return array('ok' => true, 'change' => array('allowed_zone_ids' => empty($more['allowed'])
            ? pg_pb_quick_zone_value($chosen, $options, false)
            : $chosen), 'message' => '');
    }

    $value = is_scalar($value) ? (string) $value : '';

    switch ($more['kind']) {
        case 'switch':
            $value = ($value === '1') ? '1' : '0';
            break;

        case 'whole':
            if ($field === 'default_quantity') {
                $problem = pg_pb_number_fields_problem(array(
                    'default_quantity' => $value,
                    'minimum_quantity' => (string) (int) ($current['minimum_quantity'] ?? 0),
                    'maximum_quantity' => (string) (int) ($current['maximum_quantity'] ?? 0),
                ));

                if ($problem !== '') {
                    return $fail($problem);
                }
            }

            $value = (int) $value;
            break;

        case 'money':
            if (pg_pb_price_above_column_top($value)) {
                return $fail(pg_product_price_too_large_text($label));
            }

            $typed = $value;
            $value = pg_pb_price_to_cents($typed);
            $refusal = pg_money_fraction_refusal($label, $value, pg_shop_currency_code(), $current[$more['column']] ?? null, $typed);

            if ($refusal !== '') {
                return $fail($refusal);
            }

            break;

        case 'decimal':
            // decimal(12,4): eight digits before the point. The weight is
            // typed in the site's units and stored in pounds.
            if (($more['column'] === 'weight') && isset($current['weight']) && ((string) $was !== '') && pg_measure_unchanged($value, $was)) {
                $value = number_format((float) $current['weight'], 4, '.', '');
                break;
            }

            $number = ($more['column'] === 'weight')
                ? pg_pb_measure_from_input($value, 'weight', (bool) $metric)
                : round(pg_pb_decimal_from_input($value), 4);

            if ($number >= 100000000) {
                return $fail(lang(array('string' => '{var:1} is too large.', 'vars' => array($label))));
            }

            $value = number_format($number, 4, '.', '');
            break;

        case 'email':
            $value = pg_email_one_spelling($value);

            if (($value !== '') && (validate_email_address($value) == false)) {
                return $fail(lang($more['invalid']));
            }

            break;

        case 'choice':
            // One of the choices pg_list_edit_parse() let through; none is 0.
            $value = (int) $value;
            break;

        case 'dimensions':
            return pg_pb_quick_dimensions_change($value, (bool) $metric, $current, $was);
    }

    return array('ok' => true, 'change' => array($more['column'] => $value), 'message' => '');
}

/**
 * A product of the list with one of pg_pb_quick_edit_more_fields()'s cells
 * as the stored value says it, for the log line: Yes or No, an amount, a
 * choice's label.
 *
 * @param string $field
 * @param array  $product
 * @return string
 */
function pg_pb_quick_more_shown($field, $product, $fields = null)
{
    $fields = is_array($fields) ? $fields : pg_pb_quick_edit_more_fields();
    $more = $fields[$field];
    $value = pg_pb_quick_edit_value($field, $product, $fields);

    if ($more['kind'] === 'zones') {
        $names = array();

        foreach (($value === '') ? array() : explode(',', $value) as $id) {
            $names[] = (string) $more['edit']['options'][$id];
        }

        return implode(', ', $names);
    }

    if (isset($more['edit']['options'][$value])) {
        return (string) $more['edit']['options'][$value];
    }

    return $value;
}

/**
 * A price typed into the product list's Price cell in minor units, read as
 * the product screen reads its price box (pg_pb_price_to_cents()), or false
 * when products.price (a signed INT) cannot hold it. The bound is checked on
 * the figure before the integer cast: cast first, a figure above PHP's
 * integer range wraps, so 184467440737095516,16 was stored as a price of 0
 * and a figure near 2^63 as a negative one. Pure.
 *
 * @param string $value as pg_list_edit_parse() read it
 * @return int|false
 */
function pg_pb_quick_price_cents($value)
{
    if (pg_pb_price_above_column_top($value)) {
        return false;
    }

    return pg_pb_price_to_cents($value);
}

/**
 * Why a stock cell of the product list was not saved: the count moved
 * (a sale, another screen) after the list was drawn.
 *
 * @param int|string $stored the count stored now
 * @return string
 */
function pg_pb_quick_stock_changed_text($stored)
{
    return lang(array('string' => 'The stock of this product changed after the list was drawn: it is now {var:1}. The count you typed was not saved.', 'vars' => array(pg_format_number((int) $stored, 0))));
}

/**
 * The refusal of a stock cell whose count moved, with the count stored now
 * under 'stored': the list takes it as the cell's opening value, so the next
 * count typed is judged against that stock, as Edit Product draws its screen
 * again with the stored count after the same refusal. Pure.
 *
 * @param int|string|null $stored the count stored now
 * @return array
 */
function pg_pb_quick_stock_changed_answer($stored)
{
    return array(
        'ok' => false,
        'code' => 'changed',
        'message' => pg_pb_quick_stock_changed_text($stored),
        'stored' => (string) (int) $stored,
    );
}

/**
 * Whether the product list draws the compare-at price column: only once a
 * product of the catalogue has one. Most shops never set one (in Turkey a
 * crossed-out price has to be the lowest of the last 30 days, which the
 * price history gives rather than the merchant), and an empty column on
 * every row of the main list would be the price of a feature they do not
 * use. The first one is set on the product screen, an import or the API.
 *
 * @return bool
 */
function pg_pb_list_shows_compare_at_price()
{
    static $shows = null;

    if ($shows === null) {
        $shows = pg_compare_at_price_ready()
            && ((string) db_value(
                "SELECT products.id
                FROM products
                WHERE (products.compare_at_price IS NOT NULL)" . pg_catalog_bin_live_sql('products') . "
                LIMIT 1") !== '');
    }

    return $shows;
}

/**
 * The colour of a tracked product's stock cell on the products list: rose
 * when out, amber when low, green otherwise. Low is the product's own
 * minimum, else the shop's threshold, so the cell is amber where "Running
 * low" lists the product (pg_product_low_stock_where()); without a line,
 * under ten. Pure.
 *
 * @param int $quantity  stock left
 * @param int $threshold pg_product_stock_low_line(), 0 for none
 * @return string fg-danger, fg-warning or fg-success
 */
function pg_pb_stock_cell_tone($quantity, $threshold)
{
    $quantity = (int) $quantity;
    $threshold = (int) $threshold;

    if ($quantity <= 0) {
        return 'fg-danger';
    }

    return ($threshold > 0 ? ($quantity <= $threshold) : ($quantity < 10)) ? 'fg-warning' : 'fg-success';
}

/**
 * The product list's cells a quick edit changes, drawn the one way the list
 * and the answer to an edit both use. Each is array('html' => content,
 * 'class' => the cell's classes) and, for the stock, a 'title'. The name and
 * the short description take their colour from the enabled flag.
 *
 * @param array $product a products row with at least short_description,
 *                       enabled, price, inventory and inventory_quantity, and
 *                       compare_at_price where the list draws that column;
 *                       min_quantity, the product's own minimum, and
 *                       set_minimum, what the sets that hold it need
 * @return array cell => array('html', 'class'[, 'title'])
 */
function pg_pb_list_cells($product)
{
    $state = ((string) $product['enabled'] === '1') ? 'fg-success' : 'fg-danger';
    $quantity = (int) $product['inventory_quantity'];

    if ((string) $product['inventory'] !== '1') {
        $stock = array(
            'html'  => '-',
            'class' => 'align-middle fg-success',
            'title' => lang('Inventory tracking is not active for this product/service'),
        );
    } else {
        $stock = array(
            'html'  => (string) $quantity,
            'class' => 'align-middle ' . pg_pb_stock_cell_tone($quantity, pg_product_stock_low_line($product['min_quantity'] ?? 0, pg_product_stock_threshold(), true, $product['set_minimum'] ?? 0)),
            'title' => '',
        );
    }

    // The "was" price, an empty cell when the product has none (or the row was
    // read without the column).
    $compare_at = pg_compare_at_price_value(isset($product['compare_at_price']) ? $product['compare_at_price'] : null);

    return array(
        'name'               => array('class' => 'align-middle chart_label ' . $state),
        'short_description'  => array('html' => h((string) $product['short_description']), 'class' => 'align-middle ' . $state),
        'enabled'            => array('html' => ((string) $product['enabled'] === '1') ? '<span class="material-icons" role="img" aria-label="' . h(lang('Yes')) . '">task_alt</span>' : '', 'class' => 'align-middle text-center'),
        'price'              => array('html' => prepare_amount(((int) $product['price']) / 100), 'class' => 'align-middle text-end'),
        'compare_at_price'   => array('html' => is_int($compare_at) ? prepare_amount($compare_at / 100) : '', 'class' => 'align-middle text-end fg-secondary'),
        'inventory_quantity' => $stock,
    );
}

/**
 * What a product list cell's input opens with: the stored value, the price
 * in the site's decimal style without grouping, which pg_pb_price_to_cents()
 * reads back either way.
 *
 * @param string     $field
 * @param array      $product
 * @param array|null $fields pg_pb_quick_edit_fields(), the ones without
 *                           choices when null
 * @param bool|null  $metric the weight and sizes in kilograms and
 *                           centimetres; null reads the site's Units choice
 * @return string
 */
function pg_pb_quick_edit_value($field, $product, $fields = null, $metric = null)
{
    if ($field === 'price') {
        return pg_money_box((int) $product['price'], pg_shop_currency_code());
    }

    $more = is_array($fields) ? $fields : pg_pb_quick_edit_more_fields();

    if (isset($more[$field])) {
        // The list's read names the start day recurring_start.
        $key = (isset($more[$field]['row']) && array_key_exists($more[$field]['row'], $product)) ? $more[$field]['row'] : $more[$field]['column'];
        $raw = isset($product[$key]) ? (string) $product[$key] : '';

        switch ($more[$field]['kind']) {
            case 'switch':
                return ($raw === '1') ? '1' : '0';
            case 'money':
                return pg_money_box((int) $raw, pg_shop_currency_code());
            case 'decimal':
                // 1.5000 shows as 1.5, in the site's decimal style; the
                // weight in the site's units.
                $separators = function_exists('pg_number_separators') ? pg_number_separators() : array('decimal' => '.');
                $shown = rtrim(rtrim(number_format((float) $raw, 4, '.', ''), '0'), '.');

                if ($more[$field]['column'] === 'weight') {
                    $shown = pg_pb_measure_for_screen($shown, 'weight', ($metric === null) ? pg_site_metric_units() : (bool) $metric);
                }

                return str_replace('.', (string) ($separators['decimal'] ?? '.'), $shown);
            case 'whole':
            case 'choice':
                return (string) (int) $raw;
            case 'zones':
                return pg_pb_quick_zone_value($raw, $more[$field]['edit']['options'], !empty($more[$field]['allowed']));
            case 'dimensions':
                // 12 x 3 x 4.5 in the site's decimal style; empty for none.
                $sizes = array();

                foreach ($more[$field]['columns'] as $column) {
                    $sizes[$column] = isset($product[$column]) ? (float) $product[$column] : 0.0;
                }

                if (max($sizes) <= 0) {
                    return '';
                }

                $separators = function_exists('pg_number_separators') ? pg_number_separators() : array('decimal' => '.');
                $metric = ($metric === null) ? pg_site_metric_units() : (bool) $metric;

                // In centimetres on a metric site.
                foreach ($sizes as $column => $size) {
                    $shown = rtrim(rtrim(number_format($size, 4, '.', ''), '0'), '.');
                    $sizes[$column] = str_replace('.', (string) ($separators['decimal'] ?? '.'), pg_pb_measure_for_screen($shown, $column, $metric));
                }

                return implode(' x ', $sizes);
        }

        return $raw;
    }

    // Empty for none, which is also what clears it.
    if ($field === 'compare_at_price') {
        $compare_at = pg_compare_at_price_value(isset($product['compare_at_price']) ? $product['compare_at_price'] : null);

        return is_int($compare_at) ? pg_money_box($compare_at, pg_shop_currency_code()) : '';
    }

    return (string) $product[$field];
}

/**
 * Write one quick edit from the product list with what the product screen's
 * save does for the same column: the price read by pg_pb_price_to_cents(),
 * the out-of-stock flag recalculated by pg_pb_apply_stock_flag(), the tag
 * cloud kept in step with the enabled flag, the marketplaces told about a
 * price, stock or availability change, the SEO analysis marked stale when a
 * column it reads changed, and the last change stamped with who made it.
 *
 * The stock only changes on a product that tracks it. The list does not
 * offer it on one that does not: starting to track stock decides what the
 * shop does at zero, and that belongs on the product screen.
 *
 * @param int    $product_id
 * @param string $field a key of pg_pb_quick_edit_columns()
 * @param mixed  $value as pg_list_edit_parse() read it
 * @param array|null  $user the signed-in user; null reads it
 * @param string|null $was  the value the cell opened with (pg_list_edit_was())
 * @param mixed $filter the list's view; null for the view opened last
 * @return array the answer for pg_list_edit_reply()
 */
function pg_pb_quick_update($product_id, $field, $value, $user = null, $was = null, $filter = null)
{
    $product_id = (int) $product_id;

    // A value picked from the site is checked against the user's choices.
    $choices = in_array((string) $field, pg_pb_quick_edit_choice_codes(), true)
        ? pg_pb_quick_edit_choices(is_array($user) ? $user : validate_user())
        : null;
    $columns = pg_pb_quick_edit_columns($choices);
    $more = pg_pb_quick_edit_fields($choices);
    $more_columns = array('grant_private_access' => 'grant_private_access');

    foreach ($more as $more_field) {
        foreach (isset($more_field['columns']) ? $more_field['columns'] : array($more_field['column']) as $more_column) {
            $more_columns[$more_column] = $more_column;
        }
    }

    unset($more_columns['name']);

    // A product in the Recycle Bin is not on the list this is called from; a
    // row left on a page opened before it went there is refused like a
    // missing one, or switching it on would put it back on sale from the bin.
    $current = db_item(
        "SELECT id, name, short_description, enabled, price, inventory, inventory_quantity, " . pg_product_stock_minimum_sql() . " AS min_quantity, " . pg_product_stock_set_minimum_sql() . " AS set_minimum, keywords,
            minimum_quantity, maximum_quantity, products." . implode(', products.', $more_columns)
        . (isset($columns['compare_at_price']) ? ', compare_at_price' : '')
        . (pg_bundles_ready() ? ', bundle, bundle_pricing' : '') . "
        FROM products
        WHERE (id = '" . $product_id . "')" . pg_catalog_bin_live_sql('products'));

    if (!$current) {
        return array('ok' => false, 'code' => 'not_found', 'message' => lang('Product not found.'));
    }

    $zones = isset($more[$field]) && ($more[$field]['kind'] === 'zones');

    // The zones live beside the product (products_zones_xref), in the
    // choices' order so the same list again reads as unchanged.
    if ($zones) {
        $current['allowed_zone_ids'] = pg_pb_quick_zone_value(
            db_values("SELECT zone_id FROM products_zones_xref WHERE product_id = '" . $product_id . "'"),
            $more[$field]['edit']['options']);
    }

    $change = array();

    switch ($field) {
        case 'short_description':
            $change['short_description'] = (string) $value;
            break;

        case 'enabled':
            $change['enabled'] = ((string) $value === '1') ? '1' : '0';
            break;

        case 'price':
            // A bundle priced as the sum of its products follows them: a
            // typed price would only last until the next refresh.
            if (pg_bundle_price_is_summed($current)) {
                return array('ok' => false, 'code' => 'bundle', 'message' => lang('A bundle priced as the sum of its products takes no price of its own.'));
            }

            $change['price'] = pg_pb_quick_price_cents($value);

            if ($change['price'] === false) {
                return array('ok' => false, 'code' => 'invalid', 'message' => pg_product_price_too_large_text($columns['price']['label']));
            }

            $refusal = pg_money_fraction_refusal($columns['price']['label'], $change['price'], pg_shop_currency_code(), $current['price'] ?? null, $value);

            if ($refusal !== '') {
                return array('ok' => false, 'code' => 'invalid', 'message' => $refusal);
            }

            break;

        case 'compare_at_price':
            // Offered only where the column exists. An empty cell or zero
            // takes the "was" price off (NULL).
            if (!isset($columns['compare_at_price'])) {
                return array('ok' => false, 'code' => 'invalid', 'message' => lang('This column cannot be changed here.'));
            }

            $change['compare_at_price'] = pg_pb_compare_at_price_from_input($value);

            if ($change['compare_at_price'] === false) {
                return array('ok' => false, 'code' => 'invalid', 'message' => pg_product_price_too_large_text($columns['compare_at_price']['label']));
            }

            $refusal = pg_money_fraction_refusal($columns['compare_at_price']['label'], (int) $change['compare_at_price'], pg_shop_currency_code(), $current['compare_at_price'] ?? null, $value);

            if ($refusal !== '') {
                return array('ok' => false, 'code' => 'invalid', 'message' => $refusal);
            }

            break;

        case 'inventory_quantity':
            // A bundle's stock follows its components (includes/fn/bundles.php):
            // a typed number would only last until the next refresh.
            if (pg_bundle_ids_among(array($product_id))) {
                return array('ok' => false, 'code' => 'bundle', 'message' => lang('This product is a bundle: its stock follows the products in it. Change their stock instead.'));
            }

            if ((string) $current['inventory'] !== '1') {
                return array('ok' => false, 'code' => 'not_tracked', 'message' => lang('This product does not track stock. Turn stock tracking on in the product first.'));
            }

            // Kept per location: one figure here would not say where.
            if (pg_stock_screen_locations()) {
                return array('ok' => false, 'code' => 'locations', 'message' => lang('Stock is kept per location: change it on the product screen.'));
            }

            // Checkout lowers the stock relatively, so a count typed over
            // the one the cell opened with would put the units sold since
            // the list was drawn back on the shelf: decided as Edit Product
            // decides (pg_pb_stock_save_action()), and written below only
            // over the stored count.
            $stock_action = pg_pb_stock_save_action((string) (int) $value, $was, $current['inventory_quantity']);

            if ($stock_action === 'conflict') {
                return pg_pb_quick_stock_changed_answer($current['inventory_quantity']);
            }

            $change['inventory'] = '1';
            $change['inventory_quantity'] = ($stock_action === 'keep') ? (int) $current['inventory_quantity'] : (int) $value;
            pg_pb_apply_stock_flag($change, $product_id);
            break;

        default:
            // The private access pair shows on the product screen only
            // under its switch; a value no longer offered (a page or folder
            // moved away, another user's contact group) is changed there.
            if (!pg_pb_quick_cell_editable($field, $current, $more)) {
                return array('ok' => false, 'code' => 'invalid', 'message' => !empty($more[$field]['private']) && ((string) $current['grant_private_access'] !== '1')
                    ? lang('This product does not grant private access. Turn it on in the product first.')
                    : lang('The stored value is not among the choices: change it on the product screen.'));
            }

            // Every other value the product screen changes, checked as it
            // checks the same box.
            $asked = pg_pb_quick_more_change($field, $value, $current, $more, null, $was);

            if (!$asked['ok']) {
                return array('ok' => false, 'code' => 'invalid', 'message' => $asked['message']);
            }

            // A product code is one product's (pg_pb_validate_product_post()):
            // only a changed code is looked up, as on the product screen.
            if (($field === 'name') && ($asked['change']['name'] !== trim((string) $current['name']))) {
                $holder = pg_product_name_holder($asked['change']['name'], $product_id);

                if ($holder) {
                    return array('ok' => false, 'code' => 'invalid', 'message' => pg_product_name_taken_text($asked['change']['name'], $holder));
                }
            }

            $change = $asked['change'];
    }

    $refusal = pg_bundle_part_refusal($product_id, $change);

    if ($refusal !== '') {
        return array('ok' => false, 'code' => 'bundle', 'message' => $refusal);
    }

    $product = array_merge($current, $change);
    $changed = false;

    foreach (isset($more[$field]) ? array_keys($change) : array($field) as $column) {
        $changed = $changed || ((string) $current[$column] !== (string) $product[$column]);
    }

    // The same value again writes nothing and logs nothing; the list is still
    // redrawn from what is stored.
    if ($changed) {
        $change['timestamp'] = time();
        $change['user'] = defined('USER_ID') ? USER_ID : 0;

        // The analysis reads the short description and the enabled flag
        // (pg_seo_recalculate()); the price and the stock are not part of it.
        if (in_array($field, array('short_description', 'enabled', 'name'), true)) {
            $change['seo_analysis_current'] = 0;
        }

        // Written the way the product screen's save writes them.
        if ($zones) {
            if (!pg_pb_save_zones($product_id, explode(',', $change['allowed_zone_ids']))) {
                return array('ok' => false, 'code' => 'invalid', 'message' => lang('The value could not be saved.'));
            }

            unset($change['allowed_zone_ids']);
        }

        $stock = ($field === 'inventory_quantity');
        $audit_before = pg_audit_fetch('products', $product_id);

        pg_pb_update_row('products', $change, 'id', $product_id, $stock ? array('inventory_quantity' => (int) $current['inventory_quantity']) : array());

        // A sale between the read above and this write: nothing was written.
        if ($stock && (mysqli_affected_rows(db::$con) < 1)) {
            return pg_pb_quick_stock_changed_answer(
                db_value("SELECT inventory_quantity FROM products WHERE id = '" . $product_id . "'"));
        }

        pg_audit_record('update', 'products', $product_id, $audit_before);

        // A product paid on the customer's behalf stays without tax: the
        // list shows what was stored.
        if ($field === 'taxable') {
            $product['taxable'] = (string) db_value("SELECT taxable FROM products WHERE id = '" . (int) $product_id . "'");
        }

        if ($field === 'price') {
            pg_price_history_record($product_id, 'panel');
        }

        // A stock cell is a stock write like any other: announced, and the
        // marketplace queued, the way the product screen's save does it.
        if ($field === 'inventory_quantity') {
            pg_product_stock_changed($product_id, (int) $current['inventory_quantity'], $change['inventory_quantity'], 'panel');
        }

        if ($field === 'enabled') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
            pg_tag_cloud_follow_products($product_id);
        }

        // A marketplace is told about what its connectors send: availability,
        // the price, the stock, the product code, the weight and whether the
        // product is taxed (the VAT rate of its listing). No connector
        // sends the "was" price (n11 gets the one price as both its list and
        // its sale price), so a change of it tells a marketplace nothing new.
        if (in_array($field, array('enabled', 'price', 'inventory_quantity', 'name', 'weight', 'taxable'), true) && function_exists('pg_marketplace_product_changed')) {
            pg_marketplace_product_changed($product_id);
        }

        // A changed cell is a product change like the product screen's save:
        // announced with the same {id, name}; the same value again is not.
        pg_announce('product.updated', array('id' => (int) $product_id, 'name' => $current['name']));

        $shown = function ($product) use ($field, $more) {
            if (isset($more[$field])) {
                return pg_pb_quick_more_shown($field, $product, $more);
            }

            switch ($field) {
                case 'enabled':
                    return ((string) $product['enabled'] === '1') ? lang('Enabled') : lang('Disabled');
                case 'price':
                    return pg_format_number(((int) $product['price']) / 100, pg_money_decimals($product['price'], pg_shop_currency_code()));
                case 'compare_at_price':
                    $compare_at = pg_compare_at_price_value($product['compare_at_price']);

                    return is_int($compare_at) ? pg_format_number($compare_at / 100, pg_money_decimals($compare_at, pg_shop_currency_code())) : lang('None');
            }

            return (string) $product[$field];
        };

        log_activity(
            lang(array(
                'string' => 'product ({var:1}) was changed on the product list: {var:2} from "{var:3}" to "{var:4}"',
                'vars'   => array($current['name'], $columns[$field]['label'], $shown($current), $shown($product)),
            )),
            $_SESSION['sessionusername'] ?? '');
    }

    // The other values are drawn by the list's own row, read again through
    // its source in the view the screen shows.
    if (isset($more[$field])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');

        $source = pg_product_list_source(is_array($user) ? $user : validate_user(), array('filter' => $filter ?? ($_SESSION['software']['view_products']['filter'] ?? '')));
        $row = $source ? pg_list_table_record_row($source, $product_id) : null;

        // The other side of the zones changes with this one: its cell and
        // the boxes its field holds.
        $other = $zones ? (($field === 'allowed_zones') ? 'disallowed_zones' : 'allowed_zones') : '';
        $answer = array('ok' => true, 'value' => pg_pb_quick_edit_value($field, $product, $more))
            + pg_list_table_edit_answer($row, isset($more[$field]['code']) ? $more[$field]['code'] : $field, array_filter(array('last_modified', $other)));

        if (isset($answer['cells'][$other])) {
            $answer['cells'][$other]['value'] = pg_pb_quick_edit_value($other, $product, $more);
        }

        return $answer;
    }

    $cells = pg_pb_list_cells($product);
    $reply = array('ok' => true, 'value' => pg_pb_quick_edit_value($field, $product)) + $cells[$field];

    if ($field === 'enabled') {
        $reply['cells'] = array(
            'name'              => $cells['name'],
            'short_description' => array('class' => $cells['short_description']['class']),
        );
    }

    return $reply;
}
