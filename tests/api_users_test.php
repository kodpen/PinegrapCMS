<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's users reads in includes/api/resources/users.php:
 * the row rule (an administrator reaches every account, a designer only the
 * accounts below it, as view_users.php), the filters, the presenter that
 * never carries a secret, the two-step state, the route table and the
 * users:read scope at the designer ceiling.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/email_sql.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');

// escape() falls back to addslashes() without a connection.
if (!class_exists('db')) {
	class db
	{
		public static $con;
	}
}

if (!function_exists('api_time')) {
	function api_time($unix)
	{
		return ((int) $unix > 0) ? gmdate('Y-m-d\\TH:i:s\\Z', (int) $unix) : null;
	}
}

// A row as api_users_select_sql() reads it, with every right column there.
function api_users_test_row(array $over = array())
{
	return array_merge(array(
		'user_id' => '17', 'user_username' => 'ayse', 'user_email' => 'ayse@example.com', 'user_role' => '3',
		'user_home' => '0', 'user_contact' => '12', 'timezone' => '', 'user_timestamp' => '1801213200',
		'user_online_timestamp' => '1801299600', 'user_created' => '1790000000', 'google_linked' => '0',
		'user_manage_contacts' => 'yes', 'user_manage_emails' => 'no', 'user_manage_ecommerce' => 'yes',
		'manage_ecommerce_reports' => '1', 'user_view_card_data' => '0', 'user_set_offline_payment' => '0',
		'user_manage_forms' => 'no', 'user_manage_calendars' => 'yes', 'user_publish_calendar_events' => 'no',
		'user_manage_visitors' => 'no', 'user_create_pages' => '1', 'user_delete_pages' => '0',
		'user_set_page_type_catalog' => '1', 'user_set_page_type_photo_gallery' => '0',
		'user_set_page_type_custom_form' => '1',
		'manage_erp' => '1', 'manage_erp_cash' => '0', 'manage_erp_settings' => '0', 'manage_erp_readonly' => '0',
		'manage_workspace' => '1', 'manage_workspace_assign' => '0', 'manage_workspace_board' => '1', 'manage_workspace_settings' => '0',
	), $over);
}

// view_users.php: an administrator sees every account, anyone else only the
// accounts with less power; the API answers 404 for the rest.
function test_api_users_owner_filter_follows_the_users_screen()
{
	pg_assert_same('', api_user_owner_filter(array('id' => 1, 'role' => 0)), 'an administrator reaches every account');
	pg_assert_same('user.user_role > 1', api_user_owner_filter(array('id' => 4, 'role' => 1)), 'a designer only the managers and users');
	pg_assert_same('user.user_role > 2', api_user_owner_filter(array('id' => 5, 'role' => 2)));
}

function test_api_users_list_filters()
{
	$admin = array('id' => 1, 'role' => 0);

	pg_assert_same(array(), api_users_where(array('limit' => 50), $admin), 'no filter');

	pg_assert_same(array(
		"user.user_role = '2'",
		"user.user_email = 'ayse@example.com'",
		"user.user_contact = '12'",
	), pg_test_email_sql_plain(api_users_where(array('role' => 'manager', 'email' => 'ayse@example.com', 'customer_id' => 12), $admin)));

	$where = api_users_where(array('role' => 'user'), array('id' => 4, 'role' => 1));

	pg_assert_same(array("user.user_role = '3'", 'user.user_role > 1'), $where, 'the row rule is one more condition');
}

function test_api_users_role_codes()
{
	pg_assert_same(array('administrator', 'designer', 'manager', 'user'), array_values(api_user_roles()));
	pg_assert_same('designer', api_user_role_code(1));
	pg_assert_same('user', api_user_role_code(3));
	pg_assert_same('user', api_user_role_code(9), 'an unknown role reads as the least power');
}

// No password, hint, token, PIN, key or MFA secret is read, so none can be
// presented.
function test_api_users_select_reads_no_secret()
{
	$sql = api_users_select_sql(api_user_optional_columns(array()));

	foreach (array('user_password', 'user_password_hint', 'token', 'user_devpasspin', 'secret_key', 'secret_key_iv', 'secret_key_hash', 'totp_secret', 'pending_secret') as $secret) {
		pg_assert_true(preg_match('/\b' . $secret . '\b/', $sql) === 0, $secret . ' is never read');
	}

	pg_assert_true(strpos($sql, 'user_google_id') === false, 'the Google id is only asked whether it is set');
	pg_assert_true(strpos($sql, 'manage_erp') === false, 'a column the upgrade has not added is not named');

	$sql = api_users_select_sql(api_user_optional_columns(array('created' => true, 'google' => true, 'erp' => true, 'erp_readonly' => true, 'workspace' => true)));

	pg_assert_contains('user.user_created', $sql);
	pg_assert_contains('(user.user_google_id IS NOT NULL AND user.user_google_id <> \'\') AS google_linked', $sql);
	pg_assert_contains('user.manage_erp_readonly', $sql);
	pg_assert_contains('user.manage_workspace_settings', $sql);
}

function test_api_users_present()
{
	$out = api_user_present(api_users_test_row(), array('enabled' => true, 'authenticator' => true, 'passkeys' => 2, 'required' => false));

	pg_assert_same(array_keys(api_user_schema()), array_keys($out), 'every field declared, in order');
	pg_assert_same(17, $out['id']);
	pg_assert_same('ayse', $out['username']);
	pg_assert_same('ayse@example.com', $out['email']);
	pg_assert_same('user', $out['role']);
	pg_assert_same(12, $out['customer_id']);
	pg_assert_same(null, $out['start_page_id'], 'no start page');
	pg_assert_same(null, $out['timezone'], 'the site\'s zone');
	pg_assert_same(api_time(1801299600), $out['last_online_at']);
	pg_assert_same(api_time(1790000000), $out['created_at']);
	pg_assert_same(api_time(1801213200), $out['updated_at']);
	pg_assert_same(false, $out['google_linked']);
	pg_assert_same(array('enabled' => true, 'authenticator' => true, 'passkeys' => 2, 'required' => false), $out['two_step']);

	$rights = $out['permissions'];

	pg_assert_same(array_keys(api_user_permissions_schema()), array_keys($rights), 'every right declared, in order');
	pg_assert_same(true, $rights['manage_contacts'], "an ENUM right reads 'yes'");
	pg_assert_same(false, $rights['manage_emails']);
	pg_assert_same(true, $rights['manage_ecommerce_reports'], 'a TINYINT right reads 1');
	pg_assert_same(false, $rights['publish_calendar_events']);
	pg_assert_same(true, $rights['manage_erp']);
	pg_assert_same(true, $rights['manage_workspace_board']);
	pg_assert_same(array('custom_form', 'catalog'), $rights['page_types'], 'the page types the account may set');

	foreach (array_keys($out) as $field) {
		pg_assert_true(preg_match('/password|secret|token|pin|hint/', $field) === 0, $field . ' is no secret');
	}
}

// Before the upgrade adds a right's column, or for an account that never
// had a factor, the answer still has every field.
function test_api_users_present_without_the_optional_columns()
{
	$row = api_users_test_row(array('user_contact' => null, 'user_home' => '31', 'timezone' => 'Europe/Istanbul', 'user_online_timestamp' => '0'));

	foreach (array('user_created', 'google_linked', 'manage_erp', 'manage_erp_cash', 'manage_erp_settings', 'manage_erp_readonly', 'manage_workspace', 'manage_workspace_assign', 'manage_workspace_board', 'manage_workspace_settings') as $column) {
		unset($row[$column]);
	}

	$out = api_user_present($row, null);

	pg_assert_same(null, $out['customer_id']);
	pg_assert_same(31, $out['start_page_id']);
	pg_assert_same('Europe/Istanbul', $out['timezone']);
	pg_assert_same(null, $out['last_online_at'], 'never online');
	pg_assert_same(null, $out['created_at'], 'made before the stamp existed');
	pg_assert_same(false, $out['google_linked']);
	pg_assert_same(false, $out['permissions']['manage_erp']);
	pg_assert_same(false, $out['permissions']['manage_workspace']);
	pg_assert_same(array('enabled' => false, 'authenticator' => false, 'passkeys' => 0, 'required' => false), $out['two_step']);
}

// The second factor of each account, for a page of rows at once.
function test_api_users_two_step_of_a_page()
{
	$state = api_user_two_step_state(array(17, 18, 19), array(17 => true), array(18 => 1, 19 => 0), array(17 => 3, 18 => 2, 19 => 0), 1);

	pg_assert_same(array('enabled' => true, 'authenticator' => true, 'passkeys' => 0, 'required' => false), $state[17], 'a designer above the required role is not obliged');
	pg_assert_same(array('enabled' => true, 'authenticator' => false, 'passkeys' => 1, 'required' => false), $state[18]);
	pg_assert_same(array('enabled' => false, 'authenticator' => false, 'passkeys' => 0, 'required' => true), $state[19], 'an administrator must have one');

	$state = api_user_two_step_state(array(19), array(), array(), array(19 => 0), 99);

	pg_assert_same(false, $state[19]['required'], 'no role is required to');
}

function test_api_users_scope_sits_at_the_designer_ceiling()
{
	$groups = api_scope_groups();

	pg_assert_same('users:read', $groups['users']['read']);
	pg_assert_same('users:write', $groups['users']['write']);
	pg_assert_true(in_array('users:read', api_scopes_all(), true));

	foreach (array(0 => true, 1 => true, 2 => false, 3 => false) as $role => $holds) {
		$owner = array('id' => 9, 'role' => $role, 'manage_ecommerce' => true, 'manage_contacts' => true, 'manage_forms' => true);

		pg_assert_same($holds, in_array('users:read', api_owner_scopes($owner), true), 'role ' . $role);
		pg_assert_same($role === 0, in_array('users:write', api_owner_scopes($owner), true), 'users:write for role ' . $role);
	}

	pg_assert_false(in_array('users:write', api_assistant_scopes(api_scope_groups(), api_assistant_scopes_left_out()), true), 'an assistant key never writes accounts');
}

function test_api_users_routes_reach_a_handler_under_the_users_scope()
{
	$found = array();

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'users.') !== 0) {
			continue;
		}

		$found[] = $route['id'];

		pg_assert_true(function_exists($route['handler']), $route['id'] . ': ' . $route['handler'] . '() exists');

		if ($route['method'] !== 'GET') {
			pg_assert_same('users:write', $route['scope'], $route['id'] . ' scope');
			pg_assert_true(!empty($route['dry_run']), $route['id'] . ' rehearses');

			foreach ($route['params'] as $param) {
				pg_assert_false((bool) preg_match('/password|secret|token|hint/', $param['name']), $route['id'] . ' takes no ' . $param['name']);

				if (isset($param['max_length'])) {
					pg_assert_true($param['max_length'] <= 100, $route['id'] . ' ' . $param['name'] . ' fits its varchar(100) column');
				}
			}

			continue;
		}

		pg_assert_same('users:read', $route['scope'], $route['id'] . ' scope');

		if ($route['id'] === 'users.list') {
			pg_assert_same(array('list' => 'User'), $route['returns']);

			$names = array();

			foreach ($route['params'] as $param) {
				$names[] = $param['name'];

				if ($param['name'] === 'role') {
					pg_assert_same(array_values(api_user_roles()), $param['values']);
				}
			}

			pg_assert_same(array('role', 'email', 'customer_id', 'limit', 'cursor'), $names);
		}
	}

	pg_assert_same(array('users.list', 'users.get', 'users.create', 'users.update', 'users.own_contact', 'users.delete', 'users.delete_post'), $found);
}

// The router spells the domain of a posted address in its xn-- form: the
// stored address sent back is no change, another one is.
function test_api_user_address_sent_back_is_no_change()
{
	$fields = array('email' => "ada@m\u{fc}nchen.de") + api_user_fields_new();
	$same = api_user_fields_apply($fields, array('email' => 'ada@xn--mnchen-3ya.de'), 0, array(), array());
	pg_assert_same("ada@m\u{fc}nchen.de", $same['fields']['email'] ?? $same['email'] ?? null);

	$new = api_user_fields_apply($fields, array('email' => 'ada@example.com'), 0, array(), array());
	pg_assert_same('ada@example.com', $new['fields']['email'] ?? $new['email'] ?? null);
}

// The role a write gives is strictly below the owner's: an administrator's
// application writes designers, managers and users, never an administrator.
function test_api_users_write_role_ceiling()
{
	pg_assert_same(null, api_user_write_role('administrator', 0), 'role=administrator on create');
	pg_assert_same(1, api_user_write_role('designer', 0));
	pg_assert_same(2, api_user_write_role('manager', 0));
	pg_assert_same(3, api_user_write_role('user', 0));
	pg_assert_same(null, api_user_write_role('designer', 1), 'a designer never writes a designer');
	pg_assert_same(null, api_user_write_role('owner', 0), 'an unknown role');

	$applied = api_user_fields_apply(api_user_fields_new(), array('role' => 'administrator'), 0, array(), array());
	pg_assert_same('role', $applied['field'] ?? '', 'the create refuses an administrator');
}

// Never an administrator's row, never the owner's own.
function test_api_users_write_rows()
{
	$owner = array('id' => 1, 'role' => 0);

	pg_assert_false(api_user_row_writable(array('user_id' => 1, 'user_role' => 0), $owner), 'the own row');
	pg_assert_false(api_user_row_writable(array('user_id' => 5, 'user_role' => 0), $owner), 'another administrator');
	pg_assert_true(api_user_row_writable(array('user_id' => 6, 'user_role' => 1), $owner), 'a designer');
	pg_assert_true(api_user_row_writable(array('user_id' => 7, 'user_role' => '3'), $owner), 'a user');
	pg_assert_false(api_user_row_writable(array('user_id' => 6, 'user_role' => 1), array('id' => 2, 'role' => 1)), 'a designer owner and another designer');
}

// Only what the screen offers the written role on this site.
function test_api_users_write_permission_subset()
{
	$none = api_user_permissions_offered(array());
	pg_assert_same(array('manage_contacts', 'manage_emails', 'manage_visitors', 'create_pages', 'delete_pages'), $none, 'every module off');

	$all = api_user_permissions_offered(array('forms' => true, 'calendars' => true, 'ecommerce' => true, 'offline_payment' => true, 'erp' => true, 'erp_readonly' => true, 'workspace' => true, 'workspace_replies' => true));
	pg_assert_same(array(), array_values(array_diff(array_keys(api_user_permission_columns()), $all)), 'every right with every module on');

	$fields = api_user_fields_new();

	$ok = api_user_fields_apply($fields, array('permissions' => array('manage_contacts' => true, 'create_pages' => false, 'page_types' => array('folder_view'))), 0, $none, array('email_a_friend', 'folder_view', 'photo_gallery'));
	pg_assert_same('yes', $ok['fields']['manage_contacts'], 'an inherited right is stored as yes');
	pg_assert_same('0', $ok['fields']['create_pages'], 'a TINYINT right as 0');
	pg_assert_same('1', $ok['fields']['set_page_type_folder_view']);
	pg_assert_same('0', $ok['fields']['set_page_type_email_a_friend'], 'the page type list is replaced');

	$off = api_user_fields_apply($fields, array('permissions' => array('manage_ecommerce' => true)), 0, $none, array());
	pg_assert_same('permissions', $off['field'] ?? '', 'a right of a module switched off');

	$type = api_user_fields_apply($fields, array('permissions' => array('page_types' => array('catalog'))), 0, $none, array('folder_view'));
	pg_assert_same('permissions', $type['field'] ?? '', 'a page type of a module switched off');

	$text = api_user_fields_apply($fields, array('permissions' => array('manage_contacts' => 'yes')), 0, $none, array());
	pg_assert_same('permissions', $text['field'] ?? '', 'a right that is not true or false');

	$manager = api_user_fields_apply($fields, array('role' => 'manager', 'permissions' => array('manage_contacts' => true)), 0, $none, array());
	pg_assert_same('permissions', $manager['field'] ?? '', 'a role above user takes no rights');
}

// An update writes every field it was not sent back as stored.
function test_api_users_write_fields_from_row()
{
	$row = api_users_test_row(array('user_password_hint' => 'old', 'user_badge' => '1', 'user_badge_label' => 'Staff', 'user_reward_points' => '12', 'user_home' => '4'));
	$fields = api_user_fields_from_row($row);

	pg_assert_same('old', $fields['password_hint'], 'the hint is written back, never answered');
	pg_assert_same('4', $fields['home_page']);
	pg_assert_same('yes', $fields['manage_contacts']);
	pg_assert_same('1', $fields['set_page_type_catalog']);

	$applied = api_user_fields_apply($fields, array('email' => ' new@example.com ', 'start_page_id' => ''), 0, array(), array());
	pg_assert_same('new@example.com', $applied['fields']['email']);
	pg_assert_same('0', $applied['fields']['home_page'], 'null clears the start page');
	pg_assert_same('Staff', $applied['fields']['badge_label'], 'a field not sent is kept');
}

// An update not sent reward_points leaves the balance alone: the row's
// balance is posted as its own original, so pg_credit_points_staff_sql()
// writes nothing and an order or conversion landing meanwhile is kept. A
// sent balance is still written.
function test_api_users_write_reward_points_kept_unless_sent()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php');

	$fields = api_user_fields_from_row(api_users_test_row(array('user_badge' => '0', 'user_badge_label' => '', 'user_reward_points' => '12')));

	$kept = api_user_fields_apply($fields, array('email' => 'new@example.com'), 0, array(), array());
	pg_assert_same('', pg_credit_points_staff_sql($kept['fields']['reward_points'] ?? null, $kept['fields']['reward_points_original'] ?? null), 'a balance not sent is not written');

	$sent = api_user_fields_apply($fields, array('reward_points' => 40), 0, array(), array());
	pg_assert_same('user_reward_points = 40,', pg_credit_points_staff_sql($sent['fields']['reward_points'] ?? null, $sent['fields']['reward_points_original'] ?? null), 'a sent balance is written');

	$same = api_user_fields_apply($fields, array('reward_points' => 12), 0, array(), array());
	pg_assert_same('', pg_credit_points_staff_sql($same['fields']['reward_points'] ?? null, $same['fields']['reward_points_original'] ?? null), 'the stored balance sent again writes nothing');
}

// Every handler stops for a dry run after its checks and before the first
// write, and announces through pg_announce().
function test_api_users_write_dry_run_and_events()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');

	foreach (array('api_users_create' => 'pg_user_create(', 'api_users_update' => 'pg_user_update(', 'api_users_delete' => 'pg_user_delete(') as $handler => $write) {
		$start = strpos($source, 'function ' . $handler . '(');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

		$stop = strpos($body, 'api_dry_run_stop(');
		pg_assert_true(($stop !== false) && ($stop < strpos($body, $write)), $handler . ' stops for a dry run before ' . $write);
		pg_assert_true(strpos($body, 'api_user_writer_or_fail()') < $stop, $handler . ' checks the owner first');
		pg_assert_contains("pg_announce('user.", $body, $handler . ' announces');
	}

	foreach (array('user.created', 'user.updated', 'user.deleted') as $event) {
		pg_assert_contains("'" . $event . "'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php'), $event . ' is in the catalogue');
	}

	$payload = api_user_event_payload(9, array('username' => 'ada', 'email' => 'a@example.com', 'role' => 3, 'password_hint' => 'x'));
	pg_assert_same(array('id', 'username', 'email', 'role'), array_keys($payload), 'no secret in the payload');
}

// A delete names the subscriptions that go on, and cancels them only when
// asked, with the scope of the cancel itself, before the account goes.
function test_api_users_delete_names_and_cancels_subscriptions()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');
	$body = substr($source, strpos($source, 'function api_users_delete('));
	$places = array();

	foreach (array("api_require_scope('customers:write')", "api_dry_run_stop('deleted', 'user', ", "api_fail(422, 'tables_unanswered'", 'pg_user_cancel_subscriptions(', "api_fail(409, 'subscription_move_refused'", 'pg_user_tables_hand_over(', 'pg_user_delete(', 'pg_user_tables_delete(', "'deleted' => true, 'running_subscriptions' => \$running, 'shown_records' => \$shown") as $part) {
		$at = strpos($body, $part);
		pg_assert_true($at !== false, $part);
		$places[] = $at;
	}

	$sorted = $places;
	sort($sorted);
	pg_assert_same($sorted, $places, 'scope, dry run, tables, cancel, refusal, delete, answer');

	foreach (array('users.delete' => 'query', 'users.delete_post' => 'body') as $id => $in) {
		foreach (api_schema() as $endpoint) {
			if ($endpoint['id'] === $id) {
				$param = array_values(array_filter($endpoint['params'], function ($param) { return $param['name'] === 'cancel_subscriptions'; }));
				pg_assert_same(array($in, 'bool', false), array($param[0]['in'], $param[0]['type'], !empty($param[0]['required'])), $id);
				pg_assert_same('integer[]', $endpoint['returns']['running_subscriptions']);
				pg_assert_same('integer?', $endpoint['returns']['shown_records']);
				pg_assert_same('UserTable[]', $endpoint['returns']['tables']);
				$types = array_column($endpoint['params'], 'type', 'name');
				pg_assert_same(array('bool', 'int'), array($types['tables_delete_used'], $types['tables_to']), $id);
				pg_assert_true(isset($types['tables_hand_over'], $types['tables_delete']), $id);
			}
		}
	}
}

// The "Packing only" right is not an API field, but pg_user_update() writes
// manage_packing from the fields whenever the store is on: the row an update
// loads names the column, and the stored value is carried over, or every
// update through the API took the right away.
function test_api_users_write_keeps_the_packing_right()
{
	$optional = api_user_optional_columns(array());

	pg_assert_true(in_array('manage_packing', api_user_write_columns($optional, true), true), 'the column is read once it exists');
	pg_assert_false(in_array('manage_packing', api_user_write_columns($optional, false), true), 'never named before the upgrade');
	pg_assert_false(in_array('manage_erp', api_user_write_columns($optional, true), true), 'an ERP column only behind its probe');
	pg_assert_true(in_array('user_password_hint', api_user_write_columns($optional, false), true));

	$fields = api_user_fields_from_row(api_users_test_row(array('user_badge' => '0', 'user_badge_label' => '', 'user_reward_points' => '0', 'manage_packing' => '1')));
	pg_assert_same('1', $fields['manage_packing'] ?? null, 'a stored right is written back');

	$fields = api_user_fields_from_row(api_users_test_row(array('user_badge' => '0', 'user_badge_label' => '', 'user_reward_points' => '0', 'manage_packing' => '0')));
	pg_assert_same('0', $fields['manage_packing'] ?? null, 'and so is a right not held');
}

// A customer record has one account at most (pg_user_form_contact_problem()):
// the create refuses one already linked, as the Create User screen does.
function test_api_users_create_refuses_a_customer_already_linked()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

	pg_assert_same('', api_user_customer_problem(12, array('found' => true, 'username' => null)), 'a free customer');
	pg_assert_same('customer_missing', api_user_customer_problem(12, array('found' => false, 'username' => null)));
	pg_assert_same('customer_taken', api_user_customer_problem(12, array('found' => true, 'username' => 'ayse')), 'linked to another account');
}

// The start page is looked up only when the request sends one: a stored page
// deleted since must not refuse an update that only switches the account
// off or changes its address.
function test_api_users_write_checks_the_start_page_only_when_sent()
{
	$fields = api_user_fields_from_row(api_users_test_row(array('user_badge' => '0', 'user_badge_label' => '', 'user_reward_points' => '0', 'user_home' => '44')));

	pg_assert_same(0, api_user_start_page_to_check($fields, array('id' => 17, 'disabled' => true)), 'the stored page is not looked up');
	pg_assert_same(9, api_user_start_page_to_check(array('home_page' => '9'), array('start_page_id' => 9)), 'a sent page is');
	pg_assert_same(0, api_user_start_page_to_check(array('home_page' => '0'), array('start_page_id' => '')), 'a cleared page needs no lookup');
}

// The update takes disabled (the Account enabled switch), so the User shows
// it too: an HR or SSO sync reads back whether an account is switched off.
function test_api_users_present_whether_the_account_is_disabled()
{
	pg_assert_true(array_key_exists('disabled', api_user_schema()), 'declared on the User');
	pg_assert_true(strpos(api_users_select_sql(api_user_optional_columns(array())), 'user_disabled_at') === false, 'never named before the upgrade');
	pg_assert_contains('user.user_disabled_at', api_users_select_sql(api_user_optional_columns(array('disabled' => true))));

	pg_assert_same(true, api_user_present(api_users_test_row(array('user_disabled_at' => '1801213200')), null)['disabled']);
	pg_assert_same(false, api_user_present(api_users_test_row(array('user_disabled_at' => '0')), null)['disabled']);
	pg_assert_same(false, api_user_present(api_users_test_row(), null)['disabled'], 'a row read before the column existed is enabled');
}

// An update checks the username and the address only when it changes them: an
// imported account with no address, or one shared with another account, can
// still be switched off by an HR sync that sends disabled alone.
function test_api_users_update_checks_only_the_names_it_changes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

	$row = api_users_test_row(array('user_badge' => '0', 'user_badge_label' => '', 'user_reward_points' => '0', 'user_email' => ''));
	$stored = api_user_fields_from_row($row);

	$off = api_user_fields_apply($stored, array('disabled' => true), 0, array(), array());
	pg_assert_same(array(), api_user_names_to_check($off['fields'], $row), 'only disabled is sent');
	pg_assert_same('', pg_user_write_problem('ayse', '', 17, api_user_names_to_check($off['fields'], $row)), 'the stored blank address refuses nothing');

	$same = api_user_fields_apply($stored, array('username' => 'ayse', 'email' => ''), 0, array(), array());
	pg_assert_same(array(), api_user_names_to_check($same['fields'], $row), 'the stored values sent back change nothing');

	$bad = api_user_fields_apply($stored, array('email' => 'not an address'), 0, array(), array());
	pg_assert_same(array('email'), api_user_names_to_check($bad['fields'], $row));
	pg_assert_same('email_invalid', pg_user_write_problem('', 'not an address', 17, array('email')), 'a sent address is checked, whatever the stored username');

	$blank = api_user_fields_apply($stored, array('username' => ' '), 0, array(), array());
	pg_assert_same(array('username'), api_user_names_to_check($blank['fields'], $row));
	pg_assert_same('username_required', pg_user_write_problem('', '', 17, array('username')));

	pg_assert_same(array('username', 'email'), api_user_names_to_check(array(), null), 'a new account checks both');
	pg_assert_same('email_invalid', pg_user_write_problem('ayse', '', 0), 'and so do the user screens');
}

// A page in the Recycle Bin is not served, so it is no start page: the person
// would sign in to "page not found", and the New Account mail would link to
// the name the bin parked it under.
function test_api_users_start_page_is_not_in_the_recycle_bin()
{
	pg_assert_same('missing', api_user_start_page_problem(null, array(8, 9)), 'no such page');
	pg_assert_same('binned', api_user_start_page_problem(array('page_id' => '4', 'page_folder' => '9'), array('8', '9')), 'in a folder of the bin');
	pg_assert_same('', api_user_start_page_problem(array('page_id' => '4', 'page_folder' => '2'), array(8, 9)));
	pg_assert_same('', api_user_start_page_problem(array('page_id' => '4', 'page_folder' => '2'), array()), 'a site with no bin');
}

// The workspace rights behind manage_workspace are stored as 0 without it
// (pg_user_permission_ws_sql()): giving one to an account that does not hold
// it is refused, not answered 200 with the right still false.
function test_api_users_workspace_right_needs_the_workspace()
{
	$offered = array('manage_workspace', 'manage_workspace_assign', 'manage_workspace_board');
	$without = array('role' => 3, 'manage_workspace' => '0', 'manage_workspace_board' => '0');
	$with = array('role' => 3, 'manage_workspace' => '1', 'manage_workspace_board' => '1');

	$refused = api_user_fields_apply($without, array('permissions' => array('manage_workspace_board' => true)), 0, $offered, array());
	pg_assert_same('permissions', $refused['field'] ?? '', 'the board without the Workspace');

	$both = api_user_fields_apply($without, array('permissions' => array('manage_workspace_board' => true, 'manage_workspace' => true)), 0, $offered, array());
	pg_assert_same('1', $both['fields']['manage_workspace_board'] ?? '', 'both in one request, in any order');

	$held = api_user_fields_apply($with, array('permissions' => array('manage_workspace_assign' => true)), 0, $offered, array());
	pg_assert_same('1', $held['fields']['manage_workspace_assign'] ?? '', 'the account holds the Workspace already');

	$closed = api_user_fields_apply($with, array('permissions' => array('manage_workspace' => false)), 0, $offered, array());
	pg_assert_same('0', $closed['fields']['manage_workspace'] ?? '', 'taking the Workspace away needs no other field');

	$echoed = api_user_fields_apply($without, array('permissions' => array('manage_workspace' => false, 'manage_workspace_board' => false)), 0, $offered, array());
	pg_assert_true(isset($echoed['fields']), 'the rights as GET answers them are taken back');
}

// POST /users says whether the New Account e-mail was handed to the mail
// server. The account is open either way, so the answer is the user's own
// fields with one more beside them, and only a create carries it.
function test_api_users_create_says_whether_the_invitation_was_sent()
{
	$user = array('id' => 9, 'username' => 'ada', 'email' => 'ada@example.com');

	$sent = api_user_created_present($user, array('sent' => true, 'set_password_url' => 'https://example.com/set_password.php?k=1'));
	pg_assert_same($user + array('invitation_sent' => true), $sent, 'the mail server took the e-mail; the set password link stays out of the answer');

	$refused = api_user_created_present($user, array('sent' => false, 'set_password_url' => 'https://example.com/set_password.php?k=1'));
	pg_assert_same($user + array('invitation_sent' => false), $refused, 'the mail server refused it; the set password link stays out of the answer');

	pg_assert_same(api_user_schema() + array('invitation_sent' => 'boolean'), api_user_created_schema(), 'declared beside the user\'s own fields');
	pg_assert_true(!array_key_exists('invitation_sent', api_user_schema()), 'a read or an update does not carry it');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');
	$start = strpos($source, 'function api_users_create(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('$mail = pg_user_new_account_mail($id, $fields);', $body, 'the create keeps what the e-mail answered');
	pg_assert_contains('api_user_answer($id, 201, $mail);', $body, 'and answers with it');
}

// The document describes the create with the field and leaves the other
// routes on the plain user.
function test_api_users_create_declares_the_invitation_field()
{
	$returns = array();

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'users.') === 0) {
			$returns[$route['id']] = $route['returns'];
		}
	}

	pg_assert_same('UserCreated', $returns['users.create'], 'the create');
	pg_assert_same('User', $returns['users.get'], 'the read');
	pg_assert_same('UserUpdated', $returns['users.update'], 'the update has a warning of its own');
}
