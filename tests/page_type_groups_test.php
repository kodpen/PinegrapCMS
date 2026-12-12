<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the groups of the page type picker (select_page_type(), shared by
 * Create Page, Edit Page and the Pages list's quick edit): the same values
 * are offered whatever the grouping, and the chosen type stays selected.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('ECOMMERCE', 'FORMS', 'CALENDARS', 'AFFILIATE_PROGRAM') as $pg_page_type_groups_module) {
	if (!defined($pg_page_type_groups_module)) {
		define($pg_page_type_groups_module, true);
	}
}

/**
 * A staff user (Manager), who is offered every type of the modules on.
 */
function pg_page_type_groups_staff()
{
	return array('role' => 2, 'manage_calendars' => true);
}

/**
 * The option values of the picker, in order.
 */
function pg_page_type_groups_values($html)
{
	preg_match_all('/<option value="([^"]*)"/', $html, $matches);
	return $matches[1];
}

function test_page_type_picker_offers_the_same_values()
{
	$values = pg_page_type_groups_values(select_page_type('', pg_page_type_groups_staff()));
	$expected = array('standard', 'change password', 'set password', 'email a friend', 'error', 'folder view', 'forgot password', 'login', 'logout', 'photo gallery', 'search results', 'registration entrance', 'registration confirmation', 'membership entrance', 'membership confirmation', 'my account', 'my account profile', 'email preferences');
	if (ECOMMERCE === true) {
		$expected = array_merge($expected, array('view order', 'update address book'));
	}
	if (FORMS === true) {
		$expected = array_merge($expected, array('custom form', 'custom form confirmation', 'form list view', 'form item view', 'form view directory'));
	}
	if (CALENDARS === true) {
		$expected = array_merge($expected, array('calendar view', 'calendar event view'));
	}
	if (ECOMMERCE === true) {
		$expected = array_merge($expected, array('catalog', 'catalog detail', 'express order', 'order form', 'shopping cart', 'shipping address and arrival', 'shipping method', 'billing information', 'order preview', 'order receipt'));
	}
	if (AFFILIATE_PROGRAM === true) {
		$expected = array_merge($expected, array('affiliate sign up form', 'affiliate sign up confirmation', 'affiliate welcome'));
	}

	$sorted_values = $values;
	sort($sorted_values);
	sort($expected);
	pg_assert_same($expected, $sorted_values, 'the picker offers the same type values');
	pg_assert_same(count($values), count(array_unique($values)), 'no type is offered twice');
}

function test_page_type_picker_keeps_the_chosen_type()
{
	foreach (array('login', 'error', 'search results', 'set password') as $type) {
		$html = select_page_type($type, pg_page_type_groups_staff());
		pg_assert_contains('<option value="' . $type . '" selected="selected">', $html, $type . ' stays selected');
		pg_assert_same(1, substr_count($html, 'selected="selected"'), $type . ': one selected option');
	}
}
