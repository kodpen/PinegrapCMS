<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the result limits of a form list view (Maximum Number of
 * Results and Maximum Number of Results Per Page,
 * pg_form_list_view_result_limit(), includes/fn/forms.php): a whole number
 * from 0, empty for no limit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_form_list_view_result_limit_reads_whole_numbers()
{
	pg_assert_same(0, pg_form_list_view_result_limit(''));
	pg_assert_same(0, pg_form_list_view_result_limit('  '));
	pg_assert_same(0, pg_form_list_view_result_limit('0'));
	pg_assert_same(25, pg_form_list_view_result_limit(' 25 '));
	pg_assert_same(4294967295, pg_form_list_view_result_limit('4294967295'));
}

function test_form_list_view_result_limit_refuses_other_text()
{
	pg_assert_same(null, pg_form_list_view_result_limit('-5'));
	pg_assert_same(null, pg_form_list_view_result_limit('12.5'));
	pg_assert_same(null, pg_form_list_view_result_limit('12abc'));
	pg_assert_same(null, pg_form_list_view_result_limit('4294967296'));
	pg_assert_same(null, pg_form_list_view_result_limit(array('5')));
}
