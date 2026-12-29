<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what goes on using a Support E-mail Address after it changed
 * (includes/fn/company_address_left.php): accounts, Workspace mailboxes and
 * flows, and what a viewer who may not open them is told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/company_address_left.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_address_left.php');
}

require_once(__DIR__ . '/helpers/php_run.php');

function company_address_left_test_graph($config, $kind = 'email')
{
	return json_encode(array('v' => 1, 'nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => array()), array('id' => 'mail', 'kind' => $kind, 'config' => $config))));
}

function test_company_address_left_in_a_graph()
{
	$old = 'old@example.test';

	foreach (array('to' => 'a@b.test, Old@Example.TEST', 'from_email' => ' old@example.test ', 'reply_to' => 'old@example.test', 'bcc' => 'old@example.test') as $field => $typed) {
		pg_assert_true(pg_company_address_in_graph(company_address_left_test_graph(array($field => $typed)), $old), $field . ' is read');
	}

	pg_assert_same(false, pg_company_address_in_graph(company_address_left_test_graph(array('to' => 'bold@example.test')), $old), 'a longer address is another one');
	pg_assert_same(false, pg_company_address_in_graph(company_address_left_test_graph(array('subject' => $old, 'body' => $old)), $old), 'a text is not an address the box uses');
	pg_assert_same(false, pg_company_address_in_graph(company_address_left_test_graph(array('to' => $old, 'recipient' => 'group')), $old), 'a recipient the box no longer writes to');
	pg_assert_true(pg_company_address_in_graph(company_address_left_test_graph(array('reply_to' => $old, 'recipient' => 'group')), $old), 'but its reply address is used');
	pg_assert_same(false, pg_company_address_in_graph(company_address_left_test_graph(array('to' => $old), 'task'), $old), 'another box');

	foreach (array('', null, 'not json', '[]', '{"nodes":5}', '{"nodes":[3,{"kind":"email"}]}') as $broken) {
		pg_assert_same(false, pg_company_address_in_graph($broken, $old), 'a graph that cannot be read');
	}
}

function test_company_address_left_lines()
{
	$none = pg_company_address_kind(array());

	pg_assert_same(array(), pg_company_address_lines('old@example.test', array('accounts' => $none, 'mailboxes' => $none, 'flows' => $none)), 'nothing left, nothing said');

	$lines = pg_company_address_lines('old@example.test', array(
		'accounts'  => pg_company_address_kind(array(array('<b>ann</b>', '/panel/edit_user.php?id=4'), array('secretname', ''))),
		'mailboxes' => pg_company_address_kind(array(array('Hidden box', ''))),
		'flows'     => pg_company_address_kind(array_map(function ($n) {
			return array('Flow ' . $n, '/panel/workspace_flows.php?flow=' . $n);
		}, range(1, 13))),
	));
	$all = implode("\n", $lines);

	pg_assert_same(3, count($lines), 'a line a kind');
	pg_assert_contains('<a href="/panel/edit_user.php?id=4">&lt;b&gt;ann&lt;/b&gt;</a>', $lines[0], 'a name is text, with a link');
	pg_assert_same(false, strpos($all, 'secretname'), 'an account that may not be opened is not named');
	pg_assert_same(false, strpos($all, 'Hidden box'), 'nor a mailbox');
	pg_assert_same(false, strpos($lines[1], '<a '), 'and has no link');
	pg_assert_same(10, substr_count($lines[2], '<a '), 'a long list is cut');
	pg_assert_same(false, strpos($all, '{var:'), 'every mark is filled');
}

function test_company_address_left_same_address()
{
	pg_assert_same(array(), pg_company_address_said('Old@example.test', ' old@example.test', array('role' => 0)), 'written another way it is the same address');
	pg_assert_same(array(), pg_company_address_said('', 'new@example.test', array('role' => 0)), 'there was none');
}

// The reads over made-up tables, in a PHP process of its own because the db
// functions are replaced.
function test_company_address_left_reads()
{
	$old = 'old@example.test';
	$typed = company_address_left_test_graph(array('to' => $old));
	$other = company_address_left_test_graph(array('to' => 'new@example.test', 'subject' => $old));
	$answer = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
$flows = ' . var_export(array(
		1 => array('id' => 1, 'name' => 'Both', 'draft' => $typed, 'version_id' => 11),
		2 => array('id' => 2, 'name' => 'Live only', 'draft' => $other, 'version_id' => 12),
		3 => array('id' => 3, 'name' => 'Text only', 'draft' => $other, 'version_id' => 0),
		4 => array('id' => 4, 'name' => '', 'draft' => $typed, 'version_id' => 0),
	), true) . ';
$graphs = ' . var_export(array(11 => $typed, 12 => $typed), true) . ';
$asked = array();
function lang($text) { return is_array($text) ? str_replace("{var:1}", $text["vars"][0], $text["string"]) : $text; }
function pg_format_number($number, $decimals) { return number_format($number, $decimals); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function escape($value) { return addslashes((string) $value); }
function db_items($sql) {
	global $flows, $asked;
	$asked[] = $sql;
	if (strpos($sql, "FROM ws_mail_boxes") !== false) { return array(array("name" => "Support", "address" => "old@example.test"), array("name" => "", "address" => "old@example.test")); }
	if (strpos($sql, "FROM user ") !== false) {
		return array(array("user_id" => 4, "user_username" => "admin", "user_role" => 0), array("user_id" => 5, "user_username" => "mia", "user_role" => 2), array("user_id" => 6, "user_username" => "ben", "user_role" => 3));
	}
	return array_map(function ($flow) { return array("id" => $flow["id"]); }, array_values($flows));
}
function db_item($sql) { global $flows; preg_match("/id = \'(\d+)\'/", $sql, $id); return $flows[(int) $id[1]]; }
function db_value($sql) { global $graphs; preg_match("/id = \'(\d+)\'/", $sql, $id); return $graphs[(int) $id[1]]; }
require $pg_dir . "/includes/fn/company_address_left.php";
echo json_encode(array(
	"admin" => pg_company_address_accounts("old@example.test", 0, "/p/"),
	"manager" => pg_company_address_accounts("old@example.test", 2, "/p/"),
	"designer" => pg_company_address_accounts("old@example.test", 1, "/p/"),
	"user" => pg_company_address_accounts("old@example.test", 3, "/p/"),
	"flows" => pg_company_address_flows("old@example.test", "/p/", function ($flow) { return $flow["id"] !== 2; }),
	"asked" => $asked,
	"boxes_open" => pg_company_address_mailboxes("old@example.test", "/p/boxes"),
	"boxes_closed" => implode(" ", pg_company_address_lines("old@example.test", array("accounts" => pg_company_address_kind(array()), "flows" => pg_company_address_kind(array()),
		"mailboxes" => pg_company_address_kind(pg_company_address_mailboxes("old@example.test", ""))))),
));');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array('admin', '/p/edit_user.php?id=4'), array('mia', '/p/edit_user.php?id=5'), array('ben', '/p/edit_user.php?id=6')), $answer['admin'] ?? $answer, 'an administrator opens every account');
	pg_assert_same(array('', '', '/p/edit_user.php?id=6'), array_column($answer['manager'], 1), 'a manager only those with less power');
	pg_assert_same(array('', '/p/edit_user.php?id=5', '/p/edit_user.php?id=6'), array_column($answer['designer'], 1), 'a designer a manager too, not an administrator');
	pg_assert_same(array('', '', ''), array_column($answer['user'], 1), 'a user none');
	pg_assert_same(array(array('Support', '/p/boxes'), array('old@example.test', '/p/boxes')), $answer['boxes_open'], 'a mailbox by its name, else its address');
	pg_assert_contains('2 you cannot open', $answer['boxes_closed'], 'without the Workspace settings right the mailboxes are counted');
	pg_assert_same(false, strpos($answer['boxes_closed'], 'Support'), 'and not named');
	pg_assert_same(array(array('Both', '/p/workspace_flows.php?flow=1'), array('Live only', ''), array('#4', '/p/workspace_flows.php?flow=4')), $answer['flows'], 'draft and version in use, each flow once, a mere text not');
	pg_assert_contains("status <> 'binned'", $answer['asked'][4], 'deleted flows are left out');
}

function test_company_address_left_asks_each_screens_own_gate()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/company_address_left.php');

	pg_assert_contains('pg_settings_mail_settings_allowed($user) ? ', $source, 'the gate of the Mailboxes settings');
	pg_assert_contains("(ws_enabled() || pg_flows_enabled()) && (ws_flow_access(ws_viewer(\$user), \$flow) !== '')", $source, 'the gates of the flows screen and of the flow');
}

function test_company_address_left_is_said_by_the_save()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/general.save.php');
	$saved = strpos($source, 'pg_company_renamed($company_before)');
	$said = strpos($source, "pg_company_address_said(\$company_before['email_address']");

	pg_assert_true(($saved !== false) && ($said !== false) && ($saved < $said), 'the save names what still uses the old address');
}
