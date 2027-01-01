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

// ---- The name of an author ----

function test_imported_shop_article_keeps_its_byline()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/import/write_user.php');

    $name = function ($author) {
        return array_values(pg_import_user_name($author));
    };

    pg_assert_same(array('Mara', 'Kiln', ''), $name(array('login' => 'mk', 'name' => 'Kiln  Mara', 'first' => 'Mara', 'last' => 'Kiln')), 'in either order');
    pg_assert_same(array('', '', 'The Kiln'), $name(array('login' => 'mk', 'name' => 'The Kiln', 'first' => 'Mara', 'last' => 'Kiln')), 'a pen name hides the real one here too');
    pg_assert_same(array('Mara', 'Kiln', ''), $name(array('login' => 'mk', 'name' => 'MK', 'first' => 'Mara', 'last' => 'Kiln')), 'the login is not shown');
    pg_assert_same(array('', '', ''), $name(array('login' => 'mk', 'name' => 'mk@old.example')), 'nor an address');

    if (($a = pg_test_imported_shop_months()) === null) {
        return;
    }

    pg_assert_same(array('Mara', 'Kiln'), array($a['byline']['mara']['first_name'], $a['byline']['mara']['last_name']), 'the record names the contact that holds the name');
    pg_assert_same('Team Clay', $a['byline']['team']['nickname'], 'a name of its own');
    pg_assert_same(array('', 0), array((string) $a['byline']['mara']['email_address'], (int) $a['byline']['mara']['opt_in']), 'without the address, not subscribed');
    pg_assert_same(array(null, 1), array($a['byline']['bot'], $a['posts']['bot']), 'a login is no name: the record names no contact');
}

// ---- The shop's own posts in the WordPress export ----

function test_imported_shop_products_of_the_export_are_no_articles()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/import/wordpress.php');

    $read = function ($type, $status, $meta = '', $link = 'https://old.example/product/mug/') {
        $item = simplexml_load_string('<item xmlns:wp="http://wordpress.org/export/1.2/"><title>Mug</title><link>' . $link . '</link><wp:post_id>101</wp:post_id><wp:post_type>' . $type . '</wp:post_type><wp:status>' . $status . '</wp:status>'
            . (($meta !== '') ? '<wp:postmeta><wp:meta_key>_stock_status</wp:meta_key><wp:meta_value>instock</wp:meta_value></wp:postmeta><wp:postmeta><wp:meta_key>_sku</wp:meta_key><wp:meta_value>' . $meta . '</wp:meta_value></wp:postmeta>' : '') . '</item>');

        return pg_import_wp_item($item, array('key' => 'old.example', 'ns' => 'http://wordpress.org/export/1.2/', 'authors' => array()));
    };

    pg_assert_same(array(array(
        'kind' => 'redirect', 'source_key' => 'redirect:old.example:post:101', 'title' => 'Mug',
        'data' => array('from' => 'https://old.example/product/mug/', 'product' => array('key' => 'woo:product:101', 'sku' => 'MUG', 'name' => 'Mug')),
    )), $read('product', 'publish', 'MUG'), 'a product is its old address');
    pg_assert_same(array(), $read('product', 'draft', 'MUG'), 'a draft had none');
    pg_assert_same(array(), $read('product', 'publish', 'MUG', 'https://old.example/?post_type=product&amp;p=101'), 'nor has a link without a path');

    foreach (array('product_variation', 'shop_coupon', 'shop_order_placehold') as $type) {
        pg_assert_same(array(), $read($type, 'publish'), $type);
    }

    $content = $read('product', 'publish');
    pg_assert_same('record', $content[0]['kind'], 'a catalogue without WooCommerce is content, as before');
}

function test_imported_shop_old_product_address_finds_the_product()
{
    if (($a = pg_test_imported_shop_months()) === null) {
        return;
    }

    pg_assert_same(array_fill_keys(array_keys($a['leads']), true), $a['leads'], 'the product the products file made, and no other');
    pg_assert_contains('skipped: No WooCommerce products file', $a['no_product'], 'told when there is none');
}

// ---- The group the categories go under ----

function test_imported_shop_group_row_says_where_an_empty_choice_leads()
{
    foreach (array('woocommerce', 'shopify') as $kind) {
        require_once(PG_FUNCTIONS_DIR . '/includes/import/' . $kind . '.php');
        $row = call_user_func('pg_import_' . $kind . '_mapping', '')['product_group'];
        pg_assert_same('At the top of the catalog', $row['first'] ?? '', $kind . ': not "Leave out", as the categories are made there');
        pg_assert_contains('choose the group your shop page lists', $row['help'] ?? '', $kind);
    }
}

// ---- Prices that hold their tax ----

function test_imported_shop_check_says_how_prices_are_read()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

    pg_assert_contains('customers would pay it twice', pg_import_price_tax_sentence(true, false), 'the tax is added here');
    pg_assert_contains('a customer pays the price in the file', pg_import_price_tax_sentence(true, true), 'the prices hold it here');
    pg_assert_same('', pg_import_price_tax_sentence(false, true), 'no tax');
}

// ---- A comment's writer asks for erasure ----

function test_imported_shop_erasure_names_the_comments_without_an_address()
{
    $tables = array(
        'comments'     => array(array('id' => 1, 'name' => 'Vera', 'created_user_id' => 0, 'remote_actor' => ''), array('id' => 2, 'name' => 'Written here', 'created_user_id' => 0, 'remote_actor' => '')),
        'import_items' => array(array('id' => 1, 'import_id' => 5, 'kind' => 'comment', 'item_id' => 1, 'source_key' => 'old:comment:9')),
    );
    $nameless = privacy_copied_texts_test_run(array('scope' => array('plain_emails' => array('vera@old.example'), 'emails' => array('vera@old.example')), 'tables' => $tables));

    pg_assert_same(1, $nameless['left1']['imported_comments']['rows'] ?? 0, 'with no name on file the imported comments are to be looked at');
    pg_assert_contains('view_comments.php', $nameless['html1'], 'with a link to the list');

    $named = privacy_copied_texts_test_run(array('scope' => array(), 'titles' => array('Vera Visitor'), 'tables' => $tables));
    pg_assert_false(isset($named['left1']['imported_comments']), 'a name is looked for by itself');
}
