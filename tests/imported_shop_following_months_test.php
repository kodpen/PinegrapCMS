<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a shop and its articles brought in from WordPress meet in
 * the months after (includes/import/, includes/fn/importers.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(__DIR__ . '/privacy_copied_texts_test.php');

// The helper's answers, run once; null when PHP cannot be started again.
function pg_test_imported_shop_months()
{
    static $answers = null;

    if (($answers === null) && function_exists('exec') && extension_loaded('pdo_sqlite')) {
        $lines = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/imported_shop_months_run.php') . ' 2>&1', $lines);
        $answers = json_decode(implode("\n", $lines), true);
        pg_assert_true(is_array($answers) && !isset($answers['error']), 'the run answers: ' . mb_substr(implode(' ', $lines), -600));
    }

    return is_array($answers) ? $answers : null;
}

// ---- A product without a price ----

function test_imported_shop_product_without_a_price_is_not_sold()
{
    if (($a = pg_test_imported_shop_months()) === null) {
        return;
    }

    pg_assert_same(0, $a['no_price']['enabled'], 'off, or it would be ordered for nothing');
    pg_assert_contains('It has no price in the file', $a['no_price']['reason'], 'and the report says so');
    pg_assert_same('', $a['no_price_draft']['reason'], 'nothing to say of one that was off already');
    pg_assert_same(1, $a['free']['enabled'], 'a price of 0 is a free product');
}

// ---- The barcode as GTIN ----

function test_imported_shop_barcode_is_the_gtin_too()
{
    if (($a = pg_test_imported_shop_months()) === null) {
        return;
    }

    pg_assert_same(array('4006381333931', '4006381333931'), array($a['barcode']['gtin'], $a['barcode']['barcode']), 'the feeds read the GTIN, the till the barcode');
    pg_assert_same(array('', 'CUP-77'), array($a['own_code']['gtin'], $a['own_code']['barcode']), 'the shop\'s own code is no GTIN');
}

// ---- One an order ----

function test_imported_shop_sold_individually()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/import/woocommerce.php');

    $sale = pg_import_woocommerce_sale(array('sold individually?' => '1'));
    pg_assert_true($sale['one_per_order'], 'the product');
    pg_assert_true(pg_import_woocommerce_sale(array('sold individually?' => '0'), $sale)['one_per_order'], 'and each of its variations');
    pg_assert_false(pg_import_woocommerce_sale(array())['one_per_order'], 'a file without the column');

    if (($a = pg_test_imported_shop_months()) === null) {
        return;
    }

    pg_assert_same(array(1, 1, 0), array($a['one']['most'], $a['set']['most'], $a['free']['most']), 'Max. Quantity of a product, of a variation, and of one without the mark');
}

// ---- The categories of a product with variations ----

function test_imported_shop_set_goes_into_one_category()
{
    if (($a = pg_test_imported_shop_months()) === null) {
        return;
    }

    pg_assert_same('Tees', $a['set_under'], 'the category inside the one named beside it');
    pg_assert_same(array('top', 'Clothing', 'Tees'), $a['groups'], 'no empty group for the others');
    pg_assert_contains('it is in Clothing > Tees, and not in Gifts, Sale.', $a['set']['reason'], 'which the report names');

    $notes = array();
    pg_assert_same(array(array('Gifts')), pg_import_product_set_category(array(array('Gifts'), array('Gifts'), array('Gift')), $notes), 'the first; named twice it is one');
    pg_assert_same(1, count($notes), '"Gift" is no upper category of "Gifts"');
    pg_assert_same(array(), pg_import_product_set_category(array(), $notes), 'none');
}

