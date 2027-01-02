<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for shops brought in from Shopify, Squarespace, Webflow and Wix
 * (includes/import/): where an old product address leads, and the cells a
 * spreadsheet program rewrites when it saves an export again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

// The product destination of a redirect, asked with a database that answers
// $group_id to the one query it makes. Both functions run in a namespace of
// their own, so the stand-ins are found first.
function pg_test_import_platforms_destination($group_id)
{
    $GLOBALS['pg_test_import_platforms_group'] = $group_id;

    if (!function_exists('PgTestImportPlatforms\\db_value')) {
        $source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php');
        $texts = '';

        foreach (array('pg_import_redirect_product_set', 'pg_import_redirect_destination') as $name) {
            if (preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match)) {
                $texts .= $match[0] . "\n";
            }
        }

        eval('namespace PgTestImportPlatforms;
            function db_value($sql) { $GLOBALS["pg_test_import_platforms_sql"] = $sql; return $GLOBALS["pg_test_import_platforms_group"]; }
            function pg_catalog_bin_live_sql($table) { return " AND (" . $table . ".recycled = 0)"; }
            function pg_import_product_page() { return 9; }
            ' . $texts);
    }

    return \PgTestImportPlatforms\pg_import_redirect_destination('product', 5);
}

function test_import_platforms_old_address_opens_the_choice_of_variations()
{
    pg_assert_same(
        array('destination_type' => 'product_group', 'product_group_id' => 71, 'page_id' => 9),
        pg_test_import_platforms_destination('71'),
        'the old address of a product with variations opens the page they are chosen on'
    );
    pg_assert_contains("display_type = 'select'", (string) ($GLOBALS['pg_test_import_platforms_sql'] ?? ''), 'a category the product is filed in is not that page');
    pg_assert_same(
        array('destination_type' => 'product', 'product_id' => 5, 'page_id' => 9),
        pg_test_import_platforms_destination(false),
        'a product without variations opens its own page'
    );
}

// The readers and what they call, loaded once.
function pg_test_import_platforms_load()
{
    foreach (array('fn/importers', 'import/shopify', 'import/squarespace', 'import/webflow', 'import/wix', 'import/write_contact', 'import/write_record', 'import/write_product') as $file) {
        require_once(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php');
    }
}

function test_import_platforms_translated_true_and_false()
{
    pg_test_import_platforms_load();

    foreach (array(array('DOĞRU', 'YANLIŞ'), array('WAHR', 'FALSCH'), array('VRAI', 'FAUX'), array('VERDADERO', 'FALSO')) as $words) {
        list($yes, $no) = $words;
        $shopify = array('handle' => 'tee', 'title' => 'Tee', 'status' => 'active', 'variant price' => '5.00');
        $item = pg_import_shopify_product(array($shopify + array('published' => $no, 'variant taxable' => $no, 'variant requires shipping' => $no)));
        pg_assert_same(array(false, false, false), array($item['data']['enabled'], $item['data']['taxable'], $item['data']['shippable']), 'Shopify, ' . $no);
        pg_assert_true(pg_import_shopify_yes($yes), 'Shopify, ' . $yes);

        $wix = array('handleid' => 'a', 'fieldtype' => 'Product', 'name' => 'Tee', 'price' => '5', 'visible' => $no);
        pg_assert_same(false, pg_import_wix_product(array($wix), 2)['data']['enabled'], 'a hidden Wix product, ' . $no);
        pg_assert_same(true, pg_import_wix_product(array(array('visible' => $yes) + $wix), 2)['data']['enabled'], 'a shown one, ' . $yes);

        $webflow = array('product handle' => 'kit', 'product name' => 'Kit', 'product type' => 'Physical', 'variant price' => '3', 'requires shipping' => $no);
        $item = pg_import_webflow_product(array($webflow + array('product archived' => $yes)), 2);
        pg_assert_same(array(false, false), array($item['data']['enabled'], $item['data']['shippable']), 'an archived Webflow product, ' . $yes);
        pg_assert_same(true, pg_import_webflow_product(array($webflow + array('product archived' => $no)), 2)['data']['enabled'], 'one on sale, ' . $no);

        pg_assert_true(pg_import_contact_subscribed($yes), 'consent, ' . $yes);
        pg_assert_same(array(false, true), array(pg_import_contact_subscribed($no), pg_import_contact_unsubscribed($no)), 'no consent, ' . $no);
    }

    foreach (array('Never subscribed', 'Pending', 'Not set', '', '-') as $status) {
        pg_assert_same(array(false, false), array(pg_import_contact_subscribed($status), pg_import_contact_unsubscribed($status)), 'no answer: ' . $status);
    }
}

function test_import_platforms_grouped_stock()
{
    pg_test_import_platforms_load();

    foreach (array('1,000' => 1000, '1.000' => 1000, '12.345.678' => 12345678, '12' => 12, '2.0' => 2, '-3' => 0, '0' => 0) as $cell => $count) {
        $cell = (string) $cell;
        pg_assert_same($count, pg_import_shopify_stock(array('variant inventory tracker' => 'shopify', 'variant inventory qty' => $cell)), 'Shopify, ' . $cell);
        pg_assert_same($count, pg_import_squarespace_stock(array('stock' => $cell)), 'Squarespace, ' . $cell);
        pg_assert_same($count, pg_import_webflow_stock(array('variant inventory' => $cell)), 'Webflow, ' . $cell);
        pg_assert_same($count, pg_import_wix_stock($cell), 'Wix, ' . $cell);
    }

    foreach (array('', 'Unlimited', '0.500', '1,00') as $cell) {
        pg_assert_same(($cell === '0.500') ? 0 : null, pg_import_squarespace_stock(array('stock' => $cell)), 'no grouped count: ' . $cell);
    }

    pg_assert_same(0, pg_import_shopify_stock(array('variant inventory tracker' => 'shopify', 'variant inventory qty' => '')), 'tracked with an empty count');
}

function test_import_platforms_webflow_taxable()
{
    pg_test_import_platforms_load();
    $row = array('product handle' => 'book', 'product name' => 'Book', 'product type' => 'Physical', 'variant price' => '3');

    foreach (array('FALSE' => false, 'true' => true, '' => null) as $cell => $taxable) {
        $data = pg_import_webflow_product(array($row + array('product taxable' => $cell)), 2)['data'];
        pg_assert_same($taxable, $data['taxable'] ?? null, 'Product Taxable: ' . $cell);
    }

    pg_assert_same(null, pg_import_webflow_product(array($row), 2)['data']['taxable'] ?? null, 'a file without the column leaves it to the import\'s answer');
}

function test_import_platforms_decimal_comma_weight()
{
    pg_test_import_platforms_load();

    foreach (array('1200.5' => '1200.5', '1200,5' => '1200.5', '1,200' => '1200', '1.200,5' => '1200.5', '1,200.5' => '1200.5', '250,0' => '250') as $cell => $grams) {
        pg_assert_same(pg_import_measure($grams, 'g', 'weight'), pg_import_shopify_weight(array('variant grams' => $cell)), 'grams written ' . $cell);
    }

    pg_assert_same('', pg_import_shopify_weight(array('variant grams' => 'abc')), 'no number');
}

function test_import_platforms_apostrophe_before_a_code()
{
    pg_test_import_platforms_load();
    $row = pg_import_contact_from_columns(
        array('col_0' => "'50667", 'col_1' => "'+49 170 1234567", 'col_2' => "'0212 555 11 22", 'col_3' => "'s-Hertogenbosch"),
        array('business_zip_code' => 'col_0', 'mobile_phone' => 'col_1', 'business_phone' => 'col_2', 'business_city' => 'col_3')
    );
    pg_assert_same(
        array('50667', '+49 170 1234567', '0212 555 11 22', "'s-Hertogenbosch"),
        array($row['business_zip_code'], $row['mobile_phone'], $row['business_phone'], $row['business_city']),
        'the mark that keeps a number text is dropped, the letter of a name is not'
    );
}

function test_import_platforms_picture_reasons_are_translated()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/import/media.php');

    // The words of pg_curl_run() and curl's error number => the sentence.
    $cases = array(
        array('Could not resolve host: old.example', 6, 'The address does not resolve.'),
        array('Failed to connect to old.example port 443', 7, 'could not be reached'),
        array('Operation timed out after 15001 milliseconds', 28, 'the site did not answer in time'),
        array('SSL certificate problem: certificate has expired', 60, 'its certificate could not be verified'),
        array('', 0, 'no answer'),
        array('Recv failure: Connection reset by peer', 56, 'Recv failure: Connection reset by peer'),
    );

    foreach ($cases as $case) {
        pg_assert_same(lang($case[2]), pg_import_media_transport_text($case[0], $case[1]), $case[0]);
    }

    // The sentences of api_http_check_url() are keys of the language packs.
    $source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    preg_match_all("/'ok' => false, 'ip' => [^,]+, 'error' => '([^']+)'/", $source, $sentences);
    $own = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/import/media.php');
    pg_assert_true(count($sentences[1]) >= 5, 'the refusals are found');

    foreach ($sentences[1] as $sentence) {
        pg_assert_contains("lang('" . $sentence . "')", $own, 'said in the panel\'s language');
    }
}
