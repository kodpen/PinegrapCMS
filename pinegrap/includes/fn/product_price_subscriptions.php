<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a price changed outside Edit Product says of the subscriptions that
 * follow it: how many go on renewing the products, from which renewal the new
 * price is charged and whether the customers are e-mailed. Edit Product says
 * the same beside Unit Price (pg_subscription_price_hint()).
 *
 * A screen reads the renewed products before its write
 * (pg_product_price_renewed()) and hands them to pg_product_price_told()
 * after it, so only a price that is another than before is told. Two queries
 * for any number of products, one where no subscription renews any of them.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

/**
 * The query of pg_product_price_renewed(). Pure.
 *
 * @param int[]|null $ids     products, null for all
 * @param bool       $bundles pg_bundles_ready()
 * @return string
 */
function pg_product_price_renewed_sql($ids, $bundles)
{
    $which = '';

    if ($ids !== null) {
        $list = implode(',', array_map('intval', $ids));
        $which = 'products.id IN (' . $list . ')';

        // A bundle priced as the sum of its products moves with them.
        if ($bundles) {
            $which .= " OR ((products.bundle = '1') AND (products.bundle_pricing = 'sum')
                AND (products.id IN (SELECT product_bundle_items.bundle_id FROM product_bundle_items
                    WHERE product_bundle_items.product_id IN (" . $list . '))))';
        }

        $which = ' AND (' . $which . ')';
    }

    return "SELECT products.id, products.price, products.name, products.short_description, COUNT(*) AS number
        FROM subscriptions AS s
        INNER JOIN products ON products.id = s.product_id
        WHERE " . pg_subscription_operator_where(array('renewing' => true)) . "
            AND (products.selection_type <> 'donation')" . $which . '
        GROUP BY products.id, products.price, products.name, products.short_description
        ORDER BY products.short_description, products.name, products.id';
}

/**
 * Those of some products that subscriptions go on renewing, with the price
 * they have now; a bundle priced as the sum of its products is read with
 * them. A donation is left out: its amount is the giver's.
 *
 * @param int[]|null $product_ids null for every product (a file whose
 *                                products are not known yet)
 * @return array[] rows with id, price, name, short_description and number,
 *                 how many subscriptions; by title
 */
function pg_product_price_renewed($product_ids)
{
    $ids = ($product_ids === null) ? null : array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));

    if (($ids === array()) || !pg_subscriptions_ready()) {
        return array();
    }

    return db_items(pg_product_price_renewed_sql($ids, pg_bundles_ready()));
}

/**
 * The products a value applied row by row was told of already, as the list
 * sends them back with each next row (pg_list_table_edit.js): the last answer
 * is then one sentence for all of them. Pure.
 *
 * @param array $post the request's fields
 * @return int[]|null null for a single cell, which sends none
 */
function pg_product_notice_ids($post)
{
    if (!isset($post['notice_ids']) || !is_string($post['notice_ids'])) {
        return null;
    }

    return array_values(array_unique(array_filter(array_map('intval', explode(',', $post['notice_ids'])), function ($id) {
        return $id > 0;
    })));
}

/**
 * Those of the renewed products whose price is another now. Pure.
 *
 * @param array[] $renewed pg_product_price_renewed() before the write
 * @param array   $prices  product id => products.price after it; a product
 *                         that is not in it is left out
 * @param int[]   $told    products whose price moved in an earlier request of
 *                         the same change
 * @return array[] rows of $renewed
 */
function pg_product_price_moved($renewed, $prices, $told = array())
{
    return array_values(array_filter((array) $renewed, function ($row) use ($prices, $told) {
        $id = (int) $row['id'];

        return isset($prices[$id]) && (((int) $prices[$id] !== (int) $row['price']) || in_array($id, $told, true));
    }));
}

/**
 * The sentence for some renewed products, '' for none. Pure but for the
 * language.
 *
 * @param array[] $rows   pg_product_price_renewed() rows
 * @param array   $say    products (how many the sentence is about), named
 *                        (whether the products are named), mailed
 *                        (pg_subscription_price_mail_on()), door
 *                        (pg_subscription_price_mail_door())
 * @param bool    $html   HTML with links, else plain text complete without
 *                        them
 * @return string
 */
function pg_product_price_sentence($rows, $say, $html = true)
{
    if (!$rows) {
        return '';
    }

    $facts = array(
        'products' => (int) $say['products'],
        'subscriptions' => array_map('intval', array_column($rows, 'number', 'id')),
        'new_price' => true);

    if (!empty($say['named'])) {
        $facts['which'] = array_slice($rows, 0, PG_PRODUCT_OFF_SALE_NAMES_MAX);
    }

    $when = lang(array('string' => 'A changed price is charged from the first renewal that is at least {var:1} days away.', 'vars' => array(pg_subscription_price_notice_days())));

    if (!empty($say['mailed'])) {
        $mail = lang('The customers are e-mailed before.');
        $mail = $html ? h($mail) : $mail;
    } else {
        $mail = $html
            ? pg_subscription_price_unmailed_html((string) ($say['door'] ?? ''))
            : lang('No e-mail tells the customers of a changed price: no campaign profile with the action Subscription Price Changed is on.');
    }

    return pg_product_off_sale_sentence($facts, $html) . ($html ? '<br>' : ' ') . ($html ? h($when) : $when) . ' ' . $mail;
}

/**
 * What a screen says after its write of the prices that moved.
 *
 * @param array[]  $renewed pg_product_price_renewed() before the write
 * @param array    $user    who reads it
 * @param int      $only    the one product the screen changed: it is not
 *                          named, the screen shows it; 0 names those that
 *                          moved
 * @param int[]    $told    pg_product_price_moved()
 * @return array text and html, both '' when there is nothing to say, and ids,
 *               the products it is about
 */
function pg_product_price_told($renewed, $user, $only = 0, $told = array())
{
    $said = array('text' => '', 'html' => '', 'ids' => array());

    if (!$renewed) {
        return $said;
    }

    $prices = db_items('SELECT id, price FROM products WHERE id IN (' . implode(',', array_map('intval', array_column($renewed, 'id'))) . ')');
    $rows = pg_product_price_moved($renewed, array_column($prices, 'price', 'id'), $told);

    if (!$rows) {
        return $said;
    }

    $say = array(
        'products' => count($rows),
        'named' => (count($rows) > 1) || ((int) $rows[0]['id'] !== (int) $only),
        'mailed' => pg_subscription_price_mail_on(),
        'door' => pg_subscription_price_mail_door($user));

    return array(
        'text' => pg_product_price_sentence($rows, $say, false),
        'html' => pg_product_price_sentence($rows, $say),
        'ids' => array_map('intval', array_column($rows, 'id')));
}

/**
 * What a form that is about to change the price of some products says
 * beforehand.
 *
 * @param int[] $product_ids
 * @param array $user who reads it
 * @return string HTML, '' when no subscription renews them
 */
function pg_product_price_ahead_html($product_ids, $user)
{
    $rows = pg_product_price_renewed($product_ids);

    if (!$rows) {
        return '';
    }

    $ids = array_unique(array_map('intval', (array) $product_ids));

    // A bundle that follows one of the products is not among them, so it is
    // named.
    $named = (bool) array_diff(array_map('intval', array_column($rows, 'id')), $ids);

    // The links open beside the form, so what was filled in is kept.
    return str_replace('<a href=', '<a target="_blank" href=', pg_product_price_sentence($rows, array(
        'products' => count($named ? $rows : $ids),
        'named' => $named,
        'mailed' => pg_subscription_price_mail_on(),
        'door' => pg_subscription_price_mail_door($user))));
}
