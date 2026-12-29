<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who is told that a connected account stopped
 * (includes/fn/connect_stopped.php): the operations alert of the site's own
 * accounts and the place it opens, the bell row of a person's own account,
 * what the text names, and what another alert of the same cause leaves out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/connect_stopped.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect_stopped.php');
}

// The alert is in the catalogue, for whoever sees System Status, with the
// shop off too, and about no order.
function test_connect_stopped_alert_is_in_the_catalogue()
{
	$codes = pg_ops_alert_codes();

	pg_assert_true(isset($codes['connection_stopped']), 'the code');
	pg_assert_same('warning', $codes['connection_stopped']['type'], 'type');
	pg_assert_true(pg_ops_alert_visible('connection_stopped', 2, false), 'a manager, the shop off');
	pg_assert_false(pg_ops_alert_visible('connection_stopped', 3, true), 'below manager');
	pg_assert_false(pg_ops_alert_about_shop('connection_stopped'), 'names no order');
	pg_assert_same('connections.php', pg_ops_alert_code_url('connection_stopped', $codes), 'no account named: the list');
}

// Once an account, not once a day for all of them.
function test_connect_stopped_is_kept_per_account()
{
	pg_assert_same('connection_stopped:account12', pg_ops_alert_key('connection_stopped', pg_connect_stopped_subject(12)), 'the key');

	$state = pg_ops_alert_state_normalize(array('sent' => array('connection_stopped:account12' => 5)));
	pg_assert_same(array('connection_stopped:account12' => 5), $state['sent'], 'kept by the state file');
}

// A site account's place is its provider's page where Connections has one,
// else its drawer; an MCP server's its row of Site Settings.
function test_connect_stopped_place_of_a_site_account()
{
	foreach (pg_connect_providers() as $key => $provider) {
		if (isset($provider['accounts']) && ($provider['accounts'] === false)) {
			continue;
		}

		$page = in_array($key, pg_connections_screen_page_providers(), true) || (isset($provider['listed']) && ($provider['listed'] === false));

		pg_assert_same($page ? 'connections.php?service=' . $key : 'connections.php#connections-' . $key, pg_connect_stopped_place($key, array('account'), 0), $key);
	}

	pg_assert_same('settings_workspace_assistants.php#pgset-ws-mcp-7', pg_connect_stopped_place('mcp_7', array('mcp'), 0), 'an MCP server');
	pg_assert_same('connections.php', pg_connect_stopped_place('"><b>', array(), 0), 'no provider key');
}

// A person cannot open Connections: their row opens the screen that asked.
function test_connect_stopped_place_of_a_persons_account()
{
	pg_assert_same('workspace_calendar_feed.php#ws-calendar-sync', pg_connect_stopped_place('google', array('account', 'calendar_sync', 'file_picker'), 5), 'calendar');
	pg_assert_same('workspace_notes.php', pg_connect_stopped_place('microsoft', array('notes'), 5), 'notes');
	pg_assert_same('view_folders.php?view=files&upload=1', pg_connect_stopped_place('dropbox', array('file_picker'), 5), 'file picker');
	pg_assert_same('workspace.php', pg_connect_stopped_place('mcp_7', array('mcp'), 5), 'an MCP server');
	pg_assert_same('', pg_connect_stopped_place('google', array('account'), 5), 'no screen');

	foreach (pg_connect_purposes() as $key => $purpose) {
		if ($purpose['owner'] === 'person') {
			pg_assert_true(pg_connect_stopped_place('google', array($key), 5) !== '', 'a place for ' . $key);
		}
	}
}

// The text names the provider, the account and what waits; the base
// permission is no feature.
function test_connect_stopped_text_names_the_account()
{
	$account = array('provider' => 'google', 'label' => 'shop@example.test', 'purposes' => array('account', 'search_console', 'backup'), 'user_id' => 0);
	$text = pg_connect_stopped_text($account);

	pg_assert_contains('Google, shop@example.test', $text);
	pg_assert_contains(pg_connect_purpose('search_console')['label'] . ', ' . pg_connect_purpose('backup')['label'], $text);

	$account['purposes'] = array('account');
	pg_assert_same('Google, shop@example.test: ' . 'the permission was withdrawn or has ended.', pg_connect_stopped_text($account), 'no feature');
}

// A person's row reaches that person and nobody else, an administrator
// included; a row without a person reaches nobody.
function test_connect_stopped_person_row_is_theirs_alone()
{
	$row = array('action' => 'connection_stopped', 'target_user_id' => 5, 'reference_id' => 9);

	pg_assert_true(pg_notification_visible($row, array('id' => 5, 'role' => 3)), 'the owner');
	pg_assert_false(pg_notification_visible($row, array('id' => 1, 'role' => 0)), 'an administrator');
	pg_assert_false(pg_notification_visible(array('target_user_id' => 0) + $row, array('id' => 1, 'role' => 0)), 'nobody named');
}

// Both rows are found by the account when it is connected again or removed.
function test_connect_stopped_rows_are_bound_to_the_account()
{
	pg_assert_same("(action IN ('connection_stopped')) AND (reference_id IN (9))", pg_notification_record_where('connection', 9), 'a person\'s row');
	pg_assert_same("(action = 'ops') AND (order_total = 'connection_stopped') AND (product_id = '9')", pg_connect_stopped_alert_where('9'), 'the alert\'s row');
}

// The error an e-mail keeps starts with what the mail check leaves out.
function test_connect_stopped_mail_error_start()
{
	$account = array('label' => 'mail@example.test');
	$kept = pg_connect_clip($account['label'] . ': ' . 'invalid_grant: Token has been expired or revoked.');

	pg_assert_same(0, strpos($kept, pg_connect_stopped_mail_error($account)), 'the stop');
	pg_assert_false(strpos(pg_connect_clip($account['label'] . ': HTTP 500'), pg_connect_stopped_mail_error($account)), 'another fault');
}
