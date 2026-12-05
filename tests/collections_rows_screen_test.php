<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a collection's rows field on the panel's record screens
 * (includes/fn/collection_rows.php): a required rows field asks for one row
 * from the rows the record will hold, not from the field's own posted value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_collections_rows_screen_refusal_counts_the_rows_kept()
{
	$row = array(array('code' => '', 'values' => array()));

	pg_assert_same('', pg_coll_rows_screen_refusal($row, array(), true, true, 'Steps'), 'a new row fills a required field');
	pg_assert_same('', pg_coll_rows_screen_refusal(null, array('a1'), true, true, 'Steps'), 'a list not sent keeps the stored rows');
	pg_assert_contains('at least one row', pg_coll_rows_screen_refusal(array(), array('a1'), true, true, 'Steps'), 'every row removed');
	pg_assert_contains('at least one row', pg_coll_rows_screen_refusal(null, array(), true, true, 'Steps'), 'no list and no stored row');
	pg_assert_same('', pg_coll_rows_screen_refusal(array(), array(), true, false, 'Steps'), 'saved for later asks no row');
	pg_assert_same('', pg_coll_rows_screen_refusal(array(), array(), false, true, 'Steps'), 'an optional field may stay empty');
}
