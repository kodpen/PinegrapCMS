<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The later changes of a variant set: variants added to it or taken out, and
 * options added to an attribute it varies on, in one call. The Workspace's
 * variant_set update and POST /product-groups/variant-sets/{id} write
 * through pg_variant_change_write(). Words and ids are read as a new set's
 * are (variant_set_whole.php) and a variant fits the set as the product
 * screen holds it (variant_set_members.php). Taking a variant out removes its
 * link to the set and nothing else, as Edit Product Group does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most variants a set is given: what POST /product-groups/variant-sets
// makes one with.
define('PG_VARIANT_CHANGE_MAX', 250);

/**
 * The product columns every variant of a set shares, as the product screen
 * writes them (pg_pb_common_from_post()), in parts that only make sense
 * together: a custom form without its page is no setting. A variant's own
 * columns (SKU, price, stock, GTIN) and the form, which
 * pg_variant_set_form_joined() writes, are not among them.
 *
 * @return array each label, columns
 */
function pg_variant_change_columns()
{
    return array(
        array('label' => lang('Weight'), 'columns' => array('weight', 'primary_weight_points', 'secondary_weight_points')),
        array('label' => lang('Dimensions'), 'columns' => array('length', 'width', 'height', 'container_required')),
        array('label' => lang('Content'), 'columns' => array('content_amount', 'content_unit')),
        array('label' => lang('Shipping'), 'columns' => array('shippable', 'free_shipping', 'extra_shipping_cost', 'preparation_time', 'hs_code', 'origin_country')),
        array('label' => lang('Tax Rate'), 'columns' => array('taxable', 'tax_rate', 'tax_class', 'vat_exemption_code')),
        array('label' => lang('Paid on the customer\'s behalf'), 'columns' => array('on_behalf')),
        array('label' => lang('Compare-at price'), 'columns' => array('compare_at_price')),
        array('label' => lang('Brand'), 'columns' => array('brand')),
        array('label' => lang('MPN'), 'columns' => array('mpn')),
        array('label' => lang('Google Product Category'), 'columns' => array('google_product_category')),
        array('label' => lang('Keywords'), 'columns' => array('keywords')),
        array('label' => lang('Notes'), 'columns' => array('notes')),
        array('label' => lang('Code'), 'columns' => array('code')),
        array('label' => lang('Quantity'), 'columns' => array('selection_type', 'default_quantity', 'minimum_quantity', 'maximum_quantity', 'maximum_quantity_scope', 'maximum_quantity_days')),
        array('label' => lang('Backorder'), 'columns' => array('backorder', 'preorder', 'preorder_date', 'preorder_limit')),
        array('label' => lang('Out of Stock Message'), 'columns' => array('out_of_stock_message')),
        array('label' => lang('Recurring Payment'), 'columns' => array('recurring', 'recurring_schedule_editable_by_customer', 'number_of_payments', 'payment_period', 'start',
            'recurring_profile_disabled_perform_actions', 'recurring_profile_disabled_expire_membership', 'recurring_profile_disabled_revoke_private_access',
            'recurring_profile_disabled_email', 'recurring_profile_disabled_email_subject', 'recurring_profile_disabled_email_page_id', 'sage_group_id')),
        array('label' => lang('Access'), 'columns' => array('membership_renewal', 'grant_private_access', 'private_days', 'private_folder', 'access_when_paid', 'send_to_page')),
        array('label' => lang('Gift Card'), 'columns' => array('gift_card', 'gift_card_email_subject', 'gift_card_email_format', 'gift_card_email_body', 'gift_card_email_page_id')),
        array('label' => lang('Order Receipt'), 'columns' => array('order_receipt_message', 'order_receipt_bcc_email_address')),
        array('label' => lang('E-mail Page'), 'columns' => array('email_page', 'email_bcc')),
        array('label' => lang('Contact Group'), 'columns' => array('contact_group_id')),
        array('label' => lang('Required Product'), 'columns' => array('required_product')),
        array('label' => lang('Reward Points'), 'columns' => array('reward_points')),
        array('label' => lang('Commission'), 'columns' => array('commissionable', 'commission_rate_limit')),
        array('label' => lang('Tickets'), 'columns' => array('gives_tickets')),
        array('label' => lang('Proof'), 'columns' => array('proof_required')),
        array('label' => lang('Right of withdrawal'), 'columns' => array('withdrawal_exempt')),
        array('label' => lang('Custom Form'), 'columns' => array('submit_form', 'submit_form_custom_form_page_id', 'submit_form_create', 'submit_form_update',
            'submit_form_update_where_field', 'submit_form_update_where_value', 'submit_form_quantity_type')),
        array('label' => lang('Add Comment'), 'columns' => array('add_comment', 'add_comment_page_id', 'add_comment_name', 'add_comment_message', 'add_comment_only_for_submit_form_update')),
        array('label' => lang('Custom Fields'), 'columns' => array('custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4')),
    );
}

/**
 * What the variants of a set have alike, which a new one starts with. A part
 * they differ in is left out and named: which of them is meant is not
 * guessed. Pure.
 *
 * @param array $rows product rows
 * @return array common (column => value), unlike (labels of the parts left out)
 */
function pg_variant_change_shared($rows)
{
    $common = array();
    $unlike = array();

    foreach ($rows ? pg_variant_change_columns() : array() as $part) {
        $seen = array();

        foreach ($rows as $row) {
            $seen[json_encode(array_intersect_key($row, array_flip($part['columns'])))] = array_intersect_key($row, array_flip($part['columns']));
        }

        if (count($seen) === 1) {
            $common += reset($seen);
        } else {
            $unlike[] = $part['label'];
        }
    }

    return array('common' => $common, 'unlike' => $unlike);
}

/**
 * The base price and rules a set keeps, when its variants still follow them:
 * more than half have the price the rules give. Nothing changes the kept
 * rules when prices are changed later, and rules nobody follows any more
 * would sell the new variant at an old price. Pure.
 *
 * @param array $set rules (the stored set, base inside or beside), base, options, prices
 * @return array|null base, rules, follow (ids of the products that have the
 *                    rules' price)
 */
function pg_variant_change_rules($set)
{
    $rules = pg_variant_price_rules_normalize($set['rules'] ?? null);

    if (!$rules || !isset($set['base'])) {
        return null;
    }

    $follow = array();

    foreach ($set['options'] as $product_id => $options) {
        $priced = pg_variant_price_compute((int) $set['base'], $rules, $options);

        if (!$priced['too_large'] && ($priced['cents'] === (int) ($set['prices'][$product_id] ?? -1))) {
            $follow[] = $product_id;
        }
    }

    return (count($follow) * 2 > count($set['options'])) ? array('base' => (int) $set['base'], 'rules' => $rules, 'follow' => $follow) : null;
}

/**
 * One new variant's price in minor units: its own, else what the set's rules
 * give it. The variants that wear a priced option of the new one have to follow
 * the rules too: a price raised for one metal alone leaves most of the set on
 * its rules, and the new variant would be sold at that metal's old price. Pure.
 *
 * @param array      $row   name, price, price_manual
 * @param array      $pairs its attributes in ids
 * @param array      $axes  pg_variant_whole_resolve()
 * @param array      $set   the set as it is
 * @param array|null $rules pg_variant_change_rules()
 * @return array price, error
 */
function pg_variant_change_price($row, $pairs, $axes, $set, $rules)
{
    $fail = function ($error) {
        return array('price' => 0, 'error' => $error);
    };

    if (!empty($row['price_manual'])) {
        return pg_catalog_variant_set_minor_units($row['price']) ? array('price' => $row['price'], 'error' => '')
            : array('price' => 0, 'error' => $row['name'] . ': ' . lang('A price is a whole number of minor units, from 0 to 2147483647.'));
    }

    if (!$rules) {
        return $fail(lang(array('string' => '{var:1} needs a price: this variant set keeps no price rules its variants still follow.', 'vars' => array($row['name']))));
    }

    $choice = array_column($pairs, 'option_id', 'attribute_id');

    foreach ($rules['rules']['attributes'] as $rule) {
        $id = (int) $rule['attribute_id'];
        $worn = array_filter(array_merge(array_column($rule['options'], 'option_id'), array_column($set['options'], $id)));

        // An option neither priced nor worn yet would be sold at the base.
        if (isset($choice[$id]) && !in_array($choice[$id], $worn, true)) {
            return $fail(lang(array('string' => '{var:1} needs a price: the price rules of this variant set say nothing of {var:2}.', 'vars' => array($row['name'], $axes[$id]['title'] . ': ' . $axes[$id]['options'][$choice[$id]]))));
        }

        $wearers = array_keys(array_filter($set['options'], function ($worn_options) use ($id, $choice) {
            return isset($choice[$id], $worn_options[$id]) && ((int) $worn_options[$id] === (int) $choice[$id]);
        }));

        if ($wearers && (count(array_intersect($wearers, $rules['follow'])) * 2 <= count($wearers))) {
            return $fail(lang(array('string' => '{var:1} needs a price: the variants with {var:2} no longer have the price the rules of this set give.', 'vars' => array($row['name'], $axes[$id]['title'] . ': ' . $axes[$id]['options'][$choice[$id]]))));
        }
    }

    $priced = pg_variant_price_compute($rules['base'], $rules['rules'], $choice);

    return $priced['too_large'] ? $fail(lang(array('string' => 'The price rules give {var:1} a price that is too large.', 'vars' => array($row['name'])))) : array('price' => $priced['cents'], 'error' => '');
}

/**
 * A change held against the set as it is. Pure.
 *
 * @param array $change axes (pg_variant_whole_axes(): the options to add),
 *                      variants (rows with name, attributes, price,
 *                      price_manual), remove (product ids)
 * @param array $set    attributes (ids, in order), shop
 *                      (pg_variant_whole_shop()), options (product id =>
 *                      attribute id => option id), names, prices (product id
 *                      => ...), base and rules (kept with the group)
 * @return array pg_variant_whole_resolve() with prices (of the new variants,
 *               null for one that cannot be priced),
 *               remove (product id => SKU), total (variants after it)
 */
function pg_variant_change_resolve($change, $set)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $change += array('axes' => array(), 'variants' => array(), 'remove' => array());
    $error = '';
    $field = 'variants';
    $fail = function ($refusal, $where) use (&$error, &$field) {
        if ($error === '') {
            $error = $refusal;
            $field = $where;
        }
    };

    $remove = array();

    foreach ((array) $change['remove'] as $id) {
        if (isset($set['names'][(int) $id])) {
            $remove[(int) $id] = (string) $set['names'][(int) $id];
        } else {
            $fail(lang(array('string' => 'Product {var:1} is not a variant of this set.', 'vars' => array((int) $id))), 'remove');
        }
    }

    // Read inside the set's own attributes, so a word that is the label of
    // two attributes of the shop means the set's.
    $own = array_replace(array_flip($set['attributes']), array_intersect_key($set['shop'], array_flip($set['attributes'])));
    $own = array_filter($own, 'is_array');
    $axes = array();

    foreach ($own as $id => $attribute) {
        $axes[$id] = array('attribute_id' => $id, 'options' => array());
    }

    if (!$axes && ($change['axes'] || $change['variants'])) {
        $fail(lang('The variants of this set are told apart by no attribute: give them their attributes on the product screen first.'), 'variants');
    }

    $foreign = function ($side, $where) use ($own, $set, $fail) {
        $id = $side['attribute_id'] ?? 0;
        $found = $id ? (isset($own[$id]) ? array($id) : array()) : pg_variant_whole_named($side['attribute'], $own);

        if (!$found) {
            $fail(lang(array('string' => 'This variant set does not vary on {var:1}. Its attributes are: {var:2}.', 'vars' => array(
                $id ? trim(($set['shop'][$id]['title'] ?? '') . ' #' . $id) : $side['attribute'], implode(', ', array_column($own, 'title')),
            ))), $where);
        }

        return $found;
    };

    foreach ($change['axes'] as $one) {
        $found = $foreign($one, 'axes');

        if (count($found) === 1) {
            foreach ($one['options'] as $word) {
                if (!pg_variant_whole_match($word, $axes[$found[0]]['options'])) {
                    $axes[$found[0]]['options'][] = $word;
                }
            }
        }
    }

    foreach ($change['variants'] as $row) {
        foreach ($row['attributes'] as $pair) {
            $foreign($pair, 'variants');
        }
    }

    // Past a refusal the rest is still read, so that a card can be drawn.
    $plan = pg_variant_whole_resolve(array('axes' => array_values($axes), 'open' => true, 'variants' => $change['variants']), $own);

    if ($error === '') {
        $error = $plan['error'];
        $field = $plan['field'];
    }

    $left = array_diff_key($set['options'], $remove);
    $total = count(array_diff_key($set['names'], $remove)) + count($change['variants']);
    $made = array_filter(array_column($plan['axes'], 'made'));
    $rules = pg_variant_change_rules($set);
    $prices = array();

    foreach ($change['variants'] as $index => $row) {
        $fit = pg_variant_set_member_fit($plan['variants'][$index]['attributes'], $set['attributes'], $left);

        if (isset($fit['clash'])) {
            $fail(lang(array('string' => '{var:1} has the same options as {var:2}, a variant already in this set.', 'vars' => array($row['name'], $set['names'][$fit['clash']] ?? '#' . $fit['clash']))), 'variants');
        }

        // A change already made meets its own variants: they are priced all
        // the same, so that its card still tells what they cost. An option
        // that could not be read has no price.
        $pairs = $plan['variants'][$index]['attributes'];
        $priced = (count(array_filter(array_column($pairs, 'option_id'))) === count($row['attributes']))
            ? pg_variant_change_price($row, $pairs, $plan['axes'], $set, $rules)
            : array('price' => 0, 'error' => '?');
        $prices[] = ($priced['error'] === '') ? $priced['price'] : null;

        if (($error === '') && ($priced['error'] !== '')) {
            $error = $priced['error'];
            $field = 'variants';
        }
    }

    if (!$change['variants'] && !$remove && !$made) {
        $change['axes']
            ? $fail(lang('The attribute already has these options: add a variant that has one of them.'), 'axes')
            : $fail(lang('Name a variant to add, a variant to take out or an option to add.'), 'variants');
    }

    if ($total < 1) {
        $fail(lang('A variant set keeps at least one variant. To take all of them away, delete the product group.'), 'remove');
    }

    if ($change['variants'] && ($total > PG_VARIANT_CHANGE_MAX)) {
        $fail(lang(array('string' => 'A variant set holds at most {var:1} variants; with this change it would hold {var:2}.', 'vars' => array(PG_VARIANT_CHANGE_MAX, $total))), 'variants');
    }

    return array('error' => $error, 'field' => $field, 'prices' => $prices, 'remove' => $remove, 'total' => $total) + $plan;
}

/**
 * A set as it is now, for pg_variant_change_resolve(). Reads only.
 *
 * @param int   $group_id
 * @param array $change the options and variants whose words the shop is read for
 * @return array|null null when the group is not there or is no variant set;
 *                    else also group (its row) and rows (its products, by id)
 */
function pg_variant_change_set($group_id, $change = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $group_id = (int) $group_id;
    $group = db_item("SELECT * FROM product_groups WHERE id = '" . $group_id . "'");

    if (!is_array($group) || ($group['display_type'] !== 'select')) {
        return null;
    }

    $shape = pg_variant_set_shape($group_id);
    $rows = array();

    foreach ((array) db_items("SELECT products.* FROM products INNER JOIN products_groups_xref ON products_groups_xref.product = products.id
        WHERE products_groups_xref.product_group = '" . $group_id . "' ORDER BY products_groups_xref.sort_order, products.id") as $row) {
        $rows[(int) $row['id']] = $row;
    }

    // In the order the picker asks for them; a set that lists none varies on
    // what its variants have.
    $attributes = array_map('intval', (array) db_values("SELECT attribute_id FROM product_groups_attributes_xref WHERE product_group_id = '" . $group_id . "' ORDER BY sort_order, attribute_id"));
    $attributes = array_values(array_unique(array_intersect($attributes, pg_variant_set_axes($shape['attributes']))));

    foreach ($attributes ? array() : $shape['members'] as $options) {
        $attributes = array_values(array_unique(array_merge($attributes, array_keys($options))));
    }

    $sides = array();

    foreach ($attributes as $id) {
        $sides[] = array('attribute_id' => $id);
    }

    $kept = json_decode((string) ($group['variant_price_rules'] ?? ''), true);

    return array(
        'group'      => $group,
        'rows'       => $rows,
        'attributes' => $attributes,
        'shop'       => pg_variant_whole_shop(array('axes' => array_merge($sides, (array) ($change['axes'] ?? array())), 'variants' => (array) ($change['variants'] ?? array()))),
        'options'    => array_intersect_key($shape['members'], $rows),
        'names'      => array_column($rows, 'name', 'id'),
        'prices'     => array_map('intval', array_column($rows, 'price', 'id')),
        'base'       => is_array($kept) ? ($kept['base'] ?? null) : null,
        'rules'      => is_array($kept) ? $kept : null,
    );
}

/**
 * A change read whole against the set and the shop, with the first thing
 * that stops it. Reads only.
 *
 * @param int   $group_id
 * @param array $change see pg_variant_change_resolve(); variants with barcode
 * @return array pg_variant_change_resolve() with code (404 for a group that
 *               is no variant set, 409 for a name that is taken, else 422),
 *               set (pg_variant_change_set()), shared (pg_variant_change_shared()),
 *               parent_id and parent_name for pg_variant_whole_make()
 */
function pg_variant_change_plan($group_id, $change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $set = pg_variant_change_set($group_id, $change);

    if ($set === null) {
        return array('error' => lang('This product group is not a variant set.'), 'field' => 'id', 'code' => 404, 'axes' => array(), 'variants' => array(), 'prices' => array(), 'remove' => array(), 'total' => 0,
            'set' => null, 'shared' => array('common' => array(), 'unlike' => array()), 'parent_id' => 0, 'parent_name' => '');
    }

    $plan = pg_variant_change_resolve($change, $set) + array('code' => 422, 'set' => $set, 'parent_id' => (int) $set['group']['parent_id'], 'parent_name' => '');
    $problem = ($plan['error'] === '') ? pg_variant_whole_row_problem((array) ($change['variants'] ?? array())) : null;

    if ($problem) {
        $plan = array('error' => $problem['message'], 'field' => 'variants', 'code' => $problem['code']) + $plan;
    }

    // The ones that stay say what a new one is like; replaced whole, the ones
    // that go do.
    $like = array_diff_key($set['rows'], $plan['remove']);
    $like = $like ? $like : $set['rows'];
    $plan['shared'] = empty($change['variants']) ? array('common' => array(), 'unlike' => array()) : pg_variant_change_shared($like);

    // The custom form's answers are rows of their own; without them the
    // setting would write an empty record.
    $plan['shared']['submit_form'] = array();

    if (!empty($plan['shared']['common']['submit_form'])) {
        $answers = array_fill_keys(array_keys($like), array());

        foreach ((array) db_items("SELECT product_id, action, form_field_id, value FROM product_submit_form_fields WHERE product_id IN (" . implode(',', array_keys($like)) . ") ORDER BY id") as $row) {
            $answers[(int) $row['product_id']][] = array($row['action'], $row['form_field_id'], $row['value']);
        }

        if (count(array_unique(array_map('json_encode', $answers))) === 1) {
            $plan['shared']['submit_form'] = pg_variant_change_submit_form(reset($answers), $plan['shared']['common']['submit_form_custom_form_page_id']);
        } else {
            foreach (pg_variant_change_columns() as $part) {
                if (in_array('submit_form', $part['columns'], true)) {
                    $plan['shared']['common'] = array_diff_key($plan['shared']['common'], array_flip($part['columns']));
                    $plan['shared']['unlike'][] = $part['label'];
                }
            }
        }
    }

    // A part the change names itself is no longer open.
    $named = array();

    foreach (array('weight' => 'Weight', 'length' => 'Dimensions', 'width' => 'Dimensions', 'height' => 'Dimensions') as $measure => $label) {
        if (isset($change['measures'][$measure])) {
            $named[] = lang($label);
        }
    }

    $plan['shared']['unlike'] = array_values(array_diff($plan['shared']['unlike'], $named));

    return $plan;
}

/**
 * The answers a variant writes on its custom form, as the product screen
 * posts them (pg_pb_save_submit_form_fields()). Pure.
 *
 * @param array $answers each action (create or update), form field id, value
 * @param int   $page_id the custom form's page
 * @return array
 */
function pg_variant_change_submit_form($answers, $page_id)
{
    $posted = array('submit_form_custom_form_page_id' => $page_id);
    $last = array('create' => 0, 'update' => 0);

    foreach ($answers as $answer) {
        $number = isset($last[$answer[0]]) ? ++$last[$answer[0]] : 0;

        if ($number) {
            $posted['submit_form_' . $answer[0] . '_field_' . $number . '_form_field_id'] = $answer[1];
            $posted['submit_form_' . $answer[0] . '_field_' . $number . '_value'] = $answer[2];
        }
    }

    return $posted + array('last_submit_form_create_field_number' => $last['create'], 'last_submit_form_update_field_number' => $last['update']);
}

/**
 * The new variants in the shape pg_catalog_variant_set_product() writes,
 * dressed as the ones in the set: the columns and texts they have alike, the
 * set's pictures for one without its own, their shipping zones. A new
 * variant that says nothing of its stock is out of stock where the others
 * keep one, never sold without a limit.
 *
 * @param array $plan     pg_variant_change_plan()
 * @param array $change   the change; measures (weight, length, width, height)
 *                        stand before what the variants have alike
 * @param array $defaults the row a new product starts from
 * @return array see pg_catalog_variant_set_create()
 */
function pg_variant_change_data($plan, $change, $defaults)
{
    $set = $plan['set'];
    $group = $set['group'];
    $rows = array_diff_key($set['rows'], $plan['remove']);
    $rows = $rows ? $rows : $set['rows'];
    $alike = function ($column) use ($rows, $group) {
        $values = array_unique(array_map('strval', array_column($rows, $column)));

        return (count($values) === 1) ? reset($values) : (string) ($group[$column] ?? '');
    };

    $zones = array_fill_keys(array_keys($rows), array());

    foreach ((array) db_items("SELECT product_id, zone_id FROM products_zones_xref WHERE product_id IN (" . implode(',', array_keys($rows)) . ") ORDER BY zone_id") as $row) {
        $zones[(int) $row['product_id']][] = (int) $row['zone_id'];
    }

    $images = array_merge(array((string) $group['image_name']), (array) db_values("SELECT file_name FROM product_groups_images_xref WHERE product_group = '" . (int) $group['id'] . "'"));
    $keeps_stock = !in_array(0, array_map('intval', array_column($rows, 'inventory')), true);
    $variants = array();

    foreach ($change['variants'] as $index => $row) {
        if ($keeps_stock && empty($row['stock_given'])) {
            $row = array('inventory' => '1') + $row;
        }

        $variants[] = array('price' => $plan['prices'][$index], 'price_manual' => true) + $row;
    }

    return array(
        'name'              => (string) $group['name'],
        'short_description' => (string) $group['short_description'],
        'full_description'  => $alike('full_description'),
        'details'           => $alike('details'),
        'title'             => $alike('title'),
        'meta_description'  => $alike('meta_description'),
        'images'            => array_values(array_unique(array_filter($images))),
        'zone_ids'          => (count(array_unique(array_map('json_encode', $zones))) === 1) ? reset($zones) : null,
        'common'            => array('enabled' => ($alike('enabled') === '1') ? '1' : '0') + (array) ($change['measures'] ?? array()) + $plan['shared']['common'] + $defaults,
        'variants'          => $variants,
    );
}

/**
 * Writes a change of a variant set: read once more behind the lock a new set
 * is written behind, then the options, the new variants and the links that
 * go, in one transaction. After it the group is stamped, the marketplaces
 * hear of every product concerned and the search clouds are built again;
 * the audit, the log and the announcements are the caller's.
 *
 * @param int   $group_id
 * @param array $change   see pg_variant_change_plan() and pg_variant_change_data()
 * @param array $defaults the row a new product starts from
 * @param int   $user_id
 * @param array $opts     price_source; api (the clouds are read as the API reads)
 * @return array error, field, code; added (product ids), removed (product id
 *               => SKU), plan
 */
function pg_variant_change_write($group_id, $change, $defaults, $user_id, $opts = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $group_id = (int) $group_id;
    $lock = "CONCAT('pg_variant_whole_', MD5(DATABASE()))";
    $none = array('error' => '', 'field' => 'variants', 'code' => 409, 'added' => array(), 'removed' => array(), 'plan' => null);

    if (!function_exists('pg_pb_create_product')) {
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 15)") !== 1) {
        return array('error' => lang('Another variant set is being written. Please try again.')) + $none;
    }

    $several_locked = pg_product_attribute_several_ready() && pg_product_attribute_several_lock();

    if ($several_locked) {
        pg_product_attribute_several_ids(true);
    }

    $plan = pg_variant_change_plan($group_id, $change);
    $out = array('error' => $plan['error'], 'field' => $plan['field'], 'code' => $plan['code'], 'removed' => $plan['remove'], 'plan' => $plan) + $none;

    if ($plan['error'] === '') {
        $data = pg_variant_whole_titles(pg_variant_change_data($plan, $change + array('variants' => array()), $defaults), $plan);

        db("START TRANSACTION");

        $made = pg_variant_whole_make($plan, (int) $user_id, true);

        foreach ($made ? $data['variants'] : array() as $index => $variant) {
            $built = pg_catalog_variant_set_product($data, array('attributes' => $made['variants'][$index]['attributes']) + $variant, $group_id, null);
            $built['product']['user'] = (int) $user_id;
            $built['relations']['submit_form'] = $plan['shared']['submit_form'];
            $built['relations'] += isset($opts['price_source']) ? array('price_source' => $opts['price_source']) : array();

            $product_id = (int) pg_pb_create_product($built['product'], $built['relations']);

            if ($product_id <= 0) {
                $made = null;
                break;
            }

            pg_pb_apply_barcode($product_id, $variant['barcode'] ?? '', false);
            $out['added'][] = $product_id;
        }

        if ($made) {
            pg_variant_set_form_joined($group_id, $out['added']);

            if ($plan['remove']) {
                db("DELETE FROM products_groups_xref WHERE product_group = '" . $group_id . "' AND product IN (" . implode(',', array_keys($plan['remove'])) . ")");
            }

            db("UPDATE product_groups SET user = '" . (int) $user_id . "', timestamp = UNIX_TIMESTAMP() WHERE id = '" . $group_id . "'");
            db("COMMIT");
        } else {
            db("ROLLBACK");
            $out = array('error' => lang('The variant set could not be changed.'), 'code' => 500) + $none;
        }
    }

    if ($several_locked) {
        pg_product_attribute_several_unlock();
    }

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    if ($out['error'] === '') {
        pg_marketplace_products_changed(array_merge($out['added'], array_keys($plan['remove'])));
        pg_catalog_group_clouds($group_id, false, empty($opts['api']) ? array() : array('api' => true));
    }

    return $out;
}

/**
 * What a person or an integration is told beside a change: what taking a
 * variant out leaves, and what a new variant did not take over. Pure.
 *
 * @param array $plan pg_variant_change_plan()
 * @return array sentences
 */
function pg_variant_change_notes($plan)
{
    $notes = array();

    if ($plan['remove']) {
        $notes[] = lang(array(
            'string' => 'Taken out of the set only: {var:1}. The product stays, with its stock, its orders, its marketplace listings and the carts that hold it, and can still be bought at its own address while it is on sale.',
            'vars'   => array(implode(', ', $plan['remove'])),
        ));
    }

    if ($plan['shared']['unlike']) {
        $notes[] = lang(array(
            'string' => 'The variants of this set differ in: {var:1}. A new variant starts without them; set them on the product.',
            'vars'   => array(implode(', ', $plan['shared']['unlike'])),
        ));
    }

    return $notes;
}
