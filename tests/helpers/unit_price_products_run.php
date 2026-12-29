<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks pg_unit_price_products() for products one by one, as a catalog page
 * does, in a PHP of its own on a made-up product table. Prints one JSON object
 * for tests/large_site_lists_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$queries = 0;

function pg_schema_has($table, $column = null)
{
    return true;
}

// Every third product has a content, and those past 20,000 do not exist.
function db_items($sql)
{
    global $queries;

    $queries++;
    preg_match('/IN \(([^)]*)\)/', $sql, $ids);
    $rows = array();

    foreach (array_map('intval', explode(',', $ids[1])) as $id) {
        if (($id % 3 === 0) && ($id <= 20000)) {
            $rows[] = array('id' => (string) $id, 'content_amount' => '250.0000', 'content_unit' => 'g', 'gift_card' => '0', 'selection_type' => 'quantity');
        }
    }

    return $rows;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/unit_price.php');

// 3,000 asks of a product known before, in microseconds each.
$each = function () {
    $best = INF;

    for ($round = 0; $round < 3; $round++) {
        $start = microtime(true);

        for ($i = 0; $i < 3000; $i++) {
            pg_unit_price_products(array(1 + $i % 100));
        }

        $best = min($best, microtime(true) - $start);
    }

    return $best / 3000 * 1000000;
};

$out = array();
pg_unit_price_products(range(1, 100));
$out['few'] = $each();
$all = pg_unit_price_products(range(1, 20000));
$out['many'] = $each();
$out['found'] = count($all);
$out['queries'] = $queries;
$out['mixed'] = array_keys(pg_unit_price_products(array('6', 4, 3, 6, 0, '', 20001, 20004)));
$out['row'] = pg_unit_price_products(6)[6]['content_unit'];
$out['again'] = $queries;
pg_unit_price_products(array(20001, 20004));
$out['none_again'] = $queries;

echo json_encode($out);
