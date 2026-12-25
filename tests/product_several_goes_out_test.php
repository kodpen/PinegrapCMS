<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what leaves the shop of a product with three options of a marked
 * attribute ("A product can have several of these") beside one of a plain
 * attribute: feeds, pack and pick sheets, an assistant's facts, marketplace
 * listings, the API and the Workspace's product changes. Attribute 1 is
 * Color, a plain one; 9, "Fits", is marked, and 91, 92 and 93 are the
 * machines a gasket fits.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The gasket's shop asked in a process of its own; null without SQLite.
function product_several_goes_out_test_shop($marked, $definitions = array(), $chosen = array())
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_several_goes_out_run.php') . ' '
		. escapeshellarg((string) json_encode(array('marked' => $marked, 'definitions' => $definitions, 'chosen' => $chosen))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	pg_assert_true(is_array($seen), (string) $output);

	return !empty($seen['skipped']) ? null : $seen;
}

function test_product_several_goes_out_feed_and_papers()
{
	$seen = product_several_goes_out_test_shop(array(9));

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('Red', 'A, B, C'), array_values($seen['feed'][7]), 'one value for each attribute, the options in the attribute\'s order');
	pg_assert_same('Fits', array_keys($seen['feed'][7])[1]);
	pg_assert_same(array('Color: Red', 'Fits: A, B, C'), $seen['pack'][7], 'the title once, no "nothing selected"');
	pg_assert_same(array('Color: Red'), $seen['pack'][8], 'a product with a plain attribute alone');
	pg_assert_same(array('Color: Red', 'Fits: A, B, C'), $seen['facts']);
}

function test_product_several_goes_out_unmarked_as_before()
{
	$seen = product_several_goes_out_test_shop(array());

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('Fits: C', 'Fits: A', 'Color: Red', 'Fits: B'), $seen['pack'][7], 'a line for each row, in the rows\' order');
	pg_assert_same(array('B', 'Red'), array_values($seen['feed'][7]), 'the last of them');
}
