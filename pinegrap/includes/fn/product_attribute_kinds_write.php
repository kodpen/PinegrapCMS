<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Changing what a product attribute is (product_attribute_kinds.php): what
 * the fields of a request come to, what is refused, how an option's label is
 * read as a number, the one writer of an option's colors, picture and amount,
 * and the change of an attribute's settings under its lock.
 *
 * Loaded where an attribute or a product is written (require_once), not by
 * functions.php: no page of the shop needs it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meaning_values.php');

/**
 * The values of the lists in words. No value of two lists means two things.
 *
 * @return array value => text
 */
function pg_product_attribute_words()
{
    return array(
        PG_ATTRIBUTE_KIND_TEXT => lang('Text'),
        PG_ATTRIBUTE_KIND_COLOR => lang('Color'),
        PG_ATTRIBUTE_KIND_SWATCH => lang('Swatch picture'),
        PG_ATTRIBUTE_KIND_BUTTON => lang('Buttons'),
        PG_ATTRIBUTE_KIND_NUMBER => lang('Number with a unit'),
        PG_ATTRIBUTE_KIND_YESNO => lang('Yes or no'),
        PG_ATTRIBUTE_ROLE_CHOICE => lang('Shoppers choose by it'),
        PG_ATTRIBUTE_ROLE_QUALITY => lang('A quality of the product'),
        PG_ATTRIBUTE_ROLE_VIEW => lang('A way to look at the product'),
        'size' => lang('Size'),
        'material' => lang('Material'),
        'pattern' => lang('Fabric or print pattern'),
        'gender' => lang('Gender'),
        'age_group' => lang('Age group'),
        PG_ATTRIBUTE_VIEW_SWITCH => lang('A switch'),
        PG_ATTRIBUTE_VIEW_HOVER => lang('The other picture on hover'),
        PG_ATTRIBUTE_VIEW_OFF => lang('Not shown'),
    );
}

/* ------------------------------------------------------------------ *
 * What a request comes to
 * ------------------------------------------------------------------ */

/**
 * The kinds an attribute of this use may be. A view changes the picture and
 * nothing else, so its options are words or buttons. Pure.
 *
 * @param string $role
 * @return string[]
 */
function pg_product_attribute_role_kinds($role)
{
    return ($role === PG_ATTRIBUTE_ROLE_VIEW) ? array(PG_ATTRIBUTE_KIND_TEXT, PG_ATTRIBUTE_KIND_BUTTON) : pg_product_attribute_kinds();
}

/**
 * The settings after the fields a request names; a field left out, or null,
 * stays. The mark sent without a use reads as it did before uses: true makes
 * a choice a quality with several options, false makes such a quality a
 * choice again. A use other than quality takes the mark off. Pure.
 *
 * @param array $before pg_product_attribute_settings_of()
 * @param array $sent   any of its keys
 * @return array after, and problem: null, or field and text (plain)
 */
function pg_product_attribute_settings_after($before, $sent)
{
    $after = $before;
    $refuse = function ($field, $text) use ($before) {
        return array('after' => $before, 'problem' => array('field' => $field, 'text' => $text));
    };
    $lists = array(
        'kind'      => pg_product_attribute_kinds(),
        'role'      => pg_product_attribute_roles(),
        'meaning'   => pg_product_attribute_meanings(),
        'view_list' => pg_product_attribute_view_lists(),
    );

    foreach ($lists as $field => $values) {
        if (isset($sent[$field])) {
            if (!in_array($sent[$field], $values, true)) {
                return $refuse($field, lang(array('string' => '{var:1} must be one of: {var:2}.', 'vars' => array($field, implode(', ', array_filter($values))))));
            }

            $after[$field] = $sent[$field];
        }
    }

    if (isset($sent['unit'])) {
        $after['unit'] = trim((string) $sent['unit']);

        if (mb_strlen($after['unit']) > 16) {
            return $refuse('unit', lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Unit'), 16))));
        }
    }

    if (isset($sent['view_product'])) {
        $after['view_product'] = (bool) $sent['view_product'];
    }

    if (isset($sent['several'])) {
        $after['several'] = (bool) $sent['several'];

        if (!isset($sent['role']) && ($after['role'] !== PG_ATTRIBUTE_ROLE_VIEW) && ($after['several'] !== $before['several'])) {
            $after['role'] = $after['several'] ? PG_ATTRIBUTE_ROLE_QUALITY : PG_ATTRIBUTE_ROLE_CHOICE;
        }

        if ($after['several'] && ($after['role'] !== PG_ATTRIBUTE_ROLE_QUALITY)) {
            return $refuse('several', lang('Only a quality of the product can have the mark "A product can have several of these": it is neither a shopper\'s choice nor a way to look at the product.'));
        }
    }

    if ((($after['role'] !== $before['role']) || ($after['kind'] !== $before['kind'])) && !in_array($after['kind'], pg_product_attribute_role_kinds($after['role']), true)) {
        return $refuse(isset($sent['kind']) ? 'kind' : 'role', lang('A way to look at the product is of the kind text or buttons: its options change the picture. Choose one of these two kinds with it.'));
    }

    $after['several'] = $after['several'] && ($after['role'] === PG_ATTRIBUTE_ROLE_QUALITY);

    return array('after' => $after, 'problem' => null);
}

/**
 * Why an attribute in use cannot change from $before to $after, '' when it
 * can: its use may not leave the shopper's choice while variants are told
 * apart by it, a view may not go while products hold pictures by it, and an
 * attribute with one option a product not while a product has two. Reads;
 * writes nothing.
 *
 * @param int      $attribute_id
 * @param array    $before pg_product_attribute_settings_of()
 * @param array    $after
 * @param callable $read   db_items, or api_rows inside the API
 * @return string plain text
 */
function pg_product_attribute_change_refusal($attribute_id, $before, $after, $read = 'db_items')
{
    if (($before['role'] === PG_ATTRIBUTE_ROLE_CHOICE) && ($after['role'] !== PG_ATTRIBUTE_ROLE_CHOICE)) {
        if ($after['several']) {
            return pg_product_attribute_several_refusal($attribute_id, true, $read);
        }

        $names = pg_product_attribute_several_sets($attribute_id, $read);

        return $names
            ? lang('Shoppers choose between the products of these variant sets by this attribute, so it stays a shopper\'s choice. Give those products another attribute to be chosen by first:')
                . ' ' . pg_product_attribute_several_names($names)
            : '';
    }

    if (($before['role'] === PG_ATTRIBUTE_ROLE_VIEW) && ($after['role'] !== PG_ATTRIBUTE_ROLE_VIEW)) {
        $products = pg_product_attribute_pictured_products($attribute_id, $read);

        if ($products > 0) {
            return lang(array('string' => 'This attribute stays a way to look at the product while products have pictures by it: {var:1}. Take its options off those products first.', 'vars' => array($products)));
        }
    }

    if (pg_product_attribute_holds_several($before) && !pg_product_attribute_holds_several($after)) {
        if ($before['several']) {
            return pg_product_attribute_several_refusal($attribute_id, false, $read);
        }

        $names = pg_product_attribute_several_products($attribute_id, $read);

        return $names ? lang('These products have more than one option of this attribute. Leave each of them one option first:') . ' ' . pg_product_attribute_several_names($names) : '';
    }

    return '';
}

/**
 * How many products hold a picture by an attribute.
 *
 * @param int      $attribute_id
 * @param callable $read
 * @return int
 */
function pg_product_attribute_pictured_products($attribute_id, $read = 'db_items')
{
    $rows = call_user_func($read,
        "SELECT COUNT(DISTINCT products.id) AS products
        FROM products_attributes_xref
        INNER JOIN products ON products.id = products_attributes_xref.product_id
        WHERE (products_attributes_xref.attribute_id = '" . (int) $attribute_id . "') AND (products_attributes_xref.image_name <> '')");

    return $rows ? (int) $rows[0]['products'] : 0;
}

/**
 * Takes a view's pictures off the products: the rows that hold one go, the
 * products and the files stay. It makes room for
 * pg_product_attribute_change_refusal() to let the view go.
 *
 * @param int $attribute_id
 * @return array|null null when done, else a problem as
 *                    pg_product_attribute_settings_save() answers
 */
function pg_product_attribute_pictures_take_off($attribute_id)
{
    if (!pg_product_attribute_several_lock()) {
        return array('status' => 'in_use', 'field' => '', 'text' => lang('Another change to the attributes of the shop is being saved. Please try again in a moment.'));
    }

    try {
        // Another person may have made it a choice or a quality meanwhile,
        // whose products are told apart by these rows.
        $setting = pg_product_attribute_settings(true)[(int) $attribute_id] ?? null;
        $done = ($setting !== null) && ($setting['role'] === PG_ATTRIBUTE_ROLE_VIEW)
            && db_q("DELETE FROM products_attributes_xref WHERE (attribute_id = ?) AND (image_name <> '')", array((int) $attribute_id));
    } finally {
        pg_product_attribute_several_unlock();
    }

    return $done ? null : array('status' => 'in_use', 'field' => '', 'text' => lang('The record could not be saved.'));
}

/* ------------------------------------------------------------------ *
 * The options
 * ------------------------------------------------------------------ */

/**
 * A decimal text without a plus sign and needless zeros ("038.50" is
 * "38.5"), null for one that does not fit DECIMAL(15,4). Pure.
 *
 * @param string $number digits with a point at most
 * @return string|null
 */
function pg_product_attribute_amount_text($number)
{
    if (!preg_match('/^([+-]?)0*(\d*)(?:\.(\d*?)0*)?$/D', $number, $match) || !preg_match('/\d/', $number)
        || (strlen($match[2]) > 11) || (strlen($match[3] ?? '') > 4)) {
        return null;
    }

    $text = (($match[2] === '') ? '0' : $match[2]) . ((($match[3] ?? '') === '') ? '' : '.' . $match[3]);

    return (($match[1] === '-') && ($text !== '0')) ? '-' . $text : $text;
}

/**
 * An option's label read as the number a person typed: "1,5" and "1.5" are
 * one and a half, digits of an Arabic keyboard are digits. "1.500" where the
 * language's decimal mark is a comma has two readings and none is guessed.
 *
 * @param string    $label
 * @param bool|null $comma whether the decimal mark is a comma, null to read it
 * @return array number (null when it is none), ways: null or the two readings
 */
function pg_product_attribute_label_number($label, $comma = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

    $label = trim((string) pg_posted_digits(array('label' => (string) $label))['label']);
    $ways = pg_submitted_form_number_ways($label, $comma);

    if ($ways !== null) {
        return array('number' => null, 'ways' => array(pg_product_attribute_amount_text($ways[0]), pg_product_attribute_amount_text(str_replace(',', '.', $ways[1]))));
    }

    $number = pg_submitted_form_import_number($label, $comma);

    return array('number' => (($number === null) || ($number === '')) ? null : pg_product_attribute_amount_text($number), 'ways' => null);
}

/**
 * The number an option stands for: what its label says, and of a label with
 * two readings the one its amount names.
 *
 * @param array     $option label, and amount where one was given
 * @param bool|null $comma
 * @return string|null null when there is none, or the amount is another one
 */
function pg_product_attribute_option_number($option, $comma = null)
{
    $read = pg_product_attribute_label_number($option['label'], $comma);
    $amount = $option['amount'] ?? '';
    $amount = is_float($amount) ? number_format($amount, 4, '.', '') : trim((string) $amount);

    if ($amount === '') {
        return $read['number'];
    }

    $amount = pg_product_attribute_amount_text($amount);

    return (($amount !== null) && in_array($amount, $read['ways'] ?? array($read['number']), true)) ? $amount : null;
}

/**
 * The option a typed number names: the one with that very label, else the one
 * with that amount. An option whose label is no number has the amount 0 and
 * stands for no number. Pure when the decimal mark is given.
 *
 * @param string    $typed
 * @param array     $options id, label, amount, in their order
 * @param bool|null $comma   whether the decimal mark is a comma, null to read it
 * @return int 0 when none does
 */
function pg_product_attribute_number_option($typed, $options, $comma = null)
{
    $typed = trim((string) $typed);

    foreach ($options as $option) {
        if (trim((string) $option['label']) === $typed) {
            return (int) $option['id'];
        }
    }

    $number = pg_product_attribute_label_number($typed, $comma)['number'];

    foreach (($number === null) ? array() : $options as $option) {
        if ((pg_product_attribute_amount_text((string) ($option['amount'] ?? '')) === $number)
            && (($number !== '0') || (pg_product_attribute_label_number($option['label'], $comma)['number'] === '0'))) {
            return (int) $option['id'];
        }
    }

    return 0;
}

/**
 * Whether an option is new or says another thing than the stored one: another
 * label, or a value where it was the 'No Thanks' option. Pure.
 *
 * @param array|null $stored label, no_value; null for a new one
 * @param array      $option label, no_value
 * @return bool
 */
function pg_product_attribute_option_touched($stored, $option)
{
    return ($stored === null) || (trim((string) $stored['label']) !== trim((string) $option['label']))
        || (!empty($stored['no_value']) && empty($option['no_value']));
}

/**
 * Why an attribute of this kind cannot have these options, '' when it can. A
 * label stored before stops only a change of the kind. A 'No Thanks' option
 * says that a product has none of them, so it is neither a second answer to a
 * yes or no nor held to be a number.
 *
 * @param string    $kind
 * @param array     $options every option it ends up with: label, no_value,
 *                           touched (pg_product_attribute_option_touched()),
 *                           amount where one was given
 * @param bool      $all     hold the untouched ones too: the kind is new
 * @param bool|null $comma
 * @return string plain text
 */
function pg_product_attribute_options_refusal($kind, $options, $all, $comma = null)
{
    $options = array_filter($options, function ($option) {
        return empty($option['no_value']);
    });

    if ($kind === PG_ATTRIBUTE_KIND_YESNO) {
        return ((count($options) > 1) && ($all || in_array(true, array_column($options, 'touched'), true)))
            ? lang('An attribute of the kind yes or no has one option: a product either has it or not.') : '';
    }

    foreach (($kind === PG_ATTRIBUTE_KIND_NUMBER) ? $options : array() as $option) {
        if ((!$all && !$option['touched'] && !isset($option['amount'])) || (pg_product_attribute_option_number($option, $comma) !== null)) {
            continue;
        }

        $read = pg_product_attribute_label_number($option['label'], $comma);

        if (isset($option['amount']) && (($read['number'] !== null) || ($read['ways'] !== null))) {
            return lang(array('string' => 'The amount of the option {var:1} is not the number its label says.', 'vars' => array($option['label'])));
        }

        return ($read['ways'] !== null)
            ? pg_submitted_form_number_ways_message(lang(array('string' => 'the option {var:1}', 'vars' => array($option['label']))), pg_posted_digits(array('label' => (string) $option['label']))['label'], $comma)
            : lang(array('string' => 'The option {var:1} is no number. The options of the kind number are numbers alone, with at most 11 digits and 4 decimals; the unit has a field of its own.', 'vars' => array($option['label'])));
    }

    return '';
}

/**
 * A color as it is stored: six hex digits in capitals, taken with or without
 * "#"; '' for none, null for anything else. Pure.
 *
 * @param mixed $value
 * @return string|null
 */
function pg_product_attribute_color($value)
{
    if ($value === null) {
        return '';
    }

    $value = is_string($value) ? trim($value) : 'x';

    return ($value === '') ? '' : (preg_match('/^#?([0-9a-f]{6})$/iD', $value, $match) ? strtoupper($match[1]) : null);
}

/**
 * The columns an option's writer sets beside its label: the colors, the
 * picture and the value of its meaning it was given, and the amount its label says where the kind is a
 * number. A screen that knows none of them leaves what is stored, and a label
 * that did not change is not read again: a person whose language writes
 * numbers another way would change its amount by saving.
 *
 * @param array     $option label; color, color2, image_name, meaning_value,
 *                          amount where given; touched, false for a label as it was
 * @param string    $kind   its attribute's
 * @param bool|null $comma
 * @return array column => value
 */
function pg_product_attribute_option_fields($option, $kind, $comma = null)
{
    $fields = array_map('strval', array_intersect_key($option, array('color' => true, 'color2' => true, 'image_name' => true, 'meaning_value' => true)));
    $read = ($kind === PG_ATTRIBUTE_KIND_NUMBER) && (($option['touched'] ?? true) || isset($option['amount']));
    $number = $read ? pg_product_attribute_option_number($option, $comma) : null;

    return $fields + (($number !== null) ? array('amount' => $number) : array());
}

/**
 * Writes pg_product_attribute_option_fields() to an option just added or
 * changed: the one writer of these columns, called by every way an option is
 * written.
 *
 * @param int    $option_id
 * @param array  $option
 * @param string $kind its attribute's
 */
function pg_product_attribute_option_fields_write($option_id, $option, $kind)
{
    $fields = pg_product_attribute_kinds_ready() ? pg_product_attribute_option_fields($option, $kind) : array();

    if (!pg_product_attribute_meaning_value_ready()) {
        unset($fields['meaning_value']);
    }

    if ($fields) {
        db_q("UPDATE product_attribute_options SET " . implode(' = ?, ', array_keys($fields)) . " = ? WHERE id = ?",
            array_merge(array_values($fields), array((int) $option_id)));
    }
}

/**
 * Gives a product's copy the picture an option of the original has. Called
 * once for each option copied; another option in its place has none.
 *
 * @param int   $product_id the copy
 * @param array $row        the original's row: attribute_id, option_id, image_name
 */
function pg_product_option_picture_copy($product_id, $row)
{
    if ((string) ($row['image_name'] ?? '') !== '') {
        db_q("UPDATE products_attributes_xref SET image_name = ? WHERE product_id = ? AND attribute_id = ? AND option_id = ?",
            array((string) $row['image_name'], (int) $product_id, (int) $row['attribute_id'], (int) $row['option_id']));
    }
}

/* ------------------------------------------------------------------ *
 * The write
 * ------------------------------------------------------------------ */

/**
 * What a request makes of an attribute, or why it cannot. Asked before the
 * write and again under the lock.
 *
 * @param int        $attribute_id 0 for a new one
 * @param array      $before  its settings now
 * @param array      $sent    fields of pg_product_attribute_settings_of()
 * @param array      $options every option it ends up with
 *                            (pg_product_attribute_options_refusal())
 * @param callable   $read    db_items, or api_rows inside the API
 * @return array after, and problem: null, or field, text (plain) and status:
 *               invalid, in_use (products or sets are in the way), unready
 */
function pg_product_attribute_settings_plan($attribute_id, $before, $sent, $options, $read = 'db_items')
{
    $made = pg_product_attribute_settings_after($before, $sent);
    $after = $made['after'];
    $problem = function ($status, $field, $text) use ($before) {
        return array('after' => $before, 'problem' => array('status' => $status, 'field' => $field, 'text' => $text));
    };

    if ($made['problem'] !== null) {
        return $problem('invalid', $made['problem']['field'], $made['problem']['text']);
    }

    // Before the upgrade the mark is all there is, and before that nothing.
    $changed = array_diff_assoc($after, $before);
    $known = (isset($changed['several']) && pg_product_attribute_several_ready()) ? array('several' => true, 'role' => true) : array();
    $given = array_filter($options, function ($option) {
        return array_filter(array_intersect_key($option, array('color' => true, 'color2' => true, 'image_name' => true)), 'strlen');
    });

    $valued = array_filter(array_column($options, 'meaning_value'), 'strlen');

    if ((!pg_product_attribute_kinds_ready() && ($given || array_diff_key($changed, $known))) || ($valued && !pg_product_attribute_meaning_value_ready())) {
        return $problem('unready', '', lang('The database has not been upgraded yet. Run the software update first.'));
    }

    $refusal = ($attribute_id > 0) ? pg_product_attribute_change_refusal($attribute_id, $before, $after, $read) : '';

    if ($refusal !== '') {
        return $problem('in_use', isset($sent['role']) ? 'role' : 'several', $refusal);
    }

    $refusal = pg_product_attribute_meaning_values_refusal($after['meaning'], $options);

    if ($refusal !== '') {
        return $problem('invalid', 'options', $refusal);
    }

    $refusal = pg_product_attribute_options_refusal($after['kind'], $options, $after['kind'] !== $before['kind']);

    return ($refusal !== '') ? $problem('invalid', isset($changed['kind']) ? 'kind' : 'options', $refusal) : array('after' => $after, 'problem' => null);
}

/**
 * Changes an attribute's settings, checked again; the caller holds
 * pg_product_attribute_several_lock(). An attribute that is no shopper's
 * choice any more leaves the product groups that listed it: the group screen
 * writes every attribute of a group's products there, a plain category's too.
 *
 * @param int        $attribute_id
 * @param array      $sent
 * @param array|Closure|null $options every option it ends up with, or what
 *                                     answers them; null for the stored ones
 * @return array|null pg_product_attribute_settings_plan()'s problem, null when written
 */
function pg_product_attribute_settings_write($attribute_id, $sent, $options = null)
{
    $attribute_id = (int) $attribute_id;
    $before = pg_product_attribute_settings(true)[$attribute_id] ?? pg_product_attribute_settings_of(array());
    $stored = array_map(function ($option) {
        return $option + array('touched' => false);
    }, !pg_product_attribute_several_ready() ? array() : (array) db_items("SELECT id, label, no_value FROM product_attribute_options WHERE product_attribute_id = '" . $attribute_id . "' ORDER BY sort_order, id"));
    $options = ($options instanceof Closure) ? $options() : $options;
    $plan = pg_product_attribute_settings_plan($attribute_id, $before, $sent, ($options === null) ? $stored : $options);
    $changed = array_diff_assoc($plan['after'], $before);

    if (($plan['problem'] !== null) || !$changed) {
        return $plan['problem'];
    }

    // The columns this site has: before the upgrade the mark alone.
    $columns = pg_product_attribute_kinds_ready() ? $changed : array_intersect_key($changed, array('several' => true));

    if (!db_q("UPDATE product_attributes SET " . implode(' = ?, ', array_keys($columns)) . " = ? WHERE id = ?",
        array_merge(array_map(function ($value) {
            return is_bool($value) ? (int) $value : $value;
        }, array_values($columns)), array($attribute_id)))) {
        return array('status' => 'in_use', 'field' => '', 'text' => lang('The record could not be saved.'));
    }

    if (($before['role'] === PG_ATTRIBUTE_ROLE_CHOICE) && ($plan['after']['role'] !== PG_ATTRIBUTE_ROLE_CHOICE)) {
        db("DELETE FROM product_groups_attributes_xref WHERE attribute_id = '" . $attribute_id . "'");
    }

    // The values were of the meaning it had; what the request gives an option
    // of the new one is written after this.
    if (isset($changed['meaning']) && pg_product_attribute_meaning_value_ready()) {
        db_q("UPDATE product_attribute_options SET meaning_value = '' WHERE (product_attribute_id = ?) AND (meaning_value <> '')", array($attribute_id));
    }

    // The options that stay as they are take their amounts here; one the
    // request changes is written after this with its own.
    if (isset($changed['kind']) && ($plan['after']['kind'] === PG_ATTRIBUTE_KIND_NUMBER)) {
        foreach ($stored as $option) {
            pg_product_attribute_option_fields_write($option['id'], array('label' => $option['label']), $plan['after']['kind']);
        }
    }

    pg_product_attribute_settings(true);

    return null;
}

/**
 * Changes an attribute's settings and then runs $write, all under the lock:
 * nobody adds an option between the check and the write.
 *
 * @param int           $attribute_id
 * @param array         $sent
 * @param array|Closure|null $options
 * @param callable|null $write not run when the settings are refused
 * @return array|null the problem, null when written
 */
function pg_product_attribute_settings_save($attribute_id, $sent, $options = null, $write = null)
{
    $ready = pg_product_attribute_several_ready();

    if ($ready && !pg_product_attribute_several_lock()) {
        return array('status' => 'in_use', 'field' => '', 'text' => lang('Another change to the attributes of the shop is being saved. Please try again in a moment.'));
    }

    try {
        $problem = pg_product_attribute_settings_write($attribute_id, $sent, $options);

        if (($problem === null) && ($write !== null)) {
            $write();
        }
    } finally {
        if ($ready) {
            pg_product_attribute_several_unlock();
        }
    }

    return $problem;
}
