<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Product attributes made, changed and deleted: the checks and writes the
 * Site API's routes (includes/api/resources/product_attributes.php) and the
 * Workspace's change kind product_attribute (ai_store_kinds.php) share. The
 * name is the attribute's code and unique; the label is what the shop shows.
 * An option goes only when it is named for removal, and with it every
 * product's link to it, as the attribute screen removes it.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');

/**
 * Whether a label reads as one already in $seen (keys of earlier labels),
 * the way the attribute screen folds case: English and Turkish capital I
 * both (pg_product_attribute_form_label_keys()). Adds the label's keys to
 * $seen. Pure.
 *
 * @param string $label
 * @param array  $seen  by reference
 * @return bool
 */
function pg_product_attribute_label_seen($label, &$seen)
{
    $keys = pg_product_attribute_form_label_keys($label);

    foreach ($keys as $key) {
        if (isset($seen[$key])) {
            return true;
        }
    }

    foreach ($keys as $key) {
        $seen[$key] = true;
    }

    return false;
}

/**
 * The options a request sent, checked and tidied. Each is {label, no_value,
 * color, color2, image, amount, meaning_value}, all but the label left out
 * where they stay, and, when $with_ids, may carry the id of an option it changes. The image
 * is taken as it was sent, as image_name: the caller looks for the file. Pure.
 *
 * @param mixed $raw
 * @param bool  $with_ids
 * @return array options => list, problem => null, or the first problem:
 *               kind (shape, label, long, twice, color), index, label
 */
function pg_product_attribute_options_from($raw, $with_ids)
{
    $options = array();
    $seen = array();

    foreach (array_values(is_array($raw) ? $raw : array()) as $index => $entry) {
        if (!is_array($entry) || (!$with_ids && array_key_exists('id', $entry))
            || array_diff(array_keys($entry), array('id', 'label', 'no_value', 'color', 'color2', 'image', 'amount', 'meaning_value'))) {
            return array('options' => array(), 'problem' => array('kind' => 'shape', 'index' => $index, 'label' => ''));
        }

        $id = 0;

        if (array_key_exists('id', $entry) && ($entry['id'] !== null)) {
            if (!is_numeric($entry['id']) || ((int) $entry['id'] <= 0) || ((string) (int) $entry['id'] !== trim((string) $entry['id']))) {
                return array('options' => array(), 'problem' => array('kind' => 'shape', 'index' => $index, 'label' => ''));
            }

            $id = (int) $entry['id'];
        }

        $label = isset($entry['label']) && is_scalar($entry['label']) ? trim((string) $entry['label']) : '';

        if ($label === '') {
            return array('options' => array(), 'problem' => array('kind' => 'label', 'index' => $index, 'label' => ''));
        }

        if (mb_strlen($label) > 255) {
            return array('options' => array(), 'problem' => array('kind' => 'long', 'index' => $index, 'label' => mb_substr($label, 0, 60)));
        }

        if (pg_product_attribute_label_seen($label, $seen)) {
            return array('options' => array(), 'problem' => array('kind' => 'twice', 'index' => $index, 'label' => $label));
        }

        $option = array('id' => $id, 'label' => $label);

        // Left out on an option that already exists, its "no thanks" flag
        // stays as it is.
        if (array_key_exists('no_value', $entry)) {
            $option['no_value'] = ($entry['no_value'] === true) || in_array(strtolower(trim((string) $entry['no_value'])), array('1', 'true', 'yes', 'on'), true);
        }

        foreach (array('color', 'color2') as $field) {
            if (array_key_exists($field, $entry)) {
                $option[$field] = pg_product_attribute_color($entry[$field]);

                if ($option[$field] === null) {
                    return array('options' => array(), 'problem' => array('kind' => 'color', 'index' => $index, 'label' => $label));
                }
            }
        }

        if ((isset($entry['image']) && !is_string($entry['image'])) || (isset($entry['amount']) && !is_numeric($entry['amount']))
            || (isset($entry['meaning_value']) && !is_string($entry['meaning_value']))) {
            return array('options' => array(), 'problem' => array('kind' => 'shape', 'index' => $index, 'label' => ''));
        }

        if (array_key_exists('image', $entry)) {
            $option['image_name'] = trim((string) $entry['image']);
        }

        if (isset($entry['amount'])) {
            $option['amount'] = $entry['amount'];
        }

        // Which values there are is the meaning's to say: held against it with
        // the settings (pg_product_attribute_settings_plan()).
        if (array_key_exists('meaning_value', $entry)) {
            $option['meaning_value'] = strtolower(trim((string) $entry['meaning_value']));
        }

        $options[] = $option;
    }

    return array('options' => $options, 'problem' => null);
}

/**
 * The words for a problem pg_product_attribute_options_from() found.
 *
 * @param array $problem
 * @param bool  $with_ids
 * @return string
 */
function pg_product_attribute_options_problem_text($problem, $with_ids)
{
    $position = (int) $problem['index'] + 1;

    switch ($problem['kind']) {
        case 'label':
            return lang(array('string' => 'Option {var:1} has no label.', 'vars' => array($position)));

        case 'long':
            return lang(array('string' => 'The label of option {var:1} is longer than the {var:2} characters accepted.', 'vars' => array($position, 255)));

        case 'twice':
            return lang(array('string' => 'The option {var:1} is given more than once.', 'vars' => array($problem['label'])));

        case 'color':
            return lang(array('string' => 'A color of the option {var:1} is not six hex digits, such as D32F2F.', 'vars' => array($problem['label'])));
    }

    return $with_ids
        ? lang('Each option must be an object of {id, label, no_value, color, color2, image, amount, meaning_value}; id only for an option the attribute already has.')
        : lang('Each option must be an object of {label, no_value, color, color2, image, amount, meaning_value}.');
}

/**
 * What a change to an attribute's options comes to, worked out against the
 * options it has. Pure.
 *
 * @param array $current the attribute's options in order (id, label, no_value)
 * @param array $sent    the checked options of the request
 * @param array $remove  the option ids to take away
 * @return array update (rows to rewrite), insert (rows to add at the end),
 *               remove (ids), problem: null or kind (foreign, removed, twice,
 *               taken, empty), id (for taken, the option the label meets), label
 */
function pg_product_attribute_option_plan($current, $sent, $remove)
{
    // What is not sent is not named, so its column stays.
    $extras = array('color' => true, 'color2' => true, 'image_name' => true, 'amount' => true, 'meaning_value' => true);
    $plan = array('update' => array(), 'insert' => array(), 'remove' => array(), 'problem' => null);
    $by_id = array();

    foreach ($current as $option) {
        $by_id[(int) $option['id']] = $option;
    }

    foreach ($remove as $id) {
        $id = (int) $id;

        if (!isset($by_id[$id])) {
            $plan['problem'] = array('kind' => 'foreign', 'id' => $id, 'label' => '');

            return $plan;
        }

        if (!in_array($id, $plan['remove'], true)) {
            $plan['remove'][] = $id;
        }
    }

    // The labels the attribute ends up with, to keep two options from
    // reading the same in the variant picker. Only a label the call adds or
    // changes is held against the others: two options stored before the
    // Turkish fold (both read the same now) stand until one is renamed or
    // removed, and do not block a call that leaves them alone.
    $labels = array();

    foreach ($by_id as $id => $option) {
        if (!in_array($id, $plan['remove'], true)) {
            $labels['o' . $id] = array('id' => $id, 'label' => trim((string) $option['label']), 'touched' => false);
        }
    }

    foreach ($sent as $option) {
        $id = (int) $option['id'];

        if ($id > 0) {
            if (!isset($by_id[$id])) {
                $plan['problem'] = array('kind' => 'foreign', 'id' => $id, 'label' => $option['label']);

                return $plan;
            }

            if (in_array($id, $plan['remove'], true)) {
                $plan['problem'] = array('kind' => 'removed', 'id' => $id, 'label' => $option['label']);

                return $plan;
            }

            $labels['o' . $id] = array(
                'id'      => $id,
                'label'   => $option['label'],
                'touched' => ($option['label'] !== trim((string) $by_id[$id]['label'])),
            );

            $plan['update'][] = array(
                'id'       => $id,
                'label'    => $option['label'],
                'no_value' => array_key_exists('no_value', $option) ? (bool) $option['no_value'] : ((int) $by_id[$id]['no_value'] === 1),
            ) + array_intersect_key($option, $extras);
        } else {
            $labels['n' . count($plan['insert'])] = array('id' => 0, 'label' => $option['label'], 'touched' => true);

            $plan['insert'][] = array(
                'label'    => $option['label'],
                'no_value' => !empty($option['no_value']),
            ) + array_intersect_key($option, $extras);
        }
    }

    if (empty($labels)) {
        $plan['problem'] = array('kind' => 'empty', 'id' => 0, 'label' => '');

        return $plan;
    }

    foreach ($labels as $key => $entry) {
        if (!$entry['touched']) {
            continue;
        }

        foreach ($labels as $other_key => $other) {
            if (($other_key === $key) || !pg_product_attribute_form_label_taken($entry['label'], array($other['label']))) {
                continue;
            }

            // Two labels of the call meeting each other were sent twice;
            // one meeting an option the call leaves alone is taken by it.
            $plan['problem'] = $other['touched']
                ? array('kind' => 'twice', 'id' => 0, 'label' => $entry['label'])
                : array('kind' => 'taken', 'id' => $other['id'], 'label' => $entry['label']);

            return $plan;
        }
    }

    return $plan;
}

/**
 * The words for a problem pg_product_attribute_option_plan() found. Pure.
 *
 * @param array $problem
 * @param int   $attribute_id
 * @param array $current the attribute's options (id, label)
 * @return string
 */
function pg_product_attribute_plan_problem_text($problem, $attribute_id, $current)
{
    switch ($problem['kind']) {
        case 'foreign':
            return lang(array('string' => 'Option {var:1} does not belong to attribute {var:2}.', 'vars' => array($problem['id'], (int) $attribute_id)));

        case 'removed':
            return lang(array('string' => 'Option {var:1} is both changed and removed.', 'vars' => array($problem['id'])));

        case 'empty':
            return lang('Please add an option.');

        case 'taken':
            $taken_label = '';

            foreach ($current as $option) {
                if ((int) $option['id'] === (int) $problem['id']) {
                    $taken_label = $option['label'];
                }
            }

            return lang(array(
                'string' => 'The option {var:1} reads the same as option {var:2} ({var:3}) that the attribute already has.',
                'vars'   => array($problem['label'], $problem['id'], $taken_label),
            ));
    }

    return lang(array('string' => 'The option {var:1} is given more than once.', 'vars' => array($problem['label'])));
}

/**
 * The attribute another one of this name is, 0 for none: the shop, the
 * importers and product groups refer to an attribute by name.
 *
 * @param string $name
 * @param int    $except_id the attribute being renamed
 * @return int
 */
function pg_product_attribute_name_taken($name, $except_id = 0)
{
    return (int) db_value("SELECT id FROM product_attributes WHERE name = '" . e(trim((string) $name)) . "' AND id <> '" . (int) $except_id . "' LIMIT 1");
}

/**
 * The words for a name taken by attribute $taken_id.
 *
 * @param string $name
 * @param int    $taken_id
 * @return string
 */
function pg_product_attribute_name_taken_text($name, $taken_id)
{
    return lang(array('string' => 'A product attribute with the name {var:1} already exists (id {var:2}).', 'vars' => array(trim((string) $name), (int) $taken_id)));
}

/**
 * Every option an attribute ends up with once a plan is written, as
 * pg_product_attribute_options_refusal() takes them. Pure.
 *
 * @param array $current the attribute's options (id, label)
 * @param array $plan    pg_product_attribute_option_plan(), without a problem
 * @return array each label, touched, and what the plan sets
 */
function pg_product_attribute_plan_options($current, $plan)
{
    $changed = array_column($plan['update'], null, 'id');
    $options = array();

    foreach ($current as $option) {
        $id = (int) $option['id'];

        if (!in_array($id, $plan['remove'], true)) {
            $new = $changed[$id] ?? array('label' => $option['label']);
            $options[] = $new + array('touched' => trim((string) $option['label']) !== trim((string) $new['label']));
        }
    }

    foreach ($plan['insert'] as $option) {
        $options[] = $option + array('touched' => true);
    }

    return $options;
}

/**
 * An attribute's options in their order.
 *
 * @param int $id
 * @return array list of id, label, no_value
 */
function pg_product_attribute_options_of($id)
{
    return (array) db_items("SELECT id, label, no_value FROM product_attribute_options
        WHERE product_attribute_id = '" . (int) $id . "' ORDER BY sort_order ASC, id ASC");
}

/**
 * A new attribute with its options, numbered in the order given.
 *
 * @param string $name    checked: not empty, not taken
 * @param string $label
 * @param array  $options checked options (label, no_value)
 * @param int    $user_id who made it
 * @param array  $settings its kind, use and the rest where given, checked
 *                         (pg_product_attribute_settings_plan())
 * @return int its id, 0 when it was not written
 */
function pg_product_attribute_create($name, $label, $options, $user_id, $settings = array())
{
    db("INSERT INTO product_attributes (name, label, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES ('" . e(trim((string) $name)) . "', '" . e((string) $label) . "', '" . (int) $user_id . "', UNIX_TIMESTAMP(), '" . (int) $user_id . "', UNIX_TIMESTAMP())");
    $id = (int) mysqli_insert_id(db::$con);

    if ($id <= 0) {
        return 0;
    }

    // Nothing uses a new attribute yet, so its settings meet no refusal.
    if ($settings) {
        pg_product_attribute_settings_save($id, $settings, array());
    }

    $sort_order = 0;

    foreach ($options as $option) {
        pg_product_attribute_insert_option($id, $option, ++$sort_order);
    }

    return $id;
}

/**
 * One option added to an attribute, with the value its label is a known word
 * for where $option says none (pg_product_attribute_option_new()).
 *
 * @param int   $attribute_id
 * @param array $option label, no_value, and the fields of
 *                      pg_product_attribute_option_fields() where given
 * @param int   $sort_order
 */
function pg_product_attribute_insert_option($attribute_id, $option, $sort_order)
{
    db("INSERT INTO product_attribute_options (product_attribute_id, label, no_value, sort_order)
        VALUES ('" . (int) $attribute_id . "', '" . e((string) $option['label']) . "', '" . (!empty($option['no_value']) ? '1' : '0') . "', '" . (int) $sort_order . "')");

    $setting = pg_product_attribute_setting($attribute_id);
    pg_product_attribute_option_fields_write(mysqli_insert_id(db::$con), pg_product_attribute_option_new($option, $setting['meaning']), $setting['kind']);
}

/**
 * An attribute's settings, name and label set and its options changed as the
 * plan of pg_product_attribute_option_plan() says, all under the lock of a
 * change of the settings, which are checked again there: refused, nothing is
 * written.
 *
 * @param int   $id
 * @param array $set      column (name, label) => value, checked
 * @param array $plan     without a problem
 * @param int   $user_id  who changed it
 * @param array $settings its kind, use and the rest where given
 * @return array|null pg_product_attribute_settings_plan()'s problem, null when written
 */
function pg_product_attribute_update($id, $set, $plan, $user_id, $settings = array())
{
    $options = array();

    // Read under the lock: an option another person added meanwhile counts.
    return pg_product_attribute_settings_save($id, $settings, function () use ($id, $plan, &$options) {
        return $options = pg_product_attribute_plan_options(pg_product_attribute_options_of($id), $plan);
    }, function () use ($id, $set, $plan, $user_id, &$options) {
        pg_product_attribute_update_write($id, $set, $plan, $user_id, $options);
    });
}

/**
 * The write of pg_product_attribute_update(). The products that came in a
 * removed option lose that link, as on the attribute screen, and a product
 * group whose preselected option it was preselects none.
 *
 * @param int   $id
 * @param array $set
 * @param array $plan
 * @param int   $user_id
 * @param array $options pg_product_attribute_plan_options()
 */
function pg_product_attribute_update_write($id, $set, $plan, $user_id, $options)
{
    $id = (int) $id;
    $kind = pg_product_attribute_setting($id)['kind'];
    $touched = array_column($options, 'touched', 'id');
    $columns = array();

    foreach (array_intersect_key((array) $set, array('name' => true, 'label' => true)) as $column => $value) {
        $columns[] = $column . " = '" . e((string) $value) . "'";
    }

    $columns[] = "last_modified_user_id = '" . (int) $user_id . "'";
    $columns[] = "last_modified_timestamp = UNIX_TIMESTAMP()";

    db("UPDATE product_attributes SET " . implode(', ', $columns) . " WHERE id = '" . $id . "'");

    foreach ($plan['update'] as $option) {
        db("UPDATE product_attribute_options
            SET label = '" . e((string) $option['label']) . "', no_value = '" . ($option['no_value'] ? '1' : '0') . "'
            WHERE id = '" . (int) $option['id'] . "' AND product_attribute_id = '" . $id . "'");
        pg_product_attribute_option_fields_write($option['id'], $option + array('touched' => $touched[$option['id']] ?? true), $kind);
    }

    if (!empty($plan['insert'])) {
        $sort_order = (int) db_value("SELECT MAX(sort_order) FROM product_attribute_options WHERE product_attribute_id = '" . $id . "'");

        foreach ($plan['insert'] as $option) {
            pg_product_attribute_insert_option($id, $option, ++$sort_order);
        }
    }

    if (!empty($plan['remove'])) {
        $in = implode(',', array_map('intval', $plan['remove']));

        db("DELETE FROM product_attribute_options WHERE id IN (" . $in . ") AND product_attribute_id = '" . $id . "'");
        db("DELETE FROM products_attributes_xref WHERE option_id IN (" . $in . ")");
        db("UPDATE product_groups_attributes_xref SET default_option_id = '0'
            WHERE attribute_id = '" . $id . "' AND default_option_id IN (" . $in . ")");
    }
}

/**
 * An attribute deleted as on the attribute screen: its options and every
 * product's and product group's link to it.
 *
 * @param int $id
 */
function pg_product_attribute_delete($id)
{
    $id = (int) $id;

    db("DELETE FROM product_attributes WHERE id = '" . $id . "'");
    db("DELETE FROM product_attribute_options WHERE product_attribute_id = '" . $id . "'");
    db("DELETE FROM products_attributes_xref WHERE attribute_id = '" . $id . "'");
    db("DELETE FROM product_groups_attributes_xref WHERE attribute_id = '" . $id . "'");
}
