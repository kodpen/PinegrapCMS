<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the restore of a cancelled order whose place in a pre-order's
 * limit was sold meanwhile (includes/fn/preorder_restore.php): how many units
 * go over the limit, and that each door of the restore says so.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_restore.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');

function test_preorder_restore_over()
{
	pg_assert_same(array(504 => 1), pg_preorder_restore_over(array(504 => 1), array(504 => 0)), 'its place was sold');
	pg_assert_same(array(501 => 2), pg_preorder_restore_over(array(501 => 5, 504 => 1), array(501 => 3, 504 => 1)), 'only the units beyond what is left');
	pg_assert_same(array(), pg_preorder_restore_over(array(501 => 3), array(501 => 3)), 'the last places');
	pg_assert_same(array(), pg_preorder_restore_over(array(501 => 3), array(501 => null)), 'no limit, or the product is out');
	pg_assert_same(array(), pg_preorder_restore_over(array(), array()));
}

function test_preorder_restore_notice()
{
	pg_assert_same('', pg_preorder_restore_notice(''));
	pg_assert_contains('Harbour last map × 1', pg_preorder_restore_notice('Harbour last map × 1'));
}

function test_preorder_restore_button_asks()
{
	pg_assert_contains('pre-order limit: Harbour last map × 1.', pg_order_view_restore_button('cancelled', false, array(array('text' => pg_preorder_restore_notice('Harbour last map × 1')))));
	pg_assert_same(false, strpos(pg_order_view_restore_button('cancelled'), 'pre-order limit'), 'nothing goes over');
}

// The order screen (includes/fn/order_restore_said.php), the Workspace and,
// for every door, the Site Log.
function test_preorder_restore_doors_say_it()
{
	foreach (array('/includes/fn/order_restore_said.php', '/includes/workspace/changes.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		pg_assert_same(1, preg_match('/=>? pg_preorder_restore_over_text\(/', $source), $file . ' reads it');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_same(true, strpos($source, '$found = pg_order_restore_preview($order_id)') < strpos($source, 'db(pg_order_restore_sql($order_id'), 'read before its own units count as sold');
}
