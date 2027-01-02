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
