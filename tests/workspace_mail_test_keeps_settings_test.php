<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a mailbox saved while its connection is tested: the checking
 * server the test found is laid on the settings as they are then
 * (ws_mail_box_auth_server_fill() in includes/workspace/mail_settings.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php';

function workspace_mail_test_keeps_settings_test_fill($settings_now)
{
	if (!function_exists('PgMailBoxTested\\ws_mail_box_auth_server_fill')) {
		eval('namespace PgMailBoxTested;
			class db { public static $con = null; }
			function e($text) { return $text; }
			function db_item($sql) { return array("settings" => $GLOBALS["_mail_box_tested"]["now"]); }
			function db($sql) { $GLOBALS["_mail_box_tested"]["sql"][] = $sql; return true; }
			function mysqli_affected_rows($con) { return 1; }
			function ws_mail_box_settings($box) { return (array) json_decode((string) $box["settings"], true); }
			' . pg_test_function_source('ws_mail_box_auth_server_fill'));
	}

	$GLOBALS['_mail_box_tested'] = array('now' => json_encode($settings_now), 'sql' => array());
	$filled = \PgMailBoxTested\ws_mail_box_auth_server_fill(array('id' => 3, 'settings' => '{"host":"imap.example.test","rules":[]}'), 'mx.example.test');

	return array($filled, implode("\n", $GLOBALS['_mail_box_tested']['sql']));
}

function test_a_rule_added_while_the_connection_was_tested_stays()
{
	list($filled, $sql) = workspace_mail_test_keeps_settings_test_fill(array('host' => 'imap.example.test', 'rules' => array(array('id' => 'a1', 'value' => 'invoice'))));

	pg_assert_true($filled);
	pg_assert_contains('"value":"invoice"', $sql);
	pg_assert_contains('"auth_server":"mx.example.test"', $sql);
	pg_assert_contains('AND BINARY settings =', $sql);
}

function test_a_checking_server_typed_meanwhile_or_another_host_is_left()
{
	pg_assert_same(array(false, ''), workspace_mail_test_keeps_settings_test_fill(array('host' => 'imap.example.test', 'auth_server' => 'typed.example.test')));
	pg_assert_same(array(false, ''), workspace_mail_test_keeps_settings_test_fill(array('host' => 'imap.other.test')));
}
