<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How long the texts of an address may be: the widths of the name, address
 * and phone columns of orders, ship_tos, address_book and contacts. The
 * session is not strict, so a longer value lost its end in the database
 * without a word, and a parcel went out with half a street on it. The classic
 * screens write their own maxlength; the forms drawn from a design
 * take them here, and every page that saves an address checks them again.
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
 * The columns that hold Address 1 and Address 2.
 *
 * @return array table => column names
 */
function pg_address_line_columns()
{
    return array(
        'orders'       => array('billing_address_1', 'billing_address_2'),
        'ship_tos'     => array('address_1', 'address_2'),
        'address_book' => array('address_1', 'address_2'),
        'contacts'     => array('business_address_1', 'business_address_2', 'home_address_1', 'home_address_2'),
    );
}

/**
 * How many characters Address 1 and Address 2 may hold: 255 where every one
 * of their columns is that wide, else 50. The files of a version land before
 * its upgrade runs, and the upgrade can pause between two tables; one
 * address is copied from table to table, so a single short column would cut
 * it. The types come from the schema cache, which an upgrade empties when it
 * is done.
 *
 * @return int
 */
function pg_address_line_length()
{
    $types = array();

    foreach (pg_address_line_columns() as $table => $columns) {
        foreach ($columns as $column) {
            $types[] = pg_schema_column_type($table, $column);
        }
    }

    return pg_address_line_length_from_types($types);
}

/**
 * The answer of pg_address_line_length() for the types of its columns, as
 * pg_schema_column_type() gives them ('' for one that is missing or cannot
 * be read). Pure.
 *
 * @param  array $types
 * @return int
 */
function pg_address_line_length_from_types($types)
{
    foreach ($types as $type) {
        $wide = (preg_match('/^varchar\((\d+)\)/', (string) $type, $match) === 1)
            ? ((int) $match[1] >= 255)
            : (preg_match('/^(?:medium|long)?text\b/', (string) $type) === 1);

        if (!$wide) {
            return 50;
        }
    }

    return (count($types) > 0) ? 255 : 50;
}

/**
 * The text fields of an address form and the characters each may hold.
 * Pure but for lang() and the width of the address lines.
 *
 * @return array field name without its prefix => array(characters, label)
 */
function pg_address_text_fields()
{
    $line = pg_address_line_length();

    return array(
        'ship_to_name'  => array(50, lang('Ship to Name')),
        'salutation'    => array(50, lang('Salutation')),
        'first_name'    => array(50, lang('First Name')),
        'last_name'     => array(50, lang('Last Name')),
        'suffix'        => array(50, lang('Suffix')),
        'company'       => array(50, lang('Company')),
        'title'         => array(50, lang('Title')),
        'address_1'     => array($line, lang('Address 1')),
        'address_2'     => array($line, lang('Address 2')),
        'city'          => array(50, lang('City')),
        'district'      => array(50, lang('District')),
        'state'         => array(50, lang('State / Province')),
        'zip_code'      => array(50, lang('Zip Code')),
        'phone_number'  => array(50, lang('Phone Number')),
        'fax_number'    => array(50, lang('Fax')),
        'phone'         => array(50, lang('Business Phone')),
        'fax'           => array(50, lang('Business Fax')),
        'home_phone'    => array(50, lang('Home Phone')),
        'mobile_phone'  => array(50, lang('Mobile Phone')),
        'email_address' => array(100, lang('E-mail Address')),
        'tax_office'    => array(100, lang('Tax Office')),
        'po_number'     => array(50, lang('PO Number')),
    );
}

/**
 * The width of one control of an address form, by the name it is posted
 * under: bare (address_1), or behind billing_, business_, shipping_ or
 * shipping_<recipient>_. contacts.business_zip_code holds 10 characters.
 *
 * @param  string $name
 * @return array|null array(characters, label), null for any other control
 */
function pg_address_text_field($name)
{
    $name = (string) $name;
    $fields = pg_address_text_fields();

    if ($name === 'business_zip_code') {
        return array(10, $fields['zip_code'][1]);
    }

    if (isset($fields[$name])) {
        return $fields[$name];
    }

    $bare = (string) preg_replace('/^(?:billing_|business_|shipping_(?:\d+_)?)/', '', $name);

    return isset($fields[$bare]) ? $fields[$bare] : null;
}

/**
 * Marks the posted address fields that are longer than their columns, so
 * the page comes back with what was typed. A field that already carries an
 * error keeps it.
 *
 * @param  object $liveform
 * @param  string $prefix  'billing_', 'shipping_12_', 'business_' or ''
 * @param  array  $names   further fields, by their whole posted name
 * @return void
 */
function pg_address_liveform_lengths($liveform, $prefix = '', $names = array())
{
    foreach (array_keys(pg_address_text_fields()) as $bare) {
        $names[] = $prefix . $bare;
    }

    foreach (array_unique($names) as $name) {
        $field = pg_address_text_field($name);

        if (($field === null) || $liveform->check_field_error($name)) {
            continue;
        }

        $value = $liveform->get_field_value($name);

        if (is_scalar($value) && (mb_strlen((string) $value) > $field[0])) {
            $liveform->mark_error($name, lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($field[1], $field[0]))));
        }
    }
}

/**
 * Gives the address boxes of a designed form the maxlength the classic
 * screens draw, found by the controls' names. A shorter one the design set
 * is kept. Pure but for pg_address_text_fields().
 *
 * @param  array $tree a designer tree
 * @return void
 */
function pg_address_lengths_tree_stamp(&$tree)
{
    if (!is_array($tree)) {
        return;
    }

    if ((($tree['type'] ?? '') === 'semantic') && (strtolower((string) ($tree['props']['tag'] ?? '')) === 'input')
        && !empty($tree['props']['_attrs']) && is_array($tree['props']['_attrs'])) {
        $attrs = array();

        foreach ($tree['props']['_attrs'] as $attr) {
            if (is_array($attr) && isset($attr['name'])) {
                $attrs[strtolower((string) $attr['name'])] = (string) ($attr['value'] ?? '');
            }
        }

        $field = in_array(strtolower($attrs['type'] ?? 'text'), array('', 'text', 'tel', 'email', 'search'), true)
            ? pg_address_text_field($attrs['name'] ?? '')
            : null;
        $own = (int) ($attrs['maxlength'] ?? 0);

        if (($field !== null) && (($own <= 0) || ($own > $field[0]))) {
            $tree['props']['_attrs'] = array_values(array_filter($tree['props']['_attrs'], function ($attr) {
                return !(is_array($attr) && (strtolower((string) ($attr['name'] ?? '')) === 'maxlength'));
            }));
            $tree['props']['_attrs'][] = array('name' => 'maxlength', 'value' => (string) $field[0]);
        }
    }

    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $_child) {
            pg_address_lengths_tree_stamp($tree['children'][$i]);
        }
    }
}
