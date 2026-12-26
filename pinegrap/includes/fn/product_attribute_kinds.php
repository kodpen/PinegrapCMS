<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a product attribute is: its kind (how its options are drawn: text,
 * color, swatch, button, number, yes or no), its use (a shopper's choice, a
 * quality of the product, a way to look at it) and its meaning (a color, a
 * size). The lists and the readers a page asks are here, and no reader compares
 * a literal; the checks, the refusals and the writes are in
 * product_attribute_kinds_write.php. A site without the columns has text attributes
 * a shopper chooses by, and those marked "A product can have several of
 * these" (product_attribute_several.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** product_attributes.kind: how the options are drawn and typed. */
define('PG_ATTRIBUTE_KIND_TEXT', 'text');
define('PG_ATTRIBUTE_KIND_COLOR', 'color');
define('PG_ATTRIBUTE_KIND_SWATCH', 'swatch');
define('PG_ATTRIBUTE_KIND_BUTTON', 'button');
define('PG_ATTRIBUTE_KIND_NUMBER', 'number');
define('PG_ATTRIBUTE_KIND_YESNO', 'yesno');

/** product_attributes.role: what the attribute is for. */
define('PG_ATTRIBUTE_ROLE_CHOICE', 'choice');
define('PG_ATTRIBUTE_ROLE_QUALITY', 'quality');
define('PG_ATTRIBUTE_ROLE_VIEW', 'view');

/** product_attributes.view_list: how a product list offers a view. */
define('PG_ATTRIBUTE_VIEW_SWITCH', 'switch');
define('PG_ATTRIBUTE_VIEW_HOVER', 'hover');
define('PG_ATTRIBUTE_VIEW_OFF', 'off');

/* ------------------------------------------------------------------ *
 * The lists
 * ------------------------------------------------------------------ */

/** @return string[] the kinds, the plain one first */
function pg_product_attribute_kinds()
{
    return array(PG_ATTRIBUTE_KIND_TEXT, PG_ATTRIBUTE_KIND_COLOR, PG_ATTRIBUTE_KIND_SWATCH, PG_ATTRIBUTE_KIND_BUTTON, PG_ATTRIBUTE_KIND_NUMBER, PG_ATTRIBUTE_KIND_YESNO);
}

/** @return string[] the uses, the plain one first */
function pg_product_attribute_roles()
{
    return array(PG_ATTRIBUTE_ROLE_CHOICE, PG_ATTRIBUTE_ROLE_QUALITY, PG_ATTRIBUTE_ROLE_VIEW);
}

/** @return string[] the meanings, '' (none) first */
function pg_product_attribute_meanings()
{
    return array('', 'color', 'size', 'material', 'pattern', 'gender', 'age_group');
}

/** @return string[] how a product list offers a view, the plain one first */
function pg_product_attribute_view_lists()
{
    return array(PG_ATTRIBUTE_VIEW_SWITCH, PG_ATTRIBUTE_VIEW_HOVER, PG_ATTRIBUTE_VIEW_OFF);
}

/* ------------------------------------------------------------------ *
 * What is stored
 * ------------------------------------------------------------------ */

/**
 * Whether this site has the columns of this file. The upgrade adds them
 * table by table, this one last: where it is, the options' colors, pictures
 * and amounts and products_attributes_xref.image_name are too.
 *
 * @return bool
 */
function pg_product_attribute_kinds_ready()
{
    return pg_schema_has('product_attributes', 'view_product');
}

/**
 * Whether this site has product_attribute_options.meaning_value, which came
 * after the columns above (product_attribute_meaning_values.php).
 *
 * @return bool
 */
function pg_product_attribute_meaning_value_ready()
{
    return pg_schema_has('product_attribute_options', 'meaning_value');
}

/**
 * The settings of a product_attributes row; what the row lacks, or a value
 * no list has, is the plain one. The mark alone makes a quality: a row from
 * before the use was stored. Pure.
 *
 * @param array $row
 * @return array kind, role, meaning, unit, view_list, view_product (bool), several (bool)
 */
function pg_product_attribute_settings_of($row)
{
    $of = function ($key, $values) use ($row) {
        return (isset($row[$key]) && in_array((string) $row[$key], $values, true)) ? (string) $row[$key] : $values[0];
    };
    $role = $of('role', pg_product_attribute_roles());
    $marked = !empty($row['several']);

    if ($marked && ($role === PG_ATTRIBUTE_ROLE_CHOICE)) {
        $role = PG_ATTRIBUTE_ROLE_QUALITY;
    }

    return array(
        'kind'         => $of('kind', pg_product_attribute_kinds()),
        'role'         => $role,
        'meaning'      => $of('meaning', pg_product_attribute_meanings()),
        'unit'         => (string) ($row['unit'] ?? ''),
        'view_list'    => $of('view_list', pg_product_attribute_view_lists()),
        'view_product' => !isset($row['view_product']) || !empty($row['view_product']),
        'several'      => $marked && ($role === PG_ATTRIBUTE_ROLE_QUALITY),
    );
}

/**
 * Every attribute's settings as this request read them, null before it did.
 *
 * @return array|null by reference
 */
function &pg_product_attribute_settings_state()
{
    static $settings = null;

    return $settings;
}

/**
 * The settings of every attribute, read once a request.
 *
 * @param bool $again read them again: another request may have changed one
 * @return array attribute id => pg_product_attribute_settings_of(), by id;
 *               empty on a site that has neither the mark nor the columns
 */
function pg_product_attribute_settings($again = false)
{
    $settings = &pg_product_attribute_settings_state();

    if ($again) {
        $settings = null;
    }

    if ($settings === null) {
        if (!pg_product_attribute_several_ready()) {
            return array();
        }

        $settings = array();

        foreach ((array) db_items("SELECT id, several" . (pg_product_attribute_kinds_ready() ? ", kind, role, meaning, unit, view_list, view_product" : "") . "
            FROM product_attributes ORDER BY id") as $row) {
            $settings[(int) $row['id']] = pg_product_attribute_settings_of($row);
        }
    }

    return $settings;
}

/**
 * One attribute's settings, the plain ones for an attribute not found.
 *
 * @param int $attribute_id
 * @return array
 */
function pg_product_attribute_setting($attribute_id)
{
    return pg_product_attribute_settings()[(int) $attribute_id] ?? pg_product_attribute_settings_of(array());
}

/**
 * An option as a page or a screen writes it: a number with its attribute's
 * unit ("12 cm"), any other as its label. The two parts of a number come in
 * the page's language, as the joined line is no text of the Translations
 * screen. An option that says no number ("No Thanks") has no unit.
 *
 * @param int|array $attribute the attribute's id, or its pg_product_attribute_setting()
 * @param string    $label
 * @return string plain text
 */
function pg_product_attribute_value_text($attribute, $label)
{
    $setting = is_array($attribute) ? $attribute : pg_product_attribute_setting($attribute);

    if (($setting['kind'] !== PG_ATTRIBUTE_KIND_NUMBER) || ($setting['unit'] === '') || !preg_match('/\p{Nd}/u', (string) $label)) {
        return (string) $label;
    }

    return pg_tr_data_text(trim((string) $label), 'text', 'option') . ' ' . pg_tr_data_text($setting['unit'], 'text', 'option');
}

/**
 * The attributes of one use.
 *
 * @param string $role PG_ATTRIBUTE_ROLE_…
 * @return int[]
 */
function pg_product_attribute_role_ids($role)
{
    return array_keys(array_filter(pg_product_attribute_settings(), function ($setting) use ($role) {
        return $setting['role'] === $role;
    }));
}

/**
 * A list keyed by attribute id without the ways to look at a product: what a
 * catalogue can be filtered by.
 *
 * @param array $by_attribute attribute id => anything
 * @return array
 */
function pg_product_attribute_without_views($by_attribute)
{
    return array_diff_key((array) $by_attribute, array_flip(pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW)));
}

/**
 * Whether a product may hold several options of an attribute: a marked
 * quality, and a view, which has an option for each picture. Pure.
 *
 * @param array $setting pg_product_attribute_settings_of()
 * @return bool
 */
function pg_product_attribute_holds_several($setting)
{
    return $setting['several'] || ($setting['role'] === PG_ATTRIBUTE_ROLE_VIEW);
}

/**
 * How an option is drawn: as its attribute's kind, or as a button with its
 * label when it lacks the color or the picture the kind needs. Pure.
 *
 * @param string $kind
 * @param array  $option a product_attribute_options row
 * @return string PG_ATTRIBUTE_KIND_…
 */
function pg_product_attribute_option_drawn($kind, $option)
{
    $needs = array(PG_ATTRIBUTE_KIND_COLOR => 'color', PG_ATTRIBUTE_KIND_SWATCH => 'image_name');

    return (isset($needs[$kind]) && ((string) ($option[$needs[$kind]] ?? '') === '')) ? PG_ATTRIBUTE_KIND_BUTTON : $kind;
}
