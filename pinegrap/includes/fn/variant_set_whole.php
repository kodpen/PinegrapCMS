<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A variant set made whole in one request: its axes, their options and its
 * category named by their words, found when the shop has them and made with
 * the set when it has not. POST /product-groups/variant-sets and the
 * Workspace's change kind variant_set read, check and write a set through
 * these functions; the rows themselves are written by
 * pg_catalog_variant_set_create() (includes/fn/ecommerce.php).
 *
 * Until it is made, a new attribute or option carries a stand-in id from
 * PG_VARIANT_WHOLE_NEW up, so the price rules, the combinations and the card
 * read a new axis as they read a stored one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attributes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');

if (!defined('PG_VARIANT_WHOLE_NEW')) {
    define('PG_VARIANT_WHOLE_NEW', 2000000000);
}

/**
 * A word as it is stored: spaces of any kind made one, none at the ends.
 *
 * @param mixed $raw
 * @return string '' for anything that is not text
 */
function pg_variant_whole_text($raw)
{
    if (!is_string($raw) && !is_int($raw) && !is_float($raw)) {
        return '';
    }

    $text = (string) $raw;

    // A name typed on a Mac may come as letter and accent apart.
    if (class_exists('Normalizer')) {
        $text = (string) (Normalizer::normalize($text, Normalizer::FORM_C) ?: $text);
    }

    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/**
 * What a word is compared by: small letters both ways a capital I is meant
 * (pg_product_attribute_form_label_keys()), the German ß as ss, and no colon
 * at the end, which a label written for a form carries ("Colour:"). Two
 * words are one when they share a key.
 *
 * @param string $text
 * @return string[]
 */
function pg_variant_whole_keys($text)
{
    $text = rtrim(str_replace(array('ß', 'ẞ'), 'ss', pg_variant_whole_text($text)), ': ');

    return pg_product_attribute_form_label_keys($text);
}

/**
 * The entries a word names among $texts: the ones spelled the same, else
 * the ones that read the same.
 *
 * @param string $word
 * @param array  $texts key => text
 * @return array the keys
 */
function pg_variant_whole_match($word, $texts)
{
    $exact = array_keys($texts, $word, true);

    if ($exact) {
        return $exact;
    }

    $keys = pg_variant_whole_keys($word);
    $found = array();

    foreach ($texts as $key => $text) {
        if (((string) $text !== '') && array_intersect($keys, pg_variant_whole_keys($text))) {
            $found[] = $key;
        }
    }

    return $found;
}

/**
 * One side of an axis as sent, by its id or by its word.
 *
 * @param array  $entry
 * @param string $name    attribute or option
 * @param int    $longest
 * @return array|null name_id => int, or name => text; null when neither is there
 */
function pg_variant_whole_side($entry, $name, $longest)
{
    $id = $entry[$name . '_id'] ?? null;

    // A whole number from JSON or a numeric text: 12.7 is no id, never 12.
    if ((is_int($id) || is_float($id) || is_string($id)) && ((string) (int) $id === trim((string) $id)) && ((int) $id > 0)
        && ((int) $id < PG_VARIANT_WHOLE_NEW)) {
        return array($name . '_id' => (int) $id);
    }

    $text = pg_variant_whole_text($entry[$name] ?? '');

    return (($text !== '') && (mb_strlen($text) <= $longest)) ? array($name => $text) : null;
}

/**
 * A variant's options in one shape, each {attribute_id or attribute,
 * option_id or option}.
 *
 * @param mixed $raw
 * @return array|null null when one is not a pair, an attribute is there
 *                    twice, or there is none
 */
function pg_variant_whole_pairs($raw)
{
    $pairs = array();
    $seen = array();

    foreach (is_array($raw) ? $raw : array() as $entry) {
        $attribute = is_array($entry) ? pg_variant_whole_side($entry, 'attribute', 100) : null;
        $option = is_array($entry) ? pg_variant_whole_side($entry, 'option', 255) : null;

        if (($attribute === null) || ($option === null)) {
            return null;
        }

        $keys = isset($attribute['attribute_id']) ? array('#' . $attribute['attribute_id']) : pg_variant_whole_keys($attribute['attribute']);

        if (array_intersect($keys, $seen)) {
            return null;
        }

        $seen = array_merge($seen, $keys);
        $pairs[] = $attribute + $option;
    }

    return $pairs ? $pairs : null;
}

/**
 * The axes of a set in one shape: each {attribute_id or name} and its
 * options' words, in order.
 *
 * @param mixed $raw
 * @return array|null null when it is not a list of those, or names an axis
 *                    or an option twice
 */
function pg_variant_whole_axes($raw)
{
    if (!is_array($raw) || (count($raw) > 20)) {
        return null;
    }

    $axes = array();
    $seen = array();

    foreach ($raw as $entry) {
        if (!is_array($entry) || !is_array($entry['options'] ?? array()) || (count($entry['options'] ?? array()) > 250)) {
            return null;
        }

        $axis = pg_variant_whole_side(array('attribute' => $entry['name'] ?? ($entry['attribute'] ?? '')) + $entry, 'attribute', 100);

        $keys = ($axis === null) ? array() : (isset($axis['attribute']) ? pg_variant_whole_keys($axis['attribute']) : array('#' . $axis['attribute_id']));

        if (!$keys || array_intersect($keys, $seen)) {
            return null;
        }

        $seen = array_merge($seen, $keys);
        $axis['options'] = array();

        foreach ($entry['options'] ?? array() as $option) {
            $option = pg_variant_whole_side(array('option' => is_array($option) ? ($option['label'] ?? '') : $option), 'option', 255);

            if (($option === null) || pg_variant_whole_match($option['option'], $axis['options'])) {
                return null;
            }

            $axis['options'][] = $option['option'];
        }

        $axes[] = $axis;
    }

    return $axes;
}

/**
 * Price rules in the catalogue's canonical shape
 * (pg_variant_price_rules_normalize()), an attribute or an option named by
 * its word kept by its word.
 *
 * @param array $raw
 * @return array|null the attributes; null when the set of rules cannot be used
 */
function pg_variant_whole_rules($raw)
{
    $words = array('attribute' => array(), 'option' => array());
    $stand_in = function ($name, $entry, $within, $longest) use (&$words) {
        $side = is_array($entry) ? pg_variant_whole_side($entry, $name, $longest) : null;

        if (($side === null) || isset($side[$name . '_id'])) {
            return $side[$name . '_id'] ?? 0;
        }

        $near = array();

        foreach ($words[$name] as $id => $word) {
            if ($word[0] === $within) {
                $near[$id] = $word[1];
            }
        }

        $found = pg_variant_whole_match($side[$name], $near);

        if ($found) {
            return $found[0];
        }

        $id = PG_VARIANT_WHOLE_NEW + count($words[$name]);
        $words[$name][$id] = array($within, $side[$name]);

        return $id;
    };

    $rules = array();

    foreach ($raw as $rule) {
        if (!is_array($rule)) {
            return null;
        }

        $attribute_id = $stand_in('attribute', $rule, 0, 100);
        $options = array();

        foreach (is_array($rule['options'] ?? null) ? $rule['options'] : array() as $option) {
            if (is_array($option)) {
                $options[] = array('option_id' => $stand_in('option', $option, $attribute_id, 255)) + $option;
            }
        }

        $rules[] = array('attribute_id' => $attribute_id, 'options' => $options) + $rule;
    }

    $sent = $rules;
    $rules = pg_variant_price_rules_normalize(array('attributes' => $rules));

    // The normaliser leaves out an option whose value its mode cannot use,
    // and the variant would be priced as if it had no rule.
    if (!$rules || (array_map('count', array_column($rules['attributes'], 'options')) !== array_map('count', array_column($sent, 'options')))) {
        return null;
    }

    $back = function ($name, $entry) use ($words) {
        $id = $entry[$name . '_id'];

        return isset($words[$name][$id]) ? array($name => $words[$name][$id][1]) + array_diff_key($entry, array($name . '_id' => 0)) : $entry;
    };

    foreach ($rules['attributes'] as $key => $rule) {
        foreach ($rule['options'] as $index => $option) {
            $rule['options'][$index] = $back('option', $option);
        }

        $rules['attributes'][$key] = $back('attribute', $rule);
    }

    return $rules['attributes'];
}

/**
 * What the shop has of the words and ids a set names.
 *
 * @param array $set axes, variants (each with its attributes), price_rules
 * @return array attribute id => id, name, label, title, options (id => label)
 */
function pg_variant_whole_shop($set)
{
    $shop = array();

    foreach ((array) db_items("SELECT id, name, label FROM product_attributes ORDER BY id") as $row) {
        $shop[(int) $row['id']] = array(
            'id' => (int) $row['id'], 'name' => (string) $row['name'], 'label' => (string) $row['label'],
            'title' => rtrim(pg_product_attribute_title($row['label'], $row['name']), ': '), 'options' => array(),
        );
    }

    $sides = array_merge((array) ($set['axes'] ?? array()), (array) ($set['price_rules'] ?? array()));

    foreach ((array) ($set['variants'] ?? array()) as $row) {
        $sides = array_merge($sides, (array) $row['attributes']);
    }

    $wanted = array();

    foreach (array_unique(array_filter(array_column($sides, 'attribute'))) as $word) {
        $found = pg_variant_whole_named($word, $shop);

        // A name the table's own comparison calls taken cannot be made again.
        if (!$found && ($taken = pg_product_attribute_name_taken($word)) && isset($shop[$taken])) {
            $shop[$taken]['also'][] = $word;
            $found = array($taken);
        }

        $wanted = array_merge($wanted, $found);
    }

    $wanted = array_intersect(array_unique(array_merge($wanted, array_map('intval', array_column($sides, 'attribute_id')))), array_keys($shop));

    if ($wanted) {
        foreach ((array) db_items("SELECT id, product_attribute_id, label FROM product_attribute_options
            WHERE product_attribute_id IN (" . implode(',', $wanted) . ") ORDER BY sort_order, id") as $row) {
            $shop[(int) $row['product_attribute_id']]['options'][(int) $row['id']] = (string) $row['label'];
        }
    }

    return $shop;
}

/**
 * The attributes a word names: by name, which is the attribute's code, else
 * by the label the shop shows.
 *
 * @param string $word
 * @param array  $shop pg_variant_whole_shop()
 * @return int[]
 */
function pg_variant_whole_named($word, $shop)
{
    $names = array();
    $labels = array();

    foreach ($shop as $id => $attribute) {
        if (in_array($word, $attribute['also'] ?? array(), true)) {
            return array($id);
        }

        $names[$id] = $attribute['name'];
        $labels[$id] = $attribute['label'];
    }

    $found = pg_variant_whole_match($word, $names);

    return $found ? $found : pg_variant_whole_match($word, $labels);
}

/**
 * A set's words turned into ids against what the shop has. Pure. The first
 * thing wrong is the error; the rest is still read as well as it can be, so
 * a card whose attribute has gone since can be drawn.
 *
 * @param array $set  axes, variants (name and attributes each), price_rules;
 *                    open: the options an axis lists are not all it has, as
 *                    when options are added to a set that is there
 * @param array $shop pg_variant_whole_shop()
 * @return array error ('' or the sentence), field; axes (id => id, title,
 *               new, options: id => label, new: option ids); variants, each
 *               row's attributes in ids in the axes' order; price_rules in ids
 */
function pg_variant_whole_resolve($set, $shop)
{
    $axes = array();
    $error = '';
    $field = 'variants';
    $next = PG_VARIANT_WHOLE_NEW;
    $fail = function ($string, $vars, $where = 'variants') use (&$error, &$field) {
        if ($error === '') {
            $error = lang(array('string' => $string, 'vars' => $vars));
            $field = $where;
        }
    };

    // An attribute's axis by id or word; with $make a word the shop has not
    // starts one.
    $axis = function ($side, $make, $where) use (&$axes, &$next, $shop, $fail) {
        $id = $side['attribute_id'] ?? 0;

        if (!$id) {
            $new = array();

            foreach ($axes as $key => $one) {
                if ($one['new']) {
                    $new[$key] = $one['title'];
                }
            }

            $found = pg_variant_whole_named($side['attribute'], $shop);
            $found = $found ? $found : pg_variant_whole_match($side['attribute'], $new);

            if (count($found) > 1) {
                $fail('More than one attribute reads {var:1} (ids {var:2}): name it by its attribute_id.', array($side['attribute'], implode(', ', $found)), $where);
            }

            $id = $found ? $found[0] : 0;
        }

        if ($id && isset($axes[$id])) {
            return $id;
        }

        if (!$make) {
            return $id;
        }

        $new = !$id;
        $id = $id ? $id : $next++;
        $axes[$id] = array(
            'id' => $id, 'title' => $new ? rtrim($side['attribute'], ': ') : ($shop[$id]['title'] ?? '#' . $id), 'new' => $new,
            'options' => $shop[$id]['options'] ?? array(), 'made' => array(), 'order' => array(),
        );

        return $id;
    };

    $option = function ($id, $side, $make, $where) use (&$axes, &$next, $fail) {
        if (isset($side['option_id'])) {
            if (!isset($axes[$id]['options'][$side['option_id']])) {
                $fail('Option {var:1} does not belong to attribute {var:2}.', array($side['option_id'], ($id < PG_VARIANT_WHOLE_NEW) ? $id : $axes[$id]['title']), $where);
                $axes[$id]['options'][$side['option_id']] = '#' . $side['option_id'];
            }

            return $side['option_id'];
        }

        $found = pg_variant_whole_match($side['option'], $axes[$id]['options']);

        if ($found) {
            return $found[0];
        }

        if (!$make) {
            return 0;
        }

        $axes[$id]['options'][$next] = $side['option'];
        $axes[$id]['made'][] = $next;

        return $next++;
    };

    $given = array_values((array) ($set['axes'] ?? array()));

    foreach ($given as $one) {
        if (isset($one['attribute_id']) && !isset($shop[$one['attribute_id']])) {
            $fail('There is no attribute with the id {var:1}.', array($one['attribute_id']), 'axes');
        }

        $id = $axis($one, true, 'axes');

        foreach ($one['options'] as $word) {
            $axes[$id]['order'][] = $option($id, array('option' => $word), true, 'axes');
        }
    }

    $allowed = $given ? array_keys($axes) : array();
    $variants = array();

    foreach ((array) ($set['variants'] ?? array()) as $row) {
        $chosen = array();

        foreach ($row['attributes'] as $pair) {
            $id = $axis($pair, true, 'variants');

            if ($given && !in_array($id, $allowed, true)) {
                $fail('The variant {var:1} names {var:2}, which is not among the axes.', array($row['name'], $axes[$id]['title']));
            }

            if (isset($chosen[$id])) {
                $fail('The variant {var:1} names the attribute {var:2} twice.', array($row['name'], $axes[$id]['title']));
            }

            $option_id = $option($id, $pair, true, 'variants');

            if (empty($set['open']) && !empty($axes[$id]['order']) && !in_array($option_id, $axes[$id]['order'], true)) {
                $fail('The variant {var:1} names {var:2}, which is not among the axes.', array($row['name'], $axes[$id]['title'] . ': ' . $axes[$id]['options'][$option_id]));
            }

            $chosen[$id] = array('attribute_id' => $id, 'option_id' => $option_id);
        }

        $variants[] = $chosen;
    }

    foreach ($variants as $key => $chosen) {
        $variants[$key] = array('name' => (string) ($set['variants'][$key]['name'] ?? ''), 'attributes' => array_values(array_intersect_key(array_replace(array_intersect_key($axes, $chosen), $chosen), $chosen)));
    }

    $problem = pg_variant_whole_rows_problem($variants, $allowed);

    if ($problem && ($problem['kind'] === 'missing')) {
        $fail('The variant {var:1} leaves out attribute {var:2}: every variant names one option of each attribute the set varies on.', array($problem['sku'], $axes[$problem['attribute_id']]['title']));
    } elseif ($problem) {
        $fail('The variants {var:1} and {var:2} have the same options: the shop could not tell them apart.', array($problem['other'], $problem['sku']));
    }

    $rules = array();

    foreach ((array) ($set['price_rules'] ?? array()) as $rule) {
        $id = $axis($rule, false, 'price_rules');

        // Rules on an attribute no variant has price nothing; by its id one
        // of the shop's is let through, as the product screen lets it.
        if (!isset($axes[$id]) && isset($shop[$id]) && isset($rule['attribute_id'])) {
            $axes[$id] = array('options' => $shop[$id]['options'], 'title' => $shop[$id]['title'], 'spare' => true);
        }

        foreach (isset($axes[$id]) ? $rule['options'] : array() as $index => $one) {
            $option_id = $option($id, $one, false, 'price_rules');

            if (!$option_id) {
                $fail('The price rules name {var:1}, which no variant has.', array($axes[$id]['title'] . ': ' . $one['option']), 'price_rules');
            }

            $rule['options'][$index] = array('option_id' => $option_id) + $one;
            unset($rule['options'][$index]['option']);
        }

        if (!isset($axes[$id])) {
            $fail('The price rules name {var:1}, which no variant has.', array($rule['attribute'] ?? '#' . $rule['attribute_id']), 'price_rules');
            continue;
        }

        unset($rule['attribute']);
        $rules[] = array('attribute_id' => $id) + $rule;
    }

    $asked = count($rules);
    $rules = pg_variant_price_rules_normalize(array('attributes' => $rules));

    if ($asked && (!$rules || (count($rules['attributes']) !== $asked))) {
        $fail('The price rules do not describe this shop\'s options: at most one attribute sets the price, and every option belongs to its attribute.', array(), 'price_rules');
    }

    $axes = array_filter($axes, function ($one) {
        return empty($one['spare']);
    });

    return array('error' => $error, 'field' => $field, 'axes' => $axes, 'variants' => $variants, 'price_rules' => $rules ? $rules['attributes'] : array());
}

/**
 * The variant rows held against each other, as the product screen's matrix
 * gives them and its member check (pg_pb_variant_set_clash()) keeps them:
 * every row names one option of each attribute any row names, and no two rows
 * hold the same combination. The storefront picker asks for one option of
 * every attribute, so a row short of one can never be picked, and of two rows
 * with one combination only the first is ever bought. Pure.
 *
 * @param array $rows          name, attributes (attribute_id, option_id) each
 * @param int[] $attribute_ids attributes every row needs beside those the rows name
 * @return array|null the first problem: kind (missing or clash), sku (the
 *                    row), other (the earlier row of the same combination),
 *                    attribute_id (the one left out)
 */
function pg_variant_whole_rows_problem($rows, $attribute_ids = array())
{
    $axes = array_fill_keys($attribute_ids, true);
    $seen = array();

    foreach ($rows as $row) {
        $axes += array_fill_keys(array_map('intval', array_column($row['attributes'], 'attribute_id')), true);
    }

    foreach ($rows as $row) {
        $combination = array();

        foreach ($row['attributes'] as $pair) {
            $combination[(int) $pair['attribute_id']] = (int) $pair['option_id'];
        }

        foreach (array_keys($axes) as $attribute_id) {
            if (!isset($combination[$attribute_id])) {
                return array('kind' => 'missing', 'sku' => (string) $row['name'], 'other' => '', 'attribute_id' => $attribute_id);
            }
        }

        ksort($combination);
        $key = json_encode($combination);

        if (isset($seen[$key])) {
            return array('kind' => 'clash', 'sku' => (string) $row['name'], 'other' => $seen[$key], 'attribute_id' => 0);
        }

        $seen[$key] = (string) $row['name'];
    }

    return null;
}

/**
 * The group a category's name means: a group that is no variant set, called
 * so by its short description or its name.
 *
 * @param string $name
 * @return array id (0: none, it is made), error
 */
function pg_variant_whole_category($name)
{
    $words = array($name, mb_strtoupper($name, 'UTF-8'));

    foreach (pg_variant_whole_keys($name) as $key) {
        $words[] = $key;
    }

    $in = "('" . implode("', '", array_map('e', array_unique($words))) . "')";
    $texts = array();
    $same = array();

    foreach ((array) db_items("SELECT id, name, short_description,
            ((name = '" . e($name) . "') OR (short_description = '" . e($name) . "')) AS same
        FROM product_groups
        WHERE (display_type <> 'select') AND ((short_description IN " . $in . ") OR (name IN " . $in . "))" . pg_catalog_bin_live_sql('product_groups') . "
        ORDER BY id") as $row) {
        $texts[$row['id'] . ' s'] = (string) $row['short_description'];
        $texts[$row['id'] . ' n'] = (string) $row['name'];

        if ($row['same']) {
            $same[] = (int) $row['id'];
        }
    }

    $found = array_values(array_unique(array_map('intval', pg_variant_whole_match($name, $texts))));
    $found = $found ? $found : $same;

    if (count($found) > 1) {
        return array('id' => 0, 'error' => lang(array(
            'string' => 'More than one product group is called {var:1} (ids {var:2}): name it by parent_id.',
            'vars'   => array($name, implode(', ', $found)),
        )));
    }

    return array('id' => $found ? $found[0] : 0, 'error' => '');
}

/**
 * What stops one variant from being written: its SKU, or its barcode, held
 * by another product or given to two variants, or a barcode the site cannot
 * keep. Each sentence names the variant.
 *
 * @param array $rows name, barcode each
 * @return array|null message, code (409 for a name that is taken, else 422)
 */
function pg_variant_whole_row_problem($rows)
{
    $barcodes = array();
    $skus = array();

    foreach ($rows as $row) {
        $skus[mb_strtolower($row['name'], 'UTF-8')] = $row['name'];
    }

    foreach ($rows as $row) {
        $holder = pg_product_name_holder($row['name']);

        if ($holder) {
            return array('code' => 409, 'message' => empty($holder['barcode'])
                ? lang(array('string' => 'A product with the name {var:1} already exists (id {var:2}).', 'vars' => array($row['name'], (int) $holder['id'])))
                : pg_product_name_taken_text($row['name'], $holder));
        }

        $barcode = (string) ($row['barcode'] ?? '');

        if ($barcode === '') {
            continue;
        }

        $type = defined('BARCODE_DEFAULT_TYPE') ? BARCODE_DEFAULT_TYPE : 'CODE128';
        $why = '';

        if (!defined('BARCODE_ENABLED') || !BARCODE_ENABLED) {
            $why = lang('Barcodes are switched off on this site.');
        } elseif (!pg_barcode_matches_format($barcode, $type)) {
            $why = lang(array('string' => 'The barcode does not match the site\'s barcode format ({var:1}).', 'vars' => array($type)));
        } elseif (isset($barcodes[mb_strtolower($barcode, 'UTF-8')])) {
            $why = lang(array('string' => 'The variant {var:1} has the same barcode.', 'vars' => array($barcodes[mb_strtolower($barcode, 'UTF-8')])));
        } elseif (db_value("SELECT product_id FROM product_barcodes WHERE barcode = '" . e($barcode) . "' LIMIT 1")) {
            $why = lang('Another product already carries this barcode.');
        } elseif (($holder = pg_product_name_holder($barcode, 0, false))) {
            $why = pg_barcode_code_taken_text($barcode, $holder);
        } elseif (isset($skus[mb_strtolower($barcode, 'UTF-8')]) && (strcasecmp($barcode, $row['name']) !== 0)) {
            // A scan reads a barcode before a product code.
            $why = pg_barcode_code_taken_text($barcode, array('id' => 0, 'name' => $skus[mb_strtolower($barcode, 'UTF-8')], 'short_description' => $skus[mb_strtolower($barcode, 'UTF-8')]));
        }

        if ($why !== '') {
            return array('code' => 422, 'message' => $row['name'] . ': ' . $why);
        }

        $barcodes[mb_strtolower($barcode, 'UTF-8')] = $row['name'];
    }

    return null;
}

/**
 * A set read whole against the shop: its words in ids, its category, and
 * the first thing that stops it. Reads only.
 *
 * @param array $set name (the set's own), parent_id, parent_name, axes,
 *                   variants (name, attributes, barcode), price_rules
 * @return array error, field, code; axes, variants, price_rules
 *               (pg_variant_whole_resolve()); parent_id (0: the top of the
 *               catalogue, or the category to be made), parent_name (the
 *               category to be made, else '')
 */
function pg_variant_whole_plan($set)
{
    $plan = pg_variant_whole_resolve($set, pg_variant_whole_shop($set)) + array(
        'code' => 422, 'parent_id' => (int) ($set['parent_id'] ?? 0), 'parent_name' => '',
    );
    $parent = pg_variant_whole_text($set['parent_name'] ?? '');

    // Said before what the rows lack: an attribute that is no choice of the
    // shopper need not be on every row.
    $refusal = pg_product_attribute_several_axis_refusal(array_keys($plan['axes']));

    if ($refusal !== '') {
        $plan = array('error' => $refusal, 'field' => 'variants') + $plan;
    }

    if ($parent !== '') {
        $category = pg_variant_whole_category($parent);
        $plan['parent_id'] = $category['id'];
        $plan['parent_name'] = $category['id'] ? '' : $parent;
        $why = $category['error'];

        if (!empty($set['parent_id'])) {
            $why = lang('Give parent_id or parent_name, not both.');
        } elseif (($plan['parent_name'] !== '') && pg_variant_whole_match($parent, array((string) ($set['name'] ?? '')))) {
            $why = lang('The product group the set is filed under needs a name of its own.');
        }

        if (($why !== '') && ($plan['error'] === '')) {
            $plan = array('error' => $why, 'field' => 'parent_name') + $plan;
        }
    }

    return $plan;
}

/**
 * What a set makes beside its products, in words, for the card: each new
 * attribute with its options, the options added to one the shop has, the
 * category. Pure.
 *
 * @param array $plan pg_variant_whole_plan()
 * @return string[]
 */
function pg_variant_whole_new_lines($plan)
{
    $lines = array();

    foreach ($plan['axes'] as $axis) {
        $made = implode(', ', array_intersect_key($axis['options'], array_flip($axis['made'])));

        if ($axis['new']) {
            $lines[] = lang(array('string' => 'Attribute {var:1}: {var:2}', 'vars' => array($axis['title'], $made)));
        } elseif ($axis['made']) {
            $lines[] = lang(array('string' => 'New options of {var:1}: {var:2}', 'vars' => array($axis['title'], $made)));
        }
    }

    if ($plan['parent_name'] !== '') {
        $lines[] = lang(array('string' => 'Product group {var:1}', 'vars' => array($plan['parent_name'])));
    }

    return $lines;
}

/**
 * The set writer's data with a name on every variant that was given none: the
 * set's own name and the variant's options, as the product screen names a row
 * nobody typed in ("Oxford Shirt Navy / S"). A cart line showed the bare SKU
 * otherwise. Pure.
 *
 * @param array $data see pg_catalog_variant_set_create()
 * @param array $plan pg_variant_whole_plan(), before its options are made
 * @return array
 */
function pg_variant_whole_titles($data, $plan)
{
    $base = trim((string) ($data['short_description'] ?? ''));
    $base = ($base !== '') ? $base : trim((string) ($data['name'] ?? ''));
    $options = array();

    foreach ($plan['axes'] as $axis) {
        $options += $axis['options'];
    }

    foreach ($plan['variants'] as $index => $row) {
        if (trim((string) ($data['variants'][$index]['short_description'] ?? '')) !== '') {
            continue;
        }

        $labels = array_intersect_key($options, array_flip(array_column($row['attributes'], 'option_id')));
        $title = trim($base . ' ' . implode(' / ', $labels));
        $data['variants'][$index]['short_description'] = trim(mb_substr($title, 0, 100, 'UTF-8'));
    }

    return $data;
}

/**
 * A plan's ids laid over the set writer's data.
 *
 * @param array $data see pg_catalog_variant_set_create()
 * @param array $plan pg_variant_whole_plan()
 * @return array
 */
function pg_variant_whole_lay($data, $plan)
{
    foreach ($plan['variants'] as $index => $row) {
        $data['variants'][$index]['attributes'] = $row['attributes'];
    }

    $data['price_rules'] = $plan['price_rules'] ? array('version' => 1, 'attributes' => $plan['price_rules']) : null;
    $data['parent_id'] = $plan['parent_id'];
    $data['attribute_meta'] = array();

    foreach ($plan['axes'] as $axis) {
        $data['attribute_meta'][] = array('id' => $axis['id'], 'default_option_id' => 0);
    }

    return $data;
}

/**
 * Makes a plan's new attributes, options and category and puts their ids in
 * the plan in place of the stand-ins.
 *
 * @param array $plan
 * @param int   $user_id
 * @param bool  $enabled whether the category is shown, as the set is
 * @return array|null the plan; null when something was not written
 */
function pg_variant_whole_make($plan, $user_id, $enabled)
{
    $ids = array();

    foreach ($plan['axes'] as $axis) {
        $id = $axis['id'];

        if ($axis['new']) {
            $ids[$id] = pg_product_attribute_create($axis['title'], $axis['title'], array(), $user_id);

            if ($ids[$id] <= 0) {
                return null;
            }

            $id = $ids[$id];
        }

        $audit_before = $axis['new'] ? array() : pg_audit_attribute($id);

        $sort_order = $axis['made'] ? (int) db_value("SELECT MAX(sort_order) FROM product_attribute_options WHERE product_attribute_id = '" . $id . "'") : 0;

        foreach ($axis['made'] as $stand_in) {
            $ids[$stand_in] = pg_product_attribute_insert_option($id, array('label' => $axis['options'][$stand_in]), ++$sort_order);

            if ($ids[$stand_in] <= 0) {
                return null;
            }
        }

        if ($axis['new'] || $axis['made']) {
            pg_audit_attribute_record($axis['new'] ? 'create' : 'update', $id, $audit_before);
        }
    }

    $real = function ($entry) use (&$real, $ids) {
        foreach ($entry as $key => $value) {
            if (is_array($value)) {
                $entry[$key] = $real($value);
            } elseif (in_array($key, array('id', 'attribute_id', 'option_id'), true)) {
                $entry[$key] = $ids[$value] ?? $value;
            }
        }

        return $entry;
    };

    $plan = $real(array('axes' => $plan['axes'])) + $real(array('variants' => $plan['variants'], 'price_rules' => $plan['price_rules'])) + $plan;

    if ($plan['parent_name'] !== '') {
        $plan['parent_id'] = pg_catalog_group_create(array(
            'name'              => get_unique_name(array('name' => $plan['parent_name'], 'type' => 'product_group')),
            'short_description' => $plan['parent_name'],
            'enabled'           => $enabled ? '1' : '0',
            'parent_id'         => pg_catalog_group_top_id(),
        ), $user_id);

        if ($plan['parent_id'] <= 0) {
            return null;
        }

        pg_audit_record('create', 'product_groups', $plan['parent_id']);
    }

    // Parent 0 would be a second catalogue root, which the storefront, search and feeds never read.
    if ($plan['parent_id'] <= 0) {
        $plan['parent_id'] = pg_catalog_group_top_id();
    }

    return $plan;
}

/**
 * Writes a set whole: read against the shop once more, so what another
 * request made meanwhile is used and not made twice, then the new
 * attributes, options and category, the group and its products, in one
 * transaction. Anything refused leaves none of them behind.
 *
 * @param array     $set  see pg_variant_whole_plan()
 * @param array     $data see pg_catalog_variant_set_create()
 * @param array|int $user the person or the key's owner (an array with id) or a user id
 * @param array     $opts see pg_catalog_variant_set_create()
 * @return array as pg_catalog_variant_set_create(); errors carry code too
 */
function pg_variant_whole_write($set, $data, $user, $opts)
{
    $lock = "CONCAT('pg_variant_whole_', MD5(DATABASE()))";
    $none = array('group_id' => 0, 'product_ids' => array(), 'name' => (string) ($set['name'] ?? ''), 'errors' => array(), 'parent_note' => '');

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 15)") !== 1) {
        return array('errors' => array(array('field' => 'variants', 'code' => 409, 'message' => lang('Another variant set is being written. Please try again.')))) + $none;
    }

    $plan = pg_variant_whole_plan($set);
    $problem = ($plan['error'] !== '') ? array('message' => $plan['error'], 'code' => $plan['code']) : pg_variant_whole_row_problem($set['variants']);
    $created = $problem ? array('errors' => array($problem + array('field' => $plan['field']))) + $none : null;

    if ($created === null) {
        // Taken before the transaction reads anything and kept past its end:
        // no attribute is marked while the set is not there to be seen yet.
        $several_locked = pg_product_attribute_several_ready() && pg_product_attribute_several_lock();

        db("START TRANSACTION");

        $data = pg_variant_whole_titles($data, $plan);
        $plan = pg_variant_whole_make($plan, is_array($user) ? (int) $user['id'] : (int) $user, !empty($data['enabled']));
        $created = $plan ? pg_catalog_variant_set_create(pg_variant_whole_lay($data, $plan), $user, $opts) : $none;

        db(((int) $created['group_id'] > 0) ? "COMMIT" : "ROLLBACK");

        if ($several_locked) {
            pg_product_attribute_several_unlock();
        }
    }

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    return $created;
}
