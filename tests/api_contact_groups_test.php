<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's contact groups in
 * includes/api/resources/contact_groups.php: who reaches which groups and who
 * may make one, the group a create or a change writes, a member's choice for
 * the group's e-mail, the ids a members change takes and what it actually
 * changes, what contact_group.members_changed carries, the route table and the
 * scope that goes with it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/contact_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');

// An owner as api_load_owner() builds it.
function api_contact_groups_test_owner($role, $manage_contacts = false)
{
	return array(
		'id' => 9, 'username' => 'editor', 'role' => $role,
		'manage_ecommerce' => false, 'manage_contacts' => $manage_contacts, 'manage_forms' => false,
	);
}

function test_api_contact_groups_user_role_reaches_only_the_groups_given_to_it()
{
	pg_assert_same('', api_contact_group_owner_filter(api_contact_groups_test_owner(0)), 'administrator');
	pg_assert_same('', api_contact_group_owner_filter(api_contact_groups_test_owner(2)), 'manager');
	pg_assert_same(
		"contact_groups.id IN (SELECT contact_group_id FROM users_contact_groups_xref WHERE user_id = '9')",
		api_contact_group_owner_filter(api_contact_groups_test_owner(3, true)),
		'user with the contacts right'
	);
}

// The add screen opens from the manager role up; below that an account changes
// and removes the groups given to it, which the load filter already limits.
function test_api_contact_groups_only_the_manager_role_up_creates_one()
{
	pg_assert_true(api_contact_group_may_create(api_contact_groups_test_owner(0)), 'administrator');
	pg_assert_true(api_contact_group_may_create(api_contact_groups_test_owner(1)), 'designer');
	pg_assert_true(api_contact_group_may_create(api_contact_groups_test_owner(2)), 'manager');
	pg_assert_false(api_contact_group_may_create(api_contact_groups_test_owner(3, true)), 'user with the contacts right');
}

function test_api_contact_groups_a_new_group_starts_empty_and_without_subscription()
{
	pg_assert_same(array(
		'name' => 'Newsletter', 'description' => '', 'email_subscription' => 0, 'email_subscription_type' => 'open',
	), api_contact_group_fields(array('name' => '  Newsletter ')), 'name trimmed, subscription off, type open');

	pg_assert_same(array(
		'name' => 'VIP', 'description' => 'Early offers', 'email_subscription' => 1, 'email_subscription_type' => 'closed',
	), api_contact_group_fields(array(
		'name' => 'VIP', 'description' => 'Early offers', 'email_subscription' => true, 'subscription_type' => 'closed',
	)), 'everything sent');
}

function test_api_contact_groups_a_change_keeps_what_was_not_sent()
{
	$row = array(
		'name' => 'VIP', 'description' => 'Early offers', 'email_subscription' => '1', 'email_subscription_type' => 'closed',
	);

	pg_assert_same(array(
		'name' => 'VIP customers', 'description' => 'Early offers', 'email_subscription' => 1, 'email_subscription_type' => 'closed',
	), api_contact_group_fields(array('name' => 'VIP customers'), $row), 'only the name changes');

	pg_assert_same(array(
		'name' => 'VIP', 'description' => 'Early offers', 'email_subscription' => 0, 'email_subscription_type' => 'closed',
	), api_contact_group_fields(array('email_subscription' => false), $row), 'the type is kept while the subscription is off');

	pg_assert_same('', api_contact_group_fields(array('description' => ''), $row)['description'], 'an empty description clears it');
}

function test_api_contact_groups_members_changed_carries_who_actually_moved()
{
	pg_assert_same(array(
		'id' => 4, 'name' => 'Newsletter', 'added' => array(12, 15), 'removed' => array(9),
	), pg_contact_group_members_event('4', 'Newsletter', array('12', 15, 12, 0), array(9)), 'ids as integers, once each');

	pg_assert_same(array(
		'id' => 4, 'name' => 'Newsletter', 'added' => array(), 'removed' => array(9),
	), pg_contact_group_members_event(4, 'Newsletter', array(), array(9)), 'only taken out');

	pg_assert_same(null, pg_contact_group_members_event(4, 'Newsletter', array(), array()), 'nobody moved');
	pg_assert_same(null, pg_contact_group_members_event(0, '', array(3), array()), 'no group');
}

function test_api_contact_groups_a_member_who_never_chose_is_opted_in()
{
	pg_assert_same(true, api_contact_group_member_opt_in(null, true), 'no opt_in row');
	pg_assert_same(true, api_contact_group_member_opt_in('1', true), 'opted in');
	pg_assert_same(false, api_contact_group_member_opt_in('0', true), 'opted out');
	pg_assert_same(null, api_contact_group_member_opt_in('0', false), 'a group without subscription has no choice');
	pg_assert_same(null, api_contact_group_member_opt_in(null, false), 'nor without a row');
}

function test_api_contact_groups_member_from_its_columns()
{
	$row = array(
		'id' => '41', 'first_name' => 'Ayşe', 'last_name' => 'Kaya', 'email_address' => 'ayse@example.com',
		'company' => '', 'contact_opt_in' => '1', 'group_opt_in' => '0',
	);

	$member = api_contact_group_member_present($row, true);

	pg_assert_same(41, $member['contact_id']);
	pg_assert_same('ayse@example.com', $member['email']);
	pg_assert_same(true, $member['email_opt_in'], 'all campaigns on');
	pg_assert_same(false, $member['opt_in'], 'this group\'s e-mail off');

	$member = api_contact_group_member_present(array_merge($row, array('contact_opt_in' => '0', 'group_opt_in' => null)), true);

	pg_assert_same(false, $member['email_opt_in'], 'all campaigns off');
	pg_assert_same(true, $member['opt_in'], 'never chose');

	$member = api_contact_group_member_present($row, false);

	pg_assert_same(null, $member['opt_in'], 'group takes no subscriptions');

	pg_assert_same(array_keys(api_contact_group_member_schema()), array_keys($member), 'every field declared, in order');
}

function test_api_contact_groups_ids_are_positive_and_distinct()
{
	pg_assert_same(array(3, 5, 8), api_contact_group_ids_from(array('3', 5, 3, 0, -2, 'x', 8)));
	pg_assert_same(array(), api_contact_group_ids_from(null), 'nothing sent');
	pg_assert_same(array(), api_contact_group_ids_from(array()), 'empty list');
}

function test_api_contact_groups_members_change_counts_only_what_changes()
{
	$changes = pg_contact_group_member_changes(array(1, 2, 3), array(7, 8), array(2, 7));

	pg_assert_same(array(1, 3), $changes['add'], 'a member already there is not added again');
	pg_assert_same(array(7), $changes['remove'], 'a contact not in the group is not removed');

	$changes = pg_contact_group_member_changes(array(), array(4), array());

	pg_assert_same(array(), $changes['add']);
	pg_assert_same(array(), $changes['remove'], 'removing a non-member is not an error and changes nothing');
}

// opt_in is written only for the contacts in add; a call that only removes
// ignores it, so no query is built over an empty id list.
function test_api_contact_groups_opt_in_is_recorded_only_with_contacts_to_add()
{
	pg_assert_same(1, pg_contact_group_opt_in_choice(true, 1, array(5)), 'opt in');
	pg_assert_same(0, pg_contact_group_opt_in_choice(false, 1, array(5)), 'opt out');
	pg_assert_same(null, pg_contact_group_opt_in_choice(null, 1, array(5)), 'not sent');
	pg_assert_same(null, pg_contact_group_opt_in_choice(true, 0, array(5)), 'group without subscription');
	pg_assert_same(null, pg_contact_group_opt_in_choice(true, 1, array()), 'remove only');
	pg_assert_same(null, pg_contact_group_opt_in_choice(false, 1, array()), 'remove only, opt out');
}

// A group filled by rules says so, with the moment its last pass finished; a
// site before the database update that adds rules has hand groups only.
function test_api_contact_groups_answer_says_whether_rules_fill_the_group()
{
	$row = array(
		'id' => '4', 'name' => 'Lapsed buyers', 'description' => '', 'email_subscription' => '0',
		'email_subscription_type' => 'open', 'created_username' => '', 'created_timestamp' => '0',
		'last_modified_username' => '', 'last_modified_timestamp' => '0',
	);

	$before = api_contact_group_present($row, 0);

	pg_assert_false($before['by_rule'], 'no kind column: a hand group');
	pg_assert_same(null, $before['computed_at'], 'no kind column: never computed');

	$hand = api_contact_group_present($row + array('kind' => 'static', 'computed_at' => '1700000000'), 0);

	pg_assert_false($hand['by_rule'], 'static');
	pg_assert_same(null, $hand['computed_at'], 'a hand group has no pass');

	$dynamic = api_contact_group_present($row + array('kind' => 'dynamic', 'computed_at' => '0'), 3);

	pg_assert_true($dynamic['by_rule'], 'dynamic');
	pg_assert_same(null, $dynamic['computed_at'], 'not computed yet');

	$done = api_contact_group_present($row + array('kind' => 'dynamic', 'computed_at' => '1700000000'), 3);

	pg_assert_same(api_time(1700000000), $done['computed_at'], 'last pass');

	$schema = api_contact_group_schema();

	pg_assert_same('boolean', $schema['by_rule'], 'by_rule in the schema');
	pg_assert_same('datetime?', $schema['computed_at'], 'computed_at in the schema');
}

// Refresh now answers as the screen's action does, so a client asks again
// until done is true.
function test_api_contact_groups_refresh_answer_follows_the_pass()
{
	pg_assert_same(array(
		'id' => 4, 'done' => false, 'added' => 10, 'removed' => 2, 'members' => 58,
	), api_contact_group_refresh_answer(4, array('done' => false, 'added' => 10, 'removed' => 2, 'cursor' => 10000), '58'), 'a pass under way');

	pg_assert_same(array(
		'id' => 4, 'done' => true, 'added' => 0, 'removed' => 0, 'members' => 0,
	), api_contact_group_refresh_answer(4, array('done' => true, 'added' => 0, 'removed' => 0, 'cursor' => 0), null), 'done, empty');
}

// The members that hold a delete back are counted as on the group's screen:
// a link left by a deleted contact never holds it, and in a group filled by
// rules neither does a member its rules put in, which no hand can take out.
function test_api_contact_groups_delete_is_held_back_only_by_members_put_in_by_hand()
{
	pg_assert_same(
		"SELECT COUNT(DISTINCT contacts.id) FROM contacts_contact_groups_xref INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id WHERE contacts_contact_groups_xref.contact_group_id = '7'",
		api_contact_group_holding_members_sql('7', false),
		'a hand group: every member'
	);

	pg_assert_same(
		"SELECT COUNT(DISTINCT contacts.id) FROM contacts_contact_groups_xref INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id WHERE contacts_contact_groups_xref.contact_group_id = '7' AND contacts_contact_groups_xref.source <> 'rule'",
		api_contact_group_holding_members_sql(7, true),
		'a group filled by rules: the members its rules did not put in'
	);
}

// A recompute left half way keeps its state in a file, which the group's
// screen removes with the group; the API's delete does too.
function test_api_contact_groups_delete_removes_a_half_done_pass()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/contact_groups.php');
	$start = strpos($source, 'function api_contact_groups_delete(');
	$end = strpos($source, "\nfunction ", $start + 10);
	$body = substr($source, $start, $end - $start);

	pg_assert_true(strpos($body, 'api_contact_group_holding_members_sql(') !== false, 'counts the members that hold it back');
	pg_assert_true(strpos($body, 'pg_contact_group_delete($id)') !== false, 'deletes through the shared helper');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
	preg_match('/^function pg_contact_group_delete\\(.*?^\\}/ms', $source, $match);
	pg_assert_true(strpos($match[0] ?? '', 'pg_audience_state_write($id, null)') !== false, 'removes the state file of a pass under way');
}

function test_api_contact_groups_refresh_route_is_a_rehearsable_write()
{
	$route = null;

	foreach (api_schema() as $row) {
		if ($row['id'] === 'contact_groups.refresh') {
			$route = $row;
		}
	}

	pg_assert_true($route !== null, 'contact_groups.refresh is a route');
	pg_assert_same('POST', $route['method'], 'method');
	pg_assert_same('/contact-groups/{id}/refresh', $route['path'], 'path');
	pg_assert_same('api_contact_groups_refresh', $route['handler'], 'handler');
	pg_assert_true(!empty($route['dry_run']), 'takes dry_run');
}

function test_api_contact_groups_routes_reach_a_handler_under_the_contact_groups_scope()
{
	$found = 0;

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'contact_groups.') !== 0) {
			continue;
		}

		$found++;

		pg_assert_true(function_exists($route['handler']), $route['id'] . ': ' . $route['handler'] . '() exists');

		$write = ($route['method'] !== 'GET');

		pg_assert_same($write ? 'contact_groups:write' : 'contact_groups:read', $route['scope'], $route['id'] . ' scope');

		if ($write) {
			pg_assert_true(!empty($route['dry_run']), $route['id'] . ' takes X-Dry-Run');
		}
	}

	pg_assert_same(9, $found, 'list, get, create, update, delete and its POST form, members, the members change and the refresh');
}

// The router takes the first route that matches.
function test_api_contact_groups_routes_do_not_share_a_method_and_path()
{
	$seen = array();

	foreach (api_schema() as $route) {
		$methods = array_merge(array($route['method']), isset($route['also_accepts']) ? (array) $route['also_accepts'] : array());

		foreach ($methods as $method) {
			$key = $method . ' ' . $route['path'];

			if (strpos($route['id'], 'contact_groups.') === 0) {
				pg_assert_false(isset($seen[$key]), $key . ' is ' . $route['id'] . (isset($seen[$key]) ? ' and ' . $seen[$key] : ''));
			}

			$seen[$key] = $route['id'];
		}
	}
}

function test_api_contact_groups_scope_follows_the_contact_screens()
{
	pg_assert_true(in_array('contact_groups:read', api_scopes_all(), true), 'contact_groups:read is a scope');
	pg_assert_true(in_array('contact_groups:write', api_scopes_all(), true), 'contact_groups:write is a scope');

	$manager = api_owner_scopes(api_contact_groups_test_owner(2));

	pg_assert_true(in_array('contact_groups:write', $manager, true), 'manager');

	$with_right = api_owner_scopes(api_contact_groups_test_owner(3, true));

	pg_assert_true(in_array('contact_groups:read', $with_right, true), 'user with the contacts right reads');
	pg_assert_true(in_array('contact_groups:write', $with_right, true), 'user with the contacts right writes');

	$without_right = api_owner_scopes(api_contact_groups_test_owner(3, false));

	pg_assert_false(in_array('contact_groups:read', $without_right, true), 'user without the contacts right');
}

// A key made before this release holds what its operator ticked then; the new
// scope is not added to it by the upgrade, customers:write included.
function test_api_contact_groups_scope_is_not_given_to_existing_keys()
{
	$granted = array('customers:write', 'campaigns:write', 'meta:read');

	$effective = api_effective_scopes($granted, api_contact_groups_test_owner(0));

	pg_assert_false(in_array('contact_groups:read', $effective, true), 'not read');
	pg_assert_false(in_array('contact_groups:write', $effective, true), 'not written');

	$effective = api_effective_scopes(array('contact_groups:write'), api_contact_groups_test_owner(0));

	pg_assert_true(in_array('contact_groups:read', $effective, true), 'write implies read once ticked');
}

// A rule set as the editor saves it: buyers in Japan or Canada who have
// spent 150.00 of the shop's currency (15000 in minor units) or more.
function api_contact_groups_test_rules()
{
	return array('match' => 'all', 'conditions' => array(
		array('key' => 'order_total', 'op' => 'gte', 'value' => 15000),
		array('match' => 'any', 'conditions' => array(
			array('key' => 'country', 'op' => 'eq', 'value' => 'JP'),
			array('key' => 'country', 'op' => 'eq', 'value' => 'CA'),
		)),
	));
}

function test_api_contact_groups_rules_are_read_in_the_stored_shape()
{
	$rules = api_contact_groups_test_rules();
	$row = array(
		'id' => '4', 'name' => 'Good buyers', 'description' => '', 'email_subscription' => '0',
		'email_subscription_type' => 'open', 'created_username' => '', 'created_timestamp' => '0',
		'last_modified_username' => '', 'last_modified_timestamp' => '0',
		'kind' => 'dynamic', 'computed_at' => '0', 'rules' => json_encode($rules),
	);

	pg_assert_same($rules, api_contact_group_present($row, 0, true)['rules'], 'as stored');
	pg_assert_same(null, api_contact_group_present($row, 0, false)['rules'], 'not told to the user role');
	pg_assert_same(null, api_contact_group_present(array('rules' => '') + $row, 0, true)['rules'], 'none stored');
	pg_assert_true(api_contact_group_may_rules(api_contact_groups_test_owner(2)), 'manager');
	pg_assert_false(api_contact_group_may_rules(api_contact_groups_test_owner(3, true)), 'user role');
}

function test_api_contact_groups_rules_sent_are_laid_over_the_group()
{
	$rules = api_contact_groups_test_rules();
	$stored = array('id' => 4, 'kind' => 'dynamic', 'rules' => json_encode($rules));

	pg_assert_same(null, api_contact_group_rules_posted(array('name' => 'x'), $stored), 'neither sent: the rules are not touched');

	$off = api_contact_group_rules_posted(array('by_rule' => false), $stored);

	pg_assert_same('static', $off['kind'], 'switched off');
	pg_assert_same($rules, json_decode($off['rules'], true), 'its rules are kept');

	$new = api_contact_group_rules_posted(array('rules' => array('match' => 'any', 'conditions' => array(array('key' => 'city', 'op' => 'eq', 'value' => 'Montréal')))), $stored);

	pg_assert_same('dynamic', $new['kind'], 'the switch stays');
	pg_assert_same('{"match":"any","conditions":[{"key":"city","op":"eq","value":"Montréal"}]}', $new['rules'], 'the new rules replace the old');

	pg_assert_same('static', api_contact_group_rules_posted(array('rules' => $rules))['kind'], 'a new group: rules alone do not turn it on');
	pg_assert_same(array('dynamic', 2), array_slice(array_values(array_diff_key(api_contact_group_rules_posted(array('by_rule' => true, 'rules' => $rules)), array('rules' => 1))), 0, 2), 'a new group filled by rules');
}

function test_api_contact_groups_rules_go_through_the_screens_checks()
{
	$source = pg_test_function_source('api_contact_group_rules_or_fail');

	foreach (array('api_contact_group_may_rules($owner)', 'pg_audience_ready()', 'pg_audience_rules_lost(', 'pg_audience_dynamic_rules()', 'pg_audience_save_refusals(') as $call) {
		pg_assert_contains($call, $source, $call);
	}

	foreach (array('api_contact_groups_create', 'api_contact_groups_update') as $handler) {
		$source = pg_test_function_source($handler);
		$check = strpos($source, 'api_contact_group_rules_or_fail(');
		$stop = strpos($source, 'api_dry_run_stop(');

		pg_assert_true(($check !== false) && ($check < $stop), $handler . ' checks before the dry run stops');
		pg_assert_true($stop < strpos($source, 'pg_audience_save('), $handler . ' writes after it');
	}

	pg_assert_same(array('id' => 4), api_contact_group_dry_run_detail(array('id' => 4), null), 'no rules sent: no count');
	pg_assert_contains("\$detail['matching_contacts'] = pg_audience_count(", pg_test_function_source('api_contact_group_dry_run_detail'), 'the count of the screen');
}

function test_api_contact_groups_rules_help_names_every_condition()
{
	foreach (api_schema() as $route) {
		if (!in_array($route['id'], array('contact_groups.create', 'contact_groups.update'), true)) {
			continue;
		}

		$params = array_column($route['params'], null, 'name');

		pg_assert_same('bool', $params['by_rule']['type'], $route['id'] . ' by_rule');
		pg_assert_same('object', $params['rules']['type'], $route['id'] . ' rules');
		pg_assert_same('contact_groups:write', $route['scope'], $route['id'] . ' needs no other permission');

		foreach (pg_audience_conditions() as $key => $entry) {
			pg_assert_same(1, preg_match('/\b' . $key . '\b/', $params['rules']['description']), $route['id'] . ' names ' . $key);

			foreach ($entry['ops'] as $op) {
				pg_assert_same(1, preg_match('/\b' . $op . '\b/', $params['rules']['description']), $route['id'] . ' names ' . $op);
			}
		}
	}
}
