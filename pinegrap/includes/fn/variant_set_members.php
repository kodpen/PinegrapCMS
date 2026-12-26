<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A variant set member's options held against its set: every attribute the
 * set varies on chosen, and no two members of one combination on the set's
 * attributes. The storefront picker asks for one option of each set
 * attribute and takes the first member that matches, so a member short of
 * an attribute can never be picked and of two members with one combination
 * only the first is sold. The Products API and the panel refuse both with
 * these answers.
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
 * A choice as the storefront picker reads it: only the set's attributes, in
 * attribute id order. A set naming no attributes keeps the whole choice. An
 * attribute a product can have several options of is no choice and left out.
 *
 * @param array $options         attribute id => option id
 * @param array $set_attributes  The set's attribute ids (int)
 * @return array
 */
function pg_variant_set_combination($options, $set_attributes)
{
    $map = array();

    foreach (pg_product_attribute_without_several($options) as $attribute_id => $option_id) {
        if (!$set_attributes || in_array((int) $attribute_id, $set_attributes, true)) {
            $map[(int) $attribute_id] = (int) $option_id;
        }
    }

    ksort($map);

    return $map;
}

/**
 * A set's attributes a shopper chooses by, in the order given: none that a
 * product can have several options of.
 *
 * @param array $set_attributes attribute ids
 * @return int[]
 */
function pg_variant_set_axes($set_attributes)
{
    return array_values(array_diff(array_map('intval', (array) $set_attributes), pg_product_attribute_several_ids()));
}

/**
 * Whether a member's attribute choice fits its set: every set attribute
 * chosen, and no other member with the same options on the set's
 * attributes. Members are compared on those attributes only, since the
 * picker asks for nothing else: two members apart only on an attribute
 * outside the set are one choice for it. An option of an attribute outside
 * the set is no error by itself, so a live set can grow an axis by giving
 * each member the new attribute first. An empty choice fits; a set naming
 * no attributes asks for none and compares whole choices.
 *
 * @param array $attributes      Pairs: array(array('attribute_id' => , 'option_id' => ), ...)
 * @param array $set_attributes  The set's attribute ids
 * @param array $siblings        Other members: product id => array(attribute id => option id)
 * @return array  array() when it fits; array('missing' => attribute id)
 *                or array('clash' => product id)
 */
function pg_variant_set_member_fit($attributes, $set_attributes, $siblings)
{
    $posted = array();

    foreach ($attributes as $attribute) {
        $posted[(int) $attribute['attribute_id']] = (int) $attribute['option_id'];
    }

    $posted = pg_product_attribute_without_several($posted);

    if (!$posted) {
        return array();
    }

    $set_attributes = pg_variant_set_axes($set_attributes);

    foreach ($set_attributes as $attribute_id) {
        if (!isset($posted[$attribute_id])) {
            return array('missing' => $attribute_id);
        }
    }

    $combination = pg_variant_set_combination($posted, $set_attributes);

    foreach ($siblings as $product_id => $options) {
        if (pg_variant_set_combination($options, $set_attributes) === $combination) {
            return array('clash' => (int) $product_id);
        }
    }

    return array();
}

/**
 * One product's options held against a set, itself left out of the members.
 * Unlike pg_variant_set_member_fit(), a product with no option at all is
 * refused when the set has anything to vary on: it would sit in the set with
 * no combination the picker can reach.
 *
 * @param int   $product_id
 * @param array $options  attribute id => option id
 * @param array $shape    pg_variant_set_shape(): array('attributes' => ids, 'members' => product id => options)
 * @return array  as pg_variant_set_member_fit()
 */
function pg_variant_set_member_check($product_id, $options, $shape)
{
    $product_id = (int) $product_id;
    $set_attributes = pg_variant_set_axes(isset($shape['attributes']) ? $shape['attributes'] : array());
    $siblings = isset($shape['members']) ? $shape['members'] : array();
    $options = pg_product_attribute_without_several($options);

    unset($siblings[$product_id]);

    if (!$options) {
        if ($set_attributes) {
            return array('missing' => $set_attributes[0]);
        }

        foreach ($siblings as $other) {
            if (pg_product_attribute_without_several($other)) {
                return array('missing' => 0);
            }
        }

        return array();
    }

    $pairs = array();

    foreach ($options as $attribute_id => $option_id) {
        $pairs[] = array('attribute_id' => (int) $attribute_id, 'option_id' => (int) $option_id);
    }

    return pg_variant_set_member_fit($pairs, $set_attributes, $siblings);
}

/**
 * Every one of several products put into a set that does not fit, each held
 * against the members and against those before it in the same call that
 * fit. A product already a member is held against the others as on an edit.
 *
 * @param array $shape  pg_variant_set_shape()
 * @param array $new    product id => options (attribute id => option id)
 * @return array  list of array('product_id' => , 'fit' => pg_variant_set_member_fit() answer)
 */
function pg_variant_set_new_members_problems($shape, $new)
{
    if (!isset($shape['members'])) {
        $shape['members'] = array();
    }

    $problems = array();

    foreach ($new as $product_id => $options) {
        $fit = pg_variant_set_member_check($product_id, $options, $shape);

        if ($fit) {
            $problems[] = array('product_id' => (int) $product_id, 'fit' => $fit);
            continue;
        }

        $shape['members'][(int) $product_id] = $options;
    }

    return $problems;
}

/**
 * The first of several products put into a set that does not fit
 * (pg_variant_set_new_members_problems()).
 *
 * @param array $shape  pg_variant_set_shape()
 * @param array $new    product id => options (attribute id => option id)
 * @return array  array() when all fit, else array('product_id' => , 'fit' => pg_variant_set_member_fit() answer)
 */
function pg_variant_set_new_members_problem($shape, $new)
{
    $problems = pg_variant_set_new_members_problems($shape, $new);

    return $problems ? $problems[0] : array();
}

/**
 * The products put into a group that do not fit it, when it is a variant
 * set: products already in the group are left out, the others held as
 * pg_variant_set_new_members_problems() holds them. Reads; writes nothing.
 *
 * @param int      $group_id
 * @param array    $product_ids  In the order they go in
 * @param callable $read         db_items, or api_rows inside the API
 * @return array  as pg_variant_set_new_members_problems(); array() for a group that is no set
 */
function pg_variant_set_group_add_problems($group_id, $product_ids, $read = 'db_items')
{
    $group_id = (int) $group_id;

    if (!pg_variant_set_group_ids(array($group_id), $read)) {
        return array();
    }

    $members = array();

    foreach (call_user_func($read, "SELECT product FROM products_groups_xref WHERE product_group = '" . $group_id . "'") as $row) {
        $members[] = (int) $row['product'];
    }

    $ids = array_values(array_diff(array_unique(array_filter(array_map('intval', (array) $product_ids))), $members));

    if (!$ids) {
        return array();
    }

    $options = pg_variant_set_product_options($ids, $read);
    $new = array();

    foreach ($ids as $product_id) {
        $new[$product_id] = isset($options[$product_id]) ? $options[$product_id] : array();
    }

    return pg_variant_set_new_members_problems(pg_variant_set_shape($group_id, $read), $new);
}

/**
 * The first set a product not yet written does not fit, its options held
 * against each set it is filed into (POST /products with group_ids). Having
 * no id, it is no member of any set yet, so every member counts.
 *
 * @param array $options  attribute id => option id
 * @param array $shapes   group id => pg_variant_set_shape()
 * @return array  array() when it fits them all, else array('group_id' => , 'fit' => pg_variant_set_member_fit() answer)
 */
function pg_variant_set_new_product_problem($options, $shapes)
{
    foreach ($shapes as $group_id => $shape) {
        $fit = pg_variant_set_member_check(0, $options, $shape);

        if ($fit) {
            return array('group_id' => (int) $group_id, 'fit' => $fit);
        }
    }

    return array();
}

/**
 * The sets a product save holds the product against: every variant set it
 * is in after the save, except a set it was already in when its choice did
 * not change, so a set holding an old clash still takes the product's other
 * fields. A set joined in the save is held whatever the choice.
 *
 * @param array $sets_after      Variant set ids the product is in after the save
 * @param array $groups_before   Group ids it was in before (array() for a new product)
 * @param array $options_before  Stored options: attribute id => option id
 * @param array $options_after   Options after the save
 * @return int[]
 */
function pg_variant_set_sets_to_hold($sets_after, $groups_before, $options_before, $options_after)
{
    $groups_before = array_map('intval', (array) $groups_before);
    $before = array();
    $after = array();

    foreach (pg_product_attribute_without_several($options_before) as $attribute_id => $option_id) {
        $before[(int) $attribute_id] = (int) $option_id;
    }

    foreach (pg_product_attribute_without_several($options_after) as $attribute_id => $option_id) {
        $after[(int) $attribute_id] = (int) $option_id;
    }

    ksort($before);
    ksort($after);
    $out = array();

    foreach (array_map('intval', (array) $sets_after) as $group_id) {
        if (($before === $after) && in_array($group_id, $groups_before, true)) {
            continue;
        }

        $out[] = $group_id;
    }

    return $out;
}

/**
 * Which of the groups are variant sets (display_type select).
 *
 * @param array    $group_ids
 * @param callable $read  Query to rows: db_items, or api_rows inside the API
 * @return int[]
 */
function pg_variant_set_group_ids($group_ids, $read = 'db_items')
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $group_ids))));

    if (!$ids) {
        return array();
    }

    $out = array();

    foreach (call_user_func($read, "SELECT id FROM product_groups WHERE id IN (" . implode(',', $ids) . ") AND display_type = 'select' ORDER BY id") as $row) {
        $out[] = (int) $row['id'];
    }

    return $out;
}

/**
 * The stored options of products, without those of an attribute a product
 * can have several of.
 *
 * @param array    $product_ids
 * @param callable $read
 * @return array  product id => array(attribute id => option id); a product with none is left out
 */
function pg_variant_set_product_options($product_ids, $read = 'db_items')
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids))));
    $out = array();

    if (!$ids) {
        return $out;
    }

    foreach (call_user_func($read, "SELECT product_id, attribute_id, option_id FROM products_attributes_xref WHERE product_id IN (" . implode(',', $ids) . ")" . pg_product_attribute_several_sql('attribute_id')) as $row) {
        $out[(int) $row['product_id']][(int) $row['attribute_id']] = (int) $row['option_id'];
    }

    return $out;
}

/**
 * A set's attributes and its members' options, read as the product screen
 * reads them: every member counts, switched off or binned too.
 *
 * @param int      $group_id
 * @param callable $read
 * @return array  array('attributes' => int[], 'members' => product id => options)
 */
function pg_variant_set_shape($group_id, $read = 'db_items')
{
    $group_id = (int) $group_id;
    $attributes = array();
    $members = array();

    foreach (call_user_func($read, "SELECT DISTINCT attribute_id FROM product_groups_attributes_xref WHERE product_group_id = '" . $group_id . "'" . pg_product_attribute_several_sql('attribute_id') . " ORDER BY attribute_id") as $row) {
        $attributes[] = (int) $row['attribute_id'];
    }

    $rows = call_user_func($read,
        "SELECT products_attributes_xref.product_id, products_attributes_xref.attribute_id, products_attributes_xref.option_id
        FROM products_groups_xref
        INNER JOIN products_attributes_xref ON products_attributes_xref.product_id = products_groups_xref.product
        WHERE products_groups_xref.product_group = '" . $group_id . "'" . pg_product_attribute_several_sql('products_attributes_xref.attribute_id'));

    foreach ($rows as $row) {
        $members[(int) $row['product_id']][(int) $row['attribute_id']] = (int) $row['option_id'];
    }

    return array('attributes' => $attributes, 'members' => $members);
}

/**
 * The product screen's sentence for a choice that does not fit.
 *
 * @param array    $fit    pg_variant_set_member_fit() answer, not empty
 * @param callable $value  Query to one value: db_value, or api_value inside the API
 * @return string
 */
function pg_variant_set_fit_sentence($fit, $value = 'db_value')
{
    if (isset($fit['clash'])) {
        $name = call_user_func($value, "SELECT name FROM products WHERE id = '" . (int) $fit['clash'] . "'");

        return lang(array('string' => 'The variant {var:1} in this variant set already has these attribute options.', 'vars' => array((string) $name)));
    }

    return lang('This product is a variant in a variant set: choose one option of each of its attributes.');
}

/**
 * A product that does not fit a set, by name, with the product screen's
 * sentence: "Name: sentence". Plain text.
 *
 * @param int      $product_id
 * @param array    $fit    pg_variant_set_member_fit() answer, not empty
 * @param callable $value  db_value, or api_value inside the API
 * @return string
 */
function pg_variant_set_member_sentence($product_id, $fit, $value = 'db_value')
{
    $name = call_user_func($value, "SELECT name FROM products WHERE id = '" . (int) $product_id . "'");

    return lang(array('string' => '{var:1}: {var:2}', 'vars' => array((string) $name, pg_variant_set_fit_sentence($fit, $value))));
}

/**
 * Whether a set's attributes differ before and after a save, order aside.
 *
 * @param array $before  Attribute ids
 * @param array $after   Attribute ids
 * @return bool
 */
function pg_variant_set_attributes_changed($before, $after)
{
    $before = array_values(array_unique(array_map('intval', (array) $before)));
    $after = array_values(array_unique(array_map('intval', (array) $after)));
    sort($before);
    sort($after);

    return $before !== $after;
}

/**
 * Whether a group save holds its members against each other: the group is
 * a variant set after the save and either it turned into one in this save,
 * its members changed or its set attributes changed. A set whose members
 * and attributes did not change is not checked, so an old clash does not
 * stop saving the other fields (as Edit Product and PATCH /products do).
 *
 * @param string     $type_before        display_type stored before the save ('' for a new group)
 * @param string     $type_after         display_type after the save
 * @param array      $ids_before         Member product ids before the save
 * @param array      $ids_after          Member product ids after the save
 * @param array|null $attributes_before  Set attribute ids stored before the save (null: not compared)
 * @param array|null $attributes_after   Set attribute ids after the save
 * @return bool
 */
function pg_variant_set_switch_checked($type_before, $type_after, $ids_before, $ids_after, $attributes_before = null, $attributes_after = null)
{
    if ((string) $type_after !== 'select') {
        return false;
    }

    if ((string) $type_before !== 'select') {
        return true;
    }

    if (($attributes_before !== null) && pg_variant_set_attributes_changed($attributes_before, (array) $attributes_after)) {
        return true;
    }

    $before = array_values(array_unique(array_map('intval', (array) $ids_before)));
    $after = array_values(array_unique(array_map('intval', (array) $ids_after)));
    sort($before);
    sort($after);

    return $before !== $after;
}

/**
 * Every member of a group that is (after a save) a variant set and does not
 * fit the others. Members are taken in product id order, each held against
 * the set's attributes and the members before it that fit, so of two
 * members with one combination the later one is named, pointing at the
 * earlier. A member with no option at all is named when the set varies on
 * anything, whatever its place.
 *
 * @param array $set_attributes  The set's attribute ids after the save
 * @param array $members         product id => options (attribute id => option id); array() for none
 * @return array  list of array('product_id' => , 'fit' => pg_variant_set_member_fit() answer)
 */
function pg_variant_set_switch_problems($set_attributes, $members)
{
    $set_attributes = pg_variant_set_axes($set_attributes);
    $members = array_map('pg_product_attribute_without_several', $members);
    $varies = (bool) $set_attributes;

    foreach ($members as $options) {
        if ($options) {
            $varies = true;
            break;
        }
    }

    ksort($members);
    $fitting = array();
    $problems = array();

    foreach ($members as $product_id => $options) {
        $product_id = (int) $product_id;

        if (!$options) {
            if ($varies) {
                $problems[] = array('product_id' => $product_id, 'fit' => array('missing' => $set_attributes ? $set_attributes[0] : 0));
            }

            continue;
        }

        $fit = pg_variant_set_member_check($product_id, $options, array('attributes' => $set_attributes, 'members' => $fitting));

        if ($fit) {
            $problems[] = array('product_id' => $product_id, 'fit' => $fit);
            continue;
        }

        $fitting[$product_id] = $options;
    }

    return $problems;
}

/**
 * The screen's sentence for a group refused as a variant set: each product
 * that does not fit, by name, with the product screen's sentence; past five,
 * "and N more". Plain text: escape it before it goes into markup.
 *
 * @param array    $problems  pg_variant_set_switch_problems(), not empty
 * @param callable $value     db_value, or api_value inside the API
 * @param string   $lead      The first sentence; '' for the switch's own
 * @return string
 */
function pg_variant_set_switch_sentence($problems, $value = 'db_value', $lead = '')
{
    $lines = array();

    foreach (array_slice($problems, 0, 5) as $problem) {
        $lines[] = pg_variant_set_member_sentence($problem['product_id'], $problem['fit'], $value);
    }

    if ($lead === '') {
        $lead = lang('This product group cannot be a variant set while its products do not fit together.');
    }

    $sentence = $lead . ' ' . implode(' ', $lines);

    if (count($problems) > 5) {
        $sentence .= ' ' . lang(array('string' => 'and {var:1} more.', 'vars' => array(count($problems) - 5)));
    }

    return $sentence;
}

/**
 * Which of a product's own form fields a set's form takes the place of when
 * the product joins the set: the fields an earlier set wrote on it, and the
 * ones that share a name with a field of the set's form (a duplicate of a
 * member brings the whole form with it), so the shopper is not asked twice.
 * Fields drawn on the product alone stay. Pure.
 *
 * @param array $template_fields the set's form: rows with name
 * @param array $fields          the product's rows: id, name, template_field_id
 * @return int[] ids of the product's fields to take off
 */
function pg_variant_set_form_replaced($template_fields, $fields)
{
    $names = array();

    foreach ($template_fields as $field) {
        $names[mb_strtolower(trim((string) $field['name']), 'UTF-8')] = true;
    }

    unset($names['']);
    $out = array();

    foreach ($fields as $field) {
        if (((int) $field['template_field_id'] !== 0) || isset($names[mb_strtolower(trim((string) $field['name']), 'UTF-8')])) {
            $out[] = (int) $field['id'];
        }
    }

    return $out;
}

/**
 * Writes the form of a variant set onto products that have just joined it.
 * The set's form is written on its members each time a field is changed, so
 * a variant added later was sold without it: the shopper was never asked.
 * Members that were there keep their rows, whose ids the open carts hold.
 * A set without a form of its own changes nothing.
 *
 * @param int   $group_id
 * @param array $product_ids the products that joined
 * @return int the products written
 */
function pg_variant_set_form_joined($group_id, $product_ids)
{
    $group_id = (int) $group_id;
    $product_ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids))));

    if (!$product_ids || !pg_variant_set_group_ids(array($group_id))) {
        return 0;
    }

    if (!function_exists('pg_pb_template_fields')) {
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }

    $template_fields = pg_pb_template_fields($group_id);

    if (!$template_fields) {
        return 0;
    }

    $group = db_item("SELECT form, form_name, form_label_column_width, form_quantity_type FROM product_groups WHERE id = '" . $group_id . "'");

    foreach ($product_ids as $product_id) {
        $replaced = pg_variant_set_form_replaced($template_fields, (array) db_items(
            "SELECT id, name, template_field_id FROM form_fields WHERE (form_type = 'product') AND (product_id = '" . $product_id . "')"));

        if ($replaced) {
            $in = implode(',', $replaced);
            db("DELETE FROM target_options WHERE trigger_form_field_id IN (" . $in . ")");
            db("DELETE FROM form_field_options WHERE form_field_id IN (" . $in . ")");
            db("DELETE FROM form_fields WHERE id IN (" . $in . ")");
        }

        $field_map = array();

        foreach ($template_fields as $field) {
            $field_map[(int) $field['id']] = pg_pb_insert_row('form_fields', pg_pb_copy_row($field, array(
                'form_type'         => 'product',
                'product_id'        => $product_id,
                'product_group_id'  => $group_id,
                'template_field_id' => (int) $field['id'],
                'user'              => defined('USER_ID') ? USER_ID : 0,
                'timestamp'         => time(),
            )));
        }

        pg_cf_copy_field_choices(array_keys($field_map), $field_map, array('product_id' => $product_id, 'product_group_id' => 0));

        pg_pb_update_row('products', array(
            'form'                    => $group['form'] ? '1' : '',
            'form_name'               => $group['form_name'],
            'form_label_column_width' => $group['form_label_column_width'],
            'form_quantity_type'      => $group['form_quantity_type'],
        ), 'id', $product_id);
    }

    return count($product_ids);
}

/**
 * pg_variant_set_form_joined() for one product whose group links were saved:
 * every group it is in now and was not in before.
 *
 * @param int   $product_id
 * @param array $groups_before its group ids before the save
 */
function pg_variant_set_form_joined_groups($product_id, $groups_before)
{
    $now = db_values("SELECT product_group FROM products_groups_xref WHERE product = '" . (int) $product_id . "'");

    foreach (array_diff(array_map('intval', (array) $now), array_map('intval', (array) $groups_before)) as $group_id) {
        pg_variant_set_form_joined($group_id, array($product_id));
    }
}
