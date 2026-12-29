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
 * The same check asks whether a phone number is one that can exist.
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
 * How many characters contacts.company holds: 255, 50 before the step that
 * widens it. A recipient and the address book keep 50 of a company, an order
 * what pg_order_company_length() says.
 *
 * @return int
 */
function pg_contact_company_length()
{
    return pg_schema_text_length('contacts', 'company', 50, 255);
}

/**
 * How many characters the company of an order's billing address may have:
 * 255 once orders and contacts both hold it, 50 before. The checkout copies
 * it from one to the other.
 *
 * @return int
 */
function pg_order_company_length()
{
    return min(pg_schema_text_length('orders', 'billing_company', 50, 255), pg_contact_company_length());
}

/**
 * How many characters contacts.business_zip_code holds: 50 as an order's
 * postcode, 10 before the step that widens it.
 *
 * @return int
 */
function pg_contact_postcode_length()
{
    return pg_schema_text_length('contacts', 'business_zip_code', 10, 50);
}

/**
 * How many characters each address line of a verified shipping address holds:
 * 255, 50 before the step that widens them.
 *
 * @return int
 */
function pg_verified_address_line_length()
{
    return min(
        pg_schema_text_length('verified_shipping_addresses', 'address_1', 50, 255),
        pg_schema_text_length('verified_shipping_addresses', 'address_2', 50, 255));
}

/**
 * How many characters a tax number may have: 32 once contacts and orders both
 * hold it, 20 before. The number goes from one to the other.
 *
 * @return int
 */
function pg_tax_number_length()
{
    return min(
        pg_schema_text_length('contacts', 'tax_number', 20, 32),
        pg_schema_text_length('orders', 'tax_number', 20, 32));
}

/**
 * The boxes of a member's own profile that hold more than an address of an
 * order does: they are kept on the contact alone.
 *
 * @return array control name => array(characters, label)
 */
function pg_profile_text_fields()
{
    return array(
        'company'    => array(pg_contact_company_length(), lang('Company')),
        'tax_number' => array(pg_tax_number_length(), pg_vat_tax_number_label()),
    );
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
 * The city, the state and the zip box are named as their labels are for the country.
 * Pure but for lang() and the width of the address lines.
 *
 * @param  string $country countries.code or countries.name, '' for none
 * @return array field name without its prefix => array(characters, label)
 */
function pg_address_text_fields($country = '')
{
    $line = pg_address_line_length();
    $labels = pg_address_labels($country);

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
        'city'          => array(50, lang($labels['city'])),
        'district'      => array(50, lang('District')),
        'state'         => array(50, lang($labels['state'])),
        'zip_code'      => array(50, lang(isset($labels['zip']) ? $labels['zip'] : 'Zip Code')),
        'phone_number'  => array(50, lang('Phone')),
        'fax_number'    => array(50, lang('Fax')),
        'phone'         => array(50, lang('Main Phone')),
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
 * shipping_<recipient>_. business_zip_code is the contact's own
 * (pg_contact_postcode_length()), billing_company the order's
 * (pg_order_company_length()).
 *
 * @param  string $name
 * @param  string $country the address's country, for the label of its city and state
 * @return array|null array(characters, label), null for any other control
 */
function pg_address_text_field($name, $country = '')
{
    $name = (string) $name;
    $fields = pg_address_text_fields($country);

    if ($name === 'business_zip_code') {
        return array(pg_contact_postcode_length(), $fields['zip_code'][1]);
    }

    if ($name === 'billing_company') {
        return array(pg_order_company_length(), $fields['company'][1]);
    }

    if (isset($fields[$name])) {
        return $fields[$name];
    }

    $bare = (string) preg_replace('/^(?:billing_|business_|shipping_(?:\d+_)?)/', '', $name);

    return isset($fields[$bare]) ? $fields[$bare] : null;
}

/**
 * Whether a control of an address form holds a phone number, by the name it
 * is posted under. A fax number is none. Pure.
 *
 * @param  string $name
 * @return bool
 */
function pg_address_phone_field($name)
{
    return preg_match('/^(?:(?:billing_|shipping_(?:\d+_)?)?phone_number|(?:business_|home_|mobile_)?phone)$/D', (string) $name) === 1;
}

/**
 * Whether a typed text is a phone number somebody can call: 4 to 15 digits
 * (E.164 knows none longer, some countries have subscriber numbers of 4)
 * with spaces, - . / ( ) between them and one + in front, then an extension
 * behind x, ext or # if there is one. No country's own rule is asked. The
 * marks a number is pasted with and the digits of other scripts are read as
 * the plain ones. Pure.
 *
 * @param  string $text
 * @return bool
 */
function pg_phone_number_can_exist($text)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/typed_date.php');

    $number = trim(pg_typed_date_fold(pg_phone_number_pasted((string) $text)));

    if (preg_match('~^(\(? ?\+?[0-9 ().\-/]+?) ?(?:(?:ext\.?|x|#) ?[0-9]+)?$~iD', $number, $match) !== 1) {
        return false;
    }

    $digits = strlen((string) preg_replace('/[^0-9]/', '', $match[1]));

    return ($digits >= 4) && ($digits <= 15);
}

/**
 * A postcode as its country writes it: a British one in capitals with a space
 * before its last three characters ('sw1a1aa' becomes 'SW1A 1AA'). A text
 * that is not one, and any other country's, stays as it was typed. Pure.
 *
 * @param  string $postcode
 * @param  mixed  $country  countries.code or countries.name
 * @return string
 */
function pg_address_postcode_tidy($postcode, $country)
{
    if (pg_address_country_is_gb($country)
        && preg_match('/^((?:[A-Z]{1,2}[0-9][A-Z0-9]?)|GIR)([0-9][A-Z]{2})$/D', strtoupper((string) preg_replace('/\s+/', '', (string) $postcode)), $parts)) {
        return $parts[1] . ' ' . $parts[2];
    }

    return (string) $postcode;
}

/**
 * Marks the posted address fields that are longer than their columns and the
 * phone numbers that cannot exist, so the page comes back with what was
 * typed. An empty field is left to the caller, and one that already carries
 * an error keeps it. The postcode takes the form its country writes.
 *
 * @param  object $liveform
 * @param  string $prefix  'billing_', 'shipping_12_', 'business_' or ''
 * @param  array  $names   further fields, by their whole posted name
 * @param  array  $own     fields with a width of their own on this form, name => array(characters, label)
 * @return void
 */
function pg_address_liveform_lengths($liveform, $prefix = '', $names = array(), $own = array())
{
    $names = array_merge($names, array_keys($own));

    foreach (array_keys(pg_address_text_fields()) as $bare) {
        $names[] = $prefix . $bare;
    }

    $country = $liveform->get_field_value($prefix . 'country');
    $postcode = $liveform->get_field_value($prefix . 'zip_code');

    if (is_string($postcode) && (pg_address_postcode_tidy($postcode, $country) !== $postcode)) {
        $liveform->assign_field_value($prefix . 'zip_code', pg_address_postcode_tidy($postcode, $country));
    }

    foreach (array_unique($names) as $name) {
        $field = isset($own[$name]) ? $own[$name] : pg_address_text_field($name, $country);

        if (($field === null) || $liveform->check_field_error($name)) {
            continue;
        }

        $value = $liveform->get_field_value($name);

        if (!is_scalar($value)) {
            continue;
        }

        if (mb_strlen((string) $value) > $field[0]) {
            $liveform->mark_error($name, lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($field[1], $field[0]))));
        } elseif (pg_address_phone_field($name) && (trim((string) $value) !== '') && !pg_phone_number_can_exist($value)) {
            $liveform->mark_error($name, lang(array('string' => '{var:1} is not a phone number: digits, spaces and + - ( ) only, 4 to 15 digits.', 'vars' => array($field[1]))));
        }
    }
}

/**
 * Gives the address boxes of a designed form the maxlength the classic
 * screens draw, found by the controls' names. A shorter one the design set
 * is kept, but for the 50 the ready-made cards wrote on an address line and
 * on the company of the billing address. A
 * phone box becomes type="tel" with autocomplete="tel", so a phone shows its
 * number keys; an autocomplete the design set is kept. Pure but for pg_address_text_fields().
 *
 * @param  array $tree   a designer tree
 * @param  array $widths fields with a width of their own on this form, name => array(characters, label)
 * @return void
 */
function pg_address_lengths_tree_stamp(&$tree, $widths = array())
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
            ? ($widths[$attrs['name'] ?? ''] ?? pg_address_text_field($attrs['name'] ?? ''))
            : null;
        $own = (int) ($attrs['maxlength'] ?? 0);

        // The ready-made cards wrote 50 on these boxes, the width their
        // columns had: a saved design keeps it, and it is no choice of its own.
        if (($own === 50) && (preg_match('/address_[12]$|^billing_company$/D', $attrs['name'] ?? '') === 1)) {
            $own = 0;
        }

        if (($field !== null) && (($own <= 0) || ($own > $field[0]))) {
            $tree['props']['_attrs'] = array_values(array_filter($tree['props']['_attrs'], function ($attr) {
                return !(is_array($attr) && (strtolower((string) ($attr['name'] ?? '')) === 'maxlength'));
            }));
            $tree['props']['_attrs'][] = array('name' => 'maxlength', 'value' => (string) $field[0]);
        }

        if (($field !== null) && pg_address_phone_field($attrs['name'] ?? '')) {
            $keep_autocomplete = (trim($attrs['autocomplete'] ?? '') !== '');
            $tree['props']['_attrs'] = array_values(array_filter($tree['props']['_attrs'], function ($attr) use ($keep_autocomplete) {
                $name = is_array($attr) ? strtolower((string) ($attr['name'] ?? '')) : '';

                return ($name !== 'type') && ($keep_autocomplete || ($name !== 'autocomplete'));
            }));
            $tree['props']['_attrs'][] = array('name' => 'type', 'value' => 'tel');

            if (!$keep_autocomplete) {
                $tree['props']['_attrs'][] = array('name' => 'autocomplete', 'value' => 'tel');
            }
        }
    }

    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $_child) {
            pg_address_lengths_tree_stamp($tree['children'][$i], $widths);
        }
    }
}

/**
 * Marks the refused phone boxes of a designed form, its text beside the box,
 * as a refused control of any designed form is (pg_form_mark_invalid_controls()).
 *
 * @param  array       $tree a designer tree whose controls carry their posted names
 * @param  object|null $liveform
 * @return void
 */
function pg_address_phone_errors_tree_mark(&$tree, $liveform)
{
    if (!$liveform) {
        return;
    }

    pg_form_mark_invalid_controls($tree, array_filter($liveform->field_error_texts(), 'pg_address_phone_field', ARRAY_FILTER_USE_KEY));
}

/**
 * What a phone box drawn as markup carries: its autocomplete, and after a
 * refusal its marks and the text beside it.
 *
 * @param  string      $name the posted name, the box's id too
 * @param  object|null $liveform
 * @return array array(class to add, attributes, markup behind the box)
 */
function pg_address_phone_box_marks($name, $liveform)
{
    $attributes = ' autocomplete="tel"';
    $errors = $liveform ? $liveform->field_error_texts() : array();

    if (!isset($errors[$name])) {
        return array('', $attributes, '');
    }

    if ($errors[$name] === '') {
        return array(' is-invalid', $attributes . ' aria-invalid="true"', '');
    }

    $id = $name . '-feedback';

    return array(' is-invalid', $attributes . ' aria-invalid="true" aria-describedby="' . h($id) . '"',
        '<div class="invalid-feedback d-block pg-inline-feedback" id="' . h($id) . '">' . h($errors[$name]) . '</div>');
}
