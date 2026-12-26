<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product choice of a screen that lets one product be chosen: a short
 * catalogue is printed whole, a longer one is searched on the server while
 * typing (data-pg-source in pg_fields.js, field type search of the list
 * table), so the page never carries every product. Used by Edit Offer, the
 * Short Links list and the File Manager's short link window.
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

/** The most products a search answers with, and a list prints whole. */
function pg_product_choice_limit()
{
    return 50;
}

/**
 * Whether the catalogue is longer than a list prints whole. Reads no more
 * rows than it takes to tell.
 *
 * @return bool
 */
function pg_product_choice_is_long()
{
    return (int) db_value(
        "SELECT COUNT(*) FROM (
            SELECT id FROM products
            WHERE 1 = 1" . pg_catalog_bin_live_sql('products') . "
            LIMIT " . (pg_product_choice_limit() + 1) . ") AS counted") > pg_product_choice_limit();
}

/**
 * The products the typed text finds by ID / SKU, name, code or barcode, the
 * best match first, those in the Recycle Bin left out.
 *
 * @param mixed $q the request's q
 * @return int[]
 */
function pg_product_choice_ids($q)
{
    $q = is_string($q) ? mb_substr(trim($q), 0, 100) : '';

    if ($q === '') {
        return array();
    }

    return array_map('intval', (array) db_values(
        "SELECT id FROM products
        WHERE " . pg_product_search_sql($q) . pg_catalog_bin_live_sql('products') . "
        ORDER BY " . pg_product_search_order_sql($q) . "short_description, name
        LIMIT " . pg_product_choice_limit()));
}

/**
 * A product as the pick lists name it: "SKU - name (price)" and whether it
 * is disabled or in the Recycle Bin. HTML.
 *
 * @param array $row    name, short_description, price, enabled
 * @param bool  $binned
 * @return string
 */
function pg_product_choice_label($row, $binned)
{
    $mark = '';

    if ($binned) {
        $mark = ' [' . lang('IN RECYCLE BIN') . ']';
    } elseif ((int) $row['enabled'] === 0) {
        $mark = ' [' . lang('DISABLED') . ']';
    }

    return h(pg_product_pair_name($row['name'], $row['short_description'])) . ' (' . prepare_amount($row['price'] / 100) . ')' . $mark;
}

/** pg_product_choice_label() as plain text, for JSON and attributes. */
function pg_product_choice_text($row, $binned)
{
    return trim(html_entity_decode(strip_tags(pg_product_choice_label($row, $binned)), ENT_QUOTES, 'UTF-8'));
}

/**
 * The named products, in the order asked for; one that no longer exists is
 * left out, one in the Recycle Bin is there and says so.
 *
 * @param int[] $ids
 * @return array product id => text
 */
function pg_product_choice_texts(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids) {
        return array();
    }

    $texts = array_fill_keys($ids, null);
    $rows = db_items(
        "SELECT id, name, short_description, enabled, price, " . (pg_catalog_bin_ready() ? "recycled" : "'0' AS recycled") . "
        FROM products
        WHERE id IN (" . implode(',', $ids) . ")");

    foreach ((array) $rows as $row) {
        $texts[(int) $row['id']] = pg_product_choice_text($row, (string) $row['recycled'] === '1');
    }

    return array_filter($texts, 'is_string');
}

/**
 * What the typed text finds, as a searching list reads it.
 *
 * @param mixed $q the request's q
 * @return array [{id, text}]
 */
function pg_product_choice_results($q)
{
    $results = array();

    foreach (pg_product_choice_texts(pg_product_choice_ids($q)) as $id => $text) {
        $results[] = array('id' => $id, 'text' => $text);
    }

    return $results;
}

/**
 * Answers a product search in JSON, a refusal too, and stops: a screen's own
 * gate would send a page, which a fetch() reads as broken JSON.
 *
 * @param bool     $may  whether the user may open the screen that searches
 * @param callable $find the request's q => results
 */
function pg_product_choice_answer($may, $find)
{
    $signed_in = defined('USER_LOGGED_IN') && (USER_LOGGED_IN === true);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');

    if (!$signed_in || ($may !== true)) {
        http_response_code(403);
        $answer = array('error' => $signed_in ? lang('Access denied') : lang('Your session has expired. Reload the page and sign in again.'), 'results' => array());
    } else {
        $answer = array('results' => $find($_GET['q'] ?? ''));
    }

    echo json_encode($answer, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    exit();
}
