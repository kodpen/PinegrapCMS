<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow's run about somebody who is gone
 * (includes/workspace/flow_run_gone.php): who a run is about, which of them
 * is gone, and, read from the source, that every box asks before it runs and
 * before it fails.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/flow_runner_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_run_gone.php');

// A join's run is about the newcomer in that channel, an event's about its
// contact or account, any other about nobody.
function test_workspace_flow_run_gone_about()
{
	$none = array('account' => 0, 'channel' => 0, 'contact' => 0);
	$cases = array(
		array(array('account' => 7, 'channel' => 3) + $none, array(), array('trigger' => 'join', 'newcomer' => 7, 'join_channel_id' => 3)),
		array(array('contact' => 12) + $none, array('subject_type' => 'contact', 'subject_id' => '12'), array('trigger' => 'manual')),
		array(array('contact' => 12) + $none, array('subject_type' => 'contact', 'subject_id' => 12), array('event' => 'order.created', 'event_payload' => array('id' => 5))),
		array(array('account' => 9) + $none, array('subject_type' => 'user_account', 'subject_id' => 9), array('event' => 'user.created', 'event_payload' => array('id' => 9))),
		array($none, array('subject_type' => 'order', 'subject_id' => 5), array('event' => 'order.created', 'event_payload' => array('id' => 5))),
		array($none, array('subject_type' => '', 'subject_id' => 0), array('trigger' => 'schedule')),
	);

	foreach ($cases as $case) {
		$about = ws_flow_run_about($case[1], $case[2]);

		foreach ($case[0] as $who => $id) {
			pg_assert_same($id, $about[$who], $who);
		}
	}
}

// A run another flow's box started has no subject: the newcomer and the
// contact its event names are carried on, an order's contact is not asked.
function test_workspace_flow_run_gone_about_chained()
{
	pg_assert_same(3, ws_flow_run_about(array(), array('trigger' => 'chain', 'newcomer' => 7, 'join_channel_id' => 3))['channel']);
	pg_assert_same(12, ws_flow_run_about(array(), array('trigger' => 'chain', 'event' => 'customer.created', 'event_payload' => array('id' => 12)))['contact']);
	pg_assert_same(0, ws_flow_run_about(array(), array('trigger' => 'chain', 'event' => 'order.created', 'event_payload' => array('id' => 5, 'contact_id' => 12)))['contact']);
}

// The account is named before the channel it left with; a read that failed
// ends no run.
function test_workspace_flow_run_gone_who()
{
	$newcomer = array('account' => 7, 'channel' => 3, 'contact' => 0);
	$contact = array('account' => 0, 'channel' => 0, 'contact' => 12);

	pg_assert_same('', ws_flow_run_gone_who($newcomer, array('account' => 1, 'member' => 1)));
	pg_assert_same('channel', ws_flow_run_gone_who($newcomer, array('account' => 1, 'member' => 0)));
	pg_assert_same('account', ws_flow_run_gone_who($newcomer, array('account' => 0, 'member' => 0)));
	pg_assert_same('', ws_flow_run_gone_who($newcomer, array('account' => null, 'member' => null)));
	pg_assert_same('', ws_flow_run_gone_who($contact, array('contact' => 1)));
	pg_assert_same('contact', ws_flow_run_gone_who($contact, array('contact' => 0)));
	pg_assert_same('', ws_flow_run_gone_who($contact, array('contact' => null)));
	pg_assert_same('', ws_flow_run_gone_who(array('account' => 0, 'channel' => 0, 'contact' => 0), array()));
}

// Every box asks as it is taken up, before it counts or acts; a box that
// would fail asks before the failure is written and told.
function test_workspace_flow_run_gone_is_asked()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
	$run = substr($source, strpos($source, "\nfunction ws_flow_step_run("), 2500);
	$settle = substr($source, strpos($source, "\nfunction ws_flow_step_settle("), 1500);

	pg_assert_true(strpos($run, 'ws_flow_run_leave_gone($run)') !== false);
	pg_assert_true(strpos($run, 'ws_flow_run_leave_gone($run)') < strpos($run, 'boxes_run = boxes_run + 1'));
	pg_assert_true(strpos($settle, 'ws_flow_run_leave_gone($run)') !== false);
	pg_assert_true(strpos($settle, 'ws_flow_run_leave_gone($run)') < strpos($settle, 'ws_flow_run_touch('));
}

/**
 * What a run does over the runner itself: its box after the wait, its state,
 * what was written and whether its owner was told of a failure.
 *
 * @param string $context the run's context, as PHP
 * @param string $gone    SQL that takes the person away, '' for nothing
 * @param string $then    PHP that carries the run on
 * @return array|null
 */
function workspace_flow_run_gone_test_run($context, $gone, $then = '$go($id);')
{
	return pg_test_flow_runner_run(<<<'PHP'
$read('flow_leave', array('ws_flow_run_leave', 'ws_flow_leave_result'));
function ws_flow_run_announce_left() {}
function pg_user_has_disabled_at() { return true; }
$pdo->exec("ALTER TABLE ws_flow_runs ADD COLUMN subject_type DEFAULT ''");
$pdo->exec("ALTER TABLE ws_flow_runs ADD COLUMN subject_id INTEGER DEFAULT 0");
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_disabled_at INTEGER)");
$pdo->exec("CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER)");
$pdo->exec("CREATE TABLE contacts (id INTEGER)");
$pdo->exec("INSERT INTO user VALUES (9, 0)");
$pdo->exec("INSERT INTO ws_channel_members VALUES (3, 9)");
$pdo->exec("INSERT INTO contacts VALUES (4)");
$flow(1, array('start' => array('join'), 'post' => array('post'), 'more' => array('post')), array(array('start', 'post', 'next'), array('post', 'more', 'done')));
$id = $start(1);
PHP
	. "\n" . $context . "\n" . (($gone !== '') ? 'db("' . $gone . '");' : '') . "\n" . $then . "\n"
	. '$out = array($status($id), $boxes($id)["post"] ?? "", $messages(), $told);');
}

function test_workspace_flow_run_gone_ends_the_run_quietly()
{
	$join = 'db("UPDATE ws_flow_runs SET context = \'" . e(json_encode(array("newcomer" => 9, "join_channel_id" => 3))) . "\'");';
	$contact = 'db("UPDATE ws_flow_runs SET subject_type = \'contact\', subject_id = 4");';
	$here = workspace_flow_run_gone_test_run($join, '');

	if ($here === null) {
		return;
	}

	pg_assert_same(array('done', 2), array($here[0], $here[2]), 'somebody who is there');
	pg_assert_same('done', workspace_flow_run_gone_test_run($contact, '')[0], 'a contact who is there');

	foreach (array(
		array($join, 'DELETE FROM ws_channel_members', 'The person left the channel'),
		array($join, 'UPDATE user SET user_disabled_at = 5', 'The person\'s account was closed'),
		array($join, 'DELETE FROM user', 'The person\'s account was closed'),
		array($contact, 'DELETE FROM contacts', 'The contact was deleted'),
	) as $case) {
		pg_assert_same(array('left', 'skipped: The run left the flow: ' . $case[2] . '.', 0, array()), workspace_flow_run_gone_test_run($case[0], $case[1]), $case[2]);
		// A box that fails while they go ends the run the same way.
		pg_assert_same(array('left', 'skipped: The run left the flow: ' . $case[2] . '.', 0, array()),
			workspace_flow_run_gone_test_run($case[0], $case[1], 'ws_flow_step_settle(db_item("SELECT * FROM ws_flow_run_steps WHERE node_id = \'post\'"), "ready", "failed", "", "No.");'), $case[2] . ', at a failure');
	}
}
