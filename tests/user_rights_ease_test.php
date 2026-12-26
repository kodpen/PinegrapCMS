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

function test_user_rights_ease_rows_sit_under_named_sections()
{
	$ui = user_rights_ease_test_ui();

	preg_match_all('/pg-perms-section">([^<]*)<|data-pg-perm="([a-z]+)"/', $ui['rows'], $m, PREG_SET_ORDER);

	$order = array();
	foreach ($m as $hit) {
		$order[] = ($hit[1] !== '') ? '#' . $hit[1] : $hit[2];
	}

	pg_assert_same(array(
		'#Work on the website', 'content', 'shared', 'calendars', 'ads',
		'#Work with contacts and visitors', 'contacts', 'visitors',
		'#Run the store and the books', 'commerce', 'erp',
		'#Work with the team', 'workspace',
		'#See private pages as a visitor', 'private',
	), $order, 'each row under the section that says what it lets the person do');
}

function test_user_rights_ease_sections_keep_build_order_within()
{
	$sorted = pg_user_permission_sections(array(
		array('id' => 'a', 'section' => 'store'),
		array('id' => 'b', 'section' => 'site'),
		array('id' => 'c', 'section' => 'store'),
		array('id' => 'd'),
	));

	pg_assert_same(array('b', 'd', 'a', 'c'), array_column($sorted, 'id'), 'sections in order, build order inside, no section reads as the website');
}

function test_user_rights_ease_rows_carry_their_sentence()
{
	$ui = user_rights_ease_test_ui();

	pg_assert_contains('data-pg-perm="commerce" data-pg-says="Sees and handles orders, and edits products, shipping and tax."', $ui['rows'], 'the store row says what it lets the person do');
	pg_assert_contains('data-pg-perm="private" data-pg-says="', $ui['rows'], 'every row carries one');

	$summary = pg_user_rights_summary();

	pg_assert_contains('id="pg_rights_summary" role="status"', $summary, 'the line is read out when it changes');
	pg_assert_contains('data-pg-role-2="Reaches content, the store and settings; not the design tools."', $summary, 'a manager is said in words');
	pg_assert_contains('data-pg-also="Also: {list}."', $summary, 'the finer rights keep the translator\'s word order');
}

function test_user_rights_ease_screens_draw_the_summary()
{
	foreach (array('add_user.php', 'edit_user.php', 'import_users.php') as $file) {
		pg_assert_contains('pg_user_rights_summary()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file . ' draws the line under the role cards');
	}
}

// The right alone does not open the workspace to somebody taken out of the
// team, so Edit User says so and leads to the list that holds the other gate.
function test_user_rights_ease_names_the_second_workspace_gate()
{
	$note = pg_user_permission_ws_team_note(true);

	pg_assert_contains('has no access, even with this right.', $note);
	pg_assert_contains('settings_workspace_team.php#pgset-ws-people"', $note, 'leads to Team members');

	$plain = pg_user_permission_ws_team_note(false);
	pg_assert_contains('has no access, even with this right.', $plain, 'said to everybody');
	pg_assert_same(false, strpos($plain, '<a '), 'no link to a category the reader may not open');
	pg_assert_contains('. pg_user_permission_ws_team_note(pg_settings_may_open(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php'), 'drawn on Edit User');
}
