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
 * Address 1 and Address 2 as a service with shorter lines takes them. Lines
 * that fit stay as they are; else the text goes on from the first line into
 * the second, between two words where both lines can hold it that way.
 * Letters, not bytes. Pure.
 *
 * @param  string $line_1
 * @param  string $line_2
 * @param  int    $limit_1 characters the service's first line takes
 * @param  int    $limit_2 characters its second line takes
 * @return array|null array(line 1, line 2), null when both cannot hold it
 */
function pg_address_lines_fit($line_1, $line_2, $limit_1, $limit_2)
{
    $line_1 = trim((string) $line_1);
    $line_2 = trim((string) $line_2);

    if ((mb_strlen($line_1, 'UTF-8') <= $limit_1) && (mb_strlen($line_2, 'UTF-8') <= $limit_2)) {
        return array($line_1, $line_2);
    }

    $text = trim($line_1 . ' ' . $line_2);
    $space = mb_strrpos(mb_substr($text, 0, $limit_1 + 1, 'UTF-8'), ' ', 0, 'UTF-8');

    foreach (array(($space !== false) ? $space : $limit_1, $limit_1) as $at) {
        $rest = trim(mb_substr($text, $at, null, 'UTF-8'));

        if (mb_strlen($rest, 'UTF-8') <= $limit_2) {
            return array(rtrim(mb_substr($text, 0, $at, 'UTF-8')), $rest);
        }
    }

    return null;
}

/**
 * What the shop reads when a carrier takes fewer characters than the
 * shipping address has, '' when it fits. Pure but for lang().
 *
 * @param  string $carrier the carrier's name
 * @param  string $line_1
 * @param  string $line_2
 * @param  int    $limit   characters the carrier takes for both lines
 * @return string
 */
function pg_address_carrier_limit_error($carrier, $line_1, $line_2, $limit)
{
    $length = mb_strlen(trim(trim((string) $line_1) . ' ' . trim((string) $line_2)), 'UTF-8');

    if ($length <= $limit) {
        return '';
    }

    return lang(array(
        'string' => '{var:1} takes an address of at most {var:2} characters and this one has {var:3}. Shorten Address 1 or Address 2 of the shipping address and try again.',
        'vars'   => array($carrier, $limit, $length),
    ));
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
 * is kept, but for the 50 the ready-made cards wrote on an address line. Pure but for pg_address_text_fields().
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

        // The ready-made cards wrote 50 on the address lines, the width their
        // columns had: a saved design keeps it, and it is no choice of its own.
        if (($own === 50) && (preg_match('/address_[12]$/', $attrs['name'] ?? '') === 1)) {
            $own = 0;
        }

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
