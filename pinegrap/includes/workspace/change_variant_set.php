<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a proposed change (changes.php) of a variant set that is there:
 * variants added or taken out, options added to an attribute it varies on.
 * Held and written by the function POST /product-groups/variant-sets/{id}
 * writes through (includes/fn/variant_set_change.php); here are the change's
 * values in its shape, what the person may use, the card and what follows
 * the write.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_change.php');

/**
 * A change's values as pg_variant_change_plan() reads them. Pure.
 *
 * @param array $values field => value (ws_change_types()['variant_set']['update'])
 * @return array axes, variants, remove, measures
 */
function ws_change_vs_change($values)
{
    $rows = array_values((array) ($values['variants'] ?? array()));
    $variants = ws_change_variant_set_data(array('variants' => $rows), 0)['variants'];

    foreach ($variants as $index => $variant) {
        $variants[$index]['stock_given'] = ($rows[$index]['quantity'] !== null);
    }

    $measures = array();

    foreach (array('weight', 'length', 'width', 'height') as $name) {
        if (isset($values[$name]) && ((string) $values[$name] !== '')) {
            $measures[$name] = (float) $values[$name];
        }
    }

    return array(
        'axes'     => (array) ($values['axes'] ?? array()),
        'variants' => $variants,
        'remove'   => array_map('intval', array_values((array) ($values['remove'] ?? array()))),
        'measures' => $measures,
    );
}

/**
 * Why a change of a variant set cannot be written, or ''. Asked at proposal
 * and at apply.
 *
 * @param array      $viewer
 * @param array|null $record the product_groups row
 * @param array      $values
 * @return string
 */
function ws_change_vs_refusal($viewer, $record, $values)
{
    if (!empty($record['recycled'])) {
        return lang('This product group is in the Recycle Bin. Restore it from the Recycle Bin in the Catalog Manager before changing it.');
    }

    $change = ws_change_vs_change($values);
    $plan = pg_variant_change_plan((int) ($record['id'] ?? 0), $change);

    if ($plan['error'] !== '') {
        return $plan['error'];
    }

    ws_pr_load();

    if (array_filter(array_column($change['variants'], 'compare_at_price')) && !pg_compare_at_price_ready()) {
        return lang('The database has to be updated first.');
    }

    foreach ($change['variants'] as $row) {
        $refused = empty($row['images']) ? '' : ws_pr_check($viewer, 'create', null, array('images' => $row['images']));

        if ($refused !== '') {
            return $row['name'] . ': ' . $refused;
        }
    }

    return '';
}

/**
 * The matrix of the variants a change adds, each at the price it gets; null
 * where none can be given. Pure.
 *
 * @param array $rows the change's variants
 * @param array $plan pg_variant_change_plan()
 * @return array ws_change_variant_set_matrix()
 */
function ws_change_vs_priced($rows, $plan)
{
    $laid = array();

    foreach (array_values($rows) as $index => $row) {
        $laid[] = array('attributes' => $plan['variants'][$index]['attributes'] ?? array(), 'price' => (int) ($plan['prices'][$index] ?? 0)) + $row;
    }

    $matrix = ws_change_variant_set_matrix(array('variants' => $laid), ws_change_variant_set_labels($plan));

    foreach (array_values($rows) as $index => $row) {
        $matrix['rows'][$index]['price'] = $plan['prices'][$index] ?? null;
        $matrix['rows'][$index]['manual'] = ($row['price'] !== null);
    }

    return $matrix;
}

/**
 * The card's row of a variant set's variants: one column per attribute, then
 * the SKU, the price, the stock and what any variant has of its own.
 *
 * @param array  $rows   the change's variants
 * @param array  $matrix ws_change_variant_set_matrix()
 * @param string $label
 * @param string $shown  the variants as text
 * @return array
 */
function ws_change_vs_matrix_item($rows, $matrix, $label, $shown)
{
    $more = ws_change_variant_set_more($rows);
    $cells = array();

    foreach ($matrix['rows'] as $index => $variant) {
        $cells[] = array('sku' => $variant['sku'], 'options' => $variant['options'],
            'price' => ($variant['price'] === null) ? '—' : ws_money_out($variant['price']), 'manual' => $variant['manual'],
            'stock' => ($variant['stock'] === null) ? '—' : (string) $variant['stock'], 'more' => $more['cells'][$index]);
    }

    return array(
        'label'  => $label,
        'from'   => '',
        'to'     => $shown,
        'html'   => '',
        'matrix' => array(
            'head'    => array_merge($matrix['axes'], array(lang('SKU'), pg_typed_price_label(lang('Price'), lang('Price (with tax)')), lang('Stock')), $more['head']),
            'rows'    => $cells,
            // The column of the prices; the stock is the next.
            'price'   => count($matrix['axes']) + 1,
            'count'   => lang(array('string' => '{var:1} variant{suffix:1}', 'vars' => array(count($cells)), 'suffix' => (count($cells) === 1) ? '' : 's')),
            'compare' => lang('Compare'),
            'manual'  => lang('Price typed for this variant'),
        ),
    );
}

/**
 * The card's rows of a variant set's variants or options, for a new set and
 * for a change of one: what is made in the shop beside the products, and the
 * matrix.
 *
 * @param string $action
 * @param int    $group_id 0 for a new set
 * @param array  $values   the whole change
 * @param string $name     variants or axes
 * @param array  $field    its row in ws_change_types()
 * @return array[]
 */
function ws_change_vs_card_rows($action, $group_id, $values, $name, $field)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $shown = ws_change_show('variant_set', $name, $values[$name] ?? array());
    $line = function ($label, $text) {
        return array('label' => $label, 'from' => '', 'to' => $text, 'html' => '');
    };

    if ($action !== 'update') {
        // The options of a new set are the columns of its matrix.
        if ($name === 'axes') {
            return array();
        }

        $plan = pg_variant_whole_plan(ws_change_variant_set_words($values));
        $laid = pg_variant_whole_lay($values, $plan);
        $matrix = ws_change_variant_set_matrix(array('price_rules' => $plan['price_rules']) + $laid, ws_change_variant_set_labels($plan));
        $made = pg_variant_whole_new_lines($plan);
    } else {
        $plan = pg_variant_change_plan($group_id, ws_change_vs_change($values));

        if ($name === 'axes') {
            return array($line(lang('Options to add'), implode('; ', array_map(function ($axis) use ($plan) {
                return ($plan['axes'][$axis['attribute_id'] ?? 0]['title'] ?? ($axis['attribute'] ?? '#' . ($axis['attribute_id'] ?? 0))) . ': ' . implode(', ', $axis['options']);
            }, $values['axes']))));
        }

        $matrix = ws_change_vs_priced($values['variants'], $plan);
        $made = empty($values['axes']) ? pg_variant_whole_new_lines($plan) : array();
        $field[2] = lang('Variants to add');
    }

    return array_merge(
        $made ? array($line(($action === 'update') ? lang('Options to add') : lang('New with this set'), implode(' · ', $made))) : array(),
        array(ws_change_vs_matrix_item($values['variants'], $matrix, $field[2], $shown))
    );
}

/**
 * What the card says under a change of a variant set that waits.
 *
 * @param int   $group_id
 * @param array $values
 * @return string
 */
function ws_change_vs_warning($group_id, $values)
{
    return implode(' ', pg_variant_change_notes(pg_variant_change_plan($group_id, ws_change_vs_change($values))));
}

/**
 * Writes a change of a variant set in the name of the person who applies it,
 * then what a new product's own change does: the audit trail, the SEO score
 * and the announcements.
 *
 * @param array $viewer
 * @param array $record the product_groups row
 * @param array $values
 * @return array ok, error, id
 */
function ws_change_vs_write($viewer, $record, $values)
{
    $id = (int) $record['id'];

    // A picture drawn in the person's talk is copied to a public folder first.
    foreach ((array) ($values['variants'] ?? array()) as $key => $row) {
        if (empty($row['images']) || !function_exists('ws_talk_picture_publish')) {
            continue;
        }

        $published = ws_talk_picture_publish($viewer, $row['images']);

        if (!$published['ok']) {
            return array('ok' => false, 'error' => $published['error'], 'id' => $id);
        }

        $values['variants'][$key]['images'] = $published['names'];
    }

    $change = ws_change_vs_change($values);
    $written = pg_variant_change_write($id, $change, ws_change_variant_set_data(array(), (int) $viewer['id'])['common'], (int) $viewer['id']);

    if ($written['error'] !== '') {
        return array('ok' => false, 'error' => $written['error'], 'id' => $id);
    }

    foreach ($written['added'] as $index => $product_id) {
        if (function_exists('pg_audit_record')) {
            pg_audit_record('create', 'products', $product_id);
        }

        pg_catalog_seo_rescore('product', $product_id);
        pg_announce('product.created', array('id' => $product_id, 'name' => (string) $change['variants'][$index]['name']));
    }

    pg_catalog_seo_rescore('product_group', $id);
    pg_announce('product_group.updated', array('id' => $id, 'name' => (string) $record['name']));

    ws_change_log(lang(array(
        'string' => 'Variant set ({var:1}) was changed in the Workspace, on Claude\'s proposal: {var:2} added, {var:3} taken out.',
        'vars'   => array($record['name'], count($written['added']), count($written['removed'])),
    )));

    return array('ok' => true, 'error' => '', 'id' => $id);
}
