<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a product attribute is: its kind (how its options are drawn: text,
 * color, swatch, button, number, yes or no), its use (a shopper's choice, a
 * quality of the product, a way to look at it) and its meaning (a color, a
 * size), with the colors, picture and amount of its options. The lists, the
 * checks, the refusals and the one writer of these columns are here: no
 * reader compares a literal. A site without the columns has text attributes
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

/* ------------------------------------------------------------------ *
 * What a request comes to
 * ------------------------------------------------------------------ */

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
 * Why an attribute of this kind cannot have these options, '' when it can. A
 * label stored before stops only a change of the kind.
 *
 * @param string    $kind
 * @param array     $options every option it ends up with: label, touched
 *                           (new or renamed), amount where one was given
 * @param bool      $all     hold the untouched ones too: the kind is new
 * @param bool|null $comma
 * @return string plain text
 */
function pg_product_attribute_options_refusal($kind, $options, $all, $comma = null)
{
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

/**
 * The columns an option's writer sets beside its label: the colors and the
 * picture it was given, and the amount its label says where the kind is a
 * number. A screen that knows none of them leaves what is stored, and a label
 * that did not change is not read again: a person whose language writes
 * numbers another way would change its amount by saving.
 *
 * @param array     $option label; color, color2, image_name, amount where
 *                          given; touched, false for a label as it was
 * @param string    $kind   its attribute's
 * @param bool|null $comma
 * @return array column => value
 */
function pg_product_attribute_option_fields($option, $kind, $comma = null)
{
    $fields = array_map('strval', array_intersect_key($option, array('color' => true, 'color2' => true, 'image_name' => true)));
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

    if (!pg_product_attribute_kinds_ready() && ($given || array_diff_key($changed, $known))) {
        return $problem('unready', '', lang('The database has not been upgraded yet. Run the software update first.'));
    }

    $refusal = ($attribute_id > 0) ? pg_product_attribute_change_refusal($attribute_id, $before, $after, $read) : '';

    if ($refusal !== '') {
        return $problem('in_use', isset($sent['role']) ? 'role' : 'several', $refusal);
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
    }, !pg_product_attribute_several_ready() ? array() : (array) db_items("SELECT id, label FROM product_attribute_options WHERE product_attribute_id = '" . $attribute_id . "' ORDER BY sort_order, id"));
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
