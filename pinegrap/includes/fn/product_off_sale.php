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
 * A door that takes many off at once (a group, a delete, the price shield, a
 * supplier feed) says how many of them go on and names the first
 * (pg_product_off_sale_facts_named()): one answer, not one for each product.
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
 * The products a switch-off of some groups takes off sale, read before it:
 * those on sale in the groups and the groups under them, but for one that a
 * group on sale outside them lists as well. The rule of
 * update_product_group_status(); a product or a group in the Recycle Bin is
 * out of it.
 *
 * @param array $group_ids
 * @return int[]
 */
function pg_product_groups_going_off($group_ids)
{
    $tree = array();

    foreach (array_unique(array_filter(array_map('intval', (array) $group_ids))) as $group_id) {
        if (!isset($tree[$group_id])) {
            foreach (get_product_groups(array('id' => $group_id, 'live' => true)) as $group) {
                $tree[(int) ($group['id'] ?? 0)] = true;
            }
        }
    }

    unset($tree[0]);

    if (!$tree) {
        return array();
    }

    return array_map('intval', (array) db_values(pg_product_groups_going_off_sql(array_keys($tree))));
}

/**
 * The query of pg_product_groups_going_off(). Pure but for the Recycle Bin's
 * columns.
 *
 * @param int[] $group_ids the groups with those under them, at least one
 * @return string
 */
function pg_product_groups_going_off_sql($group_ids)
{
    $ids = implode(',', array_map('intval', $group_ids));

    return "SELECT DISTINCT products.id FROM products
        INNER JOIN products_groups_xref AS inside ON inside.product = products.id
        WHERE (inside.product_group IN (" . $ids . ")) AND (products.enabled = '1')" . pg_catalog_bin_live_sql('products') . "
            AND (NOT EXISTS (SELECT 1 FROM products_groups_xref AS outside
                INNER JOIN product_groups ON product_groups.id = outside.product_group
                WHERE (outside.product = products.id) AND (product_groups.enabled = '1')
                    AND (outside.product_group NOT IN (" . $ids . "))))";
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
 * Those of some products that go on being sold.
 *
 * @param int[]      $product_ids
 * @param array|null $facts pg_product_off_sale_facts() of them, null to read it
 * @return int[]
 */
function pg_product_off_sale_going_on($product_ids, $facts = null)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids))));
    $facts = ($facts === null) ? pg_product_off_sale_facts($ids) : $facts;
    $going = array_keys(array_filter($facts['subscriptions']));

    if ($ids && $facts['bundles']) {
        $going = array_merge($going, (array) db_values("SELECT DISTINCT product_id FROM product_bundle_items
            WHERE (product_id IN (" . implode(',', $ids) . ")) AND (bundle_id IN (" . implode(',', array_map('intval', array_column($facts['bundles'], 'id'))) . '))'));
    }

    return array_values(array_unique(array_map('intval', $going)));
}

/**
 * The same facts for a door that takes many products off at once and does not
 * show them (a group, a supplier feed, the price shield, a delete): of the
 * products only those that go on are counted, and the first few are named.
 *
 * @param int[] $product_ids the products taken off
 * @return array pg_product_off_sale_facts() of those that go on, with which:
 *               rows with id, name and short_description
 */
function pg_product_off_sale_facts_named($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids))));
    $facts = pg_product_off_sale_facts($ids);

    $going = pg_product_off_sale_going_on($ids, $facts);

    if (!$going) {
        return $facts;
    }

    $facts['products'] = count($going);
    $facts['which'] = (array) db_items("SELECT id, name, short_description FROM products
        WHERE id IN (" . implode(',', $going) . ")
        ORDER BY short_description, name, id LIMIT " . PG_PRODUCT_OFF_SALE_NAMES_MAX);

    return $facts;
}

/**
 * The facts cut to what the sentence reads of them, to be kept with a report:
 * bundles past the ones named keep their number alone, and subscriptions past
 * the products the list's address takes are one sum. Pure.
 *
 * @param array $facts pg_product_off_sale_facts()
 * @return array the same shape; empty when the products go on nowhere
 */
function pg_product_off_sale_facts_kept($facts)
{
    $bundles = array_values((array) ($facts['bundles'] ?? array()));
    $subscriptions = array_filter((array) ($facts['subscriptions'] ?? array()));

    if (!$bundles && !$subscriptions) {
        return array();
    }

    if (count($bundles) > PG_PRODUCT_OFF_SALE_NAMES_MAX) {
        $bundles = array_fill(0, count($bundles), 0);
    }

    if (count($subscriptions) > (PG_SUBSCRIPTION_RENEWS_MAX + 1)) {
        $kept = array_slice($subscriptions, 0, PG_SUBSCRIPTION_RENEWS_MAX + 1, true);
        end($kept);
        $kept[key($kept)] += array_sum($subscriptions) - array_sum($kept);
        $subscriptions = $kept;
    }

    return array('products' => (int) ($facts['products'] ?? 1), 'bundles' => $bundles, 'subscriptions' => $subscriptions)
        + (empty($facts['which']) ? array() : array('which' => array_values($facts['which'])));
}

/**
 * The addresses the facts lead to: each bundle named, or the products list's
 * view of them once they are counted, and the subscriptions. Pure but for the
 * language.
 *
 * @param array $facts   pg_product_off_sale_facts()
 * @param bool  $counted the bundles are counted and never named
 * @return array bundles and lists, each rows with label and url, not escaped;
 *               a bundle's row with product, its id, too
 */
function pg_product_off_sale_links($facts, $counted = false)
{
    $links = array('bundles' => array(), 'lists' => array());
    $panel = pg_product_picture_panel_url();
    $bundles = isset($facts['bundles']) ? (array) $facts['bundles'] : array();

    if (count($bundles) > ($counted ? 0 : PG_PRODUCT_OFF_SALE_NAMES_MAX)) {
        $links['lists'][] = array('label' => lang('Show the bundles'), 'url' => $panel . 'view_products.php?filter=off_sale_part_bundles');
    } else {
        foreach ($bundles as $bundle) {
            $title = trim((string) $bundle['short_description']);
            $links['bundles'][] = array(
                'label' => ($title !== '') ? $title : (string) $bundle['name'],
                'url' => $panel . 'edit_product.php?id=' . (int) $bundle['id'],
                'product' => (int) $bundle['id']);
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
 * The sentence the facts make, in pieces, for a door that draws its links
 * itself (the Workspace's cards); empty when the products go on nowhere.
 * Joined, the texts of the pieces that are no list link read as one sentence.
 * Pure but for the language.
 *
 * @param array $facts   pg_product_off_sale_facts(), or _named() of many;
 *                       with new_price the products named got a new price
 *                       and were not switched off
 * @param bool  $counted the bundles are counted and never named (an import)
 * @return array[] rows with text, url ('' for plain words), product (the id
 *                 of the product or bundle a piece names, else 0) and list
 *                 (whether it is a link that stands after the sentence)
 */
function pg_product_off_sale_pieces($facts, $counted = false)
{
    $pieces = array();
    $piece = function ($text, $url = '', $product = 0, $list = false) use (&$pieces) {
        if ($text !== '') {
            $pieces[] = array('text' => $text, 'url' => $url, 'product' => (int) $product, 'list' => (bool) $list);
        }
    };
    // A sentence whose last value is pieces of their own; the values before
    // it are words of the sentence.
    $say = function ($string, $values, $words = array()) use (&$pieces, $piece) {
        $text = lang(array('string' => $string, 'vars' => array_merge($words, array('[[1]]'))));
        $around = explode('[[1]]', $text, 2);

        $piece(($pieces ? ' ' : '') . $around[0]);

        foreach (array_values($values) as $at => $value) {
            $piece(($at > 0) ? ($value['join'] ?? ', ') : '');
            $piece($value['label'], $value['url'] ?? '', $value['product'] ?? 0);
        }

        $piece($around[1] ?? '');
    };

    $links = pg_product_off_sale_links($facts, $counted);
    $bundles = count(isset($facts['bundles']) ? (array) $facts['bundles'] : array());
    $subscriptions = (int) array_sum(isset($facts['subscriptions']) ? (array) $facts['subscriptions'] : array());
    $products = (int) ($facts['products'] ?? 1);
    $several = ($products > 1);

    if (($bundles || $subscriptions) && !empty($facts['which'])) {
        $panel = pg_product_picture_panel_url();
        $which = array();

        foreach ($facts['which'] as $row) {
            $title = trim((string) $row['short_description']);
            $which[] = array(
                'label' => ($title !== '') ? $title : (string) $row['name'],
                'url' => $panel . 'edit_product.php?id=' . (int) $row['id'],
                'product' => (int) $row['id']);
        }

        if ($products > count($which)) {
            $which[] = array('label' => lang(array('string' => 'and {var:1} more', 'vars' => array($products - count($which)))), 'join' => ' ');
        }

        if (!empty($facts['new_price'])) {
            if ($several) {
                $say('{var:1} products with a new price have running subscriptions: {var:2}.', $which, array((string) $products));
            } else {
                $say('1 product with a new price has running subscriptions: {var:1}.', $which);
            }
        } elseif ($several) {
            $say('{var:1} products go on being sold: {var:2}.', $which, array((string) $products));
        } else {
            $say('1 product goes on being sold: {var:1}.', $which);
        }
    }

    if ($links['bundles']) {
        $say(($bundles === 1) ? 'Still sold in the bundle {var:1}.' : 'Still sold in the bundles {var:1}.', $links['bundles']);
    } elseif ($bundles === 1) {
        $say('Still sold in 1 bundle.', array());
    } elseif ($bundles > 0) {
        $say('Still sold in {var:1} bundles.', array(array('label' => (string) $bundles)));
    }

    if ($subscriptions === 1) {
        $say($several ? '1 subscription goes on renewing one of them.' : '1 subscription goes on renewing it.', array());
    } elseif ($subscriptions > 1) {
        $say($several ? '{var:1} subscriptions go on renewing them.' : '{var:1} subscriptions go on renewing it.', array(array('label' => (string) $subscriptions)));
    }

    foreach ($links['lists'] as $link) {
        $piece($link['label'], $link['url'], 0, true);
    }

    return $pieces;
}

/**
 * The sentence the facts make, '' when the products go on nowhere. Pure but
 * for the language.
 *
 * @param array $facts   pg_product_off_sale_facts()
 * @param bool  $html    true gives HTML with the links in it: a bundle's name
 *                       is one, the lists' stand after the sentences; false
 *                       gives plain text that reads complete without them
 * @param bool  $counted the bundles are counted and never named
 * @return string
 */
function pg_product_off_sale_sentence($facts, $html = true, $counted = false)
{
    $said = '';
    $lists = array();

    foreach (pg_product_off_sale_pieces($facts, $counted) as $piece) {
        if (!$html) {
            $said .= $piece['list'] ? '' : $piece['text'];
            continue;
        }

        $markup = ($piece['url'] !== '') ? '<a href="' . h($piece['url']) . '">' . h($piece['text']) . '</a>' : h($piece['text']);

        if ($piece['list']) {
            $lists[] = $markup;
        } else {
            $said .= $markup;
        }
    }

    return $said . ($lists ? ' ' . implode(' &middot; ', $lists) : '');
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
 * The same of many products taken off at once and not shown (a group).
 *
 * @param int[] $on_sale_before pg_product_groups_going_off() before the write
 * @return array pg_product_off_sale_facts_named()
 */
function pg_products_switched_off_facts_named($on_sale_before)
{
    return pg_product_off_sale_facts_named(array_diff((array) $on_sale_before, pg_products_on_sale_among($on_sale_before)));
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
