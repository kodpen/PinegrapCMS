<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a product goes on after it was switched off: the bundles on sale
 * that hold it, which keep selling it, and the subscriptions that go on
 * renewing it. Neither stops with the switch, so the screen that switches a
 * product off says so at once, with a link to each.
 *
 * A screen reads the products on sale before its write
 * (pg_products_on_sale_among()) and hands that list to
 * pg_product_switched_off_sentence() after it, so only the change from on to
 * off is told and a later save of a product already off says nothing.
 *
 * Loaded where it is used, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

// The most bundles named one by one; more are counted.
define('PG_PRODUCT_OFF_SALE_NAMES_MAX', 3);

/**
 * Those of some products that are on sale.
 *
 * @param array $product_ids
 * @return int[]
 */
function pg_products_on_sale_among($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT id FROM products WHERE (enabled = '1') AND (id IN (" . implode(',', $ids) . '))'));
}

/**
 * The condition of the products list's view: a bundle on sale that holds a
 * product off sale. The subquery names nothing of the outer row, so the
 * server reads it once.
 *
 * @return string SQL condition on products
 */
function pg_product_off_sale_part_bundles_where()
{
    return "((products.bundle = '1') AND (products.enabled = '1')
        AND (products.id IN (SELECT product_bundle_items.bundle_id FROM product_bundle_items
            INNER JOIN products AS part ON part.id = product_bundle_items.product_id
            WHERE part.enabled = '0')))";
}

/**
 * Where some products go on: the bundles on sale that hold one of them and
 * the subscriptions that renew them, in one query each.
 *
 * @param int[] $product_ids the products switched off
 * @return array products (how many were asked about), bundles (rows with id,
 *               name and short_description), subscriptions (product id =>
 *               how many)
 */
function pg_product_off_sale_facts($product_ids)
{
    $ids = array_values(array_unique(array_map('intval', (array) $product_ids)));
    $facts = array('products' => count($ids), 'bundles' => array(), 'subscriptions' => array());

    if (!$ids) {
        return $facts;
    }

    if (pg_bundles_ready()) {
        $facts['bundles'] = (array) db_items(
            "SELECT products.id, products.name, products.short_description
            FROM products
            WHERE (products.bundle = '1') AND (products.enabled = '1')" . pg_catalog_bin_live_sql('products') . "
                AND (products.id IN (SELECT product_bundle_items.bundle_id FROM product_bundle_items
                    WHERE product_bundle_items.product_id IN (" . implode(',', $ids) . ")))
            ORDER BY products.short_description, products.name, products.id");
    }

    $facts['subscriptions'] = pg_subscription_operator_renewing_counts($ids);

    return $facts;
}

/**
 * The addresses the facts lead to: each bundle named, or the products list's
 * view of them once they are counted, and the subscriptions. Pure but for the
 * language.
 *
 * @param array $facts pg_product_off_sale_facts()
 * @return array bundles and lists, each rows with label and url, not escaped
 */
function pg_product_off_sale_links($facts)
{
    $links = array('bundles' => array(), 'lists' => array());
    $panel = pg_product_picture_panel_url();
    $bundles = isset($facts['bundles']) ? (array) $facts['bundles'] : array();

    if (count($bundles) > PG_PRODUCT_OFF_SALE_NAMES_MAX) {
        $links['lists'][] = array('label' => lang('Show the bundles'), 'url' => $panel . 'view_products.php?filter=off_sale_part_bundles');
    } else {
        foreach ($bundles as $bundle) {
            $title = trim((string) $bundle['short_description']);
            $links['bundles'][] = array(
                'label' => ($title !== '') ? $title : (string) $bundle['name'],
                'url' => $panel . 'edit_product.php?id=' . (int) $bundle['id']);
        }
    }

    $renewed = array_keys(array_filter(isset($facts['subscriptions']) ? (array) $facts['subscriptions'] : array()));

    if ($renewed) {
        // The list reads so many products from its address; past that it is
        // opened whole rather than cut short.
        $links['lists'][] = array(
            'label' => lang('Show the subscriptions'),
            'url' => $panel . 'view_subscriptions.php' . ((count($renewed) <= PG_SUBSCRIPTION_RENEWS_MAX) ? '?renews=' . implode(',', $renewed) : ''));
    }

    return $links;
}

/**
 * The sentence the facts make, '' when the products go on nowhere. Pure but
 * for the language.
 *
 * @param array $facts pg_product_off_sale_facts()
 * @param bool  $html  true gives HTML with the links in it: a bundle's name is
 *                     one, the lists' stand after the sentences; false gives
 *                     plain text that reads complete without them
 * @return string
 */
function pg_product_off_sale_sentence($facts, $html = true)
{
    // A sentence with one value in it; in HTML the words are escaped and the
    // value, markup of its own, takes its place afterwards.
    $say = function ($string, $value) use ($html) {
        $text = lang(array('string' => $string, 'vars' => array('[[1]]')));

        return str_replace('[[1]]', $value, $html ? h($text) : $text);
    };

    $show = function ($link) use ($html) {
        return $html ? '<a href="' . h($link['url']) . '">' . h($link['label']) . '</a>' : $link['label'];
    };

    $links = pg_product_off_sale_links($facts);
    $bundles = count(isset($facts['bundles']) ? (array) $facts['bundles'] : array());
    $subscriptions = (int) array_sum(isset($facts['subscriptions']) ? (array) $facts['subscriptions'] : array());
    $several = ((int) ($facts['products'] ?? 1) > 1);
    $said = array();

    if ($links['bundles']) {
        $said[] = $say(($bundles === 1) ? 'Still sold in the bundle {var:1}.' : 'Still sold in the bundles {var:1}.', implode(', ', array_map($show, $links['bundles'])));
    } elseif ($bundles > 0) {
        $said[] = $say('Still sold in {var:1} bundles.', (string) $bundles);
    }

    if ($subscriptions === 1) {
        $said[] = $say($several ? '1 subscription goes on renewing one of them.' : '1 subscription goes on renewing it.', '');
    } elseif ($subscriptions > 1) {
        $said[] = $say($several ? '{var:1} subscriptions go on renewing them.' : '{var:1} subscriptions go on renewing it.', (string) $subscriptions);
    }

    if ($html && $links['lists']) {
        $said[] = implode(' &middot; ', array_map($show, $links['lists']));
    }

    return implode(' ', $said);
}

/**
 * The facts a screen tells after its write: of the products that were on
 * sale before it and are not any more.
 *
 * @param int[] $on_sale_before pg_products_on_sale_among() before the write
 * @return array pg_product_off_sale_facts()
 */
function pg_product_switched_off_facts($on_sale_before)
{
    return pg_product_off_sale_facts(array_diff((array) $on_sale_before, pg_products_on_sale_among($on_sale_before)));
}

/**
 * What a screen says after its write, as HTML; '' when there is nothing to
 * say.
 *
 * @param int[] $on_sale_before pg_products_on_sale_among() before the write
 * @return string
 */
function pg_product_switched_off_sentence($on_sale_before)
{
    return pg_product_off_sale_sentence(pg_product_switched_off_facts($on_sale_before));
}
