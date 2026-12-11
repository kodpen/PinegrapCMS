<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rights section of Create User and Edit User
 * (includes/user_permissions.php): the fields it posts stay the same
 * whatever way it is laid out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/user_permissions.php');

// Every area drawn, each list holding one named box, the way the screens
// fill them.
function user_rights_ease_test_ui($values = array())
{
	$box = function ($name) {
		return '<input type="checkbox" name="' . $name . '" id="' . $name . '" value="1" class="check multiselect-checkbox" />';
	};

	return pg_user_permission_ui(array(
		'values' => $values,
		'panels' => array(
			'edit_tree'           => $box('edit_1'),
			'page_types'          => $box('page_type_standard'),
			'common_regions'      => $box('common_region_1'),
			'shared_components'   => $box('shared_component_1'),
			'menus'               => $box('menu_1'),
			'view_tree'           => $box('view_1'),
			'manage_forms_switch' => pg_user_permission_switch('manage_forms', 'yes', false, 'Forms'),
			'calendars'           => $box('calendar_1'),
			'commerce_switches'   => pg_user_permission_switch('view_card_data', '1', false, 'Card')
				. pg_user_permission_switch('manage_ecommerce_reports', '1', false, 'Reports')
				. pg_user_permission_switch('set_offline_payment', '1', false, 'Offline'),
			'erp_switches'        => pg_user_permission_switch('manage_erp_cash', '1', false, 'Cash')
				. pg_user_permission_switch('manage_erp_settings', '1', false, 'Settings'),
			'workspace_switches'  => pg_user_permission_switch('ws_assign', '1', false, 'Assign'),
			'ad_regions'          => $box('ad_region_1'),
			'contact_groups'      => $box('contact_group_1'),
		),
		'counts' => array(),
	));
}

// The name="…" and value="…" pairs of every field in the markup, sorted.
function user_rights_ease_test_fields($html)
{
	preg_match_all('/<input\s[^>]*>/is', $html, $inputs);

	$fields = array();

	foreach ($inputs[0] as $input) {
		if (!preg_match('/\sname="([^"]*)"/', $input, $name)) {
			continue;
		}

		$value = preg_match('/\svalue="([^"]*)"/', $input, $v) ? $v[1] : '';
		$fields[] = $name[1] . '=' . $value;
	}

	sort($fields);

	return $fields;
}

function test_user_rights_ease_posted_fields_stay_the_same()
{
	$ui = user_rights_ease_test_ui();

	pg_assert_same(array(
		'ad_region_1=1',
		'calendar_1=1',
		'common_region_1=1',
		'contact_group_1=1',
		'create_pages=1',
		'delete_pages=1',
		'edit_1=1',
		'manage_calendars=yes',
		'manage_contacts=yes',
		'manage_ecommerce=yes',
		'manage_ecommerce_reports=1',
		'manage_emails=yes',
		'manage_erp=1',
		'manage_erp_cash=1',
		'manage_erp_settings=1',
		'manage_forms=yes',
		'manage_visitors=yes',
		'manage_workspace=1',
		'menu_1=1',
		'page_type_standard=1',
		'publish_calendar_events=yes',
		'set_offline_payment=1',
		'shared_component_1=1',
		'view_1=1',
		'view_card_data=1',
		'ws_assign=1',
	), user_rights_ease_test_fields($ui['rows'] . $ui['panels']), 'the rights section posts the same names and values');
}

function test_user_rights_ease_role_cards_post_the_role()
{
	pg_assert_same(array('role=0', 'role=1', 'role=2', 'role=3'), user_rights_ease_test_fields(pg_user_role_cards(3, 0)), 'an administrator hands out every role');
	pg_assert_same(array('role=2', 'role=3'), user_rights_ease_test_fields(pg_user_role_cards(3, 2, true)), 'a manager sees two');
}
