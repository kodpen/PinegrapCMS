<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The notice a product save and a product creation leave on the next screen
 * (pg_product_saved_text() in includes/fn/product_list.php): a sentence that
 * names the product, not the Site Log's line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

function test_product_saved_notice_names_the_product()
{
	pg_assert_same('Product saved: Wall Clock', pg_product_saved_text(' Wall Clock ', 'PGS-2003'), 'the name that was typed');
	pg_assert_same('Product saved: PGS-2003', pg_product_saved_text('  ', 'PGS-2003'), 'the SKU when there is no name');
	pg_assert_same('Product saved: PGS-2003', pg_product_saved_text(null, 'PGS-2003'), 'no row read');
	pg_assert_same('Product saved: Table &amp; &lt;Chair&gt;', pg_product_saved_text('Table & <Chair>', 'PGS-2003'), 'escaped for the notice');
}

function test_product_saved_notice_is_not_the_log_line()
{
	foreach (array('edit_product.php' => 1, 'add_product.php' => 2) as $file => $notices) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, preg_match('/(add_notice\(|\$notice = )lang\(array\(\'string\' => \'product \(/', $source), $file . ': no log line in a notice');
		pg_assert_same($notices, substr_count($source, 'pg_product_saved_notice('), $file . ': its own notice');
		pg_assert_same(1, preg_match('/log_activity\(\s*lang\(array\(\'string\' => \'product \(\{var:1\}\) was (updated|created)\'/', $source), $file . ': the log line stays');
	}
}
