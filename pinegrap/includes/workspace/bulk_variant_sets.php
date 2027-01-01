<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - many variant products made by one bulk card (bulk.php, action
 * create, kind variant_set): a row holds what one variant_set create takes,
 * and is checked and written by that create's own functions
 * (ws_change_variant_set_refusal(), ws_change_write_variant_set()). Here is
 * only what twenty sets on one card need beside it: the sets held against
 * each other, and each set's row on the card with its variants under
 * "Compare".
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
 * The most variant sets one bulk card makes; a set is up to a hundred
 * products.
 */
define('WS_BULK_SETS_MAX', 20);

/**
 * Sets written per slice: each is a transaction of all its products.
 */
define('WS_BULK_SETS_STEP', 1);

/**
 * The most variants "Compare" lists for the sets of one card in a talk with
 * an assistant.
 */
define('WS_BULK_SETS_COMPARE_ROWS', 400);

/**
 * Does the bulk change make variant sets? Pure.
 *
 * @param mixed $spec
 * @return bool
 */
function ws_bulk_sets_is($spec)
{
    return is_array($spec) && ((string) ($spec['type'] ?? '') === 'variant_set') && ((string) ($spec['action'] ?? '') === 'create');
}

/**
 * Why the sets of one card do not fit together, '' when they do: each row
 * alone was held against the shop; here against the other rows, whose groups,
 * codes and categories are not in the shop yet. Pure but for lang().
 *
 * @param array[] $rows field => value each, checked
 * @return string
 */
function ws_bulk_sets_clash($rows)
{
    $names = array();
    $codes = array();

    foreach ($rows as $index => $row) {
        $name = pg_catalog_variant_set_name($row);
        $key = mb_strtolower($name, 'UTF-8');

        if (isset($names[$key])) {
            return 'rows[' . (int) $index . ']: ' . lang(array('string' => 'The name {var:1} is already on row {var:2}.', 'vars' => array($name, $names[$key])));
        }

        $names[$key] = (int) $index;
        $own = array();

        // A scan reads a barcode before a product code, so the two are one
        // list, as pg_variant_whole_row_problem() holds them in one set.
        foreach ((array) ($row['variants'] ?? array()) as $variant) {
            foreach (array((string) $variant['name'], (string) ($variant['barcode'] ?? '')) as $code) {
                $key = mb_strtolower($code, 'UTF-8');

                if ($code === '') {
                    continue;
                }

                if (isset($codes[$key])) {
                    return 'rows[' . (int) $index . ']: ' . lang(array('string' => 'The SKU or barcode {var:1} is already in rows[{var:2}].', 'vars' => array($code, $codes[$key])));
                }

                $own[$key] = (int) $index;
            }
        }

        $codes += $own;
    }

    // A category made with one row cannot be the set another row makes.
    foreach ($rows as $index => $row) {
        $parent = (string) ($row['parent_name'] ?? '');

        if (($parent !== '') && isset($names[mb_strtolower($parent, 'UTF-8')])) {
            return 'rows[' . (int) $index . ']: ' . lang('The product group the set is filed under needs a name of its own.');
        }
    }

    return '';
}

/**
 * The order the sets of a card are made in: those that go on sale first. A
 * category named by several rows is made with the first of them and is on
 * sale as that one is; made with one that is not, it would keep the others
 * out of the shop. Pure.
 *
 * @param array[] $rows the rows of the bulk create
 * @return int[] the rows' places
 */
function ws_bulk_sets_order($rows)
{
    $on = array_keys(array_filter($rows, function ($row) {
        return !empty($row['enabled']);
    }));

    return array_merge($on, array_values(array_diff(array_keys($rows), $on)));
}

/**
 * A set's plan without what an earlier row of the card already makes: the
 * card says each new attribute, option and category once, on the row that
 * makes it. Pure.
 *
 * @param array $plan pg_variant_whole_plan()
 * @param array $told carried on: attribute => its new options, and the
 *                    categories, by the words they are compared by
 * @return array the plan
 */
function ws_bulk_sets_untold($plan, &$told)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $told += array('axes' => array(), 'parents' => array());

    foreach ($plan['axes'] as $id => $axis) {
        $title = pg_variant_whole_keys($axis['title'])[0] ?? $axis['title'];
        $before = $told['axes'][$title] ?? array();

        foreach ($axis['made'] as $place => $option_id) {
            $option = pg_variant_whole_keys($axis['options'][$option_id])[0] ?? $axis['options'][$option_id];

            if (isset($before[$option])) {
                unset($plan['axes'][$id]['made'][$place]);
            }

            $told['axes'][$title][$option] = true;
        }

        $plan['axes'][$id]['new'] = $axis['new'] && ($before === array());
    }

    if ($plan['parent_name'] !== '') {
        $parent = pg_variant_whole_keys($plan['parent_name'])[0] ?? $plan['parent_name'];
        $made = isset($told['parents'][$parent]);
        $told['parents'][$parent] = true;
        $plan['parent_name'] = $made ? '' : $plan['parent_name'];
    }

    return $plan;
}

/**
 * The lowest and the highest price of a set's variants, as shown.
 *
 * @param array $matrix ws_change_variant_set_matrix()
 * @return string
 */
function ws_bulk_sets_prices($matrix)
{
    $prices = array_map('intval', array_column($matrix['rows'], 'price'));

    if (!$prices) {
        return '';
    }

    $low = ws_money_out(min($prices));
    $high = ws_money_out(max($prices));

    return ($low === $high) ? $low : $low . ' – ' . $high;
}

/**
 * The card's row of each set: its name, how many variants at which prices,
 * that it goes on sale, what is made in the shop beside it and the fields its
 * variants share; and the variants themselves (matrix), which "Compare"
 * opens. Read once, when it is proposed: applied, nothing of it is new.
 *
 * @param array[] $rows the rows of the bulk create, checked
 * @return array[] label, from, to, matrix
 */
function ws_bulk_sets_sample($rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $field = ws_change_types()['variant_set']['create']['variants'];
    $kind = ws_change_types()['variant_set'];
    $told = array();
    $out = array();

    foreach ($rows as $values) {
        $plan = pg_variant_whole_plan(ws_change_variant_set_words($values));
        $laid = pg_variant_whole_lay($values, $plan);
        $matrix = ws_change_variant_set_matrix(array('price_rules' => $plan['price_rules']) + $laid, ws_change_variant_set_labels($plan));
        $item = ws_change_vs_matrix_item($values['variants'], $matrix, $field[2], '');
        $new = ws_bulk_sets_untold($plan, $told);
        $made = pg_variant_whole_new_lines($new);
        $name = pg_catalog_variant_set_name($values);

        $says = array($item['matrix']['count'], ws_bulk_sets_prices($matrix), !empty($values['enabled']) ? lang('goes on sale') : '');
        $says[] = $made ? lang('New with this set') . ': ' . implode(', ', $made) : '';

        foreach ($values as $key => $value) {
            // Said above, or in the matrix; a category made with the set is
            // named among what is new.
            if (in_array($key, array('short_description', 'enabled', 'price', 'axes', 'price_rules', 'variants'), true)
                || (($key === 'name') && ($value === $name)) || (($key === 'parent_name') && ($new['parent_name'] !== ''))) {
                continue;
            }

            $shared = ws_change_field($kind, $key);
            $shown = $shared ? ws_change_show('variant_set', $key, $value, 80) : '';

            if ($shown !== '') {
                $says[] = $shared[2] . ': ' . $shown;
            }
        }

        $out[] = array(
            'label'  => $name,
            'from'   => '',
            'to'     => implode(' · ', array_filter($says, 'strlen')),
            'matrix' => $item['matrix'],
        );
    }

    return $out;
}

/**
 * The variants of every set of a card as one table, for "Compare" in a talk
 * with an assistant: the sets vary on attributes of their own, so a
 * variant's options stand in one column, and a set is named on its first row.
 * Pure but for lang().
 *
 * @param array[] $fields the card's rows, each with its matrix
 * @return array|null head, rows, more, note, keep, as ws_talk_change_table() gives
 */
function ws_bulk_sets_table($fields)
{
    $rows = array();
    $note = '';
    $others = false;

    foreach ((array) $fields as $field) {
        $matrix = (array) ($field['matrix'] ?? array());
        $names = array_slice((array) ($matrix['head'] ?? array()), (int) ($matrix['price'] ?? 0) + 2);

        foreach (array_values((array) ($matrix['rows'] ?? array())) as $index => $row) {
            $manual = !empty($row['manual']);
            $note = $manual ? '* ' . (string) ($matrix['manual'] ?? '') : $note;
            $more = array();

            foreach ((array) ($row['more'] ?? array()) as $place => $text) {
                if (($text !== '') && ($text !== '—')) {
                    $more[] = (string) ($names[$place] ?? '') . ': ' . $text;
                }
            }

            $others = $others || $more;
            $rows[] = array(($index === 0) ? (string) ($field['label'] ?? '') : '', implode(' / ', array_map('strval', (array) ($row['options'] ?? array()))), (string) ($row['sku'] ?? ''),
                (string) ($row['price'] ?? '') . ($manual ? ' *' : ''), (string) ($row['stock'] ?? ''), $more ? implode(' · ', $more) : '—');
        }
    }

    if (!$rows) {
        return null;
    }

    $head = array(lang('Variant set'), lang('Options'), lang('SKU'), lang('Price'), lang('Stock'), lang('Details'));
    $total = count($rows);
    $rows = array_slice($rows, 0, WS_BULK_SETS_COMPARE_ROWS);

    if (!$others) {
        array_pop($head);
        $rows = array_map(function ($row) {
            return array_slice($row, 0, 5);
        }, $rows);
    }

    return array('head' => $head, 'rows' => $rows, 'more' => max(0, $total - count($rows)), 'note' => $note, 'keep' => array(2, 3));
}
