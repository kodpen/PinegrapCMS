<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Connections list's rows: every state reader can be called
 * where the list reads it, a ready-made MCP connector's row follows its
 * server's state, and a service's page leads back to the list as it was
 * left (its search, its state filter and the row's group).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

function test_connections_registry_hunt_every_reader_is_loaded_where_the_list_reads_it()
{
	foreach (pg_connections_registry() as $id => $row) {

		if (!is_array($row['state']) || ($row['state']['kind'] !== 'reader')) {
			continue;
		}

		$function = (string) $row['state']['function'];

		// The Workspace's readers come with its bootstrap, which the facts
		// load first while the Workspace is on.
		if (strpos($function, 'ws_') === 0) {
			continue;
		}

		$file = pg_connections_screen_reader_file($function);

		if (($file !== '') && !function_exists($function)) {
			require_once(PG_FUNCTIONS_DIR . '/' . $file);
		}

		pg_assert_true(function_exists($function), $id . ': ' . $function . '() is defined where the list reads it');
	}

	pg_assert_same('includes/fn/activitypub.php', pg_connections_screen_reader_file('pg_ap_enabled'), 'ActivityPub\'s reader is loaded with its module');
	pg_assert_same('', pg_connections_screen_reader_file('pg_label_ready'), 'a reader functions.php loads needs no file');
}

function test_connections_registry_hunt_mcp_row_follows_its_server()
{
	$server = array('id' => 4, 'status' => 'active', 'auth_kind' => 'none');

	pg_assert_same('connected', pg_connections_screen_mcp_state($server, array()), 'an added server that is on');
	pg_assert_same('off', pg_connections_screen_mcp_state(array('status' => 'disabled') + $server, array()), 'a server turned off reads Off, not Connected');

	$oauth = array('auth_kind' => 'oauth') + $server;
	$account = array('provider' => 'mcp_4', 'user_id' => 0, 'status' => 'active');

	pg_assert_same('not_connected', pg_connections_screen_mcp_state($oauth, array()), 'a sign-in server the site never signed in to');
	pg_assert_same('connected', pg_connections_screen_mcp_state($oauth, array($account)), 'signed in');
	pg_assert_same('attention', pg_connections_screen_mcp_state($oauth, array(array('status' => 'reauth') + $account)), 'a sign-in that ended needs attention');
	pg_assert_same('not_connected', pg_connections_screen_mcp_state($oauth, array(array('user_id' => 7) + $account)), 'a person\'s own sign-in is not the site\'s');
	pg_assert_same('not_connected', pg_connections_screen_mcp_state($oauth, array(array('provider' => 'mcp_5') + $account)), 'another server\'s sign-in');
	pg_assert_same('connected', pg_connections_screen_mcp_state($oauth, array($account, array('id' => 1, 'status' => 'reauth') + $account)), 'the newest of the site\'s accounts counts, as on the server\'s card');
	pg_assert_same('off', pg_connections_screen_mcp_state(array('status' => 'disabled') + $oauth, array($account)), 'off before anything else');

	$facts = array('mcp' => array('linear' => 'off', 'notion' => 'attention', 'deepwiki' => 'connected'));

	pg_assert_same('off', pg_connections_screen_state(array('state' => array('kind' => 'mcp', 'key' => 'linear')), $facts), 'the row reads the stored state');
	pg_assert_same('attention', pg_connections_screen_state(array('state' => array('kind' => 'mcp', 'key' => 'notion')), $facts), 'attention');
	pg_assert_same('connected', pg_connections_screen_state(array('state' => array('kind' => 'mcp', 'key' => 'deepwiki')), $facts), 'connected');
	pg_assert_same('not_connected', pg_connections_screen_state(array('state' => array('kind' => 'mcp', 'key' => 'canva')), $facts), 'not added');
}

function test_connections_registry_hunt_page_leads_back_to_the_list_as_left()
{
	pg_assert_same('connections.php', pg_connections_screen_list_url('', '', ''), 'nothing to keep');
	pg_assert_same('connections.php?q=iyzico&state=connected#connections-group-payments', pg_connections_screen_list_url('iyzico', 'connected', 'payments'), 'the search, the filter and the group');
	pg_assert_same('connections.php?q=para%C5%9F%C3%BCt%20%26%20co#connections-group-edocuments', pg_connections_screen_list_url('paraşüt & co', '', 'edocuments'), 'a search is encoded');
	pg_assert_same('connections.php#connections-group-providers', pg_connections_screen_list_url('', 'bogus', 'providers'), 'an unknown filter is dropped');
	pg_assert_same('connections.php', pg_connections_screen_list_url('', '', 'bad group!'), 'a group that is no key is dropped');

	pg_assert_same('connections.php?service=iyzico', pg_connections_screen_row_url('iyzico', '', ''), 'a row of the plain list');
	pg_assert_same('connections.php?service=iyzico&q=iyz&state=not_connected', pg_connections_screen_row_url('iyzico', 'iyz', 'not_connected'), 'a row of a searched and filtered list carries both');
}

function test_connections_registry_hunt_a_product_name_is_never_translated()
{
	pg_assert_true(pg_connections_screen_name_translated('signin_google'), 'a descriptive name is source text');
	pg_assert_false(pg_connections_screen_name_translated('sage'), 'Sage is a product, never the herb');
	pg_assert_false(pg_connections_screen_name_translated('mcp_linear'), 'Linear is a product, never "linear"');

	// Every descriptive name has its Turkish; any other name is drawn as
	// it is, whatever word the language files hold for it.
	$turkish = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json') as $file) {
		$shard = json_decode((string) file_get_contents($file), true);
		$turkish += is_array($shard) ? $shard : array();
	}

	foreach (pg_connections_registry() as $id => $row) {
		if (pg_connections_screen_name_translated($id)) {
			pg_assert_true(isset($turkish[$row['name']]), $id . ': "' . $row['name'] . '" has its Turkish');
		} else {
			pg_assert_same($row['name'], pg_connections_screen_name($id, $row), $id . ': drawn as it is');
		}
	}
}
