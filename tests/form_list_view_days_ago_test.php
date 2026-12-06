<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day count of a form list view filter's "Day(s) Ago" dynamic
 * value (pg_form_list_view_days_ago(), includes/fn/forms.php): a whole
 * number from 0, empty for today.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_form_list_view_days_ago_reads_whole_numbers()
{
	pg_assert_same(0, pg_form_list_view_days_ago(''));
	pg_assert_same(0, pg_form_list_view_days_ago('0'));
	pg_assert_same(7, pg_form_list_view_days_ago(' 7 '));
	pg_assert_same(4294967295, pg_form_list_view_days_ago('4294967295'));
}

function test_form_list_view_days_ago_refuses_other_text()
{
	pg_assert_same(null, pg_form_list_view_days_ago('-3'));
	pg_assert_same(null, pg_form_list_view_days_ago('1.5'));
	pg_assert_same(null, pg_form_list_view_days_ago('week'));
	pg_assert_same(null, pg_form_list_view_days_ago('4294967296'));
	pg_assert_same(null, pg_form_list_view_days_ago(array('7')));
	pg_assert_same(null, pg_form_list_view_days_ago(null));
}
