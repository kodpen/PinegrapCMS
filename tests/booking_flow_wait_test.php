<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: a flow's Wait box that counts from a booking read before it moves
 * with the booking (includes/fn/booking_flow_wait.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_flow_wait.php');

/**
 * A run that read booking 7 (the 20th, 15:00) and waits until a day before,
 * its scheduled task's clock on the 1st at 12:00.
 *
 * @param string $then   PHP after the run waits; $follow($start) moves the booking,
 *                       $look() reads the wait, the kept start and the run
 * @param array  $config settings of the Wait box beside the template's
 * @return array|null
 */
function booking_flow_wait_test_run($then, $config = array())
{
	return pg_test_flow_runner_run('$config = ' . var_export($config, true) . ";\n" . <<<'PHP'
function db_q($sql, $params = array()) { foreach ($params as $value) { $at = strpos($sql, '?'); $sql = substr_replace($sql, "'" . e(str_replace('?', '¿', $value)) . "'", $at, 1); } return db(str_replace('¿', '?', $sql)); }
$source = (string) preg_replace('/^\s*require_once\(.*$/m', '', str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/fn/booking_flow_wait.php')));
eval('namespace ' . __NAMESPACE__ . ";\n" . substr($source, strpos($source, '/**', strpos($source, "exit;"))));
function pg_privacy_is_person_token($text) { return false; }
function pg_staff_lang($build) { return 'panel: ' . $build(); }
$read('flow_values', array('ws_flow_derived_date'));
$read('flow_record_get', array('ws_flow_record_get_fields', 'ws_step_record_get_data'));
$read('flow_code_names', array('ws_flow_code_record_fields'));
$clock = mktime(12, 0, 0, 12, 1, 2026);
$flow(1, array('start' => array('manual'), 'read' => array('record_get', array('record' => 'booking', 'id' => '7')),
	'wait' => array('delay', $config + array('mode' => 'until', 'at' => '{{node.read.start}}', 'amount' => 1, 'unit' => 'days')), 'end' => array('post')),
	array(array('start', 'read', 'next'), array('read', 'wait', 'done'), array('wait', 'end', 'done')));
db("INSERT INTO ws_flow_runs (flow_id, version_id, status, started_by, actor_id, context) VALUES (1, 1, 'waiting', 5, 5, '{}')");
$old = mktime(15, 0, 0, 12, 20, 2026);
$row = function ($node, $status, $result, $key = '', $wake = 0) { db("INSERT INTO ws_flow_run_steps (run_id, node_id, status, outcome, attempt, wait_key, wake_at, effect, result) VALUES (1, '" . $node . "', '" . $status . "', '" . (($status === 'done') ? 'done' : '') . "', 1, '" . $key . "', '" . $wake . "', '" . $key . "', '" . e($result) . "')"); };
db("INSERT INTO ws_flow_run_steps (run_id, node_id, status, outcome, attempt) VALUES (1, 'start', 'done', 'next', 1)");
$row('read', 'done', ws_flow_result_pack('Read.', array('record_id' => 7, 'found' => 1, 'name' => 'Ada', 'start' => date('Y-m-d H:i', $old), 'end' => date('Y-m-d H:i', $old + 3600))));
$row('wait', 'waiting', ws_flow_result_pack('Waits.', array()), ws_flow_delay_key($old - 86400), $old - 86400);
$follow = function ($start, $id = 7) { return pg_booking_flow_waits_follow($id, $start, $start + 3600); };
$look = function () {
	$wait = db_item("SELECT * FROM ws_flow_run_steps WHERE node_id = 'wait'");
	$read = json_decode(db_value("SELECT result FROM ws_flow_run_steps WHERE node_id = 'read'"), true);
	return array($wait['status'], date('m-d H:i', (int) $wait['wake_at']), $wait['wait_key'] === ws_flow_delay_key((int) $wait['wake_at']), $read['data']['start'], $read['data']['end'], $read['data']['name'], $read['text']);
};
PHP
	. "\n" . $then);
}

function test_booking_flow_wait_moves_with_the_booking()
{
	$got = booking_flow_wait_test_run('foreach (array(10, 15, 24) as $day) { $n = $follow(mktime(9, 30, 0, 12, $day, 2026)); $out[] = array_merge(array($n), $look()); }');

	if ($got === null) {
		return;
	}

	foreach (array('09' => '10', '14' => '15', '23' => '24') as $eve => $day) {
		pg_assert_same(array(1, 'waiting', '12-' . $eve . ' 09:30', true, '2026-12-' . $day . ' 09:30', '2026-12-' . $day . ' 10:30', 'Ada', 'Read.'), array_shift($got), 'moved to the ' . $day . 'th');
	}
}

function test_booking_flow_wait_nearer_than_its_lead_ends_at_once()
{
	$got = booking_flow_wait_test_run('$follow($clock + 72000); $out[] = $look(); $go(1); $out[] = $boxes(1)["end"] ?? "";');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('waiting', '12-01 12:00', true, '2026-12-02 08:00'), array_slice($got[0], 0, 4));
	pg_assert_same('done: written', $got[1], 'the box after the wait runs at the next look');

	$got = booking_flow_wait_test_run('$follow($clock + 72000); $go(1); $out = array($look()[0], $status(1), $messages());', array('passed' => 'end'));
	pg_assert_same(array('done', 'done', 0), $got, 'a box that ends the run when its moment has passed ends it');
}

function test_booking_flow_wait_says_it_in_the_panels_language()
{
	$said = '; $out[] = ws_flow_result_text(db_value("SELECT result FROM ws_flow_run_steps WHERE node_id = \'wait\'"));';
	$got = booking_flow_wait_test_run('$follow(mktime(9, 30, 0, 12, 10, 2026))' . $said);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('panel: Waits until T.'), $got, 'the customer who moved it may read another language');
	pg_assert_same(array('panel: The moment has passed, so the run ends here.'), booking_flow_wait_test_run('$follow($clock + 72000)' . $said, array('passed' => 'end')));
}

function test_booking_flow_wait_leaves_what_is_not_the_bookings()
{
	$same = array('waiting', '12-19 15:00', true, '2026-12-20 15:00', '2026-12-20 16:00', 'Ada', 'Read.');
	$move = '$n = $follow(mktime(9, 30, 0, 12, 10, 2026)%s); $out = array($n, $look());';
	$got = booking_flow_wait_test_run(sprintf($move, ', 70'));

	if ($got === null) {
		return;
	}

	pg_assert_same(array(0, $same), $got, 'another booking');
	pg_assert_same(array(0, $same), booking_flow_wait_test_run(sprintf($move, ''), array('at' => '{{trigger.start_at}}')), 'the start\'s own value');
	pg_assert_same(array(0, $same), booking_flow_wait_test_run(sprintf($move, ''), array('mode' => 'for')), 'a time to wait');
	pg_assert_same(array(0, $same), booking_flow_wait_test_run('$n = $follow(mktime(9, 30, 0, 12, 10, 2027)); $out = array($n, $look());'), 'further away than a box may wait');

	// One whose wait ended is over: the booking's later moves wake nothing.
	$got = booking_flow_wait_test_run('$clock = mktime(15, 1, 0, 12, 19, 2026); $go(1); $n = $follow(mktime(9, 30, 0, 12, 28, 2026)); $go(1); $out = array($n, $look()[0], $messages("end"));');
	pg_assert_same(array(0, 'done', 1), $got, 'reminded once');
}

function test_booking_flow_wait_which_value_the_box_counts_from()
{
	$graph = array('nodes' => array(array('id' => 'read', 'kind' => 'record_get', 'config' => array('record' => 'booking')), array('id' => 'order', 'kind' => 'record_get', 'config' => array('record' => 'order'))));
	$box = array('mode' => 'until', 'at' => '{{node.read.start}}', 'amount' => 1, 'unit' => 'days');

	pg_assert_same(array('read', 'start'), pg_booking_flow_wait_source($graph, $box));
	pg_assert_same(array('read', 'end'), pg_booking_flow_wait_source($graph, array('at' => '{{ node.read.end }}') + $box));
	pg_assert_same(array(), pg_booking_flow_wait_source($graph, array('at' => '{{node.order.start}}') + $box), 'a record of another kind');
	pg_assert_same(array(), pg_booking_flow_wait_source($graph, array('at' => '{{node.gone.start}}') + $box));
	pg_assert_same(array(), pg_booking_flow_wait_source($graph, array('at' => '2026-12-20 09:00') + $box));
	pg_assert_same(array(), pg_booking_flow_wait_source($graph, array('mode' => 'for') + $box));
}

// Every move goes through pg_booking_changed(), told to the customer or not.
function test_booking_flow_wait_is_called_for_every_move()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/booking_messages.php');
	pg_assert_true((bool) preg_match('/^function pg_booking_changed\(.*?^\}/ms', $source, $found));
	pg_assert_contains("\n        if (\$event === 'rescheduled') {\n            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_flow_wait.php');\n            pg_booking_flow_waits_follow(", str_replace("\r\n", "\n", $found[0]));
}
