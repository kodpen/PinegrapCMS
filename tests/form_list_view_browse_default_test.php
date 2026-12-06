<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the browse field a form list view expands by default
 * (pg_form_list_view_browse_default(), includes/fn/forms.php): only one of
 * the view's ticked browse fields is kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_form_list_view_browse_default_keeps_a_ticked_field()
{
	pg_assert_same(12, pg_form_list_view_browse_default('12', array('7', '12')));
	pg_assert_same(7, pg_form_list_view_browse_default(7, array(7)));
}

function test_form_list_view_browse_default_drops_an_unticked_field()
{
	pg_assert_same(0, pg_form_list_view_browse_default('12', array('7')));
	pg_assert_same(0, pg_form_list_view_browse_default('12', array()));
}

function test_form_list_view_browse_default_none_and_bad_values()
{
	pg_assert_same(0, pg_form_list_view_browse_default('', array('7')));
	pg_assert_same(0, pg_form_list_view_browse_default('0', array('0')));
	pg_assert_same(0, pg_form_list_view_browse_default(array('7'), array('7')));
	pg_assert_same(0, pg_form_list_view_browse_default('7x', array('7')));
}
