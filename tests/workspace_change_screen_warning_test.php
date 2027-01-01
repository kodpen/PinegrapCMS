<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a proposed change's card takes from the screen of the same
 * action (includes/workspace/change_screen_warning.php). The card's own
 * function runs over a database in memory through
 * tests/helpers/change_form_reply_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The warning a waiting card shows for each change.
 *
 * @param string[] $tables  CREATE TABLE and INSERT statements
 * @param array[]  $changes name => type, action, id, values, status,
 *                          whether its values are seen, reader
 * @param string   $before  PHP run first
 * @return array|null name => warning, null without SQLite
 */
function _test_screen_warnings($tables, $changes, $before = '')
{
	$script = '
		define("WORKSPACE_ENABLED", true);
		db::$con = true;
		' . $before . '
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/ai_kind_files.php");
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/change_card_warning.php");
		foreach (' . var_export($tables, true) . ' as $sql) { t_db($sql); }
		$GLOBALS["sql_errors"] = array();
		$out = array();
		foreach (' . var_export($changes, true) . ' as $name => $change) {
			$fields = array();
			foreach ($change[3] as $field => $to) { $fields[] = array("name" => $field, "from" => null, "to" => $to); }
			$row = array("id" => 1, "request_id" => 1, "requested_by" => 1, "assist_job_id" => 0, "record_type" => $change[0], "action" => $change[1], "record_id" => $change[2],
				"fields" => json_encode($fields), "status" => $change[4] ?? "pending");
			$types = ws_change_types() + array($change[0] => array("right" => "", "fields" => array()));
			$out[$name] = ws_change_card_warning($change[6] ?? array("id" => 1, "role" => 0, "member" => true), $row, $types, $fields, $change[5] ?? true, array("warning" => ""));
		}
		return array("out" => $out, "sql" => $GLOBALS["sql_errors"]);';
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($script) . ' 2>&1');
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 900));

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got['out'];
}

// A campaign released from its card goes to everybody it holds.
function test_screen_warning_campaign_says_how_many_it_reaches()
{
	$ready = array('status' => 'ready');
	$got = _test_screen_warnings(array(
		'CREATE TABLE email_campaigns (id INTEGER PRIMARY KEY, type TEXT, status TEXT, start_time TEXT)',
		"INSERT INTO email_campaigns VALUES (1, 'manual', 'paused', '1000-01-01 00:00:00'), (2, 'manual', 'paused', '2001-01-01 10:00:00'), (3, 'manual', 'ready', '2090-01-01 10:00:00'), (4, 'manual', 'paused', '1000-01-01 00:00:00')",
		'CREATE TABLE email_recipients (id INTEGER PRIMARY KEY, email_campaign_id INT, complete TEXT)',
		"INSERT INTO email_recipients (email_campaign_id, complete) VALUES (1, '0'), (1, '0'), (1, '1'), (2, '0'), (3, '0')",
	), array(
		'now'    => array('campaign', 'update', 1, $ready),
		'late'   => array('campaign', 'update', 2, $ready),
		'later'  => array('campaign', 'update', 1, $ready + array('send_at' => '2090-02-01 10:00')),
		'moved'  => array('campaign', 'update', 3, array('send_at' => '')),
		'nobody' => array('campaign', 'update', 4, $ready),
		'paused' => array('campaign', 'update', 3, array('status' => 'paused')),
		'named'  => array('campaign', 'update', 1, array('subject' => 'Spring')),
		'done'   => array('campaign', 'update', 1, $ready, 'applied'),
		'unseen' => array('campaign', 'update', 1, $ready, 'pending', false),
	), 'defined("EMAIL_CAMPAIGN_JOB") || define("EMAIL_CAMPAIGN_JOB", true);');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	$kept = ' An e-mail that was sent is not taken back.';
	pg_assert_same(array(), $got['sql']);
	pg_assert_same('The campaign is e-mailed to 2 recipients right away.' . $kept, $out['now'], 'those it was sent to are not counted');
	pg_assert_same('The campaign is e-mailed to 1 recipient right away.' . $kept, $out['late'], 'a time long past becomes now');
	pg_assert_contains('The campaign is e-mailed to 2 recipients from ', $out['later']);
	pg_assert_same('The campaign is e-mailed to 1 recipient right away.' . $kept, $out['moved'], 'a released campaign whose time is taken away goes now');
	pg_assert_same('No recipient of this campaign waits for it, so nobody is e-mailed.', $out['nobody']);
	pg_assert_same(array('', '', '', ''), array($out['paused'], $out['named'], $out['done'], $out['unseen']));
}

function test_screen_warning_campaign_where_the_site_sends_none_itself()
{
	$file = PG_FUNCTIONS_DIR . '/includes/workspace/change_screen_warning.php';
	pg_assert_true(is_file($file));

	if (!is_file($file)) {
		return;
	}

	require_once($file);
	$campaign = array('type' => 'manual', 'status' => 'paused', 'start_time' => '');
	pg_assert_contains('until Send Campaign is pressed', ws_change_campaign_goes($campaign, array('status' => 'ready'), 5, false, time()));
	pg_assert_same('', ws_change_campaign_goes(array('status' => 'complete') + $campaign, array('status' => 'ready'), 5, true, time()));
}

// A run, an answer and a link that ends have no way back.
function test_screen_warning_what_starts_or_ends_at_once()
{
	$got = _test_screen_warnings(array(
		'CREATE TABLE ws_flows (id INTEGER PRIMARY KEY, name TEXT, status TEXT, version_id INT)',
		"INSERT INTO ws_flows VALUES (1, 'Morning run', 'live', 9)",
		'CREATE TABLE ws_flow_versions (id INTEGER PRIMARY KEY, flow_id INT, n INT, graph TEXT)',
		"INSERT INTO ws_flow_versions VALUES (9, 1, 3, '{}')",
	), array(
		'run'   => array('flow_state', 'update', 1, array('run' => true)),
		'pause' => array('flow_state', 'update', 1, array('live' => false)),
		'sent'  => array('mail_reply', 'create', 0, array('conversation_id' => 5, 'text' => 'Yes.', 'send' => true)),
		'draft' => array('mail_reply', 'create', 0, array('conversation_id' => 5, 'text' => 'Yes.')),
		'quote' => array('cart_quote', 'update', 2, array('status' => 'cancelled')),
	), 'array_push($GLOBALS["has"], "ws_flow_run_steps", "ws_scheduled_actions.flow_id");');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	pg_assert_same('Run “Morning run” now? Version 3 starts at once in the name of the owner of the flow.', $out['run']);
	pg_assert_same('E-mails the customer. An e-mail that was sent is not taken back.', $out['sent']);
	pg_assert_same('The link of this cart quote stops working. This cannot be undone.', $out['quote']);
	pg_assert_same(array('', ''), array($out['pause'], $out['draft']));
}
