<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two orders of one person that give or take access at the same
 * moment: each reads the end of the folder access or the membership only
 * once the other has written its own (pg_order_access_in_turn()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');

function test_order_access_in_turn_lock_names()
{
	$name = pg_order_access_lock_name('folder', 7, 'shop');

	pg_assert_true(strlen($name) <= 64, 'MySQL takes no longer name');
	pg_assert_same($name, pg_order_access_lock_name('folder', '7', 'shop'));
	pg_assert_true($name !== pg_order_access_lock_name('folder', 8, 'shop'), 'another person waits for nobody');
	pg_assert_true($name !== pg_order_access_lock_name('member', 7, 'shop'), 'a folder and a membership are two things');
	pg_assert_true($name !== pg_order_access_lock_name('folder', 7, 'shop_2'), 'the names belong to the whole database server');
	pg_assert_same(pg_order_access_lock_name('member', 'ab-1', 'shop'), pg_order_access_lock_name('member', ' AB-1', 'shop'), 'a member number as the database compares it');
}

// What reads an end and writes another one does both inside its turn.
function test_order_access_in_turn_reads_and_writes_together()
{
	foreach (array(
		'pg_order_complete_line_membership'    => 'pg_order_complete_line_membership_in_turn(',
		'pg_order_complete_line_folder_access' => 'pg_order_complete_line_folder_access_in_turn(',
		'pg_order_folder_access_take_back'     => 'pg_order_folder_access_take_back_in_turn(',
		'pg_order_folder_access_profile_ended' => 'pg_order_folder_access_profile_ended_in_turn(',
		'pg_order_membership_take_back'        => 'pg_order_membership_take_back_in_turn(',
	) as $function => $work) {
		$source = pg_test_function_source($function);
		$turn = strpos($source, 'pg_order_access_in_turn(');

		pg_assert_true(($turn !== false) && ($turn < (int) strpos($source, $work)), $function . ' takes its turn');
		pg_assert_false((bool) preg_match('/\b(UPDATE|DELETE FROM|INSERT INTO)\b/', $source), $function . ' writes nothing outside it');
	}
}
